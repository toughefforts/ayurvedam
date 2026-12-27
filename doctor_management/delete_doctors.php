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
$deleteDoctorsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $deleteDoctorsCssHref = admin_url('/assets/css/admin/doctor_management.css');
} else {
    $deleteDoctorsCssHref = $isEmbeddedView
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

if (!function_exists('dm_flash_storage_key')) {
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
}

if (!function_exists('dm_set_flash')) {
    function dm_set_flash(string $type, string $message, string $scope = 'default'): void
    {
        $_SESSION[dm_flash_storage_key($scope)] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('dm_get_flash')) {
    function dm_get_flash(string $scope = 'default'): array
    {
        $sessionKey = dm_flash_storage_key($scope);
        $flash = $_SESSION[$sessionKey] ?? [];
        unset($_SESSION[$sessionKey]);
        return is_array($flash) ? $flash : [];
    }
}

if (!function_exists('dm_redirect_same_page')) {
    function dm_redirect_same_page(): void
    {
        $_SESSION['admin_panel_initial_section'] = 'doctors';
        $_SESSION['admin_panel_initial_feature'] = 'delete-doctor';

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

if (!function_exists('dm_delete_search_term_session_key')) {
    function dm_delete_search_term_session_key(): string
    {
        return 'admin_panel_doctor_delete_search_term';
    }
}

if (!function_exists('dm_store_delete_search_term')) {
    function dm_store_delete_search_term(string $searchTerm): void
    {
        $searchTerm = trim($searchTerm);

        if ($searchTerm === '') {
            unset($_SESSION[dm_delete_search_term_session_key()]);
            return;
        }

        $_SESSION[dm_delete_search_term_session_key()] = $searchTerm;
    }
}

if (!function_exists('dm_current_delete_search_term')) {
    function dm_current_delete_search_term(): string
    {
        return trim((string) ($_SESSION[dm_delete_search_term_session_key()] ?? ''));
    }
}

if (!function_exists('dm_clear_delete_search_term')) {
    function dm_clear_delete_search_term(): void
    {
        unset($_SESSION[dm_delete_search_term_session_key()]);
    }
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

if (!function_exists('dm_upload_dir')) {
    function dm_upload_dir(): string
    {
        return __DIR__ . '/../uploads/doctors/';
    }
}

if (!function_exists('dm_delete_uploaded_image')) {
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
}

/*
|--------------------------------------------------------------------------
| Delete Doctors Specific Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('dm_delete_build_doctors_select_query')) {
    function dm_delete_build_doctors_select_query(mysqli $conn, string $search = ''): array
    {
        $columns = dm_get_table_columns($conn, 'doctors');
        $selectParts = [];
        $allowedSelect = [
            'id',
            'name',
            'experience',
            'department',
            'image_path',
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
            foreach (['name', 'department', 'experience'] as $col) {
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

        if (in_array('created_at', $columns, true)) {
            $sql .= " ORDER BY `created_at`, `id`";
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

if (!function_exists('dm_delete_fetch_doctors')) {
    function dm_delete_fetch_doctors(mysqli $conn, string $search = ''): array
    {
        $queryData = dm_delete_build_doctors_select_query($conn, $search);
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

if (!function_exists('dm_delete_find_doctor_for_delete')) {
    function dm_delete_find_doctor_for_delete(mysqli $conn, string $doctorKey): ?array
    {
        $doctorKey = trim($doctorKey);
        if ($doctorKey === '' || !ctype_digit($doctorKey)) {
            return null;
        }

        $columns = dm_get_table_columns($conn, 'doctors');
        if (!in_array('id', $columns, true)) {
            return null;
        }

        $sql = "SELECT * FROM `doctors` WHERE `id` = ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return null;
        }

        $doctorId = (int) $doctorKey;
        mysqli_stmt_bind_param($stmt, 'i', $doctorId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $doctor = null;
        if ($result && ($row = mysqli_fetch_assoc($result))) {
            $doctor = $row;
            mysqli_free_result($result);
        } elseif ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $doctor;
    }
}

if (!function_exists('dm_delete_doctor_record')) {
    function dm_delete_doctor_record(mysqli $conn, array $doctor): bool
    {
        $columns = dm_get_table_columns($conn, 'doctors');

        if (!in_array('id', $columns, true) || !isset($doctor['id'])) {
            return false;
        }

        $sql = "DELETE FROM `doctors` WHERE `id` = ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return false;
        }

        $id = (int) $doctor['id'];
        mysqli_stmt_bind_param($stmt, 'i', $id);
        $success = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        return $success;
    }
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$doctors = [];
$searchTerm = dm_current_delete_search_term();
$querySearchTerm = dm_clean_string($_GET['search'] ?? '');
$postedPanelAction = trim((string) ($_POST['panel_action'] ?? ''));

if ($querySearchTerm !== '') {
    $searchTerm = $querySearchTerm;
    dm_store_delete_search_term($searchTerm);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_delete_search') {
    $searchTerm = dm_clean_string($_POST['doctor_search_term'] ?? '');
    dm_store_delete_search_term($searchTerm);
    dm_redirect_same_page();
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_delete_search_clear') {
    $searchTerm = '';
    dm_clear_delete_search_term();
    dm_redirect_same_page();
}

$flash = dm_get_flash('delete-doctor');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$panelAction = $postedPanelAction;
$isDeleteSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($panelAction === 'doctor_delete');

if ($isDeleteSubmission) {
    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!dm_table_exists($conn, 'doctors')) {
        $errorMessage = 'Doctors table is not available in the database.';
    } else {
        $postedToken = trim((string) ($_POST['csrf_token'] ?? ''));

        if ($adminCsrfToken !== '' && $postedToken !== '' && !hash_equals($adminCsrfToken, $postedToken)) {
            $errorMessage = 'Invalid request token. Please refresh the page and try again.';
        } else {
            $doctorKey = dm_clean_string($_POST['doctor_key'] ?? '');

            if ($doctorKey === '') {
                $errorMessage = 'Please select a doctor to delete.';
            } else {
                $doctor = dm_delete_find_doctor_for_delete($conn, $doctorKey);

                if (!$doctor) {
                    $errorMessage = 'Selected doctor was not found.';
                } else {
                    mysqli_begin_transaction($conn);

                    try {
                        $deleteSuccess = dm_delete_doctor_record($conn, $doctor);

                        if (!$deleteSuccess) {
                            throw new RuntimeException('Delete failed.');
                        }

                        if (isset($doctor['image_path'])) {
                            dm_delete_uploaded_image((string) $doctor['image_path']);
                        }

                        mysqli_commit($conn);

                        $deletedDoctorName = trim((string) ($doctor['name'] ?? 'Doctor'));
                        $deletedDoctorId = (int) ($doctor['id'] ?? 0);

                        dm_set_flash(
                            'success',
                            "Doctor deleted successfully. Name: {$deletedDoctorName}, ID: {$deletedDoctorId}.",
                            'delete-doctor'
                        );
                        dm_redirect_same_page();
                    } catch (Throwable $e) {
                        mysqli_rollback($conn);
                        $errorMessage = 'Doctor data could not be deleted from the database.';
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        dm_set_flash('error', $errorMessage, 'delete-doctor');
        dm_redirect_same_page();
    }
}

if ($hasDatabaseConnection && dm_table_exists($conn, 'doctors')) {
    $doctors = dm_delete_fetch_doctors($conn, $searchTerm);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Doctors table is not available in the database.';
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
    <title>Delete Doctors</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($deleteDoctorsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page doctor-module-page">
    <div class="delete-patient-container doctor-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Doctor Management</p>
                <h1>Delete Doctors</h1>
                <p class="subtext">Search doctor records and delete records safely.</p>
            </div>
            <div class="record-count">
                <span>Total Records</span>
                <strong><?php echo count($doctors); ?></strong>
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
            <form method="POST" action="<?php echo htmlspecialchars(dm_build_panel_target(), ENT_QUOTES, 'UTF-8'); ?>" class="search-form" autocomplete="off">
                <input type="hidden" name="panel_action" value="doctor_delete_search">
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="doctor_search_term"
                        placeholder="Search by name, department, experience"
                        value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>
                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>
                    <button type="submit" name="panel_action" value="doctor_delete_search_clear" class="btn btn-light" formnovalidate>
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Doctor Records</h2>
                <p>Only selected columns are shown below. Click the delete icon to remove a doctor permanently.</p>
            </div>

            <div class="table-responsive">
                <table class="patients-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-hashtag"></i>ID</th>
                            <th><i class="fa-solid fa-image"></i>Photo</th>
                            <th><i class="fa-solid fa-user-doctor"></i>Name</th>
                            <th><i class="fa-solid fa-briefcase"></i>Experience</th>
                            <th><i class="fa-solid fa-building"></i>Department</th>
                            <th><i class="fa-solid fa-trash"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($doctors)): ?>
                            <?php foreach ($doctors as $doctor): ?>
                                <?php
                                    $doctorId = (int) ($doctor['id'] ?? 0);
                                    $doctorImageUrl = dm_build_image_url((string) ($doctor['image_path'] ?? ''));
                                ?>
                                <tr>
                                    <td data-label="ID"><?php echo htmlspecialchars((string) $doctorId, ENT_QUOTES, 'UTF-8'); ?></td>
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
                                    <td data-label="Experience"><?php echo htmlspecialchars((string) ($doctor['experience'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Department"><?php echo htmlspecialchars((string) ($doctor['department'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Action">
                                        <form method="POST" action="<?php echo htmlspecialchars(dm_build_panel_target(), ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="hidden" name="panel_action" value="doctor_delete">
                                            <input type="hidden" name="doctor_key" value="<?php echo htmlspecialchars((string) $doctorId, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php if ($adminCsrfToken !== ''): ?>
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php endif; ?>
                                            <button type="submit" class="btn btn-danger action-btn" title="Delete Doctor" aria-label="Delete Doctor">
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
