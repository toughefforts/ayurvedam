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
| Optional Mailer
|--------------------------------------------------------------------------
*/
$mailerPath = __DIR__ . '/../../includes/mailer.php';
if (file_exists($mailerPath)) {
    require_once $mailerPath;
}

/*
|--------------------------------------------------------------------------
| Database Connection Resolver
|--------------------------------------------------------------------------
*/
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

/*
|--------------------------------------------------------------------------
| Flash / Redirect
|--------------------------------------------------------------------------
*/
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

function appt_set_flash(string $type, string $message, string $scope = 'default'): void
{
    $_SESSION[appt_flash_storage_key($scope)] = [
        'type' => $type,
        'message' => $message,
    ];
}

function appt_get_flash(string $scope = 'default'): array
{
    $sessionKey = appt_flash_storage_key($scope);
    $flash = $_SESSION[$sessionKey] ?? [];
    unset($_SESSION[$sessionKey]);

    return is_array($flash) ? $flash : [];
}

function appt_old_input_storage_key(string $scope = 'default'): string
{
    return appt_flash_storage_key('old_' . $scope);
}

function appt_set_old_inputs(array $inputs, string $scope = 'default'): void
{
    $storedInputs = [];

    foreach ($inputs as $key => $value) {
        if (!is_scalar($value) && $value !== null) {
            continue;
        }

        $storedInputs[(string) $key] = (string) $value;
    }

    $_SESSION[appt_old_input_storage_key($scope)] = $storedInputs;
}

function appt_get_old_inputs(string $scope = 'default'): array
{
    $sessionKey = appt_old_input_storage_key($scope);
    $oldInputs = $_SESSION[$sessionKey] ?? [];
    unset($_SESSION[$sessionKey]);

    return is_array($oldInputs) ? $oldInputs : [];
}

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

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/
function appt_clean_string(?string $value): string
{
    return trim((string) $value);
}

function appt_old(string $key, string $default = ''): string
{
    $oldInputs = $GLOBALS['amOldInputs'] ?? [];
    $value = $_POST[$key] ?? $oldInputs[$key] ?? $default;

    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function appt_validate_email(string $email): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

function appt_normalize_indian_phone(string $phone): string
{
    $phone = trim($phone);
    $digits = preg_replace('/\D+/', '', $phone) ?? '';

    if ($digits === '') {
        return '';
    }

    if (strlen($digits) === 10) {
        return '+91' . $digits;
    }

    if (strlen($digits) === 12 && strpos($digits, '91') === 0) {
        return '+' . $digits;
    }

    if (strlen($digits) === 13 && strpos($digits, '091') === 0) {
        return '+91' . substr($digits, 3);
    }

    return '+' . $digits;
}

function appt_is_valid_indian_phone(string $phone): bool
{
    return (bool) preg_match('/^\+91[6-9][0-9]{9}$/', $phone);
}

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

function appt_column_exists(mysqli $conn, string $tableName, string $columnName): bool
{
    static $cache = [];

    $cacheKey = $tableName;

    if (!isset($cache[$cacheKey])) {
        $cache[$cacheKey] = appt_get_table_columns($conn, $tableName);
    }

    return in_array($columnName, $cache[$cacheKey], true);
}

function appt_generate_appointment_token(mysqli $conn): string
{
    do {
        $token = 'APT-' . strtoupper(bin2hex(random_bytes(4))) . '-' . date('dm');
        $safeToken = mysqli_real_escape_string($conn, $token);
        $result = mysqli_query($conn, "SELECT id FROM appointments WHERE appointment_token = '{$safeToken}' LIMIT 1");
        $exists = $result && mysqli_num_rows($result) > 0;

        if ($result) {
            mysqli_free_result($result);
        }
    } while ($exists);

    return $token;
}

function appt_appointment_upload_dir(): string
{
    return __DIR__ . '/../uploads/appointment_documents/';
}

function appt_upload_document_file(array $file): array
{
    if (!isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [
            'success' => true,
            'message' => 'No document uploaded.',
            'filepath' => '',
            'filename' => '',
        ];
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return [
            'success' => false,
            'message' => 'Document upload failed.',
            'filepath' => '',
            'filename' => '',
        ];
    }

    $mimeByExtension = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf', 'application/x-pdf'],
    ];

    $originalName = (string) ($file['name'] ?? '');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!isset($mimeByExtension[$extension])) {
        return [
            'success' => false,
            'message' => 'Only JPG, JPEG, PNG, PDF, and WEBP files are allowed.',
            'filepath' => '',
            'filename' => '',
        ];
    }

    if ((int) ($file['size'] ?? 0) <= 0 || (int) $file['size'] > 5 * 1024 * 1024) {
        return [
            'success' => false,
            'message' => 'Document size must be less than 5MB.',
            'filepath' => '',
            'filename' => '',
        ];
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return [
            'success' => false,
            'message' => 'Invalid uploaded file.',
            'filepath' => '',
            'filename' => '',
        ];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = $finfo ? (string) finfo_file($finfo, $tmpName) : '';
    if ($finfo) {
        finfo_close($finfo);
    }

    if ($mimeType === '' || !in_array($mimeType, $mimeByExtension[$extension], true)) {
        return [
            'success' => false,
            'message' => 'Invalid document type uploaded.',
            'filepath' => '',
            'filename' => '',
        ];
    }

    $uploadDir = appt_appointment_upload_dir();

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return [
            'success' => false,
            'message' => 'Upload folder could not be created.',
            'filepath' => '',
            'filename' => '',
        ];
    }

    $newFilename = 'doc_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extension;
    $targetPath = $uploadDir . $newFilename;

    if (!move_uploaded_file($tmpName, $targetPath)) {
        return [
            'success' => false,
            'message' => 'Document could not be saved.',
            'filepath' => '',
            'filename' => '',
        ];
    }

    return [
        'success' => true,
        'message' => 'Document uploaded successfully.',
        'filepath' => 'uploads/appointment_documents/' . $newFilename,
        'filename' => $newFilename,
    ];
}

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

