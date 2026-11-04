<?php

declare(strict_types=1);

use Beziworld\OrlenPaczka\Data\Contact;
use Beziworld\OrlenPaczka\Data\Parcel;
use Beziworld\OrlenPaczka\Exceptions\ApiException;
use Beziworld\OrlenPaczka\Exceptions\InvalidConfiguration;
use Beziworld\OrlenPaczka\Facades\OrlenPaczka;
use Beziworld\OrlenPaczka\OrlenPaczkaClient;
use Beziworld\OrlenPaczka\OrlenPaczkaConfig;
use Beziworld\OrlenPaczka\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

function xpathFor(Request $request): DOMXPath
{
    $dom = new DOMDocument();
    $dom->loadXML($request->body());
    $xpath = new DOMXPath($dom);
    $xpath->registerNamespace('o', TestCase::NS);

    return $xpath;
}

function node(DOMXPath $xpath, string $path): string
{
    return (string) $xpath->evaluate('string(' . $path . ')');
}

function receiver(): Contact
{
    return new Contact('anna@example.com', '+48 600-700-800', '30-001', 'Kraków', firstName: 'Anna', lastName: 'Kowalska');
}

function labelResponse(array $rows, ?string $label = '%PDF-label'): string
{
    return TestCase::soap('GenerateLabelBusinessPackListTwo', TestCase::dataSet('GenerateLabelBusinessPackListTwoResult', $rows)
        . ($label !== null ? '<LabelData>' . base64_encode($label) . '</LabelData>' : ''));
}

it('registers a parcel with qualified elements and returns its label', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(labelResponse([[
        'Err' => '000', 'ErrDes' => 'saved', 'PackCode_RUCH' => '2100123123123', 'DestinationCode' => 'XX-142450-00-00', 'PackPrice' => '745', 'PackPaid' => 'false',
    ]]))]);

    $shipment = OrlenPaczka::createParcel(new Parcel('XX-142450-00-00', receiver(), 's', senderReference: 'ORDER-1', description: 'Zamówienie 1'));
    $parcel = $shipment->parcels[0];

    expect($shipment->isSuccessful())->toBeTrue()
        ->and($shipment->label)->toBe('%PDF-label')
        ->and($parcel->packCode)->toBe('2100123123123')
        ->and($parcel->price)->toBe(745)
        ->and($parcel->destinationChanged())->toBeFalse()
        ->and($parcel->trackingUrl())->toBe('https://www.orlenpaczka.pl/sledz-paczke/?numer=2100123123123');

    Http::assertSent(function (Request $request): bool {
        $xml = xpathFor($request);
        $pack = '//o:GenerateLabelBusinessPackListTwo/o:BusinessPackList/o:BusinessPack';

        return $request->hasHeader('SOAPAction', '"' . TestCase::NS . '/GenerateLabelBusinessPackListTwo"')
            && node($xml, '//o:GenerateLabelBusinessPackListTwo/o:PartnerID') === '1234567890'
            && node($xml, '//o:GenerateLabelBusinessPackListTwo/o:PartnerKey') === 'abcdefghij'
            && node($xml, '//o:GenerateLabelBusinessPackListTwo/o:Format') === 'PDF10'
            && $xml->evaluate('count(//o:GenerateLabelBusinessPackListTwo/o:AutoDestinationChange)') === 0.0
            && node($xml, $pack . '/o:DestinationCode') === 'XX-142450-00-00'
            && node($xml, $pack . '/o:BoxSize') === 'S'
            && node($xml, $pack . '/o:EMail') === 'anna@example.com'
            && node($xml, $pack . '/o:PhoneNumber') === '+48600700800'
            && node($xml, $pack . '/o:PostCode') === '30-001'
            && node($xml, $pack . '/o:SenderEMail') === 'sklep@acme.pl'
            && node($xml, $pack . '/o:SenderCompanyName') === 'ACME'
            && node($xml, $pack . '/o:SenderPhoneNumber') === '500600700'
            && node($xml, $pack . '/o:SenderOrders') === 'ORDER-1'
            && node($xml, $pack . '/o:TransferDescription') === 'Zamówienie 1'
            && node($xml, $pack . '/o:PrintAdress') === '1'
            && node($xml, $pack . '/o:PrintType') === '1'
            && $xml->evaluate('count(' . $pack . '/o:CashOnDelivery)') === 0.0
            && $xml->evaluate('count(' . $pack . '/o:Insurance)') === 0.0;
    });
});

