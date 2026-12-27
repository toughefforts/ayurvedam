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

/*
|--------------------------------------------------------------------------
| Asset Paths
|--------------------------------------------------------------------------
*/
$deletePatientsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $deletePatientsCssHref = admin_url('/assets/css/admin/patient_management.css');
} else {
    $deletePatientsCssHref = $isEmbeddedView
        ? 'assets/css/admin/patient_management.css'
        : '../assets/css/admin/patient_management.css';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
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

if (!function_exists('pm_flash_storage_key')) {
    function pm_flash_storage_key(string $scope = 'default'): string
    {
        $scope = strtolower(trim($scope));
        if ($scope === '' || $scope === 'default') {
            return 'pm_flash';
        }

        $scope = preg_replace('/[^a-z0-9_-]+/', '_', $scope) ?? 'default';
        $scope = trim($scope, '_');

        return $scope === '' ? 'pm_flash' : 'pm_flash_' . $scope;
    }
}

if (!function_exists('pm_set_flash')) {
    function pm_set_flash(string $type, string $message, string $scope = 'default'): void
    {
        $_SESSION[pm_flash_storage_key($scope)] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('pm_get_flash')) {
    function pm_get_flash(string $scope = 'default'): array
    {
        $sessionKey = pm_flash_storage_key($scope);
        $flash = $_SESSION[$sessionKey] ?? [];
        unset($_SESSION[$sessionKey]);
        return is_array($flash) ? $flash : [];
    }
}

if (!function_exists('pm_redirect_same_page')) {
    function pm_redirect_same_page(): void
    {
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'delete-patient';

        $target = trim((string) ($GLOBALS['panelUrl'] ?? ''));
        if ($target === '' && function_exists('admin_url')) {
            $target = admin_url('/admin_panel');
        }

        if ($target === '') {
            $target = $_SERVER['PHP_SELF'] ?? '';
        }

        if ($target === '') {
            $target = basename(__FILE__);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('pm_clean_string')) {
    function pm_clean_string(?string $value): string
    {
        return trim((string) $value);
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

        $cacheKey = $tableName;
        if (!isset($cache[$cacheKey])) {
            $cache[$cacheKey] = pm_get_table_columns($conn, $tableName);
        }

        return in_array($columnName, $cache[$cacheKey], true);
    }
}

if (!function_exists('pm_identity_upload_dir')) {
    function pm_identity_upload_dir(): string
    {
        return __DIR__ . '/../uploads/identity_proofs/';
    }
}

if (!function_exists('pm_delete_uploaded_identity_file')) {
    function pm_delete_uploaded_identity_file(string $filename): void
    {
        $filename = trim($filename);

        if ($filename === '') {
            return;
        }

        $path = pm_identity_upload_dir() . $filename;

        if (is_file($path)) {
            @unlink($path);
        }
    }
}

if (!function_exists('pm_get_patient_primary_key')) {
    function pm_get_patient_primary_key(mysqli $conn): string
    {
        foreach (['id', 'patient_id'] as $possibleKey) {
            if (pm_column_exists($conn, 'patients', $possibleKey)) {
                return $possibleKey;
            }
        }

        return 'id';
    }
}

/*
|--------------------------------------------------------------------------
| Delete Patients Specific Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('pm_delete_build_patients_select_query')) {
    function pm_delete_build_patients_select_query(mysqli $conn, string $search = ''): array
    {
        $columns = pm_get_table_columns($conn, 'patients');
        $selectParts = [];
        $allowedSelect = [
            'id',
            'patient_id',
            'ayur_id',
            'name',
            'gender',
            'phone',
            'email',
            'approval_status',
            'status',
            'identity_file',
        ];

        foreach ($allowedSelect as $column) {
            if (in_array($column, $columns, true)) {
                $selectParts[] = "`{$column}`";
            }
        }

        if (empty($selectParts)) {
            $selectParts[] = '*';
        }

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `patients`";
        $params = [];
        $types = '';

        if ($search !== '') {
            $searchableColumns = [];
            foreach (['ayur_id', 'name', 'phone', 'email'] as $col) {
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

        if (in_array('ayur_id', $columns, true)) {
            $sql .= " ORDER BY 
                CASE 
                    WHEN LOWER(`ayur_id`) REGEXP '^ayur[0-9]+$'
                    THEN CAST(SUBSTRING(LOWER(`ayur_id`), 5) AS UNSIGNED)
                    ELSE 999999999
                END ASC,
                `ayur_id` ASC";
        } elseif (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` ASC";
        } elseif (in_array('patient_id', $columns, true)) {
            $sql .= " ORDER BY `patient_id` ASC";
        } else {
            $sql .= " ORDER BY 1 ASC";
        }

        return [
            'sql' => $sql,
            'params' => $params,
            'types' => $types,
        ];
    }
}

if (!function_exists('pm_delete_fetch_patients')) {
    function pm_delete_fetch_patients(mysqli $conn, string $search = ''): array
    {
        $queryData = pm_delete_build_patients_select_query($conn, $search);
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

if (!function_exists('pm_delete_find_patient_for_delete')) {
    function pm_delete_find_patient_for_delete(mysqli $conn, string $patientKey): ?array
    {
        $patientKey = trim($patientKey);
        if ($patientKey === '') {
            return null;
        }

        $columns = pm_get_table_columns($conn, 'patients');
        $whereParts = [];
        $params = [];
        $types = '';

        if (in_array('ayur_id', $columns, true)) {
            $whereParts[] = "`ayur_id` = ?";
            $params[] = $patientKey;
            $types .= 's';
        }

        $primaryKey = pm_get_patient_primary_key($conn);
        if (in_array($primaryKey, $columns, true) && ctype_digit($patientKey)) {
            $whereParts[] = "`{$primaryKey}` = ?";
            $params[] = (int) $patientKey;
            $types .= 'i';
        }

        if (empty($whereParts)) {
            return null;
        }

        $sql = "SELECT * FROM `patients` WHERE " . implode(' OR ', $whereParts) . " LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $patient = null;
        if ($result && ($row = mysqli_fetch_assoc($result))) {
            $patient = $row;
            mysqli_free_result($result);
        } elseif ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $patient;
    }
}

if (!function_exists('pm_delete_patient_record')) {
    function pm_delete_patient_record(mysqli $conn, array $patient): bool
    {
        $columns = pm_get_table_columns($conn, 'patients');

        if (
            isset($patient['ayur_id']) &&
            in_array('ayur_id', $columns, true) &&
            trim((string) $patient['ayur_id']) !== ''
        ) {
            $sql = "DELETE FROM `patients` WHERE `ayur_id` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                return false;
            }

            $ayurId = (string) $patient['ayur_id'];
            mysqli_stmt_bind_param($stmt, 's', $ayurId);
            $success = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            return $success;
        }

        $primaryKey = pm_get_patient_primary_key($conn);
        if (in_array($primaryKey, $columns, true) && isset($patient[$primaryKey])) {
            $sql = "DELETE FROM `patients` WHERE `{$primaryKey}` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                return false;
            }

            $id = (int) $patient[$primaryKey];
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
$patients = [];
$searchTerm = pm_clean_string($_GET['search'] ?? '');

$flash = pm_get_flash('delete-patient');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$panelAction = trim((string) ($_POST['panel_action'] ?? ''));
$isDeleteSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($panelAction === 'patient_delete');

if ($isDeleteSubmission) {
    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!pm_table_exists($conn, 'patients')) {
        $errorMessage = 'Patients table is not available in the database.';
    } else {
        $postedToken = trim((string) ($_POST['csrf_token'] ?? ''));

        if ($adminCsrfToken !== '' && $postedToken !== '' && !hash_equals($adminCsrfToken, $postedToken)) {
            $errorMessage = 'Invalid request token. Please refresh the page and try again.';
        } else {
            $patientKey = pm_clean_string($_POST['patient_key'] ?? '');

            if ($patientKey === '') {
                $errorMessage = 'Please select a patient to delete.';
            } else {
                $patient = pm_delete_find_patient_for_delete($conn, $patientKey);

                if (!$patient) {
                    $errorMessage = 'Selected patient was not found.';
                } else {
                    mysqli_begin_transaction($conn);

                    try {
                        $deleteSuccess = pm_delete_patient_record($conn, $patient);

                        if (!$deleteSuccess) {
                            throw new RuntimeException('Delete failed.');
                        }

                        if (isset($patient['identity_file'])) {
                            pm_delete_uploaded_identity_file((string) $patient['identity_file']);
                        }

                        mysqli_commit($conn);

                        $deletedPatientName = trim((string) ($patient['name'] ?? 'Patient'));
                        $deletedAyurId = trim((string) ($patient['ayur_id'] ?? $patientKey));

                        pm_set_flash(
                            'success',
                            "Patient deleted successfully. Name: {$deletedPatientName}, Ayur ID: {$deletedAyurId}.",
                            'delete-patient'
                        );
                        pm_redirect_same_page();
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);
                        $errorMessage = 'Patient data could not be deleted from the database.';
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        pm_set_flash('error', $errorMessage, 'delete-patient');
        pm_redirect_same_page();
    }
}

if ($hasDatabaseConnection && pm_table_exists($conn, 'patients')) {
    $patients = pm_delete_fetch_patients($conn, $searchTerm);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Patients table is not available in the database.';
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
    <title>Delete Patients</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($deletePatientsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page">
    <div class="delete-patient-container">
        <div class="page-header">
            <div>
                <p class="kicker">Patient Management</p>
                <h1>Delete Patients</h1>
                <p class="subtext">Search patient records and delete records safely. Data is shown in ascending order by Ayur ID.</p>
            </div>
            <div class="record-count">
                <span>Total Records</span>
                <strong><?php echo count($patients); ?></strong>
            </div>
        </div>

        <?php if ($successMessage !== ''): ?>
            <div class="alert alert-success">
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <div class="toolbar-card">
            <form method="GET" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="search-form" autocomplete="off">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="search"
                        placeholder="Search by Ayur ID, name, phone, email"
                        value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>
                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>
                    <a href="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-light">
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </a>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Patient Records</h2>
                <p>Only essential columns are shown below. Click the delete icon to remove a patient permanently.</p>
            </div>

            <div class="table-responsive">
                <table class="patients-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-id-card"></i>Ayur ID</th>
                            <th><i class="fa-solid fa-user"></i>Name</th>
                            <th><i class="fa-solid fa-venus-mars"></i>Gender</th>
                            <th><i class="fa-solid fa-phone"></i>Phone</th>
                            <th><i class="fa-solid fa-envelope"></i>Email</th>
                            <th><i class="fa-solid fa-circle-info"></i>Status</th>
                            <th><i class="fa-solid fa-trash"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($patients)): ?>
                            <?php foreach ($patients as $patient): ?>
                                <?php
                                    $patientAyurId = trim((string) ($patient['ayur_id'] ?? ''));
                                    $patientPrimaryKey = trim((string) ($patient['id'] ?? ($patient['patient_id'] ?? '')));
                                    $patientKey = $patientAyurId !== '' ? $patientAyurId : $patientPrimaryKey;
                                    $statusValue = (string) ($patient['approval_status'] ?? ($patient['status'] ?? 'N/A'));
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($patientAyurId !== '' ? $patientAyurId : 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($patient['name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($patient['gender'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($patient['phone'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($patient['email'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo htmlspecialchars(strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $statusValue)), ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars(ucfirst($statusValue), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="panel_action" value="patient_delete">
                                            <input type="hidden" name="patient_key" value="<?php echo htmlspecialchars($patientKey, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php if ($adminCsrfToken !== ''): ?>
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php endif; ?>
                                            <button type="submit" class="btn btn-danger" title="Delete Patient" aria-label="Delete Patient">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-database"></i>
                                        <p>No patient records found.</p>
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