/*
|--------------------------------------------------------------------------
| DB Fetch Helpers
|--------------------------------------------------------------------------
*/
function appt_fetch_departments(mysqli $conn): array
{
    $departments = [];

    if (!appt_table_exists($conn, 'departments')) {
        return $departments;
    }

    $columns = appt_get_table_columns($conn, 'departments');
    if (!in_array('name', $columns, true)) {
        return $departments;
    }

    $hasStatus = in_array('status', $columns, true);

    $sql = "SELECT name FROM departments";
    if ($hasStatus) {
        $sql .= " WHERE status = 1";
    }
    $sql .= " ORDER BY name ASC";

    $result = mysqli_query($conn, $sql);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '') {
                $departments[] = $name;
            }
        }
        mysqli_free_result($result);
    }

    $departments = array_values(array_unique($departments));
    sort($departments, SORT_NATURAL | SORT_FLAG_CASE);

    return $departments;
}

function appt_fetch_doctor_directory(mysqli $conn): array
{
    $doctorDirectory = [];

    if (!appt_table_exists($conn, 'doctors')) {
        return $doctorDirectory;
    }

    $columns = appt_get_table_columns($conn, 'doctors');
    if (!in_array('name', $columns, true) || !in_array('department', $columns, true)) {
        return $doctorDirectory;
    }

    $hasStatus = in_array('status', $columns, true);

    $sql = "SELECT name, department
            FROM doctors
            WHERE department IS NOT NULL
              AND name IS NOT NULL";

    if ($hasStatus) {
        $sql .= " AND status = 'active'";
    }

    $sql .= " ORDER BY department ASC, name ASC";

    $result = mysqli_query($conn, $sql);

    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $department = trim((string) ($row['department'] ?? ''));
            $doctorName = trim((string) ($row['name'] ?? ''));

            if ($department === '' || $doctorName === '') {
                continue;
            }

            if (!isset($doctorDirectory[$department])) {
                $doctorDirectory[$department] = [];
            }

            $doctorDirectory[$department][] = $doctorName;
        }
        mysqli_free_result($result);
    }

    foreach ($doctorDirectory as $department => $doctors) {
        $doctorDirectory[$department] = array_values(array_unique($doctors));
        sort($doctorDirectory[$department], SORT_NATURAL | SORT_FLAG_CASE);
    }

    ksort($doctorDirectory, SORT_NATURAL | SORT_FLAG_CASE);

    return $doctorDirectory;
}

function appt_department_key(string $department): string
{
    $department = strtolower(trim($department));
    $department = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $department) ?? $department;
    $department = preg_replace('/\s+/u', ' ', $department) ?? $department;

    return trim($department);
}