it('reports per-parcel errors in a batch and throws for a single parcel', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(labelResponse([
        ['Err' => '007', 'ErrDes' => 'saved, point changed', 'PackCode_RUCH' => '2100000000001', 'DestinationCode' => 'XX-1-00-00'],
        ['Err' => '206', 'ErrDes' => 'Nieznany DestinationCode'],
    ]))]);

    $shipment = OrlenPaczka::createParcels([new Parcel('XX-0', receiver()), new Parcel('BAD', receiver())], 'ZPL', 'T');

    expect($shipment->isSuccessful())->toBeFalse()
        ->and($shipment->parcels[0]->destinationChanged())->toBeTrue()
        ->and($shipment->failed())->toHaveCount(1)
        ->and($shipment->failed()[0]->errorCode)->toBe('206');

    Http::assertSent(fn(Request $request): bool => node(xpathFor($request), '//o:AutoDestinationChange') === 'T'
        && node(xpathFor($request), '//o:Format') === 'ZPL');
});

it('throws when a single parcel is rejected', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(labelResponse([['Err' => '115', 'ErrDes' => 'Nieprawidłowy numer telefonu']], null))]);

    try {
        OrlenPaczka::createParcel(new Parcel('XX-0', receiver()));
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->errorCode())->toBe('115')
            ->and($exception->getMessage())->toBe('ORLEN Paczka GenerateLabelBusinessPackListTwo failed (115): Nieprawidłowy numer telefonu');
    }
});

it('rejects batches above the limit and missing senders', function (): void {
    $parcels = array_fill(0, 51, new Parcel('XX-0', receiver()));

    expect(fn() => OrlenPaczka::createParcels($parcels))->toThrow(InvalidArgumentException::class, '50');

    config()->set('orlen-paczka.sender', []);
    app()->forgetInstance(OrlenPaczkaConfig::class);
    app()->forgetInstance(OrlenPaczkaClient::class);
    OrlenPaczka::clearResolvedInstances();

    expect(fn() => OrlenPaczka::createParcel(new Parcel('XX-0', receiver())))->toThrow(InvalidConfiguration::class, 'sender');
});

it('prints label duplicates and protocols', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('LabelPrintDuplicateListTwo', TestCase::dataSet('LabelPrintDuplicateListTwoResult', [['Err' => '000', 'ErrDes' => 'OK']]) . '<LabelData>' . base64_encode('%PDF-dup') . '</LabelData>'))
        ->push(TestCase::soap('GenerateProtocol', '<GenerateProtocolResult/><LabelData>' . base64_encode('%PDF-protocol') . '</LabelData>'))
        ->push(TestCase::soap('LabelPrintDuplicateListTwo', TestCase::dataSet('LabelPrintDuplicateListTwoResult', [['Err' => '205', 'ErrDes' => 'Nieznany PackCode']]))),
    ]);

    expect(OrlenPaczka::labels(['2100123123123', '2100123123124'], 'PDF'))->toBe('%PDF-dup')
        ->and(OrlenPaczka::protocol(['2100123123123']))->toBe('%PDF-protocol')
        ->and(fn() => OrlenPaczka::labels(['1']))->toThrow(ApiException::class, 'Nieznany PackCode');

    Http::assertSent(fn(Request $request): bool => xpathFor($request)->evaluate('count(//o:PackCodeList/o:string)') === 2.0);
    Http::assertSent(fn(Request $request): bool => node(xpathFor($request), '//o:parcels/o:unsignedLong') === '2100123123123');
});

