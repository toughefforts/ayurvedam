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
require_once __DIR__ . '/../includes/upload_validation.php';

/*
|--------------------------------------------------------------------------
| Database Connection Resolver
|--------------------------------------------------------------------------
*/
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

/*
|--------------------------------------------------------------------------
| Flash Messages / Same Page Redirect
|--------------------------------------------------------------------------
*/
function dm_flash_storage_key(string $scope = 'default'): string
{
    $scope = strtolower(trim($scope));
    if ($scope === '' || $scope === 'default') {
        return 'dm_flash';
    }

    $scope = preg_replace('/[^a-z0-9_-]+/', '_', $scope) ?? 'default';
    $scope = trim($scope, '_');

    return $scope === '' ? 'dm_flash' : 'dm_flash_' . $scope;
}

function dm_set_flash(string $type, string $message, string $scope = 'default'): void
{
    $_SESSION[dm_flash_storage_key($scope)] = [
        'type' => $type,
        'message' => $message,
    ];
}

function dm_get_flash(string $scope = 'default'): array
{
    $sessionKey = dm_flash_storage_key($scope);
    $flash = $_SESSION[$sessionKey] ?? [];
    unset($_SESSION[$sessionKey]);
    return is_array($flash) ? $flash : [];
}

if (!function_exists('dm_build_panel_target')) {
    function dm_build_panel_target(): string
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

function dm_redirect_same_page(): void
{
    $_SESSION['admin_panel_initial_section'] = 'doctors';
    $_SESSION['admin_panel_initial_feature'] = 'add-doctor';

    $target = dm_build_panel_target();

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
function dm_clean_string(?string $value): string
{
    return trim((string) $value);
}

function dm_old(string $key, string $default = ''): string
{
    return htmlspecialchars((string) ($_POST[$key] ?? $default), ENT_QUOTES, 'UTF-8');
}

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

function dm_column_exists(mysqli $conn, string $tableName, string $columnName): bool
{
    static $cache = [];

    $cacheKey = $tableName;
    if (!isset($cache[$cacheKey])) {
        $cache[$cacheKey] = dm_get_table_columns($conn, $tableName);
    }

    return in_array($columnName, $cache[$cacheKey], true);
}

function dm_upload_dir(): string
{
    return __DIR__ . '/../uploads/doctors/';
}

function dm_upload_doctor_image(array $file): array
{
    if (!isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
        return [
            'success' => true,
            'message' => 'No image uploaded.',
            'filename' => '',
        ];
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        return [
            'success' => false,
            'message' => 'Doctor image upload failed.',
            'filename' => '',
        ];
    }

    $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
    $originalName = (string) ($file['name'] ?? '');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

    if (!in_array($extension, $allowedExtensions, true)) {
        return [
            'success' => false,
            'message' => 'Only JPG, JPEG, PNG, and WEBP images are allowed.',
            'filename' => '',
        ];
    }

    if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return [
            'success' => false,
            'message' => 'Image size must be less than 5MB.',
            'filename' => '',
        ];
    }

    $imageMimes = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
        'png' => ['image/png'], 'webp' => ['image/webp'],
    ];
    if (!upload_matches_allowed_mime($file, $imageMimes, 5 * 1024 * 1024)) {
        return ['success' => false, 'message' => 'The uploaded file is not a valid doctor image.', 'filename' => ''];
    }

    $uploadDir = dm_upload_dir();

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        return [
            'success' => false,
            'message' => 'Doctor upload folder could not be created.',
            'filename' => '',
        ];
    }

    $newFilename = 'doctor_' . bin2hex(random_bytes(16)) . '.' . $extension;
    $targetPath = $uploadDir . $newFilename;

    if (!move_uploaded_file((string) $file['tmp_name'], $targetPath)) {
        return [
            'success' => false,
            'message' => 'Doctor image could not be saved.',
            'filename' => '',
        ];
    }

    return [
        'success' => true,
        'message' => 'Doctor image uploaded successfully.',
        'filename' => 'uploads/doctors/' . $newFilename,
    ];
}

