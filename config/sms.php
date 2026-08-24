<?php

return [
    'provider' => env('SMS_PROVIDER', 'custom'),
    'api_key' => env('SMS_API_KEY'),
    'system_id' => env('SMS_SYSTEM_ID'),
    'gateway_url' => env('SMS_GATEWAY_URL'),
    'mobile_service_id' => env('SMS_MOBILE_SERVICE_ID', '2132'),
    'sender_id' => env('SMS_SENDER_ID', '15200'),
    'sender_name' => env('SMS_SENDER_NAME', env('APP_NAME', 'OpsCore')),
    'timeout' => env('SMS_TIMEOUT', 20),
];
