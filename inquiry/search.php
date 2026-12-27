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

$searchTerm = trim((string) (
    $_REQUEST['message_search_term']
    ?? $_REQUEST['search']
    ?? $_REQUEST['q']
    ?? ''
));

if (!empty($_SESSION['admin_user_id'])) {
    $_SESSION['admin_panel_initial_section'] = 'messages';

    if ($searchTerm !== '') {
        $_SESSION['admin_panel_message_search_term'] = $searchTerm;
    } else {
        unset($_SESSION['admin_panel_message_search_term']);
    }

    inquiry_route_redirect('/admin_panel');
}

if (!empty($_SESSION['reception_user_id'])) {
    $_SESSION['reception_panel_initial_section'] = 'messages';

    if ($searchTerm !== '') {
        $_SESSION['reception_panel_message_search_term'] = $searchTerm;
    } else {
        unset($_SESSION['reception_panel_message_search_term']);
    }

    inquiry_route_redirect('/reception_panel');
}

$_SESSION['error'] = 'Please login to the admin or reception panel to search inquiries.';
inquiry_route_redirect('/contact');
