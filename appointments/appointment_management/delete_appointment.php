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
require_once __DIR__ . '/../../config/db.php';

/*
|--------------------------------------------------------------------------
| Asset Paths
|--------------------------------------------------------------------------
*/
$deleteAppointmentsCssHref = '';
$appointmentManagementJsHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $deleteAppointmentsCssHref = admin_url('/assets/css/appointment/appointment_management.css');
    $appointmentManagementJsHref = admin_url('/assets/js/admin/appointment_management.js');
} else {
    $deleteAppointmentsCssHref = $isEmbeddedView
        ? 'assets/css/appointment/appointment_management.css'
        : '../../assets/css/appointment/appointment_management.css';
    $appointmentManagementJsHref = $isEmbeddedView
        ? 'assets/js/admin/appointment_management.js'
        : '../../assets/js/admin/appointment_management.js';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('appt_global_connection')) {
    function appt_global_connection(): ?mysqli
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
    $globalConn = appt_global_connection();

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

if (!function_exists('appt_flash_storage_key')) {
    function appt_flash_storage_key(string $scope = 'default'): string
    {
        $scope = strtolower(trim($scope));
        if ($scope === '' || $scope === 'default') {
            return 'appt_flash';
        }

        $scope = preg_replace('/[^a-z0-9_-]+/', '_', $scope) ?? 'default';
        $scope = trim($scope, '_');

        return $scope === '' ? 'appt_flash' : 'appt_flash_' . $scope;
    }
}

if (!function_exists('appt_set_flash')) {
    function appt_set_flash(string $type, string $message, string $scope = 'default'): void
    {
        $_SESSION[appt_flash_storage_key($scope)] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('appt_get_flash')) {
    function appt_get_flash(string $scope = 'default'): array
    {
        $sessionKey = appt_flash_storage_key($scope);
        $flash = $_SESSION[$sessionKey] ?? [];
        unset($_SESSION[$sessionKey]);
        return is_array($flash) ? $flash : [];
    }
}

if (!function_exists('appt_same_page_url')) {
    function appt_same_page_url(string $feature = ''): string
    {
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

        return $target;
    }
}

if (!function_exists('appt_redirect_same_page')) {
    function appt_redirect_same_page(string $feature = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'appointments';
        $_SESSION['admin_panel_initial_feature'] = strtolower(trim($feature));

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . appt_same_page_url($feature));
        exit;
    }
}

if (!function_exists('appt_clean_string')) {
    function appt_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('appt_display_value')) {
    function appt_display_value($value, string $fallback = 'N/A'): string
    {
        $text = trim((string) $value);
        return $text === '' ? $fallback : $text;
    }
}

if (!function_exists('appt_json_attribute')) {
    function appt_json_attribute(array $payload): string
    {
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        );

        return $json === false ? '{}' : $json;
    }
}

