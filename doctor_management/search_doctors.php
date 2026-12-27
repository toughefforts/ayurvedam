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
require_once __DIR__ . '/image_helpers.php';

/*
|--------------------------------------------------------------------------
| Asset Paths
|--------------------------------------------------------------------------
*/
$searchDoctorsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $searchDoctorsCssHref = admin_url('/assets/css/admin/doctor_management.css');
} else {
    $searchDoctorsCssHref = $isEmbeddedView
        ? 'assets/css/admin/doctor_management.css'
        : '../assets/css/admin/doctor_management.css';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('dm_global_connection')) {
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

if (!function_exists('dm_clean_string')) {
    function dm_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('dm_table_exists')) {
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
}

if (!function_exists('dm_get_table_columns')) {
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
}

if (!function_exists('dm_column_exists')) {
    function dm_column_exists(mysqli $conn, string $tableName, string $columnName): bool
    {
        static $cache = [];

        $cacheKey = $tableName;
        if (!isset($cache[$cacheKey])) {
            $cache[$cacheKey] = dm_get_table_columns($conn, $tableName);
        }

        return in_array($columnName, $cache[$cacheKey], true);
    }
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

if (!function_exists('dm_search_term_session_key')) {
    function dm_search_term_session_key(): string
    {
        return 'admin_panel_doctor_search_term';
    }
}

if (!function_exists('dm_store_search_term')) {
    function dm_store_search_term(string $searchTerm): void
    {
        $searchTerm = trim($searchTerm);

        if ($searchTerm === '') {
            unset($_SESSION[dm_search_term_session_key()]);
            return;
        }

        $_SESSION[dm_search_term_session_key()] = $searchTerm;
    }
}

if (!function_exists('dm_current_search_term')) {
    function dm_current_search_term(): string
    {
        return trim((string) ($_SESSION[dm_search_term_session_key()] ?? ''));
    }
}

if (!function_exists('dm_clear_search_term')) {
    function dm_clear_search_term(): void
    {
        unset($_SESSION[dm_search_term_session_key()]);
    }
}

if (!function_exists('dm_redirect_search_self')) {
    function dm_redirect_search_self(string $searchTerm = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'doctors';
        $_SESSION['admin_panel_initial_feature'] = 'search-doctor';
        dm_store_search_term($searchTerm);

        $target = dm_build_panel_target();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('dm_status_class')) {
    function dm_status_class(?string $status): string
    {
        $value = strtolower(trim((string) $status));

        if ($value === 'active') {
            return 'success';
        }

        if ($value === 'inactive') {
            return 'danger';
        }

        return 'secondary';
    }
}

if (!function_exists('dm_format_date')) {
    function dm_format_date(?string $value, string $fallback = 'Not available'): string
    {
        if (!$value || $value === '0000-00-00 00:00:00') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

/*
|--------------------------------------------------------------------------
| Search Doctors Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('dm_search_build_query')) {
    function dm_search_build_query(mysqli $conn, string $search = ''): array
    {
        $columns = dm_get_table_columns($conn, 'doctors');
        $selectParts = [];
        $allowedSelect = [
            'id',
            'name',
            'availability',
            'department',
            'image_path',
            'status',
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

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `doctors`";
        $params = [];
        $types = '';

        if ($search !== '') {
            $searchableColumns = [];

            foreach (['name', 'availability', 'department', 'status'] as $col) {
                if (in_array($col, $columns, true)) {
                    $searchableColumns[] = "`{$col}` LIKE ?";
                    $params[] = '%' . $search . '%';
                    $types .= 's';
                }
            }

            if (ctype_digit($search) && in_array('id', $columns, true)) {
                $searchableColumns[] = "`id` = ?";
                $params[] = (int) $search;
                $types .= 'i';
            }

            if (!empty($searchableColumns)) {
                $sql .= " WHERE " . implode(' OR ', $searchableColumns);
            }
        }

        if (in_array('created_at', $columns, true)) {
            $sql .= " ORDER BY `created_at` , `id`";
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

if (!function_exists('dm_search_fetch_doctors')) {
    function dm_search_fetch_doctors(mysqli $conn, string $search = ''): array
    {
        $queryData = dm_search_build_query($conn, $search);
        $stmt = mysqli_prepare($conn, $queryData['sql']);

        if (!$stmt) {
            return [];
        }

        if (!empty($queryData['params'])) {
            mysqli_stmt_bind_param($stmt, $queryData['types'], ...$queryData['params']);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $doctors = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $doctors[] = $row;
            }
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $doctors;
    }
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$postedPanelAction = trim((string) ($_POST['panel_action'] ?? ''));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_search') {
    $searchTerm = dm_clean_string($_POST['doctor_search_term'] ?? '');
    dm_redirect_search_self($searchTerm);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_search_clear') {
    dm_clear_search_term();
    dm_redirect_search_self('');
}

$errorMessage = '';
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$searchTerm = dm_current_search_term();
$querySearchTerm = dm_clean_string($_GET['search'] ?? '');
$doctors = [];

if ($querySearchTerm !== '') {
    $searchTerm = $querySearchTerm;
    dm_store_search_term($searchTerm);
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;

if ($hasDatabaseConnection && dm_table_exists($conn, 'doctors')) {
    $doctors = dm_search_fetch_doctors($conn, $searchTerm);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = 'Doctors table is not available in the database.';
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
    <title>Search Doctors</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($searchDoctorsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page doctor-module-page">
    <div class="delete-patient-container doctor-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Doctor Management</p>
                <h1>Search Doctors</h1>
                <p class="subtext">Search doctor records by name, availability, department, status, or ID.</p>
            </div>
            <div class="record-count">
                <span>Search Results</span>
                <strong><?php echo count($doctors); ?></strong>
            </div>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <div class="toolbar-card">
            <form method="POST" action="<?php echo htmlspecialchars(dm_build_panel_target(), ENT_QUOTES, 'UTF-8'); ?>" class="search-form" autocomplete="off">
                <input type="hidden" name="panel_action" value="doctor_search">
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="doctor_search_term"
                        placeholder="Search by ID, name, department, availability, status"
                        value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>
                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>
                    <button type="submit" name="panel_action" value="doctor_search_clear" class="btn btn-light" formnovalidate>
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Doctor Search Results</h2>
                <p>
                    <?php if ($searchTerm !== ''): ?>
                        Showing results for: <strong><?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?></strong>
                    <?php else: ?>
                        Showing all doctor records.
                    <?php endif; ?>
                </p>
            </div>

            <div class="table-responsive">
                <table class="patients-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-hashtag"></i>ID</th>
                            <th><i class="fa-solid fa-image"></i>Photo</th>
                            <th><i class="fa-solid fa-user-doctor"></i>Name</th>
                            <th><i class="fa-solid fa-calendar-check"></i>Availability</th>
                            <th><i class="fa-solid fa-building"></i>Department</th>
                            <th><i class="fa-solid fa-circle-info"></i>Status</th>
                            <th><i class="fa-solid fa-clock"></i>Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($doctors)): ?>
                            <?php foreach ($doctors as $doctor): ?>
                                <?php
                                    $statusValue = (string) ($doctor['status'] ?? 'inactive');
                                    $doctorImageUrl = dm_build_image_url((string) ($doctor['image_path'] ?? ''));
                                ?>
                                <tr>
                                    <td data-label="ID"><?php echo htmlspecialchars((string) ($doctor['id'] ?? '0'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Photo">
                                        <?php if ($doctorImageUrl !== ''): ?>
                                            <img
                                                src="<?php echo htmlspecialchars($doctorImageUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                                alt="<?php echo htmlspecialchars((string) ($doctor['name'] ?? 'Doctor'), ENT_QUOTES, 'UTF-8'); ?>"
                                                class="doctor-inline-photo"
                                                loading="lazy"
                                            >
                                        <?php else: ?>
                                            <span class="doctor-inline-photo doctor-inline-photo--empty">
                                                <i class="fa-solid fa-user-doctor"></i>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Name"><?php echo htmlspecialchars((string) ($doctor['name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Availability"><?php echo htmlspecialchars((string) ($doctor['availability'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Department"><?php echo htmlspecialchars((string) ($doctor['department'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Status">
                                        <span class="status-badge <?php echo htmlspecialchars(dm_status_class($statusValue), ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars(ucfirst($statusValue), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-label="Created"><?php echo htmlspecialchars(dm_format_date((string) ($doctor['created_at'] ?? null)), ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-user-doctor"></i>
                                        <p>No doctor records found.</p>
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
