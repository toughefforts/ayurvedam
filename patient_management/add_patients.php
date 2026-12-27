<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/upload_validation.php';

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
| Mailer
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../includes/mailer.php';

/*
|--------------------------------------------------------------------------
| Database Connection Resolver
|--------------------------------------------------------------------------
*/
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
| Flash Messages / Same Page Redirect
|--------------------------------------------------------------------------
*/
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

function pm_set_flash(string $type, string $message, string $scope = 'default'): void
{
    $_SESSION[pm_flash_storage_key($scope)] = [
        'type' => $type,
        'message' => $message,
    ];
}

function pm_get_flash(string $scope = 'default'): array
{
    $sessionKey = pm_flash_storage_key($scope);
    $flash = $_SESSION[$sessionKey] ?? [];
    unset($_SESSION[$sessionKey]);
    return is_array($flash) ? $flash : [];
}

function pm_redirect_same_page(): void
{
    $_SESSION['admin_panel_initial_section'] = 'patients';
    $_SESSION['admin_panel_initial_feature'] = 'add-patient';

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

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/
function pm_clean_string(?string $value): string
{
    return trim((string) $value);
}

function pm_old(string $key, string $default = ''): string
{
    return htmlspecialchars((string) ($_POST[$key] ?? $default), ENT_QUOTES, 'UTF-8');
}

function pm_validate_email(string $email): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

/*
|--------------------------------------------------------------------------
| Phone Normalization (+91)
|--------------------------------------------------------------------------
*/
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

function pm_is_valid_indian_phone(string $phone): bool
{
    return (bool) preg_match('/^\+91[6-9][0-9]{9}$/', $phone);
}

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

function pm_column_exists(mysqli $conn, string $tableName, string $columnName): bool
{
    static $cache = [];

    $cacheKey = $tableName;
    if (!isset($cache[$cacheKey])) {
        $cache[$cacheKey] = pm_get_table_columns($conn, $tableName);
    }

    return in_array($columnName, $cache[$cacheKey], true);
}

function pm_generate_next_ayur_id(mysqli $conn): string
{
    if (!pm_table_exists($conn, 'patients') || !pm_column_exists($conn, 'patients', 'ayur_id')) {
        return 'ayur1';
    }

    $sql = "SELECT COALESCE(MAX(CAST(SUBSTRING(LOWER(ayur_id), 5) AS UNSIGNED)), 0) + 1 AS next_id
            FROM patients
            WHERE LOWER(ayur_id) REGEXP '^ayur[0-9]+$'";

    $result = mysqli_query($conn, $sql);

    if ($result && $row = mysqli_fetch_assoc($result)) {
        $nextId = (int) ($row['next_id'] ?? 1);
        mysqli_free_result($result);
        return 'ayur' . max(1, $nextId);
    }

    if ($result) {
        mysqli_free_result($result);
    }

    return 'ayur1';
}

function pm_identity_upload_dir(): string
{
    return __DIR__ . '/../uploads/identity_proofs/';
}

function pm_upload_identity_file(array $file): array
{
    if (!isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [
            'success' => false,
            'message' => 'Identity file is required.',
            'filename' => '',
        ];
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return [
            'success' => false,
            'message' => 'File upload failed.',
            'filename' => '',
        ];
    }

    $allowedExtensions = ['jpg', 'jpeg', 'png', 'pdf', 'webp'];
    $originalName = (string) ($file['name'] ?? '');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!in_array($extension, $allowedExtensions, true)) {
        return [
            'success' => false,
            'message' => 'Only JPG, JPEG, PNG, PDF, and WEBP files are allowed.',
            'filename' => '',
        ];
    }

    if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return [
            'success' => false,
            'message' => 'File size must be less than 5MB.',
            'filename' => '',
        ];
    }

    $identityMimes = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'webp' => ['image/webp'],
        'pdf' => ['application/pdf', 'application/x-pdf'],
    ];
    if (!upload_matches_allowed_mime($file, $identityMimes, 5 * 1024 * 1024)) {
        return ['success' => false, 'message' => 'The uploaded identity file is not valid.', 'filename' => ''];
    }

    $uploadDir = pm_identity_upload_dir();

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return [
            'success' => false,
            'message' => 'Upload folder could not be created.',
            'filename' => '',
        ];
    }

    $newFilename = 'ID_' . bin2hex(random_bytes(16)) . '.' . $extension;
    $targetPath = $uploadDir . $newFilename;

    if (!move_uploaded_file((string) $file['tmp_name'], $targetPath)) {
        return [
            'success' => false,
            'message' => 'File could not be saved.',
            'filename' => '',
        ];
    }

    return [
        'success' => true,
        'message' => 'File uploaded successfully.',
        'filename' => $newFilename,
    ];
}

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

