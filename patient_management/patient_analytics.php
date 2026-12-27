<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$patientAnalyticsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $patientAnalyticsCssHref = admin_url('/assets/css/admin/patient_management.css');
} else {
    $patientAnalyticsCssHref = $isEmbeddedView
        ? 'assets/css/admin/patient_management.css'
        : '../assets/css/admin/patient_management.css';
}

/*
|--------------------------------------------------------------------------
| Database Connection
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../config/db.php';

/*
|--------------------------------------------------------------------------
| Database Resolver
|--------------------------------------------------------------------------
*/
if (!function_exists('pm_global_connection')) {
    function pm_global_connection(): ?mysqli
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
    $globalConn = pm_global_connection();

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

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('pm_escape')) {
    function pm_escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('pm_table_exists')) {
    function pm_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('pm_get_table_columns')) {
    function pm_get_table_columns(mysqli $conn, string $tableName): array
    {
        $columns = [];

        if (!pm_table_exists($conn, $tableName)) {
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

if (!function_exists('pm_column_exists')) {
    function pm_column_exists(mysqli $conn, string $tableName, string $columnName): bool
    {
        static $cache = [];

        if (!isset($cache[$tableName])) {
            $cache[$tableName] = pm_get_table_columns($conn, $tableName);
        }

        return in_array($columnName, $cache[$tableName], true);
    }
}

if (!function_exists('pm_scalar_query')) {
    function pm_scalar_query(mysqli $conn, string $sql): int
    {
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            return 0;
        }

        $row = mysqli_fetch_row($result);
        mysqli_free_result($result);

        return isset($row[0]) ? (int) $row[0] : 0;
    }
}

if (!function_exists('pm_status_column')) {
    function pm_status_column(mysqli $conn): string
    {
        if (pm_column_exists($conn, 'patients', 'approval_status')) {
            return 'approval_status';
        }

        if (pm_column_exists($conn, 'patients', 'status')) {
            return 'status';
        }

        if (pm_column_exists($conn, 'patients', 'is_approved')) {
            return 'is_approved';
        }

        return '';
    }
}

if (!function_exists('pm_get_total_patients')) {
    function pm_get_total_patients(mysqli $conn): int
    {
        return pm_scalar_query($conn, "SELECT COUNT(*) FROM `patients`");
    }
}

if (!function_exists('pm_get_status_count')) {
    function pm_get_status_count(mysqli $conn, string $status): int
    {
        $statusColumn = pm_status_column($conn);

        if ($statusColumn === '') {
            return 0;
        }

        if ($statusColumn === 'is_approved') {
            if ($status === 'approved') {
                return pm_scalar_query($conn, "SELECT COUNT(*) FROM `patients` WHERE `is_approved` = 1");
            }

            if ($status === 'pending') {
                return pm_scalar_query($conn, "SELECT COUNT(*) FROM `patients` WHERE `is_approved` = 0");
            }

            return 0;
        }

        $safeStatus = mysqli_real_escape_string($conn, $status);
        return pm_scalar_query($conn, "SELECT COUNT(*) FROM `patients` WHERE LOWER(`{$statusColumn}`) = '{$safeStatus}'");
    }
}

if (!function_exists('pm_get_gender_count')) {
    function pm_get_gender_count(mysqli $conn, string $gender): int
    {
        if (!pm_column_exists($conn, 'patients', 'gender')) {
            return 0;
        }

        $safeGender = mysqli_real_escape_string($conn, strtolower($gender));
        return pm_scalar_query($conn, "SELECT COUNT(*) FROM `patients` WHERE LOWER(`gender`) = '{$safeGender}'");
    }
}

if (!function_exists('pm_get_blood_group_stats')) {
    function pm_get_blood_group_stats(mysqli $conn): array
    {
        if (!pm_column_exists($conn, 'patients', 'blood_group')) {
            return [];
        }

        $sql = "SELECT `blood_group`, COUNT(*) AS total
                FROM `patients`
                GROUP BY `blood_group`
                ORDER BY total DESC, `blood_group` ASC";

        $result = mysqli_query($conn, $sql);
        if (!$result) {
            return [];
        }

        $data = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $label = trim((string) ($row['blood_group'] ?? ''));
            if ($label === '') {
                $label = 'N/A';
            }

            $data[] = [
                'label' => $label,
                'total' => (int) ($row['total'] ?? 0),
            ];
        }

        mysqli_free_result($result);
        return $data;
    }
}

if (!function_exists('pm_get_occupation_stats')) {
    function pm_get_occupation_stats(mysqli $conn): array
    {
        if (!pm_column_exists($conn, 'patients', 'occupation')) {
            return [];
        }

        $sql = "SELECT `occupation`, COUNT(*) AS total
                FROM `patients`
                GROUP BY `occupation`
                ORDER BY total DESC, `occupation` ASC
                LIMIT 6";

        $result = mysqli_query($conn, $sql);
        if (!$result) {
            return [];
        }

        $data = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $label = trim((string) ($row['occupation'] ?? ''));
            if ($label === '') {
                $label = 'N/A';
            }

            $data[] = [
                'label' => $label,
                'total' => (int) ($row['total'] ?? 0),
            ];
        }

        mysqli_free_result($result);
        return $data;
    }
}