function dm_delete_uploaded_image(string $filename): void
{
    $filename = trim($filename);

    if ($filename === '') {
        return;
    }

    $normalized = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $filename);
    $absolutePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . $normalized;

    if (is_file($absolutePath)) {
        @unlink($absolutePath);
        return;
    }

    $fallbackPath = dm_upload_dir() . basename($filename);
    if (is_file($fallbackPath)) {
        @unlink($fallbackPath);
    }
}

function dm_doctor_exists(mysqli $conn, string $name, string $qualification, string $specialty, string $department): bool
{
    $conditions = [];
    $params = [];
    $types = '';

    if (dm_column_exists($conn, 'doctors', 'name')) {
        $conditions[] = 'name = ?';
        $params[] = $name;
        $types .= 's';
    }

    if (dm_column_exists($conn, 'doctors', 'qualification')) {
        $conditions[] = 'qualification = ?';
        $params[] = $qualification;
        $types .= 's';
    }

    if (dm_column_exists($conn, 'doctors', 'specialty')) {
        $conditions[] = 'specialty = ?';
        $params[] = $specialty;
        $types .= 's';
    }

    if (dm_column_exists($conn, 'doctors', 'department')) {
        $conditions[] = 'department = ?';
        $params[] = $department;
        $types .= 's';
    }

    if (count($conditions) < 4) {
        return false;
    }

    $sql = "SELECT id FROM doctors WHERE name = ? AND qualification = ? AND specialty = ? AND department = ? LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return false;
    }

    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $exists = $result && mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);

    return (bool) $exists;
}

function dm_build_insert_data(mysqli $conn, array $formData, string $uploadedImagePath): array
{
    $insertData = [];

    $columnMap = [
        'name'          => $formData['name'],
        'qualification' => $formData['qualification'],
        'specialty'     => $formData['specialty'],
        'experience'    => $formData['experience'],
        'availability'  => $formData['availability'],
        'department'    => $formData['department'],
        'image_path'    => $uploadedImagePath,
        'status'        => $formData['status'],
    ];

    foreach ($columnMap as $column => $value) {
        if (dm_column_exists($conn, 'doctors', $column)) {
            $insertData[$column] = $value;
        }
    }

    if (dm_column_exists($conn, 'doctors', 'created_at')) {
        $insertData['created_at'] = date('Y-m-d H:i:s');
    }

    return $insertData;
}

function dm_insert_doctor(mysqli $conn, array $insertData): bool
{
    if (empty($insertData)) {
        return false;
    }

    $columns = array_keys($insertData);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $columnSql = implode(', ', array_map(static fn($col) => "`" . str_replace('`', '``', $col) . "`", $columns));
    $sql = "INSERT INTO `doctors` ({$columnSql}) VALUES ({$placeholders})";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return false;
    }

    $types = '';
    $values = [];

    foreach ($insertData as $value) {
        $types .= 's';
        $values[] = (string) $value;
    }

    mysqli_stmt_bind_param($stmt, $types, ...$values);
    $success = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    return $success;
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';

$flash = dm_get_flash('add-doctor');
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
$isDoctorFormSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    && ($panelAction === 'doctor_add' || ($panelAction === '' && isset($_POST['name'], $_POST['specialty'])));