function pm_patient_exists(mysqli $conn, string $email, string $phone, string $identityNumber): array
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

    if (empty($conditions)) {
        return ['exists' => false, 'message' => ''];
    }

    $sql = "SELECT * FROM patients WHERE " . implode(' OR ', $conditions) . " LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return ['exists' => false, 'message' => ''];
    }

    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result && $row = mysqli_fetch_assoc($result)) {
        mysqli_stmt_close($stmt);

        if (isset($row['email']) && (string) $row['email'] === $email) {
            return ['exists' => true, 'message' => 'This email is already registered.'];
        }

        if (isset($row['phone']) && (string) $row['phone'] === $phone) {
            return ['exists' => true, 'message' => 'This phone number is already registered.'];
        }

        if (isset($row['identity_number']) && (string) $row['identity_number'] === $identityNumber) {
            return ['exists' => true, 'message' => 'This identity number is already registered.'];
        }
    }

    mysqli_stmt_close($stmt);
    return ['exists' => false, 'message' => ''];
}

function pm_build_insert_data(mysqli $conn, array $formData, string $uploadedIdentityFile, string $hashedPassword, string $ayurId): array
{
    $insertData = [];

    $columnMap = [
        'ayur_id'            => $ayurId,
        'name'               => $formData['name'],
        'nationality'        => $formData['nationality'],
        'gender'             => $formData['gender'],
        'dob'                => $formData['dob'],
        'phone'              => $formData['phone'],
        'email'              => $formData['email'],
        'address'            => $formData['address'],
        'city'               => $formData['city'],
        'state'              => $formData['state'],
        'pincode'            => $formData['pincode'],
        'blood_group'        => $formData['blood_group'],
        'marital_status'     => $formData['marital_status'],
        'occupation'         => $formData['occupation'],
        'emergency_contact'  => $formData['emergency_contact'],
        'identity_type'      => $formData['identity_type'],
        'identity_number'    => $formData['identity_number'],
        'identity_file'      => $uploadedIdentityFile,
        'password'           => $hashedPassword,
    ];

    foreach ($columnMap as $column => $value) {
        if (pm_column_exists($conn, 'patients', $column)) {
            $insertData[$column] = $value;
        }
    }

    if (pm_column_exists($conn, 'patients', 'approval_status')) {
        $insertData['approval_status'] = $formData['approval_status'];
    } elseif (pm_column_exists($conn, 'patients', 'status')) {
        $insertData['status'] = $formData['approval_status'];
    } elseif (pm_column_exists($conn, 'patients', 'is_approved')) {
        $insertData['is_approved'] = $formData['approval_status'] === 'approved' ? 1 : 0;
    }

    if (pm_column_exists($conn, 'patients', 'created_at')) {
        $insertData['created_at'] = date('Y-m-d H:i:s');
    }

    return $insertData;
}

