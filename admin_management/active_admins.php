<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$activeAdminsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $activeAdminsCssHref = admin_url('/assets/css/admin/admin_management.css');
} else {
    $activeAdminsCssHref = $isEmbeddedView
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

if (!function_exists('am_active_selected_admin_session_key')) {
    function am_active_selected_admin_session_key(): string
    {
        return 'admin_panel_selected_active_admin_id';
    }
}

if (!function_exists('am_store_active_selected_admin_id')) {
    function am_store_active_selected_admin_id(string $adminId): void
    {
        $adminId = trim($adminId);

        if ($adminId === '') {
            unset($_SESSION[am_active_selected_admin_session_key()]);
            return;
        }

        $_SESSION[am_active_selected_admin_session_key()] = $adminId;
    }
}

if (!function_exists('am_current_active_selected_admin_id')) {
    function am_current_active_selected_admin_id(): string
    {
        $adminId = trim((string) ($_SESSION[am_active_selected_admin_session_key()] ?? ''));
        unset($_SESSION[am_active_selected_admin_session_key()]);

        return $adminId;
    }
}

if (!function_exists('am_clear_active_selected_admin_id')) {
    function am_clear_active_selected_admin_id(): void
    {
        unset($_SESSION[am_active_selected_admin_session_key()]);
    }
}

if (!function_exists('am_redirect_self_active')) {
    function am_redirect_self_active(string $selectedAdminId = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'team-access';
        $_SESSION['admin_panel_initial_feature'] = 'active-admins';

        if ($selectedAdminId !== '') {
            am_store_active_selected_admin_id($selectedAdminId);
        } else {
            am_clear_active_selected_admin_id();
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

        if ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);

        return $admin;
    }
}

if (!function_exists('am_get_active_admins')) {
    function am_get_active_admins(mysqli $conn): array
    {
        if (!am_table_exists($conn, 'admin_users')) {
            return [];
        }

        $columns = am_get_table_columns($conn, 'admin_users');
        $selectColumns = [];

        foreach (['id', 'username', 'name', 'email', 'phone', 'role', 'is_active', 'last_login_at', 'created_at', 'updated_at'] as $column) {
            if (in_array($column, $columns, true)) {
                $selectColumns[] = "`{$column}`";
            }
        }

        if (empty($selectColumns)) {
            $selectColumns[] = '*';
        }

        $sql = "SELECT " . implode(', ', $selectColumns) . " FROM `admin_users`";

        if (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` ASC";
        } elseif (in_array('username', $columns, true)) {
            $sql .= " ORDER BY `username` ASC";
        } else {
            $sql .= " ORDER BY 1 ASC";
        }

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

if (!function_exists('am_current_logged_in_admin_id')) {
    function am_current_logged_in_admin_id(): int
    {
        return (int) ($_SESSION['admin_user_id'] ?? 0);
    }
}

if (!function_exists('am_is_current_logged_in_admin')) {
    function am_is_current_logged_in_admin(array $admin, string $primaryKeyColumn, int $loggedInAdminId): bool
    {
        if ($loggedInAdminId <= 0) {
            return false;
        }

        $adminId = (int) ($admin[$primaryKeyColumn] ?? $admin['id'] ?? 0);
        return $adminId > 0 && $adminId === $loggedInAdminId;
    }
}

if (!function_exists('am_active_status_label')) {
    function am_active_status_label(array $admin, string $primaryKeyColumn, int $loggedInAdminId): string
    {
        return am_is_current_logged_in_admin($admin, $primaryKeyColumn, $loggedInAdminId) ? 'active' : 'deactivated';
    }
}

if (!function_exists('am_active_status_class')) {
    function am_active_status_class(array $admin, string $primaryKeyColumn, int $loggedInAdminId): string
    {
        return am_is_current_logged_in_admin($admin, $primaryKeyColumn, $loggedInAdminId) ? 'status-approved' : 'status-rejected';
    }
}

if (!function_exists('am_format_datetime')) {
    function am_format_datetime(?string $value, string $fallback = 'Not available'): string
    {
        $value = trim((string) $value);

        if ($value === '' || $value === '0000-00-00 00:00:00') {
            return $fallback;
        }

        $timestamp = strtotime($value);

        return $timestamp ? date('d M Y, h:i A', $timestamp) : $fallback;
    }
}

/*
|--------------------------------------------------------------------------
| Handle Select / Close Actions
|--------------------------------------------------------------------------
*/
$postedPanelAction = trim((string) ($_POST['panel_action'] ?? ''));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'active_admin_view_select') {
    $selectedId = am_clean_string($_POST['admin_id'] ?? '');
    am_redirect_self_active($selectedId);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'active_admin_view_clear') {
    am_redirect_self_active('');
}

/*
|--------------------------------------------------------------------------
| Page State
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

$flash = am_get_flash('active-admins');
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
$loggedInAdminId = am_current_logged_in_admin_id();

$postedViewId = am_clean_string($_POST['id'] ?? '');
$sessionViewId = am_current_active_selected_admin_id();
$queryViewId = am_clean_string($_GET['id'] ?? '');
$viewId = '';

if ($postedViewId !== '') {
    $viewId = $postedViewId;
} elseif ($sessionViewId !== '') {
    $viewId = $sessionViewId;
} elseif ($queryViewId !== '') {
    $viewId = $queryViewId;
}

$selectedAdmin = null;

if ($adminTableExists && $viewId !== '') {
    $selectedAdmin = am_find_admin_by_id($conn, $primaryKeyColumn, $viewId);

    if (!$selectedAdmin) {
        am_clear_active_selected_admin_id();
        $errorMessage = 'Selected admin not found.';
    }
}

/*
|--------------------------------------------------------------------------
| Reload Data
|--------------------------------------------------------------------------
*/
$activeAdminsList = $adminTableExists ? am_get_active_admins($conn) : [];
$activeNowCount = 0;

if ($adminTableExists) {
    foreach ($activeAdminsList as $adminRow) {
        if (am_is_current_logged_in_admin($adminRow, $primaryKeyColumn, $loggedInAdminId)) {
            $activeNowCount = 1;
            break;
        }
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
    <title>Active Admins</title>
    <link rel="stylesheet" href="<?php echo am_escape($activeAdminsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo am_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>
    <div class="add-admin-page">
        <div class="add-admin-container">

            <div class="page-header">
                <div>
                    <p class="kicker">Admin Management</p>
                    <h1>Active Admins</h1>
                    <p class="subtext">Jo admin abhi login hai sirf usi ko active dikhaya jayega. Baaki sab admins deactivated status me show honge.</p>
                </div>
                <div class="id-preview">
                    <span>Active Now</span>
                    <strong><?php echo am_escape((string) $activeNowCount); ?></strong>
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
                <h2 class="section-title">Admin Login Status</h2>

                <?php if (!$hasDatabaseConnection): ?>
                    <div class="empty-state">Database connection not available.</div>
                <?php elseif (!$adminTableExists): ?>
                    <div class="empty-state">admin_users table not found in database.</div>
                <?php elseif (empty($activeAdminsList)): ?>
                    <div class="empty-state">No admin records found.</div>
                <?php else: ?>
                    <div class="patients-table-wrap">
                        <table class="patients-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Username</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activeAdminsList as $row): ?>
                                    <?php
                                        $rowId = (string) ($row[$primaryKeyColumn] ?? '');
                                        $statusValue = am_active_status_label($row, $primaryKeyColumn, $loggedInAdminId);
                                        $statusClass = am_active_status_class($row, $primaryKeyColumn, $loggedInAdminId);
                                    ?>
                                    <tr>
                                        <td><?php echo am_escape($row['id'] ?? 'N/A'); ?></td>
                                        <td><?php echo am_escape($row['username'] ?? ''); ?></td>
                                        <td><?php echo am_escape($row['name'] ?? ''); ?></td>
                                        <td><?php echo am_escape($row['email'] ?? ''); ?></td>
                                        <td><?php echo am_escape($row['role'] ?? ''); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo am_escape($statusClass); ?>">
                                                <?php echo am_escape(ucfirst($statusValue)); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="<?php echo am_escape(am_build_panel_target()); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="active_admin_view_select">
                                                <input type="hidden" name="admin_id" value="<?php echo am_escape($rowId); ?>">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo am_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button type="submit" class="action-btn" title="View Active Admin" aria-label="View Active Admin">
                                                    <i class="fa-solid fa-eye"></i>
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
                <div class="section-card" data-view-selected-card>
                    <div class="page-header" style="margin-bottom: 20px;">
                        <div>
                            <p class="kicker">Selected Active Admin</p>
                            <h2 style="margin:0;">Admin Details</h2>
                            <p class="subtext">Jo active admin select kiya gaya hai uski complete details niche show ho rahi hain.</p>
                        </div>
                        <div class="id-preview">
                            <span>Username</span>
                            <strong><?php echo am_escape($selectedAdmin['username'] ?? 'N/A'); ?></strong>
                        </div>
                    </div>

                    <form class="admin-form" action="<?php echo am_escape(am_build_panel_target()); ?>" method="POST" autocomplete="off">
                        <input type="hidden" name="id" value="<?php echo am_escape((string) ($selectedAdmin[$primaryKeyColumn] ?? '')); ?>">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo am_escape($adminCsrfToken); ?>">
                        <?php endif; ?>

                        <div class="form-grid">
                            <?php if (isset($selectedAdmin['id'])): ?>
                                <div class="form-group">
                                    <label>Admin ID</label>
                                    <input type="text" value="<?php echo am_escape($selectedAdmin['id']); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($selectedAdmin['username'])): ?>
                                <div class="form-group">
                                    <label>Username</label>
                                    <input type="text" value="<?php echo am_escape($selectedAdmin['username']); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($selectedAdmin['name'])): ?>
                                <div class="form-group">
                                    <label>Full Name</label>
                                    <input type="text" value="<?php echo am_escape($selectedAdmin['name']); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($selectedAdmin['email'])): ?>
                                <div class="form-group">
                                    <label>Email</label>
                                    <input type="text" value="<?php echo am_escape($selectedAdmin['email']); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (array_key_exists('phone', $selectedAdmin)): ?>
                                <div class="form-group">
                                    <label>Phone</label>
                                    <input type="text" value="<?php echo am_escape($selectedAdmin['phone'] !== '' ? $selectedAdmin['phone'] : 'Not available'); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (isset($selectedAdmin['role'])): ?>
                                <div class="form-group">
                                    <label>Role</label>
                                    <input type="text" value="<?php echo am_escape(ucwords(str_replace('_', ' ', (string) $selectedAdmin['role']))); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (array_key_exists('is_active', $selectedAdmin)): ?>
                                <div class="form-group">
                                    <label>Status</label>
                                    <input type="text" value="<?php echo am_escape(ucfirst(am_active_status_label($selectedAdmin, $primaryKeyColumn, $loggedInAdminId))); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (array_key_exists('last_login_at', $selectedAdmin)): ?>
                                <div class="form-group">
                                    <label>Last Login</label>
                                    <input type="text" value="<?php echo am_escape(am_format_datetime((string) $selectedAdmin['last_login_at'], 'Never logged in')); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (array_key_exists('created_at', $selectedAdmin)): ?>
                                <div class="form-group">
                                    <label>Created At</label>
                                    <input type="text" value="<?php echo am_escape(am_format_datetime((string) $selectedAdmin['created_at'])); ?>" readonly>
                                </div>
                            <?php endif; ?>

                            <?php if (array_key_exists('updated_at', $selectedAdmin)): ?>
                                <div class="form-group">
                                    <label>Updated At</label>
                                    <input type="text" value="<?php echo am_escape(am_format_datetime((string) $selectedAdmin['updated_at'])); ?>" readonly>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="form-actions">
                            <button type="submit" name="panel_action" value="active_admin_view_clear" class="btn btn-light">
                                Close View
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
    const target = document.querySelector('[data-view-selected-card]');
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
