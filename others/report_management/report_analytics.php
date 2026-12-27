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

if (!function_exists('report_analytics_table_exists')) {
    function report_analytics_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('report_analytics_h')) {
    function report_analytics_h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

$reportsTableExists = report_analytics_table_exists($conn, 'reports');
$analytics = [];

if ($reportsTableExists) {
    // Get total reports
    $totalSql = "SELECT COUNT(*) as total FROM reports";
    $result = mysqli_query($conn, $totalSql);
    if ($result) {
        $row = mysqli_fetch_assoc($result);
        $analytics['total'] = (int) ($row['total'] ?? 0);
        mysqli_free_result($result);
    }

    // Get reports by status
    $statusSql = "SELECT report_status, COUNT(*) as count FROM reports GROUP BY report_status";
    $result = mysqli_query($conn, $statusSql);
    if ($result) {
        $analytics['by_status'] = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $analytics['by_status'][$row['report_status']] = (int) $row['count'];
        }
        mysqli_free_result($result);
    }

    // Get reports by type
    $typeSql = "SELECT report_type, COUNT(*) as count FROM reports GROUP BY report_type ORDER BY count DESC LIMIT 10";
    $result = mysqli_query($conn, $typeSql);
    if ($result) {
        $analytics['by_type'] = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $analytics['by_type'][$row['report_type']] = (int) $row['count'];
        }
        mysqli_free_result($result);
    }

    // Get monthly reports (last 6 months)
    $monthlySql = "SELECT DATE_FORMAT(created_at, '%Y-%m') as month, COUNT(*) as count 
                   FROM reports 
                   WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                   GROUP BY DATE_FORMAT(created_at, '%Y-%m') 
                   ORDER BY month DESC";
    $result = mysqli_query($conn, $monthlySql);
    if ($result) {
        $analytics['monthly'] = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $analytics['monthly'][$row['month']] = (int) $row['count'];
        }
        mysqli_free_result($result);
    }

    // Get recent reports
    $recentSql = "SELECT * FROM reports ORDER BY created_at DESC LIMIT 10";
    $result = mysqli_query($conn, $recentSql);
    if ($result) {
        $analytics['recent'] = mysqli_fetch_all($result, MYSQLI_ASSOC);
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
    <title>Report Analytics - Ayurvedam Admin</title>
    <link rel="stylesheet" href="../../assets/css/admin/report_management.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body class="admin-body">
<div class="admin-container">
    <div class="admin-header">
        <div class="admin-header-content">
            <h1><i class="fa-solid fa-chart-column"></i> Report Analytics</h1>
            <p>View detailed analytics and statistics for medical reports</p>
        </div>
    </div>
    <div class="admin-content">
<?php endif; ?>

<div class="report-analytics-shell" data-report-analytics-form>
    <div class="report-panel-head">
        <div>
            <p class="admin-kicker">Analytics</p>
            <h3>Report Analytics</h3>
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
        <div class="report-analytics-overview">
            <div class="report-analytics-grid">
                <div class="report-analytics-card primary">
                    <div class="report-analytics-icon">
                        <i class="fa-solid fa-file-lines"></i>
                    </div>
                    <div class="report-analytics-info">
                        <h4><?= report_analytics_h((string) ($analytics['total'] ?? 0)) ?></h4>
                        <p>Total Reports</p>
                    </div>
                </div>

                <div class="report-analytics-card success">
                    <div class="report-analytics-icon">
                        <i class="fa-solid fa-check-circle"></i>
                    </div>
                    <div class="report-analytics-info">
                        <h4><?= report_analytics_h((string) ($analytics['by_status']['completed'] ?? 0)) ?></h4>
                        <p>Completed</p>
                    </div>
                </div>

                <div class="report-analytics-card warning">
                    <div class="report-analytics-icon">
                        <i class="fa-solid fa-clock"></i>
                    </div>
                    <div class="report-analytics-info">
                        <h4><?= report_analytics_h((string) ($analytics['by_status']['pending'] ?? 0)) ?></h4>
                        <p>Pending</p>
                    </div>
                </div>

                <div class="report-analytics-card danger">
                    <div class="report-analytics-icon">
                        <i class="fa-solid fa-times-circle"></i>
                    </div>
                    <div class="report-analytics-info">
                        <h4><?= report_analytics_h((string) ($analytics['by_status']['rejected'] ?? 0)) ?></h4>
                        <p>Rejected</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="report-analytics-details">
            <div class="report-analytics-section">
                <h4>Reports by Status</h4>
                <div class="report-status-chart">
                    <?php if (!empty($analytics['by_status'])): ?>
                        <?php foreach ($analytics['by_status'] as $status => $count): ?>
                            <div class="report-status-bar">
                                <div class="report-status-label">
                                    <?= report_analytics_h(ucwords(str_replace('_', ' ', $status))) ?>
                                </div>
                                <div class="report-status-progress">
                                    <div class="report-status-fill" style="width: <?= ($count / ($analytics['total'] ?? 1)) * 100 ?>%"></div>
                                </div>
                                <div class="report-status-count"><?= $count ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>No status data available.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="report-analytics-section">
                <h4>Reports by Type</h4>
                <div class="report-type-chart">
                    <?php if (!empty($analytics['by_type'])): ?>
                        <?php foreach ($analytics['by_type'] as $type => $count): ?>
                            <div class="report-type-bar">
                                <div class="report-type-label"><?= report_analytics_h($type) ?></div>
                                <div class="report-type-count"><?= $count ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>No type data available.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="report-analytics-section">
                <h4>Monthly Reports (Last 6 Months)</h4>
                <div class="report-monthly-chart">
                    <?php if (!empty($analytics['monthly'])): ?>
                        <?php foreach ($analytics['monthly'] as $month => $count): ?>
                            <div class="report-month-bar">
                                <div class="report-month-label"><?= date('M Y', strtotime($month . '-01')) ?></div>
                                <div class="report-month-count"><?= $count ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p>No monthly data available.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="report-recent-section">
            <h4>Recent Reports</h4>
            <?php if (!empty($analytics['recent'])): ?>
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
                            <?php foreach (array_slice($analytics['recent'], 0, 5) as $report): ?>
                                <tr>
                                    <td><?= report_analytics_h((string) ($report['report_id'] ?? '')) ?></td>
                                    <td><?= report_analytics_h((string) ($report['patient_name'] ?? '')) ?></td>
                                    <td><?= report_analytics_h((string) ($report['report_type'] ?? '')) ?></td>
                                    <td>
                                        <span class="status-badge <?= report_analytics_h((string) ($report['report_status'] ?? 'pending')) ?>">
                                            <?= report_analytics_h(ucwords(str_replace('_', ' ', (string) ($report['report_status'] ?? 'pending')))) ?>
                                        </span>
                                    </td>
                                    <td><?= date('d M Y', strtotime((string) ($report['created_at'] ?? 'now'))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p>No recent reports found.</p>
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
