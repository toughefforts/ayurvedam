<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;

if (!$isEmbeddedView) {
    require_once __DIR__ . '/../../config/db.php';
    require_once __DIR__ . '/../../includes/admin_auth.php';

    if (!function_exists('admin_is_logged_in') || !admin_is_logged_in()) {
        header('Location: ../auth/login.php');
        exit;
    }
}

global $conn;

if (!function_exists('edit_reports_global_connection')) {
    function edit_reports_global_connection(): ?mysqli
    {
        foreach (['conn', 'connection', 'db', 'mysqli'] as $key) {
            $candidate = $GLOBALS[$key] ?? null;
            if ($candidate instanceof mysqli) {
                return $candidate;
            }
        }

        return null;
    }
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    $globalConn = edit_reports_global_connection();
    if ($globalConn instanceof mysqli) {
        $conn = $globalConn;
    }
}

if (isset($conn) && $conn instanceof mysqli) {
    mysqli_set_charset($conn, 'utf8mb4');
}

$isAdminPanel = false;
$isReceptionPanel = false;
$panelType = defined('PANEL_TYPE') ? strtolower(trim((string) PANEL_TYPE)) : '';

if ($panelType === 'admin') {
    $isAdminPanel = true;
} elseif ($panelType === 'reception') {
    $isReceptionPanel = true;
} else {
    if (
        (isset($_SERVER['HTTP_REFERER']) && strpos((string) $_SERVER['HTTP_REFERER'], 'reception_panel') !== false) ||
        isset($_SESSION['reception_panel_initial_section']) ||
        strpos((string) ($_SERVER['SCRIPT_NAME'] ?? ''), 'reception_panel') !== false
    ) {
        $isReceptionPanel = true;
    }

    if (
        (isset($_SERVER['HTTP_REFERER']) && strpos((string) $_SERVER['HTTP_REFERER'], 'admin_panel') !== false) ||
        isset($_SESSION['admin_panel_initial_section']) ||
        strpos((string) ($_SERVER['SCRIPT_NAME'] ?? ''), 'admin_panel') !== false
    ) {
        $isAdminPanel = true;
    }
}

if ($isAdminPanel && $isReceptionPanel && isset($_SERVER['HTTP_REFERER'])) {
    if (strpos((string) $_SERVER['HTTP_REFERER'], 'reception_panel') !== false) {
        $isAdminPanel = false;
    } else {
        $isReceptionPanel = false;
    }
}

if ($isReceptionPanel) {
    $panelUrl = function_exists('reception_url')
        ? reception_url('/reception_panel')
        : '../reception_panel.php';
    $panelName = 'Reception Panel';
    $sessionPrefix = 'reception_panel';
} else {
    $panelUrl = function_exists('admin_url')
        ? admin_url('/admin_panel')
        : '../admin_panel.php';
    $panelName = 'Admin Panel';
    $sessionPrefix = 'admin_panel';
}

if (!function_exists('edit_reports_table_exists')) {
    function edit_reports_table_exists(mysqli $conn, string $tableName): bool
    {
        if (function_exists('admin_table_exists')) {
            return admin_table_exists($conn, $tableName);
        }

        $safe = mysqli_real_escape_string($conn, $tableName);
        $result = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
        if (!$result) {
            return false;
        }

        $exists = mysqli_num_rows($result) > 0;
        mysqli_free_result($result);

        return $exists;
    }
}

if (!function_exists('edit_reports_h')) {
    function edit_reports_h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('edit_reports_old')) {
    function edit_reports_old(string $key, string $default = ''): string
    {
        return trim((string) ($_POST[$key] ?? $default));
    }
}

if (!function_exists('edit_reports_status_class')) {
    function edit_reports_status_class(?string $status): string
    {
        if (function_exists('report_management_status_class')) {
            return report_management_status_class($status);
        }

        $value = strtolower(trim((string) $status));

        if (in_array($value, ['completed', 'generated', 'approved', 'delivered'], true)) {
            return 'success';
        }

        if (in_array($value, ['pending', 'in review', 'in_review', 'processing', 'draft', ''], true)) {
            return 'warning';
        }

        if (in_array($value, ['rejected', 'cancelled', 'failed'], true)) {
            return 'danger';
        }

        return 'secondary';
    }
}

