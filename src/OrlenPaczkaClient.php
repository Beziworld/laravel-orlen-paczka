<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka;

use Beziworld\OrlenPaczka\Data\Contact;
use Beziworld\OrlenPaczka\Data\CreatedParcel;
use Beziworld\OrlenPaczka\Data\Parcel;
use Beziworld\OrlenPaczka\Data\Point;
use Beziworld\OrlenPaczka\Data\Shipment;
use Beziworld\OrlenPaczka\Data\TrackingEvent;
use Beziworld\OrlenPaczka\Exceptions\ApiException;
use Beziworld\OrlenPaczka\Exceptions\InvalidConfiguration;
use Beziworld\OrlenPaczka\Support\HttpLogger;
use Beziworld\OrlenPaczka\Support\Soap;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * ORLEN Paczka (formerly Paczka w RUCHu) API client.
 *
 * The service is an ASMX SOAP API returning .NET DataSets; requests are
 * sent as SOAP 1.1 with namespace-qualified elements and responses are
 * flattened into rows. Only the read-only operations listed in
 * RETRYABLE_OPERATIONS are retried after transient failures; registering
 * parcels, cancelling them, ordering pickups and generating protocols have no
 * idempotency key and are sent exactly once.
 */
final class OrlenPaczkaClient
{
    public const int BATCH_LIMIT = 50;

