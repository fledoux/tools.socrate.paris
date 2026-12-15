<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'google_workspace' => [
        'credentials_path' => env('GOOGLE_WORKSPACE_CREDENTIALS_PATH'),
        'domain' => env('GOOGLE_WORKSPACE_DOMAIN'),
        'directory_admin' => env('GOOGLE_WORKSPACE_DIRECTORY_ADMIN'),
        'oauth_client_id' => env('GOOGLE_OAUTH_CLIENT_ID'),
        'oauth_client_secret' => env('GOOGLE_OAUTH_CLIENT_SECRET'),
    ],

    'odoo_helpdesk' => [
        'url' => env('ODOO_URL'),
        'database' => env('ODOO_DATABASE'),
        'api_key' => env('ODOO_API_KEY'),
        'team_name' => env('ODOO_HELPDESK_TEAM_NAME', 'Support Socrate'),
        'team_id' => env('ODOO_HELPDESK_TEAM_ID'),
    ],

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'token' => env('AWS_SESSION_TOKEN'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
