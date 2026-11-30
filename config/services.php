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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gemini' => [
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    ],

    'groq' => [
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-120b'),
    ],

    'archive_ocr' => [
        'tesseract_binary' => env('TESSERACT_BINARY', 'tesseract'),
        'tessdata_dir' => env('TESSDATA_DIR'),
        'pdftoppm_binary' => env('PDFTOPPM_BINARY', 'pdftoppm'),
        'language' => env('TESSERACT_LANGUAGE', 'ind'),
        'minimum_text_chars' => (int) env('ARCHIVE_OCR_MIN_TEXT_CHARS', 30),
        'process_timeout' => (int) env('ARCHIVE_OCR_PROCESS_TIMEOUT', 120),
    ],

];
