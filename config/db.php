<?php

require_once __DIR__ . '/../includes/env.php';

$DB_HOST = trim((string) AyurVedamEnv::get('DB_HOST', ''));
$DB_USER = trim((string) AyurVedamEnv::get('DB_USER', ''));
$DB_PASS = (string) AyurVedamEnv::get('DB_PASS', '');
$DB_NAME = trim((string) AyurVedamEnv::get('DB_NAME', ''));

if ($DB_HOST === '' || $DB_USER === '' || $DB_NAME === '') {
    error_log('AyurVedam database configuration is incomplete.');
    http_response_code(500);
    exit('The application database is not configured.');
}

try {
    $conn = mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
} catch (Throwable $exception) {
    error_log('AyurVedam database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('The application database is temporarily unavailable.');
}

if (!$conn) {
    error_log('AyurVedam database connection failed: ' . mysqli_connect_error());
    http_response_code(500);
    exit('The application database is temporarily unavailable.');
}

if (!mysqli_set_charset($conn, 'utf8mb4')) {
    error_log('AyurVedam could not set the database connection charset.');
    http_response_code(500);
    exit('The application database is temporarily unavailable.');
}
