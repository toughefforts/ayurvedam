<?php

require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/reception_auth.php';

if (!admin_is_logged_in() && !reception_is_logged_in()) {
    http_response_code(403);
    exit('You are not allowed to view this file.');
}

$uploadRoots = [
    'identity' => [
        __DIR__ . '/../uploads/identity_proofs',
        ['jpg', 'jpeg', 'png', 'pdf'],
    ],
    'appointment' => [
        __DIR__ . '/../uploads/appointment_documents',
        ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'],
    ],
    'donation' => [
        __DIR__ . '/../assets/uploads',
        ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
    ],
];

$kind = strtolower(trim((string) ($_GET['type'] ?? '')));
$filename = trim((string) ($_GET['file'] ?? ''));

if (!isset($uploadRoots[$kind]) || $filename === '' || basename($filename) !== $filename) {
    http_response_code(404);
    exit('File not found.');
}

[$rootPath, $allowedExtensions] = $uploadRoots[$kind];
$root = realpath($rootPath);
$extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$path = $root !== false ? realpath($root . DIRECTORY_SEPARATOR . $filename) : false;

if (
    $root === false
    || $path === false
    || !is_file($path)
    || !is_readable($path)
    || !in_array($extension, $allowedExtensions, true)
    || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0
) {
    http_response_code(404);
    exit('File not found.');
}

$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime = $finfo ? finfo_file($finfo, $path) : false;
if ($finfo) {
    finfo_close($finfo);
}

$allowedMimes = [
    'jpg' => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png' => ['image/png'],
    'webp' => ['image/webp'],
    'pdf' => ['application/pdf', 'application/x-pdf'],
    'doc' => ['application/msword'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
];

if (!is_string($mime) || !in_array($mime, $allowedMimes[$extension] ?? [], true)) {
    http_response_code(404);
    exit('File not found.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: inline; filename="' . rawurlencode($filename) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
readfile($path);
