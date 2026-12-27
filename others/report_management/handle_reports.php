<?php

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Location: ../admin_panel');
    exit;
}

// Ensure we're in the correct context
if (!defined('RM_PROCESS_ONLY')) {
    require_once __DIR__ . '/report_management.php';
}

// Make database connection available
global $conn;

$action = trim((string) ($_POST['panel_action'] ?? ''));

// Handle delete report operations from embedded form
if (in_array($action, ['delete_report_search', 'delete_report_preview', 'delete_report_confirm'], true)) {
    // Include the delete_reports.php file to handle the operation
    if (!defined('RM_PROCESS_ONLY')) {
        define('RM_PROCESS_ONLY', true);
    }
    require_once __DIR__ . '/delete_reports.php';
    exit;
}

if ($action === 'report_search') {
    $searchTerm = trim((string) ($_POST['report_search_term'] ?? ''));
    $_SESSION['admin_panel_report_search_term'] = $searchTerm;
    $_SESSION['admin_panel_initial_section'] = 'reports';
    $_SESSION['admin_panel_initial_feature'] = 'search-report';
    exit;
}

if ($action === 'report_search_clear') {
    unset($_SESSION['admin_panel_report_search_term']);
    $_SESSION['admin_panel_initial_section'] = 'reports';
    $_SESSION['admin_panel_initial_feature'] = 'search-report';
    exit;
}

if ($action === 'report_add') {
    $_SESSION['admin_panel_initial_section'] = 'reports';
    $_SESSION['admin_panel_initial_feature'] = 'add-report';
    exit;
}

if ($action === 'report_delete') {
    $_SESSION['admin_panel_initial_section'] = 'reports';
    $_SESSION['admin_panel_initial_feature'] = 'delete-report';
    exit;
}

if ($action === 'report_edit') {
    $_SESSION['admin_panel_initial_section'] = 'reports';
    $_SESSION['admin_panel_initial_feature'] = 'edit-report';
    exit;
}

if ($action === 'report_view') {
    $_SESSION['admin_panel_initial_section'] = 'reports';
    $_SESSION['admin_panel_initial_feature'] = 'view-report';
    exit;
}

if ($action === 'report_analytics_filter') {
    $fromDate = trim((string) ($_POST['from_date'] ?? ''));
    $toDate = trim((string) ($_POST['to_date'] ?? ''));
    
    $_SESSION['admin_panel_report_analytics_from_date'] = $fromDate;
    $_SESSION['admin_panel_report_analytics_to_date'] = $toDate;
    $_SESSION['admin_panel_initial_section'] = 'reports';
    $_SESSION['admin_panel_initial_feature'] = 'report-analytics';
    exit;
}

if ($action === 'report_analytics_reset') {
    unset($_SESSION['admin_panel_report_analytics_from_date']);
    unset($_SESSION['admin_panel_report_analytics_to_date']);
    $_SESSION['admin_panel_initial_section'] = 'reports';
    $_SESSION['admin_panel_initial_feature'] = 'report-analytics';
    exit;
}
