<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../others/messages.php';

function inquiry_app_root(): string
{
    $documentRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $projectRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));

    if ($documentRoot !== '' && $projectRoot !== '' && stripos($projectRoot, $documentRoot) === 0) {
        $relativePath = trim(substr($projectRoot, strlen($documentRoot)), '/');
        return $relativePath === '' ? '' : '/' . $relativePath;
    }

    return '';
}

function inquiry_redirect_url(string $path): string
{
    return inquiry_app_root() . $path;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ' . inquiry_redirect_url('/contact'));
    exit;
}

if (!csrf_valid($_POST['csrf_token'] ?? '', 'public_forms')) {
    http_response_code(403);
    exit('Your inquiry form expired. Reload the page and try again.');
}

messages_ensure_schema($conn);

$name = trim((string) ($_POST['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$subject = trim((string) ($_POST['subject'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));

$_SESSION['contact_inquiry_old'] = [
    'name' => $name,
    'email' => $email,
    'message' => $message,
];

if ($name === '' || $email === '' || $message === '') {
    $_SESSION['error'] = 'Please fill in your name, email, and inquiry message.';
    header('Location: ' . inquiry_redirect_url('/contact'));
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['error'] = 'Please enter a valid email address.';
    header('Location: ' . inquiry_redirect_url('/contact'));
    exit;
}

if ($subject === '') {
    $subject = 'Website Inquiry';
}

if ($phone !== '') {
    $phone = preg_replace('/[^0-9+\-\s()]/', '', $phone) ?? '';
}

$createdAt = date('Y-m-d H:i:s');
$stmt = mysqli_prepare(
    $conn,
    "INSERT INTO inquiries (name, email, phone, subject, message, status, created_at)
     VALUES (?, ?, ?, ?, ?, 'new', ?)"
);

if (!$stmt) {
    $_SESSION['error'] = 'Your inquiry could not be submitted right now. Please try again.';
    header('Location: ' . inquiry_redirect_url('/contact'));
    exit;
}

mysqli_stmt_bind_param($stmt, 'ssssss', $name, $email, $phone, $subject, $message, $createdAt);
$saved = mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

if (!$saved) {
    $_SESSION['error'] = 'Your inquiry could not be submitted right now. Please try again.';
    header('Location: ' . inquiry_redirect_url('/contact'));
    exit;
}

unset($_SESSION['contact_inquiry_old']);
$_SESSION['success'] = 'Your inquiry has been submitted successfully. Our team will reply soon.';

header('Location: ' . inquiry_redirect_url('/contact'));
exit;
