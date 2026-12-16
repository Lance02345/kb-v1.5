<?php

return [
    // The address shown in Nexura Developer Studio: https://your-subdomain.nexuraafrica.biz/api
    'base_url' => env('TUMA_BASE_URL'),
    'api_key' => env('TUMA_API_KEY'),
    // Must be public https and must not redirect.
    'callback_url' => env('TUMA_CALLBACK_URL') ?: env('APP_URL') . '/webhook/tuma',
];
