<?php
return [
    'enabled' => env('DOKU_ENABLED', false),
    // This adapter deliberately supports sandbox only.
    'client_id' => env('DOKU_CLIENT_ID'),
    'secret_key' => env('DOKU_SECRET_KEY'),
    'private_key_path' => env('DOKU_PRIVATE_KEY_PATH'),
    'merchant_id' => env('DOKU_MERCHANT_ID'),
    'terminal_id' => env('DOKU_TERMINAL_ID'),
    'postal_code' => env('DOKU_POSTAL_CODE'),
];
