<?php

return [
    'base_url'       => env('DGE_PAY_BASE_URL', 'https://api-dev.dgepay.net/dipon/v3'),
    'client_id'      => env('DGE_PAY_CLIENT_ID', ''),
    'api_key'        => env('DGE_PAY_API_KEY', ''),
    'secret_key'     => env('DGE_PAY_SECRET_KEY', ''),
    'redirect_url'   => null,
];
