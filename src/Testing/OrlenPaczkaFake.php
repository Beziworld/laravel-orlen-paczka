<?php

declare(strict_types=1);

namespace Beziworld\OrlenPaczka\Testing;

use Beziworld\OrlenPaczka\OrlenPaczkaConfig;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the ORLEN Paczka client.
 *
 * It works at the HTTP layer: it answers SOAP calls on the test and
 * production endpoints with canned envelopes chosen by operation, so the real
 * client, its envelopes and its DataSet parsing run unchanged while no
 * request leaves the test. Assertions inspect only the requests sent to the
 * ORLEN Paczka endpoints.
 */
final class OrlenPaczkaFake
{
    public const string PACK_CODE = '2100123123123';

    public const array ENDPOINTS = [
        'https://api-test.orlenpaczka.pl/WebServicePwR/WebServicePwR.asmx',
        'https://api.orlenpaczka.pl/WebServicePwRProd/WebServicePwR.asmx',
    ];

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, mixed> $responses Overrides keyed by operation name such as "GiveMePackStatus".
     *        A string is the content of the {operation}Response element (e.g. "<GiveMePackStatusResult>...") or a
     *        whole envelope; a PromiseInterface, Response or Closure(Request) is used as it is.
     */
    public function fake(array $responses = []): self
    {
        $answer = static function (Request $request) use ($responses): mixed {
            $operation = self::operation($request);
            $response = $responses[$operation] ?? self::defaults()[$operation] ?? null;

            if ($response instanceof Closure) {
                $response = $response($request);
            }

            if ($response === null) {
                return HttpFactory::response(
                    '<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><soap:Fault><faultcode>soap:Client</faultcode><faultstring>No fake response for ' . $operation . '</faultstring></soap:Fault></soap:Body></soap:Envelope>',
                    500,
                    ['Content-Type' => 'text/xml; charset=utf-8'],
                );
            }

            if (is_string($response)) {
                return HttpFactory::response(str_contains($response, ':Envelope') ? $response : self::envelope($operation, $response), 200, ['Content-Type' => 'text/xml; charset=utf-8']);
            }

            return $response;
        };

        $this->http->fake(array_fill_keys(self::ENDPOINTS, $answer));

        return $this;
    }

