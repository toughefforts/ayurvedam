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
$viewDoctorsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $viewDoctorsCssHref = admin_url('/assets/css/admin/doctor_management.css');
} else {
    $viewDoctorsCssHref = $isEmbeddedView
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

if (!function_exists('dm_build_image_url')) {
    function dm_build_image_url(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            return '';
        }

        if (preg_match('/^https?:\/\//i', $path)) {
            return $path;
        }

        $normalized = ltrim(str_replace('\\', '/', $path), '/');
        $publicPath = $normalized;

        if (
            $normalized !== ''
            && !preg_match('#^(?:uploads/|assets/)#i', $normalized)
            && preg_match('#\.(?:jpg|jpeg|png|webp|gif|avif)$#i', $normalized)
        ) {
            $publicPath = 'assets/images/doctors/treatments/' . $normalized;
        }

        if (function_exists('reception_url')) {
            return reception_url('/' . ltrim($publicPath, '/'));
        }

        if (function_exists('admin_url')) {
            return admin_url('/' . ltrim($publicPath, '/'));
        }

        return $publicPath;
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

if (!function_exists('dm_panel_session_prefix')) {
    function dm_panel_session_prefix(): string
    {
        $panelType = defined('PANEL_TYPE') ? strtolower(trim((string) PANEL_TYPE)) : 'admin';
        return $panelType === 'reception' ? 'reception_panel' : 'admin_panel';
    }
}

if (!function_exists('dm_view_search_term_session_key')) {
    function dm_view_search_term_session_key(): string
    {
        return dm_panel_session_prefix() . '_doctor_view_search_term';
    }
}

if (!function_exists('dm_store_view_search_term')) {
    function dm_store_view_search_term(string $searchTerm): void
    {
        $searchTerm = trim($searchTerm);

        if ($searchTerm === '') {
            unset($_SESSION[dm_view_search_term_session_key()]);
            return;
        }

        $_SESSION[dm_view_search_term_session_key()] = $searchTerm;
    }
}

if (!function_exists('dm_current_view_search_term')) {
    function dm_current_view_search_term(): string
    {
        return trim((string) ($_SESSION[dm_view_search_term_session_key()] ?? ''));
    }
}

if (!function_exists('dm_clear_view_search_term')) {
    function dm_clear_view_search_term(): void
    {
        unset($_SESSION[dm_view_search_term_session_key()]);
    }
}

if (!function_exists('dm_view_selected_doctor_session_key')) {
    function dm_view_selected_doctor_session_key(): string
    {
        return dm_panel_session_prefix() . '_selected_view_doctor_id';
    }
}

if (!function_exists('dm_store_view_selected_doctor_id')) {
    function dm_store_view_selected_doctor_id(string $doctorId): void
    {
        $doctorId = trim($doctorId);

        if ($doctorId === '') {
            unset($_SESSION[dm_view_selected_doctor_session_key()]);
            return;
        }

        $_SESSION[dm_view_selected_doctor_session_key()] = $doctorId;
    }
}

if (!function_exists('dm_current_view_selected_doctor_id')) {
    function dm_current_view_selected_doctor_id(): string
    {
        $doctorId = trim((string) ($_SESSION[dm_view_selected_doctor_session_key()] ?? ''));
        unset($_SESSION[dm_view_selected_doctor_session_key()]);
        return $doctorId;
    }
}

if (!function_exists('dm_clear_view_selected_doctor_id')) {
    function dm_clear_view_selected_doctor_id(): void
    {
        unset($_SESSION[dm_view_selected_doctor_session_key()]);
    }
}

if (!function_exists('dm_redirect_view_self')) {
    function dm_redirect_view_self(string $selectedDoctorId = '', ?string $searchTerm = null): void
    {
        $_SESSION['admin_panel_initial_section'] = 'doctors';
        $_SESSION['admin_panel_initial_feature'] = 'view-doctor';
        $_SESSION['reception_panel_initial_section'] = 'doctors';
        $_SESSION['reception_panel_initial_feature'] = 'view-doctor';

        if ($searchTerm !== null) {
            dm_store_view_search_term($searchTerm);
        }

        if ($selectedDoctorId !== '') {
            dm_store_view_selected_doctor_id($selectedDoctorId);
        } else {
            dm_clear_view_selected_doctor_id();
        }

        $target = dm_build_panel_target();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| View Doctors Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('dm_view_build_doctors_select_query')) {
    function dm_view_build_doctors_select_query(mysqli $conn, string $search = ''): array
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
            foreach (['name', 'department', 'availability', 'status'] as $col) {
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

if (!function_exists('dm_view_fetch_doctors')) {
    function dm_view_fetch_doctors(mysqli $conn, string $search = ''): array
    {
        $queryData = dm_view_build_doctors_select_query($conn, $search);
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

if (!function_exists('dm_view_find_doctor')) {
    function dm_view_find_doctor(mysqli $conn, string $doctorKey): ?array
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

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$postedPanelAction = trim((string) ($_POST['panel_action'] ?? ''));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_view_select') {
    $selectedId = dm_clean_string($_POST['doctor_id'] ?? '');
    dm_redirect_view_self($selectedId, dm_current_view_search_term());
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_view_clear') {
    dm_redirect_view_self('', dm_current_view_search_term());
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_view_search') {
    $searchTerm = dm_clean_string($_POST['doctor_search_term'] ?? '');
    dm_redirect_view_self('', $searchTerm);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_view_search_clear') {
    dm_clear_view_search_term();
    dm_redirect_view_self('', '');
}

$errorMessage = '';
$doctors = [];
$selectedDoctor = null;
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$searchTerm = dm_current_view_search_term();
$querySearchTerm = dm_clean_string($_GET['search'] ?? '');
$sessionSelectedDoctorId = dm_current_view_selected_doctor_id();
$querySelectedDoctorId = dm_clean_string($_GET['doctor_id'] ?? '');

if ($querySearchTerm !== '') {
    $searchTerm = $querySearchTerm;
    dm_store_view_search_term($searchTerm);
}

$selectedDoctorId = $sessionSelectedDoctorId !== '' ? $sessionSelectedDoctorId : $querySelectedDoctorId;

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;

if ($hasDatabaseConnection && dm_table_exists($conn, 'doctors')) {
    $doctors = dm_view_fetch_doctors($conn, $searchTerm);

    if ($selectedDoctorId !== '' && ctype_digit($selectedDoctorId)) {
        $selectedDoctor = dm_view_find_doctor($conn, $selectedDoctorId);

        if (!$selectedDoctor) {
            dm_clear_view_selected_doctor_id();
            $errorMessage = 'Selected doctor record was not found.';
        }
    }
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
    <title>View Doctors</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($viewDoctorsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page doctor-module-page">
    <div class="delete-patient-container doctor-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Doctor Management</p>
                <h1>View Doctors</h1>
                <p class="subtext">Search doctor records and view full doctor details.</p>
            </div>
            <div class="record-count">
                <span>Total Records</span>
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
                <input type="hidden" name="panel_action" value="doctor_view_search">
                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="doctor_search_term"
                        placeholder="Search by name, department, availability"
                        value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>
                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>
                    <button type="submit" name="panel_action" value="doctor_view_search_clear" class="btn btn-light" formnovalidate>
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Doctor Records</h2>
                <p>Select any doctor from the list below to view full details.</p>
            </div>

            <div class="table-responsive">
                <table class="patients-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-hashtag"></i>ID</th>
                            <th><i class="fa-solid fa-image"></i>Photo</th>
                            <th><i class="fa-solid fa-user-doctor"></i>Name</th>
                            <th><i class="fa-solid fa-briefcase"></i>Department</th>
                            <th><i class="fa-solid fa-clock"></i>Availability</th>
                            <th><i class="fa-solid fa-circle-info"></i>Status</th>
                            <th><i class="fa-solid fa-eye"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($doctors)): ?>
                            <?php foreach ($doctors as $doctor): ?>
                                <?php
                                    $doctorId = (int) ($doctor['id'] ?? 0);
                                    $statusValue = (string) ($doctor['status'] ?? 'inactive');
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
                                    <td data-label="Department"><?php echo htmlspecialchars((string) ($doctor['department'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Availability"><?php echo htmlspecialchars((string) ($doctor['availability'] ?? 'N/A'), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td data-label="Status">
                                        <span class="status-badge <?php echo htmlspecialchars(dm_status_class($statusValue), ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars(ucfirst($statusValue), ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td data-label="Action">
                                        <form method="POST" action="<?php echo htmlspecialchars(dm_build_panel_target(), ENT_QUOTES, 'UTF-8'); ?>" class="action-form">
                                            <input type="hidden" name="panel_action" value="doctor_view_select">
                                            <input type="hidden" name="doctor_id" value="<?php echo htmlspecialchars((string) $doctorId, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php if ($adminCsrfToken !== ''): ?>
                                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php endif; ?>
                                            <button type="submit" class="btn btn-primary action-btn" title="View Doctor" aria-label="View Doctor">
                                                <i class="fa-solid fa-eye"></i>
                                            </button>
                                        </form>
                                    </td>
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

        <?php if ($selectedDoctor): ?>
            <div class="section-card" data-doctor-view-selected-card>
                <div class="page-header">
                    <div>
                        <p class="kicker">Doctor Details</p>
                        <h2>View Doctor Profile</h2>
                        <p class="subtext">Full details for the selected doctor are shown below.</p>
                    </div>
                    <div class="id-preview">
                        <span>Doctor ID</span>
                        <strong><?php echo htmlspecialchars((string) ($selectedDoctor['id'] ?? '0'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </div>
                </div>

                <div class="form-actions" style="margin-bottom: 18px;">
                    <form method="POST" action="<?php echo htmlspecialchars(dm_build_panel_target(), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="panel_action" value="doctor_view_clear">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                        <?php endif; ?>
                        <button type="submit" class="btn btn-light">Close View</button>
                    </form>
                </div>

                <div class="view-patient-grid">
                    <div class="view-card">
                        <span class="view-label">Doctor Name</span>
                        <div class="view-value"><?php echo htmlspecialchars((string) ($selectedDoctor['name'] ?? 'Not available'), ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Availability</span>
                        <div class="view-value"><?php echo htmlspecialchars((string) ($selectedDoctor['availability'] ?? 'Not available'), ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Department</span>
                        <div class="view-value"><?php echo htmlspecialchars((string) ($selectedDoctor['department'] ?? 'Not available'), ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Status</span>
                        <div class="view-value">
                            <span class="status-badge <?php echo htmlspecialchars(dm_status_class((string) ($selectedDoctor['status'] ?? 'inactive')), ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars(ucfirst((string) ($selectedDoctor['status'] ?? 'inactive')), ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>
                    </div>

                    <div class="view-card">
                        <span class="view-label">Created At</span>
                        <div class="view-value"><?php echo htmlspecialchars(dm_format_date((string) ($selectedDoctor['created_at'] ?? null)), ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>

                    <div class="view-card doctor-image-view-card">
                        <span class="view-label">Doctor Image</span>
                        <div class="view-value">
                            <?php if (!empty($selectedDoctor['image_path'])): ?>
                                <?php $doctorImageUrl = dm_build_image_url((string) $selectedDoctor['image_path']); ?>
                                <?php if ($doctorImageUrl !== ''): ?>
                                    <?php $doctorName = trim((string) ($selectedDoctor['name'] ?? 'Selected doctor')); ?>
                                    <div class="doctor-image-preview">
                                        <img
                                            src="<?php echo htmlspecialchars($doctorImageUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                            alt="<?php echo htmlspecialchars('Photo of ' . ($doctorName !== '' ? $doctorName : 'selected doctor'), ENT_QUOTES, 'UTF-8'); ?>"
                                            loading="lazy"
                                        >
                                    </div>
                                    <a class="file-link" href="<?php echo htmlspecialchars($doctorImageUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">
                                        <i class="fa-solid fa-up-right-from-square"></i>
                                        Open full image
                                    </a>
                                <?php else: ?>
                                    Not available
                                <?php endif; ?>
                            <?php else: ?>
                                Not available
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$selectedDoctor && $selectedDoctorId !== '' && $errorMessage === ''): ?>
            <div class="section-card">
                <div class="empty-state">
                    <div class="empty-wrap">
                        <i class="fa-solid fa-user-doctor"></i>
                        <p>Selected doctor record was not found.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($selectedDoctor): ?>
<script>
(function () {
    const revealSelectedDoctorView = () => {
        const target = document.querySelector('[data-doctor-view-selected-card]');
        if (!target) {
            return;
        }

        const module = target.closest('[data-doctor-management]');
        const workspace = module ? module.querySelector('[data-doctor-workspace]') : null;
        const targetPanel = target.closest('[data-feature-panel]')
            || (module ? module.querySelector('[data-feature-panel="view-doctor"]') : null);
        const featureButtons = module ? Array.from(module.querySelectorAll('[data-doctor-planned-action]')) : [];

        if (workspace) {
            workspace.hidden = false;
        }

        if (module && targetPanel) {
            module.querySelectorAll('[data-feature-panel]').forEach((panel) => {
                panel.hidden = panel !== targetPanel;
            });
        }

        featureButtons.forEach((button) => {
            button.classList.toggle('is-active', (button.dataset.doctorPlannedAction || '') === 'View Doctor');
        });

        window.doctorManagementInitialFeature = 'view-doctor';
        if (typeof window.syncReceptionPanelFeature === 'function') {
            window.syncReceptionPanelFeature('doctors', 'view-doctor', { historyMode: 'replace' });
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
        window.setTimeout(scrollToTarget, 420);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', revealSelectedDoctorView, { once: true });
        return;
    }

    revealSelectedDoctorView();
})();
</script>
<?php endif; ?>
<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
