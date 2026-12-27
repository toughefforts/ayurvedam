<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../config/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/dashboard/patient_dashboard.php');
$appRoot = rtrim(str_replace('\\', '/', dirname(dirname($scriptName))), '/');
$appRoot = $appRoot === '/' ? '' : $appRoot;

$loginUrl        = $appRoot . '/login';
$logoutUrl       = $appRoot . '/logout';
$appointmentUrl  = $appRoot . '/appointment';
$dashboardCssUrl = $appRoot . '/assets/css/admin/dashboard.css';
$dashboardJsUrl  = $appRoot . '/assets/js/admin/dashboard.js';
$logoUrl         = $appRoot . '/assets/images/AyurVedam.png';

if (empty($_SESSION['patient_id'])) {
    $_SESSION['error'] = 'Please log in to access your dashboard.';
    header('Location: ' . $loginUrl);
    exit;
}

if (empty($_SESSION['patient_csrf'])) {
    $_SESSION['patient_csrf'] = bin2hex(random_bytes(32));
}
$patientCsrf = (string) $_SESSION['patient_csrf'];

function dashboardTableExists(mysqli $conn, string $tableName): bool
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

function dashboardColumns(mysqli $conn, string $tableName): array
{
    if (!dashboardTableExists($conn, $tableName)) {
        return [];
    }

    $columns = [];
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$tableName}`");

    if (!$result) {
        return [];
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $columns[] = $row['Field'];
    }

    mysqli_free_result($result);

    return $columns;
}

function dashboardPatientData(mysqli $conn, string $sessionPatientId): ?array
{
    if (!dashboardTableExists($conn, 'patients')) {
        return null;
    }

    $sql = "
        SELECT *
        FROM patients
        WHERE LOWER(TRIM(ayur_id)) = LOWER(TRIM(?))
           OR CAST(id AS CHAR) = ?
        LIMIT 1
    ";

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return null;
    }

    mysqli_stmt_bind_param($stmt, 'ss', $sessionPatientId, $sessionPatientId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $patient = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    return $patient ?: null;
}

function dashboardFetchAppointments(mysqli $conn, array $patient, int $limit = 10): array
{
    if (!dashboardTableExists($conn, 'appointments')) {
        return [];
    }

    $whereParts = [];
    $types = '';
    $values = [];

    if (!empty($patient['id'])) {
        $whereParts[] = "CAST(patient_id AS CHAR) = ?";
        $types .= 's';
        $values[] = (string) $patient['id'];
    }

    if (!empty($patient['ayur_id'])) {
        $whereParts[] = "LOWER(TRIM(patient_id)) = LOWER(TRIM(?))";
        $types .= 's';
        $values[] = (string) $patient['ayur_id'];
    }

    foreach (['email', 'phone', 'name'] as $field) {
        if (!empty($patient[$field])) {
            $whereParts[] = "LOWER(TRIM({$field})) = LOWER(TRIM(?))";
            $types .= 's';
            $values[] = (string) $patient[$field];
        }
    }

    if (!$whereParts) {
        return [];
    }

    $sql = "
        SELECT id, appointment_token, patient_id, name, email, phone, department, doctor, date, time, visit_type, symptoms, notes, status, created_at
        FROM appointments
        WHERE " . implode(' OR ', $whereParts) . "
        ORDER BY
            CASE WHEN date IS NULL THEN 1 ELSE 0 END,
            date ASC,
            time ASC,
            id DESC
        LIMIT " . max(1, $limit);

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }

    mysqli_stmt_bind_param($stmt, $types, ...$values);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $appointments = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);

    return $appointments;
}

function dashboardFetchReports(mysqli $conn, array $patient, int $limit = 8): array
{
    if (!dashboardTableExists($conn, 'reports')) {
        return [];
    }

    $whereParts = [];
    $types = '';
    $values = [];

    if (!empty($patient['id'])) {
        $whereParts[] = "patient_id = ?";
        $types .= 'i';
        $values[] = (int) $patient['id'];
    }

    if (!empty($patient['name'])) {
        $whereParts[] = "LOWER(TRIM(patient_name)) = LOWER(TRIM(?))";
        $types .= 's';
        $values[] = (string) $patient['name'];
    }

    if (!$whereParts) {
        return [];
    }

    $sql = "
        SELECT id, report_id, patient_id, patient_name, report_type, doctor_name, report_status, report_date, delivery_date, remarks, created_at, updated_at
        FROM reports
        WHERE " . implode(' OR ', $whereParts) . "
        ORDER BY
            CASE WHEN report_date IS NULL THEN 1 ELSE 0 END,
            report_date DESC,
            id DESC
        LIMIT " . max(1, $limit);

    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return [];
    }

    mysqli_stmt_bind_param($stmt, $types, ...$values);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $reports = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);

    return $reports;
}

function dashboardFetchGenericRows(mysqli $conn, string $tableName, array $patient, string $orderColumn, int $limit = 5): array
{
    $columns = dashboardColumns($conn, $tableName);
    if (!$columns || !in_array($orderColumn, $columns, true)) {
        return [];
    }

    $patientKey = null;
    $value = null;
    $bindType = 's';

    if (in_array('patient_id', $columns, true) && !empty($patient['id'])) {
        $patientKey = 'patient_id';
        $value = (string) $patient['id'];
    } elseif (in_array('patient_email', $columns, true) && !empty($patient['email'])) {
        $patientKey = 'patient_email';
        $value = (string) $patient['email'];
    } elseif (in_array('email', $columns, true) && !empty($patient['email'])) {
        $patientKey = 'email';
        $value = (string) $patient['email'];
    } elseif (in_array('patient_name', $columns, true) && !empty($patient['name'])) {
        $patientKey = 'patient_name';
        $value = (string) $patient['name'];
    } elseif (in_array('name', $columns, true) && !empty($patient['name'])) {
        $patientKey = 'name';
        $value = (string) $patient['name'];
    }

    if ($patientKey === null || $value === null || $value === '') {
        return [];
    }

    $sql = "SELECT * FROM `{$tableName}` WHERE `{$patientKey}` = ? ORDER BY `{$orderColumn}` DESC LIMIT " . max(1, $limit);
    $stmt = mysqli_prepare($conn, $sql);

    if (!$stmt) {
        return [];
    }

    mysqli_stmt_bind_param($stmt, $bindType, $value);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $rows = $result ? mysqli_fetch_all($result, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);

    return $rows;
}

function dashboardInitials(string $name): string
{
    $name = trim($name);
    if ($name === '') {
        return 'AV';
    }

    $parts = preg_split('/\s+/', $name);
    $initials = '';

    foreach ($parts as $part) {
        if ($part !== '') {
            $initials .= strtoupper(substr($part, 0, 1));
        }
        if (strlen($initials) >= 2) {
            break;
        }
    }

    return $initials !== '' ? $initials : 'AV';
}

function dashboardStatusClass(?string $status): string
{
    $value = strtolower(trim((string) $status));

    if (in_array($value, ['confirmed', 'completed', 'paid', 'approved', 'success', 'delivered'], true)) {
        return 'success';
    }

    if (in_array($value, ['pending', 'scheduled', 'processing', 'new', ''], true)) {
        return 'warning';
    }

    return 'danger';
}

function dashboardFormatDate(?string $dateValue, string $fallback = 'TBA'): string
{
    if (!$dateValue) {
        return $fallback;
    }

    $timestamp = strtotime($dateValue);
    return $timestamp ? date('d M Y', $timestamp) : $fallback;
}

function dashboardFormatTime(?string $timeValue, string $fallback = 'Time pending'): string
{
    if (!$timeValue) {
        return $fallback;
    }

    $timestamp = strtotime($timeValue);
    return $timestamp ? date('h:i A', $timestamp) : $fallback;
}

function dashboardSafeValue(?string $value, string $fallback = 'Not available'): string
{
    $value = trim((string) $value);
    return $value !== '' ? $value : $fallback;
}

$sessionPatientId = (string) $_SESSION['patient_id'];
$patient = dashboardPatientData($conn, $sessionPatientId);

if (!$patient) {
    $_SESSION['error'] = 'Patient account could not be loaded.';
    header('Location: ' . $loginUrl);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['patient_action'] ?? '') === 'update_profile') {
    if (!hash_equals($patientCsrf, (string) ($_POST['csrf_token'] ?? ''))) {
        $_SESSION['error'] = 'Invalid security token. Please try again.';
        header('Location: ' . $appRoot . '/dashboard/patient_dashboard.php#settings');
        exit;
    }

    $newPhone = trim((string) ($_POST['phone'] ?? ($patient['phone'] ?? '')));
    $newDob = trim((string) ($_POST['dob'] ?? ($patient['dob'] ?? '')));
    $newGender = trim((string) ($_POST['gender'] ?? ($patient['gender'] ?? '')));
    $newBloodGroup = trim((string) ($_POST['blood_group'] ?? ($patient['blood_group'] ?? '')));
    $newAddress = trim((string) ($_POST['address'] ?? ($patient['address'] ?? '')));
    $newCity = trim((string) ($_POST['city'] ?? ($patient['city'] ?? '')));
    $newState = trim((string) ($_POST['state'] ?? ($patient['state'] ?? '')));
    $newEmergency = trim((string) ($_POST['emergency_contact'] ?? ($patient['emergency_contact'] ?? '')));

    $updateSql = "UPDATE patients SET phone = ?, dob = ?, gender = ?, blood_group = ?, address = ?, city = ?, state = ?, emergency_contact = ? WHERE id = ? LIMIT 1";
    $updateStmt = mysqli_prepare($conn, $updateSql);
    if ($updateStmt) {
        $patientRowId = (int) $patient['id'];
        mysqli_stmt_bind_param(
            $updateStmt,
            'ssssssssi',
            $newPhone,
            $newDob,
            $newGender,
            $newBloodGroup,
            $newAddress,
            $newCity,
            $newState,
            $newEmergency,
            $patientRowId
        );
        if (mysqli_stmt_execute($updateStmt)) {
            $_SESSION['success'] = 'Profile details updated successfully.';
        } else {
            $_SESSION['error'] = 'Could not update profile details.';
        }
        mysqli_stmt_close($updateStmt);
    }

    header('Location: ' . $appRoot . '/dashboard/patient_dashboard.php#settings');
    exit;
}

$_SESSION['patient_name'] = $patient['name'] ?? ($_SESSION['patient_name'] ?? $sessionPatientId);
$_SESSION['mobile'] = $patient['phone'] ?? ($_SESSION['mobile'] ?? '');

$appointments = dashboardFetchAppointments($conn, $patient, 10);
$reportRows = dashboardFetchReports($conn, $patient, 8);

/*
 * Future-safe fallback:
 * If these tables are created later, dashboard will automatically start using them.
 */
$prescriptionRows = dashboardFetchGenericRows($conn, 'prescriptions', $patient, 'date', 5);
if (!$prescriptionRows) {
    $prescriptionRows = dashboardFetchGenericRows($conn, 'prescriptions', $patient, 'created_at', 5);
}

$paymentRows = dashboardFetchGenericRows($conn, 'payments', $patient, 'created_at', 5);
if (!$paymentRows) {
    $paymentRows = dashboardFetchGenericRows($conn, 'payments', $patient, 'date', 5);
}

$totalAppointments  = count($appointments);
$reportCount        = count($reportRows);
$prescriptionCount  = count($prescriptionRows);

$doctorNames = [];
$upcomingAppointment = null;
$today = strtotime(date('Y-m-d'));

foreach ($appointments as $appointment) {
    if (!empty($appointment['doctor'])) {
        $doctorNames[strtolower(trim((string) $appointment['doctor']))] = (string) $appointment['doctor'];
    }

    $appointmentDate = !empty($appointment['date']) ? strtotime((string) $appointment['date']) : false;

    if (
        $upcomingAppointment === null &&
        $appointmentDate !== false &&
        $appointmentDate >= $today
    ) {
        $upcomingAppointment = $appointment;
    }
}

if ($upcomingAppointment === null && !empty($appointments)) {
    $upcomingAppointment = $appointments[0];
}

$doctorVisitedCount = count($doctorNames);

$profileFields = [
    'name',
    'email',
    'phone',
    'dob',
    'gender',
    'address',
    'city',
    'state',
    'blood_group'
];

$completedFields = 0;
foreach ($profileFields as $field) {
    if (!empty($patient[$field])) {
        $completedFields++;
    }
}

$profileCompletion = (int) round(($completedFields / count($profileFields)) * 100);

$notifications = [];

if ($upcomingAppointment) {
    $notifications[] = [
        'title' => 'Upcoming visit',
        'text'  => 'Your next appointment is on ' . dashboardFormatDate($upcomingAppointment['date'] ?? null) . ' at ' . dashboardFormatTime($upcomingAppointment['time'] ?? null) . '.',
        'type'  => 'info'
    ];
}

if ($profileCompletion < 100) {
    $notifications[] = [
        'title' => 'Complete your profile',
        'text'  => 'Add missing personal details so appointments and medical records stay accurate.',
        'type'  => 'warning'
    ];
}

if (!$reportRows) {
    $notifications[] = [
        'title' => 'No reports available',
        'text'  => 'Lab and diagnostic reports will appear here after they are added by the hospital.',
        'type'  => 'neutral'
    ];
}

$patientName     = (string) ($patient['name'] ?? 'Patient');
$patientAyurId   = (string) ($patient['ayur_id'] ?? $sessionPatientId);
$patientEmail    = dashboardSafeValue($patient['email'] ?? null);
$patientPhone    = dashboardSafeValue($patient['phone'] ?? null);
$patientLocation = trim((string) (($patient['city'] ?? '') . ', ' . ($patient['state'] ?? '')), ', ');
$patientLocation = $patientLocation !== '' ? $patientLocation : 'Location not set';

$avatarInitials  = dashboardInitials($patientName);
$firstNameParts  = preg_split('/\s+/', trim($patientName));
$welcomeName     = (!empty($firstNameParts[0])) ? $firstNameParts[0] : $patientName;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Dashboard | AyurVedam</title>
    <meta name="description" content="Patient dashboard for appointments, reports, prescriptions and billing overview at AyurVedam.">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($dashboardCssUrl) ?>">
</head>
<body>
<div class="dashboard-shell">
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <img src="<?= htmlspecialchars($logoUrl) ?>" alt="AyurVedam logo">
            <div>
                <strong>AyurVedam</strong>
                <span>Patient Portal</span>
            </div>
        </div>

        <nav class="sidebar-nav">
            <a href="#overview" class="nav-link active">
                <i class="fa-solid fa-chart-pie"></i>
                <span>Dashboard</span>
            </a>
            <a href="#appointments" class="nav-link">
                <i class="fa-solid fa-calendar-check"></i>
                <span>My Appointments</span>
            </a>
            <a href="#records" class="nav-link">
                <i class="fa-solid fa-file-medical"></i>
                <span>Reports</span>
            </a>
            <a href="#prescriptions" class="nav-link">
                <i class="fa-solid fa-prescription-bottle-medical"></i>
                <span>Prescriptions</span>
            </a>
            <a href="#payments" class="nav-link">
                <i class="fa-solid fa-wallet"></i>
                <span>Payments</span>
            </a>
            <a href="#settings" class="nav-link">
                <i class="fa-solid fa-gear"></i>
                <span>Profile</span>
            </a>
        </nav>

        <a href="<?= htmlspecialchars($logoutUrl) ?>" class="logout-link">
            <i class="fa-solid fa-right-from-bracket"></i>
            <span>Logout</span>
        </a>
    </aside>

    <div class="main-panel">
        <header class="topbar">
            <button class="menu-toggle" type="button" id="menuToggle" aria-label="Toggle sidebar">
                <i class="fa-solid fa-bars"></i>
            </button>

            <div class="search-box">
                <i class="fa-solid fa-magnifying-glass"></i>
                <input type="search" placeholder="Search dashboard information" aria-label="Search dashboard">
            </div>

            <div class="topbar-actions">
                <button class="icon-button" type="button" aria-label="View notifications">
                    <i class="fa-regular fa-bell"></i>
                    <span class="badge"><?= count($notifications) ?></span>
                </button>

                <div class="profile-chip">
                    <div class="avatar"><?= htmlspecialchars($avatarInitials) ?></div>
                    <div>
                        <strong><?= htmlspecialchars($patientName) ?></strong>
                        <span><?= htmlspecialchars($patientAyurId) ?></span>
                    </div>
                </div>
            </div>
        </header>

        <main class="dashboard-content">
            <section class="welcome-card" id="overview">
                <div>
                    <p class="eyebrow">Patient overview</p>
                    <h1>Welcome back, <?= htmlspecialchars($welcomeName) ?></h1>
                    <p class="lead">
                        Track your appointments, reports, prescriptions and profile details from one place.
                    </p>

                    <div class="welcome-actions">
                        <a href="<?= htmlspecialchars($appointmentUrl) ?>" class="primary-action">Book Appointment</a>
                        <a href="#records" class="secondary-action">View Reports</a>
                    </div>
                </div>

                <div class="patient-summary">
                    <div>
                        <span>Email</span>
                        <strong><?= htmlspecialchars($patientEmail) ?></strong>
                    </div>
                    <div>
                        <span>Phone</span>
                        <strong><?= htmlspecialchars($patientPhone) ?></strong>
                    </div>
                    <div>
                        <span>Location</span>
                        <strong><?= htmlspecialchars($patientLocation) ?></strong>
                    </div>
                    <div>
                        <span>Profile completion</span>
                        <strong><?= (int) $profileCompletion ?>%</strong>
                    </div>
                </div>
            </section>

            <?php if (function_exists('flash_message')): ?>
                <?php flash_message(); ?>
            <?php endif; ?>

            <section class="stats-grid" aria-label="Dashboard statistics">
                <article class="stat-card">
                    <div class="stat-icon blue"><i class="fa-solid fa-calendar-days"></i></div>
                    <div>
                        <span>Appointments</span>
                        <strong><?= (int) $totalAppointments ?></strong>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon green"><i class="fa-solid fa-file-waveform"></i></div>
                    <div>
                        <span>Reports</span>
                        <strong><?= (int) $reportCount ?></strong>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon gold"><i class="fa-solid fa-user-doctor"></i></div>
                    <div>
                        <span>Doctors Visited</span>
                        <strong><?= (int) $doctorVisitedCount ?></strong>
                    </div>
                </article>

                <article class="stat-card">
                    <div class="stat-icon red"><i class="fa-solid fa-prescription"></i></div>
                    <div>
                        <span>Prescriptions</span>
                        <strong><?= (int) $prescriptionCount ?></strong>
                    </div>
                </article>
            </section>

            <section class="content-grid">
                <article class="panel featured-panel" id="appointments">
                    <div class="panel-head">
                        <div>
                            <p class="eyebrow">Upcoming appointment</p>
                            <h2>Next scheduled visit</h2>
                        </div>
                        <a href="<?= htmlspecialchars($appointmentUrl) ?>">Book New</a>
                    </div>

                    <?php if ($upcomingAppointment): ?>
                        <div class="appointment-highlight">
                            <div>
                                <span class="status-chip <?= dashboardStatusClass($upcomingAppointment['status'] ?? 'pending') ?>">
                                    <?= htmlspecialchars(ucfirst((string) ($upcomingAppointment['status'] ?? 'pending'))) ?>
                                </span>
                                <h3><?= htmlspecialchars((string) ($upcomingAppointment['department'] ?? 'General Consultation')) ?></h3>
                                <p>with <?= htmlspecialchars((string) ($upcomingAppointment['doctor'] ?? 'Assigned Doctor')) ?></p>
                            </div>

                            <div class="appointment-meta">
                                <div>
                                    <i class="fa-regular fa-calendar"></i>
                                    <?= htmlspecialchars(dashboardFormatDate($upcomingAppointment['date'] ?? null)) ?>
                                </div>
                                <div>
                                    <i class="fa-regular fa-clock"></i>
                                    <?= htmlspecialchars(dashboardFormatTime($upcomingAppointment['time'] ?? null)) ?>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fa-regular fa-calendar-xmark"></i>
                            <p>No appointment booked yet.</p>
                            <a href="<?= htmlspecialchars($appointmentUrl) ?>" class="primary-action">Book an appointment</a>
                        </div>
                    <?php endif; ?>

                    <div class="timeline">
                        <?php if ($appointments): ?>
                            <?php foreach ($appointments as $appointment): ?>
                                <div class="timeline-item">
                                    <div class="timeline-date">
                                        <?= htmlspecialchars(dashboardFormatDate($appointment['date'] ?? null)) ?>
                                    </div>

                                    <div class="timeline-body">
                                        <strong><?= htmlspecialchars((string) ($appointment['department'] ?? 'Consultation')) ?></strong>
                                        <p><?= htmlspecialchars((string) ($appointment['doctor'] ?? 'Doctor not assigned')) ?></p>
                                    </div>

                                    <span class="status-chip <?= dashboardStatusClass($appointment['status'] ?? 'pending') ?>">
                                        <?= htmlspecialchars(ucfirst((string) ($appointment['status'] ?? 'pending'))) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p class="muted-text">Appointments linked to your patient account will appear here.</p>
                        <?php endif; ?>
                    </div>
                </article>

                <aside class="side-stack">
                    <article class="panel notification-panel">
                        <div class="panel-head">
                            <div>
                                <p class="eyebrow">Notifications</p>
                                <h2>Recent updates</h2>
                            </div>
                        </div>

                        <div class="notification-list">
                            <?php if ($notifications): ?>
                                <?php foreach ($notifications as $notification): ?>
                                    <div class="notification-item <?= htmlspecialchars($notification['type']) ?>">
                                        <strong><?= htmlspecialchars($notification['title']) ?></strong>
                                        <p><?= htmlspecialchars($notification['text']) ?></p>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="notification-item neutral">
                                    <strong>No new updates</strong>
                                    <p>Your latest system notifications will appear here.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>

                    <article class="panel profile-panel" id="settings">
                        <div class="panel-head">
                            <div>
                                <p class="eyebrow">Profile</p>
                                <h2>Patient card</h2>
                            </div>
                            <button type="button" class="panel-link-btn" id="toggleProfileEdit">Edit Profile</button>
                        </div>

                        <div class="profile-card" id="profileReadView">
                            <div class="avatar large"><?= htmlspecialchars($avatarInitials) ?></div>
                            <h3><?= htmlspecialchars($patientName) ?></h3>
                            <p><?= htmlspecialchars($patientAyurId) ?></p>

                            <ul class="detail-list">
                                <li>
                                    <span>Blood group</span>
                                    <strong><?= htmlspecialchars(dashboardSafeValue($patient['blood_group'] ?? null, 'Not set')) ?></strong>
                                </li>
                                <li>
                                    <span>Gender</span>
                                    <strong><?= htmlspecialchars(dashboardSafeValue($patient['gender'] ?? null, 'Not set')) ?></strong>
                                </li>
                                <li>
                                    <span>Date of birth</span>
                                    <strong><?= htmlspecialchars(dashboardFormatDate($patient['dob'] ?? null, 'Not set')) ?></strong>
                                </li>
                                <li>
                                    <span>Emergency</span>
                                    <strong><?= htmlspecialchars(dashboardSafeValue($patient['emergency_contact'] ?? null, 'Not set')) ?></strong>
                                </li>
                            </ul>
                        </div>

                        <form method="post" action="#settings" class="profile-edit-form" id="profileEditForm" hidden>
                            <input type="hidden" name="patient_action" value="update_profile">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($patientCsrf) ?>">
                            <div class="profile-form-grid">
                                <label>
                                    <span>Phone</span>
                                    <input type="text" name="phone" value="<?= htmlspecialchars((string) ($patient['phone'] ?? '')) ?>" required>
                                </label>
                                <label>
                                    <span>Blood Group</span>
                                    <select name="blood_group">
                                        <?php foreach (['', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bg): ?>
                                            <option value="<?= htmlspecialchars($bg) ?>" <?= strcasecmp((string) ($patient['blood_group'] ?? ''), $bg) === 0 ? 'selected' : '' ?>>
                                                <?= $bg === '' ? 'Select' : htmlspecialchars($bg) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label>
                                    <span>Gender</span>
                                    <select name="gender">
                                        <?php foreach (['', 'Male', 'Female', 'Other'] as $g): ?>
                                            <option value="<?= htmlspecialchars($g) ?>" <?= strcasecmp((string) ($patient['gender'] ?? ''), $g) === 0 ? 'selected' : '' ?>>
                                                <?= $g === '' ? 'Select' : htmlspecialchars($g) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <label>
                                    <span>Date of Birth</span>
                                    <input type="date" name="dob" value="<?= htmlspecialchars((string) ($patient['dob'] ?? '')) ?>">
                                </label>
                                <label>
                                    <span>City</span>
                                    <input type="text" name="city" value="<?= htmlspecialchars((string) ($patient['city'] ?? '')) ?>">
                                </label>
                                <label>
                                    <span>State</span>
                                    <input type="text" name="state" value="<?= htmlspecialchars((string) ($patient['state'] ?? '')) ?>">
                                </label>
                                <label class="full-span">
                                    <span>Address</span>
                                    <input type="text" name="address" value="<?= htmlspecialchars((string) ($patient['address'] ?? '')) ?>">
                                </label>
                                <label class="full-span">
                                    <span>Emergency Contact</span>
                                    <input type="text" name="emergency_contact" value="<?= htmlspecialchars((string) ($patient['emergency_contact'] ?? '')) ?>">
                                </label>
                            </div>
                            <div class="profile-form-actions">
                                <button type="submit" class="primary-action">Save Changes</button>
                                <button type="button" class="secondary-action" id="cancelProfileEdit">Cancel</button>
                            </div>
                        </form>
                    </article>
                </aside>
            </section>

            <section class="lower-grid">
                <article class="panel" id="records">
                    <div class="panel-head">
                        <div>
                            <p class="eyebrow">Medical reports</p>
                            <h2>Recent reports</h2>
                        </div>
                        <span class="panel-count-pill"><?= (int) $reportCount ?> <?= $reportCount === 1 ? 'report' : 'reports' ?></span>
                    </div>

                    <?php if ($reportRows): ?>
                        <div class="table-scroll">
                        <div class="data-table data-table-5">
                            <div class="table-row table-head">
                                <span>Report ID</span>
                                <span>Type</span>
                                <span>Doctor</span>
                                <span>Date</span>
                                <span>Status</span>
                            </div>

                            <?php foreach ($reportRows as $row): ?>
                                <div class="table-row">
                                    <span data-label="Report ID"><?= htmlspecialchars((string) ($row['report_id'] ?? 'N/A')) ?></span>
                                    <span data-label="Type"><?= htmlspecialchars((string) ($row['report_type'] ?? 'Not available')) ?></span>
                                    <span data-label="Doctor"><?= htmlspecialchars((string) ($row['doctor_name'] ?? 'Assigned')) ?></span>
                                    <span data-label="Date"><?= htmlspecialchars(dashboardFormatDate($row['report_date'] ?? null)) ?></span>
                                    <span data-label="Status" class="status-chip <?= dashboardStatusClass($row['report_status'] ?? 'pending') ?>">
                                        <?= htmlspecialchars(ucfirst((string) ($row['report_status'] ?? 'pending'))) ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        </div>
                    <?php else: ?>
                        <div class="empty-state compact">
                            <i class="fa-regular fa-folder-open"></i>
                            <p>No reports found in the database for your account.</p>
                        </div>
                    <?php endif; ?>
                </article>

                <article class="panel" id="prescriptions">
                    <div class="panel-head">
                        <div>
                            <p class="eyebrow">Prescription history</p>
                            <h2>Current medicines</h2>
                        </div>
                        <span class="panel-count-pill"><?= (int) $prescriptionCount ?> <?= $prescriptionCount === 1 ? 'entry' : 'entries' ?></span>
                    </div>

                    <?php if ($prescriptionRows): ?>
                        <div class="prescription-list">
                            <?php foreach ($prescriptionRows as $row): ?>
                                <div class="prescription-item">
                                    <strong><?= htmlspecialchars((string) ($row['medicine'] ?? $row['title'] ?? 'Medicine')) ?></strong>
                                    <p><?= htmlspecialchars((string) ($row['notes'] ?? $row['description'] ?? 'No notes available.')) ?></p>
                                    <span><?= htmlspecialchars(dashboardFormatDate($row['date'] ?? $row['created_at'] ?? null)) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state compact">
                            <i class="fa-regular fa-file-lines"></i>
                            <p>Prescription entries are not available yet.</p>
                        </div>
                    <?php endif; ?>
                </article>

                <article class="panel" id="payments">
                    <div class="panel-head">
                        <div>
                            <p class="eyebrow">Payments</p>
                            <h2>Billing overview</h2>
                        </div>
                        <span class="panel-count-pill"><?= count($paymentRows) ?> <?= count($paymentRows) === 1 ? 'record' : 'records' ?></span>
                    </div>

                    <?php if ($paymentRows): ?>
                        <div class="table-scroll">
                        <div class="data-table">
                            <div class="table-row table-head">
                                <span>Date</span>
                                <span>Reference</span>
                                <span>Amount</span>
                                <span>Status</span>
                            </div>

                            <?php foreach ($paymentRows as $row): ?>
                                <div class="table-row">
                                    <span data-label="Date"><?= htmlspecialchars(dashboardFormatDate($row['created_at'] ?? $row['date'] ?? null)) ?></span>
                                    <span data-label="Reference"><?= htmlspecialchars((string) ($row['reference'] ?? $row['payment_id'] ?? $row['id'] ?? 'Payment')) ?></span>
                                    <span data-label="Amount"><?= htmlspecialchars((string) ($row['amount'] ?? 'Pending')) ?></span>
                                    <span data-label="Status"><?= htmlspecialchars((string) ($row['status'] ?? 'Pending')) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        </div>
                    <?php else: ?>
                        <div class="empty-state compact">
                            <i class="fa-regular fa-credit-card"></i>
                            <p>Payment history is not available yet.</p>
                        </div>
                    <?php endif; ?>
                </article>
            </section>
        </main>
    </div>
</div>

<script src="<?= htmlspecialchars($dashboardJsUrl) ?>"></script>
</body>
</html>