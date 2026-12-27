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
$deleteAdminsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $deleteAdminsCssHref = admin_url('/assets/css/admin/admin_management.css');
} else {
    $deleteAdminsCssHref = $isEmbeddedView
        ? 'assets/css/admin/admin_management.css'
        : '../assets/css/admin/admin_management.css';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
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

if (!function_exists('am_redirect_same_page')) {
    function am_redirect_same_page(): void
    {
        $_SESSION['admin_panel_initial_section'] = 'team-access';
        $_SESSION['admin_panel_initial_feature'] = 'delete-admin';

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

if (!function_exists('am_clean_string')) {
    function am_clean_string(?string $value): string
    {
        return trim((string) $value);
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
        foreach (['id'] as $possibleKey) {
            if (am_column_exists($conn, 'admin_users', $possibleKey)) {
                return $possibleKey;
            }
        }

        return 'id';
    }
}

/*
|--------------------------------------------------------------------------
| Delete Admins Specific Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('am_delete_build_admins_select_query')) {
    function am_delete_build_admins_select_query(mysqli $conn, string $search = ''): array
    {
        $columns = am_get_table_columns($conn, 'admin_users');
        $selectParts = [];
        $allowedSelect = [
            'id',
            'username',
            'name',
            'role',
            'is_active',
            'created_at',
        ];

        foreach ($allowedSelect as $column) {
            if (in_array($column, $columns, true)) {
                $selectParts[] = "`{$column}`";
            }
        }

        if (empty($selectParts)) {
            $selectParts[] = '*';
        }

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `admin_users`";
        $params = [];
        $types = '';

        if ($search !== '') {
            $searchableColumns = [];
            foreach (['username', 'name', 'phone', 'role'] as $col) {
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

        if (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` ASC";
        } elseif (in_array('username', $columns, true)) {
            $sql .= " ORDER BY `username` ASC";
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

if (!function_exists('am_delete_fetch_admins')) {
    function am_delete_fetch_admins(mysqli $conn, string $search = ''): array
    {
        $queryData = am_delete_build_admins_select_query($conn, $search);
        $stmt = mysqli_prepare($conn, $queryData['sql']);

        if (!$stmt) {
            return [];
        }

        if (!empty($queryData['params'])) {
            mysqli_stmt_bind_param($stmt, $queryData['types'], ...$queryData['params']);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $admins = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $admins[] = $row;
            }
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $admins;
    }
}

if (!function_exists('am_delete_find_admin_for_delete')) {
    function am_delete_find_admin_for_delete(mysqli $conn, string $adminKey): ?array
    {
        $adminKey = trim($adminKey);
        if ($adminKey === '') {
            return null;
        }

        $columns = am_get_table_columns($conn, 'admin_users');
        $whereParts = [];
        $params = [];
        $types = '';

        if (in_array('username', $columns, true)) {
            $whereParts[] = "`username` = ?";
            $params[] = $adminKey;
            $types .= 's';
        }

        $primaryKey = am_get_admin_primary_key($conn);
        if (in_array($primaryKey, $columns, true) && ctype_digit($adminKey)) {
            $whereParts[] = "`{$primaryKey}` = ?";
            $params[] = (int) $adminKey;
            $types .= 'i';
        }

        if (empty($whereParts)) {
            return null;
        }

        $sql = "SELECT * FROM `admin_users` WHERE " . implode(' OR ', $whereParts) . " LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $admin = null;
        if ($result && ($row = mysqli_fetch_assoc($result))) {
            $admin = $row;
            mysqli_free_result($result);
        } elseif ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $admin;
    }
}

if (!function_exists('am_delete_admin_record')) {
    function am_delete_admin_record(mysqli $conn, array $admin): bool
    {
        $columns = am_get_table_columns($conn, 'admin_users');

        if (
            isset($admin['username']) &&
            in_array('username', $columns, true) &&
            trim((string) $admin['username']) !== ''
        ) {
            $sql = "DELETE FROM `admin_users` WHERE `username` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                return false;
            }

            $username = (string) $admin['username'];
            mysqli_stmt_bind_param($stmt, 's', $username);
            $success = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            return $success;
        }

        $primaryKey = am_get_admin_primary_key($conn);
        if (in_array($primaryKey, $columns, true) && isset($admin[$primaryKey])) {
            $sql = "DELETE FROM `admin_users` WHERE `{$primaryKey}` = ? LIMIT 1";
            $stmt = mysqli_prepare($conn, $sql);

            if (!$stmt) {
                return false;
            }

            $id = (int) $admin[$primaryKey];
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
$admins = [];
$searchTerm = am_clean_string($_GET['search'] ?? '');

$flash = am_get_flash('delete-admin');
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
$isDeleteSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($panelAction === 'admin_delete');

if ($isDeleteSubmission) {
    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!am_table_exists($conn, 'admin_users')) {
        $errorMessage = 'admin_users table is not available in the database.';
    } else {
        $postedToken = trim((string) ($_POST['csrf_token'] ?? ''));

        if ($adminCsrfToken !== '' && $postedToken !== '' && !hash_equals($adminCsrfToken, $postedToken)) {
            $errorMessage = 'Invalid request token. Please refresh the page and try again.';
        } else {
            $adminKey = am_clean_string($_POST['admin_key'] ?? '');

            if ($adminKey === '') {
                $errorMessage = 'Please select an admin to delete.';
            } else {
                $admin = am_delete_find_admin_for_delete($conn, $adminKey);

                if (!$admin) {
                    $errorMessage = 'Selected admin was not found.';
                } else {
                    mysqli_begin_transaction($conn);

                    try {
                        $deleteSuccess = am_delete_admin_record($conn, $admin);

                        if (!$deleteSuccess) {
                            throw new RuntimeException('Delete failed.');
                        }

                        mysqli_commit($conn);

                        $deletedAdminName = trim((string) ($admin['name'] ?? 'Admin'));
                        $deletedUsername = trim((string) ($admin['username'] ?? $adminKey));

                        am_set_flash(
                            'success',
                            "Admin deleted successfully. Name: {$deletedAdminName}, Username: {$deletedUsername}.",
                            'delete-admin'
                        );
                        am_redirect_same_page();
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);
                        $errorMessage = 'Admin data could not be deleted from the database.';
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        am_set_flash('error', $errorMessage, 'delete-admin');
        am_redirect_same_page();
    }
}

if ($hasDatabaseConnection && am_table_exists($conn, 'admin_users')) {
    $admins = am_delete_fetch_admins($conn, $searchTerm);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'admin_users table is not available in the database.';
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
    <title>Delete Admins</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($deleteAdminsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page">
    <div class="delete-patient-container">
        <div class="page-header">
            <div>
                <p class="kicker">Admin Management</p>
                <h1>Delete Admins</h1>
                <p class="subtext">Search admin records and delete records safely. Data is shown in ascending order by ID.</p>
            </div>
            <div class="record-count">
                <span>Total Records</span>
                <strong><?php echo count($admins); ?></strong>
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
                        placeholder="Search by username, name, role"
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
                <h2>Admin Records</h2>
                <p>Only essential columns are shown below. Click the delete icon to remove an admin permanently.</p>
            </div>

            <div class="table-responsive">
                <table class="patients-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-hashtag"></i>ID</th>
                            <th><i class="fa-solid fa-user"></i>Username</th>
                            <th><i class="fa-solid fa-id-badge"></i>Name</th>
                            <th><i class="fa-solid fa-user-gear"></i>Role</th>
                            <th><i class="fa-solid fa-circle-info"></i>Status</th>
                            <th><i class="fa-solid fa-trash"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($admins)): ?>
                            <?php foreach ($admins as $admin): ?>
                                <?php
                                    $adminUsername = trim((string) ($admin['username'] ?? ''));
                                    $adminPrimaryKey = trim((string) ($admin['id'] ?? ''));
                                    $adminKey = $adminUsername !== '' ? $adminUsername : $adminPrimaryKey;
                                    $statusValue = ((string) ($admin['is_active'] ?? '0') === '1') ? 'active' : 'inactive';
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars((string) ($admin['id'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($adminUsername !== '' ? $adminUsername : 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($admin['name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars((string) ($admin['role'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo htmlspecialchars($statusValue, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars(ucfirst($statusValue), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="panel_action" value="admin_delete">
                                            <input type="hidden" name="admin_key" value="<?php echo htmlspecialchars($adminKey, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php if ($adminCsrfToken !== ''): ?>
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php endif; ?>
                                            <button type="submit" class="btn btn-danger" title="Delete Admin" aria-label="Delete Admin">
                                                <i class="fa-solid fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-database"></i>
                                        <p>No admin records found.</p>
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
