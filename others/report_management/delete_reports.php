<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;

/*
|--------------------------------------------------------------------------
| Database Connection
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../../config/db.php';

/*
|--------------------------------------------------------------------------
| Panel Detection and URL Configuration
|--------------------------------------------------------------------------
| Detect which panel is calling and set appropriate URL
*/
$isAdminPanel = false;
$isReceptionPanel = false;

// Check if called from reception panel first
if (
    (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'reception_panel') !== false) ||
    (isset($_SESSION['reception_panel_initial_section'])) ||
    (strpos($_SERVER['SCRIPT_NAME'] ?? '', 'reception_panel') !== false)
) {
    $isReceptionPanel = true;
}

// Check if called from admin panel
if (
    (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'admin_panel') !== false) ||
    (isset($_SESSION['admin_panel_initial_section'])) ||
    (strpos($_SERVER['SCRIPT_NAME'] ?? '', 'admin_panel') !== false) ||
    ((defined('RM_PROCESS_ONLY') && RM_PROCESS_ONLY) && 
     (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'reception_panel') === false))
) {
    $isAdminPanel = true;
}

// If both are detected, prioritize based on referer
if ($isAdminPanel && $isReceptionPanel) {
    if (isset($_SERVER['HTTP_REFERER'])) {
        if (strpos($_SERVER['HTTP_REFERER'], 'reception_panel') !== false) {
            $isAdminPanel = false;
        } else {
            $isReceptionPanel = false;
        }
    }
}

// Set panel URL and name based on detection
if ($isAdminPanel) {
    $panelUrl = function_exists('admin_url')
        ? admin_url('/admin_panel')
        : '../admin_panel.php';
    $panelName = 'Admin Panel';
    $sessionPrefix = 'admin_panel';
} elseif ($isReceptionPanel) {
    $panelUrl = function_exists('reception_url')
        ? reception_url('/reception_panel')
        : '../reception_panel.php';
    $panelName = 'Reception Panel';
    $sessionPrefix = 'reception_panel';
} else {
    // Default fallback - check for admin functions first
    $panelUrl = function_exists('admin_url')
        ? admin_url('/admin_panel')
        : '../admin_panel.php';
    $panelName = 'Admin Panel';
    $sessionPrefix = 'admin_panel';
}

/*
|--------------------------------------------------------------------------
| Asset Paths
|--------------------------------------------------------------------------
*/
$deleteReportsCssHref = '../../assets/css/admin/report_management.css';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if ($isEmbeddedView) {
    $deleteReportsCssHref = 'assets/css/admin/report_management.css';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('dr_global_connection')) {
    function dr_global_connection(): ?mysqli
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
    $globalConn = dr_global_connection();

    if ($globalConn instanceof mysqli) {
        $conn = $globalConn;
    } elseif (isset($connection) && $connection instanceof mysqli) {
        $conn = $connection;
    } elseif (isset($db) && $db instanceof mysqli) {
        $conn = $db;
    } elseif (isset($mysqli) && $mysqli instanceof mysqli) {
        $conn = $mysqli;
    }
}

if (isset($conn) && $conn instanceof mysqli) {
    mysqli_set_charset($conn, 'utf8mb4');
}

if (!function_exists('dr_h')) {
    function dr_h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('dr_clean_string')) {
    function dr_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('dr_flash_storage_key')) {
    function dr_flash_storage_key(string $scope = 'default'): string
    {
        $scope = strtolower(trim($scope));

        if ($scope === '' || $scope === 'default') {
            return 'dr_flash';
        }

        $scope = preg_replace('/[^a-z0-9_-]+/', '_', $scope) ?? 'default';
        $scope = trim($scope, '_');

        return $scope === '' ? 'dr_flash' : 'dr_flash_' . $scope;
    }
}

