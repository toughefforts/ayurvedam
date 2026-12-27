<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$viewPatientsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $viewPatientsCssHref = admin_url('/assets/css/admin/patient_management.css');
} else {
    $viewPatientsCssHref = $isEmbeddedView
        ? 'assets/css/admin/patient_management.css'
        : '../assets/css/admin/patient_management.css';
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
if (!function_exists('pm_global_connection')) {
    function pm_global_connection(): ?mysqli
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
    $globalConn = pm_global_connection();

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
if (!function_exists('pm_clean_string')) {
    function pm_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('pm_escape')) {
    function pm_escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('pm_table_exists')) {
    function pm_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('pm_get_table_columns')) {
    function pm_get_table_columns(mysqli $conn, string $tableName): array
    {
        $columns = [];

        if (!pm_table_exists($conn, $tableName)) {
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

if (!function_exists('pm_column_exists')) {
    function pm_column_exists(mysqli $conn, string $tableName, string $columnName): bool
    {
        static $cache = [];

        if (!isset($cache[$tableName])) {
            $cache[$tableName] = pm_get_table_columns($conn, $tableName);
        }

        return in_array($columnName, $cache[$tableName], true);
    }
}

if (!function_exists('pm_get_patient_primary_key')) {
    function pm_get_patient_primary_key(mysqli $conn): string
    {
        if (pm_column_exists($conn, 'patients', 'id')) {
            return 'id';
        }

        if (pm_column_exists($conn, 'patients', 'patient_id')) {
            return 'patient_id';
        }

        return 'id';
    }
}

if (!function_exists('pm_get_patient_status_column')) {
    function pm_get_patient_status_column(mysqli $conn): string
    {
        if (pm_column_exists($conn, 'patients', 'approval_status')) {
            return 'approval_status';
        }

        if (pm_column_exists($conn, 'patients', 'status')) {
            return 'status';
        }

        if (pm_column_exists($conn, 'patients', 'is_approved')) {
            return 'is_approved';
        }

        return '';
    }
}

if (!function_exists('pm_format_status')) {
    function pm_format_status(array $patient, string $statusColumn): string
    {
        if ($statusColumn === 'is_approved') {
            return ((string) ($patient['is_approved'] ?? '0') === '1') ? 'approved' : 'pending';
        }

        $status = strtolower(trim((string) ($patient[$statusColumn] ?? 'pending')));
        return $status !== '' ? $status : 'pending';
    }
}

if (!function_exists('pm_get_all_patients')) {
    function pm_get_all_patients(mysqli $conn): array
    {
        if (!pm_table_exists($conn, 'patients')) {
            return [];
        }

        $orderBy = pm_column_exists($conn, 'patients', 'id') ? '`id`' : '1 DESC';
        $sql = "SELECT * FROM `patients` ORDER BY {$orderBy}";
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            return [];
        }

        $patients = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $patients[] = $row;
        }

        mysqli_free_result($result);
        return $patients;
    }
}

if (!function_exists('pm_find_patient_by_id')) {
    function pm_find_patient_by_id(mysqli $conn, string $primaryKeyColumn, mixed $id): ?array
    {
        if (!pm_table_exists($conn, 'patients')) {
            return null;
        }

        $safePrimaryKey = str_replace('`', '``', $primaryKeyColumn);
        $sql = "SELECT * FROM `patients` WHERE `{$safePrimaryKey}` = ? LIMIT 1";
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

        $patient = null;
        if ($result && $row = mysqli_fetch_assoc($result)) {
            $patient = $row;
        }

        mysqli_stmt_close($stmt);
        return $patient;
    }
}

if (!function_exists('pm_human_label')) {
    function pm_human_label(string $field): string
    {
        $map = [
            'ayur_id' => 'Ayur ID',
            'name' => 'Full Name',
            'nationality' => 'Nationality',
            'gender' => 'Gender',
            'dob' => 'Date of Birth',
            'phone' => 'Phone',
            'email' => 'Email',
            'address' => 'Address',
            'city' => 'City',
            'state' => 'State',
            'pincode' => 'Pincode',
            'blood_group' => 'Blood Group',
            'marital_status' => 'Marital Status',
            'occupation' => 'Occupation',
            'emergency_contact' => 'Emergency Contact',
            'identity_type' => 'Identity Type',
            'identity_number' => 'Identity Number',
            'identity_file' => 'Identity File',
            'approval_status' => 'Approval Status',
            'status' => 'Status',
            'created_at' => 'Created At',
            'updated_at' => 'Updated At',
        ];

        if (isset($map[$field])) {
            return $map[$field];
        }

        return ucwords(str_replace('_', ' ', $field));
    }
}

if (!function_exists('pm_display_value')) {
    function pm_display_value(mixed $value): string
    {
        if ($value === null) {
            return 'N/A';
        }

        $value = trim((string) $value);
        return $value !== '' ? $value : 'N/A';
    }
}

if (!function_exists('pm_view_panel_target')) {
    function pm_view_panel_target(): string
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

if (!function_exists('pm_view_selected_patient_session_key')) {
    function pm_view_selected_patient_session_key(): string
    {
        return 'admin_panel_selected_view_patient_id';
    }
}

if (!function_exists('pm_store_view_selected_patient_id')) {
    function pm_store_view_selected_patient_id(string $patientId): void
    {
        $patientId = trim($patientId);

        if ($patientId === '') {
            unset($_SESSION[pm_view_selected_patient_session_key()]);
            return;
        }

        $_SESSION[pm_view_selected_patient_session_key()] = $patientId;
    }
}

if (!function_exists('pm_current_view_selected_patient_id')) {
    function pm_current_view_selected_patient_id(): string
    {
        $patientId = trim((string) ($_SESSION[pm_view_selected_patient_session_key()] ?? ''));
        unset($_SESSION[pm_view_selected_patient_session_key()]);
        return $patientId;
    }
}

if (!function_exists('pm_clear_view_selected_patient_id')) {
    function pm_clear_view_selected_patient_id(): void
    {
        unset($_SESSION[pm_view_selected_patient_session_key()]);
    }
}

if (!function_exists('pm_redirect_view_self')) {
    function pm_redirect_view_self(string $selectedPatientId = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'view-patient';

        if ($selectedPatientId !== '') {
            pm_store_view_selected_patient_id($selectedPatientId);
        } else {
            pm_clear_view_selected_patient_id();
        }

        $target = pm_view_panel_target();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
    }
}

/*
|--------------------------------------------------------------------------
| Page Data
|--------------------------------------------------------------------------
*/
$postedPanelAction = pm_clean_string($_POST['panel_action'] ?? '');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'patient_view_select') {
    $selectedId = pm_clean_string($_POST['patient_id'] ?? ($_POST['id'] ?? ''));
    pm_redirect_view_self($selectedId);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postedPanelAction === 'patient_view_clear') {
    pm_redirect_view_self();
}

$errorMessage = '';
$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$patientTableExists = $hasDatabaseConnection && pm_table_exists($conn, 'patients');

$primaryKeyColumn = $patientTableExists ? pm_get_patient_primary_key($conn) : 'id';
$statusColumn = $patientTableExists ? pm_get_patient_status_column($conn) : '';

$postedViewId = pm_clean_string($_POST['id'] ?? '');
$sessionViewId = pm_current_view_selected_patient_id();
$queryViewId = pm_clean_string($_GET['id'] ?? '');
$viewId = '';

if ($postedViewId !== '') {
    $viewId = $postedViewId;
} elseif ($sessionViewId !== '') {
    $viewId = $sessionViewId;
} elseif ($queryViewId !== '') {
    $viewId = $queryViewId;
}

$selectedPatient = null;

if ($patientTableExists && $viewId !== '') {
    $selectedPatient = pm_find_patient_by_id($conn, $primaryKeyColumn, $viewId);

    if (!$selectedPatient) {
        pm_clear_view_selected_patient_id();
        $errorMessage = 'Selected patient not found.';
    }
}

$patientsList = $patientTableExists ? pm_get_all_patients($conn) : [];

/*
|--------------------------------------------------------------------------
| File URL Helper
|--------------------------------------------------------------------------
*/
if (!function_exists('pm_identity_file_url')) {
    function pm_identity_file_url(string $filename): string
    {
        $filename = trim($filename);
        if ($filename === '') {
            return '';
        }

        if (function_exists('admin_url')) {
            return admin_url('/others/secure_upload.php?type=identity&file=' . rawurlencode($filename));
        }

        return '../others/secure_upload.php?type=identity&file=' . rawurlencode($filename);
    }
}
?>
<?php if (defined('PM_PROCESS_ONLY') && PM_PROCESS_ONLY): ?>
<?php return; ?>
<?php endif; ?>
<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Patients</title>
    <link rel="stylesheet" href="<?php echo pm_escape($viewPatientsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo pm_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>
    <div class="add-patient-page">
        <div class="add-patient-container">

            <div class="page-header">
                <div>
                    <p class="kicker">Patient Management</p>
                    <h1>View Patients</h1>
                    <p class="subtext">Patients list dekho aur eye icon par click karke same page par patient ki full details view karo.</p>
                </div>
                <div class="id-preview">
                    <span>Total Patients</span>
                    <strong><?php echo pm_escape((string) count($patientsList)); ?></strong>
                </div>
            </div>

            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-danger">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <span><?php echo pm_escape($errorMessage); ?></span>
                </div>
            <?php endif; ?>

            <div class="section-card">
                <h2 class="section-title">All Patients</h2>

                <?php if (!$hasDatabaseConnection): ?>
                    <div class="empty-state">Database connection not available.</div>
                <?php elseif (!$patientTableExists): ?>
                    <div class="empty-state">Patients table not found in database.</div>
                <?php elseif (empty($patientsList)): ?>
                    <div class="empty-state">No patients found.</div>
                <?php else: ?>
                    <div class="patients-table-wrap">
                        <table class="patients-table">
                            <thead>
                                <tr>
                                    <th>Ayur ID</th>
                                    <th>Name</th>
                                    <th>Mobile No</th>
                                    <th>Email</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($patientsList as $row): ?>
                                    <?php
                                        $rowId = (string) ($row[$primaryKeyColumn] ?? '');
                                        $statusValue = pm_format_status($row, $statusColumn);

                                        $statusClass = 'status-pending';
                                        if ($statusValue === 'approved') {
                                            $statusClass = 'status-approved';
                                        } elseif ($statusValue === 'rejected') {
                                            $statusClass = 'status-rejected';
                                        }
                                    ?>
                                    <tr>
                                        <td><?php echo pm_escape($row['ayur_id'] ?? 'N/A'); ?></td>
                                        <td><?php echo pm_escape($row['name'] ?? 'N/A'); ?></td>
                                        <td><?php echo pm_escape($row['phone'] ?? 'N/A'); ?></td>
                                        <td><?php echo pm_escape($row['email'] ?? 'N/A'); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo pm_escape($statusClass); ?>">
                                                <?php echo pm_escape(ucfirst($statusValue)); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <form method="POST" action="<?php echo pm_escape(pm_view_panel_target()); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="patient_view_select">
                                                <input type="hidden" name="patient_id" value="<?php echo pm_escape($rowId); ?>">
                                                <?php if (!empty($GLOBALS['csrfToken']) || !empty($_SESSION['admin_csrf'])): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo pm_escape((string) ($GLOBALS['csrfToken'] ?? $_SESSION['admin_csrf'] ?? '')); ?>">
                                                <?php endif; ?>
                                                <button
                                                    type="submit"
                                                    class="action-btn"
                                                    title="View Patient"
                                                    aria-label="View Patient"
                                                >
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

            <?php if ($selectedPatient): ?>
                <div class="section-card" data-view-selected-card>
                    <div class="page-header" style="margin-bottom: 22px; padding-bottom: 18px;">
                        <div>
                            <p class="kicker">View Selected Patient</p>
                            <h2>Patient Details</h2>
                            <p class="subtext">Jo patient eye icon se select kiya gaya hai uski full details niche show ho rahi hain.</p>
                        </div>
                        <div class="id-preview">
                            <span>Ayur ID</span>
                            <strong><?php echo pm_escape($selectedPatient['ayur_id'] ?? 'N/A'); ?></strong>
                        </div>
                    </div>

                    <div class="view-patient-grid">
                        <?php
                        $preferredFields = [
                            'ayur_id',
                            'name',
                            'nationality',
                            'gender',
                            'dob',
                            'phone',
                            'email',
                            'address',
                            'city',
                            'state',
                            'pincode',
                            'blood_group',
                            'marital_status',
                            'occupation',
                            'emergency_contact',
                            'identity_type',
                            'identity_number',
                            'identity_file',
                            'approval_status',
                            'status',
                            'created_at',
                            'updated_at',
                        ];

                        foreach ($preferredFields as $field):
                            if (!array_key_exists($field, $selectedPatient)) {
                                continue;
                            }

                            if ($field === 'status' && array_key_exists('approval_status', $selectedPatient)) {
                                continue;
                            }

                            if ($field === 'approval_status' || $field === 'status') {
                                $rawStatus = pm_format_status($selectedPatient, array_key_exists('approval_status', $selectedPatient) ? 'approval_status' : (array_key_exists('status', $selectedPatient) ? 'status' : ''));
                                $statusClass = 'status-pending';
                                if ($rawStatus === 'approved') {
                                    $statusClass = 'status-approved';
                                } elseif ($rawStatus === 'rejected') {
                                    $statusClass = 'status-rejected';
                                }
                                ?>
                                <div class="view-card">
                                    <span class="view-label"><?php echo pm_escape(pm_human_label($field)); ?></span>
                                    <div class="view-value">
                                        <span class="status-badge <?php echo pm_escape($statusClass); ?>">
                                            <?php echo pm_escape(ucfirst($rawStatus)); ?>
                                        </span>
                                    </div>
                                </div>
                                <?php
                                continue;
                            }

                            if ($field === 'identity_file'):
                                $fileName = trim((string) ($selectedPatient[$field] ?? ''));
                                ?>
                                <div class="view-card">
                                    <span class="view-label"><?php echo pm_escape(pm_human_label($field)); ?></span>
                                    <div class="view-value">
                                        <?php if ($fileName !== ''): ?>
                                            <a
                                                class="file-link"
                                                href="<?php echo pm_escape(pm_identity_file_url($fileName)); ?>"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                <i class="fa-solid fa-file-lines"></i>
                                                <?php echo pm_escape($fileName); ?>
                                            </a>
                                        <?php else: ?>
                                            N/A
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php
                                continue;
                            endif;
                            ?>
                            <div class="view-card">
                                <span class="view-label"><?php echo pm_escape(pm_human_label($field)); ?></span>
                                <div class="view-value"><?php echo nl2br(pm_escape(pm_display_value($selectedPatient[$field] ?? ''))); ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="form-actions">
                        <form method="POST" action="<?php echo pm_escape(pm_view_panel_target()); ?>" class="inline-reset-form">
                            <input type="hidden" name="panel_action" value="patient_view_clear">
                            <?php if (!empty($GLOBALS['csrfToken']) || !empty($_SESSION['admin_csrf'])): ?>
                                <input type="hidden" name="csrf_token" value="<?php echo pm_escape((string) ($GLOBALS['csrfToken'] ?? $_SESSION['admin_csrf'] ?? '')); ?>">
                            <?php endif; ?>
                            <button type="submit" class="btn btn-light">
                                <i class="fa-solid fa-list"></i>
                                Back to List
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
<?php if ($selectedPatient): ?>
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

