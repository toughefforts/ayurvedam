<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;

if (!$isEmbeddedView) {
    // Standalone access - include required files
    require_once __DIR__ . '/../../config/db.php';
    require_once __DIR__ . '/../../includes/admin_auth.php';
    
    // Check if admin is logged in for standalone access
    if (!function_exists('admin_is_logged_in') || !admin_is_logged_in()) {
        header('Location: ../auth/login.php');
        exit;
    }
}

global $conn;

if (!function_exists('download_reports_table_exists')) {
    function download_reports_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('download_reports_h')) {
    function download_reports_h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('download_reports_format_date')) {
    function download_reports_format_date(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y h:i A', $timestamp) : $fallback;
    }
}

$reportsTableExists = download_reports_table_exists($conn, 'reports');
$reports = [];
$downloadSuccess = '';
$downloadError = '';

if ($reportsTableExists) {
    $sql = "SELECT * FROM reports ORDER BY created_at DESC LIMIT 100";
    $result = mysqli_query($conn, $sql);
    if ($result) {
        $reports = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);
    }
}

// Handle download request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['panel_action'] ?? '') === 'download_reports') {
    $format = trim((string) ($_POST['download_format'] ?? 'csv'));
    $statusFilter = trim((string) ($_POST['status_filter'] ?? 'all'));
    $dateFrom = trim((string) ($_POST['date_from'] ?? ''));
    $dateTo = trim((string) ($_POST['date_to'] ?? ''));
    
    if (!$reportsTableExists) {
        $downloadError = 'Reports table not found in database.';
    } else {
        // Build query with filters
        $whereConditions = [];
        $params = [];
        $types = '';
        
        if ($statusFilter !== 'all') {
            $whereConditions[] = "report_status = ?";
            $params[] = $statusFilter;
            $types .= 's';
        }
        
        if ($dateFrom !== '') {
            $whereConditions[] = "created_at >= ?";
            $params[] = $dateFrom . ' 00:00:00';
            $types .= 's';
        }
        
        if ($dateTo !== '') {
            $whereConditions[] = "created_at <= ?";
            $params[] = $dateTo . ' 23:59:59';
            $types .= 's';
        }
        
        $sql = "SELECT * FROM reports";
        if (!empty($whereConditions)) {
            $sql .= " WHERE " . implode(' AND ', $whereConditions);
        }
        $sql .= " ORDER BY created_at DESC";
        
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            if (!empty($params)) {
                mysqli_stmt_bind_param($stmt, $types, ...$params);
            }
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            
            if ($result) {
                $downloadReports = mysqli_fetch_all($result, MYSQLI_ASSOC);
                
                if ($format === 'csv') {
                    // Generate CSV
                    $filename = 'reports_' . date('Y-m-d_H-i-s') . '.csv';
                    header('Content-Type: text/csv');
                    header('Content-Disposition: attachment; filename="' . $filename . '"');
                    
                    $output = fopen('php://output', 'w');
                    
                    // CSV header
                    fputcsv($output, ['Report ID', 'Patient Name', 'Report Type', 'Doctor Name', 'Status', 'Report Date', 'Delivery Date', 'Remarks', 'Created At', 'Updated At']);
                    
                    // CSV data
                    foreach ($downloadReports as $report) {
                        fputcsv($output, [
                            $report['report_id'] ?? '',
                            $report['patient_name'] ?? '',
                            $report['report_type'] ?? '',
                            $report['doctor_name'] ?? '',
                            $report['report_status'] ?? '',
                            $report['report_date'] ?? '',
                            $report['delivery_date'] ?? '',
                            $report['remarks'] ?? '',
                            $report['created_at'] ?? '',
                            $report['updated_at'] ?? ''
                        ]);
                    }
                    
                    fclose($output);
                    exit;
                } else {
                    $downloadError = 'Only CSV format is currently supported.';
                }
                
                mysqli_free_result($result);
            } else {
                $downloadError = 'No reports found matching the criteria.';
            }
            
            mysqli_stmt_close($stmt);
        } else {
            $downloadError = 'Failed to prepare download query.';
        }
    }
}
?>
<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Download Reports - Ayurvedam Admin</title>
    <link rel="stylesheet" href="../../assets/css/admin/report_management.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body class="admin-body">
<div class="admin-container">
    <div class="admin-header">
        <div class="admin-header-content">
            <h1><i class="fa-solid fa-download"></i> Download Reports</h1>
            <p>Export medical reports in various formats</p>
        </div>
    </div>
    <div class="admin-content">
<?php endif; ?>

