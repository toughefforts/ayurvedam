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
require_once __DIR__ . '/../../config/db.php';

/*
|--------------------------------------------------------------------------
| Asset Paths
|--------------------------------------------------------------------------
*/
$searchAppointmentsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $searchAppointmentsCssHref = admin_url('/assets/css/appointment/appointment_management.css');
} else {
    $searchAppointmentsCssHref = $isEmbeddedView
        ? 'assets/css/appointment/appointment_management.css'
        : '../../assets/css/appointment/appointment_management.css';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('sa_global_connection')) {
    function sa_global_connection(): ?mysqli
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
    $globalConn = sa_global_connection();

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

if (!function_exists('sa_clean_string')) {
    function sa_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('sa_display_value')) {
    function sa_display_value($value, string $fallback = 'N/A'): string
    {
        $text = trim((string) $value);
        return $text === '' ? $fallback : $text;
    }
}

if (!function_exists('sa_json_attribute')) {
    function sa_json_attribute(array $payload): string
    {
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        );

        return $json === false ? '{}' : $json;
    }
}

if (!function_exists('sa_same_page_url')) {
    function sa_same_page_url(): string
    {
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

        return $target;
    }
}

if (!function_exists('sa_table_exists')) {
    function sa_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('sa_get_table_columns')) {
    function sa_get_table_columns(mysqli $conn, string $tableName): array
    {
        $columns = [];

        if (!sa_table_exists($conn, $tableName)) {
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

if (!function_exists('sa_format_date')) {
    function sa_format_date(?string $value, string $fallback = 'N/A'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

if (!function_exists('sa_format_time')) {
    function sa_format_time(?string $value, string $fallback = 'N/A'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('sa_status_class')) {
    function sa_status_class(?string $status): string
    {
        $value = strtolower(trim((string) $status));

        if ($value === 'confirmed' || $value === 'approved') {
            return 'success';
        }

        if ($value === 'pending' || $value === '') {
            return 'warning';
        }

        if ($value === 'cancelled' || $value === 'rejected') {
            return 'danger';
        }

        return 'secondary';
    }
}

/*
|--------------------------------------------------------------------------
| Search Appointments Specific Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('sa_build_appointments_select_query')) {
    function sa_build_appointments_select_query(mysqli $conn, string $search = ''): array
    {
        $columns = sa_get_table_columns($conn, 'appointments');
        $selectParts = [];
        $allowedSelect = [
            'id',
            'appointment_token',
            'patient_id',
            'name',
            'email',
            'phone',
            'department',
            'doctor',
            'date',
            'time',
            'visit_type',
            'symptoms',
            'notes',
            'status',
            'document_name',
            'document_type',
            'document_id',
            'document_path',
            'created_at',
            'updated_at',
        ];

        foreach ($allowedSelect as $column) {
            if (in_array($column, $columns, true)) {
                $selectParts[] = "`{$column}`";
            }
        }

        if (empty($selectParts)) {
            $selectParts[] = '*';
        }

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `appointments`";
        $params = [];
        $types = '';

        if ($search !== '') {
            $searchableColumns = [];
            foreach (['appointment_token', 'patient_id', 'name', 'email', 'phone', 'department', 'doctor', 'status'] as $col) {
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
            $sql .= " ORDER BY `created_at` DESC, `id` DESC";
        } elseif (in_array('date', $columns, true) && in_array('time', $columns, true)) {
            $sql .= " ORDER BY `date` DESC, `time` DESC";
        } elseif (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` DESC";
        } else {
            $sql .= " ORDER BY 1 DESC";
        }

        return [
            'sql'   => $sql,
            'params'=> $params,
            'types' => $types,
        ];
    }
}

if (!function_exists('sa_fetch_appointments')) {
    function sa_fetch_appointments(mysqli $conn, string $search = ''): array
    {
        $queryData = sa_build_appointments_select_query($conn, $search);
        $stmt = mysqli_prepare($conn, $queryData['sql']);

        if (!$stmt) {
            return [];
        }

        if (!empty($queryData['params'])) {
            mysqli_stmt_bind_param($stmt, $queryData['types'], ...$queryData['params']);
        }

        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $appointments = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $appointments[] = $row;
            }
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $appointments;
    }
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$errorMessage = '';
$appointments = [];
$storedSearchTerm = sa_clean_string($_SESSION['admin_panel_appointment_search_term'] ?? '');
$searchTerm = sa_clean_string($_POST['appointment_search_term'] ?? ($_POST['search'] ?? ($_GET['search'] ?? $storedSearchTerm)));
$moduleActionUrl = sa_same_page_url();

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

if ($hasDatabaseConnection && sa_table_exists($conn, 'appointments')) {
    $appointments = sa_fetch_appointments($conn, $searchTerm);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = 'Appointments table is not available in the database.';
}
?>

<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Search Appointments</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($searchAppointmentsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
    <style>
        .appointment-module-page {
            padding: 20px;
            background: #f7f8fc;
            min-height: 100vh;
        }

        .appointment-module-container {
            max-width: 1280px;
            margin: 0 auto;
        }

        .page-header,
        .toolbar-card,
        .table-card,
        .section-card {
            background: #fff;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
            margin-bottom: 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
        }

        .kicker {
            margin: 0 0 8px;
            font-size: 13px;
            color: #64748b;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .08em;
        }

        .page-header h1,
        .table-header h2,
        .section-title {
            margin: 0 0 10px;
            color: #0f172a;
        }

        .subtext,
        .table-header p,
        .detail-preview-head p {
            margin: 0;
            color: #64748b;
            line-height: 1.6;
        }

        .record-count {
            min-width: 160px;
            text-align: center;
            background: #eff6ff;
            border-radius: 14px;
            padding: 16px;
        }

        .record-count span {
            display: block;
            color: #64748b;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .record-count strong {
            font-size: 30px;
            color: #0f172a;
        }

        .alert {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 14px 16px;
            border-radius: 12px;
            font-weight: 500;
        }

        .alert-danger {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .search-form {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: center;
            justify-content: space-between;
        }

        .search-box {
            flex: 1 1 500px;
            display: flex;
            align-items: center;
            gap: 10px;
            border: 1px solid #dbe2ea;
            border-radius: 12px;
            padding: 0 14px;
            background: #fff;
        }

        .search-box i {
            color: #64748b;
        }

        .search-box input {
            width: 100%;
            border: none;
            outline: none;
            padding: 14px 0;
            background: transparent;
            font-size: 14px;
        }

        .toolbar-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .btn {
            border: none;
            outline: none;
            border-radius: 12px;
            padding: 12px 16px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: #2563eb;
            color: #fff;
        }

        .btn-light {
            background: #e2e8f0;
            color: #0f172a;
        }

        .btn-info {
            background: #0ea5e9;
            color: #fff;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .appointments-table {
            width: 100%;
            border-collapse: collapse;
        }

        .appointments-table th,
        .appointments-table td {
            padding: 14px 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            vertical-align: middle;
        }

        .appointments-table th {
            background: #f8fafc;
            color: #334155;
            font-size: 14px;
        }

        .appointments-table th i {
            margin-right: 8px;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 90px;
            padding: 7px 12px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
        }

        .status-badge.success {
            background: #dcfce7;
            color: #166534;
        }

        .status-badge.warning {
            background: #fef3c7;
            color: #92400e;
        }

        .status-badge.danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-badge.secondary {
            background: #e2e8f0;
            color: #334155;
        }

        .action-group {
            display: flex;
            gap: 8px;
        }

        .action-btn {
            width: 42px;
            height: 42px;
            justify-content: center;
            padding: 0;
            border-radius: 12px;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px !important;
        }

        .empty-wrap i {
            font-size: 32px;
            color: #94a3b8;
            margin-bottom: 10px;
        }

        .empty-wrap p {
            margin: 0;
            color: #64748b;
        }

        .detail-preview-head {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            margin-bottom: 20px;
        }

        .detail-preview-meta {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .appointment-form .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            font-size: 13px;
            font-weight: 700;
            color: #334155;
        }

        .form-group input,
        .form-group textarea {
            width: 100%;
            border: 1px solid #dbe2ea;
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 14px;
            background: #f8fafc;
            color: #0f172a;
            resize: vertical;
            box-sizing: border-box;
        }

        .form-actions {
            margin-top: 18px;
            padding-top: 18px;
            border-top: 1px solid #e5e7eb;
        }

        .detail-preview-summary {
            margin: 0;
            color: #475569;
            font-weight: 500;
        }

        [hidden] {
            display: none !important;
        }

        @media (max-width: 768px) {
            .page-header,
            .detail-preview-head,
            .search-form {
                flex-direction: column;
                align-items: stretch;
            }

            .appointment-form .form-grid {
                grid-template-columns: 1fr;
            }

            .record-count {
                width: 100%;
            }
        }
    </style>
</head>
<body>
<?php endif; ?>

<div class="appointment-module-page" data-view-appointments-module>
    <div class="appointment-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Appointment Management</p>
                <h1>Search Appointments</h1>
                <p class="subtext">Search appointment records and eye icon par click karke full details niche dekho.</p>
            </div>
            <div class="record-count">
                <span>Total Records</span>
                <strong><?php echo count($appointments); ?></strong>
            </div>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <div class="toolbar-card">
            <form method="POST" action="<?php echo htmlspecialchars($moduleActionUrl, ENT_QUOTES, 'UTF-8'); ?>" class="search-form" autocomplete="off">
                <input type="hidden" name="requested_section" value="appointments">
                <input type="hidden" name="requested_appointment_feature" value="view-appointment">

                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="appointment_search_term"
                        placeholder="Search by token, patient ID, name, phone, email, department, doctor, status"
                        value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary" name="panel_action" value="appointment_search">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>

                    <button type="submit" class="btn btn-light" name="panel_action" value="appointment_search_clear">
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Appointment Records</h2>
                <p>Table me eye icon diya gaya hai. Eye icon par click karte hi selected appointment ka full preview niche open hoga.</p>
            </div>

            <div class="table-responsive">
                <table class="appointments-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-ticket"></i>Token ID</th>
                            <th><i class="fa-solid fa-user"></i>Name</th>
                            <th><i class="fa-solid fa-phone"></i>Phone</th>
                            <th><i class="fa-solid fa-building"></i>Department</th>
                            <th><i class="fa-solid fa-circle-info"></i>Status</th>
                            <th><i class="fa-solid fa-gears"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($appointments)): ?>
                            <?php foreach ($appointments as $appointment): ?>
                                <?php
                                    $appointmentToken = trim((string) ($appointment['appointment_token'] ?? ''));
                                    $appointmentPrimaryKey = trim((string) ($appointment['id'] ?? ''));
                                    $appointmentKey = $appointmentToken !== '' ? $appointmentToken : $appointmentPrimaryKey;

                                    $statusValue = (string) ($appointment['status'] ?? 'pending');
                                    $statusLabel = ucfirst(sa_display_value($statusValue, 'pending'));
                                    $statusClass = sa_status_class($statusValue);

                                    $nameDisplay = sa_display_value($appointment['name'] ?? '');
                                    $patientIdDisplay = sa_display_value($appointment['patient_id'] ?? '');
                                    $emailDisplay = sa_display_value($appointment['email'] ?? '');
                                    $phoneDisplay = sa_display_value($appointment['phone'] ?? '');
                                    $departmentDisplay = sa_display_value($appointment['department'] ?? '');
                                    $doctorDisplay = sa_display_value($appointment['doctor'] ?? '');
                                    $dateDisplay = sa_format_date((string) ($appointment['date'] ?? null));
                                    $timeDisplay = sa_format_time((string) ($appointment['time'] ?? null));
                                    $visitTypeDisplay = sa_display_value($appointment['visit_type'] ?? '');
                                    $symptomsDisplay = sa_display_value($appointment['symptoms'] ?? '', 'No symptoms provided');
                                    $notesDisplay = sa_display_value($appointment['notes'] ?? '', 'No notes added');
                                    $documentTypeDisplay = sa_display_value($appointment['document_type'] ?? '', 'No document type');
                                    $documentNameDisplay = sa_display_value($appointment['document_name'] ?? '', 'No document name');
                                    $documentIdDisplay = sa_display_value($appointment['document_id'] ?? '', 'No document ID');
                                    $documentPathDisplay = sa_display_value($appointment['document_path'] ?? '', 'No uploaded file');

                                    $createdAtRaw = trim((string) ($appointment['created_at'] ?? ''));
                                    $updatedAtRaw = trim((string) ($appointment['updated_at'] ?? ''));
                                    $createdAtDisplay = 'N/A';
                                    $updatedAtDisplay = 'N/A';

                                    if ($createdAtRaw !== '') {
                                        $createdAtTimestamp = strtotime($createdAtRaw);
                                        $createdAtDisplay = $createdAtTimestamp ? date('d M Y, h:i A', $createdAtTimestamp) : $createdAtRaw;
                                    }

                                    if ($updatedAtRaw !== '') {
                                        $updatedAtTimestamp = strtotime($updatedAtRaw);
                                        $updatedAtDisplay = $updatedAtTimestamp ? date('d M Y, h:i A', $updatedAtTimestamp) : $updatedAtRaw;
                                    }

                                    $documentLabel = 'No document';
                                    if (trim((string) ($appointment['document_name'] ?? '')) !== '') {
                                        $documentLabel = (string) $appointment['document_name'];
                                    } elseif (trim((string) ($appointment['document_type'] ?? '')) !== '') {
                                        $documentLabel = (string) $appointment['document_type'];
                                    }

                                    $previewPayload = [
                                        'appointmentKey'   => $appointmentKey,
                                        'appointmentToken' => $appointmentToken !== '' ? $appointmentToken : 'N/A',
                                        'appointmentId'    => sa_display_value($appointment['id'] ?? ''),
                                        'patientId'        => $patientIdDisplay,
                                        'patientName'      => $nameDisplay,
                                        'email'            => $emailDisplay,
                                        'phone'            => $phoneDisplay,
                                        'department'       => $departmentDisplay,
                                        'doctor'           => $doctorDisplay,
                                        'appointmentDate'  => $dateDisplay,
                                        'appointmentTime'  => $timeDisplay,
                                        'visitType'        => $visitTypeDisplay,
                                        'statusLabel'      => $statusLabel,
                                        'statusClass'      => $statusClass,
                                        'documentType'     => $documentTypeDisplay,
                                        'documentName'     => $documentNameDisplay,
                                        'documentId'       => $documentIdDisplay,
                                        'documentPath'     => $documentPathDisplay,
                                        'documentLabel'    => $documentLabel,
                                        'createdAt'        => $createdAtDisplay,
                                        'updatedAt'        => $updatedAtDisplay,
                                        'symptoms'         => $symptomsDisplay,
                                        'notes'            => $notesDisplay,
                                        'summaryText'      => 'Selected: ' . $nameDisplay . ' | Token: ' . ($appointmentToken !== '' ? $appointmentToken : 'N/A'),
                                    ];
                                ?>

                                <tr>
                                    <td data-label="Token ID">
                                        <?php echo htmlspecialchars($appointmentToken !== '' ? $appointmentToken : 'N/A', ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Name">
                                        <?php echo htmlspecialchars($nameDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Phone">
                                        <?php echo htmlspecialchars($phoneDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Department">
                                        <?php echo htmlspecialchars($departmentDisplay, ENT_QUOTES, 'UTF-8'); ?>
                                    </td>

                                    <td data-label="Status">
                                        <span class="status-badge <?php echo htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>

                                    <td data-label="Action">
                                        <div class="action-group">
                                            <button
                                                type="button"
                                                class="btn btn-info action-btn js-preview-btn"
                                                title="View Details"
                                                aria-label="View Details"
                                                aria-expanded="false"
                                                data-appointment-payload="<?php echo htmlspecialchars(sa_json_attribute($previewPayload), ENT_QUOTES, 'UTF-8'); ?>"
                                            >
                                                <i class="fa-solid fa-eye"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-calendar-xmark"></i>
                                        <p>No appointment records found.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="section-card appointment-details-panel" id="appointmentPreviewCard" hidden>
            <div class="detail-preview-head">
                <div>
                    <h2 class="section-title">
                        <i class="fa-solid fa-id-card-clip"></i>
                        Selected Appointment Details
                    </h2>
                    <p>Eye icon par click kiya hua record yahan show hoga.</p>
                </div>

                <div class="detail-preview-meta">
                    <span class="status-badge secondary" id="previewStatusBadge">Not selected</span>
                    <button type="button" class="btn btn-light" id="previewCloseBtn">
                        <i class="fa-solid fa-xmark"></i>
                        Close
                    </button>
                </div>
            </div>

            <div class="appointment-form">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Token ID</label>
                        <input type="text" readonly data-preview-field="appointmentToken">
                    </div>

                    <div class="form-group">
                        <label>Appointment ID</label>
                        <input type="text" readonly data-preview-field="appointmentId">
                    </div>

                    <div class="form-group">
                        <label>Patient ID</label>
                        <input type="text" readonly data-preview-field="patientId">
                    </div>

                    <div class="form-group">
                        <label>Patient Name</label>
                        <input type="text" readonly data-preview-field="patientName">
                    </div>

                    <div class="form-group">
                        <label>Email</label>
                        <input type="text" readonly data-preview-field="email">
                    </div>

                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" readonly data-preview-field="phone">
                    </div>

                    <div class="form-group">
                        <label>Department</label>
                        <input type="text" readonly data-preview-field="department">
                    </div>

                    <div class="form-group">
                        <label>Doctor</label>
                        <input type="text" readonly data-preview-field="doctor">
                    </div>

                    <div class="form-group">
                        <label>Appointment Date</label>
                        <input type="text" readonly data-preview-field="appointmentDate">
                    </div>

                    <div class="form-group">
                        <label>Appointment Time</label>
                        <input type="text" readonly data-preview-field="appointmentTime">
                    </div>

                    <div class="form-group">
                        <label>Visit Type</label>
                        <input type="text" readonly data-preview-field="visitType">
                    </div>

                    <div class="form-group">
                        <label>Status</label>
                        <input type="text" readonly data-preview-field="statusLabel">
                    </div>

                    <div class="form-group">
                        <label>Document Type</label>
                        <input type="text" readonly data-preview-field="documentType">
                    </div>

                    <div class="form-group">
                        <label>Document Name</label>
                        <input type="text" readonly data-preview-field="documentName">
                    </div>

                    <div class="form-group">
                        <label>Document ID</label>
                        <input type="text" readonly data-preview-field="documentId">
                    </div>

                    <div class="form-group">
                        <label>Uploaded File</label>
                        <input type="text" readonly data-preview-field="documentPath">
                    </div>

                    <div class="form-group">
                        <label>Created At</label>
                        <input type="text" readonly data-preview-field="createdAt">
                    </div>

                    <div class="form-group">
                        <label>Updated At</label>
                        <input type="text" readonly data-preview-field="updatedAt">
                    </div>

                    <div class="form-group full-width">
                        <label>Symptoms / Reason</label>
                        <textarea rows="4" readonly data-preview-field="symptoms"></textarea>
                    </div>

                    <div class="form-group full-width">
                        <label>Notes</label>
                        <textarea rows="4" readonly data-preview-field="notes"></textarea>
                    </div>
                </div>

                <div class="form-actions">
                    <p class="detail-preview-summary" id="previewSummary">
                        Eye icon par click karke selected appointment ka full detail yahan dekho.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const viewModule = document.querySelector('[data-view-appointments-module]');
    if (!viewModule) {
        return;
    }

    const previewCard = viewModule.querySelector('#appointmentPreviewCard');
    const previewStatusBadge = viewModule.querySelector('#previewStatusBadge');
    const previewSummary = viewModule.querySelector('#previewSummary');
    const closeBtn = viewModule.querySelector('#previewCloseBtn');
    const previewButtons = viewModule.querySelectorAll('.js-preview-btn');
    const previewFields = viewModule.querySelectorAll('[data-preview-field]');

    function scrollToViewTarget(element) {
        if (!element) {
            return;
        }

        if (typeof window.scrollAdminElementIntoView === 'function') {
            window.scrollAdminElementIntoView(element);
            return;
        }

        element.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
    }

    function setFieldValue(key, value) {
        const field = viewModule.querySelector('[data-preview-field="' + key + '"]');
        if (!field) return;
        field.value = value || '';
    }

    function resetExpandedStates() {
        previewButtons.forEach(function (btn) {
            btn.setAttribute('aria-expanded', 'false');
        });
    }

    previewButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            let payload = {};

            try {
                payload = JSON.parse(button.getAttribute('data-appointment-payload') || '{}');
            } catch (error) {
                payload = {};
            }

            previewFields.forEach(function (field) {
                const key = field.getAttribute('data-preview-field');
                setFieldValue(key, payload[key] || '');
            });

            previewStatusBadge.textContent = payload.statusLabel || 'N/A';
            previewStatusBadge.className = 'status-badge ' + (payload.statusClass || 'secondary');
            previewSummary.textContent = payload.summaryText || 'Appointment selected';

            previewCard.hidden = false;
            resetExpandedStates();
            button.setAttribute('aria-expanded', 'true');

            scrollToViewTarget(previewCard);
        });
    });

    if (closeBtn) {
        closeBtn.addEventListener('click', function () {
            previewCard.hidden = true;
            previewStatusBadge.textContent = 'Not selected';
            previewStatusBadge.className = 'status-badge secondary';
            previewSummary.textContent = 'Eye icon par click karke selected appointment ka full detail yahan dekho.';
            resetExpandedStates();
        });
    }
})();
</script>

<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
