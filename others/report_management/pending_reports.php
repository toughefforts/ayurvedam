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

if (!function_exists('pending_reports_table_exists')) {
    function pending_reports_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('pending_reports_h')) {
    function pending_reports_h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('pending_reports_format_date')) {
    function pending_reports_format_date(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y h:i A', $timestamp) : $fallback;
    }
}

$reportsTableExists = pending_reports_table_exists($conn, 'reports');
$pendingReports = [];

if ($reportsTableExists) {
    $sql = "SELECT * FROM reports 
            WHERE report_status IN ('pending', 'in_review', 'processing') 
            ORDER BY created_at DESC 
            LIMIT 50";
    
    $result = mysqli_query($conn, $sql);
    if ($result) {
        $pendingReports = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);
    }
}
?>
<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pending Reports - Ayurvedam Admin</title>
    <link rel="stylesheet" href="../../assets/css/admin/report_management.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body class="admin-body">
<div class="admin-container">
    <div class="admin-header">
        <div class="admin-header-content">
            <h1><i class="fa-solid fa-file-circle-exclamation"></i> Pending Reports</h1>
            <p>View and manage pending medical reports</p>
        </div>
    </div>
    <div class="admin-content">
<?php endif; ?>

<div class="report-pending-shell" data-pending-reports-form>
    <div class="report-panel-head">
        <div>
            <p class="admin-kicker">Pending Reports</p>
            <h3>Pending Report Management</h3>
        </div>
        <div class="report-table-meta">
            <span><?= $reportsTableExists ? 'Reports table connected.' : 'Reports table missing.' ?></span>
        </div>
    </div>

    <?php if (!$reportsTableExists): ?>
        <div class="report-placeholder-box danger">
            <h4>Reports Table Missing</h4>
            <p>The <code>reports</code> table was not found in your database.</p>
        </div>
    <?php else: ?>
        <div class="report-pending-stats">
            <div class="report-stat-card">
                <div class="report-stat-icon warning">
                    <i class="fa-solid fa-clock"></i>
                </div>
                <div class="report-stat-info">
                    <h4><?= count($pendingReports) ?></h4>
                    <p>Pending Reports</p>
                </div>
            </div>
        </div>

        <?php if ($pendingReports): ?>
            <div class="report-table-wrap">
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Report ID</th>
                            <th>Patient Name</th>
                            <th>Report Type</th>
                            <th>Doctor</th>
                            <th>Status</th>
                            <th>Report Date</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingReports as $report): ?>
                            <tr>
                                <td>
                                    <span class="report-id-chip"><?= pending_reports_h((string) ($report['report_id'] ?? 'N/A')) ?></span>
                                </td>
                                <td><?= pending_reports_h((string) ($report['patient_name'] ?? 'Unknown')) ?></td>
                                <td><?= pending_reports_h((string) ($report['report_type'] ?? 'N/A')) ?></td>
                                <td><?= pending_reports_h((string) ($report['doctor_name'] ?? 'N/A')) ?></td>
                                <td>
                                    <span class="status-badge warning">
                                        <?= pending_reports_h(ucwords(str_replace('_', ' ', (string) ($report['report_status'] ?? 'pending')))) ?>
                                    </span>
                                </td>
                                <td><?= pending_reports_h((string) ($report['report_date'] ?? 'N/A')) ?></td>
                                <td><?= pending_reports_format_date((string) ($report['created_at'] ?? null)) ?></td>
                                <td>
                                    <div class="report-action-buttons">
                                        <a href="?section=reports&feature=view-report&report_id=<?= pending_reports_h((string) ($report['report_id'] ?? '')) ?>" class="admin-btn small" title="View">
                                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                        </a>
                                        <a href="?section=reports&feature=edit-report&report_id=<?= pending_reports_h((string) ($report['report_id'] ?? '')) ?>" class="admin-btn small" title="Edit">
                                            <i class="fa-solid fa-edit" aria-hidden="true"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="report-placeholder-box">
                <h4>No Pending Reports</h4>
                <p>All reports have been processed or there are no reports in the system.</p>
            </div>
        <?php endif; ?>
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