if (!function_exists('edit_reports_date_input_value')) {
    function edit_reports_date_input_value(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }

        $timestamp = strtotime($value);
        if ($timestamp !== false) {
            return date('Y-m-d', $timestamp);
        }

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }
}

if (!function_exists('edit_reports_format_datetime')) {
    function edit_reports_format_datetime(?string $value, string $fallback = 'Not available'): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp !== false ? date('d M Y h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('edit_reports_find_report')) {
    function edit_reports_find_report(mysqli $conn, string $reportKey): ?array
    {
        $reportKey = trim($reportKey);
        if ($reportKey === '' || !edit_reports_table_exists($conn, 'reports')) {
            return null;
        }

        $whereParts = ['report_id = ?'];
        $params = [$reportKey];
        $types = 's';

        if (ctype_digit($reportKey)) {
            $whereParts[] = 'id = ?';
            $params[] = (int) $reportKey;
            $types .= 'i';
        }

        $sql = 'SELECT * FROM reports WHERE ' . implode(' OR ', $whereParts) . ' LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $report = null;
        if ($result) {
            $report = mysqli_fetch_assoc($result) ?: null;
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $report;
    }
}

if (!function_exists('edit_reports_fetch_reports')) {
    function edit_reports_fetch_reports(mysqli $conn, string $search = '', int $limit = 50): array
    {
        if (!edit_reports_table_exists($conn, 'reports')) {
            return [];
        }

        $limit = max(1, $limit);
        $search = trim($search);
        $whereSql = '';
        $params = [];
        $types = '';

        if ($search !== '') {
            $like = '%' . $search . '%';
            $whereSql = "WHERE report_id LIKE ?
                OR CAST(patient_id AS CHAR) LIKE ?
                OR patient_name LIKE ?
                OR report_type LIKE ?
                OR doctor_name LIKE ?
                OR report_status LIKE ?";
            $params = [$like, $like, $like, $like, $like, $like];
            $types = 'ssssss';
        }

        $sql = "SELECT id, report_id, patient_id, patient_name, report_type, doctor_name, report_status, report_date, updated_at
                FROM reports
                {$whereSql}
                ORDER BY id DESC
                LIMIT {$limit}";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return [];
        }

        if ($params !== []) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $reports = [];
        if ($result) {
            $reports = mysqli_fetch_all($result, MYSQLI_ASSOC);
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $reports;
    }
}

if (!function_exists('edit_reports_update_report')) {
    function edit_reports_update_report(mysqli $conn, array $report, array $payload): bool
    {
        $deliveryDateValue = trim((string) ($payload['delivery_date'] ?? ''));
        $remarksValue = trim((string) ($payload['remarks'] ?? ''));
        $updatedAt = date('Y-m-d H:i:s');

        if (!empty($report['report_id'])) {
            $sql = "UPDATE reports
                    SET patient_name = ?,
                        report_type = ?,
                        doctor_name = ?,
                        report_status = ?,
                        report_date = ?,
                        delivery_date = ?,
                        remarks = ?,
                        updated_at = ?
                    WHERE report_id = ?
                    LIMIT 1";

            $stmt = mysqli_prepare($conn, $sql);
            if (!$stmt) {
                return false;
            }

            $reportId = (string) $report['report_id'];
            $deliveryDateDb = $deliveryDateValue !== '' ? $deliveryDateValue : null;
            $remarksDb = $remarksValue !== '' ? $remarksValue : null;

            mysqli_stmt_bind_param(
                $stmt,
                'sssssssss',
                $payload['patient_name'],
                $payload['report_type'],
                $payload['doctor_name'],
                $payload['report_status'],
                $payload['report_date'],
                $deliveryDateDb,
                $remarksDb,
                $updatedAt,
                $reportId
            );

            $success = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            return $success;
        }

        if (!isset($report['id'])) {
            return false;
        }

        $sql = "UPDATE reports
                SET patient_name = ?,
                    report_type = ?,
                    doctor_name = ?,
                    report_status = ?,
                    report_date = ?,
                    delivery_date = ?,
                    remarks = ?,
                    updated_at = ?
                WHERE id = ?
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }

        $recordId = (int) $report['id'];
        $deliveryDateDb = $deliveryDateValue !== '' ? $deliveryDateValue : null;
        $remarksDb = $remarksValue !== '' ? $remarksValue : null;

        mysqli_stmt_bind_param(
            $stmt,
            'ssssssssi',
            $payload['patient_name'],
            $payload['report_type'],
            $payload['doctor_name'],
            $payload['report_status'],
            $payload['report_date'],
            $deliveryDateDb,
            $remarksDb,
            $updatedAt,
            $recordId
        );

        $success = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        return $success;
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$reportsTableExists = $hasDatabaseConnection && edit_reports_table_exists($conn, 'reports');
$csrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? ($_SESSION['reception_csrf'] ?? ''))));
$panelAction = trim((string) ($_POST['panel_action'] ?? ''));
$isEditSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && $panelAction === 'edit_report_submit';
$searchTerm = trim((string) ($_GET['search'] ?? ''));
$editReportErrors = [];
$editReportSuccess = '';

