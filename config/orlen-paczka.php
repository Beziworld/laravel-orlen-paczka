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

];
