# Laravel ORLEN Paczka

[![tests](https://github.com/beziworld/laravel-orlen-paczka/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-orlen-paczka/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-orlen-paczka.svg)](https://packagist.org/packages/beziworld/laravel-orlen-paczka)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-orlen-paczka.svg)](LICENSE.md)

[ORLEN Paczka](https://www.orlenpaczka.pl) (formerly Paczka w RUCHu) API client for Laravel:

- parcel registration with labels (PDF, PDF 10x15, EPL, ZPL), up to 50 parcels per call
- label duplicates, handover protocols and cancellation
- tracking: latest status and full history
- the full list of pickup points and ORLEN lockers
- courier pickups
- SOAP without `ext-soap`: requests go through the Laravel HTTP client, so they can be faked in tests

[Polska wersja dokumentacji](README.pl.md)

## Installation

```bash
composer require beziworld/laravel-orlen-paczka
php artisan vendor:publish --tag=orlen-paczka-config   # optional
```

```dotenv
ORLEN_PACZKA_PARTNER_ID=...       # issued by an ORLEN Paczka sales representative
ORLEN_PACZKA_PARTNER_KEY=...
ORLEN_PACZKA_SANDBOX=false        # true = api-test.orlenpaczka.pl (separate credentials)
ORLEN_PACZKA_LABEL_FORMAT=PDF10   # PDF | PDF10 | EPL | ZPL | ZPL_300DPI

ORLEN_PACZKA_SENDER_EMAIL=shop@acme.pl
ORLEN_PACZKA_SENDER_COMPANY=ACME
ORLEN_PACZKA_SENDER_STREET=Prosta
ORLEN_PACZKA_SENDER_BUILDING_NUMBER=1
ORLEN_PACZKA_SENDER_CITY=Warszawa
ORLEN_PACZKA_SENDER_POST_CODE=00-001
ORLEN_PACZKA_SENDER_PHONE=500600700
```

## Send a parcel

```php
use Beziworld\OrlenPaczka\Data\Contact;
use Beziworld\OrlenPaczka\Data\Parcel;
use Beziworld\OrlenPaczka\Facades\OrlenPaczka;

$shipment = OrlenPaczka::createParcel(new Parcel(
    destinationCode: 'XX-142450-00-00',     // point or locker chosen by the customer
    receiver: new Contact('anna@example.com', '600700800', '30-001', 'Kraków', firstName: 'Anna', lastName: 'Kowalska'),
    boxSize: 'M',                           // S, M or L; required for lockers
    senderReference: 'ORDER-1',             // printed on the label
));

$parcel = $shipment->parcels[0];
$parcel->packCode;            // 13-digit parcel number
$parcel->destinationCode;     // final point (it may change, see destinationChanged())
$parcel->trackingUrl();
Storage::put("labels/{$parcel->packCode}.pdf", $shipment->label);
```

`createParcels()` registers up to 50 parcels in one call and reports failures per parcel (`$shipment->failed()`)
instead of throwing. Labels are valid for 14 days; parcels not posted in that time are cancelled automatically.
ORLEN Paczka no longer offers cash on delivery or insurance, so the package does not send those fields.

## Tracking, points and more

```php
$status = OrlenPaczka::status($parcel->packCode);   // TrackingEvent: code, description, occurredAt
$status->isWaitingAtPoint();                        // 690
$status->isCollected();                             // 1000, 1100, 1200

OrlenPaczka::history($parcel->packCode);            // full history, last 90 days

$points = OrlenPaczka::points();                    // list<Point>: code, type (APM, PKN, ...), address, coordinates
Cache::put('orlen-points', $points, now()->addDay());   // the list changes daily; refresh after 06:00

OrlenPaczka::labels([$parcel->packCode]);           // duplicate labels
OrlenPaczka::protocol([$parcel->packCode]);         // handover protocol (PDF)
OrlenPaczka::cancel($parcel->packCode);

$address = new Contact('shop@acme.pl', '500600700', '00-001', 'Warszawa', 'Prosta', '1', firstName: 'Jan', lastName: 'Nowak', companyName: 'ACME');
OrlenPaczka::availablePickups($address, now());
OrlenPaczka::callPickup([$parcel->packCode], $address, readyDate: now(), pickupDate: now()->addHours(4));
```

Times returned by ORLEN Paczka are Polish local time even though they end with "Z"; the package parses them in
Europe/Warsaw.

## Status tracking

ORLEN Paczka has no status webhook, so `orlen-paczka:track` polls `GiveMePackStatus` and dispatches
`ShipmentStatusChanged` whenever the status code (`Trans`) of a parcel changes (the first check of a parcel dispatches
too). The last seen status is kept in the cache (`ORLEN_PACZKA_TRACKING_CACHE_STORE`, `ORLEN_PACZKA_TRACKING_TTL`
seconds, 30 days by default). An error for one parcel is reported and the others are still checked; the command then
exits with a failure code.

```bash
php artisan orlen-paczka:track 2100123123123 2100123123124
```

Without arguments the command tracks the parcel codes returned by a resolver configured in
`orlen-paczka.tracking.resolver` (an invokable class resolved from the container):

```php
// config/orlen-paczka.php: 'tracking' => ['resolver' => App\Shipping\UndeliveredOrlenParcels::class, ...],
final class UndeliveredOrlenParcels
{
    public function __invoke(): iterable
    {
        return Order::query()->whereNotNull('orlen_pack_code')->whereNull('delivered_at')
            ->where('shipped_at', '>=', now()->subDays(30))->pluck('orlen_pack_code');
    }
}

// routes/console.php
Schedule::command('orlen-paczka:track')->everyThirtyMinutes()->withoutOverlapping();

// a listener
Event::listen(function (Beziworld\OrlenPaczka\Events\ShipmentStatusChanged $event) {
    if ($event->isDelivered()) {   // collected by the receiver
        Order::where('orlen_pack_code', $event->trackingNumber)->update(['delivered_at' => $event->event->occurredAt]);
    }
});
```

## Testing your application

`OrlenPaczka::fake()` answers SOAP calls with canned envelopes chosen by operation, so the real client and DataSet
parsing run in your tests without network access. Assertions see only requests sent to ORLEN Paczka.

```php
use Beziworld\OrlenPaczka\Facades\OrlenPaczka;

OrlenPaczka::fake();   // parcel 2100123123123 with a PDF label, status 1000 (collected), pickup ZO/123/2026
OrlenPaczka::fake(['GiveMePackStatus' => '<GiveMePackStatusResult>...</GiveMePackStatusResult>']);   // override

$this->post('/orders/1001/ship');

OrlenPaczka::assertShipmentCreated(fn (string $soapBody) => str_contains($soapBody, 'ORDER-1001'));
OrlenPaczka::assertLabelRequested('2100123123123');
OrlenPaczka::assertPickupOrdered();
OrlenPaczka::assertSentCount(3);
OrlenPaczka::assertNothingSent();
```

## Reliability and diagnostics

- **Retries:** connection errors, HTTP 429 and 5xx responses of read-only operations (statuses, history, duplicate
  labels, points, pickup days) are retried with an exponential delay (`ORLEN_PACZKA_RETRY_ATTEMPTS=3`,
  `ORLEN_PACZKA_RETRY_SLEEP=200` ms, `1` disables it). SOAP faults are answers, not transient failures, and are not
  repeated. Registering and cancelling parcels, ordering pickups and generating protocols are never retried.
- **Logging:** set `ORLEN_PACZKA_LOG_CHANNEL` to a log channel to record the method, URL, status and duration of every
  request. SOAP bodies (which carry the partner key), headers and responses are never logged.
- **Health check:** `php artisan orlen-paczka:ping` verifies the credentials with a read-only lookup of the courier
  pickup days at the configured sender address.
- **About:** `php artisan about` shows the environment, whether credentials are set, the tracking resolver and the log
  channel.

## Errors

The API reports errors through `<Err>` codes, thrown as `ApiException` with `errorCode()` (for example `205` unknown
parcel, `202` cannot be cancelled, `401` invalid credentials) and `isTemporary()` for `999`. SOAP faults, HTTP errors
and connection failures are thrown as `ApiException` too; missing credentials or sender as `InvalidConfiguration`.

## Development

```bash
composer install
composer ci   # pint --test, phpstan (level 8), pest
```

## Author

Created and maintained by **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Issues: [GitHub issues](https://github.com/beziworld/laravel-orlen-paczka/issues)

Need a shipping integration for your shop? Get in touch through [beziworld.eu](https://beziworld.eu).

### Other packages by the author

[laravel-inpost](https://github.com/beziworld/laravel-inpost) ·
[laravel-dpd](https://github.com/beziworld/laravel-dpd) ·
[laravel-dhl-parcel](https://github.com/beziworld/laravel-dhl-parcel) ·
[laravel-furgonetka](https://github.com/beziworld/laravel-furgonetka) ·
[laravel-apaczka](https://github.com/beziworld/laravel-apaczka)

## License

MIT. See [LICENSE.md](LICENSE.md). This package is not affiliated with ORLEN.