function pm_insert_patient(mysqli $conn, array $insertData): bool
{
    if (empty($insertData)) {
        return false;
    }

    $columns = array_keys($insertData);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $columnSql = implode(', ', array_map(static fn($col) => "`" . str_replace('`', '``', $col) . "`", $columns));
    $sql = "INSERT INTO `patients` ({$columnSql}) VALUES ({$placeholders})";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return false;
    }

    $types = '';
    $values = [];

    foreach ($insertData as $value) {
        if (is_int($value)) {
            $types .= 'i';
        } else {
            $types .= 's';
        }
        $values[] = $value;
    }

    mysqli_stmt_bind_param($stmt, $types, ...$values);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $success;
}

/*
|--------------------------------------------------------------------------
| Send Credentials Email
|--------------------------------------------------------------------------
*/
function pm_send_credentials_email(string $patientName, string $toEmail, string $ayurId, string $plainPassword): array
{
    $safeName = htmlspecialchars($patientName, ENT_QUOTES, 'UTF-8');
    $safeAyurId = htmlspecialchars($ayurId, ENT_QUOTES, 'UTF-8');
    $safePassword = htmlspecialchars($plainPassword, ENT_QUOTES, 'UTF-8');
    $subject = 'Your Patient Login Details';
    $htmlBody = "
        <div style='font-family:Poppins,Arial,sans-serif;max-width:600px;margin:0 auto;padding:24px;background:#ffffff;border:1px solid #e5e7eb;border-radius:16px;'>
            <h2 style='margin-top:0;color:#2b2113;'>Welcome to Ayurvedam</h2>
            <p style='color:#4b5563;font-size:15px;'>Hello {$safeName},</p>
            <p style='color:#4b5563;font-size:15px;'>Your patient account has been created successfully. Your login details are below:</p>

            <div style='background:#f9fafb;border:1px solid #e5e7eb;border-radius:12px;padding:16px;margin:20px 0;'>
                <p style='margin:0 0 10px;font-size:15px;color:#111827;'><strong>Ayur ID:</strong> {$safeAyurId}</p>
                <p style='margin:0;font-size:15px;color:#111827;'><strong>Password:</strong> {$safePassword}</p>
            </div>

            <p style='color:#b91c1c;font-size:14px;'><strong>Important:</strong> Please change your password after first login.</p>

            <p style='margin-top:20px;color:#4b5563;font-size:14px;'>Regards,<br>Ayurvedam Team</p>
        </div>
    ";
    $plainBody = "Hello {$patientName},\n\nYour patient account has been created successfully.\nAyur ID: {$ayurId}\nPassword: {$plainPassword}\n\nPlease change your password after first login.\n\nRegards,\nAyurvedam Team";
    $sent = send_ayurvedam_mail($toEmail, $patientName, $subject, $htmlBody, $plainBody);

    return [
        'success' => $sent,
        'message' => $sent
            ? 'Credentials email sent successfully.'
            : 'Patient saved, but email could not be sent. Please verify PHPMailer SMTP values in .env.',
    ];
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';

$flash = pm_get_flash('add-patient');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$generatedAyurId = $hasDatabaseConnection ? pm_generate_next_ayur_id($conn) : 'ayur1';
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$panelAction = trim((string) ($_POST['panel_action'] ?? ''));
$isPatientFormSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    && ($panelAction === 'patient_add' || ($panelAction === '' && isset($_POST['identity_number'], $_POST['email'])));

if ($isPatientFormSubmission) {
    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!pm_table_exists($conn, 'patients')) {
        $errorMessage = 'Patients table is not available in the database.';
    } else {
        $normalizedPhone = pm_normalize_indian_phone(pm_clean_string($_POST['phone'] ?? ''));
        $normalizedEmergencyContact = pm_normalize_indian_phone(pm_clean_string($_POST['emergency_contact'] ?? ''));

        $formData = [
            'name'              => pm_clean_string($_POST['name'] ?? ''),
            'nationality'       => pm_clean_string($_POST['nationality'] ?? ''),
            'gender'            => pm_clean_string($_POST['gender'] ?? ''),
            'dob'               => pm_clean_string($_POST['dob'] ?? ''),
            'phone'             => $normalizedPhone,
            'email'             => pm_clean_string($_POST['email'] ?? ''),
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

        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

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
            $formData['email'] === '' ||
            $formData['address'] === '' ||
            $formData['city'] === '' ||
            $formData['state'] === '' ||
            $formData['pincode'] === '' ||
            $formData['blood_group'] === '' ||
            $formData['emergency_contact'] === '' ||
            $formData['identity_type'] === '' ||
            $formData['identity_number'] === '' ||
            $formData['occupation'] === '' ||
            $password === '' ||
            $confirmPassword === ''
        ) {
            $errorMessage = 'Please fill all required fields.';
        } elseif (!in_array($formData['gender'], $allowedGenders, true)) {
            $errorMessage = 'Invalid gender selected.';
        } elseif (!pm_validate_email($formData['email'])) {
            $errorMessage = 'Please enter a valid email address.';
        } elseif (!pm_is_valid_indian_phone($formData['phone'])) {
            $errorMessage = 'Please enter a valid Indian mobile number. It will be saved with +91.';
        } elseif (!pm_is_valid_indian_phone($formData['emergency_contact'])) {
            $errorMessage = 'Please enter a valid emergency contact number. It will be saved with +91.';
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
        } elseif (strlen($password) < 6) {
            $errorMessage = 'Password must be at least 6 characters.';
        } elseif ($password !== $confirmPassword) {
            $errorMessage = 'Password and confirm password do not match.';
        } elseif (!in_array($formData['approval_status'], $allowedApprovalStatus, true)) {
            $errorMessage = 'Invalid approval status selected.';
        } else {
            $existsCheck = pm_patient_exists(
                $conn,
                $formData['email'],
                $formData['phone'],
                $formData['identity_number']
            );

            if ($existsCheck['exists']) {
                $errorMessage = $existsCheck['message'];
            } else {
                $upload = pm_upload_identity_file($_FILES['identity_file'] ?? []);

                if (!$upload['success']) {
                    $errorMessage = $upload['message'];
                } else {
                    $ayurId = pm_generate_next_ayur_id($conn);
                    $plainPassword = $password;
                    $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                    $insertData = pm_build_insert_data(
                        $conn,
                        $formData,
                        $upload['filename'],
                        $hashedPassword,
                        $ayurId
                    );

                    if (empty($insertData)) {
                        pm_delete_uploaded_identity_file($upload['filename']);
                        $errorMessage = 'No matching database columns found in patients table.';
                    } else {
                        mysqli_begin_transaction($conn);

                        try {
                            $insertSuccess = pm_insert_patient($conn, $insertData);

                            if (!$insertSuccess) {
                                throw new RuntimeException('Insert failed.');
                            }

                            mysqli_commit($conn);

                            $mailResult = pm_send_credentials_email(
                                $formData['name'],
                                $formData['email'],
                                $ayurId,
                                $plainPassword
                            );

                            pm_set_flash(
                                'success',
                                $mailResult['success']
                                    ? "Patient saved successfully. Generated Ayur ID: {$ayurId}. Login credentials have been sent to the registered email."
                                    : "Patient saved successfully. Generated Ayur ID: {$ayurId}. But email could not be sent.",
                                'add-patient'
                            );
                            pm_redirect_same_page();
                        } catch (Throwable $e) {
                            mysqli_rollback($conn);
                            pm_delete_uploaded_identity_file($upload['filename']);
                            $errorMessage = 'Data could not be saved into the database. Please check your patients table columns.';
                        }
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        pm_set_flash('error', $errorMessage, 'add-patient');
        pm_redirect_same_page();
    }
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
    <title>Add Patient</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(function_exists('admin_url') ? admin_url('/assets/css/admin/patient_management.css') : '../assets/css/admin/patient_management.css', ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php endif; ?>
    <div class="add-patient-page">
        <div class="add-patient-container">
            <div class="page-header">
                <div>
                    <p class="kicker">Patient Management</p>
                    <h1>Add Patient</h1>
                    <p class="subtext">Fill all patient details and save them directly into the database.</p>
                </div>
                <div class="id-preview">
                    <span>Next Ayur ID</span>
                    <strong><?php echo htmlspecialchars($generatedAyurId, ENT_QUOTES, 'UTF-8'); ?></strong>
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

            <form class="patient-form" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data" novalidate autocomplete="off">
                <input type="hidden" name="panel_action" value="patient_add">
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="name">Full Name *</label>
                        <input type="text" id="name" name="name" value="<?php echo pm_old('name'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="nationality">Nationality *</label>
                        <input type="text" id="nationality" name="nationality" value="<?php echo pm_old('nationality', 'Indian'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="gender">Gender *</label>
                        <select id="gender" name="gender" required>
                            <option value="">Select Gender</option>
                            <?php foreach (['Male', 'Female', 'Other'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (pm_old('gender') === $option) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="dob">Date of Birth *</label>
                        <input type="date" id="dob" name="dob" value="<?php echo pm_old('dob'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone *</label>
                        <input type="text" id="phone" name="phone" value="<?php echo pm_old('phone'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" value="<?php echo pm_old('email'); ?>" required>
                    </div>

                    <div class="form-group full-width">
                        <label for="address">Address *</label>
                        <textarea id="address" name="address" rows="4" required><?php echo pm_old('address'); ?></textarea>
                    </div>

                    <div class="form-group">
                        <label for="city">City *</label>
                        <input type="text" id="city" name="city" value="<?php echo pm_old('city'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="state">State *</label>
                        <input type="text" id="state" name="state" value="<?php echo pm_old('state'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="pincode">Pincode *</label>
                        <input type="text" id="pincode" name="pincode" value="<?php echo pm_old('pincode'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="blood_group">Blood Group *</label>
                        <select id="blood_group" name="blood_group" required>
                            <option value="">Select Blood Group</option>
                            <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Not Known'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (pm_old('blood_group') === $option) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="marital_status">Marital Status</label>
                        <select id="marital_status" name="marital_status">
                            <option value="">Select Marital Status</option>
                            <?php foreach (['Single', 'Married', 'Divorced', 'Widowed'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (pm_old('marital_status') === $option) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="occupation">Occupation *</label>
                        <select id="occupation" name="occupation" required>
                            <option value="">Select Occupation</option>
                            <?php foreach (['Student', 'Private Job', 'Government Job', 'Business', 'Self Employed', 'Other'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (pm_old('occupation') === $option) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="emergency_contact">Emergency Contact *</label>
                        <input type="text" id="emergency_contact" name="emergency_contact" value="<?php echo pm_old('emergency_contact'); ?>" placeholder="9876543210" required>
                    </div>

                    <div class="form-group">
                        <label for="identity_type">Identity Type *</label>
                        <select id="identity_type" name="identity_type" required>
                            <option value="">Select Identity Type</option>
                            <?php foreach (['Aadhaar', 'PAN Card', 'Voter ID', 'Driving License', 'Passport'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (pm_old('identity_type') === $option) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="identity_number">Identity Number *</label>
                        <input type="text" id="identity_number" name="identity_number" value="<?php echo pm_old('identity_number'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="identity_file">Identity File *</label>
                        <input type="file" id="identity_file" name="identity_file" accept=".jpg,.jpeg,.png,.pdf,.webp" required>
                    </div>

                    <div class="form-group">
                        <label for="approval_status">Approval Status *</label>
                        <select id="approval_status" name="approval_status" required>
                            <?php foreach (['approved', 'pending', 'rejected'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (pm_old('approval_status', 'pending') === $option) ? 'selected' : ''; ?>>
                                    <?php echo ucfirst($option); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" value="" required autocomplete="new-password">
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm Password *</label>
                        <input type="password" id="confirm_password" name="confirm_password" value="" required autocomplete="new-password">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="reset" class="btn btn-light">Reset</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-floppy-disk"></i>
                        Save Patient
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
