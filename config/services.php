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

    // SMS OTP (4.7). The key used to be hard-coded in Msg91OtpService.
    'msg91' => [
        'auth_key'        => env('MSG91_AUTH_KEY'),
        'otp_template_id' => env('MSG91_OTP_TEMPLATE_ID'),
        // Off outside production unless explicitly enabled, so local and
        // test runs never text real numbers; the OTP is logged instead.
        'send_sms'        => env('MSG91_SEND_SMS', env('APP_ENV') === 'production'),
    ],

    // AI calls to sellers who have not priced an RFQ (Setting → AI Call to
    // Seller). No call is placed until all of these are set.
    'sarvam' => [
        'base_url'          => env('SARVAM_BASE_URL', 'https://apps.sarvam.ai/api'),
        'api_key'           => env('SARVAM_API_KEY'),
        'org_id'            => env('SARVAM_ORG_ID'),
        'workspace_id'      => env('SARVAM_WORKSPACE_ID'),
        'app_id'            => env('SARVAM_APP_ID'),
        // A committed version of the agent, never a draft.
        'app_version'       => env('SARVAM_APP_VERSION'),
        'connection_id'     => env('SARVAM_CONNECTION_ID'),
        'phone_number'      => env('SARVAM_PHONE_NUMBER'),
        // Public https URL of /api/v2/webhooks/sarvam/calls. Leave empty on a
        // local machine: results are then polled once a minute.
        'webhook_url'       => env('SARVAM_WEBHOOK_URL'),
        // Turn on only when the agent version above has the call_ref variable and
        // an on_start tool posting it to /api/v2/webhooks/sarvam/calls/answered.
        'live_status'       => (bool) env('SARVAM_LIVE_STATUS', false),
        'max_calls_per_run' => (int) env('SARVAM_MAX_CALLS_PER_RUN', 10),
        // Sellers who are never rung. User 1 is Biznie itself.
        'excluded_user_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('SARVAM_EXCLUDED_USER_IDS', '1'))
        ))),
    ],

];
