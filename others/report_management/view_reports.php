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

if (!function_exists('view_reports_table_exists')) {
    function view_reports_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('view_reports_h')) {
    function view_reports_h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('view_reports_format_date')) {
    function view_reports_format_date(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('view_reports_status_class')) {
    function view_reports_status_class(?string $status): string
    {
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

$reportsTableExists = view_reports_table_exists($conn, 'reports');
$reports = [];
$selectedReport = null;
$reportId = trim((string) ($_GET['report_id'] ?? ''));

if ($reportsTableExists) {
    $sql = "SELECT * FROM reports ORDER BY created_at DESC LIMIT 50";
    $result = mysqli_query($conn, $sql);
    
    if ($result) {
        $reports = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);
    }

    if ($reportId !== '') {
        $safeReportId = mysqli_real_escape_string($conn, $reportId);
        $sql = "SELECT * FROM reports WHERE report_id = '{$safeReportId}' LIMIT 1";
        $result = mysqli_query($conn, $sql);
        
        if ($result && mysqli_num_rows($result) > 0) {
            $selectedReport = mysqli_fetch_assoc($result);
        }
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
    <title>View Report - Ayurvedam Admin</title>
    <link rel="stylesheet" href="../../assets/css/admin/report_management.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body class="admin-body">
<div class="admin-container">
    <div class="admin-header">
        <div class="admin-header-content">
            <h1><i class="fa-solid fa-file-lines"></i> View Report</h1>
            <p>View medical reports and their details</p>
        </div>
    </div>
    <div class="admin-content">
<?php endif; ?>

<div class="report-view-shell" data-view-report-form>
    <div class="report-panel-head">
        <div>
            <p class="admin-kicker">View Reports</p>
            <h3>Report Information</h3>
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
    <?php elseif ($selectedReport): ?>
        <div class="report-detail-view">
            <div class="report-detail-header">
                <div class="report-detail-info">
                    <h4><?= view_reports_h((string) ($selectedReport['report_id'] ?? '')) ?></h4>
                    <div class="report-detail-meta">
                        <span class="status-badge <?= view_reports_status_class((string) ($selectedReport['report_status'] ?? 'pending')) ?>">
                            <?= view_reports_h(ucwords(str_replace('_', ' ', (string) ($selectedReport['report_status'] ?? 'pending')))) ?>
                        </span>
                        <span class="report-date">
                            Created: <?= view_reports_format_date((string) ($selectedReport['created_at'] ?? null)) ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="report-detail-content">
                <div class="report-detail-grid">
                    <div class="report-detail-item">
                        <label>Patient Name</label>
                        <p><?= view_reports_h((string) ($selectedReport['patient_name'] ?? 'Not specified')) ?></p>
                    </div>

                    <div class="report-detail-item">
                        <label>Report Type</label>
                        <p><?= view_reports_h((string) ($selectedReport['report_type'] ?? 'Not specified')) ?></p>
                    </div>

                    <div class="report-detail-item">
                        <label>Doctor Name</label>
                        <p><?= view_reports_h((string) ($selectedReport['doctor_name'] ?? 'Not specified')) ?></p>
                    </div>

                    <div class="report-detail-item">
                        <label>Report Date</label>
                        <p><?= view_reports_h((string) ($selectedReport['report_date'] ?? 'Not specified')) ?></p>
                    </div>

                    <?php if (!empty($selectedReport['delivery_date'])): ?>
                        <div class="report-detail-item">
                            <label>Delivery Date</label>
                            <p><?= view_reports_h((string) ($selectedReport['delivery_date'])) ?></p>
                        </div>
                    <?php endif; ?>

                    <div class="report-detail-item">
                        <label>Last Updated</label>
                        <p><?= view_reports_format_date((string) ($selectedReport['updated_at'] ?? null)) ?></p>
                    </div>
                </div>

                <?php if (!empty($selectedReport['remarks'])): ?>
                    <div class="report-detail-remarks">
                        <label>Remarks / Notes</label>
                        <div class="report-remarks-content">
                            <?= nl2br(view_reports_h((string) ($selectedReport['remarks']))) ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="report-detail-actions">
                <button class="admin-btn" onclick="window.print()">
                    <i class="fa-solid fa-print" aria-hidden="true"></i>
                    <span>Print Report</span>
                </button>
                <button class="admin-btn secondary" onclick="history.back()">
                    <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                    <span>Back</span>
                </button>
            </div>
        </div>
    <?php else: ?>
        <div class="report-list-view">
            <div class="report-panel-head">
                <div>
                    <p class="admin-kicker">All Reports</p>
                    <h4>Recent Reports</h4>
                </div>
            </div>

            <?php if ($reports): ?>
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
                            <?php foreach ($reports as $report): ?>
                                <tr>
                                    <td>
                                        <span class="report-id-chip"><?= view_reports_h((string) ($report['report_id'] ?? 'N/A')) ?></span>
                                    </td>
                                    <td><?= view_reports_h((string) ($report['patient_name'] ?? 'Unknown')) ?></td>
                                    <td><?= view_reports_h((string) ($report['report_type'] ?? 'N/A')) ?></td>
                                    <td><?= view_reports_h((string) ($report['doctor_name'] ?? 'N/A')) ?></td>
                                    <td>
                                        <span class="status-badge <?= view_reports_status_class((string) ($report['report_status'] ?? 'pending')) ?>">
                                            <?= view_reports_h(ucwords(str_replace('_', ' ', (string) ($report['report_status'] ?? 'pending')))) ?>
                                        </span>
                                    </td>
                                    <td><?= view_reports_h((string) ($report['report_date'] ?? 'N/A')) ?></td>
                                    <td><?= view_reports_format_date((string) ($report['created_at'] ?? null)) ?></td>
                                    <td>
                                        <a href="?section=reports&feature=view-report&report_id=<?= view_reports_h((string) ($report['report_id'] ?? '')) ?>" class="admin-btn small">
                                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                            View
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="report-placeholder-box">
                    <h4>No Reports Found</h4>
                    <p>No reports have been added to the system yet.</p>
                </div>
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
