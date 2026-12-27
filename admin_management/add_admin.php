<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$adminModuleCssHref = '';
$sharedModuleCssHref = '';

if (function_exists('admin_url')) {
    $adminModuleCssHref = admin_url('/assets/css/admin/admin_management.css');
    $sharedModuleCssHref = admin_url('/assets/css/patient_management/patient_module.css');
} else {
    $adminModuleCssHref = $isEmbeddedView
        ? 'assets/css/admin/admin_management.css'
        : '../assets/css/admin/admin_management.css';
    $sharedModuleCssHref = $isEmbeddedView
        ? 'assets/css/patient_management/patient_module.css'
        : '../assets/css/patient_management/patient_module.css';
}

/*
|--------------------------------------------------------------------------
| Database Connection
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../config/db.php';

/*
|--------------------------------------------------------------------------
| Database Connection Resolver
|--------------------------------------------------------------------------
*/
if (!function_exists('am_global_connection')) {
    function am_global_connection(): ?mysqli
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
    $globalConn = am_global_connection();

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
function am_flash_storage_key(string $scope = 'default'): string
{
    $scope = strtolower(trim($scope));

    if ($scope === '' || $scope === 'default') {
        return 'am_flash';
    }

    $scope = preg_replace('/[^a-z0-9_-]+/', '_', $scope) ?? 'default';
    $scope = trim($scope, '_');

    return $scope === '' ? 'am_flash' : 'am_flash_' . $scope;
}

function am_set_flash(string $type, string $message, string $scope = 'default'): void
{
    $_SESSION[am_flash_storage_key($scope)] = [
        'type' => $type,
        'message' => $message,
    ];
}

function am_get_flash(string $scope = 'default'): array
{
    $sessionKey = am_flash_storage_key($scope);
    $flash = $_SESSION[$sessionKey] ?? [];
    unset($_SESSION[$sessionKey]);

    return is_array($flash) ? $flash : [];
}

function am_redirect_same_page(): void
{
    $_SESSION['admin_panel_initial_section'] = 'team-access';
    $_SESSION['admin_panel_initial_feature'] = 'add-admin';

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
function am_clean_string(?string $value): string
{
    return trim((string) $value);
}

function am_old(string $key, string $default = ''): string
{
    return htmlspecialchars((string) ($_POST[$key] ?? $default), ENT_QUOTES, 'UTF-8');
}

function am_validate_email(string $email): bool
{
    return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
}

function am_normalize_indian_phone(string $phone): string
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

function am_is_valid_indian_phone(string $phone): bool
{
    return (bool) preg_match('/^\+91[6-9][0-9]{9}$/', $phone);
}

function am_table_exists(mysqli $conn, string $tableName): bool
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

function am_get_table_columns(mysqli $conn, string $tableName): array
{
    $columns = [];

    if (!am_table_exists($conn, $tableName)) {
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

function am_column_exists(mysqli $conn, string $tableName, string $columnName): bool
{
    static $cache = [];

    $cacheKey = $tableName;

    if (!isset($cache[$cacheKey])) {
        $cache[$cacheKey] = am_get_table_columns($conn, $tableName);
    }

    return in_array($columnName, $cache[$cacheKey], true);
}

function am_admin_exists(mysqli $conn, string $username, string $email): array
{
    $conditions = [];
    $params = [];
    $types = '';

    if (am_column_exists($conn, 'admin_users', 'username')) {
        $conditions[] = 'username = ?';
        $params[] = $username;
        $types .= 's';
    }

    if (am_column_exists($conn, 'admin_users', 'email')) {
        $conditions[] = 'email = ?';
        $params[] = $email;
        $types .= 's';
    }

    if (empty($conditions)) {
        return ['exists' => false, 'message' => ''];
    }

    $sql = "SELECT * FROM admin_users WHERE " . implode(' OR ', $conditions) . " LIMIT 1";
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return ['exists' => false, 'message' => ''];
    }

    mysqli_stmt_bind_param($stmt, $types, ...$params);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result && $row = mysqli_fetch_assoc($result)) {
        mysqli_stmt_close($stmt);

        if (isset($row['username']) && (string) $row['username'] === $username) {
            return ['exists' => true, 'message' => 'This username is already registered.'];
        }

        if (isset($row['email']) && (string) $row['email'] === $email) {
            return ['exists' => true, 'message' => 'This email is already registered.'];
        }
    }

    mysqli_stmt_close($stmt);
    return ['exists' => false, 'message' => ''];
}

function am_build_insert_data(mysqli $conn, array $formData, string $hashedPassword): array
{
    $insertData = [];

    $columnMap = [
        'username'      => $formData['username'],
        'name'          => $formData['name'],
        'email'         => $formData['email'],
        'phone'         => $formData['phone'] !== '' ? $formData['phone'] : null,
        'password'      => $hashedPassword,
        'role'          => $formData['role'],
        'is_active'     => $formData['is_active'],
    ];

    foreach ($columnMap as $column => $value) {
        if (am_column_exists($conn, 'admin_users', $column)) {
            $insertData[$column] = $value;
        }
    }

    if (am_column_exists($conn, 'admin_users', 'created_at') && !isset($insertData['created_at'])) {
        // let database default handle it
    }

    if (am_column_exists($conn, 'admin_users', 'updated_at') && !isset($insertData['updated_at'])) {
        // let database default handle it
    }

    if (am_column_exists($conn, 'admin_users', 'last_login_at') && !isset($insertData['last_login_at'])) {
        // keep null/default
    }

    return $insertData;
}

function am_insert_admin(mysqli $conn, array $insertData): bool
{
    if (empty($insertData)) {
        return false;
    }

    $columns = array_keys($insertData);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $columnSql = implode(', ', array_map(static fn($col) => "`" . str_replace('`', '``', $col) . "`", $columns));
    $sql = "INSERT INTO `admin_users` ({$columnSql}) VALUES ({$placeholders})";

    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return false;
    }

    $types = '';
    $values = [];

    foreach ($insertData as $value) {
        if (is_int($value)) {
            $types .= 'i';
        } elseif ($value === null) {
            $types .= 's';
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
| Main Logic
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';

$flash = am_get_flash('add-admin');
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
$isAdminFormSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    && ($panelAction === 'admin_add' || ($panelAction === '' && isset($_POST['username'], $_POST['email'])));

if ($isAdminFormSubmission) {
    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!am_table_exists($conn, 'admin_users')) {
        $errorMessage = 'admin_users table is not available in the database.';
    } else {
        $normalizedPhone = am_normalize_indian_phone(am_clean_string($_POST['phone'] ?? ''));

        $formData = [
            'username'  => am_clean_string($_POST['username'] ?? ''),
            'name'      => am_clean_string($_POST['name'] ?? ''),
            'email'     => am_clean_string($_POST['email'] ?? ''),
            'phone'     => $normalizedPhone,
            'role'      => am_clean_string($_POST['role'] ?? 'super_admin'),
            'is_active' => (int) ($_POST['is_active'] ?? 1),
        ];

        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        $allowedRoles = ['super_admin', 'admin', 'manager', 'editor', 'staff'];
        $allowedStatus = [0, 1];

        if (
            $formData['username'] === '' ||
            $formData['name'] === '' ||
            $formData['email'] === '' ||
            $password === '' ||
            $confirmPassword === ''
        ) {
            $errorMessage = 'Please fill all required fields.';
        } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,80}$/', $formData['username'])) {
            $errorMessage = 'Username must be 3 to 80 characters and may contain letters, numbers, dot, underscore, and hyphen only.';
        } elseif (!am_validate_email($formData['email'])) {
            $errorMessage = 'Please enter a valid email address.';
        } elseif ($formData['phone'] !== '' && !am_is_valid_indian_phone($formData['phone'])) {
            $errorMessage = 'Please enter a valid Indian mobile number. It will be saved with +91.';
        } elseif (!in_array($formData['role'], $allowedRoles, true)) {
            $errorMessage = 'Invalid role selected.';
        } elseif (!in_array($formData['is_active'], $allowedStatus, true)) {
            $errorMessage = 'Invalid status selected.';
        } elseif (strlen($password) < 6) {
            $errorMessage = 'Password must be at least 6 characters.';
        } elseif ($password !== $confirmPassword) {
            $errorMessage = 'Password and confirm password do not match.';
        } else {
            $existsCheck = am_admin_exists(
                $conn,
                $formData['username'],
                $formData['email']
            );

            if ($existsCheck['exists']) {
                $errorMessage = $existsCheck['message'];
            } else {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $insertData = am_build_insert_data($conn, $formData, $hashedPassword);

                if (empty($insertData)) {
                    $errorMessage = 'No matching database columns found in admin_users table.';
                } else {
                    mysqli_begin_transaction($conn);

                    try {
                        $insertSuccess = am_insert_admin($conn, $insertData);

                        if (!$insertSuccess) {
                            throw new RuntimeException('Insert failed.');
                        }

                        mysqli_commit($conn);

                        am_set_flash(
                            'success',
                            "Admin added successfully. Username: {$formData['username']}",
                            'add-admin'
                        );
                        am_redirect_same_page();
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);
                        $errorMessage = 'Data could not be saved into the database. Please check your admin_users table columns.';
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        am_set_flash('error', $errorMessage, 'add-admin');
        am_redirect_same_page();
    }
}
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
    <title>Add Admin</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($sharedModuleCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($adminModuleCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
</head>
<body>
<?php endif; ?>
    <div class="add-admin-page">
        <div class="add-admin-container">
            <div class="page-header">
                <div>
                    <p class="kicker">Admin Management</p>
                    <h1>Add Admin</h1>
                    <p class="subtext">Fill admin details and save them directly into the database.</p>
                </div>
                <div class="id-preview">
                    <span>Table</span>
                    <strong>admin_users</strong>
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

            <form class="admin-form" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" method="POST" novalidate autocomplete="off">
                <input type="hidden" name="panel_action" value="admin_add">
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-group">
                        <label for="username">Username *</label>
                        <input type="text" id="username" name="username" value="<?php echo am_old('username'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="name">Full Name *</label>
                        <input type="text" id="name" name="name" value="<?php echo am_old('name'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" value="<?php echo am_old('email'); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="phone">Phone</label>
                        <input type="text" id="phone" name="phone" value="<?php echo am_old('phone'); ?>" placeholder="9876543210">
                    </div>

                    <div class="form-group">
                        <label for="role">Role *</label>
                        <select id="role" name="role" required>
                            <?php foreach (['super_admin', 'admin', 'manager', 'editor', 'staff'] as $option): ?>
                                <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo (am_old('role', 'super_admin') === $option) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $option)), ENT_QUOTES, 'UTF-8'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="is_active">Status *</label>
                        <select id="is_active" name="is_active" required>
                            <option value="1" <?php echo (am_old('is_active', '1') === '1') ? 'selected' : ''; ?>>Active</option>
                            <option value="0" <?php echo (am_old('is_active') === '0') ? 'selected' : ''; ?>>Inactive</option>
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
                        Save Admin
                    </button>
                </div>
            </form>
        </div>
    </div>
<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
