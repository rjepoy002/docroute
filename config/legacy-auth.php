<?php

return [
    'host' => env('LEGACY_AUTH_DB_HOST', '127.0.0.1'),
    'port' => env('LEGACY_AUTH_DB_PORT', 3306),
    'username' => env('LEGACY_AUTH_DB_USERNAME'),
    'password' => env('LEGACY_AUTH_DB_PASSWORD'),
    'mail_enabled' => env('LEGACY_AUTH_MAIL_ENABLED', false),
];
