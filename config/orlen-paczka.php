<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    |
    | PartnerID and PartnerKey issued by an ORLEN Paczka sales representative.
    | The test environment (api-test.orlenpaczka.pl) has its own credentials.
    |
    */

    'partner_id' => env('ORLEN_PACZKA_PARTNER_ID'),

    'partner_key' => env('ORLEN_PACZKA_PARTNER_KEY'),

    'sandbox' => (bool) env('ORLEN_PACZKA_SANDBOX', false),

    'timeout' => (int) env('ORLEN_PACZKA_TIMEOUT', 60),

    /*
    |--------------------------------------------------------------------------
    | Labels and sender
    |--------------------------------------------------------------------------
    |
    | Label format: PDF (A6 on A4), PDF10 (10x15 cm), EPL, ZPL or ZPL_300DPI.
    | The sender is used when a parcel does not define its own.
    |
    */

    'label_format' => env('ORLEN_PACZKA_LABEL_FORMAT', 'PDF10'),

    'sender' => [
        'email' => env('ORLEN_PACZKA_SENDER_EMAIL'),
        'first_name' => env('ORLEN_PACZKA_SENDER_FIRST_NAME'),
        'last_name' => env('ORLEN_PACZKA_SENDER_LAST_NAME'),
        'company_name' => env('ORLEN_PACZKA_SENDER_COMPANY'),
        'street' => env('ORLEN_PACZKA_SENDER_STREET'),
        'building_number' => env('ORLEN_PACZKA_SENDER_BUILDING_NUMBER'),
        'flat_number' => env('ORLEN_PACZKA_SENDER_FLAT_NUMBER'),
        'city' => env('ORLEN_PACZKA_SENDER_CITY'),
        'post_code' => env('ORLEN_PACZKA_SENDER_POST_CODE'),
        'phone' => env('ORLEN_PACZKA_SENDER_PHONE'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of read-only operations
    | (statuses, history, duplicate labels, points, pickup days) are retried
    | with an exponential delay (attempts is the total number of tries, 1
    | disables retrying). SOAP faults are answers of the service and are not
    | repeated. Registering and cancelling parcels, ordering pickups and
    | generating protocols are never retried, because the API offers no
    | idempotency key for them.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('ORLEN_PACZKA_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('ORLEN_PACZKA_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('ORLEN_PACZKA_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Status tracking
    |--------------------------------------------------------------------------
    |
    | The "orlen-paczka:track" command dispatches ShipmentStatusChanged when
    | the status of a parcel changes. Without arguments it tracks the parcel
    | codes returned by the resolver: an invokable class, resolved from the
    | container, returning an iterable of codes (e.g. of undelivered orders).
    | The last seen status is kept in the cache store for "ttl" seconds.
    |
    */

    'tracking' => [
        'resolver' => null,
        'cache_store' => env('ORLEN_PACZKA_TRACKING_CACHE_STORE'),
        'ttl' => (int) env('ORLEN_PACZKA_TRACKING_TTL', 60 * 60 * 24 * 30),
    ],

];