if (!function_exists('appt_table_exists')) {
    function appt_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('appt_get_table_columns')) {
    function appt_get_table_columns(mysqli $conn, string $tableName): array
    {
        $columns = [];

        if (!appt_table_exists($conn, $tableName)) {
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

if (!function_exists('appt_column_exists')) {
    function appt_column_exists(mysqli $conn, string $tableName, string $columnName): bool
    {
        static $cache = [];

        $cacheKey = $tableName;
        if (!isset($cache[$cacheKey])) {
            $cache[$cacheKey] = appt_get_table_columns($conn, $tableName);
        }

        return in_array($columnName, $cache[$cacheKey], true);
    }
}

if (!function_exists('appt_delete_uploaded_document')) {
    function appt_delete_uploaded_document(string $relativePath): void
    {
        $relativePath = trim($relativePath);

        if ($relativePath === '') {
            return;
        }

        $baseDir = realpath(__DIR__ . '/../');
        if ($baseDir === false) {
            return;
        }

        $fullPath = $baseDir . DIRECTORY_SEPARATOR . ltrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath), DIRECTORY_SEPARATOR);

        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}

if (!function_exists('appt_format_date')) {
    function appt_format_date(?string $value, string $fallback = 'N/A'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

if (!function_exists('appt_format_time')) {
    function appt_format_time(?string $value, string $fallback = 'N/A'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('appt_status_class')) {
    function appt_status_class(?string $status): string
    {
        $value = strtolower(trim((string) $status));

        if ($value === 'confirmed' || $value === 'approved') {
            return 'success';
        }

        if ($value === 'pending' || $value === '') {
            return 'warning';
        }

        if ($value === 'cancelled' || $value === 'rejected') {
            return 'danger';
        }

        return 'secondary';
    }
}

/*
|--------------------------------------------------------------------------
| Delete Appointments Specific Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('appt_delete_build_appointments_select_query')) {
    function appt_delete_build_appointments_select_query(mysqli $conn, string $search = ''): array
    {
        $columns = appt_get_table_columns($conn, 'appointments');
        $selectParts = [];
        $allowedSelect = [
            'id',
            'appointment_token',
            'patient_id',
            'name',
            'email',
            'phone',
            'department',
            'doctor',
            'date',
            'time',
            'visit_type',
            'symptoms',
            'notes',
            'status',
            'document_name',
            'document_type',
            'document_id',
            'document_path',
            'created_at',
            'updated_at',
        ];

        foreach ($allowedSelect as $column) {
            if (in_array($column, $columns, true)) {
                $selectParts[] = "`{$column}`";
            }
        }

        if (empty($selectParts)) {
            $selectParts[] = '*';
        }

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `appointments`";
        $params = [];
        $types = '';

        if ($search !== '') {
            $searchableColumns = [];
            foreach (['appointment_token', 'patient_id', 'name', 'email', 'phone', 'department', 'doctor'] as $col) {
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

        if (in_array('created_at', $columns, true)) {
            $sql .= " ORDER BY `created_at` DESC, `id` DESC";
        } elseif (in_array('date', $columns, true) && in_array('time', $columns, true)) {
            $sql .= " ORDER BY `date` DESC, `time` DESC";
        } elseif (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` DESC";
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

if (!function_exists('appt_delete_fetch_appointments')) {
    function appt_delete_fetch_appointments(mysqli $conn, string $search = ''): array
    {
        $queryData = appt_delete_build_appointments_select_query($conn, $search);
        $stmt = mysqli_prepare($conn, $queryData['sql']);

        if (!$stmt) {
            return [];
        }

        if (!empty($queryData['params'])) {
            mysqli_stmt_bind_param($stmt, $queryData['types'], ...$queryData['params']);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $appointments = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $appointments[] = $row;
            }
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $appointments;
    }
}

if (!function_exists('appt_delete_find_appointment_for_delete')) {
    function appt_delete_find_appointment_for_delete(mysqli $conn, string $appointmentKey): ?array
    {
        $appointmentKey = trim($appointmentKey);
        if ($appointmentKey === '') {
            return null;
        }

        $columns = appt_get_table_columns($conn, 'appointments');
        $whereParts = [];
        $params = [];
        $types = '';

        if (in_array('appointment_token', $columns, true)) {
            $whereParts[] = "`appointment_token` = ?";
            $params[] = $appointmentKey;
            $types .= 's';
        }

        if (in_array('id', $columns, true) && ctype_digit($appointmentKey)) {
            $whereParts[] = "`id` = ?";
            $params[] = (int) $appointmentKey;
            $types .= 'i';
        }

        if (empty($whereParts)) {
            return null;
        }

        $sql = "SELECT * FROM `appointments` WHERE " . implode(' OR ', $whereParts) . " LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $appointment = null;
        if ($result && ($row = mysqli_fetch_assoc($result))) {
            $appointment = $row;
            mysqli_free_result($result);
        } elseif ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $appointment;
    }
}

if (!function_exists('appt_delete_appointment_record')) {
    function appt_delete_appointment_record(mysqli $conn, array $appointment): bool
    {
        $columns = appt_get_table_columns($conn, 'appointments');

        if (
            isset($appointment['appointment_token']) &&
            in_array('appointment_token', $columns, true) &&
            trim((string) $appointment['appointment_token']) !== ''
        ) {
            $sql = "DELETE FROM `appointments` WHERE `appointment_token` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                return false;
            }

            $appointmentToken = (string) $appointment['appointment_token'];
            mysqli_stmt_bind_param($stmt, 's', $appointmentToken);
            $success = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            return $success;
        }

        if (in_array('id', $columns, true) && isset($appointment['id'])) {
            $sql = "DELETE FROM `appointments` WHERE `id` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                return false;
            }

            $id = (int) $appointment['id'];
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
$appointments = [];
$storedSearchTerm = appt_clean_string($_SESSION['appt_delete_search_term'] ?? '');
$searchTerm = appt_clean_string($_POST['search'] ?? ($_GET['search'] ?? $storedSearchTerm));

$flash = appt_get_flash('delete-appointment');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$moduleActionUrl = appt_same_page_url('delete-appointment');
$panelAction = trim((string) ($_POST['panel_action'] ?? ''));
$isDeleteSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($panelAction === 'appointment_delete_record');
$isSearchSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($panelAction === 'appointment_delete_search');

if ($isSearchSubmission || $isDeleteSubmission) {
    $_SESSION['appt_delete_search_term'] = $searchTerm;
}

if ($isSearchSubmission) {
    appt_redirect_same_page('delete-appointment');
}

if ($isDeleteSubmission) {
    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!appt_table_exists($conn, 'appointments')) {
        $errorMessage = 'Appointments table is not available in the database.';
    } else {
        $postedToken = trim((string) ($_POST['csrf_token'] ?? ''));

        if ($adminCsrfToken !== '' && $postedToken !== '' && !hash_equals($adminCsrfToken, $postedToken)) {
            $errorMessage = 'Invalid request token. Please refresh the page and try again.';
        } else {
            $appointmentKey = appt_clean_string($_POST['appointment_key'] ?? '');

            if ($appointmentKey === '') {
                $errorMessage = 'Please select an appointment to delete.';
            } else {
                $appointment = appt_delete_find_appointment_for_delete($conn, $appointmentKey);

                if (!$appointment) {
                    $errorMessage = 'Selected appointment was not found.';
                } else {
                    mysqli_begin_transaction($conn);

                    try {
                        $deleteSuccess = appt_delete_appointment_record($conn, $appointment);

                        if (!$deleteSuccess) {
                            throw new RuntimeException('Delete failed.');
                        }

                        if (isset($appointment['document_path'])) {
                            appt_delete_uploaded_document((string) $appointment['document_path']);
                        }

                        mysqli_commit($conn);

                        $deletedPatientName = trim((string) ($appointment['name'] ?? 'Patient'));
                        $deletedAppointmentToken = trim((string) ($appointment['appointment_token'] ?? $appointmentKey));

                        $successText = "Appointment deleted successfully. Patient: {$deletedPatientName}, Token: {$deletedAppointmentToken}.";

                        appt_set_flash('success', $successText, 'delete-appointment');
                        appt_redirect_same_page('delete-appointment');
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);
                        $errorMessage = 'Appointment data could not be deleted from the database.';
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        $successMessage = '';
        appt_set_flash('error', $errorMessage, 'delete-appointment');
        appt_redirect_same_page('delete-appointment');
    }
}

if ($hasDatabaseConnection && appt_table_exists($conn, 'appointments')) {
    $appointments = appt_delete_fetch_appointments($conn, $searchTerm);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Appointments table is not available in the database.';
}

$shouldAutoScrollOnLoad = $successMessage !== '' || $errorMessage !== '';
?>

<?php if (defined('AM_PROCESS_ONLY') && AM_PROCESS_ONLY): ?>
<?php return; ?>
<?php endif; ?>

<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Delete Appointments</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($deleteAppointmentsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php endif; ?>

<div
    class="appointment-module-page"
    data-delete-appointments-module
    data-auto-scroll-on-load="<?php echo $shouldAutoScrollOnLoad ? 'true' : 'false'; ?>"
>
    <div class="appointment-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Appointment Management</p>
                <h1>Delete Appointments</h1>
                <p class="subtext">Search appointment records and delete them safely. Eye icon par click karke full details niche dekh sakte ho.</p>
            </div>
            <div class="record-count">
                <span>Total Records</span>
                <strong><?php echo count($appointments); ?></strong>
            </div>
        </div>

        <?php if ($successMessage !== ''): ?>
            <div class="alert alert-success" data-delete-feedback>
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger" data-delete-feedback>
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <div class="toolbar-card">
            <form method="POST" action="<?php echo htmlspecialchars($moduleActionUrl, ENT_QUOTES, 'UTF-8'); ?>" class="search-form" autocomplete="off" data-delete-search-form>
                <input type="hidden" name="panel_action" value="appointment_delete_search">
                <input type="hidden" name="requested_section" value="appointments">
                <input type="hidden" name="requested_appointment_feature" value="delete-appointment">

                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="search"
                        placeholder="Search by token, patient ID, name, phone, email, department, doctor"
                        value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>"
                        data-delete-search-input
                    >
                </div>

                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>
                    <button type="button" class="btn btn-light" data-delete-reset-search>
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <div class="table-card" data-delete-results-card>
            <div class="table-header">
                <h2>Appointment Records</h2>
                <p>Pehle compact table show hogi. Eye icon par click karte hi selected appointment ka full form-style detail niche preview panel me open hoga aur page automatically wahan scroll karega.</p>
            </div>

            <div class="table-responsive">
                <table class="appointments-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-ticket"></i>Token ID</th>
                            <th><i class="fa-solid fa-user"></i>Name</th>
                            <th><i class="fa-solid fa-phone"></i>Phone</th>
                            <th><i class="fa-solid fa-building"></i>Department</th>
                            <th><i class="fa-solid fa-circle-info"></i>Status</th>
                            <th><i class="fa-solid fa-gears"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($appointments)): ?>
                            <?php foreach ($appointments as $index => $appointment): ?>
                                <?php
                                    $appointmentToken = trim((string) ($appointment['appointment_token'] ?? ''));
                                    $appointmentPrimaryKey = trim((string) ($appointment['id'] ?? ''));
                                    $appointmentKey = $appointmentToken !== '' ? $appointmentToken : $appointmentPrimaryKey;
                                    $statusValue = (string) ($appointment['status'] ?? 'pending');
                                    $statusLabel = ucfirst(appt_display_value($statusValue, 'pending'));
                                    $statusClass = appt_status_class($statusValue);

                                    $nameDisplay = appt_display_value($appointment['name'] ?? '');
                                    $patientIdDisplay = appt_display_value($appointment['patient_id'] ?? '');
                                    $emailDisplay = appt_display_value($appointment['email'] ?? '');
                                    $phoneDisplay = appt_display_value($appointment['phone'] ?? '');
                                    $departmentDisplay = appt_display_value($appointment['department'] ?? '');
                                    $doctorDisplay = appt_display_value($appointment['doctor'] ?? '');
                                    $dateDisplay = appt_format_date((string) ($appointment['date'] ?? null));
                                    $timeDisplay = appt_format_time((string) ($appointment['time'] ?? null));
                                    $visitTypeDisplay = appt_display_value($appointment['visit_type'] ?? '');
                                    $symptomsDisplay = appt_display_value($appointment['symptoms'] ?? '', 'No symptoms provided');
                                    $notesDisplay = appt_display_value($appointment['notes'] ?? '', 'No notes added');
                                    $documentTypeDisplay = appt_display_value($appointment['document_type'] ?? '', 'No document type');
                                    $documentNameDisplay = appt_display_value($appointment['document_name'] ?? '', 'No document name');
                                    $documentIdDisplay = appt_display_value($appointment['document_id'] ?? '', 'No document ID');
                                    $documentPathDisplay = appt_display_value($appointment['document_path'] ?? '', 'No uploaded file');

                                    $createdAtRaw = trim((string) ($appointment['created_at'] ?? ''));
                                    $updatedAtRaw = trim((string) ($appointment['updated_at'] ?? ''));
                                    $createdAtDisplay = 'N/A';
                                    $updatedAtDisplay = 'N/A';

                                    if ($createdAtRaw !== '') {
                                        $createdAtTimestamp = strtotime($createdAtRaw);
                                        $createdAtDisplay = $createdAtTimestamp ? date('d M Y, h:i A', $createdAtTimestamp) : $createdAtRaw;
                                    }

                                    if ($updatedAtRaw !== '') {
                                        $updatedAtTimestamp = strtotime($updatedAtRaw);
                                        $updatedAtDisplay = $updatedAtTimestamp ? date('d M Y, h:i A', $updatedAtTimestamp) : $updatedAtRaw;
                                    }

                                    $documentLabel = 'No document';
                                    if (trim((string) ($appointment['document_name'] ?? '')) !== '') {
                                        $documentLabel = (string) $appointment['document_name'];
                                    } elseif (trim((string) ($appointment['document_type'] ?? '')) !== '') {
                                        $documentLabel = (string) $appointment['document_type'];
                                    }

                                    $previewPayload = [
                                        'appointmentKey' => $appointmentKey,
                                        'appointmentToken' => $appointmentToken !== '' ? $appointmentToken : 'N/A',
                                        'appointmentId' => appt_display_value($appointment['id'] ?? ''),
                                        'patientId' => $patientIdDisplay,
                                        'patientName' => $nameDisplay,
                                        'email' => $emailDisplay,
                                        'phone' => $phoneDisplay,
                                        'department' => $departmentDisplay,
                                        'doctor' => $doctorDisplay,
                                        'appointmentDate' => $dateDisplay,
                                        'appointmentTime' => $timeDisplay,
                                        'visitType' => $visitTypeDisplay,
                                        'statusLabel' => $statusLabel,
                                        'statusClass' => $statusClass,
                                        'documentType' => $documentTypeDisplay,
                                        'documentName' => $documentNameDisplay,
                                        'documentId' => $documentIdDisplay,
                                        'documentPath' => $documentPathDisplay,
                                        'documentLabel' => $documentLabel,
                                        'createdAt' => $createdAtDisplay,
                                        'updatedAt' => $updatedAtDisplay,
                                        'symptoms' => $symptomsDisplay,
                                        'notes' => $notesDisplay,
                                        'summaryText' => 'Selected: ' . $nameDisplay . ' | Token: ' . ($appointmentToken !== '' ? $appointmentToken : 'N/A'),
                                    ];
                                ?>

                                <tr data-delete-appointment-row>
                                    <td data-label="Token ID">
                                        <?php echo htmlspecialchars($appointmentToken !== '' ? $appointmentToken : 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Name">
                                        <?php echo htmlspecialchars($nameDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Phone">
                                        <?php echo htmlspecialchars($phoneDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Department">
                                        <?php echo htmlspecialchars($departmentDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Status">
                                        <span class="status-badge <?php echo htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>

                                    <td data-label="Action">
                                        <div class="action-group">
                                            <button
                                                type="button"
                                                class="btn btn-info action-btn"
                                                title="View Details"
                                                aria-label="View Details"
                                                aria-expanded="false"
                                                data-delete-preview-trigger
                                                data-appointment-payload="<?php echo htmlspecialchars(appt_json_attribute($previewPayload), ENT_QUOTES, 'UTF-8'); ?>"
                                            >
                                                <i class="fa-solid fa-eye"></i>
                                            </button>

                                            <form method="POST" action="<?php echo htmlspecialchars($moduleActionUrl, ENT_QUOTES, 'UTF-8'); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="appointment_delete_record">
                                                <input type="hidden" name="requested_section" value="appointments">
                                                <input type="hidden" name="requested_appointment_feature" value="delete-appointment">
                                                <input type="hidden" name="appointment_key" value="<?php echo htmlspecialchars($appointmentKey, ENT_QUOTES, 'UTF-8'); ?>">
                                                <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>">

                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php endif; ?>

                                                <button type="submit" class="btn btn-danger action-btn" title="Delete Appointment" aria-label="Delete Appointment" <?php echo $appointmentKey === '' ? 'disabled' : ''; ?>>
                                                    <i class="fa-solid fa-trash-can"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-calendar-xmark"></i>
                                        <p>No appointment records found.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="section-card appointment-details-panel" data-delete-preview-card hidden>
            <div class="detail-preview-head">
                <div>
                    <h2 class="section-title">
                        <i class="fa-solid fa-id-card-clip"></i>
                        Selected Appointment Details
                    </h2>
                    <p>Eye icon par click kiya hua record hi yahan show hoga. Doosra eye icon click karoge to ye preview us naye record se replace ho jayega.</p>
                </div>

                <div class="detail-preview-meta">
                    <span class="status-badge secondary" data-delete-preview-status-badge>Not selected</span>
                    <button type="button" class="btn btn-light" data-delete-preview-close>
                        <i class="fa-solid fa-xmark"></i>
                        Close
                    </button>
                </div>
            </div>

            <form method="POST" action="<?php echo htmlspecialchars($moduleActionUrl, ENT_QUOTES, 'UTF-8'); ?>" class="appointment-form">
                <input type="hidden" name="panel_action" value="appointment_delete_record">
                <input type="hidden" name="requested_section" value="appointments">
                <input type="hidden" name="requested_appointment_feature" value="delete-appointment">
                <input type="hidden" name="appointment_key" value="" data-delete-preview-key-input>
                <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>" data-delete-preview-search-input>

                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label>Token ID</label>
                        <input type="text" value="" readonly data-preview-field="appointmentToken">
                    </div>

                    <div class="form-group">
                        <label>Appointment ID</label>
                        <input type="text" value="" readonly data-preview-field="appointmentId">
                    </div>

                    <div class="form-group">
                        <label>Patient ID</label>
                        <input type="text" value="" readonly data-preview-field="patientId">
                    </div>

                    <div class="form-group">
                        <label>Patient Name</label>
                        <input type="text" value="" readonly data-preview-field="patientName">
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input type="text" value="" readonly data-preview-field="email">
                    </div>

                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" value="" readonly data-preview-field="phone">
                    </div>

                    <div class="form-group">
                        <label>Department</label>
                        <input type="text" value="" readonly data-preview-field="department">
                    </div>

                    <div class="form-group">
                        <label>Doctor</label>
                        <input type="text" value="" readonly data-preview-field="doctor">
                    </div>

                    <div class="form-group">
                        <label>Appointment Date</label>
                        <input type="text" value="" readonly data-preview-field="appointmentDate">
                    </div>

                    <div class="form-group">
                        <label>Appointment Time</label>
                        <input type="text" value="" readonly data-preview-field="appointmentTime">
                    </div>

                    <div class="form-group">
                        <label>Visit Type</label>
                        <input type="text" value="" readonly data-preview-field="visitType">
                    </div>

                    <div class="form-group">
                        <label>Status</label>
                        <input type="text" value="" readonly data-preview-field="statusLabel">
                    </div>

                    <div class="form-group">
                        <label>Document Type</label>
                        <input type="text" value="" readonly data-preview-field="documentType">
                    </div>

                    <div class="form-group">
                        <label>Document Name</label>
                        <input type="text" value="" readonly data-preview-field="documentName">
                    </div>

                    <div class="form-group">
                        <label>Document ID</label>
                        <input type="text" value="" readonly data-preview-field="documentId">
                    </div>

                    <div class="form-group">
                        <label>Uploaded File</label>
                        <input type="text" value="" readonly data-preview-field="documentPath">
                    </div>

                    <div class="form-group">
                        <label>Created At</label>
                        <input type="text" value="" readonly data-preview-field="createdAt">
                    </div>

                    <div class="form-group">
                        <label>Updated At</label>
                        <input type="text" value="" readonly data-preview-field="updatedAt">
                    </div>

                    <div class="form-group full-width">
                        <label>Symptoms / Reason</label>
                        <textarea rows="4" readonly data-preview-field="symptoms"></textarea>
                    </div>

                    <div class="form-group full-width">
                        <label>Notes</label>
                        <textarea rows="4" readonly data-preview-field="notes"></textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <p class="detail-preview-summary" data-delete-preview-summary>Eye icon par click karke selected appointment ka full detail yahan dekho.</p>
                    <button type="submit" class="btn btn-danger" data-delete-preview-submit disabled>
                        <i class="fa-solid fa-trash-can"></i>
                        Delete Selected Appointment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (!$isEmbeddedView): ?>
<script src="<?php echo htmlspecialchars($appointmentManagementJsHref, ENT_QUOTES, 'UTF-8'); ?>"></script>
</body>
</html>
<?php endif; ?>
