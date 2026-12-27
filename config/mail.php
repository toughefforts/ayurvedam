<?php

// Mail credentials stay in the ignored local .env file.
require_once __DIR__ . '/../includes/env.php';

return [
    'from_email' => AyurVedamEnv::get('MAIL_FROM_EMAIL', 'no-reply@ayurvedam.local'),
    'from_name' => AyurVedamEnv::get('MAIL_FROM_NAME', 'AyurVedam'),
    'reply_to' => AyurVedamEnv::get('MAIL_REPLY_TO', 'support@ayurvedam.local'),
    'smtp' => [
        'enabled' => strtolower((string) AyurVedamEnv::get('MAIL_SMTP_ENABLED', 'false')) === 'true',
        'host' => AyurVedamEnv::get('MAIL_SMTP_HOST', ''),
        'port' => (int) AyurVedamEnv::get('MAIL_SMTP_PORT', '587'),
        'username' => AyurVedamEnv::get('MAIL_SMTP_USERNAME', ''),
        'password' => AyurVedamEnv::get('MAIL_SMTP_PASSWORD', ''),
        'encryption' => AyurVedamEnv::get('MAIL_SMTP_ENCRYPTION', 'tls'),
    ],
];