<div class="report-download-shell" data-download-report-form>
    <div class="report-panel-head">
        <div>
            <p class="admin-kicker">Download Reports</p>
            <h3>Export Report Data</h3>
        </div>
        <div class="report-table-meta">
            <span><?= $reportsTableExists ? 'Reports table connected.' : 'Reports table missing.' ?></span>
        </div>
    </div>

    <?php if ($downloadSuccess !== ''): ?>
        <div class="report-alert success">
            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
            <span><?= download_reports_h($downloadSuccess) ?></span>
        </div>
    <?php endif; ?>

    <?php if ($downloadError !== ''): ?>
        <div class="report-alert danger">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
            <span><?= download_reports_h($downloadError) ?></span>
        </div>
    <?php endif; ?>

    <?php if (!$reportsTableExists): ?>
        <div class="report-placeholder-box danger">
            <h4>Reports Table Missing</h4>
            <p>The <code>reports</code> table was not found in your database.</p>
        </div>
    <?php else: ?>
        <div class="report-download-form">
            <form method="POST" action="<?= download_reports_h($_SERVER['REQUEST_URI'] ?? 'admin_panel') ?>" class="report-entry-form">
                <?php if (!empty($GLOBALS['csrfToken']) || !empty($_SESSION['admin_csrf'])): ?>
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= download_reports_h((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? ''))) ?>"
                    >
                <?php endif; ?>

                <input type="hidden" name="panel_action" value="download_reports">

                <div class="report-form-grid">
                    <div class="report-form-group">
                        <label for="download_format">Download Format</label>
                        <select id="download_format" name="download_format">
                            <option value="csv" selected>CSV (Excel Compatible)</option>
                            <option value="pdf">PDF (Coming Soon)</option>
                            <option value="excel">Excel (Coming Soon)</option>
                        </select>
                    </div>

                    <div class="report-form-group">
                        <label for="status_filter">Status Filter</label>
                        <select id="status_filter" name="status_filter">
                            <option value="all">All Reports</option>
                            <option value="pending">Pending</option>
                            <option value="in_review">In Review</option>
                            <option value="processing">Processing</option>
                            <option value="completed">Completed</option>
                            <option value="delivered">Delivered</option>
                            <option value="rejected">Rejected</option>
                        </select>
                    </div>

                    <div class="report-form-group">
                        <label for="date_from">Date From</label>
                        <input
                            type="date"
                            id="date_from"
                            name="date_from"
                            value="<?= download_reports_h((string) ($_POST['date_from'] ?? '')) ?>"
                        >
                    </div>

                    <div class="report-form-group">
                        <label for="date_to">Date To</label>
                        <input
                            type="date"
                            id="date_to"
                            name="date_to"
                            value="<?= download_reports_h((string) ($_POST['date_to'] ?? '')) ?>"
                        >
                    </div>
                </div>

                <div class="report-form-actions">
                    <button type="submit" class="admin-btn primary">
                        <i class="fa-solid fa-download" aria-hidden="true"></i>
                        <span>Download Reports</span>
                    </button>
                    <button type="reset" class="admin-btn">
                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                        <span>Reset Filters</span>
                    </button>
                </div>
            </form>
        </div>

        <div class="report-preview-section">
            <h4>Preview (Last 10 Reports)</h4>
            <?php if ($reports): ?>
                <div class="report-table-wrap">
                    <table class="report-table">
                        <thead>
                            <tr>
                                <th>Report ID</th>
                                <th>Patient</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Created</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach (array_slice($reports, 0, 10) as $report): ?>
                                <tr>
                                    <td><?= download_reports_h((string) ($report['report_id'] ?? '')) ?></td>
                                    <td><?= download_reports_h((string) ($report['patient_name'] ?? '')) ?></td>
                                    <td><?= download_reports_h((string) ($report['report_type'] ?? '')) ?></td>
                                    <td>
                                        <span class="status-badge <?= download_reports_h((string) ($report['report_status'] ?? 'pending')) ?>">
                                            <?= download_reports_h(ucwords(str_replace('_', ' ', (string) ($report['report_status'] ?? 'pending')))) ?>
                                        </span>
                                    </td>
                                    <td><?= download_reports_format_date((string) ($report['created_at'] ?? null)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p>No reports available to preview.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php if (!$isEmbeddedView): ?>
</div>
</div>

<!-- Navigation -->
<div class="report-nav-footer">
    <a href="../admin_panel.php" class="report-nav-btn">
        <i class="fa-solid fa-arrow-left"></i>
        Back to Admin Panel
    </a>
    <a href="report_management.php" class="report-nav-btn">
        <i class="fa-solid fa-file-lines"></i>
        Report Management
    </a>
</div>

</body>
</html>
<?php endif; ?>
