<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$searchPatientsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $searchPatientsCssHref = admin_url('/assets/css/admin/patient_management.css');
} else {
    $searchPatientsCssHref = $isEmbeddedView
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
if (!function_exists('pm_clean_string')) {
    function pm_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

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

if (!function_exists('pm_get_patient_primary_key')) {
    function pm_get_patient_primary_key(mysqli $conn): string
    {
        if (pm_column_exists($conn, 'patients', 'id')) {
            return 'id';
        }

        if (pm_column_exists($conn, 'patients', 'patient_id')) {
            return 'patient_id';
        }

        return 'id';
    }
}

if (!function_exists('pm_get_patient_status_column')) {
    function pm_get_patient_status_column(mysqli $conn): string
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

if (!function_exists('pm_format_status')) {
    function pm_format_status(array $patient, string $statusColumn): string
    {
        if ($statusColumn === 'is_approved') {
            return ((string) ($patient['is_approved'] ?? '0') === '1') ? 'approved' : 'pending';
        }

        $status = strtolower(trim((string) ($patient[$statusColumn] ?? 'pending')));
        return $status !== '' ? $status : 'pending';
    }
}

if (!function_exists('pm_search_build_query')) {
    function pm_search_build_query(mysqli $conn, string $searchTerm): array
    {
        $columns = pm_get_table_columns($conn, 'patients');

        $selectColumns = [
            'id',
            'patient_id',
            'ayur_id',
            'name',
            'gender',
            'dob',
            'phone',
            'city',
            'state',
            'approval_status',
            'status',
            'is_approved',
            'created_at',
        ];

        $finalSelect = [];
        foreach ($selectColumns as $column) {
            if (in_array($column, $columns, true)) {
                $finalSelect[] = "`{$column}`";
            }
        }

        if (empty($finalSelect)) {
            $finalSelect[] = '*';
        }

        $sql = "SELECT " . implode(', ', $finalSelect) . " FROM `patients`";
        $params = [];
        $types = '';

        if ($searchTerm !== '') {
            $searchableColumns = [
                'ayur_id',
                'name',
                'phone',
                'city',
                'state',
                'identity_number',
                'nationality',
            ];

            $whereParts = [];
            foreach ($searchableColumns as $column) {
                if (in_array($column, $columns, true)) {
                    $whereParts[] = "`{$column}` LIKE ?";
                    $params[] = '%' . $searchTerm . '%';
                    $types .= 's';
                }
            }

            if (!empty($whereParts)) {
                $sql .= " WHERE " . implode(' OR ', $whereParts);
            }
        }

        if (in_array('ayur_id', $columns, true)) {
            $sql .= " ORDER BY 
                CASE
                    WHEN LOWER(`ayur_id`) REGEXP '^ayur[0-9]+$'
                    THEN CAST(SUBSTRING(LOWER(`ayur_id`), 5) AS UNSIGNED)
                    ELSE 999999999
                END ASC,
                `ayur_id` ASC";
        } elseif (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` DESC";
        } elseif (in_array('patient_id', $columns, true)) {
            $sql .= " ORDER BY `patient_id` DESC";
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

if (!function_exists('pm_search_fetch_patients')) {
    function pm_search_fetch_patients(mysqli $conn, string $searchTerm = ''): array
    {
        if (!pm_table_exists($conn, 'patients')) {
            return [];
        }

        $queryData = pm_search_build_query($conn, $searchTerm);
        $stmt = mysqli_prepare($conn, $queryData['sql']);

        if (!$stmt) {
            return [];
        }

        if (!empty($queryData['params'])) {
            mysqli_stmt_bind_param($stmt, $queryData['types'], ...$queryData['params']);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $patients = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $patients[] = $row;
            }
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $patients;
    }
}

if (!function_exists('pm_search_form_target')) {
    function pm_search_form_target(): string
    {
        $target = trim((string) ($GLOBALS['panelUrl'] ?? ''));

        if ($target === '' && function_exists('admin_url')) {
            $target = admin_url('/admin_panel');
        }

        if ($target === '') {
            $target = $_SERVER['PHP_SELF'] ?? basename(__FILE__);
        }

        return $target;
    }
}

if (!function_exists('pm_search_session_key')) {
    function pm_search_session_key(): string
    {
        return 'admin_panel_patient_search_term';
    }
}

/*
|--------------------------------------------------------------------------
| Page Data
|--------------------------------------------------------------------------
*/
$errorMessage = '';
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$searchTerm = $isEmbeddedView
    ? trim((string) ($_SESSION[pm_search_session_key()] ?? ''))
    : pm_clean_string($_GET['search'] ?? '');
$patients = [];

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$patientTableExists = $hasDatabaseConnection && pm_table_exists($conn, 'patients');
$statusColumn = $patientTableExists ? pm_get_patient_status_column($conn) : '';

if (!$hasDatabaseConnection) {
    $errorMessage = 'Database connection failed. Please check db.php file.';
} elseif (!$patientTableExists) {
    $errorMessage = 'Patients table is not available in the database.';
} else {
    $patients = pm_search_fetch_patients($conn, $searchTerm);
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
    <title>Search Patients</title>
    <link rel="stylesheet" href="<?php echo pm_escape($searchPatientsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo pm_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page">
    <div class="delete-patient-container">

        <div class="page-header">
            <div>
                <p class="kicker">Patient Management</p>
                <h1>Search Patients</h1>
                <p class="subtext">Ayur ID, name, mobile number, city, state aur other patient details ke basis par search karo.</p>
            </div>
            <div class="record-count">
                <span>Search Results</span>
                <strong><?php echo count($patients); ?></strong>
            </div>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo pm_escape($errorMessage); ?></span>
            </div>
        <?php endif; ?>

        <div class="toolbar-card" data-search-patient-panel>
            <form
                method="<?php echo $isEmbeddedView ? 'POST' : 'GET'; ?>"
                action="<?php echo pm_escape(pm_search_form_target()); ?>"
                class="search-form"
                autocomplete="off"
            >
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="<?php echo $isEmbeddedView ? 'patient_search_term' : 'search'; ?>"
                        placeholder="Search by Ayur ID, name, phone, city, state"
                        value="<?php echo pm_escape($searchTerm); ?>"
                        data-search-patient-input
                    >
                </div>

                <div class="toolbar-actions">
                    <?php if ($isEmbeddedView && $adminCsrfToken !== ''): ?>
                        <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                    <?php endif; ?>

                    <button
                        type="submit"
                        class="btn btn-primary"
                        <?php if ($isEmbeddedView): ?>
                            name="panel_action"
                            value="patient_search"
                        <?php endif; ?>
                    >
                        <i class="fa-solid fa-magnifying-glass"></i>
                        Search
                    </button>

                    <?php if ($isEmbeddedView): ?>
                        <button type="submit" class="btn btn-light" name="panel_action" value="patient_search_clear">
                            <i class="fa-solid fa-rotate-right"></i>
                            Reset
                        </button>
                    <?php else: ?>
                        <a href="<?php echo pm_escape($_SERVER['PHP_SELF'] ?? ''); ?>" class="btn btn-light">
                            <i class="fa-solid fa-rotate-right"></i>
                            Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Patient Search Results</h2>
                <p>
                    <?php if ($searchTerm !== ''): ?>
                        Showing matching records for: <strong><?php echo pm_escape($searchTerm); ?></strong>
                    <?php else: ?>
                        Enter a keyword above to search patients. Without search keyword, all records are shown.
                    <?php endif; ?>
                </p>
            </div>

            <div class="table-responsive">
                <table class="patients-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-id-card"></i>Ayur ID</th>
                            <th><i class="fa-solid fa-user"></i>Name</th>
                            <th><i class="fa-solid fa-venus-mars"></i>Gender</th>
                            <th><i class="fa-solid fa-phone"></i>Phone</th>
                            <th><i class="fa-solid fa-location-dot"></i>City / State</th>
                            <th><i class="fa-solid fa-circle-info"></i>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($patients)): ?>
                            <?php foreach ($patients as $patient): ?>
                                <?php
                                    $statusValue = pm_format_status($patient, $statusColumn);
                                    $statusClass = 'status-pending';

                                    if ($statusValue === 'approved') {
                                        $statusClass = 'status-approved';
                                    } elseif ($statusValue === 'rejected') {
                                        $statusClass = 'status-rejected';
                                    }

                                    $city = trim((string) ($patient['city'] ?? ''));
                                    $state = trim((string) ($patient['state'] ?? ''));
                                    $locationText = 'N/A';

                                    if ($city !== '' && $state !== '') {
                                        $locationText = $city . ', ' . $state;
                                    } elseif ($city !== '') {
                                        $locationText = $city;
                                    } elseif ($state !== '') {
                                        $locationText = $state;
                                    }
                                ?>
                                <tr>
                                    <td><?php echo pm_escape($patient['ayur_id'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['name'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['gender'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['phone'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($locationText); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo pm_escape($statusClass); ?>">
                                            <?php echo pm_escape(ucfirst($statusValue)); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-user-magnifying-glass"></i>
                                        <p>
                                            <?php echo $searchTerm !== ''
                                                ? 'No patients found for the entered search keyword.'
                                                : 'No patient records found.'; ?>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