function appt_resolve_doctors_for_department(array $doctorDirectory, string $department): array
{
    $normalizedDepartment = appt_department_key($department);
    if ($normalizedDepartment === '') {
        return [];
    }

    $matchedDoctors = [];

    foreach ($doctorDirectory as $departmentName => $doctors) {
        if (appt_department_key((string) $departmentName) !== $normalizedDepartment) {
            continue;
        }

        foreach ($doctors as $doctorName) {
            $doctorName = trim((string) $doctorName);
            if ($doctorName !== '') {
                $matchedDoctors[] = $doctorName;
            }
        }
    }

    $matchedDoctors = array_values(array_unique($matchedDoctors));
    sort($matchedDoctors, SORT_NATURAL | SORT_FLAG_CASE);

    return $matchedDoctors;
}

function appt_build_doctor_directory_for_departments(array $departments, array $doctorDirectory): array
{
    $resolvedDirectory = [];

    foreach ($departments as $department) {
        $department = trim((string) $department);
        if ($department === '') {
            continue;
        }

        $resolvedDoctors = appt_resolve_doctors_for_department($doctorDirectory, $department);
        if (!empty($resolvedDoctors)) {
            $resolvedDirectory[$department] = $resolvedDoctors;
        }
    }

    if (!empty($resolvedDirectory)) {
        return $resolvedDirectory;
    }

    foreach ($doctorDirectory as $department => $doctors) {
        $department = trim((string) $department);
        if ($department === '') {
            continue;
        }

        $cleanDoctors = [];
        foreach ($doctors as $doctorName) {
            $doctorName = trim((string) $doctorName);
            if ($doctorName !== '') {
                $cleanDoctors[] = $doctorName;
            }
        }

        $cleanDoctors = array_values(array_unique($cleanDoctors));
        sort($cleanDoctors, SORT_NATURAL | SORT_FLAG_CASE);

        if (!empty($cleanDoctors)) {
            $resolvedDirectory[$department] = $cleanDoctors;
        }
    }

    return $resolvedDirectory;
}

function appt_is_valid_department(array $departments, string $department): bool
{
    $normalizedDepartment = appt_department_key($department);

    foreach ($departments as $departmentName) {
        if (appt_department_key((string) $departmentName) === $normalizedDepartment) {
            return true;
        }
    }

    return false;
}

function appt_is_valid_doctor_for_department(array $doctorDirectory, string $department, string $doctor): bool
{
    $doctor = trim($doctor);
    if ($doctor === '') {
        return false;
    }

    return in_array($doctor, appt_resolve_doctors_for_department($doctorDirectory, $department), true);
}

function appt_appointment_exists(mysqli $conn, string $email, string $phone, string $date, string $time, string $doctor = ''): array
{
    if ($doctor !== '' && appt_column_exists($conn, 'appointments', 'doctor')) {
        $sql = "SELECT id, appointment_token
                FROM appointments
                WHERE doctor = ?
                  AND date = ?
                  AND time = ?
                  AND status IN ('pending', 'confirmed')
                LIMIT 1";

        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return ['exists' => false, 'message' => ''];
        }

        mysqli_stmt_bind_param($stmt, 'sss', $doctor, $date, $time);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if ($result && mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);

            return [
                'exists' => true,
                'message' => 'This doctor is already booked for the selected date and time.',
            ];
        }

        mysqli_stmt_close($stmt);
    }

    $sql = "SELECT id, appointment_token
            FROM appointments
            WHERE email = ?
              AND phone = ?
              AND date = ?
              AND time = ?
            LIMIT 1";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return ['exists' => false, 'message' => ''];
    }

    mysqli_stmt_bind_param($stmt, 'ssss', $email, $phone, $date, $time);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result && mysqli_fetch_assoc($result)) {
        mysqli_stmt_close($stmt);

        return [
            'exists' => true,
            'message' => 'An appointment already exists for this patient at the selected date and time.',
        ];
    }

    mysqli_stmt_close($stmt);

    return ['exists' => false, 'message' => ''];
}

