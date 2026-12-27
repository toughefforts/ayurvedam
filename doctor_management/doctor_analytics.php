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
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/image_helpers.php';

/*
|--------------------------------------------------------------------------
| Asset Paths
|--------------------------------------------------------------------------
*/
$doctorAnalyticsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $doctorAnalyticsCssHref = admin_url('/assets/css/admin/doctor_management.css');
} else {
    $doctorAnalyticsCssHref = $isEmbeddedView
        ? 'assets/css/admin/doctor_management.css'
        : '../assets/css/admin/doctor_management.css';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('dm_global_connection')) {
    function dm_global_connection(): ?mysqli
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
    $globalConn = dm_global_connection();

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

if (!function_exists('dm_clean_string')) {
    function dm_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('dm_table_exists')) {
    function dm_table_exists(mysqli $conn, string $tableName): bool
    {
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

if (!function_exists('dm_get_table_columns')) {
    function dm_get_table_columns(mysqli $conn, string $tableName): array
    {
        $columns = [];

        if (!dm_table_exists($conn, $tableName)) {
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

if (!function_exists('dm_column_exists')) {
    function dm_column_exists(mysqli $conn, string $tableName, string $columnName): bool
    {
        static $cache = [];

        $cacheKey = $tableName;
        if (!isset($cache[$cacheKey])) {
            $cache[$cacheKey] = dm_get_table_columns($conn, $tableName);
        }

        return in_array($columnName, $cache[$cacheKey], true);
    }
}

if (!function_exists('dm_format_date')) {
    function dm_format_date(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value || $value === '0000-00-00 00:00:00') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

if (!function_exists('dm_status_class')) {
    function dm_status_class(?string $status): string
    {
        $value = strtolower(trim((string) $status));

        if ($value === 'active') {
            return 'success';
        }

        if ($value === 'inactive') {
            return 'danger';
        }

        return 'secondary';
    }
}

if (!function_exists('dm_fetch_single_count')) {
    function dm_fetch_single_count(mysqli $conn, string $sql): int
    {
        $result = mysqli_query($conn, $sql);
        if (!$result) {
            return 0;
        }

        $row = mysqli_fetch_row($result);
        mysqli_free_result($result);

        return (int) ($row[0] ?? 0);
    }
}

if (!function_exists('dm_fetch_grouped_stats')) {
    function dm_fetch_grouped_stats(mysqli $conn, string $column, int $limit = 10): array
    {
        if (!dm_column_exists($conn, 'doctors', $column)) {
            return [];
        }

        $safeColumn = str_replace('`', '``', $column);
        $limit = max(1, $limit);

        $sql = "
            SELECT 
                COALESCE(NULLIF(TRIM(`{$safeColumn}`), ''), 'Not specified') AS label,
                COUNT(*) AS total
            FROM `doctors`
            GROUP BY label
            ORDER BY total DESC, label ASC
            LIMIT {$limit}
        ";

        $result = mysqli_query($conn, $sql);
        if (!$result) {
            return [];
        }

        $rows = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $rows[] = [
                'label' => (string) ($row['label'] ?? 'Not specified'),
                'total' => (int) ($row['total'] ?? 0),
            ];
        }

        mysqli_free_result($result);
        return $rows;
    }
}

if (!function_exists('dm_fetch_recent_doctors')) {
    function dm_fetch_recent_doctors(mysqli $conn, int $limit = 8): array
    {
        $columns = dm_get_table_columns($conn, 'doctors');
        $selectParts = [];
        $allowedSelect = [
            'id',
            'name',
            'image_path',
            'qualification',
            'specialty',
            'experience',
            'availability',
            'department',
            'status',
            'created_at',
        ];

        foreach ($allowedSelect as $column) {
            if (in_array($column, $columns, true)) {
                $selectParts[] = "`{$column}`";
            }
        }

        if (empty($selectParts)) {
            $selectParts[] = '*';
        }

        $limit = max(1, $limit);

        $orderBy = in_array('created_at', $columns, true)
            ? " ORDER BY `created_at` DESC, `id` DESC"
            : (in_array('id', $columns, true) ? " ORDER BY `id` DESC" : '');

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `doctors`" . $orderBy . " LIMIT {$limit}";
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            return [];
        }

        $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
        mysqli_free_result($result);

        return $rows;
    }
}

if (!function_exists('dm_fetch_analytics_summary')) {
    function dm_fetch_analytics_summary(mysqli $conn): array
    {
        $summary = [
            'total_doctors' => 0,
            'active_doctors' => 0,
            'inactive_doctors' => 0,
            'new_this_month' => 0,
        ];

        if (!dm_table_exists($conn, 'doctors')) {
            return $summary;
        }

        $summary['total_doctors'] = dm_fetch_single_count($conn, "SELECT COUNT(*) FROM `doctors`");

        if (dm_column_exists($conn, 'doctors', 'status')) {
            $summary['active_doctors'] = dm_fetch_single_count(
                $conn,
                "SELECT COUNT(*) FROM `doctors` WHERE LOWER(COALESCE(`status`, '')) = 'active'"
            );

            $summary['inactive_doctors'] = dm_fetch_single_count(
                $conn,
                "SELECT COUNT(*) FROM `doctors` WHERE LOWER(COALESCE(`status`, '')) = 'inactive'"
            );
        }

        if (dm_column_exists($conn, 'doctors', 'created_at')) {
            $summary['new_this_month'] = dm_fetch_single_count(
                $conn,
                "SELECT COUNT(*) FROM `doctors` WHERE `created_at` >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
            );
        }

        return $summary;
    }
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$errorMessage = '';
$summary = [
    'total_doctors' => 0,
    'active_doctors' => 0,
    'inactive_doctors' => 0,
    'new_this_month' => 0,
];
$departmentStats = [];
$statusStats = [];
$specialtyStats = [];
$recentDoctors = [];

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;

if ($hasDatabaseConnection && dm_table_exists($conn, 'doctors')) {
    $summary = dm_fetch_analytics_summary($conn);
    $departmentStats = dm_fetch_grouped_stats($conn, 'department', 10);
    $statusStats = dm_fetch_grouped_stats($conn, 'status', 10);
    $specialtyStats = dm_fetch_grouped_stats($conn, 'specialty', 10);
    $recentDoctors = dm_fetch_recent_doctors($conn, 8);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = 'Doctors table is not available in the database.';
}
?>

<?php if (defined('DM_PROCESS_ONLY') && DM_PROCESS_ONLY): ?>
<?php return; ?>
<?php endif; ?>

<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Analytics</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($doctorAnalyticsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php endif; ?>

<div class="patient-module-page doctor-module-page">
    <div class="patient-module-container doctor-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Doctor Management</p>
                <h1>Doctor Analytics</h1>
                <p class="subtext">Overview of doctor records, department distribution, specialty distribution, and recent additions.</p>
            </div>
            <div class="record-count">
                <span>Total Doctors</span>
                <strong><?php echo htmlspecialchars((string) ($summary['total_doctors'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <div class="section-card">
            <h2 class="section-title">
                <i class="fa-solid fa-chart-column"></i>
                Analytics Overview
            </h2>

            <div class="view-patient-grid">
                <div class="view-card">
                    <span class="view-label">Total Doctors</span>
                    <div class="view-value"><?php echo htmlspecialchars((string) ($summary['total_doctors'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></div>
                    <small class="form-note">All doctor records in database</small>
                </div>

                <div class="view-card">
                    <span class="view-label">Active Doctors</span>
                    <div class="view-value"><?php echo htmlspecialchars((string) ($summary['active_doctors'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></div>
                    <small class="form-note">Doctors currently marked active</small>
                </div>

                <div class="view-card">
                    <span class="view-label">Inactive Doctors</span>
                    <div class="view-value"><?php echo htmlspecialchars((string) ($summary['inactive_doctors'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></div>
                    <small class="form-note">Doctors currently marked inactive</small>
                </div>

                <div class="view-card">
                    <span class="view-label">New This Month</span>
                    <div class="view-value"><?php echo htmlspecialchars((string) ($summary['new_this_month'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></div>
                    <small class="form-note">Doctors added in current month</small>
                </div>
            </div>
        </div>

        <div class="section-card">
            <h2 class="section-title">
                <i class="fa-solid fa-building"></i>
                Department Distribution
            </h2>

            <?php if (!empty($departmentStats)): ?>
                <div class="patients-table-wrap">
                    <table class="patients-table">
                        <thead>
                            <tr>
                                <th><i class="fa-solid fa-building"></i>Department</th>
                                <th><i class="fa-solid fa-user-doctor"></i>Total Doctors</th>
                                <th><i class="fa-solid fa-percent"></i>Percentage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($departmentStats as $row): ?>
                                <?php
                                    $totalDoctors = max(1, (int) ($summary['total_doctors'] ?? 0));
                                    $percentage = ((int) ($row['total'] ?? 0) / $totalDoctors) * 100;
                                ?>
                                <tr>
                                    <td data-label="Department"><?php echo htmlspecialchars((string) ($row['label'] ?? 'Not specified'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Total Doctors"><?php echo htmlspecialchars((string) ($row['total'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Percentage"><?php echo htmlspecialchars(number_format($percentage, 1), ENT_QUOTES, 'UTF-8'); ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-wrap">
                        <i class="fa-solid fa-building"></i>
                        <p>No department analytics available.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="section-card">
            <h2 class="section-title">
                <i class="fa-solid fa-stethoscope"></i>
                Specialty Distribution
            </h2>

            <?php if (!empty($specialtyStats)): ?>
                <div class="patients-table-wrap">
                    <table class="patients-table">
                        <thead>
                            <tr>
                                <th><i class="fa-solid fa-stethoscope"></i>Specialty</th>
                                <th><i class="fa-solid fa-user-doctor"></i>Total Doctors</th>
                                <th><i class="fa-solid fa-percent"></i>Percentage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($specialtyStats as $row): ?>
                                <?php
                                    $totalDoctors = max(1, (int) ($summary['total_doctors'] ?? 0));
                                    $percentage = ((int) ($row['total'] ?? 0) / $totalDoctors) * 100;
                                ?>
                                <tr>
                                    <td data-label="Specialty"><?php echo htmlspecialchars((string) ($row['label'] ?? 'Not specified'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Total Doctors"><?php echo htmlspecialchars((string) ($row['total'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Percentage"><?php echo htmlspecialchars(number_format($percentage, 1), ENT_QUOTES, 'UTF-8'); ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-wrap">
                        <i class="fa-solid fa-stethoscope"></i>
                        <p>No specialty analytics available.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="section-card">
            <h2 class="section-title">
                <i class="fa-solid fa-circle-info"></i>
                Status Distribution
            </h2>

            <?php if (!empty($statusStats)): ?>
                <div class="patients-table-wrap">
                    <table class="patients-table">
                        <thead>
                            <tr>
                                <th><i class="fa-solid fa-circle-info"></i>Status</th>
                                <th><i class="fa-solid fa-user-doctor"></i>Total Doctors</th>
                                <th><i class="fa-solid fa-percent"></i>Percentage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($statusStats as $row): ?>
                                <?php
                                    $totalDoctors = max(1, (int) ($summary['total_doctors'] ?? 0));
                                    $percentage = ((int) ($row['total'] ?? 0) / $totalDoctors) * 100;
                                    $statusLabel = (string) ($row['label'] ?? 'Not specified');
                                ?>
                                <tr>
                                    <td data-label="Status">
                                        <span class="status-badge <?php echo htmlspecialchars(dm_status_class($statusLabel), ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars(ucfirst($statusLabel), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-label="Total Doctors"><?php echo htmlspecialchars((string) ($row['total'] ?? 0), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Percentage"><?php echo htmlspecialchars(number_format($percentage, 1), ENT_QUOTES, 'UTF-8'); ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-wrap">
                        <i class="fa-solid fa-circle-info"></i>
                        <p>No status analytics available.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="section-card">
            <h2 class="section-title">
                <i class="fa-solid fa-clock-rotate-left"></i>
                Recently Added Doctors
            </h2>

            <?php if (!empty($recentDoctors)): ?>
                <div class="patients-table-wrap">
                    <table class="patients-table">
                        <thead>
                            <tr>
                                <th><i class="fa-solid fa-hashtag"></i>ID</th>
                                <th><i class="fa-solid fa-image"></i>Photo</th>
                                <th><i class="fa-solid fa-user-doctor"></i>Name</th>
                                <th><i class="fa-solid fa-phone"></i>Qualification / Specialty</th>
                                <th><i class="fa-solid fa-building"></i>Department</th>
                                <th><i class="fa-solid fa-clock"></i>Created At</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentDoctors as $doctor): ?>
                                <?php $doctorImageUrl = dm_build_image_url((string) ($doctor['image_path'] ?? '')); ?>
                                <tr>
                                    <td data-label="ID"><?php echo htmlspecialchars((string) ($doctor['id'] ?? '0'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Photo">
                                        <?php if ($doctorImageUrl !== ''): ?>
                                            <img
                                                src="<?php echo htmlspecialchars($doctorImageUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                                alt="<?php echo htmlspecialchars((string) ($doctor['name'] ?? 'Doctor'), ENT_QUOTES, 'UTF-8'); ?>"
                                                class="doctor-inline-photo"
                                                loading="lazy"
                                            >
                                        <?php else: ?>
                                            <span class="doctor-inline-photo doctor-inline-photo--empty">
                                                <i class="fa-solid fa-user-doctor"></i>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Name"><?php echo htmlspecialchars((string) ($doctor['name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Qualification / Specialty">
                                        <?php
                                            $qualification = trim((string) ($doctor['qualification'] ?? ''));
                                            $specialty = trim((string) ($doctor['specialty'] ?? ''));
                                            $combined = trim($qualification . ($qualification !== '' && $specialty !== '' ? ' / ' : '') . $specialty);
                                            echo htmlspecialchars($combined !== '' ? $combined : 'Not available', ENT_QUOTES, 'UTF-8');
                                        ?>
                                    </td>
                                    <td data-label="Department"><?php echo htmlspecialchars((string) ($doctor['department'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Created At"><?php echo htmlspecialchars(dm_format_date((string) ($doctor['created_at'] ?? null)), ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-wrap">
                        <i class="fa-solid fa-user-doctor"></i>
                        <p>No recent doctor records found.</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