$sessionSelectedKey = trim((string) ($_SESSION[$sessionPrefix . '_selected_edit_report_id'] ?? ''));
$querySelectedKey = trim((string) ($_GET['report_id'] ?? ($_GET['id'] ?? '')));
$selectedReportKey = '';

if ($isEditSubmission) {
    $selectedReportKey = trim((string) ($_POST['report_key'] ?? ($_POST['report_id'] ?? '')));
} elseif ($querySelectedKey !== '') {
    $selectedReportKey = $querySelectedKey;
} elseif ($sessionSelectedKey !== '') {
    $selectedReportKey = $sessionSelectedKey;
}

if ($isEmbeddedView) {
    if ($querySelectedKey !== '') {
        $_SESSION[$sessionPrefix . '_selected_edit_report_id'] = $querySelectedKey;
    } elseif ($selectedReportKey === '') {
        unset($_SESSION[$sessionPrefix . '_selected_edit_report_id']);
    }
}

$selectedReport = null;
if ($reportsTableExists && $selectedReportKey !== '') {
    $selectedReport = edit_reports_find_report($conn, $selectedReportKey);

    if (!$selectedReport && !$isEditSubmission) {
        $editReportErrors[] = 'Selected report database me nahi mila. Neeche list se dobara select kijiye.';
        if ($isEmbeddedView) {
            unset($_SESSION[$sessionPrefix . '_selected_edit_report_id']);
        }
    }
}

if ($isEditSubmission) {
    if ($csrfToken !== '' && !hash_equals($csrfToken, trim((string) ($_POST['csrf_token'] ?? '')))) {
        $editReportErrors[] = 'Invalid request token. Please refresh the page and try again.';
    }

    if (!$hasDatabaseConnection) {
        $editReportErrors[] = 'Database connection failed. Please check db.php file.';
    } elseif (!$reportsTableExists) {
        $editReportErrors[] = 'Reports table not found in database.';
    }

    $reportKey = trim((string) ($_POST['report_key'] ?? ''));
    $reportIdDisplay = trim((string) ($_POST['report_id'] ?? ''));
    $patientName = trim((string) ($_POST['patient_name'] ?? ''));
    $reportType = trim((string) ($_POST['report_type'] ?? ''));
    $doctorName = trim((string) ($_POST['doctor_name'] ?? ''));
    $reportStatus = trim((string) ($_POST['report_status'] ?? 'pending'));
    $reportDate = trim((string) ($_POST['report_date'] ?? ''));
    $deliveryDate = trim((string) ($_POST['delivery_date'] ?? ''));
    $remarks = trim((string) ($_POST['remarks'] ?? ''));

    if ($reportKey === '') {
        $reportKey = $reportIdDisplay;
    }

    if ($reportKey === '') {
        $editReportErrors[] = 'Please select a report to edit first.';
    }

    if ($patientName === '') {
        $editReportErrors[] = 'Patient name is required.';
    }

    if ($reportType === '') {
        $editReportErrors[] = 'Report type is required.';
    }

    if ($doctorName === '') {
        $editReportErrors[] = 'Doctor name is required.';
    }

    if ($reportDate === '') {
        $editReportErrors[] = 'Report date is required.';
    }

    $allowedStatuses = ['pending', 'in_review', 'processing', 'completed', 'rejected', 'delivered'];
    if (!in_array($reportStatus, $allowedStatuses, true)) {
        $reportStatus = 'pending';
    }

    if (!$editReportErrors) {
        $selectedReport = edit_reports_find_report($conn, $reportKey);

        if (!$selectedReport) {
            $editReportErrors[] = 'Selected report database se fetch nahi ho paya.';
        }
    }

    if (!$editReportErrors) {
        $payload = [
            'patient_name' => $patientName,
            'report_type' => $reportType,
            'doctor_name' => $doctorName,
            'report_status' => $reportStatus,
            'report_date' => $reportDate,
            'delivery_date' => $deliveryDate,
            'remarks' => $remarks,
        ];

        if (edit_reports_update_report($conn, $selectedReport, $payload)) {
            $selectedReportKey = trim((string) ($selectedReport['report_id'] ?? ($selectedReport['id'] ?? $reportKey)));
            $selectedReport = edit_reports_find_report($conn, $selectedReportKey);
            $editReportSuccess = 'Report updated successfully. The latest database data has been reloaded into the form.';

            if ($isEmbeddedView && $selectedReportKey !== '') {
                $_SESSION[$sessionPrefix . '_selected_edit_report_id'] = $selectedReportKey;
            }
        } else {
            $editReportErrors[] = 'Failed to update report. Please try again.';
        }
    }
}