if (!function_exists('dr_set_flash')) {
    function dr_set_flash(string $type, string $message, string $scope = 'default'): void
    {
        $_SESSION[dr_flash_storage_key($scope)] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('dr_get_flash')) {
    function dr_get_flash(string $scope = 'default'): array
    {
        $sessionKey = dr_flash_storage_key($scope);
        $flash = $_SESSION[$sessionKey] ?? [];
        unset($_SESSION[$sessionKey]);

        return is_array($flash) ? $flash : [];
    }
}

if (!function_exists('dr_redirect_same_page')) {
    function dr_redirect_same_page(): void
    {
        $sessionPrefix = $GLOBALS['sessionPrefix'] ?? 'admin_panel';
        $_SESSION[$sessionPrefix . '_initial_section'] = 'reports';
        $_SESSION[$sessionPrefix . '_initial_feature'] = 'delete-report';

        $target = trim((string) ($GLOBALS['panelUrl'] ?? ''));

        if ($target === '') {
            $target = $sessionPrefix === 'reception_panel' ? '../reception_panel.php' : '../admin_panel.php';
        }

        // Don't add section and feature parameters - let the panel handle it via session
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('dr_table_exists')) {
    function dr_table_exists(mysqli $conn, string $tableName): bool
    {
        if (function_exists('admin_table_exists')) {
            return admin_table_exists($conn, $tableName);
        }

        $safeTable = mysqli_real_escape_string($conn, $tableName);
        $result = mysqli_query($conn, "SHOW TABLES LIKE '{$safeTable}'");

        if (!$result) {
            return false;
        }

        $exists = mysqli_num_rows($result) > 0;
        mysqli_free_result($result);

        return $exists;
    }
}

if (!function_exists('dr_get_table_columns')) {
    function dr_get_table_columns(mysqli $conn, string $tableName): array
    {
        $columns = [];

        if (!dr_table_exists($conn, $tableName)) {
            return $columns;
        }

        $safeTable = str_replace('`', '``', $tableName);
        $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$safeTable}`");

        if (!$result) {
            return $columns;
        }

        while ($row = mysqli_fetch_assoc($result)) {
            $field = (string) ($row['Field'] ?? '');
            if ($field !== '') {
                $columns[] = $field;
            }
        }

        mysqli_free_result($result);
        return $columns;
    }
}

if (!function_exists('dr_column_exists')) {
    function dr_column_exists(mysqli $conn, string $tableName, string $columnName): bool
    {
        static $cache = [];

        if (!isset($cache[$tableName])) {
            $cache[$tableName] = dr_get_table_columns($conn, $tableName);
        }

        return in_array($columnName, $cache[$tableName], true);
    }
}

if (!function_exists('dr_status_class')) {
    function dr_status_class(?string $status): string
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

if (!function_exists('dr_format_date')) {
    function dr_format_date(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

/*
|--------------------------------------------------------------------------
| Report Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('dr_build_reports_select_query')) {
    function dr_build_reports_select_query(mysqli $conn, string $search = ''): array
    {
        $columns = dr_get_table_columns($conn, 'reports');
        $selectParts = [];
        $allowedSelect = [
            'id',
            'report_id',
            'patient_id',
            'patient_name',
            'report_type',
            'doctor_name',
            'report_status',
            'report_date',
            'delivery_date',
            'remarks',
            'created_at',
            'updated_at',
        ];

        foreach ($allowedSelect as $column) {
            if (in_array($column, $columns, true)) {
                $selectParts[] = "`{$column}`";
            }
        }

        if (empty($selectParts)) {
            $selectParts[] = '*';
        }

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `reports`";
        $params = [];
        $types = '';

        if ($search !== '') {
            $searchableColumns = [];

            foreach (['report_id', 'patient_id', 'patient_name', 'report_type', 'doctor_name', 'report_status'] as $col) {
                if (in_array($col, $columns, true)) {
                    $searchableColumns[] = "`{$col}` LIKE ?";
                    $params[] = '%' . $search . '%';
                    $types .= 's';
                }
            }

            if (!empty($searchableColumns)) {
                $sql .= " WHERE " . implode(' OR ', $searchableColumns);
            }
        }

        if (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` DESC";
        } elseif (in_array('report_id', $columns, true)) {
            $sql .= " ORDER BY `report_id` DESC";
        } else {
            $sql .= " ORDER BY 1 DESC";
        }

        return [
            'sql' => $sql,
            'params' => $params,
            'types' => $types,
        ];
    }
}

if (!function_exists('dr_fetch_reports')) {
    function dr_fetch_reports(mysqli $conn, string $search = ''): array
    {
        $queryData = dr_build_reports_select_query($conn, $search);
        $stmt = mysqli_prepare($conn, $queryData['sql']);

        if (!$stmt) {
            return [];
        }

        if (!empty($queryData['params'])) {
            mysqli_stmt_bind_param($stmt, $queryData['types'], ...$queryData['params']);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $reports = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $reports[] = $row;
            }
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $reports;
    }
}

