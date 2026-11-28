<?php

$proxies = env('TRUSTED_PROXIES', '127.0.0.1,::1');

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Reverse Proxies
    |--------------------------------------------------------------------------
    |
    | Specify the IP addresses / CIDRs of trusted reverse proxies (e.g. local
    | Nginx, Caddy, or "*" when strictly behind a managed edge proxy). Kept in
    | config so `php artisan config:cache` and Octane/RoadRunner preserve it
    | across worker state flushes.
    |
    */

    'proxies' => is_string($proxies) && trim($proxies) === '' ? null : $proxies,

];