if (!function_exists('pm_get_recent_patients')) {
    function pm_get_recent_patients(mysqli $conn): array
    {
        $columns = pm_get_table_columns($conn, 'patients');
        if (empty($columns)) {
            return [];
        }

        $selectParts = [];
        foreach (['ayur_id', 'name', 'phone', 'email', 'created_at'] as $column) {
            if (in_array($column, $columns, true)) {
                $selectParts[] = "`{$column}`";
            }
        }

        if (empty($selectParts)) {
            $selectParts[] = '*';
        }

        $orderBy = '1 DESC';
        if (in_array('created_at', $columns, true)) {
            $orderBy = '`created_at` DESC';
        } elseif (in_array('id', $columns, true)) {
            $orderBy = '`id` DESC';
        } elseif (in_array('patient_id', $columns, true)) {
            $orderBy = '`patient_id` DESC';
        }

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `patients` ORDER BY {$orderBy} LIMIT 5";
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            return [];
        }

        $data = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $data[] = $row;
        }

        mysqli_free_result($result);
        return $data;
    }
}

if (!function_exists('pm_percent')) {
    function pm_percent(int $value, int $total): string
    {
        if ($total <= 0) {
            return '0%';
        }

        return number_format(($value / $total) * 100, 1) . '%';
    }
}

/*
|--------------------------------------------------------------------------
| Page Data
|--------------------------------------------------------------------------
*/
$errorMessage = '';
$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$patientTableExists = $hasDatabaseConnection && pm_table_exists($conn, 'patients');

$totalPatients = 0;
$approvedPatients = 0;
$pendingPatients = 0;
$rejectedPatients = 0;

$malePatients = 0;
$femalePatients = 0;
$otherPatients = 0;

$bloodGroupStats = [];
$occupationStats = [];
$recentPatients = [];

if (!$hasDatabaseConnection) {
    $errorMessage = 'Database connection failed. Please check db.php file.';
} elseif (!$patientTableExists) {
    $errorMessage = 'Patients table is not available in the database.';
} else {
    $totalPatients = pm_get_total_patients($conn);
    $approvedPatients = pm_get_status_count($conn, 'approved');
    $pendingPatients = pm_get_status_count($conn, 'pending');
    $rejectedPatients = pm_get_status_count($conn, 'rejected');

    $malePatients = pm_get_gender_count($conn, 'male');
    $femalePatients = pm_get_gender_count($conn, 'female');
    $otherPatients = pm_get_gender_count($conn, 'other');

    $bloodGroupStats = pm_get_blood_group_stats($conn);
    $occupationStats = pm_get_occupation_stats($conn);
    $recentPatients = pm_get_recent_patients($conn);
}
?>
<?php if (defined('PM_PROCESS_ONLY') && PM_PROCESS_ONLY): ?>
<?php return; ?>
<?php endif; ?>
<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Analytics</title>
    <link rel="stylesheet" href="<?php echo pm_escape($patientAnalyticsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo pm_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>