    /**
     * Read-only operations that are safe to repeat after a connection error, HTTP 429 or a 5xx response.
     */
    public const array RETRYABLE_OPERATIONS = [
        'LabelPrintDuplicateListTwo',
        'GiveMePackStatus',
        'GiveMePackStatusFullHistory',
        'GiveMeAllLocationWithAllDataWithZipCode',
        'GetAvailablePickups',
    ];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly OrlenPaczkaConfig $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): OrlenPaczkaConfig
    {
        return $this->config;
    }

    /**
     * Registers one parcel and returns it with its label.
     *
     * @throws ApiException When ORLEN Paczka rejects the parcel.
     */
    public function createParcel(Parcel $parcel, ?string $format = null, ?string $autoDestinationChange = null): Shipment
    {
        $shipment = $this->createParcels([$parcel], $format, $autoDestinationChange);
        $failed = $shipment->failed()[0] ?? null;

        if ($failed !== null) {
            throw ApiException::error('GenerateLabelBusinessPackListTwo', $failed->errorCode, $failed->errorDescription);
        }

        return $shipment;
    }

    /**
     * Registers up to 50 parcels in one call; failed parcels are reported per parcel, not thrown.
     *
     * @param list<Parcel> $parcels
     * @param string|null $format PDF, PDF10, EPL, ZPL or ZPL_300DPI; the configured format when null.
     * @param string|null $autoDestinationChange Sent verbatim as AutoDestinationChange when given; agree the value with ORLEN Paczka.
     */
    public function createParcels(array $parcels, ?string $format = null, ?string $autoDestinationChange = null): Shipment
    {
        if (count($parcels) > self::BATCH_LIMIT) {
            throw new \InvalidArgumentException(sprintf('ORLEN Paczka accepts at most %d parcels per call.', self::BATCH_LIMIT));
        }

        $sender = $this->config->sender;
        $packs = array_map(static function (Parcel $parcel) use ($sender): array {
            return $parcel->toArray($parcel->sender ?? $sender ?? throw InvalidConfiguration::missing('sender', 'ORLEN_PACZKA_SENDER_*'));
        }, $parcels);

        $result = $this->call('GenerateLabelBusinessPackListTwo', array_filter([
            'AutoDestinationChange' => $autoDestinationChange,
            'Format' => $format ?? $this->config->labelFormat,
            'BusinessPackList' => ['BusinessPack' => $packs],
        ], static fn(mixed $value): bool => $value !== null));

        $created = array_map(CreatedParcel::fromArray(...), Soap::rows($result['GenerateLabelBusinessPackListTwoResult'] ?? null));

        if ($created === []) {
            throw ApiException::fault('GenerateLabelBusinessPackListTwo', 'the response contains no parcels', null);
        }

        return new Shipment($created, self::binary($result['LabelData'] ?? null));
    }

    /**
     * Duplicate labels of registered parcels, as one document.
     *
     * @param list<string> $packCodes
     */
    public function labels(array $packCodes, ?string $format = null): string
    {
        $result = $this->call('LabelPrintDuplicateListTwo', [
            'Format' => $format ?? $this->config->labelFormat,
            'PackCodeList' => ['string' => $packCodes],
        ]);

        $this->ensureRowsSucceeded('LabelPrintDuplicateListTwo', Soap::rows($result['LabelPrintDuplicateListTwoResult'] ?? null));

        return self::binary($result['LabelData'] ?? null) ?? throw ApiException::fault('LabelPrintDuplicateListTwo', 'no label was returned', null);
    }

    /**
     * Latest status of a parcel (statuses older than 90 days are not returned).
     */
    public function status(string $packCode, ?string $phoneNumber = null): ?TrackingEvent
    {
        $rows = Soap::rows($this->call('GiveMePackStatus', array_filter(['PhoneNumber' => $phoneNumber, 'PackCode' => $packCode], static fn(?string $value): bool => $value !== null))['GiveMePackStatusResult'] ?? null);
        $this->ensureRowsSucceeded('GiveMePackStatus', $rows);

        return isset($rows[0]) ? TrackingEvent::fromArray($rows[0]) : null;
    }

    /**
     * Full status history of a parcel, including operational returns.
     *
     * @return list<TrackingEvent>
     */
    public function history(string $packCode): array
    {
        $rows = Soap::rows($this->call('GiveMePackStatusFullHistory', ['PackCode' => $packCode])['GiveMePackStatusFullHistoryResult'] ?? null);
        $this->ensureRowsSucceeded('GiveMePackStatusFullHistory', $rows);

        return array_map(TrackingEvent::fromArray(...), $rows);
    }

    /**
     * Cancels a parcel that has not been posted yet.
     *
     * @throws ApiException With code 201 (already cancelled), 202 (cannot be cancelled) or 205 (unknown parcel).
     */
    public function cancel(string $packCode): void
    {
        $this->ensureRowsSucceeded('PutCustomerPackCanceled', Soap::rows($this->call('PutCustomerPackCanceled', ['PackCode' => $packCode])['PutCustomerPackCanceledResult'] ?? null));
    }

    /**
     * All pickup points and lockers with their data; refresh the list once a day.
     *
     * @return list<Point>
     */
    public function points(): array
    {
        $rows = Soap::rows($this->call('GiveMeAllLocationWithAllDataWithZipCode', [], authenticate: false)['GiveMeAllLocationWithAllDataWithZipCodeResult'] ?? null);

        return array_values(array_filter(array_map(Point::fromArray(...), $rows), static fn(Point $point): bool => $point->code !== ''));
    }

    /**
     * Pickup days available for a courier at the given address.
     *
     * @return list<array<array-key, mixed>> Date, MinReadyDate, MaxPickupDate, MinimumInterval, CourierZone
     */
    public function availablePickups(Contact $address, DateTimeInterface|string $readyDate): array
    {
        $result = $this->call('GetAvailablePickups', $this->pickupAddress($address) + ['ReadyDate' => self::dateTime($readyDate)]);
        $data = $this->baseResponse('GetAvailablePickups', $result['GetAvailablePickupsResult'] ?? null);

        return Soap::items($data, 'AvailablePickupDay');
    }

    /**
     * Orders a courier pickup for registered parcels and returns the pickup order number.
     *
     * @param list<string> $packCodes
     */
    public function callPickup(array $packCodes, Contact $address, DateTimeInterface|string $readyDate, DateTimeInterface|string $pickupDate, ?string $externalNumber = null): string
    {
        $result = $this->call('CallPickupNew', [
            'PackList' => ['string' => $packCodes],
            'ReadyDate' => self::dateTime($readyDate),
            'PickupDate' => self::dateTime($pickupDate),
        ] + $this->pickupAddress($address) + array_filter(['ExternalNumber' => $externalNumber], static fn(?string $value): bool => $value !== null));

        $data = $this->baseResponse('CallPickupNew', $result['CallPickupNewResult'] ?? null);

        return is_scalar($data) ? (string) $data : '';
    }

    /**
     * Handover protocol for registered parcels, as PDF.
     *
     * @param list<string|int> $packCodes
     */
    public function protocol(array $packCodes): string
    {
        $result = $this->call('GenerateProtocol', ['parcels' => ['unsignedLong' => array_map(strval(...), $packCodes)]]);
        $this->ensureRowsSucceeded('GenerateProtocol', Soap::rows($result['GenerateProtocolResult'] ?? null));

        return self::binary($result['LabelData'] ?? null) ?? throw ApiException::fault('GenerateProtocol', 'no protocol was returned', null);
    }

    /**
     * Calls any API operation; PartnerID and PartnerKey are added automatically.
     *
     * @param array<string, mixed> $parameters
     * @return array<array-key, mixed> The content of the {operation}Response element.
     *
     * @throws ApiException
     */
    public function call(string $operation, array $parameters = [], bool $authenticate = true): array
    {
        $credentials = $authenticate ? ['PartnerID' => $this->config->partnerId, 'PartnerKey' => $this->config->partnerKey] : [];
        $envelope = Soap::envelope(OrlenPaczkaConfig::NAMESPACE, $operation, $credentials + $parameters, qualified: true);

        $request = $this->http->createPendingRequest()
            ->timeout($this->config->timeout)
            ->withHeaders(['SOAPAction' => '"' . OrlenPaczkaConfig::NAMESPACE . '/' . $operation . '"'])
            ->withBody($envelope, 'text/xml; charset=utf-8');

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'ORLEN Paczka'));
        }

        if (in_array($operation, self::RETRYABLE_OPERATIONS, true)) {
            $request = $this->config->retryPolicy()->apply($request);
        }

        try {
            $response = $request->post($this->config->endpoint());
        } catch (ConnectionException $exception) {
            throw ApiException::transport($operation, $exception);
        }

        $parsed = Soap::parse($response->body());

        if ($parsed['fault'] !== null) {
            throw ApiException::fault($operation, $parsed['fault']['message'], $response->status());
        }

        if (! $response->successful()) {
            throw ApiException::fault($operation, sprintf('HTTP status %d', $response->status()), $response->status());
        }

        return $parsed['body'];
    }

    /**
     * @param list<array<array-key, mixed>> $rows
     */
    private function ensureRowsSucceeded(string $operation, array $rows): void
    {
        foreach ($rows as $row) {
            if (! array_key_exists('Err', $row) || ! is_scalar($row['Err'])) {
                continue;
            }

            $code = str_pad(trim((string) $row['Err']), 3, '0', STR_PAD_LEFT);

            if (! in_array($code, CreatedParcel::SUCCESS_CODES, true)) {
                throw ApiException::error($operation, $code, is_scalar($row['ErrDes'] ?? null) ? trim((string) $row['ErrDes']) : null);
            }
        }
    }

    /**
     * Checks a BaseResponse (Err, ErrDes, Data) and returns its Data.
     */
    private function baseResponse(string $operation, mixed $result): mixed
    {
        $result = is_array($result) ? $result : [];
        $this->ensureRowsSucceeded($operation, [$result]);

        return $result['Data'] ?? null;
    }

    /**
     * @return array<string, string>
     */
    private function pickupAddress(Contact $address): array
    {
        return array_filter([
            'PostCode' => $address->postCode,
            'City' => $address->city,
            'Street' => $address->street,
            'BuildingNo' => $address->buildingNumber,
            'Email' => $address->email,
            'PartnerName' => $address->companyName,
            'PersonName' => $address->firstName,
            'PersonSurname' => $address->lastName,
            'Telephone' => $address->phone,
        ], static fn(?string $value): bool => $value !== null && $value !== '');
    }

    private static function dateTime(DateTimeInterface|string $value): string
    {
        return CarbonImmutable::parse($value, 'Europe/Warsaw')->format('Y-m-d\TH:i:s');
    }

    private static function binary(mixed $value): ?string
    {
        $decoded = is_string($value) && $value !== '' ? base64_decode($value, true) : false;

        return $decoded !== false && $decoded !== '' ? $decoded : null;
    }
}
