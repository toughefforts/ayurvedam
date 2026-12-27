<?php

// The local .env file is the single source of reception credentials.
require_once __DIR__ . '/../includes/env.php';

return [
    'default_user_id' => AyurVedamEnv::get('RECEPTION_USER_ID', ''),
    'default_name' => AyurVedamEnv::get('RECEPTION_NAME', 'Reception Desk'),
    'default_email' => AyurVedamEnv::get('RECEPTION_EMAIL', ''),
    'default_password' => AyurVedamEnv::get('RECEPTION_PASSWORD', ''),
    'alert_email' => AyurVedamEnv::get('RECEPTION_ALERT_EMAIL', ''),
];
