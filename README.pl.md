# Laravel ORLEN Paczka

[![tests](https://github.com/beziworld/laravel-orlen-paczka/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-orlen-paczka/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-orlen-paczka.svg)](https://packagist.org/packages/beziworld/laravel-orlen-paczka)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-orlen-paczka.svg)](LICENSE.md)

Klient API [ORLEN Paczka](https://www.orlenpaczka.pl) (dawniej Paczka w RUCHu) dla Laravela:

- nadawanie paczek z etykietami (PDF, PDF 10x15, EPL, ZPL), do 50 paczek w jednym wywołaniu
- duplikaty etykiet, protokoły przekazania i anulowanie
- śledzenie: ostatni status i pełna historia
- pełna lista punktów odbioru i automatów ORLEN Paczka
- zamawianie kuriera
- SOAP bez `ext-soap`: żądania idą przez klienta HTTP Laravela, więc można je symulować w testach

[English documentation](README.md)

## Instalacja

```bash
composer require beziworld/laravel-orlen-paczka
php artisan vendor:publish --tag=orlen-paczka-config   # opcjonalnie
```

```dotenv
ORLEN_PACZKA_PARTNER_ID=...       # nadaje opiekun handlowy ORLEN Paczki
ORLEN_PACZKA_PARTNER_KEY=...
ORLEN_PACZKA_SANDBOX=false        # true = api-test.orlenpaczka.pl (osobne dane dostępowe)
ORLEN_PACZKA_LABEL_FORMAT=PDF10   # PDF | PDF10 | EPL | ZPL | ZPL_300DPI

ORLEN_PACZKA_SENDER_EMAIL=sklep@acme.pl
ORLEN_PACZKA_SENDER_COMPANY=ACME
ORLEN_PACZKA_SENDER_STREET=Prosta
ORLEN_PACZKA_SENDER_BUILDING_NUMBER=1
ORLEN_PACZKA_SENDER_CITY=Warszawa
ORLEN_PACZKA_SENDER_POST_CODE=00-001
ORLEN_PACZKA_SENDER_PHONE=500600700
```

## Nadanie paczki

```php
use Beziworld\OrlenPaczka\Data\Contact;
use Beziworld\OrlenPaczka\Data\Parcel;
use Beziworld\OrlenPaczka\Facades\OrlenPaczka;

$shipment = OrlenPaczka::createParcel(new Parcel(
    destinationCode: 'XX-142450-00-00',     // punkt lub automat wybrany przez klienta
    receiver: new Contact('anna@example.com', '600700800', '30-001', 'Kraków', firstName: 'Anna', lastName: 'Kowalska'),
    boxSize: 'M',                           // S, M lub L; wymagane dla automatów
    senderReference: 'ZAMOWIENIE-1',        // drukowane na etykiecie
));

$parcel = $shipment->parcels[0];
$parcel->packCode;            // 13-cyfrowy numer paczki
$parcel->destinationCode;     // ostateczny punkt (może się zmienić, zob. destinationChanged())
$parcel->trackingUrl();
Storage::put("etykiety/{$parcel->packCode}.pdf", $shipment->label);
```

`createParcels()` nadaje do 50 paczek naraz i raportuje błędy dla każdej paczki osobno (`$shipment->failed()`), zamiast
rzucać wyjątek. Etykiety są ważne 14 dni; paczki nienadane w tym czasie są anulowane automatycznie. ORLEN Paczka nie
oferuje już pobrania ani ubezpieczenia, więc pakiet nie wysyła tych pól.

## Śledzenie, punkty i inne

```php
$status = OrlenPaczka::status($parcel->packCode);   // TrackingEvent: code, description, occurredAt
$status->isWaitingAtPoint();                        // 690
$status->isCollected();                             // 1000, 1100, 1200

OrlenPaczka::history($parcel->packCode);            // pełna historia z ostatnich 90 dni

$points = OrlenPaczka::points();                    // list<Point>: code, type (APM, PKN, ...), adres, współrzędne
Cache::put('orlen-points', $points, now()->addDay());   // lista zmienia się codziennie; odświeżaj po 06:00

OrlenPaczka::labels([$parcel->packCode]);           // duplikaty etykiet
OrlenPaczka::protocol([$parcel->packCode]);         // protokół przekazania (PDF)
OrlenPaczka::cancel($parcel->packCode);

$address = new Contact('sklep@acme.pl', '500600700', '00-001', 'Warszawa', 'Prosta', '1', firstName: 'Jan', lastName: 'Nowak', companyName: 'ACME');
OrlenPaczka::availablePickups($address, now());
OrlenPaczka::callPickup([$parcel->packCode], $address, readyDate: now(), pickupDate: now()->addHours(4));
```

ORLEN Paczka zwraca czas lokalny (polski), mimo że kończy go literą „Z”; pakiet interpretuje go w strefie Europe/Warsaw.

## Śledzenie statusów

ORLEN Paczka nie wysyła webhooków ze statusami, więc `orlen-paczka:track` odpytuje `GiveMePackStatus` i wysyła event
`ShipmentStatusChanged`, gdy kod statusu (`Trans`) paczki się zmieni (pierwsze sprawdzenie paczki też wysyła event).
Ostatnio widziany status jest trzymany w cache (`ORLEN_PACZKA_TRACKING_CACHE_STORE`, `ORLEN_PACZKA_TRACKING_TTL`
w sekundach, domyślnie 30 dni). Błąd jednej paczki jest raportowany, a pozostałe są sprawdzane dalej; komenda kończy
się wtedy kodem błędu.

```bash
php artisan orlen-paczka:track 2100123123123 2100123123124
```

Bez argumentów komenda śledzi kody paczek zwrócone przez resolver ustawiony w `orlen-paczka.tracking.resolver` (klasa
wywoływalna rozwiązywana z kontenera):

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
```

## Testy w aplikacji

`OrlenPaczka::fake()` odpowiada na wywołania SOAP przygotowanymi kopertami dobranymi według operacji, więc w testach
działa prawdziwy klient i parsowanie DataSetów, bez połączenia z siecią. Asercje widzą tylko zapytania do ORLEN Paczka.

```php
use Beziworld\OrlenPaczka\Facades\OrlenPaczka;

OrlenPaczka::fake();   // paczka 2100123123123 z etykietą PDF, status 1000 (odebrana), kurier ZO/123/2026
OrlenPaczka::fake(['GiveMePackStatus' => '<GiveMePackStatusResult>...</GiveMePackStatusResult>']);   // nadpisanie

OrlenPaczka::assertShipmentCreated(fn (string $soapBody) => str_contains($soapBody, 'ORDER-1001'));
OrlenPaczka::assertLabelRequested('2100123123123');
OrlenPaczka::assertPickupOrdered();
OrlenPaczka::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** błędy połączenia, HTTP 429 i 5xx operacji tylko do odczytu (statusy, historia, duplikaty etykiet,
  punkty, dni odbioru) są ponawiane z rosnącym opóźnieniem (`ORLEN_PACZKA_RETRY_ATTEMPTS=3`,
  `ORLEN_PACZKA_RETRY_SLEEP=200` ms, `1` wyłącza). Błędy SOAP (Fault) są odpowiedzią usługi i nie są ponawiane.
  Rejestracja i anulowanie paczek, zamawianie kuriera i generowanie protokołów nigdy nie są ponawiane.
- **Logi:** `ORLEN_PACZKA_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego
  zapytania. Treść SOAP (z kluczem partnera), nagłówki i odpowiedzi nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan orlen-paczka:ping` weryfikuje dane dostępowe zapytaniem o dni odbioru
  kuriera pod adresem nadawcy, tylko do odczytu.
- **About:** `php artisan about` pokazuje środowisko, obecność danych dostępowych, resolver śledzenia i kanał logów.

## Błędy

API zgłasza błędy kodami `<Err>`, rzucanymi jako `ApiException` z `errorCode()` (np. `205` nieznana paczka, `202` nie
można anulować, `401` błędne dane dostępowe) oraz `isTemporary()` dla `999`. SOAP fault, błędy HTTP i błędy połączenia
również trafiają do `ApiException`, a brak danych dostępowych lub nadawcy do `InvalidConfiguration`.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (poziom 8), pest
```

## Autor

Pakiet tworzy i rozwija **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu), [biuro@beziworld.eu](mailto:biuro@beziworld.eu).
Potrzebujesz integracji wysyłek dla swojego sklepu? Zapraszam do kontaktu przez [beziworld.eu](https://beziworld.eu).

## Licencja

MIT. Pakiet nie jest powiązany z ORLEN.
