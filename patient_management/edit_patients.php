<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/upload_validation.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$editPatientsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $editPatientsCssHref = admin_url('/assets/css/admin/patient_management.css');
} else {
    $editPatientsCssHref = $isEmbeddedView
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

if (!function_exists('pm_validate_email')) {
    function pm_validate_email(string $email): bool
    {
        return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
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
            $field = (string)($row['Field'] ?? '');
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

if (!function_exists('pm_normalize_indian_phone')) {
    function pm_normalize_indian_phone(string $phone): string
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
}

if (!function_exists('pm_is_valid_indian_phone')) {
    function pm_is_valid_indian_phone(string $phone): bool
    {
        return (bool) preg_match('/^\+91[6-9][0-9]{9}$/', $phone);
    }
}

if (!function_exists('pm_is_valid_emergency_contact_number')) {
    function pm_is_valid_emergency_contact_number(string $phone): bool
    {
        $phone = trim($phone);

        if ($phone === '') {
            return false;
        }

        if (pm_is_valid_indian_phone($phone)) {
            return true;
        }

        // Allow normalized international or legacy numeric contacts during edit flow.
        return (bool) preg_match('/^\+\d{7,15}$/', $phone);
    }
}

if (!function_exists('pm_identity_upload_dir')) {
    function pm_identity_upload_dir(): string
    {
        return __DIR__ . '/../uploads/identity_proofs/';
    }
}

if (!function_exists('pm_upload_identity_file_optional')) {
    function pm_upload_identity_file_optional(array $file): array
    {
        if (!isset($file['error']) || (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
            return [
                'success' => true,
                'message' => 'No new file uploaded.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            return [
                'success' => false,
                'message' => 'File upload failed.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        $allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf', 'webp'];
        $originalName = (string)($file['name'] ?? '');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if (!in_array($extension, $allowedExtensions, true)) {
            return [
                'success' => false,
                'message' => 'Only JPG, JPEG, PNG, PDF, and WEBP files are allowed.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
            return [
                'success' => false,
                'message' => 'File size must be less than 5MB.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        $identityMimes = [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
            'png' => ['image/png'], 'webp' => ['image/webp'],
            'pdf' => ['application/pdf', 'application/x-pdf'],
        ];
        if (!upload_matches_allowed_mime($file, $identityMimes, 5 * 1024 * 1024)) {
            return [
                'success' => false,
                'message' => 'The uploaded identity file is not valid.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        $uploadDir = pm_identity_upload_dir();

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            return [
                'success' => false,
                'message' => 'Upload folder could not be created.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        $newFilename = 'ID_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $targetPath = $uploadDir . $newFilename;

        if (!move_uploaded_file((string)$file['tmp_name'], $targetPath)) {
            return [
                'success' => false,
                'message' => 'File could not be saved.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        return [
            'success' => true,
            'message' => 'File uploaded successfully.',
            'filename' => $newFilename,
            'uploaded' => true,
        ];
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

if (!function_exists('pm_redirect_self')) {
    function pm_build_panel_target(): string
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

if (!function_exists('pm_redirect_self')) {
    function pm_edit_selected_patient_session_key(): string
    {
        return 'admin_panel_selected_edit_patient_id';
    }
}

if (!function_exists('pm_redirect_self')) {
    function pm_store_edit_selected_patient_id(string $patientId): void
    {
        $patientId = trim($patientId);

        if ($patientId === '') {
            unset($_SESSION[pm_edit_selected_patient_session_key()]);
            return;
        }

        $_SESSION[pm_edit_selected_patient_session_key()] = $patientId;
    }
}

if (!function_exists('pm_redirect_self')) {
    function pm_current_edit_selected_patient_id(): string
    {
        $patientId = trim((string) ($_SESSION[pm_edit_selected_patient_session_key()] ?? ''));
        unset($_SESSION[pm_edit_selected_patient_session_key()]);
        return $patientId;
    }
}

if (!function_exists('pm_redirect_self')) {
    function pm_clear_edit_selected_patient_id(): void
    {
        unset($_SESSION[pm_edit_selected_patient_session_key()]);
    }
}

if (!function_exists('pm_redirect_self')) {
    function pm_redirect_self(string $selectedPatientId = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'edit-patient';

        if ($selectedPatientId !== '') {
            pm_store_edit_selected_patient_id($selectedPatientId);
        } else {
            pm_clear_edit_selected_patient_id();
        }

        $target = pm_build_panel_target();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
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

        if (is_int($id) || ctype_digit((string)$id)) {
            $intId = (int)$id;
            mysqli_stmt_bind_param($stmt, 'i', $intId);
        } else {
            $stringId = (string)$id;
            mysqli_stmt_bind_param($stmt, 's', $stringId);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $patient = null;
        if ($result && $row = mysqli_fetch_assoc($result)) {
            $patient = $row;
        }

        mysqli_stmt_close($stmt);
        return $patient;
    }
}

if (!function_exists('pm_patient_exists_for_other')) {
    function pm_patient_exists_for_other(mysqli $conn, string $email, string $phone, string $identityNumber, string $primaryKeyColumn, mixed $currentPrimaryKeyValue): array
    {
        $conditions = [];
        $params = [];
        $types = '';

        if (pm_column_exists($conn, 'patients', 'email')) {
            $conditions[] = 'email = ?';
            $params[] = $email;
            $types .= 's';
        }

        if (pm_column_exists($conn, 'patients', 'phone')) {
            $conditions[] = 'phone = ?';
            $params[] = $phone;
            $types .= 's';
        }

        if (pm_column_exists($conn, 'patients', 'identity_number')) {
            $conditions[] = 'identity_number = ?';
            $params[] = $identityNumber;
            $types .= 's';
        }

        if (empty($conditions) || $primaryKeyColumn === '') {
            return ['exists' => false, 'message' => ''];
        }

        $safePrimary = str_replace('`', '``', $primaryKeyColumn);
        $sql = "SELECT * FROM `patients` WHERE (" . implode(' OR ', $conditions) . ") AND `{$safePrimary}` != ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return ['exists' => false, 'message' => ''];
        }

        if (is_int($currentPrimaryKeyValue) || ctype_digit((string)$currentPrimaryKeyValue)) {
            $types .= 'i';
            $params[] = (int)$currentPrimaryKeyValue;
        } else {
            $types .= 's';
            $params[] = (string)$currentPrimaryKeyValue;
        }

        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if ($result && $row = mysqli_fetch_assoc($result)) {
            mysqli_stmt_close($stmt);

            if (isset($row['email']) && (string)$row['email'] === $email) {
                return ['exists' => true, 'message' => 'This email is already registered.'];
            }

            if (isset($row['phone']) && (string)$row['phone'] === $phone) {
                return ['exists' => true, 'message' => 'This phone number is already registered.'];
            }

            if (isset($row['identity_number']) && (string)$row['identity_number'] === $identityNumber) {
                return ['exists' => true, 'message' => 'This identity number is already registered.'];
            }
        }

        mysqli_stmt_close($stmt);
        return ['exists' => false, 'message' => ''];
    }
}

if (!function_exists('pm_build_update_data')) {
    function pm_build_update_data(mysqli $conn, array $formData, string $identityFilename, ?string $hashedPassword = null): array
    {
        $updateData = [];

        $columnMap = [
            'name'              => $formData['name'],
            'nationality'       => $formData['nationality'],
            'gender'            => $formData['gender'],
            'dob'               => $formData['dob'],
            'phone'             => $formData['phone'],
            'email'             => $formData['email'],
            'address'           => $formData['address'],
            'city'              => $formData['city'],
            'state'             => $formData['state'],
            'pincode'           => $formData['pincode'],
            'blood_group'       => $formData['blood_group'],
            'marital_status'    => $formData['marital_status'],
            'occupation'        => $formData['occupation'],
            'emergency_contact' => $formData['emergency_contact'],
            'identity_type'     => $formData['identity_type'],
            'identity_number'   => $formData['identity_number'],
            'identity_file'     => $identityFilename,
        ];

        foreach ($columnMap as $column => $value) {
            if (pm_column_exists($conn, 'patients', $column)) {
                $updateData[$column] = $value;
            }
        }

        if ($hashedPassword !== null && pm_column_exists($conn, 'patients', 'password')) {
            $updateData['password'] = $hashedPassword;
        }

        if (pm_column_exists($conn, 'patients', 'approval_status')) {
            $updateData['approval_status'] = $formData['approval_status'];
        } elseif (pm_column_exists($conn, 'patients', 'status')) {
            $updateData['status'] = $formData['approval_status'];
        } elseif (pm_column_exists($conn, 'patients', 'is_approved')) {
            $updateData['is_approved'] = $formData['approval_status'] === 'approved' ? 1 : 0;
        }

        if (pm_column_exists($conn, 'patients', 'updated_at')) {
            $updateData['updated_at'] = date('Y-m-d H:i:s');
        }

        return $updateData;
    }
}

if (!function_exists('pm_update_patient')) {
    function pm_update_patient(mysqli $conn, string $primaryKeyColumn, mixed $primaryKeyValue, array $updateData): bool
    {
        if (empty($updateData) || $primaryKeyColumn === '') {
            return false;
        }

        $setParts = [];
        $types = '';
        $values = [];

        foreach ($updateData as $column => $value) {
            $setParts[] = "`" . str_replace('`', '``', $column) . "` = ?";
            if (is_int($value)) {
                $types .= 'i';
            } else {
                $types .= 's';
            }
            $values[] = $value;
        }

        $safePrimary = str_replace('`', '``', $primaryKeyColumn);
        $sql = "UPDATE `patients` SET " . implode(', ', $setParts) . " WHERE `{$safePrimary}` = ? LIMIT 1";

        if (is_int($primaryKeyValue) || ctype_digit((string)$primaryKeyValue)) {
            $types .= 'i';
            $values[] = (int)$primaryKeyValue;
        } else {
            $types .= 's';
            $values[] = (string)$primaryKeyValue;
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

if (!function_exists('pm_get_all_patients')) {
    function pm_get_all_patients(mysqli $conn): array
    {
        if (!pm_table_exists($conn, 'patients')) {
            return [];
        }

        $orderBy = pm_column_exists($conn, 'patients', 'id') ? '`id`' : '1 DESC';
        $sql = "SELECT * FROM `patients` ORDER BY {$orderBy}";
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            return [];
        }

        $patients = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $patients[] = $row;
        }

        mysqli_free_result($result);
        return $patients;
    }
}

if (!function_exists('pm_format_status')) {
    function pm_format_status(array $patient, string $statusColumn): string
    {
        if ($statusColumn === 'is_approved') {
            return ((string)($patient['is_approved'] ?? '0') === '1') ? 'approved' : 'pending';
        }

        return strtolower(trim((string)($patient[$statusColumn] ?? 'pending')));
    }
}

/*
|--------------------------------------------------------------------------
| Page State
|--------------------------------------------------------------------------
*/
$postedPanelAction = pm_clean_string($_POST['panel_action'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'patient_edit_select') {
    $selectedId = pm_clean_string($_POST['patient_id'] ?? ($_POST['id'] ?? ''));
    pm_redirect_self($selectedId);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'patient_edit_clear') {
    pm_redirect_self();
}

$successMessage = '';
$errorMessage = '';
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

$flash = pm_get_flash('edit-patient');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string)($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string)($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$patientTableExists = $hasDatabaseConnection && pm_table_exists($conn, 'patients');
$primaryKeyColumn = $patientTableExists ? pm_get_patient_primary_key($conn) : 'id';
$statusColumn = $patientTableExists ? pm_get_patient_status_column($conn) : '';

$postedEditId = pm_clean_string($_POST['id'] ?? '');
$sessionEditId = pm_current_edit_selected_patient_id();
$queryEditId = pm_clean_string($_GET['id'] ?? '');
$editId = '';

if ($postedEditId !== '') {
    $editId = $postedEditId;
} elseif ($sessionEditId !== '') {
    $editId = $sessionEditId;
} elseif ($queryEditId !== '') {
    $editId = $queryEditId;
}

$selectedPatient = null;

if ($patientTableExists && $editId !== '') {
    $selectedPatient = pm_find_patient_by_id($conn, $primaryKeyColumn, $editId);
    if (!$selectedPatient) {
        pm_clear_edit_selected_patient_id();
        $errorMessage = 'Selected patient not found.';
    }
}

/*
|--------------------------------------------------------------------------
| Handle Update
|--------------------------------------------------------------------------
*/
$isPatientFormSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    && ($postedPanelAction === 'patient_edit');

if ($isPatientFormSubmission && $patientTableExists && $editId !== '' && $selectedPatient) {
    $normalizedPhone = pm_normalize_indian_phone(pm_clean_string($_POST['phone'] ?? ''));
    $normalizedEmergencyContact = pm_normalize_indian_phone(pm_clean_string($_POST['emergency_contact'] ?? ''));

    $existingEmail = pm_clean_string((string)($selectedPatient['email'] ?? ''));
    $postedEmail = pm_clean_string($_POST['email'] ?? '');
    $finalEmail = $postedEmail !== '' ? $postedEmail : $existingEmail;

    $formData = [
        'name'              => pm_clean_string($_POST['name'] ?? ''),
        'nationality'       => pm_clean_string($_POST['nationality'] ?? ''),
        'gender'            => pm_clean_string($_POST['gender'] ?? ''),
        'dob'               => pm_clean_string($_POST['dob'] ?? ''),
        'phone'             => $normalizedPhone,
        'email'             => $finalEmail,
        'address'           => pm_clean_string($_POST['address'] ?? ''),
        'city'              => pm_clean_string($_POST['city'] ?? ''),
        'state'             => pm_clean_string($_POST['state'] ?? ''),
        'pincode'           => pm_clean_string($_POST['pincode'] ?? ''),
        'blood_group'       => pm_clean_string($_POST['blood_group'] ?? ''),
        'marital_status'    => pm_clean_string($_POST['marital_status'] ?? ''),
        'occupation'        => pm_clean_string($_POST['occupation'] ?? ''),
        'emergency_contact' => $normalizedEmergencyContact,
        'identity_type'     => pm_clean_string($_POST['identity_type'] ?? ''),
        'identity_number'   => pm_clean_string($_POST['identity_number'] ?? ''),
        'approval_status'   => strtolower(pm_clean_string($_POST['approval_status'] ?? 'pending')),
    ];

    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    $allowedGenders = ['Male', 'Female', 'Other'];
    $allowedBloodGroups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Not Known'];
    $allowedMaritalStatus = ['Single', 'Married', 'Divorced', 'Widowed'];
    $allowedIdentityTypes = ['Aadhaar', 'PAN Card', 'Voter ID', 'Driving License', 'Passport'];
    $allowedApprovalStatus = ['approved', 'pending', 'rejected'];
    $allowedOccupations = ['Student', 'Private Job', 'Government Job', 'Business', 'Self Employed', 'Other'];

    if (
        $formData['name'] === '' ||
        $formData['nationality'] === '' ||
        $formData['gender'] === '' ||
        $formData['dob'] === '' ||
        $formData['phone'] === '' ||
        $formData['address'] === '' ||
        $formData['city'] === '' ||
        $formData['state'] === '' ||
        $formData['pincode'] === '' ||
        $formData['blood_group'] === '' ||
        $formData['occupation'] === '' ||
        $formData['emergency_contact'] === '' ||
        $formData['identity_type'] === '' ||
        $formData['identity_number'] === ''
    ) {
        $errorMessage = 'Please fill all required fields.';
    } elseif ($formData['email'] !== '' && !pm_validate_email($formData['email'])) {
        $errorMessage = 'Stored email address is invalid.';
    } elseif (!in_array($formData['gender'], $allowedGenders, true)) {
        $errorMessage = 'Invalid gender selected.';
    } elseif (!pm_is_valid_indian_phone($formData['phone'])) {
        $errorMessage = 'Please enter a valid Indian mobile number.';
    } elseif (!pm_is_valid_emergency_contact_number($formData['emergency_contact'])) {
        $errorMessage = 'Please enter a valid emergency contact number.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $formData['dob'])) {
        $errorMessage = 'Please enter a valid date of birth.';
    } elseif (!preg_match('/^[0-9]{6,10}$/', $formData['pincode'])) {
        $errorMessage = 'Please enter a valid pincode.';
    } elseif (!in_array($formData['blood_group'], $allowedBloodGroups, true)) {
        $errorMessage = 'Invalid blood group selected.';
    } elseif ($formData['marital_status'] !== '' && !in_array($formData['marital_status'], $allowedMaritalStatus, true)) {
        $errorMessage = 'Invalid marital status selected.';
    } elseif (!in_array($formData['identity_type'], $allowedIdentityTypes, true)) {
        $errorMessage = 'Invalid identity type selected.';
    } elseif (!in_array($formData['occupation'], $allowedOccupations, true)) {
        $errorMessage = 'Invalid occupation selected.';
    } elseif (strlen($formData['identity_number']) < 4) {
        $errorMessage = 'Identity number is too short.';
    } elseif (!in_array($formData['approval_status'], $allowedApprovalStatus, true)) {
        $errorMessage = 'Invalid approval status selected.';
    } elseif ($password !== '' && strlen($password) < 6) {
        $errorMessage = 'Password must be at least 6 characters.';
    } elseif ($password !== '' && $password !== $confirmPassword) {
        $errorMessage = 'Password and confirm password do not match.';
    } else {
        $existsCheck = pm_patient_exists_for_other(
            $conn,
            $formData['email'],
            $formData['phone'],
            $formData['identity_number'],
            $primaryKeyColumn,
            $editId
        );

        if ($existsCheck['exists']) {
            $errorMessage = $existsCheck['message'];
        } else {
            $upload = pm_upload_identity_file_optional($_FILES['identity_file'] ?? []);
            if (!$upload['success']) {
                $errorMessage = $upload['message'];
            } else {
                $newIdentityFilename = $upload['uploaded']
                    ? $upload['filename']
                    : (string)($selectedPatient['identity_file'] ?? '');

                $hashedPassword = null;
                if ($password !== '') {
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                }

                $updateData = pm_build_update_data($conn, $formData, $newIdentityFilename, $hashedPassword);

                if (empty($updateData)) {
                    if ($upload['uploaded']) {
                        pm_delete_uploaded_identity_file($upload['filename']);
                    }
                    $errorMessage = 'No matching database columns found in patients table.';
                } else {
                    mysqli_begin_transaction($conn);

                    try {
                        $updateSuccess = pm_update_patient($conn, $primaryKeyColumn, $editId, $updateData);

                        if (!$updateSuccess) {
                            throw new RuntimeException('Update failed.');
                        }

                        mysqli_commit($conn);

                        if ($upload['uploaded']) {
                            pm_delete_uploaded_identity_file((string)($selectedPatient['identity_file'] ?? ''));
                        }

                        pm_set_flash('success', 'Patient updated successfully.', 'edit-patient');
                        pm_redirect_self((string)$editId);
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);

                        if ($upload['uploaded']) {
                            pm_delete_uploaded_identity_file($upload['filename']);
                        }

                        $errorMessage = 'Patient data could not be updated.';
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        pm_set_flash('error', $errorMessage, 'edit-patient');
        pm_redirect_self((string)$editId);
    }
}

/*
|--------------------------------------------------------------------------
| Reload Data
|--------------------------------------------------------------------------
*/
$patientsList = $patientTableExists ? pm_get_all_patients($conn) : [];

if ($patientTableExists && $editId !== '') {
    $selectedPatient = pm_find_patient_by_id($conn, $primaryKeyColumn, $editId);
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
    <title>Edit Patients</title>
    <link rel="stylesheet" href="<?php echo pm_escape($editPatientsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo pm_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>
    <div class="add-patient-page">
        <div class="add-patient-container">

            <div class="page-header">
                <div>
                    <p class="kicker">Patient Management</p>
                    <h1>Edit Patients</h1>
                    <p class="subtext">Patients list dekho aur edit icon par click karke same page par patient details update karo.</p>
                </div>
                <div class="id-preview">
                    <span>Total Patients</span>
                    <strong><?php echo pm_escape((string)count($patientsList)); ?></strong>
                </div>
            </div>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <span><?php echo pm_escape($successMessage); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-danger">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?php echo pm_escape($errorMessage); ?></span>
                </div>
            <?php endif; ?>

            <div class="section-card">
                <h2 class="section-title">All Patients</h2>

                <?php if (!$hasDatabaseConnection): ?>
                    <div class="empty-state">Database connection not available.</div>
                <?php elseif (!$patientTableExists): ?>
                    <div class="empty-state">Patients table not found in database.</div>
                <?php elseif (empty($patientsList)): ?>
                    <div class="empty-state">No patients found.</div>
                <?php else: ?>
                    <div class="patients-table-wrap">
                        <table class="patients-table">
                            <thead>
                                <tr>
                                    <th>Ayur ID</th>
                                    <th>Name</th>
                                    <th>Mobile No</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($patientsList as $row): ?>
                                    <?php
                                        $rowId = (string)($row[$primaryKeyColumn] ?? '');
                                        $statusValue = pm_format_status($row, $statusColumn);
                                        $statusClass = 'status-pending';

                                        if ($statusValue === 'approved') {
                                            $statusClass = 'status-approved';
                                        } elseif ($statusValue === 'rejected') {
                                            $statusClass = 'status-rejected';
                                        }
                                    ?>
                                    <tr>
                                        <td><?php echo pm_escape($row['ayur_id'] ?? 'N/A'); ?></td>
                                        <td><?php echo pm_escape($row['name'] ?? ''); ?></td>
                                        <td><?php echo pm_escape($row['phone'] ?? ''); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo pm_escape($statusClass); ?>">
                                                <?php echo pm_escape(ucfirst($statusValue ?: 'pending')); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="<?php echo pm_escape(pm_build_panel_target()); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="patient_edit_select">
                                                <input type="hidden" name="patient_id" value="<?php echo pm_escape($rowId); ?>">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button type="submit" class="action-btn" title="Edit Patient" aria-label="Edit Patient">
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($selectedPatient): ?>
                <div class="section-card" data-edit-selected-card>
                    <div class="page-header" style="margin-bottom: 20px;">
                        <div>
                            <p class="kicker">Edit Selected Patient</p>
                            <h2 style="margin:0;">Patient Details</h2>
                            <p class="subtext">Jo patient edit icon se select kiya gaya hai uska data niche load ho gaya hai.</p>
                        </div>
                        <div class="id-preview">
                            <span>Ayur ID</span>
                            <strong><?php echo pm_escape($selectedPatient['ayur_id'] ?? 'N/A'); ?></strong>
                        </div>
                    </div>

                    <form class="patient-form" action="<?php echo pm_escape(pm_build_panel_target()); ?>" method="POST" enctype="multipart/form-data" novalidate autocomplete="off">
                        <input type="hidden" name="id" value="<?php echo pm_escape((string)($selectedPatient[$primaryKeyColumn] ?? '')); ?>">
                        <input type="hidden" name="email" value="<?php echo pm_escape($selectedPatient['email'] ?? ''); ?>">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                        <?php endif; ?>

                        <div class="form-grid">
                            <div class="form-group">
                                <label for="name">Full Name *</label>
                                <input type="text" id="name" name="name" value="<?php echo pm_escape($selectedPatient['name'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="nationality">Nationality *</label>
                                <input type="text" id="nationality" name="nationality" value="<?php echo pm_escape($selectedPatient['nationality'] ?? 'Indian'); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="gender">Gender *</label>
                                <select id="gender" name="gender" required>
                                    <option value="">Select Gender</option>
                                    <?php foreach (['Male', 'Female', 'Other'] as $option): ?>
                                        <option value="<?php echo pm_escape($option); ?>" <?php echo (($selectedPatient['gender'] ?? '') === $option) ? 'selected' : ''; ?>>
                                            <?php echo pm_escape($option); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="dob">Date of Birth *</label>
                                <input type="date" id="dob" name="dob" value="<?php echo pm_escape($selectedPatient['dob'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="phone">Phone *</label>
                                <input type="text" id="phone" name="phone" value="<?php echo pm_escape($selectedPatient['phone'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group full-width">
                                <label for="address">Address *</label>
                                <textarea id="address" name="address" rows="4" required><?php echo pm_escape($selectedPatient['address'] ?? ''); ?></textarea>
                            </div>

                            <div class="form-group">
                                <label for="city">City *</label>
                                <input type="text" id="city" name="city" value="<?php echo pm_escape($selectedPatient['city'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="state">State *</label>
                                <input type="text" id="state" name="state" value="<?php echo pm_escape($selectedPatient['state'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="pincode">Pincode *</label>
                                <input type="text" id="pincode" name="pincode" value="<?php echo pm_escape($selectedPatient['pincode'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="blood_group">Blood Group *</label>
                                <select id="blood_group" name="blood_group" required>
                                    <option value="">Select Blood Group</option>
                                    <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Not Known'] as $option): ?>
                                        <option value="<?php echo pm_escape($option); ?>" <?php echo (($selectedPatient['blood_group'] ?? '') === $option) ? 'selected' : ''; ?>>
                                            <?php echo pm_escape($option); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="marital_status">Marital Status</label>
                                <select id="marital_status" name="marital_status">
                                    <option value="">Select Marital Status</option>
                                    <?php foreach (['Single', 'Married', 'Divorced', 'Widowed'] as $option): ?>
                                        <option value="<?php echo pm_escape($option); ?>" <?php echo (($selectedPatient['marital_status'] ?? '') === $option) ? 'selected' : ''; ?>>
                                            <?php echo pm_escape($option); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="occupation">Occupation *</label>
                                <select id="occupation" name="occupation" required>
                                    <option value="">Select Occupation</option>
                                    <?php foreach (['Student', 'Private Job', 'Government Job', 'Business', 'Self Employed', 'Other'] as $option): ?>
                                        <option value="<?php echo pm_escape($option); ?>" <?php echo (($selectedPatient['occupation'] ?? '') === $option) ? 'selected' : ''; ?>>
                                            <?php echo pm_escape($option); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="emergency_contact">Emergency Contact *</label>
                                <input type="text" id="emergency_contact" name="emergency_contact" value="<?php echo pm_escape($selectedPatient['emergency_contact'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="identity_type">Identity Type *</label>
                                <select id="identity_type" name="identity_type" required>
                                    <option value="">Select Identity Type</option>
                                    <?php foreach (['Aadhaar', 'PAN Card', 'Voter ID', 'Driving License', 'Passport'] as $option): ?>
                                        <option value="<?php echo pm_escape($option); ?>" <?php echo (($selectedPatient['identity_type'] ?? '') === $option) ? 'selected' : ''; ?>>
                                            <?php echo pm_escape($option); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="identity_number">Identity Number *</label>
                                <input type="text" id="identity_number" name="identity_number" value="<?php echo pm_escape($selectedPatient['identity_number'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="identity_file">Identity File</label>
                                <input type="file" id="identity_file" name="identity_file" accept=".jpg,.jpeg,.png,.pdf,.webp">
                                <?php if (!empty($selectedPatient['identity_file'])): ?>
                                    <small style="display:block;margin-top:8px;color:#666;">
                                        Current File: <?php echo pm_escape($selectedPatient['identity_file']); ?>
                                    </small>
                                <?php endif; ?>
                            </div>

                            <div class="form-group">
                                <label for="approval_status">Approval Status *</label>
                                <select id="approval_status" name="approval_status" required>
                                    <?php
                                    $currentApprovalStatus = (string)($selectedPatient['approval_status'] ?? ($selectedPatient['status'] ?? 'pending'));
                                    if (isset($selectedPatient['is_approved']) && !isset($selectedPatient['approval_status']) && !isset($selectedPatient['status'])) {
                                        $currentApprovalStatus = ((string)$selectedPatient['is_approved'] === '1') ? 'approved' : 'pending';
                                    }
                                    foreach (['approved', 'pending', 'rejected'] as $option):
                                    ?>
                                        <option value="<?php echo pm_escape($option); ?>" <?php echo ($currentApprovalStatus === $option) ? 'selected' : ''; ?>>
                                            <?php echo pm_escape(ucfirst($option)); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="password">New Password</label>
                                <input type="password" id="password" name="password" value="" autocomplete="new-password">
                                <small style="display:block;margin-top:8px;color:#666;">Leave blank if you do not want to change password.</small>
                            </div>

                            <div class="form-group">
                                <label for="confirm_password">Confirm New Password</label>
                                <input type="password" id="confirm_password" name="confirm_password" value="" autocomplete="new-password">
                            </div>
                        </div>

                        <div class="form-actions">
                            <button type="submit" name="panel_action" value="patient_edit_clear" class="btn btn-light" formnovalidate>
                                Cancel
                            </button>
                            <button type="submit" name="panel_action" value="patient_edit" class="btn btn-primary">
                                <i class="fa-solid fa-pen-to-square"></i>
                                Update Patient
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

        </div>
    </div>
<?php if ($selectedPatient): ?>
<script>
(function () {
    const run = function () {
        const target = document.querySelector('[data-edit-selected-card]');
        if (!target) {
            return;
        }

        const firstField = target.querySelector('input, select, textarea');

        const scrollToTarget = () => {
            if (typeof window.scrollAdminElementIntoView === 'function') {
                window.scrollAdminElementIntoView(target);
            } else {
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }

            if (firstField && typeof firstField.focus === 'function') {
                try {
                    firstField.focus({ preventScroll: true });
                } catch (error) {
                    firstField.focus();
                }
            }
        };

        scrollToTarget();

        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(() => {
                scrollToTarget();

                window.requestAnimationFrame(() => {
                    scrollToTarget();
                });
            });
        }

        window.setTimeout(scrollToTarget, 140);
        window.setTimeout(scrollToTarget, 280);
        window.setTimeout(scrollToTarget, 420);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', run, { once: true });
        return;
    }

    run();
})();
</script>
<?php endif; ?>
<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>

