<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$searchAdminsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $searchAdminsCssHref = admin_url('/assets/css/admin/admin_management.css');
} else {
    $searchAdminsCssHref = $isEmbeddedView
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

if (!function_exists('am_format_status_label')) {
    function am_format_status_label(array $admin): string
    {
        return ((string) ($admin['is_active'] ?? '0') === '1') ? 'active' : 'inactive';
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

if (!function_exists('am_search_build_query')) {
    function am_search_build_query(mysqli $conn, string $searchTerm): array
    {
        $columns = am_get_table_columns($conn, 'admin_users');

        $selectColumns = [];
        $preferredColumns = [
            'id',
            'username',
            'name',
            'email',
            'phone',
            'role',
            'is_active',
            'last_login_at',
            'created_at',
            'updated_at',
        ];

        foreach ($preferredColumns as $column) {
            if (in_array($column, $columns, true)) {
                $selectColumns[] = "`{$column}`";
            }
        }

        if (empty($selectColumns)) {
            $selectColumns[] = '*';
        }

        $sql = "SELECT " . implode(', ', $selectColumns) . " FROM `admin_users`";
        $params = [];
        $types = '';

        if ($searchTerm !== '') {
            $searchableColumns = [];

            foreach (['username', 'name', 'email', 'phone', 'role'] as $column) {
                if (in_array($column, $columns, true)) {
                    $searchableColumns[] = "`{$column}` LIKE ?";
                    $params[] = '%' . $searchTerm . '%';
                    $types .= 's';
                }
            }

            if (in_array('id', $columns, true) && ctype_digit($searchTerm)) {
                $searchableColumns[] = "`id` = ?";
                $params[] = (int) $searchTerm;
                $types .= 'i';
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

if (!function_exists('am_search_fetch_admins')) {
    function am_search_fetch_admins(mysqli $conn, string $searchTerm = ''): array
    {
        if (!am_table_exists($conn, 'admin_users')) {
            return [];
        }

        $queryData = am_search_build_query($conn, $searchTerm);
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

/*
|--------------------------------------------------------------------------
| Page State
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$flash = am_get_flash('search-admin');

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

$searchTerm = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $postedPanelAction = trim((string) ($_POST['panel_action'] ?? ''));

    if ($postedPanelAction === 'admin_search') {
        $searchTerm = am_clean_string($_POST['admin_search_term'] ?? '');
        $_SESSION['admin_panel_admin_search_term'] = $searchTerm;
    } elseif ($postedPanelAction === 'admin_search_clear') {
        $searchTerm = '';
        unset($_SESSION['admin_panel_admin_search_term']);
    } else {
        $searchTerm = trim((string) ($_SESSION['admin_panel_admin_search_term'] ?? ''));
    }
} else {
    $searchTerm = am_clean_string($_GET['search'] ?? '');
    if ($searchTerm === '') {
        $searchTerm = trim((string) ($_SESSION['admin_panel_admin_search_term'] ?? ''));
    } else {
        $_SESSION['admin_panel_admin_search_term'] = $searchTerm;
    }
}

$adminsList = [];

if (!$hasDatabaseConnection) {
    $errorMessage = 'Database connection not available.';
} elseif (!$adminTableExists) {
    $errorMessage = 'admin_users table not found in database.';
} else {
    $adminsList = am_search_fetch_admins($conn, $searchTerm);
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
    <title>Search Admins</title>
    <link rel="stylesheet" href="<?php echo am_escape($searchAdminsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo am_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>
    <div class="add-admin-page">
        <div class="add-admin-container">

            <div class="page-header">
                <div>
                    <p class="kicker">Admin Management</p>
                    <h1>Search Admins</h1>
                    <p class="subtext">Username, name, email, phone, role ya ID ke basis par admin records search karo aur complete details dekho.</p>
                </div>
                <div class="id-preview">
                    <span>Search Results</span>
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
                <h2 class="section-title">Search Form</h2>

                <form class="admin-form" method="POST" action="<?php echo am_escape(am_build_panel_target()); ?>" autocomplete="off">
                    <input type="hidden" name="panel_action" value="admin_search">
                    <?php if ($adminCsrfToken !== ''): ?>
                        <input type="hidden" name="csrf_token" value="<?php echo am_escape($adminCsrfToken); ?>">
                    <?php endif; ?>

                    <div class="form-grid">
                        <div class="form-group admin-form-span-full">
                            <label for="admin_search_term">Search Admin</label>
                            <input
                                type="text"
                                id="admin_search_term"
                                name="admin_search_term"
                                value="<?php echo am_escape($searchTerm); ?>"
                                placeholder="Enter username, name, email, phone, role, or ID"
                            >
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-light" name="panel_action" value="admin_search_clear" formnovalidate>
                            Reset
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            Search Admin
                        </button>
                    </div>
                </form>
            </div>

            <div class="section-card">
                <h2 class="section-title">Search Results</h2>

                <?php if (!$hasDatabaseConnection): ?>
                    <div class="empty-state">Database connection not available.</div>
                <?php elseif (!$adminTableExists): ?>
                    <div class="empty-state">admin_users table not found in database.</div>
                <?php elseif (empty($adminsList)): ?>
                    <div class="empty-state">
                        <?php echo $searchTerm !== '' ? 'No matching admin records found.' : 'No admins found.'; ?>
                    </div>
                <?php else: ?>
                    <div class="patients-table-wrap">
                        <table class="patients-table admin-search-results-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Username</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Last Login</th>
                                    <th>Created At</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($adminsList as $row): ?>
                                    <?php
                                        $statusValue = am_format_status_label($row);
                                        $statusClass = $statusValue === 'active' ? 'status-approved' : 'status-rejected';
                                    ?>
                                    <tr>
                                        <td><?php echo am_escape($row[$primaryKeyColumn] ?? $row['id'] ?? 'N/A'); ?></td>
                                        <td><?php echo am_escape($row['username'] ?? 'N/A'); ?></td>
                                        <td><?php echo am_escape($row['name'] ?? 'N/A'); ?></td>
                                        <td><?php echo am_escape($row['email'] ?? 'N/A'); ?></td>
                                        <td><?php echo am_escape(($row['phone'] ?? '') !== '' ? $row['phone'] : 'Not available'); ?></td>
                                        <td><?php echo am_escape($row['role'] ?? 'N/A'); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo am_escape($statusClass); ?>">
                                                <?php echo am_escape(ucfirst($statusValue)); ?>
                                            </span>
                                        </td>
                                        <td><?php echo am_escape(am_format_datetime((string) ($row['last_login_at'] ?? ''), 'Never logged in')); ?></td>
                                        <td><?php echo am_escape(am_format_datetime((string) ($row['created_at'] ?? ''), 'Not available')); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>
<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
