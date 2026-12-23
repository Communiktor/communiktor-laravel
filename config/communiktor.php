<?php

return [
    // From your dashboard, API keys.
    'key' => env('COMMUNIKTOR_API_KEY'),

    // The number that sends when a message names none: its identifier, such as BUV3WTC.
    'instance' => env('COMMUNIKTOR_INSTANCE'),

    // Signs the events you receive: on the page of the number, under the webhook URL.
    'webhook_secret' => env('COMMUNIKTOR_WEBHOOK_SECRET'),

    'url' => env('COMMUNIKTOR_URL', 'https://api.communiktor.com'),

    // Seconds to wait for an answer.
    'timeout' => env('COMMUNIKTOR_TIMEOUT', 30),
];