<div class="patient-module-page">
    <div class="patient-module-container">

        <div class="page-header">
            <div>
                <p class="kicker">Patient Management</p>
                <h1>Patient Analytics</h1>
                <p class="subtext">Total patients, approval status, gender distribution, blood group trends, occupation overview aur recent patient data ek jagah par dekho.</p>
            </div>
            <div class="record-count">
                <span>Total Patients</span>
                <strong><?php echo pm_escape((string) $totalPatients); ?></strong>
            </div>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo pm_escape($errorMessage); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage === ''): ?>
            <div class="section-card">
                <h2 class="section-title">Overview Cards</h2>

                <div class="view-patient-grid">
                    <div class="view-card">
                        <span class="view-label">Total Patients</span>
                        <div class="view-value"><?php echo pm_escape((string) $totalPatients); ?></div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Approved Patients</span>
                        <div class="view-value">
                            <?php echo pm_escape((string) $approvedPatients); ?>
                            <small class="form-note"><?php echo pm_escape(pm_percent($approvedPatients, $totalPatients)); ?> of total</small>
                        </div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Pending Patients</span>
                        <div class="view-value">
                            <?php echo pm_escape((string) $pendingPatients); ?>
                            <small class="form-note"><?php echo pm_escape(pm_percent($pendingPatients, $totalPatients)); ?> of total</small>
                        </div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Rejected Patients</span>
                        <div class="view-value">
                            <?php echo pm_escape((string) $rejectedPatients); ?>
                            <small class="form-note"><?php echo pm_escape(pm_percent($rejectedPatients, $totalPatients)); ?> of total</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="section-card">
                <h2 class="section-title">Gender Distribution</h2>

                <div class="view-patient-grid">
                    <div class="view-card">
                        <span class="view-label">Male</span>
                        <div class="view-value">
                            <?php echo pm_escape((string) $malePatients); ?>
                            <small class="form-note"><?php echo pm_escape(pm_percent($malePatients, $totalPatients)); ?> of total</small>
                        </div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Female</span>
                        <div class="view-value">
                            <?php echo pm_escape((string) $femalePatients); ?>
                            <small class="form-note"><?php echo pm_escape(pm_percent($femalePatients, $totalPatients)); ?> of total</small>
                        </div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Other</span>
                        <div class="view-value">
                            <?php echo pm_escape((string) $otherPatients); ?>
                            <small class="form-note"><?php echo pm_escape(pm_percent($otherPatients, $totalPatients)); ?> of total</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="section-card">
                <h2 class="section-title">Blood Group Statistics</h2>

                <?php if (!empty($bloodGroupStats)): ?>
                    <div class="patients-table-wrap">
                        <table class="patients-table">
                            <thead>
                                <tr>
                                    <th><i class="fa-solid fa-droplet"></i>Blood Group</th>
                                    <th><i class="fa-solid fa-users"></i>Total Patients</th>
                                    <th><i class="fa-solid fa-chart-pie"></i>Percentage</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bloodGroupStats as $row): ?>
                                    <tr>
                                        <td><?php echo pm_escape($row['label']); ?></td>
                                        <td><?php echo pm_escape((string) $row['total']); ?></td>
                                        <td><?php echo pm_escape(pm_percent((int) $row['total'], $totalPatients)); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-wrap">
                            <i class="fa-solid fa-droplet"></i>
                            <p>Blood group data not available.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="section-card">
                <h2 class="section-title">Top Occupations</h2>

                <?php if (!empty($occupationStats)): ?>
                    <div class="patients-table-wrap">
                        <table class="patients-table">
                            <thead>
                                <tr>
                                    <th><i class="fa-solid fa-briefcase"></i>Occupation</th>
                                    <th><i class="fa-solid fa-users"></i>Total Patients</th>
                                    <th><i class="fa-solid fa-chart-simple"></i>Percentage</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($occupationStats as $row): ?>
                                    <tr>
                                        <td><?php echo pm_escape($row['label']); ?></td>
                                        <td><?php echo pm_escape((string) $row['total']); ?></td>
                                        <td><?php echo pm_escape(pm_percent((int) $row['total'], $totalPatients)); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-wrap">
                            <i class="fa-solid fa-briefcase"></i>
                            <p>Occupation data not available.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div class="section-card">
                <h2 class="section-title">Recent Patients</h2>

                <?php if (!empty($recentPatients)): ?>
                    <div class="patients-table-wrap">
                        <table class="patients-table">
                            <thead>
                                <tr>
                                    <th><i class="fa-solid fa-id-card"></i>Ayur ID</th>
                                    <th><i class="fa-solid fa-user"></i>Name</th>
                                    <th><i class="fa-solid fa-phone"></i>Phone</th>
                                    <th><i class="fa-solid fa-envelope"></i>Email</th>
                                    <th><i class="fa-solid fa-calendar-plus"></i>Created At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentPatients as $patient): ?>
                                    <tr>
                                        <td><?php echo pm_escape($patient['ayur_id'] ?? 'N/A'); ?></td>
                                        <td><?php echo pm_escape($patient['name'] ?? 'N/A'); ?></td>
                                        <td><?php echo pm_escape($patient['phone'] ?? 'N/A'); ?></td>
                                        <td><?php echo pm_escape($patient['email'] ?? 'N/A'); ?></td>
                                        <td><?php echo pm_escape($patient['created_at'] ?? 'N/A'); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <div class="empty-wrap">
                            <i class="fa-solid fa-user-clock"></i>
                            <p>No recent patient records found.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

    </div>
</div>

<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