if ($isDoctorFormSubmission) {
    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!dm_table_exists($conn, 'doctors')) {
        $errorMessage = 'Doctors table is not available in the database.';
    } else {
        $formData = [
            'name'          => dm_clean_string($_POST['name'] ?? ''),
            'qualification' => dm_clean_string($_POST['qualification'] ?? ''),
            'specialty'     => dm_clean_string($_POST['specialty'] ?? ''),
            'experience'    => dm_clean_string($_POST['experience'] ?? ''),
            'availability'  => dm_clean_string($_POST['availability'] ?? ''),
            'department'    => dm_clean_string($_POST['department'] ?? ''),
            'status'        => strtolower(dm_clean_string($_POST['status'] ?? 'active')),
        ];

        $allowedStatus = ['active', 'inactive'];

        if (
            $formData['name'] === '' ||
            $formData['qualification'] === '' ||
            $formData['specialty'] === '' ||
            $formData['experience'] === '' ||
            $formData['availability'] === '' ||
            $formData['department'] === ''
        ) {
            $errorMessage = 'Please fill all required fields.';
        } elseif (!in_array($formData['status'], $allowedStatus, true)) {
            $errorMessage = 'Invalid doctor status selected.';
        } elseif (dm_doctor_exists(
            $conn,
            $formData['name'],
            $formData['qualification'],
            $formData['specialty'],
            $formData['department']
        )) {
            $errorMessage = 'This doctor already exists in the database.';
        } else {
            $upload = dm_upload_doctor_image($_FILES['image_path'] ?? []);

            if (!$upload['success']) {
                $errorMessage = $upload['message'];
            } else {
                $insertData = dm_build_insert_data($conn, $formData, $upload['filename']);

                if (empty($insertData)) {
                    if ($upload['filename'] !== '') {
                        dm_delete_uploaded_image($upload['filename']);
                    }
                    $errorMessage = 'No matching database columns found in doctors table.';
                } else {
                    mysqli_begin_transaction($conn);

                    try {
                        $insertSuccess = dm_insert_doctor($conn, $insertData);

                        if (!$insertSuccess) {
                            throw new RuntimeException('Insert failed.');
                        }

                        mysqli_commit($conn);
                        dm_set_flash('success', 'Doctor added successfully.', 'add-doctor');
                        dm_redirect_same_page();
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);

                        if ($upload['filename'] !== '') {
                            dm_delete_uploaded_image($upload['filename']);
                        }

                        $errorMessage = 'Doctor data could not be saved into the database.';
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        dm_set_flash('error', $errorMessage, 'add-doctor');
        dm_redirect_same_page();
    }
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
    <title>Add Doctor</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(function_exists('admin_url') ? admin_url('/assets/css/admin/doctor_management.css') : '../assets/css/admin/doctor_management.css', ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php endif; ?>
    <div class="add-doctor-page doctor-module-page">
        <div class="add-doctor-container doctor-module-container">
            <div class="page-header">
                <div>
                    <p class="kicker">Doctor Management</p>
                    <h1>Add Doctor</h1>
                    <p class="subtext">Fill all doctor details and save them directly into the database.</p>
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

            <form class="doctor-form" action="<?php echo htmlspecialchars(dm_build_panel_target(), ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data" novalidate autocomplete="off">
                <input type="hidden" name="panel_action" value="doctor_add">
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="name">Doctor Name *</label>
                        <input type="text" id="name" name="name" value="<?php echo dm_old('name'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="qualification">Qualification *</label>
                        <input type="text" id="qualification" name="qualification" value="<?php echo dm_old('qualification'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="specialty">Specialty *</label>
                        <input type="text" id="specialty" name="specialty" value="<?php echo dm_old('specialty'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="experience">Experience *</label>
                        <input type="text" id="experience" name="experience" value="<?php echo dm_old('experience'); ?>" placeholder="e.g. 5 years" required>
                    </div>

                    <div class="form-group">
                        <label for="availability">Availability *</label>
                        <input type="text" id="availability" name="availability" value="<?php echo dm_old('availability'); ?>" placeholder="e.g. Mon-Fri" required>
                    </div>

                    <div class="form-group">
                        <label for="department">Department *</label>
                        <input type="text" id="department" name="department" value="<?php echo dm_old('department'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="status">Status *</label>
                        <select id="status" name="status" required>
                            <?php foreach (['active', 'inactive'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (dm_old('status', 'active') === $option) ? 'selected' : ''; ?>>
                                    <?php echo ucfirst($option); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="image_path">Doctor Image</label>
                        <input type="file" id="image_path" name="image_path" accept=".jpg,.jpeg,.png,.webp">
                        <small>Allowed: JPG, JPEG, PNG, WEBP. Max 5MB.</small>
                    </div>
                </div>

                <div class="form-actions">
                    <button type="reset" class="btn btn-light">Reset</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-user-plus"></i>
                        Save Doctor
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
