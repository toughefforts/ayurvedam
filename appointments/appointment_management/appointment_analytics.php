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
$appointmentAnalyticsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $appointmentAnalyticsCssHref = admin_url('/assets/css/appointment/appointment_management.css');
} else {
    $appointmentAnalyticsCssHref = $isEmbeddedView
        ? 'assets/css/appointment/appointment_management.css'
        : '../../assets/css/appointment/appointment_management.css';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('aa_global_connection')) {
    function aa_global_connection(): ?mysqli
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
    $globalConn = aa_global_connection();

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

if (!function_exists('aa_clean_string')) {
    function aa_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('aa_display_value')) {
    function aa_display_value($value, string $fallback = 'N/A'): string
    {
        $text = trim((string) $value);
        return $text === '' ? $fallback : $text;
    }
}

if (!function_exists('aa_table_exists')) {
    function aa_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('aa_get_table_columns')) {
    function aa_get_table_columns(mysqli $conn, string $tableName): array
    {
        $columns = [];

        if (!aa_table_exists($conn, $tableName)) {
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

if (!function_exists('aa_same_page_url')) {
    function aa_same_page_url(string $feature = ''): string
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

if (!function_exists('aa_format_date')) {
    function aa_format_date(?string $value, string $fallback = 'N/A'): string
    {
        if (!$value) {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

if (!function_exists('aa_status_class')) {
    function aa_status_class(?string $status): string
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

if (!function_exists('aa_normalize_status')) {
    function aa_normalize_status(?string $status): string
    {
        $value = strtolower(trim((string) $status));

        if ($value === 'approved') {
            return 'confirmed';
        }

        if ($value === 'rejected') {
            return 'cancelled';
        }

        if ($value === '') {
            return 'pending';
        }

        return $value;
    }
}

if (!function_exists('aa_fetch_appointments')) {
    function aa_fetch_appointments(mysqli $conn, string $fromDate = '', string $toDate = ''): array
    {
        $columns = aa_get_table_columns($conn, 'appointments');
        if (empty($columns)) {
            return [];
        }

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
        $conditions = [];
        $params = [];
        $types = '';

        if ($fromDate !== '' && in_array('date', $columns, true)) {
            $conditions[] = "`date` >= ?";
            $params[] = $fromDate;
            $types .= 's';
        }

        if ($toDate !== '' && in_array('date', $columns, true)) {
            $conditions[] = "`date` <= ?";
            $params[] = $toDate;
            $types .= 's';
        }

        if (!empty($conditions)) {
            $sql .= " WHERE " . implode(' AND ', $conditions);
        }

        if (in_array('created_at', $columns, true) && in_array('id', $columns, true)) {
            $sql .= " ORDER BY `created_at` DESC, `id` DESC";
        } elseif (in_array('date', $columns, true) && in_array('time', $columns, true)) {
            $sql .= " ORDER BY `date` DESC, `time` DESC";
        } elseif (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` DESC";
        }

        $stmt = mysqli_prepare($conn, $sql);
        if (!$stmt) {
            return [];
        }

        if (!empty($params)) {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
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

if (!function_exists('aa_build_analytics')) {
    function aa_build_analytics(array $appointments): array
    {
        $today = date('Y-m-d');

        $summary = [
            'totalAppointments' => count($appointments),
            'todayAppointments' => 0,
            'upcomingAppointments' => 0,
            'pastAppointments' => 0,
            'confirmedAppointments' => 0,
            'pendingAppointments' => 0,
            'cancelledAppointments' => 0,
        ];

        $departmentCounts = [];
        $doctorCounts = [];
        $visitTypeCounts = [];
        $statusCounts = [];
        $dateCounts = [];
        $recentAppointments = array_slice($appointments, 0, 10);

        foreach ($appointments as $appointment) {
            $status = aa_normalize_status($appointment['status'] ?? '');
            $department = aa_display_value($appointment['department'] ?? '', 'Unknown');
            $doctor = aa_display_value($appointment['doctor'] ?? '', 'Unknown');
            $visitType = aa_display_value($appointment['visit_type'] ?? '', 'Not specified');
            $dateValue = trim((string) ($appointment['date'] ?? ''));

            if ($status === 'confirmed') {
                $summary['confirmedAppointments']++;
            } elseif ($status === 'cancelled') {
                $summary['cancelledAppointments']++;
            } else {
                $summary['pendingAppointments']++;
            }

            if ($dateValue !== '') {
                if ($dateValue === $today) {
                    $summary['todayAppointments']++;
                } elseif ($dateValue > $today) {
                    $summary['upcomingAppointments']++;
                } elseif ($dateValue < $today) {
                    $summary['pastAppointments']++;
                }

                if (!isset($dateCounts[$dateValue])) {
                    $dateCounts[$dateValue] = 0;
                }
                $dateCounts[$dateValue]++;
            }

            if (!isset($departmentCounts[$department])) {
                $departmentCounts[$department] = 0;
            }
            $departmentCounts[$department]++;

            if (!isset($doctorCounts[$doctor])) {
                $doctorCounts[$doctor] = 0;
            }
            $doctorCounts[$doctor]++;

            if (!isset($visitTypeCounts[$visitType])) {
                $visitTypeCounts[$visitType] = 0;
            }
            $visitTypeCounts[$visitType]++;

            if (!isset($statusCounts[$status])) {
                $statusCounts[$status] = 0;
            }
            $statusCounts[$status]++;
        }

        arsort($departmentCounts);
        arsort($doctorCounts);
        arsort($visitTypeCounts);
        arsort($statusCounts);
        ksort($dateCounts);

        return [
            'summary' => $summary,
            'departmentCounts' => $departmentCounts,
            'doctorCounts' => $doctorCounts,
            'visitTypeCounts' => $visitTypeCounts,
            'statusCounts' => $statusCounts,
            'dateCounts' => $dateCounts,
            'recentAppointments' => $recentAppointments,
        ];
    }
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$errorMessage = '';
$appointments = [];
$analytics = [
    'summary' => [
        'totalAppointments' => 0,
        'todayAppointments' => 0,
        'upcomingAppointments' => 0,
        'pastAppointments' => 0,
        'confirmedAppointments' => 0,
        'pendingAppointments' => 0,
        'cancelledAppointments' => 0,
    ],
    'departmentCounts' => [],
    'doctorCounts' => [],
    'visitTypeCounts' => [],
    'statusCounts' => [],
    'dateCounts' => [],
    'recentAppointments' => [],
];

$storedFromDate = aa_clean_string($_SESSION['admin_panel_appointment_analytics_from_date'] ?? '');
$storedToDate = aa_clean_string($_SESSION['admin_panel_appointment_analytics_to_date'] ?? '');
$fromDate = aa_clean_string($_POST['from_date'] ?? ($_GET['from_date'] ?? $storedFromDate));
$toDate = aa_clean_string($_POST['to_date'] ?? ($_GET['to_date'] ?? $storedToDate));
$moduleActionUrl = aa_same_page_url('appointment-analytics');

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));

if ($hasDatabaseConnection && aa_table_exists($conn, 'appointments')) {
    $appointments = aa_fetch_appointments($conn, $fromDate, $toDate);
    $analytics = aa_build_analytics($appointments);
} elseif (!$hasDatabaseConnection) {
    $errorMessage = 'Database connection failed. Please check db.php file.';
} else {
    $errorMessage = 'Appointments table is not available in the database.';
}

if (defined('AM_PROCESS_ONLY') && AM_PROCESS_ONLY) {
    return;
}
?>
<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointment Analytics</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($appointmentAnalyticsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: #f7f8fc;
            color: #0f172a;
        }

        .appointment-module-page {
            padding: 20px;
            min-height: 100vh;
        }

        .appointment-module-container {
            max-width: 1400px;
            margin: 0 auto;
        }

        .page-header,
        .toolbar-card,
        .section-card,
        .table-card,
        .chart-card {
            background: #ffffff;
            border-radius: 18px;
            padding: 20px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
            margin-bottom: 20px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .kicker {
            margin: 0 0 8px;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: #64748b;
        }

        .page-header h1,
        .section-title,
        .chart-card h2,
        .table-card h2 {
            margin: 0 0 10px;
            color: #0f172a;
        }

        .subtext,
        .section-text,
        .chart-card p,
        .table-card p {
            margin: 0;
            color: #64748b;
            line-height: 1.6;
        }

        .record-count {
            min-width: 180px;
            text-align: center;
            background: #eff6ff;
            border-radius: 16px;
            padding: 18px;
        }

        .record-count span {
            display: block;
            color: #64748b;
            font-size: 13px;
            margin-bottom: 8px;
        }

        .record-count strong {
            font-size: 32px;
            color: #0f172a;
        }

        .alert {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 14px 16px;
            border-radius: 12px;
            font-weight: 500;
            margin-bottom: 20px;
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
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-width: 220px;
            flex: 1 1 220px;
        }

        .filter-group label {
            font-size: 13px;
            font-weight: 700;
            color: #334155;
        }

        .filter-group input {
            width: 100%;
            border: 1px solid #dbe2ea;
            border-radius: 12px;
            padding: 12px 14px;
            font-size: 14px;
            background: #fff;
            color: #0f172a;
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }

        .stat-card {
            background: linear-gradient(135deg, #ffffff, #f8fbff);
            border: 1px solid #e5eefc;
            border-radius: 16px;
            padding: 18px;
        }

        .stat-card .stat-icon {
            width: 46px;
            height: 46px;
            border-radius: 14px;
            background: #eff6ff;
            color: #2563eb;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            margin-bottom: 14px;
        }

        .stat-card .stat-label {
            color: #64748b;
            font-size: 13px;
            margin: 0 0 8px;
        }

        .stat-card .stat-value {
            font-size: 30px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }

        .analytics-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }

        .chart-card {
            overflow: hidden;
        }

        .mini-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin-top: 16px;
        }

        .mini-list-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            border: 1px solid #edf2f7;
            border-radius: 12px;
            background: #fafcff;
        }

        .mini-list-item .label {
            font-weight: 600;
            color: #1e293b;
            word-break: break-word;
        }

        .mini-list-item .value {
            min-width: 46px;
            text-align: center;
            background: #eff6ff;
            color: #2563eb;
            font-weight: 700;
            border-radius: 999px;
            padding: 6px 10px;
        }

        .status-wrap {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 16px;
        }

        .status-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            border-radius: 999px;
            padding: 10px 14px;
            font-weight: 700;
            font-size: 14px;
        }

        .status-chip.success {
            background: #dcfce7;
            color: #166534;
        }

        .status-chip.warning {
            background: #fef3c7;
            color: #92400e;
        }

        .status-chip.danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .status-chip.secondary {
            background: #e2e8f0;
            color: #334155;
        }

        .table-responsive {
            overflow-x: auto;
            margin-top: 16px;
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

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #64748b;
        }

        .empty-state i {
            font-size: 30px;
            margin-bottom: 10px;
            color: #94a3b8;
        }

        @media (max-width: 1100px) {
            .stats-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .analytics-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 700px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }

            .page-header {
                flex-direction: column;
                align-items: stretch;
            }

            .record-count {
                width: 100%;
            }

            .search-form {
                flex-direction: column;
                align-items: stretch;
            }

            .toolbar-actions {
                width: 100%;
            }
        }
    </style>
</head>
<body>
<?php endif; ?>

<div class="appointment-module-page" data-appointment-analytics-module>
    <div class="appointment-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Appointment Management</p>
                <h1>Appointment Analytics</h1>
                <p class="subtext">Appointments ka summary, status breakdown, department count, doctor-wise count aur recent records yahan dekh sakte ho.</p>
            </div>
            <div class="record-count">
                <span>Total Appointments</span>
                <strong><?php echo (int) $analytics['summary']['totalAppointments']; ?></strong>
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
                <input type="hidden" name="requested_appointment_feature" value="appointment-analytics">

                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="filter-group">
                    <label for="from_date">From Date</label>
                    <input
                        type="date"
                        id="from_date"
                        name="from_date"
                        value="<?php echo htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="filter-group">
                    <label for="to_date">To Date</label>
                    <input
                        type="date"
                        id="to_date"
                        name="to_date"
                        value="<?php echo htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary" name="panel_action" value="appointment_analytics_filter">
                        <i class="fa-solid fa-chart-line"></i>
                        Apply Filter
                    </button>
                    <button type="submit" class="btn btn-light" name="panel_action" value="appointment_analytics_reset">
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <div class="section-card">
            <h2 class="section-title">Quick Summary</h2>
            <p class="section-text">Yahan total, today, upcoming, past aur status-wise appointment counts show ho rahe hain.</p>

            <div class="stats-grid" style="margin-top: 18px;">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-calendar-check"></i></div>
                    <p class="stat-label">Total Appointments</p>
                    <p class="stat-value"><?php echo (int) $analytics['summary']['totalAppointments']; ?></p>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-calendar-day"></i></div>
                    <p class="stat-label">Today Appointments</p>
                    <p class="stat-value"><?php echo (int) $analytics['summary']['todayAppointments']; ?></p>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-calendar-plus"></i></div>
                    <p class="stat-label">Upcoming</p>
                    <p class="stat-value"><?php echo (int) $analytics['summary']['upcomingAppointments']; ?></p>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-calendar-minus"></i></div>
                    <p class="stat-label">Past</p>
                    <p class="stat-value"><?php echo (int) $analytics['summary']['pastAppointments']; ?></p>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-circle-check"></i></div>
                    <p class="stat-label">Confirmed</p>
                    <p class="stat-value"><?php echo (int) $analytics['summary']['confirmedAppointments']; ?></p>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-hourglass-half"></i></div>
                    <p class="stat-label">Pending</p>
                    <p class="stat-value"><?php echo (int) $analytics['summary']['pendingAppointments']; ?></p>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-ban"></i></div>
                    <p class="stat-label">Cancelled</p>
                    <p class="stat-value"><?php echo (int) $analytics['summary']['cancelledAppointments']; ?></p>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fa-solid fa-hospital-user"></i></div>
                    <p class="stat-label">Departments</p>
                    <p class="stat-value"><?php echo count($analytics['departmentCounts']); ?></p>
                </div>
            </div>
        </div>

        <div class="analytics-grid">
            <div class="chart-card">
                <h2>Department-wise Analytics</h2>
                <p>Kaunse department me sabse zyada appointments hain.</p>

                <?php if (!empty($analytics['departmentCounts'])): ?>
                    <div class="mini-list">
                        <?php foreach ($analytics['departmentCounts'] as $label => $count): ?>
                            <div class="mini-list-item">
                                <span class="label"><?php echo htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="value"><?php echo (int) $count; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-building-circle-xmark"></i>
                        <p>No department data available.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="chart-card">
                <h2>Doctor-wise Analytics</h2>
                <p>Doctor ke hisaab se appointment distribution.</p>

                <?php if (!empty($analytics['doctorCounts'])): ?>
                    <div class="mini-list">
                        <?php foreach ($analytics['doctorCounts'] as $label => $count): ?>
                            <div class="mini-list-item">
                                <span class="label"><?php echo htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="value"><?php echo (int) $count; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-user-doctor"></i>
                        <p>No doctor data available.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="chart-card">
                <h2>Visit Type Analytics</h2>
                <p>Consultation, follow-up ya doosre visit types ka count.</p>

                <?php if (!empty($analytics['visitTypeCounts'])): ?>
                    <div class="mini-list">
                        <?php foreach ($analytics['visitTypeCounts'] as $label => $count): ?>
                            <div class="mini-list-item">
                                <span class="label"><?php echo htmlspecialchars((string) $label, ENT_QUOTES, 'UTF-8'); ?></span>
                                <span class="value"><?php echo (int) $count; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-notes-medical"></i>
                        <p>No visit type data available.</p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="chart-card">
                <h2>Status Breakdown</h2>
                <p>Appointment status ka quick breakdown.</p>

                <?php if (!empty($analytics['statusCounts'])): ?>
                    <div class="status-wrap">
                        <?php foreach ($analytics['statusCounts'] as $status => $count): ?>
                            <span class="status-chip <?php echo htmlspecialchars(aa_status_class((string) $status), ENT_QUOTES, 'UTF-8'); ?>">
                                <?php echo htmlspecialchars(ucfirst((string) $status), ENT_QUOTES, 'UTF-8'); ?>:
                                <?php echo (int) $count; ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-chart-pie"></i>
                        <p>No status data available.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="chart-card">
            <h2>Date-wise Appointment Count</h2>
            <p>Har appointment date ke against kitne records hain.</p>

            <?php if (!empty($analytics['dateCounts'])): ?>
                <div class="mini-list">
                    <?php foreach ($analytics['dateCounts'] as $dateValue => $count): ?>
                        <div class="mini-list-item">
                            <span class="label"><?php echo htmlspecialchars(aa_format_date((string) $dateValue, (string) $dateValue), ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="value"><?php echo (int) $count; ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fa-solid fa-calendar-xmark"></i>
                    <p>No date-wise analytics available.</p>
                </div>
            <?php endif; ?>
        </div>

        <div class="table-card">
            <h2>Recent Appointments</h2>
            <p>Latest appointments ka compact summary yahan show ho raha hai.</p>

            <div class="table-responsive">
                <table class="appointments-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-ticket"></i>Token ID</th>
                            <th><i class="fa-solid fa-user"></i>Name</th>
                            <th><i class="fa-solid fa-building"></i>Department</th>
                            <th><i class="fa-solid fa-user-doctor"></i>Doctor</th>
                            <th><i class="fa-solid fa-calendar-days"></i>Date</th>
                            <th><i class="fa-solid fa-circle-info"></i>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($analytics['recentAppointments'])): ?>
                            <?php foreach ($analytics['recentAppointments'] as $appointment): ?>
                                <?php
                                    $statusValue = (string) ($appointment['status'] ?? 'pending');
                                    $statusLabel = ucfirst(aa_display_value($statusValue, 'pending'));
                                    $statusClass = aa_status_class($statusValue);
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars(aa_display_value($appointment['appointment_token'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars(aa_display_value($appointment['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars(aa_display_value($appointment['department'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars(aa_display_value($appointment['doctor'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars(aa_format_date((string) ($appointment['date'] ?? null)), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <div>
                                        <i class="fa-solid fa-calendar-xmark"></i>
                                        <p>No recent appointments available.</p>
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
