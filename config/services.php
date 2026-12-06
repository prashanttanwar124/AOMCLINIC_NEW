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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'sms_gateway' => [
        'enabled' => (bool) env('SMS_GATEWAY_ENABLED', true),
        'base_url' => env('SMS_GATEWAY_BASE_URL', 'https://unify.smsgateway.center/SMSApi'),
        'user_id' => env('SMS_GATEWAY_USER_ID'),
        'password' => env('SMS_GATEWAY_PASSWORD'),
        'sender_id' => env('SMS_GATEWAY_SENDER_ID', 'AOMCLI'),
        'dlt_entity_id' => env('SMS_GATEWAY_DLT_ENTITY_ID', '1201159306998467057'),
        'followup_template_id' => env('SMS_GATEWAY_FOLLOWUP_TEMPLATE_ID', '1207161815896327624'),
        'otp_template_id' => env('SMS_GATEWAY_OTP_TEMPLATE_ID', '1207161962266223542'),
        'timeout' => (int) env('SMS_GATEWAY_TIMEOUT', 15),
    ],

];