if (!function_exists('dr_find_report_for_delete')) {
    function dr_find_report_for_delete(mysqli $conn, string $reportKey): ?array
    {
        $reportKey = trim($reportKey);
        if ($reportKey === '') {
            return null;
        }

        $columns = dr_get_table_columns($conn, 'reports');
        $whereParts = [];
        $params = [];
        $types = '';

        if (in_array('report_id', $columns, true)) {
            $whereParts[] = "`report_id` = ?";
            $params[] = $reportKey;
            $types .= 's';
        }

        if (in_array('id', $columns, true) && ctype_digit($reportKey)) {
            $whereParts[] = "`id` = ?";
            $params[] = (int) $reportKey;
            $types .= 'i';
        }

        if (empty($whereParts)) {
            return null;
        }

        $sql = "SELECT * FROM `reports` WHERE " . implode(' OR ', $whereParts) . " LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $report = null;
        if ($result && ($row = mysqli_fetch_assoc($result))) {
            $report = $row;
            mysqli_free_result($result);
        } elseif ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $report;
    }
}

if (!function_exists('dr_delete_report_record')) {
    function dr_delete_report_record(mysqli $conn, array $report): bool
    {
        $columns = dr_get_table_columns($conn, 'reports');

        if (
            isset($report['report_id']) &&
            in_array('report_id', $columns, true) &&
            trim((string) $report['report_id']) !== ''
        ) {
            $sql = "DELETE FROM `reports` WHERE `report_id` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                return false;
            }

            $reportId = (string) $report['report_id'];
            mysqli_stmt_bind_param($stmt, 's', $reportId);
            $success = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            return $success;
        }

        if (in_array('id', $columns, true) && isset($report['id'])) {
            $sql = "DELETE FROM `reports` WHERE `id` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                return false;
            }

            $id = (int) $report['id'];
            mysqli_stmt_bind_param($stmt, 'i', $id);
            $success = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            return $success;
        }

        return false;
    }
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$reports = [];
$searchTerm = dr_clean_string($_GET['search'] ?? '');

$flash = dr_get_flash('delete-report');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$csrfToken = trim((string) ($GLOBALS['csrfToken'] ?? 
    ($_SESSION['admin_csrf'] ?? '') ?: 
    ($_SESSION['reception_csrf'] ?? '')));
$panelAction = trim((string) ($_POST['panel_action'] ?? ''));
$isDeleteSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($panelAction === 'report_delete');