it('reads the status and the full history in Polish local time', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('GiveMePackStatus', TestCase::dataSet('GiveMePackStatusResult', [['PackCode' => '2100123123123', 'Trans' => '690', 'Trans_Des' => 'Do odbioru w punkcie', 'Data' => '2026-11-04T10:15:00.9237746Z', 'Destination' => 'KL-895926-J1-62']])))
        ->push(TestCase::soap('GiveMePackStatusFullHistory', TestCase::dataSet('GiveMePackStatusFullHistoryResult', [
            ['Trans' => '200', 'Trans_Des' => 'Awizowana', 'Data' => '2026-11-02T09:00:00Z'],
            ['Trans' => '1000', 'Trans_Des' => 'Odebrana', 'Data' => '2026-11-04T18:00:00Z', 'Attribute' => 'NULL'],
        ])))
        ->push(TestCase::soap('GiveMePackStatus', '<GiveMePackStatusResult/>')),
    ]);

    $status = OrlenPaczka::status('2100123123123', '600700800');
    $history = OrlenPaczka::history('2100123123123');

    expect($status?->code)->toBe('690')
        ->and($status?->isWaitingAtPoint())->toBeTrue()
        ->and($status?->occurredAt?->format('Y-m-d H:i:s P'))->toBe('2026-11-04 10:15:00 +01:00')
        ->and($status?->destinationCode)->toBe('KL-895926-J1-62')
        ->and($history)->toHaveCount(2)
        ->and($history[1]->isCollected())->toBeTrue()
        ->and($history[0]->isCancelled())->toBeFalse()
        ->and(OrlenPaczka::status('x'))->toBeNull();

    Http::assertSent(fn(Request $request): bool => node(xpathFor($request), '//o:GiveMePackStatus/o:PhoneNumber') === '600700800');
});

it('cancels parcels and reports cancellation errors', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('PutCustomerPackCanceled', TestCase::dataSet('PutCustomerPackCanceledResult', [['Err' => '000', 'ErrDes' => 'canceled', 'PackCode' => '2100123123123']])))
        ->push(TestCase::soap('PutCustomerPackCanceled', TestCase::dataSet('PutCustomerPackCanceledResult', [['Err' => '202', 'ErrDes' => 'Paczka nie może zostać anulowana']]))),
    ]);

    OrlenPaczka::cancel('2100123123123');

    expect(fn() => OrlenPaczka::cancel('2100123123123'))->toThrow(ApiException::class, '(202)');
});

it('downloads the points list without credentials', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(TestCase::soap('GiveMeAllLocationWithAllDataWithZipCode', TestCase::dataSet('GiveMeAllLocationWithAllDataWithZipCodeResult', [
        ['DestinationCode' => 'WS-100001-27-26', 'StreetName' => 'ANNOPOL', 'BuildingNumber' => '17', 'City' => 'Warszawa', 'Zipcode' => '03-236', 'Longitude' => '21.013830', 'Latitude' => '52.311519', 'Province' => 'Mazowieckie', 'OpeningHours' => 'Pn-Pt:00:00-24:00', 'Location' => 'Paczkomat ORLEN', 'Available' => 'T', 'PointType' => 'APM'],
        ['DestinationCode' => 'WS-2', 'Available' => 'N', 'PointType' => 'PSD'],
        ['Location' => 'no code'],
    ], 'LocationWithAllData')))]);

    $points = OrlenPaczka::points();

    expect($points)->toHaveCount(2)
        ->and($points[0]->code)->toBe('WS-100001-27-26')
        ->and($points[0]->street)->toBe('ANNOPOL 17')
        ->and($points[0]->postCode)->toBe('03-236')
        ->and($points[0]->latitude)->toBe(52.311519)
        ->and($points[0]->isLocker())->toBeTrue()
        ->and($points[0]->available)->toBeTrue()
        ->and($points[1]->available)->toBeFalse();

    Http::assertSent(fn(Request $request): bool => xpathFor($request)->evaluate('count(//o:PartnerID)') === 0.0);
});