$availableReports = [];
if ($reportsTableExists) {
    $availableReports = edit_reports_fetch_reports($conn, $searchTerm, 50);
}

$searchAction = $isEmbeddedView ? $panelUrl : ($_SERVER['PHP_SELF'] ?? 'edit_reports.php');
$submitAction = $isEmbeddedView ? $panelUrl : ($_SERVER['PHP_SELF'] ?? 'edit_reports.php');
$clearSelectionUrl = $isEmbeddedView ? $panelUrl : ($_SERVER['PHP_SELF'] ?? 'edit_reports.php');
?>

<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Report - Ayurvedam Admin</title>
    <link rel="stylesheet" href="../../assets/css/admin/report_management.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body class="admin-body">
<div class="admin-container">
    <div class="admin-header">
        <div class="admin-header-content">
            <h1><i class="fa-solid fa-file-pen"></i> Edit Report</h1>
            <p>Search reports and update current database records from one workspace.</p>
        </div>
    </div>
    <div class="admin-content">
<?php endif; ?>

<div
    class="report-form-shell"
    data-edit-report-form
    data-edit-report-selected="<?= $selectedReport ? 'true' : 'false' ?>"
>
    <div class="report-panel-head">
        <div>
            <p class="admin-kicker">Edit Report</p>
            <h3>Update Report Information</h3>
            <p class="report-module-page subtext">Neeche list se report select kijiye. Selection ke baad current data database se fetch hokar form me auto-fill ho jayega.</p>
        </div>
        <div class="report-table-meta">
            <span><?= $reportsTableExists ? 'Reports table connected.' : 'Reports table missing.' ?></span>
        </div>
    </div>

    <?php if ($editReportSuccess !== ''): ?>
        <div class="report-alert success" role="alert">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            <span><?= edit_reports_h($editReportSuccess) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($editReportErrors): ?>
        <div class="report-alert danger" role="alert">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <div>
                <strong>Please fix the following:</strong>
                <ul class="report-error-list">
                    <?php foreach ($editReportErrors as $error): ?>
                        <li><?= edit_reports_h($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$hasDatabaseConnection): ?>
        <div class="report-placeholder-box danger">
            <h4>Database Connection Failed</h4>
            <p>Database connection establish nahi ho payi. <code>config/db.php</code> verify kijiye.</p>
        </div>
    <?php elseif (!$reportsTableExists): ?>
        <div class="report-placeholder-box danger">
            <h4>Reports Table Missing</h4>
            <p>The <code>reports</code> table was not found in your database.</p>
        </div>
    <?php else: ?>
        <div class="report-delete-layout" data-edit-report-scroll-target="search">
            <div class="report-delete-search-box" style="width: 100%;">
                <form method="GET" action="<?= edit_reports_h($searchAction) ?>" class="report-search-form" autocomplete="off">
                    <?php if ($isEmbeddedView): ?>
                        <input type="hidden" name="section" value="reports">
                        <input type="hidden" name="feature" value="edit-report">
                    <?php endif; ?>

                    <div class="report-form-grid">
                        <div class="report-form-group report-form-group-full">
                            <label for="edit_report_search">Search Report</label>
                            <div class="report-search-inline">
                                <input
                                    type="search"
                                    id="edit_report_search"
                                    name="search"
                                    value="<?= edit_reports_h($searchTerm) ?>"
                                    placeholder="Search by Report ID, patient ID, patient name, type, doctor, or status"
                                >
                                <button type="submit" class="admin-btn primary">
                                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                    <span>Search</span>
                                </button>
                                <a
                                    href="<?= edit_reports_h($isEmbeddedView ? ($panelUrl . '?section=reports&feature=edit-report') : $clearSelectionUrl) ?>"
                                    class="admin-btn"
                                >
                                    <i class="fa-solid fa-rotate-right" aria-hidden="true"></i>
                                    <span>Reset</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </form>

                <div class="report-recent-box">
                    <div class="report-panel-head">
                        <div>
                            <p class="admin-kicker">Available reports</p>
                            <h4><?= $searchTerm !== '' ? 'Search Results' : 'Latest Reports'; ?></h4>
                        </div>
                        <div class="report-table-meta">
                            <span>Total Records: <?= count($availableReports) ?></span>
                        </div>
                    </div>

                    <?php if ($availableReports): ?>
                        <div class="report-table-wrap">
                            <table class="report-table">
                                <thead>
                                    <tr>
                                        <th>Report ID</th>
                                        <th>Patient ID</th>
                                        <th>Patient Name</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                        <th>Report Date</th>
                                        <th>Updated</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($availableReports as $report): ?>
                                        <?php
                                        $reportKey = trim((string) ($report['report_id'] ?? '')) !== ''
                                            ? trim((string) $report['report_id'])
                                            : trim((string) ($report['id'] ?? ''));
                                        $statusValue = (string) ($report['report_status'] ?? 'pending');
                                        ?>
                                        <tr>
                                            <td><?= edit_reports_h((string) ($report['report_id'] ?? 'N/A')) ?></td>
                                            <td><?= edit_reports_h((string) ($report['patient_id'] ?? 'N/A')) ?></td>
                                            <td><?= edit_reports_h((string) ($report['patient_name'] ?? 'Unknown')) ?></td>
                                            <td><?= edit_reports_h((string) ($report['report_type'] ?? 'N/A')) ?></td>
                                            <td>
                                                <span class="status-badge <?= edit_reports_h(edit_reports_status_class($statusValue)) ?>">
                                                    <?= edit_reports_h(ucwords(str_replace('_', ' ', $statusValue))) ?>
                                                </span>
                                            </td>
                                            <td><?= edit_reports_h(edit_reports_date_input_value((string) ($report['report_date'] ?? ''))) ?></td>
                                            <td><?= edit_reports_h(edit_reports_format_datetime((string) ($report['updated_at'] ?? null))) ?></td>
                                            <td class="report-action-cell">
                                                <?php if ($isEmbeddedView): ?>
                                                    <form method="POST" action="<?= edit_reports_h($panelUrl) ?>" class="report-inline-form">
                                                        <?php if ($csrfToken !== ''): ?>
                                                            <input type="hidden" name="csrf_token" value="<?= edit_reports_h($csrfToken) ?>">
                                                        <?php endif; ?>
                                                        <input type="hidden" name="panel_action" value="report_edit_select">
                                                        <input type="hidden" name="report_id" value="<?= edit_reports_h($reportKey) ?>">
                                                        <button type="submit" class="admin-btn report-inline-icon-btn" title="Load report for editing" aria-label="Edit report">
                                                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <a
                                                        href="<?= edit_reports_h(($clearSelectionUrl ?? 'edit_reports.php') . '?report_id=' . rawurlencode($reportKey)) ?>"
                                                        class="admin-btn report-inline-icon-btn"
                                                        title="Load report for editing"
                                                        aria-label="Edit report"
                                                    >
                                                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="report-placeholder-box">
                            <h4>No Reports Found</h4>
                            <p><?= $searchTerm !== '' ? 'Search ke hisaab se koi report nahi mili.' : 'Database me abhi koi report available nahi hai.' ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($selectedReport): ?>
            <div
                class="report-recent-box"
                data-report-edit-selected-card
                data-edit-report-selected-block
                data-edit-report-scroll-target="selected-form"
            >
                <div class="report-panel-head">
                    <div>
                        <p class="admin-kicker">Editing report</p>
                        <h4><?= edit_reports_h((string) ($selectedReport['report_id'] ?? ($selectedReport['id'] ?? 'Selected Report'))) ?></h4>
                        <p class="report-module-page subtext">Form me jo values dikh rahi hain woh latest database record se load hui hain.</p>
                    </div>
                    <div class="report-table-meta">
                        <span>Last Updated: <?= edit_reports_h(edit_reports_format_datetime((string) ($selectedReport['updated_at'] ?? null))) ?></span>
                    </div>
                </div>

                <?php if ($isEmbeddedView): ?>
                    <form method="POST" action="<?= edit_reports_h($panelUrl) ?>" class="report-inline-form" style="margin-bottom: 16px;">
                        <?php if ($csrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?= edit_reports_h($csrfToken) ?>">
                        <?php endif; ?>
                        <input type="hidden" name="panel_action" value="report_edit_clear">
                        <button type="submit" class="admin-btn">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            <span>Clear Selection</span>
                        </button>
                    </form>
                <?php else: ?>
                    <div style="margin-bottom: 16px;">
                        <a href="<?= edit_reports_h($clearSelectionUrl) ?>" class="admin-btn">
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            <span>Clear Selection</span>
                        </a>
                    </div>
                <?php endif; ?>

                <form method="POST" action="<?= edit_reports_h($submitAction) ?>" class="report-entry-form" autocomplete="off">
                    <?php if ($csrfToken !== ''): ?>
                        <input type="hidden" name="csrf_token" value="<?= edit_reports_h($csrfToken) ?>">
                    <?php endif; ?>

                    <?php if ($isEmbeddedView): ?>
                        <input type="hidden" name="requested_section" value="reports">
                        <input type="hidden" name="requested_report_feature" value="edit-report">
                    <?php endif; ?>

                    <input type="hidden" name="panel_action" value="edit_report_submit">
                    <input
                        type="hidden"
                        name="report_key"
                        value="<?= edit_reports_h(edit_reports_old('report_key', (string) ($selectedReport['report_id'] ?? ($selectedReport['id'] ?? $selectedReportKey)))) ?>"
                    >

                    <div class="report-form-grid">
                        <div class="report-form-group">
                            <label for="report_id">Report ID</label>
                            <input
                                type="text"
                                id="report_id"
                                name="report_id"
                                value="<?= edit_reports_h(edit_reports_old('report_id', (string) ($selectedReport['report_id'] ?? ($selectedReport['id'] ?? '')))) ?>"
                                readonly
                            >
                        </div>

                        <div class="report-form-group">
                            <label for="patient_id">Patient ID</label>
                            <input
                                type="text"
                                id="patient_id"
                                value="<?= edit_reports_h((string) ($selectedReport['patient_id'] ?? '')) ?>"
                                readonly
                            >
                        </div>

                        <div class="report-form-group">
                            <label for="patient_name">Patient Name</label>
                            <input
                                type="text"
                                id="patient_name"
                                name="patient_name"
                                value="<?= edit_reports_h(edit_reports_old('patient_name', (string) ($selectedReport['patient_name'] ?? ''))) ?>"
                                placeholder="Enter patient name"
                                required
                            >
                        </div>

                        <div class="report-form-group">
                            <label for="report_type">Report Type</label>
                            <?php
                            $reportTypes = [
                                'Blood Test',
                                'Urine Test',
                                'X-Ray',
                                'MRI',
                                'CT Scan',
                                'Ultrasound',
                                'ECG',
                                'Pathology',
                                'Prescription Review',
                                'General Report',
                            ];
                            $currentReportType = edit_reports_old('report_type', (string) ($selectedReport['report_type'] ?? ''));
                            ?>
                            <select id="report_type" name="report_type" required>
                                <option value="">Select report type</option>
                                <?php foreach ($reportTypes as $type): ?>
                                    <option value="<?= edit_reports_h($type) ?>" <?= $currentReportType === $type ? 'selected' : '' ?>>
                                        <?= edit_reports_h($type) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="report-form-group">
                            <label for="doctor_name">Doctor Name</label>
                            <input
                                type="text"
                                id="doctor_name"
                                name="doctor_name"
                                value="<?= edit_reports_h(edit_reports_old('doctor_name', (string) ($selectedReport['doctor_name'] ?? ''))) ?>"
                                placeholder="Enter doctor name"
                                required
                            >
                        </div>

                        <div class="report-form-group">
                            <label for="report_status">Status</label>
                            <?php $currentStatus = edit_reports_old('report_status', (string) ($selectedReport['report_status'] ?? 'pending')); ?>
                            <select id="report_status" name="report_status">
                                <option value="pending" <?= $currentStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="in_review" <?= $currentStatus === 'in_review' ? 'selected' : '' ?>>In Review</option>
                                <option value="processing" <?= $currentStatus === 'processing' ? 'selected' : '' ?>>Processing</option>
                                <option value="completed" <?= $currentStatus === 'completed' ? 'selected' : '' ?>>Completed</option>
                                <option value="delivered" <?= $currentStatus === 'delivered' ? 'selected' : '' ?>>Delivered</option>
                                <option value="rejected" <?= $currentStatus === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                            </select>
                        </div>

                        <div class="report-form-group">
                            <label for="report_date">Report Date</label>
                            <input
                                type="date"
                                id="report_date"
                                name="report_date"
                                value="<?= edit_reports_h(edit_reports_old('report_date', edit_reports_date_input_value((string) ($selectedReport['report_date'] ?? '')))) ?>"
                                required
                            >
                        </div>

                        <div class="report-form-group">
                            <label for="delivery_date">Delivery Date</label>
                            <input
                                type="date"
                                id="delivery_date"
                                name="delivery_date"
                                value="<?= edit_reports_h(edit_reports_old('delivery_date', edit_reports_date_input_value((string) ($selectedReport['delivery_date'] ?? '')))) ?>"
                            >
                        </div>

                        <div class="report-form-group report-form-group-full">
                            <label for="remarks">Remarks</label>
                            <textarea
                                id="remarks"
                                name="remarks"
                                rows="4"
                                placeholder="Write report summary, remarks, notes, or findings here..."
                            ><?= edit_reports_h(edit_reports_old('remarks', (string) ($selectedReport['remarks'] ?? ''))) ?></textarea>
                        </div>
                    </div>

                    <div class="report-form-actions">
                        <button type="submit" class="admin-btn primary">
                            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                            <span>Update Report</span>
                        </button>
                        <button type="reset" class="admin-btn">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                            <span>Reset</span>
                        </button>
                    </div>
                </form>
            </div>
        <?php else: ?>
            <div class="report-recent-box">
                <div class="report-placeholder-box">
                    <h4>No Report Selected</h4>
                    <p>Latest reports list me se kisi report par edit button dabaiye. Uske baad form current database values ke saath open ho jayega.</p>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var editReportShell = document.querySelector('[data-edit-report-form]');
    if (!editReportShell) {
        return;
    }

    if (editReportShell.getAttribute('data-edit-report-selected') !== 'true') {
        return;
    }

    var selectedBlock = editReportShell.querySelector('[data-edit-report-scroll-target="selected-form"]');
    if (!selectedBlock || selectedBlock.hidden) {
        return;
    }

    setTimeout(function () {
        selectedBlock.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }, 160);
});
</script>

<?php if (!$isEmbeddedView): ?>
</div>
</div>

<div class="report-nav-footer">
    <a href="<?= edit_reports_h($panelUrl) ?>" class="report-nav-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to <?= edit_reports_h($panelName) ?>
    </a>
    <a href="report_management.php" class="report-nav-btn">
        <i class="fa-solid fa-file-lines"></i>
        Report Management
    </a>
</div>

</body>
</html>
<?php endif; ?>
