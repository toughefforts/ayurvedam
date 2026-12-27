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

if (!function_exists('search_reports_table_exists')) {
    function search_reports_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('search_reports_h')) {
    function search_reports_h(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('search_reports_format_date')) {
    function search_reports_format_date(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

if (!function_exists('search_reports_status_class')) {
    function search_reports_status_class(?string $status): string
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

$searchTerm = trim((string) ($_GET['search'] ?? ($_SESSION['admin_panel_report_search_term'] ?? '')));
$reportsTableExists = search_reports_table_exists($conn, 'reports');
$reports = [];
$totalResults = 0;

if ($reportsTableExists && $searchTerm !== '') {
    $safeSearchTerm = mysqli_real_escape_string($conn, '%' . $searchTerm . '%');
    
    $countSql = "SELECT COUNT(*) FROM reports WHERE 
                 report_id LIKE '{$safeSearchTerm}' OR 
                 patient_name LIKE '{$safeSearchTerm}' OR 
                 report_type LIKE '{$safeSearchTerm}' OR 
                 doctor_name LIKE '{$safeSearchTerm}' OR 
                 report_status LIKE '{$safeSearchTerm}'";
    
    $countResult = mysqli_query($conn, $countSql);
    if ($countResult) {
        $row = mysqli_fetch_row($countResult);
        $totalResults = (int) ($row[0] ?? 0);
        mysqli_free_result($countResult);
    }
    
    $sql = "SELECT * FROM reports WHERE 
            report_id LIKE '{$safeSearchTerm}' OR 
            patient_name LIKE '{$safeSearchTerm}' OR 
            report_type LIKE '{$safeSearchTerm}' OR 
            doctor_name LIKE '{$safeSearchTerm}' OR 
            report_status LIKE '{$safeSearchTerm}'
            ORDER BY created_at DESC 
            LIMIT 50";
    
    $result = mysqli_query($conn, $sql);
    if ($result) {
        $reports = mysqli_fetch_all($result, MYSQLI_ASSOC);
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
    <title>Search Reports - Ayurvedam Admin</title>
    <link rel="stylesheet" href="../../assets/css/admin/report_management.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body class="admin-body">
<div class="admin-container">
    <div class="admin-header">
        <div class="admin-header-content">
            <h1><i class="fa-solid fa-magnifying-glass"></i> Search Reports</h1>
            <p>Search and find medical reports in the system</p>
        </div>
    </div>
    <div class="admin-content">
<?php endif; ?>

<div class="report-search-shell" data-search-report-form>
    <div class="report-panel-head">
        <div>
            <p class="admin-kicker">Search Reports</p>
            <h3>Report Search</h3>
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
        <form method="GET" action="<?= search_reports_h($_SERVER['REQUEST_URI'] ?? 'admin_panel') ?>" class="report-search-form">
            <div class="report-search-input-group">
                <input
                    type="search"
                    name="search"
                    value="<?= search_reports_h($searchTerm) ?>"
                    placeholder="Search by Report ID, patient name, report type, doctor, or status..."
                    class="report-search-input"
                >
                <button type="submit" class="admin-btn primary">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <span>Search</span>
                </button>
                <a href="?section=reports&feature=search-report" class="admin-btn">
                    <i class="fa-solid fa-times" aria-hidden="true"></i>
                    <span>Clear</span>
                </a>
            </div>
        </form>

        <?php if ($searchTerm !== ''): ?>
            <div class="report-search-results">
                <div class="report-search-info">
                    <p>
                        Found <strong><?= $totalResults ?></strong> result(s) for 
                        <strong>"<?= search_reports_h($searchTerm) ?>"</strong>
                    </p>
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
                                            <span class="report-id-chip"><?= search_reports_h((string) ($report['report_id'] ?? 'N/A')) ?></span>
                                        </td>
                                        <td><?= search_reports_h((string) ($report['patient_name'] ?? 'Unknown')) ?></td>
                                        <td><?= search_reports_h((string) ($report['report_type'] ?? 'N/A')) ?></td>
                                        <td><?= search_reports_h((string) ($report['doctor_name'] ?? 'N/A')) ?></td>
                                        <td>
                                            <span class="status-badge <?= search_reports_status_class((string) ($report['report_status'] ?? 'pending')) ?>">
                                                <?= search_reports_h(ucwords(str_replace('_', ' ', (string) ($report['report_status'] ?? 'pending')))) ?>
                                            </span>
                                        </td>
                                        <td><?= search_reports_h((string) ($report['report_date'] ?? 'N/A')) ?></td>
                                        <td><?= search_reports_format_date((string) ($report['created_at'] ?? null)) ?></td>
                                        <td>
                                            <div class="report-action-buttons">
                                                <a href="?section=reports&feature=view-report&report_id=<?= search_reports_h((string) ($report['report_id'] ?? '')) ?>" class="admin-btn small" title="View">
                                                    <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                                </a>
                                                <a href="?section=reports&feature=edit-report&report_id=<?= search_reports_h((string) ($report['report_id'] ?? '')) ?>" class="admin-btn small" title="Edit">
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
                        <h4>No Results Found</h4>
                        <p>No reports found matching your search criteria.</p>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="report-placeholder-box">
                <h4>Enter Search Criteria</h4>
                <p>Use the search form above to find reports by Report ID, patient name, report type, doctor, or status.</p>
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
