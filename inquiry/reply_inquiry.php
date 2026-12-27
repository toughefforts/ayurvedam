<?php

require_once __DIR__ . '/../includes/session.php';

if (!function_exists('inquiry_route_app_root')) {
    function inquiry_route_app_root(): string
    {
        $documentRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
        $projectRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));

        if ($documentRoot !== '' && $projectRoot !== '' && stripos($projectRoot, $documentRoot) === 0) {
            $relativePath = trim(substr($projectRoot, strlen($documentRoot)), '/');
            return $relativePath === '' ? '' : '/' . $relativePath;
        }

        return '';
    }
}

if (!function_exists('inquiry_route_redirect')) {
    function inquiry_route_redirect(string $path): void
    {
        header('Location: ' . inquiry_route_app_root() . $path);
        exit;
    }
}

if (!empty($_SESSION['admin_user_id'])) {
    $_SESSION['admin_panel_initial_section'] = 'messages';
    inquiry_route_redirect('/admin_panel');
}

if (!empty($_SESSION['reception_user_id'])) {
    $_SESSION['reception_panel_initial_section'] = 'messages';
    inquiry_route_redirect('/reception_panel');
}

$_SESSION['error'] = 'Please open the Messages section from the admin or reception panel to reply to inquiries.';
inquiry_route_redirect('/contact');