if ($isDeleteSubmission) {
    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!dr_table_exists($conn, 'reports')) {
        $errorMessage = 'Reports table is not available in the database.';
    } else {
        $postedToken = trim((string) ($_POST['csrf_token'] ?? ''));

        if ($csrfToken !== '' && $postedToken !== '' && !hash_equals($csrfToken, $postedToken)) {
            $errorMessage = 'Invalid request token. Please refresh the page and try again.';
        } else {
            $reportKey = dr_clean_string($_POST['report_key'] ?? '');

            if ($reportKey === '') {
                $errorMessage = 'Please select a report to delete.';
            } else {
                $report = dr_find_report_for_delete($conn, $reportKey);

                if (!$report) {
                    $errorMessage = 'Selected report was not found.';
                } else {
                    mysqli_begin_transaction($conn);

                    try {
                        $deleteSuccess = dr_delete_report_record($conn, $report);

                        if (!$deleteSuccess) {
                            throw new RuntimeException('Delete failed.');
                        }

                        mysqli_commit($conn);

                        $deletedReportId = trim((string) ($report['report_id'] ?? $reportKey));
                        $deletedPatientName = trim((string) ($report['patient_name'] ?? 'Unknown Patient'));

                        $_SESSION['success'] = "Report deleted successfully. Report ID: {$deletedReportId}, Patient: {$deletedPatientName}.";
                        dr_redirect_same_page();
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);
                        $errorMessage = 'Report data could not be deleted from the database.';
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        $_SESSION['error'] = $errorMessage;
        dr_redirect_same_page();
    }
}

if ($hasDatabaseConnection && dr_table_exists($conn, 'reports')) {
    $reports = dr_fetch_reports($conn, $searchTerm);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Reports table is not available in the database.';
}
?>

<?php if (defined('RM_PROCESS_ONLY') && RM_PROCESS_ONLY): ?>
<?php return; ?>
<?php endif; ?>

<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Reports</title>
    <link rel="stylesheet" href="<?php echo dr_h($deleteReportsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo dr_h($fontAwesomeHref); ?>">
</head>
<body class="admin-body">
<?php endif; ?>

<div class="report-form-shell" data-delete-report-form>
    <div class="report-panel-head">
        <div>
            <p class="admin-kicker">Report Management</p>
            <h3>Delete Reports</h3>
            <p>Search report records and delete them directly. URL <?php echo dr_h(strtolower($panelName)); ?> hi rahega.</p>
        </div>
        <div class="report-table-meta">
            <span>Total Records: <?php echo count($reports); ?></span>
        </div>
    </div>

    <?php if ($successMessage !== ''): ?>
        <div class="report-alert success">
            <i class="fa-solid fa-circle-check"></i>
            <span><?php echo dr_h($successMessage); ?></span>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
        <div class="report-alert danger">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <span><?php echo dr_h($errorMessage); ?></span>
        </div>
    <?php endif; ?>

    <div class="report-delete-layout">
        <div class="report-delete-search-box" style="width:100%;">
            <form
                method="GET"
                action="<?php echo $isEmbeddedView ? dr_h($panelUrl) : dr_h($_SERVER['PHP_SELF'] ?? ''); ?>"
                class="report-search-form"
                autocomplete="off"
            >

                <div class="report-form-grid">
                    <div class="report-form-group report-form-group-full">
                        <label for="search">Search Report</label>
                        <div class="report-search-inline">
                            <input
                                type="search"
                                id="search"
                                name="search"
                                value="<?php echo dr_h($searchTerm); ?>"
                                placeholder="Search by Report ID, Patient ID, patient name, type, doctor, or status"
                            >
                            <button type="submit" class="admin-btn primary">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <span>Search</span>
                            </button>

                            <a
                                href="<?php echo $isEmbeddedView ? dr_h($panelUrl) : dr_h($_SERVER['PHP_SELF'] ?? ''); ?>"
                                class="admin-btn"
                            >
                                <i class="fa-solid fa-rotate-right"></i>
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
                        <h4><?php echo $searchTerm !== '' ? 'Search Results' : 'Latest Reports'; ?></h4>
                    </div>
                </div>

                <?php if (!empty($reports)): ?>
                    <div class="report-table-wrap">
                        <table class="report-table">
                            <thead>
                                <tr>
                                    <th>Report ID</th>
                                    <th>Patient ID</th>
                                    <th>Patient Name</th>
                                    <th>Type</th>
                                    <th>Doctor</th>
                                    <th>Status</th>
                                    <th>Report Date</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports as $report): ?>
                                    <?php
                                        $reportId = trim((string) ($report['report_id'] ?? ''));
                                        $primaryKey = trim((string) ($report['id'] ?? ''));
                                        $reportKey = $reportId !== '' ? $reportId : $primaryKey;
                                        $statusValue = (string) ($report['report_status'] ?? 'pending');
                                    ?>
                                    <tr>
                                        <td><?php echo dr_h($reportId !== '' ? $reportId : 'N/A'); ?></td>
                                        <td><?php echo dr_h((string) ($report['patient_id'] ?? 'N/A')); ?></td>
                                        <td><?php echo dr_h((string) ($report['patient_name'] ?? 'N/A')); ?></td>
                                        <td><?php echo dr_h((string) ($report['report_type'] ?? 'N/A')); ?></td>
                                        <td><?php echo dr_h((string) ($report['doctor_name'] ?? 'N/A')); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo dr_h(dr_status_class($statusValue)); ?>">
                                                <?php echo dr_h(ucwords(str_replace('_', ' ', $statusValue))); ?>
                                            </span>
                                        </td>
                                        <td><?php echo dr_h(dr_format_date((string) ($report['report_date'] ?? null))); ?></td>
                                        <td>
                                            <form
                                                method="POST"
                                                action="<?php echo $isEmbeddedView ? dr_h($panelUrl) : dr_h($_SERVER['PHP_SELF'] ?? ''); ?>"
                                                class="report-inline-form"
                                            >
                                                <input type="hidden" name="panel_action" value="report_delete">
                                                <input type="hidden" name="report_key" value="<?php echo dr_h($reportKey); ?>">

                                                <?php if ($csrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo dr_h($csrfToken); ?>">
                                                <?php endif; ?>

                                                <button type="submit" class="admin-btn danger" title="Delete Report" aria-label="Delete Report">
                                                    <i class="fa-solid fa-trash-can"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="report-placeholder-box">
                        <h4>No Reports Found</h4>
                        <p>No report records found.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if (!$isEmbeddedView): ?>
<div class="report-nav-footer">
    <a href="<?php echo dr_h($panelUrl); ?>" class="report-nav-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to <?php echo dr_h($panelName); ?>
    </a>
</div>
</body>
</html>
<?php endif; ?>