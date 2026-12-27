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
require_once __DIR__ . '/../includes/upload_validation.php';

/*
|--------------------------------------------------------------------------
| Asset Paths
|--------------------------------------------------------------------------
*/
$editDoctorsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $editDoctorsCssHref = admin_url('/assets/css/admin/doctor_management.css');
} else {
    $editDoctorsCssHref = $isEmbeddedView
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

if (!function_exists('dm_old')) {
    function dm_old(string $key, string $default = ''): string
    {
        return htmlspecialchars((string) ($_POST[$key] ?? $default), ENT_QUOTES, 'UTF-8');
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

if (!function_exists('dm_build_edit_select_url')) {
    function dm_build_edit_select_url(int $doctorId): string
    {
        $doctorId = max(0, $doctorId);
        $panelType = defined('PANEL_TYPE') ? strtolower(trim((string) PANEL_TYPE)) : 'admin';

        if ($panelType === 'reception' && function_exists('reception_url')) {
            return reception_url('/reception_panel?section=doctors&feature=edit-doctor&doctor_id=' . rawurlencode((string) $doctorId));
        }

        return dm_build_panel_target();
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

if (!function_exists('dm_panel_session_prefix')) {
    function dm_panel_session_prefix(): string
    {
        $panelType = defined('PANEL_TYPE') ? strtolower(trim((string) PANEL_TYPE)) : 'admin';
        return $panelType === 'reception' ? 'reception_panel' : 'admin_panel';
    }
}

if (!function_exists('dm_edit_search_term_session_key')) {
    function dm_edit_search_term_session_key(): string
    {
        return dm_panel_session_prefix() . '_doctor_edit_search_term';
    }
}

if (!function_exists('dm_store_edit_search_term')) {
    function dm_store_edit_search_term(string $searchTerm): void
    {
        $searchTerm = trim($searchTerm);

        if ($searchTerm === '') {
            unset($_SESSION[dm_edit_search_term_session_key()]);
            return;
        }

        $_SESSION[dm_edit_search_term_session_key()] = $searchTerm;
    }
}

if (!function_exists('dm_current_edit_search_term')) {
    function dm_current_edit_search_term(): string
    {
        return trim((string) ($_SESSION[dm_edit_search_term_session_key()] ?? ''));
    }
}

if (!function_exists('dm_clear_edit_search_term')) {
    function dm_clear_edit_search_term(): void
    {
        unset($_SESSION[dm_edit_search_term_session_key()]);
    }
}

if (!function_exists('dm_edit_selected_doctor_session_key')) {
    function dm_edit_selected_doctor_session_key(): string
    {
        return dm_panel_session_prefix() . '_selected_edit_doctor_id';
    }
}

if (!function_exists('dm_store_edit_selected_doctor_id')) {
    function dm_store_edit_selected_doctor_id(string $doctorId): void
    {
        $doctorId = trim($doctorId);

        if ($doctorId === '') {
            unset($_SESSION[dm_edit_selected_doctor_session_key()]);
            return;
        }

        $_SESSION[dm_edit_selected_doctor_session_key()] = $doctorId;
    }
}

if (!function_exists('dm_current_edit_selected_doctor_id')) {
    function dm_current_edit_selected_doctor_id(): string
    {
        $doctorId = trim((string) ($_SESSION[dm_edit_selected_doctor_session_key()] ?? ''));
        unset($_SESSION[dm_edit_selected_doctor_session_key()]);
        return $doctorId;
    }
}

if (!function_exists('dm_clear_edit_selected_doctor_id')) {
    function dm_clear_edit_selected_doctor_id(): void
    {
        unset($_SESSION[dm_edit_selected_doctor_session_key()]);
    }
}

if (!function_exists('dm_redirect_same_page')) {
    function dm_redirect_same_page(string $selectedDoctorId = '', ?string $searchTerm = null): void
    {
        $_SESSION['admin_panel_initial_section'] = 'doctors';
        $_SESSION['admin_panel_initial_feature'] = 'edit-doctor';
        $_SESSION['reception_panel_initial_section'] = 'doctors';
        $_SESSION['reception_panel_initial_feature'] = 'edit-doctor';

        if ($searchTerm !== null) {
            dm_store_edit_search_term($searchTerm);
        }

        if ($selectedDoctorId !== '') {
            dm_store_edit_selected_doctor_id($selectedDoctorId);
        } else {
            dm_clear_edit_selected_doctor_id();
        }

        $target = dm_build_panel_target();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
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

if (!function_exists('dm_upload_doctor_image')) {
    function dm_upload_doctor_image(array $file): array
    {
        if (!isset($file['error']) || (int) $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [
                'success' => true,
                'message' => 'No image uploaded.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            return [
                'success' => false,
                'message' => 'Doctor image upload failed.',
                'filename' => '',
                'uploaded' => false,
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
                'uploaded' => false,
            ];
        }

        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            return [
                'success' => false,
                'message' => 'Image size must be less than 5MB.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        $imageMimes = [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
            'png' => ['image/png'], 'webp' => ['image/webp'],
        ];
        if (!upload_matches_allowed_mime($file, $imageMimes, 5 * 1024 * 1024)) {
            return [
                'success' => false,
                'message' => 'The uploaded file is not a valid doctor image.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        $uploadDir = dm_upload_dir();

        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            return [
                'success' => false,
                'message' => 'Doctor upload folder could not be created.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        $newFilename = 'doctor_' . bin2hex(random_bytes(16)) . '.' . $extension;
        $targetPath = $uploadDir . $newFilename;

        if (!move_uploaded_file((string) $file['tmp_name'], $targetPath)) {
            return [
                'success' => false,
                'message' => 'Doctor image could not be saved.',
                'filename' => '',
                'uploaded' => false,
            ];
        }

        return [
            'success' => true,
            'message' => 'Doctor image uploaded successfully.',
            'filename' => 'uploads/doctors/' . $newFilename,
            'uploaded' => true,
        ];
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
| Edit Doctors Specific Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('dm_edit_build_doctors_select_query')) {
    function dm_edit_build_doctors_select_query(mysqli $conn, string $search = ''): array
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

if (!function_exists('dm_edit_fetch_doctors')) {
    function dm_edit_fetch_doctors(mysqli $conn, string $search = ''): array
    {
        $queryData = dm_edit_build_doctors_select_query($conn, $search);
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

if (!function_exists('dm_edit_find_doctor')) {
    function dm_edit_find_doctor(mysqli $conn, string $doctorKey): ?array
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

if (!function_exists('dm_edit_build_update_data')) {
    function dm_edit_build_update_data(mysqli $conn, array $formData, string $imagePath, bool $replaceImage): array
    {
        $updateData = [];

        $columnMap = [
            'name' => $formData['name'],
            'availability' => $formData['availability'],
            'department' => $formData['department'],
            'status' => $formData['status'],
        ];

        foreach ($columnMap as $column => $value) {
            if (dm_column_exists($conn, 'doctors', $column)) {
                $updateData[$column] = $value;
            }
        }

        if ($replaceImage && dm_column_exists($conn, 'doctors', 'image_path')) {
            $updateData['image_path'] = $imagePath;
        }

        return $updateData;
    }
}

if (!function_exists('dm_edit_update_doctor')) {
    function dm_edit_update_doctor(mysqli $conn, int $doctorId, array $updateData): bool
    {
        if ($doctorId <= 0 || empty($updateData)) {
            return false;
        }

        $setParts = [];
        $types = '';
        $values = [];

        foreach ($updateData as $column => $value) {
            $setParts[] = "`" . str_replace('`', '``', $column) . "` = ?";
            $types .= 's';
            $values[] = (string) $value;
        }

        $types .= 'i';
        $values[] = $doctorId;

        $sql = "UPDATE `doctors` SET " . implode(', ', $setParts) . " WHERE `id` = ? LIMIT 1";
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

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$doctorList = [];
$selectedDoctor = null;
$postedPanelAction = trim((string) ($_POST['panel_action'] ?? ''));

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_edit_select') {
    $selectedId = dm_clean_string($_POST['doctor_id'] ?? '');
    dm_redirect_same_page($selectedId, dm_current_edit_search_term());
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_edit_clear') {
    dm_redirect_same_page('', dm_current_edit_search_term());
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_edit_search') {
    $searchTerm = dm_clean_string($_POST['doctor_search_term'] ?? '');
    dm_redirect_same_page('', $searchTerm);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'doctor_edit_search_clear') {
    dm_clear_edit_search_term();
    dm_redirect_same_page('', '');
}

$searchTerm = dm_current_edit_search_term();
$querySearchTerm = dm_clean_string($_GET['search'] ?? '');
$sessionSelectedDoctorId = dm_current_edit_selected_doctor_id();
$querySelectedDoctorId = dm_clean_string($_GET['doctor_id'] ?? '');

if ($querySearchTerm !== '') {
    $searchTerm = $querySearchTerm;
    dm_store_edit_search_term($searchTerm);
}

$selectedDoctorId = $sessionSelectedDoctorId !== '' ? $sessionSelectedDoctorId : $querySelectedDoctorId;

$flash = dm_get_flash('edit-doctor');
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
$isUpdateSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($panelAction === 'doctor_update');

if ($isUpdateSubmission) {
    $selectedDoctorId = dm_clean_string($_POST['doctor_id'] ?? '');
    $searchTerm = dm_clean_string($_POST['search'] ?? '');

    if (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } elseif (!dm_table_exists($conn, 'doctors')) {
        $errorMessage = 'Doctors table is not available in the database.';
    } else {
        $postedToken = trim((string) ($_POST['csrf_token'] ?? ''));

        if ($adminCsrfToken !== '' && $postedToken !== '' && !hash_equals($adminCsrfToken, $postedToken)) {
            $errorMessage = 'Invalid request token. Please refresh the page and try again.';
        } elseif ($selectedDoctorId === '' || !ctype_digit($selectedDoctorId)) {
            $errorMessage = 'Please select a valid doctor.';
        } else {
            $existingDoctor = dm_edit_find_doctor($conn, $selectedDoctorId);

            if (!$existingDoctor) {
                $errorMessage = 'Selected doctor was not found.';
            } else {
                $formData = [
                    'name' => dm_clean_string($_POST['name'] ?? ''),
                    'availability' => dm_clean_string($_POST['availability'] ?? ''),
                    'department' => dm_clean_string($_POST['department'] ?? ''),
                    'status' => strtolower(dm_clean_string($_POST['status'] ?? 'active')),
                ];

                $allowedStatus = ['active', 'inactive'];

                if (
                    $formData['name'] === '' ||
                    $formData['availability'] === '' ||
                    $formData['department'] === ''
                ) {
                    $errorMessage = 'Please fill all required fields.';
                } elseif (!in_array($formData['status'], $allowedStatus, true)) {
                    $errorMessage = 'Invalid doctor status selected.';
                } else {
                    $upload = dm_upload_doctor_image($_FILES['image_path'] ?? []);

                    if (!$upload['success']) {
                        $errorMessage = $upload['message'];
                    } else {
                        $replaceImage = (bool) ($upload['uploaded'] ?? false);
                        $newImagePath = $replaceImage ? (string) $upload['filename'] : (string) ($existingDoctor['image_path'] ?? '');

                        $updateData = dm_edit_build_update_data($conn, $formData, $newImagePath, $replaceImage);

                        if (empty($updateData)) {
                            if ($replaceImage) {
                                dm_delete_uploaded_image((string) $upload['filename']);
                            }
                            $errorMessage = 'No matching database columns found in doctors table.';
                        } else {
                            mysqli_begin_transaction($conn);

                            try {
                                $updateSuccess = dm_edit_update_doctor($conn, (int) $selectedDoctorId, $updateData);

                                if (!$updateSuccess) {
                                    throw new RuntimeException('Update failed.');
                                }

                                mysqli_commit($conn);

                                if ($replaceImage && !empty($existingDoctor['image_path'])) {
                                    dm_delete_uploaded_image((string) $existingDoctor['image_path']);
                                }

                                dm_set_flash('success', 'Doctor updated successfully.', 'edit-doctor');
                                dm_redirect_same_page($selectedDoctorId, $searchTerm);
                            } catch (Throwable $e) {
                                mysqli_rollback($conn);

                                if ($replaceImage) {
                                    dm_delete_uploaded_image((string) $upload['filename']);
                                }

                                $errorMessage = 'Doctor data could not be updated in the database.';
                            }
                        }
                    }
                }
            }
        }
    }

    if ($errorMessage !== '') {
        dm_set_flash('error', $errorMessage, 'edit-doctor');
        dm_redirect_same_page($selectedDoctorId, $searchTerm);
    }
}

if ($hasDatabaseConnection && dm_table_exists($conn, 'doctors')) {
    $doctorList = dm_edit_fetch_doctors($conn, $searchTerm);

    if ($selectedDoctorId !== '' && ctype_digit($selectedDoctorId)) {
        $selectedDoctor = dm_edit_find_doctor($conn, $selectedDoctorId);

        if (!$selectedDoctor) {
            dm_clear_edit_selected_doctor_id();
            $errorMessage = 'Selected doctor record was not found.';
        }
    }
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
    <title>Edit Doctors</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($editDoctorsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page doctor-module-page">
    <div class="delete-patient-container doctor-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Doctor Management</p>
                <h1>Edit Doctors</h1>
                <p class="subtext">Search doctor records, select a doctor, and update details safely.</p>
            </div>
            <div class="record-count">
                <span>Total Records</span>
                <strong><?php echo count($doctorList); ?></strong>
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
                <input type="hidden" name="panel_action" value="doctor_edit_search">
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
                    <button type="submit" name="panel_action" value="doctor_edit_search_clear" class="btn btn-light" formnovalidate>
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Doctor Records</h2>
                <p>Select a doctor from the list below to edit details.</p>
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
                            <th><i class="fa-solid fa-pen-to-square"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($doctorList)): ?>
                            <?php foreach ($doctorList as $doctor): ?>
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
                                        <?php if (defined('PANEL_TYPE') && PANEL_TYPE === 'reception' && function_exists('reception_url')): ?>
                                            <a
                                                href="<?php echo htmlspecialchars(dm_build_edit_select_url($doctorId), ENT_QUOTES, 'UTF-8'); ?>"
                                                class="btn btn-primary action-btn"
                                                title="Edit Doctor"
                                                aria-label="Edit Doctor"
                                            >
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </a>
                                        <?php else: ?>
                                            <form method="POST" action="<?php echo htmlspecialchars(dm_build_panel_target(), ENT_QUOTES, 'UTF-8'); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="doctor_edit_select">
                                                <input type="hidden" name="doctor_id" value="<?php echo htmlspecialchars((string) $doctorId, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php endif; ?>
                                                <button type="submit" class="btn btn-primary action-btn" title="Edit Doctor" aria-label="Edit Doctor">
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                </button>
                                            </form>
                                        <?php endif; ?>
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
            <div class="section-card" data-doctor-edit-selected-card>
                <div class="page-header">
                    <div>
                        <p class="kicker">Edit Workspace</p>
                        <h2>Edit Doctor Details</h2>
                        <p class="subtext">Update the selected doctor information below.</p>
                    </div>
                    <div class="id-preview">
                        <span>Doctor ID</span>
                        <strong><?php echo htmlspecialchars((string) ($selectedDoctor['id'] ?? '0'), ENT_QUOTES, 'UTF-8'); ?></strong>
                    </div>
                </div>

                <form class="doctor-form" action="<?php echo htmlspecialchars(dm_build_panel_target(), ENT_QUOTES, 'UTF-8'); ?>" method="POST" enctype="multipart/form-data" novalidate autocomplete="off">
                    <input type="hidden" name="doctor_id" value="<?php echo htmlspecialchars((string) ($selectedDoctor['id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>">
                    <input type="hidden" name="requested_section" value="doctors">
                    <input type="hidden" name="requested_doctor_feature" value="edit-doctor">
                    <?php if ($adminCsrfToken !== ''): ?>
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php endif; ?>

                    <div class="form-grid">
                        <div class="form-group">
                            <label for="name">Doctor Name *</label>
                            <input
                                type="text"
                                id="name"
                                name="name"
                                value="<?php echo htmlspecialchars((string) ($_POST['name'] ?? ($selectedDoctor['name'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="availability">Availability *</label>
                            <input
                                type="text"
                                id="availability"
                                name="availability"
                                value="<?php echo htmlspecialchars((string) ($_POST['availability'] ?? ($selectedDoctor['availability'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                                placeholder="e.g. Mon-Fri"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="department">Department *</label>
                            <input
                                type="text"
                                id="department"
                                name="department"
                                value="<?php echo htmlspecialchars((string) ($_POST['department'] ?? ($selectedDoctor['department'] ?? '')), ENT_QUOTES, 'UTF-8'); ?>"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="status">Status *</label>
                            <select id="status" name="status" required>
                                <?php $currentStatus = strtolower((string) ($_POST['status'] ?? ($selectedDoctor['status'] ?? 'active'))); ?>
                                <?php foreach (['active', 'inactive'] as $option): ?>
                                    <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $currentStatus === $option ? 'selected' : ''; ?>>
                                        <?php echo ucfirst($option); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="image_path">Replace Doctor Image</label>
                            <input type="file" id="image_path" name="image_path" accept=".jpg,.jpeg,.png,.webp">
                            <small>Allowed: JPG, JPEG, PNG, WEBP. Max 5MB.</small>
                            <?php if (!empty($selectedDoctor['image_path'])): ?>
                                <?php $currentDoctorImageUrl = dm_build_image_url((string) $selectedDoctor['image_path']); ?>
                                <?php if ($currentDoctorImageUrl !== ''): ?>
                                    <div class="doctor-image-preview doctor-image-preview--compact">
                                        <img
                                            src="<?php echo htmlspecialchars($currentDoctorImageUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                            alt="<?php echo htmlspecialchars('Photo of ' . (string) ($selectedDoctor['name'] ?? 'selected doctor'), ENT_QUOTES, 'UTF-8'); ?>"
                                            loading="lazy"
                                        >
                                    </div>
                                <?php endif; ?>
                                <small class="current-file">Current image: <?php echo htmlspecialchars((string) $selectedDoctor['image_path'], ENT_QUOTES, 'UTF-8'); ?></small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" name="panel_action" value="doctor_edit_clear" class="btn btn-light" formnovalidate>
                            Cancel
                        </button>
                        <button type="submit" name="panel_action" value="doctor_update" class="btn btn-primary">
                            <i class="fa-solid fa-floppy-disk"></i>
                            Update Doctor
                        </button>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <?php if (!$selectedDoctor && $selectedDoctorId !== '' && empty($errorMessage)): ?>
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
    const revealSelectedDoctorForm = () => {
        const target = document.querySelector('[data-doctor-edit-selected-card]');
        if (!target) {
            return;
        }

        const module = target.closest('[data-doctor-management]');
        const workspace = module ? module.querySelector('[data-doctor-workspace]') : null;
        const targetPanel = target.closest('[data-feature-panel]')
            || (module ? module.querySelector('[data-feature-panel="edit-doctor"]') : null);
        const featureButtons = module ? Array.from(module.querySelectorAll('[data-doctor-planned-action]')) : [];
        const firstField = target.querySelector('input:not([type="hidden"]), select, textarea');

        if (workspace) {
            workspace.hidden = false;
        }

        if (module && targetPanel) {
            module.querySelectorAll('[data-feature-panel]').forEach((panel) => {
                panel.hidden = panel !== targetPanel;
            });
        }

        featureButtons.forEach((button) => {
            button.classList.toggle('is-active', (button.dataset.doctorPlannedAction || '') === 'Edit Doctor');
        });

        window.doctorManagementInitialFeature = 'edit-doctor';
        if (typeof window.syncReceptionPanelFeature === 'function') {
            window.syncReceptionPanelFeature('doctors', 'edit-doctor', { historyMode: 'replace' });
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

        if (firstField && typeof firstField.focus === 'function') {
            window.setTimeout(() => {
                try {
                    firstField.focus({ preventScroll: true });
                } catch (error) {
                    firstField.focus();
                }
            }, 180);
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', revealSelectedDoctorForm, { once: true });
        return;
    }

    revealSelectedDoctorForm();
})();
</script>
<?php endif; ?>
<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
