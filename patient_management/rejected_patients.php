<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$rejectedPatientsCssHref = '';
$rejectedPatientsJsHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $rejectedPatientsCssHref = admin_url('/assets/css/admin/patient_management.css');
    $rejectedPatientsJsHref = admin_url('/assets/js/admin/patient_management.js');
} else {
    $rejectedPatientsCssHref = $isEmbeddedView
        ? 'assets/css/admin/patient_management.css'
        : '../assets/css/admin/patient_management.css';
    $rejectedPatientsJsHref = $isEmbeddedView
        ? 'assets/js/admin/patient_management.js'
        : '../assets/js/admin/patient_management.js';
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

if (!function_exists('pm_clean_string')) {
    function pm_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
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

if (!function_exists('pm_redirect_rejected_page')) {
    function pm_redirect_rejected_page(string $selectedPatientId = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'rejected-patients';

        if ($selectedPatientId !== '') {
            $_SESSION['pm_rejected_selected_patient'] = $selectedPatientId;
        } else {
            unset($_SESSION['pm_rejected_selected_patient']);
        }

        $target = trim((string) ($GLOBALS['panelUrl'] ?? ''));
        if ($target === '' && function_exists('admin_url')) {
            $target = admin_url('/admin_panel');
        }

        if ($target === '') {
            $target = $_SERVER['PHP_SELF'] ?? basename(__FILE__);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('pm_rejected_panel_target')) {
    function pm_rejected_panel_target(): string
    {
        $isEmbedded = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
        if (!$isEmbedded) {
            return $_SERVER['PHP_SELF'] ?? basename(__FILE__);
        }

        $target = trim((string) ($GLOBALS['panelUrl'] ?? ''));
        if ($target !== '') {
            return $target;
        }

        if (function_exists('admin_url')) {
            return admin_url('/admin_panel');
        }

        return $_SERVER['PHP_SELF'] ?? basename(__FILE__);
    }
}

if (!function_exists('pm_find_patient_by_id')) {
    function pm_find_patient_by_id(mysqli $conn, string $primaryKeyColumn, mixed $id): ?array
    {
        if (!pm_table_exists($conn, 'patients')) {
            return null;
        }

        $safePrimaryKey = str_replace('`', '``', $primaryKeyColumn);
        $sql = "SELECT * FROM `patients` WHERE `{$safePrimaryKey}` = ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return null;
        }

        if (is_int($id) || ctype_digit((string) $id)) {
            $intId = (int) $id;
            mysqli_stmt_bind_param($stmt, 'i', $intId);
        } else {
            $stringId = (string) $id;
            mysqli_stmt_bind_param($stmt, 's', $stringId);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $patient = null;
        if ($result && $row = mysqli_fetch_assoc($result)) {
            $patient = $row;
            mysqli_free_result($result);
        } elseif ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $patient;
    }
}

if (!function_exists('pm_human_label')) {
    function pm_human_label(string $field): string
    {
        $map = [
            'ayur_id' => 'Ayur ID',
            'name' => 'Full Name',
            'nationality' => 'Nationality',
            'gender' => 'Gender',
            'dob' => 'Date of Birth',
            'phone' => 'Phone',
            'email' => 'Email',
            'address' => 'Address',
            'city' => 'City',
            'state' => 'State',
            'pincode' => 'Pincode',
            'blood_group' => 'Blood Group',
            'marital_status' => 'Marital Status',
            'occupation' => 'Occupation',
            'emergency_contact' => 'Emergency Contact',
            'identity_type' => 'Identity Type',
            'identity_number' => 'Identity Number',
            'identity_file' => 'Identity File',
            'approval_status' => 'Approval Status',
            'status' => 'Status',
            'created_at' => 'Created At',
            'updated_at' => 'Updated At',
        ];

        return $map[$field] ?? ucwords(str_replace('_', ' ', $field));
    }
}

if (!function_exists('pm_display_value')) {
    function pm_display_value(mixed $value): string
    {
        if ($value === null) {
            return 'N/A';
        }

        $value = trim((string) $value);
        return $value !== '' ? $value : 'N/A';
    }
}

if (!function_exists('pm_identity_file_url')) {
    function pm_identity_file_url(string $filename): string
    {
        $filename = trim($filename);
        if ($filename === '') {
            return '';
        }

        if (function_exists('admin_url')) {
            return admin_url('/others/secure_upload.php?type=identity&file=' . rawurlencode($filename));
        }

        return '../others/secure_upload.php?type=identity&file=' . rawurlencode($filename);
    }
}

if (!function_exists('pm_rejected_fetch_patients')) {
    function pm_rejected_fetch_patients(mysqli $conn, string $search = ''): array
    {
        $columns = pm_get_table_columns($conn, 'patients');
        if (empty($columns)) {
            return [];
        }

        $statusColumn = pm_get_patient_status_column($conn);
        if ($statusColumn === '') {
            return [];
        }

        $selectColumns = [
            'id',
            'patient_id',
            'ayur_id',
            'name',
            'gender',
            'phone',
            'email',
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

        if ($statusColumn === 'is_approved') {
            $whereParts = ["`is_approved` = 0"];
            if (in_array('approval_status', $columns, true)) {
                $whereParts[] = "LOWER(`approval_status`) = 'rejected'";
            } elseif (in_array('status', $columns, true)) {
                $whereParts[] = "LOWER(`status`) = 'rejected'";
            }
        } else {
            $whereParts = ["LOWER(`{$statusColumn}`) = 'rejected'"];
        }

        if ($search !== '') {
            $searchParts = [];
            foreach (['ayur_id', 'name', 'phone', 'email'] as $col) {
                if (in_array($col, $columns, true)) {
                    $searchParts[] = "`{$col}` LIKE ?";
                    $params[] = '%' . $search . '%';
                    $types .= 's';
                }
            }

            if (!empty($searchParts)) {
                $whereParts[] = '(' . implode(' OR ', $searchParts) . ')';
            }
        }

        $sql .= ' WHERE ' . implode(' AND ', $whereParts);

        if (in_array('created_at', $columns, true)) {
            $sql .= " ORDER BY `created_at` DESC";
        } elseif (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` DESC";
        } elseif (in_array('patient_id', $columns, true)) {
            $sql .= " ORDER BY `patient_id` DESC";
        } else {
            $sql .= " ORDER BY 1 DESC";
        }

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return [];
        }

        if (!empty($params)) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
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

if (!function_exists('pm_rejected_update_status')) {
    function pm_rejected_update_status(mysqli $conn, string $primaryKeyColumn, mixed $primaryKeyValue, string $newStatus): bool
    {
        $setParts = [];
        $types = '';
        $values = [];

        if (pm_column_exists($conn, 'patients', 'approval_status')) {
            $setParts[] = "`approval_status` = ?";
            $types .= 's';
            $values[] = $newStatus;
        }

        if (pm_column_exists($conn, 'patients', 'status')) {
            $setParts[] = "`status` = ?";
            $types .= 's';
            $values[] = $newStatus;
        }

        if (pm_column_exists($conn, 'patients', 'is_approved')) {
            $setParts[] = "`is_approved` = ?";
            $types .= 'i';
            $values[] = $newStatus === 'approved' ? 1 : 0;
        }

        if (pm_column_exists($conn, 'patients', 'updated_at')) {
            $setParts[] = "`updated_at` = NOW()";
        }

        if (empty($setParts)) {
            return false;
        }

        $safePrimary = str_replace('`', '``', $primaryKeyColumn);
        $sql = "UPDATE `patients` SET " . implode(', ', $setParts) . " WHERE `{$safePrimary}` = ? LIMIT 1";

        if (is_int($primaryKeyValue) || ctype_digit((string) $primaryKeyValue)) {
            $types .= 'i';
            $values[] = (int) $primaryKeyValue;
        } else {
            $types .= 's';
            $values[] = (string) $primaryKeyValue;
        }

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return false;
        }

        mysqli_stmt_bind_param($stmt, $types, ...$values);
        $success = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $success;
    }
}

/*
|--------------------------------------------------------------------------
| Page Data
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$searchTerm = pm_clean_string($_GET['search'] ?? '');
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$panelTarget = pm_rejected_panel_target();

$flash = pm_get_flash('rejected-patient');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$patientTableExists = $hasDatabaseConnection && pm_table_exists($conn, 'patients');
$primaryKeyColumn = $patientTableExists ? pm_get_patient_primary_key($conn) : 'id';

$selectedViewId = pm_clean_string($_POST['view_id'] ?? ($_GET['view_id'] ?? ($_SESSION['pm_rejected_selected_patient'] ?? '')));
if (isset($_SESSION['pm_rejected_selected_patient'])) {
    unset($_SESSION['pm_rejected_selected_patient']);
}

$selectedPatient = null;

/*
|--------------------------------------------------------------------------
| Handle Actions
|--------------------------------------------------------------------------
*/
$isPost = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
$panelAction = pm_clean_string($_POST['panel_action'] ?? '');

if ($isPost && $patientTableExists) {
    $patientId = pm_clean_string($_POST['patient_id'] ?? '');

    if (
        $panelAction === 'rejected_patient_pending' ||
        $panelAction === 'rejected_patient_approve'
    ) {
        if ($patientId === '') {
            pm_set_flash('error', 'Patient not selected.', 'rejected-patient');
            pm_redirect_rejected_page();
        }

        $patient = pm_find_patient_by_id($conn, $primaryKeyColumn, $patientId);
        if (!$patient) {
            pm_set_flash('error', 'Selected patient not found.', 'rejected-patient');
            pm_redirect_rejected_page();
        }

        $newStatus = $panelAction === 'rejected_patient_pending' ? 'pending' : 'approved';
        $updated = pm_rejected_update_status($conn, $primaryKeyColumn, $patientId, $newStatus);

        if ($updated) {
            $patientName = trim((string) ($patient['name'] ?? 'Patient'));
            pm_set_flash(
                'success',
                "Patient {$patientName} has been moved to {$newStatus} successfully.",
                'rejected-patient'
            );
        } else {
            pm_set_flash('error', 'Status could not be updated.', 'rejected-patient');
        }

        pm_redirect_rejected_page();
    }

    if ($panelAction === 'rejected_patient_view') {
        pm_redirect_rejected_page($patientId);
    }

    if ($panelAction === 'rejected_patient_close_view') {
        pm_redirect_rejected_page();
    }
}

if (!$hasDatabaseConnection) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Database connection failed. Please check db.php file.';
} elseif (!$patientTableExists) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Patients table is not available in the database.';
} elseif ($selectedViewId !== '') {
    $selectedPatient = pm_find_patient_by_id($conn, $primaryKeyColumn, $selectedViewId);
}

$rejectedPatients = ($hasDatabaseConnection && $patientTableExists)
    ? pm_rejected_fetch_patients($conn, $searchTerm)
    : [];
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
    <title>Rejected Patients</title>
    <link rel="stylesheet" href="<?php echo pm_escape($rejectedPatientsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo pm_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page">
    <div class="delete-patient-container">

        <div class="page-header">
            <div>
                <p class="kicker">Patient Management</p>
                <h1>Rejected Patients</h1>
                <p class="subtext">Rejected patients ko view karo, pending me wapas bhejo ya direct approve karo. Action column me eye, clock aur check icons diye gaye hain.</p>
            </div>
            <div class="record-count">
                <span>Rejected Records</span>
                <strong><?php echo count($rejectedPatients); ?></strong>
            </div>
        </div>

        <?php if ($successMessage !== ''): ?>
            <div class="alert alert-success alert-panel">
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo pm_escape($successMessage); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger alert-panel">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo pm_escape($errorMessage); ?></span>
            </div>
        <?php endif; ?>

        <div class="toolbar-card">
            <form method="GET" action="<?php echo pm_escape($_SERVER['PHP_SELF'] ?? ''); ?>" class="search-form" autocomplete="off">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="search"
                        placeholder="Search rejected patients by Ayur ID, name, phone, email"
                        value="<?php echo pm_escape($searchTerm); ?>"
                    >
                </div>

                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>

                    <a href="<?php echo pm_escape($_SERVER['PHP_SELF'] ?? ''); ?>" class="btn btn-light">
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </a>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Rejected Patient Records</h2>
                <p>Eye icon se detail dekho, clock icon se pending me bhejo, aur check icon se approve karo.</p>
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
                            <th><i class="fa-solid fa-ban"></i>Status</th>
                            <th><i class="fa-solid fa-bolt"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($rejectedPatients)): ?>
                            <?php foreach ($rejectedPatients as $patient): ?>
                                <?php $patientId = (string) ($patient[$primaryKeyColumn] ?? ''); ?>
                                <tr>
                                    <td><?php echo pm_escape($patient['ayur_id'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['name'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['gender'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['phone'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['email'] ?? 'N/A'); ?></td>
                                    <td>
                                        <span class="status-badge status-rejected">Rejected</span>
                                    </td>
                                    <td>
                                        <div class="pending-action-group">
                                            <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="rejected_patient_view">
                                                <input type="hidden" name="patient_id" value="<?php echo pm_escape($patientId); ?>">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button
                                                    type="submit"
                                                    class="action-btn is-view"
                                                    title="View Patient"
                                                    aria-label="View Patient"
                                                >
                                                    <i class="fa-solid fa-eye"></i>
                                                </button>
                                            </form>

                                            <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="rejected_patient_pending">
                                                <input type="hidden" name="patient_id" value="<?php echo pm_escape($patientId); ?>">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button
                                                    type="submit"
                                                    class="action-btn is-pending"
                                                    title="Move To Pending"
                                                    aria-label="Move To Pending"
                                                >
                                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                                </button>
                                            </form>

                                            <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="rejected_patient_approve">
                                                <input type="hidden" name="patient_id" value="<?php echo pm_escape($patientId); ?>">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button
                                                    type="submit"
                                                    class="action-btn is-approve"
                                                    title="Approve Patient"
                                                    aria-label="Approve Patient"
                                                >
                                                    <i class="fa-solid fa-check"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-user-xmark"></i>
                                        <p>No rejected patient records found.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($selectedPatient): ?>
            <div class="section-card" data-rejected-selected-card>
                <div class="page-header" style="margin-bottom:22px; padding-bottom:18px;">
                    <div>
                        <p class="kicker">Rejected Patient Preview</p>
                        <h2>Patient Details</h2>
                        <p class="subtext">Patient ki full details dekho, phir pending me bhejo ya approve karo.</p>
                    </div>
                    <div class="id-preview">
                        <span>Ayur ID</span>
                        <strong><?php echo pm_escape($selectedPatient['ayur_id'] ?? 'N/A'); ?></strong>
                    </div>
                </div>

                <div class="view-patient-grid">
                    <?php
                    $preferredFields = [
                        'ayur_id',
                        'name',
                        'nationality',
                        'gender',
                        'dob',
                        'phone',
                        'email',
                        'address',
                        'city',
                        'state',
                        'pincode',
                        'blood_group',
                        'marital_status',
                        'occupation',
                        'emergency_contact',
                        'identity_type',
                        'identity_number',
                        'identity_file',
                        'approval_status',
                        'status',
                        'created_at',
                        'updated_at',
                    ];

                    foreach ($preferredFields as $field):
                        if (!array_key_exists($field, $selectedPatient)) {
                            continue;
                        }

                        if ($field === 'status' && array_key_exists('approval_status', $selectedPatient)) {
                            continue;
                        }

                        if ($field === 'approval_status' || $field === 'status'):
                    ?>
                            <div class="view-card">
                                <span class="view-label"><?php echo pm_escape(pm_human_label($field)); ?></span>
                                <div class="view-value">
                                    <span class="status-badge status-rejected">Rejected</span>
                                </div>
                            </div>
                    <?php
                            continue;
                        endif;

                        if ($field === 'identity_file'):
                            $fileName = trim((string) ($selectedPatient[$field] ?? ''));
                    ?>
                            <div class="view-card">
                                <span class="view-label"><?php echo pm_escape(pm_human_label($field)); ?></span>
                                <div class="view-value">
                                    <?php if ($fileName !== ''): ?>
                                        <a
                                            class="file-link"
                                            href="<?php echo pm_escape(pm_identity_file_url($fileName)); ?>"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            <i class="fa-solid fa-file-lines"></i>
                                            <?php echo pm_escape($fileName); ?>
                                        </a>
                                    <?php else: ?>
                                        N/A
                                    <?php endif; ?>
                                </div>
                            </div>
                    <?php
                            continue;
                        endif;
                    ?>
                        <div class="view-card">
                            <span class="view-label"><?php echo pm_escape(pm_human_label($field)); ?></span>
                            <div class="view-value"><?php echo nl2br(pm_escape(pm_display_value($selectedPatient[$field] ?? ''))); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="form-actions">
                    <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="inline-reset-form">
                        <input type="hidden" name="panel_action" value="rejected_patient_close_view">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                        <?php endif; ?>
                        <button type="submit" class="btn btn-light">
                            <i class="fa-solid fa-list"></i>
                            Back
                        </button>
                    </form>

                    <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="inline-reset-form">
                        <input type="hidden" name="panel_action" value="rejected_patient_pending">
                        <input type="hidden" name="patient_id" value="<?php echo pm_escape((string) ($selectedPatient[$primaryKeyColumn] ?? '')); ?>">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                        <?php endif; ?>
                        <button
                            type="submit"
                            class="btn btn-light"
                        >
                            <i class="fa-solid fa-clock-rotate-left"></i>
                            Move To Pending
                        </button>
                    </form>

                    <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="inline-reset-form">
                        <input type="hidden" name="panel_action" value="rejected_patient_approve">
                        <input type="hidden" name="patient_id" value="<?php echo pm_escape((string) ($selectedPatient[$primaryKeyColumn] ?? '')); ?>">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                        <?php endif; ?>
                        <button
                            type="submit"
                            class="btn btn-primary btn-approve"
                        >
                            <i class="fa-solid fa-check"></i>
                            Approve
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

    </div>
</div>

<?php if (!$isEmbeddedView): ?>
<script src="<?php echo pm_escape($rejectedPatientsJsHref); ?>" defer></script>
</body>
</html>
<?php endif; ?>
