<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'paypal' => [
        'mode' => env('PAYPAL_MODE', 'sandbox'),
        'base_url' => env('PAYPAL_BASE_URL', 'https://api-m.sandbox.paypal.com'),
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'client_secret' => env('PAYPAL_CLIENT_SECRET'),
        'webhook_id' => env('PAYPAL_WEBHOOK_ID'),
    ],

    'coinbase' => [
        'api_key' => env('COINBASE_API_KEY'),
        'webhook_secret' => env('COINBASE_WEBHOOK_SECRET'),
    ],

    'discord' => [
        'webhook_url' => env('DISCORD_WEBHOOK_URL'),
        'invite_url' => env('DISCORD_INVITE_URL', 'https://discord.gg/aragon'),
    ],

    'vote' => [
        'arena_top100_secret' => env('VOTE_ARENA_TOP100_SECRET'),
        'rsps_list_secret' => env('VOTE_RSPS_LIST_SECRET'),
        'rspslist_secret' => env('VOTE_RSPSLIST_SECRET'), // rspslist.com, not rsps-list.com
    ],
    
    'wiki' => [
        'wiki_url' => env('WIKI_URL', 'https://aragon-wiki.pages.dev/'),
    ],

];