    /**
     * Asserts that at least one ORLEN Paczka request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching ORLEN Paczka request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected ORLEN Paczka request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d ORLEN Paczka requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that parcels were registered, optionally matching the raw SOAP request body.
     *
     * @param (Closure(string): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'GenerateLabelBusinessPackListTwo'
            && ($callback === null || $callback($request->body())));
    }

    /**
     * Asserts that duplicate labels were requested, optionally for the given parcel code.
     */
    public function assertLabelRequested(?string $packCode = null): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'LabelPrintDuplicateListTwo'
            && ($packCode === null || preg_match('#<(\w+:)?string>' . preg_quote($packCode, '#') . '</(\w+:)?string>#', $request->body()) === 1));
    }

    /**
     * Asserts that a courier pickup was ordered.
     */
    public function assertPickupOrdered(): void
    {
        $this->assertSent(static fn(Request $request): bool => self::operation($request) === 'CallPickupNew');
    }

    /**
     * Requests sent to ORLEN Paczka, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): mixed => parse_url($url, PHP_URL_HOST), self::ENDPOINTS);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(parse_url($request->url(), PHP_URL_HOST), $hosts, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * Operation of a request, taken from the SOAPAction header.
     */
    public static function operation(Request $request): string
    {
        $action = trim($request->header('SOAPAction')[0] ?? '', '"');
        $position = strrpos($action, '/');

        return $position === false ? $action : substr($action, $position + 1);
    }

    private static function envelope(string $operation, string $content): string
    {
        return '<?xml version="1.0" encoding="utf-8"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><'
            . $operation . 'Response xmlns="' . OrlenPaczkaConfig::NAMESPACE . '">' . $content . '</' . $operation . 'Response></soap:Body></soap:Envelope>';
    }

    /**
     * .NET DataSet result element with the given rows.
     *
     * @param list<array<string, string>> $rows
     */
    private static function dataSet(string $result, array $rows, string $table = 'Table'): string
    {
        $xml = '';

        foreach ($rows as $index => $row) {
            $xml .= '<' . $table . ' diffgr:id="' . $table . ($index + 1) . '">';

            foreach ($row as $name => $value) {
                $xml .= '<' . $name . '>' . htmlspecialchars($value, ENT_XML1) . '</' . $name . '>';
            }

            $xml .= '</' . $table . '>';
        }

        return '<' . $result . '><xs:schema id="NewDataSet" xmlns="" xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:element name="NewDataSet"/></xs:schema>'
            . '<diffgr:diffgram xmlns:msdata="urn:schemas-microsoft-com:xml-msdata" xmlns:diffgr="urn:schemas-microsoft-com:xml-diffgram-v1"><NewDataSet xmlns="">'
            . $xml . '</NewDataSet></diffgr:diffgram></' . $result . '>';
    }

    /**
     * @return array<string, string>
     */
    private static function defaults(): array
    {
        $code = self::PACK_CODE;
        $pdf = '<LabelData>' . base64_encode("%PDF-1.4\n% fake ORLEN Paczka document\n") . '</LabelData>';

        return [
            'GenerateLabelBusinessPackListTwo' => self::dataSet('GenerateLabelBusinessPackListTwoResult', [[
                'Err' => '000', 'ErrDes' => 'saved', 'PackCode_RUCH' => $code, 'DestinationCode' => 'WS-100001-27-26', 'PackPrice' => '745', 'PackPaid' => 'false',
            ]]) . $pdf,
            'LabelPrintDuplicateListTwo' => self::dataSet('LabelPrintDuplicateListTwoResult', [['Err' => '000', 'ErrDes' => 'OK']]) . $pdf,
            'GiveMePackStatus' => self::dataSet('GiveMePackStatusResult', [[
                'PackCode' => $code, 'Trans' => '1000', 'Trans_Des' => 'Odebrana przez klienta', 'Data' => '2026-11-05T10:15:00.0000000Z', 'Destination' => 'WS-100001-27-26',
            ]]),
            'GiveMePackStatusFullHistory' => self::dataSet('GiveMePackStatusFullHistoryResult', [
                ['PackCode' => $code, 'Trans' => '1000', 'Trans_Des' => 'Odebrana przez klienta', 'Data' => '2026-11-05T10:15:00.0000000Z', 'Destination' => 'WS-100001-27-26'],
                ['PackCode' => $code, 'Trans' => '690', 'Trans_Des' => 'Do odbioru w punkcie', 'Data' => '2026-11-04T16:00:00.0000000Z', 'Destination' => 'WS-100001-27-26'],
            ]),
            'PutCustomerPackCanceled' => self::dataSet('PutCustomerPackCanceledResult', [['Err' => '000', 'ErrDes' => 'canceled', 'PackCode' => $code]]),
            'GiveMeAllLocationWithAllDataWithZipCode' => self::dataSet('GiveMeAllLocationWithAllDataWithZipCodeResult', [[
                'DestinationCode' => 'WS-100001-27-26', 'StreetName' => 'ANNOPOL', 'BuildingNumber' => '17', 'City' => 'Warszawa', 'Zipcode' => '03-236',
                'Longitude' => '21.013830', 'Latitude' => '52.311519', 'Province' => 'Mazowieckie', 'OpeningHours' => 'Pn-Pt:00:00-24:00',
                'Location' => 'Paczkomat ORLEN', 'Available' => 'T', 'PointType' => 'APM',
            ]], 'LocationWithAllData'),
            'GetAvailablePickups' => '<GetAvailablePickupsResult><Err>0</Err><ErrDes>OK</ErrDes><Data><AvailablePickupDay><Date>2026-11-05</Date><MinReadyDate>2026-11-05T08:00:00</MinReadyDate><MaxPickupDate>2026-11-05T16:00:00</MaxPickupDate><MinimumInterval>120</MinimumInterval></AvailablePickupDay></Data></GetAvailablePickupsResult>',
            'CallPickupNew' => '<CallPickupNewResult><Err>0</Err><ErrDes>OK</ErrDes><Data>ZO/123/2026</Data></CallPickupNewResult>',
            'GenerateProtocol' => '<GenerateProtocolResult/>' . $pdf,
        ];
    }
}
