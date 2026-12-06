<?php

$defaultOrigins = array_values(array_filter([
    env('FRONTEND_URL'),
    env('ADMIN_URL'),
    'http://localhost:5173',
    'http://localhost:5174',
    'http://127.0.0.1:5173',
    'http://127.0.0.1:5174',
]));

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'logout'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $defaultOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    /*
    | Admin uses bearer tokens; frontend may use cookie SPA auth.
    | Credentials require explicit origins (never "*").
    */
    'supports_credentials' => true,

];