function appt_build_insert_data(mysqli $conn, array $formData, string $appointmentToken, string $documentPath): array
{
    $insertData = [];

    $columnMap = [
        'appointment_token' => $appointmentToken,
        'patient_id'        => $formData['patient_id'],
        'name'              => $formData['name'],
        'email'             => $formData['email'],
        'phone'             => $formData['phone'],
        'department'        => $formData['department'],
        'doctor'            => $formData['doctor'],
        'date'              => $formData['date'],
        'time'              => $formData['time'],
        'visit_type'        => $formData['visit_type'],
        'symptoms'          => $formData['symptoms'],
        'notes'             => $formData['notes'],
        'status'            => $formData['status'],
        'document_path'     => $documentPath,
        'document_type'     => $formData['document_type'],
        'document_name'     => $formData['document_name'],
        'document_id'       => $formData['document_id'],
    ];

    foreach ($columnMap as $column => $value) {
        if (appt_column_exists($conn, 'appointments', $column)) {
            $insertData[$column] = $value;
        }
    }

    if ($formData['patient_id'] !== '' && appt_column_exists($conn, 'appointments', 'ayur_id') && !isset($insertData['ayur_id'])) {
        $insertData['ayur_id'] = $formData['patient_id'];
    }

    if (appt_column_exists($conn, 'appointments', 'created_at') && !isset($insertData['created_at'])) {
        $insertData['created_at'] = date('Y-m-d H:i:s');
    }

    return $insertData;
}

function appt_insert_appointment(mysqli $conn, array $insertData): bool
{
    if (empty($insertData)) {
        return false;
    }

    $columns = array_keys($insertData);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $columnSql = implode(', ', array_map(static fn ($col) => "`" . str_replace('`', '``', $col) . "`", $columns));
    $sql = "INSERT INTO `appointments` ({$columnSql}) VALUES ({$placeholders})";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return false;
    }

    $types = '';
    $values = [];

    foreach ($insertData as $value) {
        $types .= is_int($value) ? 'i' : 's';
        $values[] = $value;
    }

    mysqli_stmt_bind_param($stmt, $types, ...$values);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $success;
}