it('checks pickup days and orders a courier', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push(TestCase::soap('GetAvailablePickups', '<GetAvailablePickupsResult><Err>0</Err><ErrDes>OK</ErrDes><Data><AvailablePickupDay><Date>2026-11-05</Date><MinReadyDate>2026-11-05T08:00:00</MinReadyDate><MaxPickupDate>2026-11-05T16:00:00</MaxPickupDate><MinimumInterval>120</MinimumInterval></AvailablePickupDay></Data></GetAvailablePickupsResult>'))
        ->push(TestCase::soap('CallPickupNew', '<CallPickupNewResult><Err>0</Err><ErrDes>OK</ErrDes><Data>ZO/123/2026</Data></CallPickupNewResult>'))
        ->push(TestCase::soap('CallPickupNew', '<CallPickupNewResult><Err>1060</Err><ErrDes>Brak dostępnego terminu</ErrDes></CallPickupNewResult>')),
    ]);

    $address = new Contact('sklep@acme.pl', '500600700', '00-001', 'Warszawa', 'Prosta', '1', firstName: 'Jan', lastName: 'Nadawca', companyName: 'ACME');

    $days = OrlenPaczka::availablePickups($address, '2026-11-05 08:00');
    $order = OrlenPaczka::callPickup(['2100123123123'], $address, '2026-11-05 08:00', '2026-11-05 12:00', 'EXT-1');

    expect($days)->toHaveCount(1)
        ->and($days[0]['MinimumInterval'])->toBe('120')
        ->and($order)->toBe('ZO/123/2026')
        ->and(fn() => OrlenPaczka::callPickup(['1'], $address, 'now', 'tomorrow'))->toThrow(ApiException::class, 'Brak dostępnego terminu');

    Http::assertSent(function (Request $request): bool {
        $xml = xpathFor($request);

        return node($xml, '//o:CallPickupNew/o:PackList/o:string') === '2100123123123'
            && node($xml, '//o:CallPickupNew/o:ReadyDate') === '2026-11-05T08:00:00'
            && node($xml, '//o:CallPickupNew/o:PickupDate') === '2026-11-05T12:00:00'
            && node($xml, '//o:CallPickupNew/o:BuildingNo') === '1'
            && node($xml, '//o:CallPickupNew/o:PersonSurname') === 'Nadawca'
            && node($xml, '//o:CallPickupNew/o:ExternalNumber') === 'EXT-1';
    });
});

it('turns SOAP faults, HTTP errors and connection failures into exceptions', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::sequence()
        ->push('<?xml version="1.0"?><soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"><soap:Body><soap:Fault><faultcode>soap:Client</faultcode><faultstring>Server was unable to read request.</faultstring></soap:Fault></soap:Body></soap:Envelope>', 500)
        ->push(TestCase::soap('Ping', '<PingResult>pong</PingResult>'), 503),
    ]);

    try {
        OrlenPaczka::call('Ping');
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->getMessage())->toBe('ORLEN Paczka Ping failed: Server was unable to read request.')
            ->and($exception->httpStatus())->toBe(500)
            ->and($exception->isTemporary())->toBeFalse();
    }

    expect(fn() => OrlenPaczka::call('Ping'))->toThrow(ApiException::class, 'HTTP status 503');
});

it('reports connection failures and empty registrations', function (): void {
    Http::fake([TestCase::ENDPOINT => Http::response(labelResponse([], null))]);
    expect(fn() => OrlenPaczka::createParcels([new Parcel('XX-0', receiver())]))->toThrow(ApiException::class, 'no parcels');
});

it('reports connection failures', function (): void {
    Http::fake(fn() => throw new ConnectionException('timeout'));

    expect(fn() => OrlenPaczka::points())->toThrow(ApiException::class, 'Could not connect to ORLEN Paczka: timeout');
});

it('reads the configuration', function (): void {
    $config = OrlenPaczkaConfig::fromArray(['partner_id' => 'a', 'partner_key' => 'b']);

    expect($config->endpoint())->toBe('https://api.orlenpaczka.pl/WebServicePwRProd/WebServicePwR.asmx')
        ->and($config->labelFormat)->toBe('PDF10')
        ->and($config->sender)->toBeNull()
        ->and(OrlenPaczka::config()->sender?->postCode)->toBe('00-001')
        ->and(fn() => OrlenPaczkaConfig::fromArray([]))->toThrow(InvalidConfiguration::class, 'ORLEN_PACZKA_PARTNER_ID')
        ->and(fn() => OrlenPaczkaConfig::fromArray(['partner_id' => 'a']))->toThrow(InvalidConfiguration::class, 'ORLEN_PACZKA_PARTNER_KEY');
});
