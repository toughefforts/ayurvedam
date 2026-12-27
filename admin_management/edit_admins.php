<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$editAdminsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $editAdminsCssHref = admin_url('/assets/css/admin/admin_management.css');
} else {
    $editAdminsCssHref = $isEmbeddedView
        ? 'assets/css/admin/admin_management.css'
        : '../assets/css/admin/admin_management.css';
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
| Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('am_clean_string')) {
    function am_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('am_escape')) {
    function am_escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('am_validate_email')) {
    function am_validate_email(string $email): bool
    {
        return (bool) filter_var($email, FILTER_VALIDATE_EMAIL);
    }
}

if (!function_exists('am_flash_storage_key')) {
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
}

if (!function_exists('am_set_flash')) {
    function am_set_flash(string $type, string $message, string $scope = 'default'): void
    {
        $_SESSION[am_flash_storage_key($scope)] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('am_get_flash')) {
    function am_get_flash(string $scope = 'default'): array
    {
        $sessionKey = am_flash_storage_key($scope);
        $flash = $_SESSION[$sessionKey] ?? [];
        unset($_SESSION[$sessionKey]);
        return is_array($flash) ? $flash : [];
    }
}

if (!function_exists('am_table_exists')) {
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
}

if (!function_exists('am_get_table_columns')) {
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
}

if (!function_exists('am_column_exists')) {
    function am_column_exists(mysqli $conn, string $tableName, string $columnName): bool
    {
        static $cache = [];
        $cacheKey = $tableName;

        if (!isset($cache[$cacheKey])) {
            $cache[$cacheKey] = am_get_table_columns($conn, $tableName);
        }

        return in_array($columnName, $cache[$cacheKey], true);
    }
}

if (!function_exists('am_normalize_indian_phone')) {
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
}

if (!function_exists('am_is_valid_indian_phone')) {
    function am_is_valid_indian_phone(string $phone): bool
    {
        return (bool) preg_match('/^\+91[6-9][0-9]{9}$/', $phone);
    }
}

if (!function_exists('am_get_admin_primary_key')) {
    function am_get_admin_primary_key(mysqli $conn): string
    {
        if (am_column_exists($conn, 'admin_users', 'id')) {
            return 'id';
        }

        return 'id';
    }
}

if (!function_exists('am_build_panel_target')) {
    function am_build_panel_target(): string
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

if (!function_exists('am_edit_selected_admin_session_key')) {
    function am_edit_selected_admin_session_key(): string
    {
        return 'admin_panel_selected_edit_admin_id';
    }
}

if (!function_exists('am_store_edit_selected_admin_id')) {
    function am_store_edit_selected_admin_id(string $adminId): void
    {
        $adminId = trim($adminId);

        if ($adminId === '') {
            unset($_SESSION[am_edit_selected_admin_session_key()]);
            return;
        }

        $_SESSION[am_edit_selected_admin_session_key()] = $adminId;
    }
}

if (!function_exists('am_current_edit_selected_admin_id')) {
    function am_current_edit_selected_admin_id(): string
    {
        $adminId = trim((string) ($_SESSION[am_edit_selected_admin_session_key()] ?? ''));
        unset($_SESSION[am_edit_selected_admin_session_key()]);
        return $adminId;
    }
}

if (!function_exists('am_clear_edit_selected_admin_id')) {
    function am_clear_edit_selected_admin_id(): void
    {
        unset($_SESSION[am_edit_selected_admin_session_key()]);
    }
}

if (!function_exists('am_redirect_self')) {
    function am_redirect_self(string $selectedAdminId = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'team-access';
        $_SESSION['admin_panel_initial_feature'] = 'edit-admin';

        if ($selectedAdminId !== '') {
            am_store_edit_selected_admin_id($selectedAdminId);
        } else {
            am_clear_edit_selected_admin_id();
        }

        $target = am_build_panel_target();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('am_find_admin_by_id')) {
    function am_find_admin_by_id(mysqli $conn, string $primaryKeyColumn, mixed $id): ?array
    {
        if (!am_table_exists($conn, 'admin_users')) {
            return null;
        }

        $safePrimaryKey = str_replace('`', '``', $primaryKeyColumn);
        $sql = "SELECT * FROM `admin_users` WHERE `{$safePrimaryKey}` = ? LIMIT 1";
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

        $admin = null;
        if ($result && $row = mysqli_fetch_assoc($result)) {
            $admin = $row;
        }

        mysqli_stmt_close($stmt);
        return $admin;
    }
}

if (!function_exists('am_admin_exists_for_other')) {
    function am_admin_exists_for_other(mysqli $conn, string $username, string $email, string $primaryKeyColumn, mixed $currentPrimaryKeyValue): array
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

        if (empty($conditions) || $primaryKeyColumn === '') {
            return ['exists' => false, 'message' => ''];
        }

        $safePrimary = str_replace('`', '``', $primaryKeyColumn);
        $sql = "SELECT * FROM `admin_users` WHERE (" . implode(' OR ', $conditions) . ") AND `{$safePrimary}` != ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return ['exists' => false, 'message' => ''];
        }

        if (is_int($currentPrimaryKeyValue) || ctype_digit((string) $currentPrimaryKeyValue)) {
            $types .= 'i';
            $params[] = (int) $currentPrimaryKeyValue;
        } else {
            $types .= 's';
            $params[] = (string) $currentPrimaryKeyValue;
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
}

if (!function_exists('am_build_update_data')) {
    function am_build_update_data(mysqli $conn, array $formData, ?string $hashedPassword = null): array
    {
        $updateData = [];

        $columnMap = [
            'username'  => $formData['username'],
            'name'      => $formData['name'],
            'email'     => $formData['email'],
            'phone'     => $formData['phone'],
            'role'      => $formData['role'],
            'is_active' => $formData['is_active'],
        ];

        foreach ($columnMap as $column => $value) {
            if (am_column_exists($conn, 'admin_users', $column)) {
                $updateData[$column] = $value;
            }
        }

        if ($hashedPassword !== null && am_column_exists($conn, 'admin_users', 'password')) {
            $updateData['password'] = $hashedPassword;
        }

        if (am_column_exists($conn, 'admin_users', 'updated_at')) {
            $updateData['updated_at'] = date('Y-m-d H:i:s');
        }

        return $updateData;
    }
}

if (!function_exists('am_update_admin')) {
    function am_update_admin(mysqli $conn, string $primaryKeyColumn, mixed $primaryKeyValue, array $updateData): bool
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
        $sql = "UPDATE `admin_users` SET " . implode(', ', $setParts) . " WHERE `{$safePrimary}` = ? LIMIT 1";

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

if (!function_exists('am_get_all_admins')) {
    function am_get_all_admins(mysqli $conn): array
    {
        if (!am_table_exists($conn, 'admin_users')) {
            return [];
        }

        $orderBy = am_column_exists($conn, 'admin_users', 'id') ? '`id`' : '1 DESC';
        $sql = "SELECT * FROM `admin_users` ORDER BY {$orderBy}";
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            return [];
        }

        $admins = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $admins[] = $row;
        }

        mysqli_free_result($result);
        return $admins;
    }
}

if (!function_exists('am_format_status_label')) {
    function am_format_status_label(array $admin): string
    {
        return ((string) ($admin['is_active'] ?? '0') === '1') ? 'active' : 'inactive';
    }
}

/*
|--------------------------------------------------------------------------
| Handle Select / Cancel Actions
|--------------------------------------------------------------------------
*/
$postedPanelAction = trim((string) ($_POST['panel_action'] ?? ''));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'admin_edit_select') {
    $selectedId = am_clean_string($_POST['admin_id'] ?? '');
    am_redirect_self($selectedId);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'admin_edit_clear') {
    am_redirect_self('');
}

/*
|--------------------------------------------------------------------------
| Page State
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

$flash = am_get_flash('edit-admin');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$adminTableExists = $hasDatabaseConnection && am_table_exists($conn, 'admin_users');
$primaryKeyColumn = $adminTableExists ? am_get_admin_primary_key($conn) : 'id';

$postedEditId = am_clean_string($_POST['id'] ?? '');
$sessionEditId = am_current_edit_selected_admin_id();
$queryEditId = am_clean_string($_GET['id'] ?? '');
$editId = '';

if ($postedEditId !== '') {
    $editId = $postedEditId;
} elseif ($sessionEditId !== '') {
    $editId = $sessionEditId;
} elseif ($queryEditId !== '') {
    $editId = $queryEditId;
}

$selectedAdmin = null;

if ($adminTableExists && $editId !== '') {
    $selectedAdmin = am_find_admin_by_id($conn, $primaryKeyColumn, $editId);
    if (!$selectedAdmin) {
        am_clear_edit_selected_admin_id();
        $errorMessage = 'Selected admin not found.';
    }
}

/*
|--------------------------------------------------------------------------
| Handle Update
|--------------------------------------------------------------------------
*/
$isAdminFormSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    && ($postedPanelAction === 'admin_edit');

if ($isAdminFormSubmission && $adminTableExists && $editId !== '' && $selectedAdmin) {
    $normalizedPhone = am_normalize_indian_phone(am_clean_string($_POST['phone'] ?? ''));

    $formData = [
        'username'  => am_clean_string($_POST['username'] ?? ''),
        'name'      => am_clean_string($_POST['name'] ?? ''),
        'email'     => am_clean_string($_POST['email'] ?? ''),
        'phone'     => $normalizedPhone,
        'role'      => am_clean_string($_POST['role'] ?? ''),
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
        $formData['role'] === ''
    ) {
        $errorMessage = 'Please fill all required fields.';
    } elseif (!preg_match('/^[a-zA-Z0-9._-]{3,80}$/', $formData['username'])) {
        $errorMessage = 'Username must be 3 to 80 characters and may contain letters, numbers, dot, underscore, and hyphen only.';
    } elseif (!am_validate_email($formData['email'])) {
        $errorMessage = 'Please enter a valid email address.';
    } elseif ($formData['phone'] !== '' && !am_is_valid_indian_phone($formData['phone'])) {
        $errorMessage = 'Please enter a valid Indian mobile number.';
    } elseif (!in_array($formData['role'], $allowedRoles, true)) {
        $errorMessage = 'Invalid role selected.';
    } elseif (!in_array($formData['is_active'], $allowedStatus, true)) {
        $errorMessage = 'Invalid status selected.';
    } elseif ($password !== '' && strlen($password) < 6) {
        $errorMessage = 'Password must be at least 6 characters.';
    } elseif ($password !== '' && $password !== $confirmPassword) {
        $errorMessage = 'Password and confirm password do not match.';
    } else {
        $existsCheck = am_admin_exists_for_other(
            $conn,
            $formData['username'],
            $formData['email'],
            $primaryKeyColumn,
            $editId
        );

        if ($existsCheck['exists']) {
            $errorMessage = $existsCheck['message'];
        } else {
            $hashedPassword = null;
            if ($password !== '') {
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            }

            $updateData = am_build_update_data($conn, $formData, $hashedPassword);

            if (empty($updateData)) {
                $errorMessage = 'No matching database columns found in admin_users table.';
            } else {
                mysqli_begin_transaction($conn);

                try {
                    $updateSuccess = am_update_admin($conn, $primaryKeyColumn, $editId, $updateData);

                    if (!$updateSuccess) {
                        throw new RuntimeException('Update failed.');
                    }

                    mysqli_commit($conn);

                    am_set_flash('success', 'Admin updated successfully.', 'edit-admin');
                    am_redirect_self((string) $editId);
                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    $errorMessage = 'Admin data could not be updated.';
                }
            }
        }
    }

    if ($errorMessage !== '') {
        am_set_flash('error', $errorMessage, 'edit-admin');
        am_redirect_self((string) $editId);
    }
}

/*
|--------------------------------------------------------------------------
| Reload Data
|--------------------------------------------------------------------------
*/
$adminsList = $adminTableExists ? am_get_all_admins($conn) : [];

if ($adminTableExists && $editId !== '') {
    $selectedAdmin = am_find_admin_by_id($conn, $primaryKeyColumn, $editId);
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
    <title>Edit Admins</title>
    <link rel="stylesheet" href="<?php echo am_escape($editAdminsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo am_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>
    <div class="add-admin-page">
        <div class="add-admin-container">

            <div class="page-header">
                <div>
                    <p class="kicker">Admin Management</p>
                    <h1>Edit Admins</h1>
                    <p class="subtext">Admins list dekho aur edit icon par click karke same page par admin details update karo.</p>
                </div>
                <div class="id-preview">
                    <span>Total Admins</span>
                    <strong><?php echo am_escape((string) count($adminsList)); ?></strong>
                </div>
            </div>

            <?php if ($successMessage !== ''): ?>
                <div class="alert alert-success">
                    <i class="fa-solid fa-circle-check"></i>
                    <span><?php echo am_escape($successMessage); ?></span>
                </div>
            <?php endif; ?>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-danger">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?php echo am_escape($errorMessage); ?></span>
                </div>
            <?php endif; ?>

            <div class="section-card">
                <h2 class="section-title">All Admins</h2>

                <?php if (!$hasDatabaseConnection): ?>
                    <div class="empty-state">Database connection not available.</div>
                <?php elseif (!$adminTableExists): ?>
                    <div class="empty-state">admin_users table not found in database.</div>
                <?php elseif (empty($adminsList)): ?>
                    <div class="empty-state">No admins found.</div>
                <?php else: ?>
                    <div class="patients-table-wrap">
                        <table class="patients-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Username</th>
                                    <th>Name</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($adminsList as $row): ?>
                                    <?php
                                        $rowId = (string) ($row[$primaryKeyColumn] ?? '');
                                        $statusValue = am_format_status_label($row);
                                        $statusClass = $statusValue === 'active' ? 'status-approved' : 'status-rejected';
                                    ?>
                                    <tr>
                                        <td><?php echo am_escape($row['id'] ?? 'N/A'); ?></td>
                                        <td><?php echo am_escape($row['username'] ?? ''); ?></td>
                                        <td><?php echo am_escape($row['name'] ?? ''); ?></td>
                                        <td><?php echo am_escape($row['role'] ?? ''); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo am_escape($statusClass); ?>">
                                                <?php echo am_escape(ucfirst($statusValue)); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="<?php echo am_escape(am_build_panel_target()); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="admin_edit_select">
                                                <input type="hidden" name="admin_id" value="<?php echo am_escape($rowId); ?>">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo am_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button type="submit" class="action-btn" title="Edit Admin" aria-label="Edit Admin">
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

            <?php if ($selectedAdmin): ?>
                <div class="section-card" data-edit-selected-card>
                    <div class="page-header" style="margin-bottom: 20px;">
                        <div>
                            <p class="kicker">Edit Selected Admin</p>
                            <h2 style="margin:0;">Admin Details</h2>
                            <p class="subtext">Jo admin edit icon se select kiya gaya hai uska data niche load ho gaya hai.</p>
                        </div>
                        <div class="id-preview">
                            <span>Username</span>
                            <strong><?php echo am_escape($selectedAdmin['username'] ?? 'N/A'); ?></strong>
                        </div>
                    </div>

                    <form class="admin-form" action="<?php echo am_escape(am_build_panel_target()); ?>" method="POST" novalidate autocomplete="off">
                        <input type="hidden" name="id" value="<?php echo am_escape((string) ($selectedAdmin[$primaryKeyColumn] ?? '')); ?>">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo am_escape($adminCsrfToken); ?>">
                        <?php endif; ?>

                        <div class="form-grid">
                            <div class="form-group">
                                <label for="username">Username *</label>
                                <input type="text" id="username" name="username" value="<?php echo am_escape($selectedAdmin['username'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="name">Full Name *</label>
                                <input type="text" id="name" name="name" value="<?php echo am_escape($selectedAdmin['name'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="email">Email *</label>
                                <input type="email" id="email" name="email" value="<?php echo am_escape($selectedAdmin['email'] ?? ''); ?>" required>
                            </div>

                            <div class="form-group">
                                <label for="phone">Phone</label>
                                <input type="text" id="phone" name="phone" value="<?php echo am_escape($selectedAdmin['phone'] ?? ''); ?>" placeholder="9876543210">
                            </div>

                            <div class="form-group">
                                <label for="role">Role *</label>
                                <select id="role" name="role" required>
                                    <?php foreach (['super_admin', 'admin', 'manager', 'editor', 'staff'] as $option): ?>
                                        <option value="<?php echo am_escape($option); ?>" <?php echo (($selectedAdmin['role'] ?? '') === $option) ? 'selected' : ''; ?>>
                                            <?php echo am_escape(ucwords(str_replace('_', ' ', $option))); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-group">
                                <label for="is_active">Status *</label>
                                <select id="is_active" name="is_active" required>
                                    <option value="1" <?php echo ((string) ($selectedAdmin['is_active'] ?? '1') === '1') ? 'selected' : ''; ?>>Active</option>
                                    <option value="0" <?php echo ((string) ($selectedAdmin['is_active'] ?? '1') === '0') ? 'selected' : ''; ?>>Inactive</option>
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

                            <?php if (!empty($selectedAdmin['last_login_at'])): ?>
                                <div class="form-group">
                                    <label>Last Login</label>
                                    <input type="text" value="<?php echo am_escape($selectedAdmin['last_login_at']); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($selectedAdmin['created_at'])): ?>
                                <div class="form-group">
                                    <label>Created At</label>
                                    <input type="text" value="<?php echo am_escape($selectedAdmin['created_at']); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($selectedAdmin['updated_at'])): ?>
                                <div class="form-group">
                                    <label>Updated At</label>
                                    <input type="text" value="<?php echo am_escape($selectedAdmin['updated_at']); ?>" readonly>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="form-actions">
                            <button type="submit" name="panel_action" value="admin_edit_clear" class="btn btn-light" formnovalidate>
                                Cancel
                            </button>
                            <button type="submit" name="panel_action" value="admin_edit" class="btn btn-primary">
                                <i class="fa-solid fa-pen-to-square"></i>
                                Update Admin
                            </button>
                        </div>
                    </form>
                </div>
            <?php endif; ?>

        </div>
    </div>
<?php if ($selectedAdmin): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const target = document.querySelector('[data-edit-selected-card]');
    if (!target) {
        return;
    }

    const scrollToTarget = () => {
        if (typeof window.scrollAdminElementIntoView === 'function') {
            window.scrollAdminElementIntoView(target);
            return;
        }

        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
});
</script>
<?php endif; ?>
<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