function appt_send_appointment_email(array $formData, string $appointmentToken): array
{
    if (!function_exists('send_ayurvedam_mail')) {
        return [
            'success' => false,
            'message' => 'Mailer function not available.',
        ];
    }

    $patientName = $formData['name'];
    $toEmail = $formData['email'];
    $subject = 'Your Appointment Has Been Booked';

    $safeName = htmlspecialchars($patientName, ENT_QUOTES, 'UTF-8');
    $safeToken = htmlspecialchars($appointmentToken, ENT_QUOTES, 'UTF-8');
    $safeDoctor = htmlspecialchars($formData['doctor'], ENT_QUOTES, 'UTF-8');
    $safeDepartment = htmlspecialchars($formData['department'], ENT_QUOTES, 'UTF-8');
    $safeDate = htmlspecialchars(date('d M Y', strtotime($formData['date'])), ENT_QUOTES, 'UTF-8');
    $safeTime = htmlspecialchars(date('h:i A', strtotime($formData['time'])), ENT_QUOTES, 'UTF-8');
    $safeVisitType = htmlspecialchars($formData['visit_type'], ENT_QUOTES, 'UTF-8');
    $safeStatus = htmlspecialchars(ucfirst($formData['status']), ENT_QUOTES, 'UTF-8');

    $htmlBody = "
        <div style='font-family:Poppins,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#ffffff;border:1px solid #e5e7eb;border-radius:16px;'>
            <h2 style='margin-top:0;color:#2b2113;'>Appointment Confirmation</h2>
            <p style='color:#4b5563;font-size:15px;'>Hello {$safeName},</p>
            <p style='color:#4b5563;font-size:15px;'>Your appointment has been booked successfully.</p>

            <div style='background:#f9fafb;border:1px solid #e5e7eb;border-radius:12px;padding:16px;margin:20px 0;'>
                <p style='margin:0 0 10px;font-size:15px;color:#111827;'><strong>Appointment Token:</strong> {$safeToken}</p>
                <p style='margin:0 0 10px;font-size:15px;color:#111827;'><strong>Department:</strong> {$safeDepartment}</p>
                <p style='margin:0 0 10px;font-size:15px;color:#111827;'><strong>Doctor:</strong> {$safeDoctor}</p>
                <p style='margin:0 0 10px;font-size:15px;color:#111827;'><strong>Date:</strong> {$safeDate}</p>
                <p style='margin:0 0 10px;font-size:15px;color:#111827;'><strong>Time:</strong> {$safeTime}</p>
                <p style='margin:0 0 10px;font-size:15px;color:#111827;'><strong>Visit Type:</strong> {$safeVisitType}</p>
                <p style='margin:0;font-size:15px;color:#111827;'><strong>Status:</strong> {$safeStatus}</p>
            </div>

            <p style='margin-top:20px;color:#4b5563;font-size:14px;'>Regards,<br>Ayurvedam Team</p>
        </div>
    ";

    $plainBody = "Hello {$patientName},\n\nYour appointment has been booked successfully.\n\nAppointment Token: {$appointmentToken}\nDepartment: {$formData['department']}\nDoctor: {$formData['doctor']}\nDate: {$formData['date']}\nTime: {$formData['time']}\nVisit Type: {$formData['visit_type']}\nStatus: " . ucfirst($formData['status']) . "\n\nRegards,\nAyurvedam Team";

    $sent = send_ayurvedam_mail($toEmail, $patientName, $subject, $htmlBody, $plainBody);

    return [
        'success' => $sent,
        'message' => $sent
            ? 'Appointment confirmation email sent successfully.'
            : 'Appointment saved, but email could not be sent.',
    ];
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$GLOBALS['amOldInputs'] = appt_get_old_inputs('add-appointment');

$flash = appt_get_flash('add-appointment');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;

$departments = $hasDatabaseConnection ? appt_fetch_departments($conn) : [];
$rawDoctorDirectory = $hasDatabaseConnection ? appt_fetch_doctor_directory($conn) : [];

if (empty($departments) && !empty($rawDoctorDirectory)) {
    $departments = array_keys($rawDoctorDirectory);
    sort($departments, SORT_NATURAL | SORT_FLAG_CASE);
}

$doctorDirectory = appt_build_doctor_directory_for_departments($departments, $rawDoctorDirectory);

$generatedAppointmentToken = $hasDatabaseConnection && appt_table_exists($conn, 'appointments')
    ? appt_generate_appointment_token($conn)
    : 'APT-XXXXXXXX-' . date('dm');

$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$formActionUrl = appt_same_page_url('add-appointment');
$panelAction = trim((string) ($_POST['panel_action'] ?? ''));

$isAppointmentFormSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    && ($panelAction === 'appointment_add' || ($panelAction === '' && isset($_POST['name'], $_POST['department'], $_POST['doctor'])));

if ($isAppointmentFormSubmission) {
    if ($adminCsrfToken !== '') {
        $postedCsrfToken = trim((string) ($_POST['csrf_token'] ?? ''));
        if ($postedCsrfToken === '' || !hash_equals($adminCsrfToken, $postedCsrfToken)) {
            $errorMessage = 'Invalid session token. Please refresh and try again.';
        }
    }

    if ($errorMessage === '') {
        if (!$hasDatabaseConnection) {
            $errorMessage = 'Database connection failed. Please check db.php file.';
        } elseif (!appt_table_exists($conn, 'appointments')) {
            $errorMessage = 'Appointments table is not available in the database.';
        } elseif (empty($departments)) {
            $errorMessage = 'No departments found in database. Please add departments first.';
        } elseif (empty($doctorDirectory)) {
            $errorMessage = 'No doctors found in database. Please add doctors first.';
        } else {
            $normalizedPhone = appt_normalize_indian_phone(appt_clean_string($_POST['phone'] ?? ''));

            $formData = [
                'patient_id'     => appt_clean_string($_POST['patient_id'] ?? ''),
                'name'           => appt_clean_string($_POST['name'] ?? ''),
                'email'          => appt_clean_string($_POST['email'] ?? ''),
                'phone'          => $normalizedPhone,
                'department'     => appt_clean_string($_POST['department'] ?? ''),
                'doctor'         => appt_clean_string($_POST['doctor'] ?? ''),
                'date'           => appt_clean_string($_POST['date'] ?? ''),
                'time'           => appt_clean_string($_POST['time'] ?? ''),
                'visit_type'     => appt_clean_string($_POST['visit_type'] ?? ''),
                'symptoms'       => appt_clean_string($_POST['symptoms'] ?? ''),
                'notes'          => appt_clean_string($_POST['notes'] ?? ''),
                'status'         => strtolower(appt_clean_string($_POST['status'] ?? 'pending')),
                'document_type'  => appt_clean_string($_POST['document_type'] ?? ''),
                'document_name'  => appt_clean_string($_POST['document_name'] ?? ''),
                'document_id'    => appt_clean_string($_POST['document_id'] ?? ''),
            ];

            $allowedVisitTypes = [
                'Consultation',
                'Follow-up',
                'Therapy',
                'OPD',
                'Online',
            ];

            $allowedStatus = ['pending', 'confirmed', 'cancelled'];
            $allowedDocumentTypes = [
                '',
                'Aadhaar Card',
                'PAN Card',
                'Passport',
                'Medical Report',
                'Prescription',
                'Lab Report',
                'Other',
            ];

            $selectedDateTime = strtotime($formData['date'] . ' ' . $formData['time']);

            if (
                $formData['name'] === '' ||
                $formData['email'] === '' ||
                $formData['phone'] === '' ||
                $formData['department'] === '' ||
                $formData['doctor'] === '' ||
                $formData['date'] === '' ||
                $formData['time'] === '' ||
                $formData['visit_type'] === '' ||
                $formData['symptoms'] === ''
            ) {
                $errorMessage = 'Please fill all required fields.';
            } elseif (!appt_validate_email($formData['email'])) {
                $errorMessage = 'Please enter a valid email address.';
            } elseif (!appt_is_valid_indian_phone($formData['phone'])) {
                $errorMessage = 'Please enter a valid Indian mobile number. It will be saved with +91.';
            } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $formData['date'])) {
                $errorMessage = 'Please enter a valid appointment date.';
            } elseif (!preg_match('/^\d{2}:\d{2}$/', $formData['time'])) {
                $errorMessage = 'Please enter a valid appointment time.';
            } elseif ($selectedDateTime === false) {
                $errorMessage = 'Invalid appointment date or time selected.';
            } elseif ($selectedDateTime < time()) {
                $errorMessage = 'Appointment date and time cannot be in the past.';
            } elseif (!appt_is_valid_department($departments, $formData['department'])) {
                $errorMessage = 'Invalid department selected.';
            } elseif (!appt_is_valid_doctor_for_department($doctorDirectory, $formData['department'], $formData['doctor'])) {
                $errorMessage = 'Please select a valid doctor for the selected department.';
            } elseif (!in_array($formData['visit_type'], $allowedVisitTypes, true)) {
                $errorMessage = 'Invalid visit type selected.';
            } elseif (!in_array($formData['status'], $allowedStatus, true)) {
                $errorMessage = 'Invalid status selected.';
            } elseif (!in_array($formData['document_type'], $allowedDocumentTypes, true)) {
                $errorMessage = 'Invalid document type selected.';
            } elseif ($formData['document_id'] !== '' && strlen($formData['document_id']) < 4) {
                $errorMessage = 'Document ID is too short.';
            } else {
                $existsCheck = appt_appointment_exists(
                    $conn,
                    $formData['email'],
                    $formData['phone'],
                    $formData['date'],
                    $formData['time'],
                    $formData['doctor']
                );

                if ($existsCheck['exists']) {
                    $errorMessage = $existsCheck['message'];
                } else {
                    $upload = appt_upload_document_file($_FILES['document_file'] ?? []);

                    if (!$upload['success']) {
                        $errorMessage = $upload['message'];
                    } else {
                        $appointmentToken = appt_generate_appointment_token($conn);

                        if ($formData['document_name'] === '' && $upload['filename'] !== '') {
                            $formData['document_name'] = $upload['filename'];
                        }

                        $insertData = appt_build_insert_data(
                            $conn,
                            $formData,
                            $appointmentToken,
                            $upload['filepath']
                        );

                        if (empty($insertData)) {
                            if ($upload['filepath'] !== '') {
                                appt_delete_uploaded_document($upload['filepath']);
                            }

                            $errorMessage = 'No matching database columns found in appointments table.';
                        } else {
                            mysqli_begin_transaction($conn);

                            try {
                                $insertSuccess = appt_insert_appointment($conn, $insertData);

                                if (!$insertSuccess) {
                                    throw new RuntimeException('Insert failed.');
                                }

                                mysqli_commit($conn);

                                $mailResult = appt_send_appointment_email($formData, $appointmentToken);

                                $successText = $mailResult['success']
                                    ? "Appointment saved successfully. Appointment Token: {$appointmentToken}. Confirmation email has been sent."
                                    : "Appointment saved successfully. Appointment Token: {$appointmentToken}. But email could not be sent.";

                                appt_set_flash('success', $successText, 'add-appointment');
                                appt_redirect_same_page('add-appointment');
                            } catch (Throwable $e) {
                                mysqli_rollback($conn);

                                if ($upload['filepath'] !== '') {
                                    appt_delete_uploaded_document($upload['filepath']);
                                }

                                $errorMessage = 'Appointment could not be saved into the database.';
                            }
                        }
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        $successMessage = '';
        appt_set_old_inputs($_POST, 'add-appointment');
        appt_set_flash('error', $errorMessage, 'add-appointment');
        appt_redirect_same_page('add-appointment');
    }
}

$oldInputs = is_array($GLOBALS['amOldInputs'] ?? null) ? $GLOBALS['amOldInputs'] : [];

$selectedDepartment = (string) ($_POST['department'] ?? ($oldInputs['department'] ?? ''));
if ($selectedDepartment !== '' && !appt_is_valid_department($departments, $selectedDepartment)) {
    $selectedDepartment = '';
}

$selectedDoctor = (string) ($_POST['doctor'] ?? ($oldInputs['doctor'] ?? ''));
if (
    $selectedDepartment !== ''
    && !in_array($selectedDoctor, appt_resolve_doctors_for_department($doctorDirectory, $selectedDepartment), true)
) {
    $selectedDoctor = '';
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
    <title>Add Appointment</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(function_exists('admin_url') ? admin_url('/assets/css/appointment/appointment_management.css') : '../../assets/css/appointment/appointment_management.css', ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php endif; ?>

<div
    class="appointment-module-page"
    data-add-appointment-module
    data-auto-scroll-on-load="<?php echo $shouldAutoScrollOnLoad ? 'true' : 'false'; ?>"
>
    <div class="appointment-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Appointment Management</p>
                <h1>Add Appointment</h1>
                <p class="subtext">Fill all appointment details and save them directly into the database.</p>
            </div>
            <div class="id-preview">
                <span>Next Appointment Token</span>
                <strong><?php echo htmlspecialchars($generatedAppointmentToken, ENT_QUOTES, 'UTF-8'); ?></strong>
            </div>
        </div>

        <?php if ($successMessage !== ''): ?>
            <div class="alert alert-success" data-add-appointment-feedback>
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger" data-add-appointment-feedback>
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($hasDatabaseConnection && empty($departments)): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span>No departments found in database. Please add departments first.</span>
            </div>
        <?php endif; ?>

        <?php if ($hasDatabaseConnection && empty($doctorDirectory)): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span>No doctors found in database. Please add doctors first.</span>
            </div>
        <?php endif; ?>

        <div class="section-card">
            <form class="appointment-form" action="<?php echo htmlspecialchars($formActionUrl, ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data" novalidate autocomplete="off" data-add-appointment-form>
                <input type="hidden" name="panel_action" value="appointment_add">
                <input type="hidden" name="requested_section" value="appointments">
                <input type="hidden" name="requested_appointment_feature" value="add-appointment">

                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="patient_id">Patient ID</label>
                        <input type="text" id="patient_id" name="patient_id" value="<?php echo appt_old('patient_id'); ?>" placeholder="Optional patient ID">
                        <small>Optional field. You can keep it blank.</small>
                    </div>

                    <div class="form-group">
                        <label for="name">Patient Name *</label>
                        <input type="text" id="name" name="name" value="<?php echo appt_old('name'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" value="<?php echo appt_old('email'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone *</label>
                        <input type="text" id="phone" name="phone" value="<?php echo appt_old('phone'); ?>" placeholder="9876543210" required>
                    </div>

                    <div class="form-group">
                        <label for="appointment_department">Department *</label>
                        <select id="appointment_department" name="department" required data-add-appointment-department>
                            <?php if (!empty($departments)): ?>
                                <option value="">Select Department</option>
                                <?php foreach ($departments as $option): ?>
                                    <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($selectedDepartment === $option) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="">No department found</option>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="appointment_doctor">Doctor *</label>
                        <select id="appointment_doctor" name="doctor" required data-add-appointment-doctor></select>
                    </div>

                    <div class="form-group">
                        <label for="date">Appointment Date *</label>
                        <input type="date" id="date" name="date" value="<?php echo appt_old('date'); ?>" min="<?php echo htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="time">Appointment Time *</label>
                        <input type="time" id="time" name="time" value="<?php echo appt_old('time'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="visit_type">Visit Type *</label>
                        <select id="visit_type" name="visit_type" required>
                            <option value="">Select Visit Type</option>
                            <?php foreach (['Consultation', 'Follow-up', 'Therapy', 'OPD', 'Online'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (appt_old('visit_type') === $option) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="status">Status *</label>
                        <select id="status" name="status" required>
                            <?php foreach (['pending', 'confirmed', 'cancelled'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (appt_old('status', 'pending') === $option) ? 'selected' : ''; ?>>
                                    <?php echo ucfirst($option); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group full-width">
                        <label for="symptoms">Symptoms / Reason of Visit *</label>
                        <textarea id="symptoms" name="symptoms" rows="4" required><?php echo appt_old('symptoms'); ?></textarea>
                    </div>

                    <div class="form-group full-width">
                        <label for="notes">Notes</label>
                        <textarea id="notes" name="notes" rows="4"><?php echo appt_old('notes'); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="document_type">Document Type</label>
                        <select id="document_type" name="document_type">
                            <option value="">Select Document Type</option>
                            <?php foreach (['Aadhaar Card', 'PAN Card', 'Passport', 'Medical Report', 'Prescription', 'Lab Report', 'Other'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (appt_old('document_type') === $option) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="document_name">Document Name</label>
                        <input type="text" id="document_name" name="document_name" value="<?php echo appt_old('document_name'); ?>" placeholder="Example: Aadhaar Card">
                    </div>

                    <div class="form-group">
                        <label for="document_id">Document ID</label>
                        <input type="text" id="document_id" name="document_id" value="<?php echo appt_old('document_id'); ?>" placeholder="Optional document number">
                    </div>

                    <div class="form-group">
                        <label for="document_file">Upload Document</label>
                        <input type="file" id="document_file" name="document_file" accept=".jpg,.jpeg,.png,.pdf,.webp">
                        <small>Optional. Allowed: JPG, JPEG, PNG, PDF, WEBP. Max 5MB.</small>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="reset" class="btn btn-light">Reset</button>
                    <button type="submit" class="btn btn-primary" <?php echo (empty($departments) || empty($doctorDirectory)) ? 'disabled' : ''; ?>>
                        <i class="fa-solid fa-floppy-disk"></i>
                        Save Appointment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(() => {
    const module = document.querySelector('[data-add-appointment-module]');
    if (!module) {
        return;
    }

    const doctorDirectory = <?php echo json_encode($doctorDirectory, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const selectedDoctor = <?php echo json_encode($selectedDoctor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
    const departmentSelect = module.querySelector('[data-add-appointment-department]');
    const doctorSelect = module.querySelector('[data-add-appointment-doctor]');

    if (!departmentSelect || !doctorSelect) {
        return;
    }

    const renderDoctors = () => {
        const department = String(departmentSelect.value || '').trim();
        const doctors = Array.isArray(doctorDirectory[department]) ? doctorDirectory[department] : [];
        const previous = String(doctorSelect.dataset.selected || selectedDoctor || '').trim();

        doctorSelect.innerHTML = '';

        if (department === '') {
            const placeholderOption = document.createElement('option');
            placeholderOption.value = '';
            placeholderOption.textContent = 'Select department first';
            doctorSelect.appendChild(placeholderOption);
            doctorSelect.disabled = true;
            return;
        }

        if (!doctors.length) {
            const option = document.createElement('option');
            option.value = '';
            option.textContent = 'No doctors available for this department';
            doctorSelect.appendChild(option);
            doctorSelect.disabled = true;
            return;
        }

        doctorSelect.disabled = false;

        doctors.forEach((doctor, index) => {
            const option = document.createElement('option');
            option.value = doctor;
            option.textContent = doctor;

            if (doctor === previous || (!previous && index === 0)) {
                option.selected = true;
            }

            doctorSelect.appendChild(option);
        });

        if (!doctorSelect.value && doctors.length) {
            doctorSelect.value = doctors[0];
        }
    };

    doctorSelect.dataset.selected = selectedDoctor;

    departmentSelect.addEventListener('change', () => {
        doctorSelect.dataset.selected = '';
        renderDoctors();
    });

    doctorSelect.addEventListener('change', () => {
        doctorSelect.dataset.selected = doctorSelect.value;
    });

    renderDoctors();

    const scrollIntoViewSafely = (element) => {
        if (!element) {
            return;
        }

        if (typeof window.scrollAdminElementIntoView === 'function') {
            window.scrollAdminElementIntoView(element);
            return;
        }

        element.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    const scheduleScroll = (element) => {
        if (!element) {
            return;
        }

        scrollIntoViewSafely(element);

        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(() => {
                scrollIntoViewSafely(element);
            });
        }

        window.setTimeout(() => {
            scrollIntoViewSafely(element);
        }, 160);
    };

    if (module.dataset.autoScrollOnLoad === 'true') {
        const scrollTarget = module.querySelector('[data-add-appointment-feedback]') || module.querySelector('[data-add-appointment-form]') || module;

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => {
                scheduleScroll(scrollTarget);
            }, { once: true });
        } else {
            scheduleScroll(scrollTarget);
        }
    }
})();
</script>

<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
