<?php

return [
    'gateway' => env('PAYMENT_STATUS_URL'),
    'token' => env('PAYMENT_STATUS_TOKEN'),
    'live' => env('LIVE_NOTIFICATIONS', false),
];
