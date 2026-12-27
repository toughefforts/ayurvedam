<?php
if (ob_get_level() === 0) {
    ob_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/admin_auth.php';
require_once __DIR__ . '/includes/reception_auth.php';
require_once __DIR__ . '/others/messages.php';
require_once __DIR__ . '/others/site_modules.php';

admin_ensure_auth_schema($conn);

$appRoot = admin_app_root();
$panelUrl = admin_url('/admin_panel');
define('PANEL_TYPE', 'admin');
$cssUrl = $appRoot . '/assets/css/admin/admin_panel.css';
$patientManagementCssUrl = $appRoot . '/assets/css/admin/patient_management.css';
$adminManagementCssUrl = $appRoot . '/assets/css/admin/admin_management.css';
$doctorManagementCssUrl = $appRoot . '/assets/css/admin/doctor_management.css';
$appointmentManagementCssUrl = $appRoot . '/assets/css/appointment/appointment_management.css';
$reportManagementCssUrl = $appRoot . '/assets/css/admin/report_management.css';
$activityLogsCssUrl = $appRoot . '/assets/css/admin/activity_logs.css';
$messagesCssUrl = $appRoot . '/assets/css/admin/messages.css';
$moduleOptionCardsCssUrl = $appRoot . '/assets/css/module_option_cards.css';
$patientManagementJsUrl = $appRoot . '/assets/js/admin/patient_management.js';
$adminManagementJsUrl = $appRoot . '/assets/js/admin/admin_management.js';
$doctorManagementJsUrl = $appRoot . '/assets/js/admin/doctor_management.js';
$appointmentManagementJsUrl = $appRoot . '/assets/js/admin/appointment_management.js';
$logoUrl = $appRoot . '/assets/images/AyurVedam.png';
$appointmentUrl = admin_url('/appointment');
$receptionPanelUrl = $appRoot . '/reception_panel';
$receptionLaunchUrl = $panelUrl . '?handoff=reception';
$fragmentSection = trim((string) ($_GET['fragment'] ?? ''));
$isFragmentRequest = $fragmentSection !== '';

if (empty($_SESSION['admin_csrf'])) {
    $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string) $_SESSION['admin_csrf'];
$searchQuery = trim($_GET['q'] ?? '');
$allowedInitialSections = ['overview', 'patients', 'doctors', 'appointments', 'reports', 'team-access', 'activity-logs', 'messages', 'file-manager', 'departments', 'donation', 'hospital', 'settings', 'blog', 'wellness'];
$allowedPatientFeatures = ['add-patient', 'delete-patient', 'edit-patient', 'view-patient', 'search-patient', 'patient-analytics', 'pending-patients', 'rejected-patients', 'approved-patients'];
$allowedAdminFeatures = ['add-admin', 'delete-admin', 'edit-admin', 'view-admin', 'search-admin', 'active-admins'];
$allowedDoctorFeatures = ['add-doctor', 'delete-doctor', 'edit-doctor', 'view-doctor', 'search-doctor', 'doctor-analytics'];
$allowedAppointmentFeatures = ['add-appointment', 'delete-appointment', 'view-appointment', 'search-appointment', 'appointment-analytics', 'pending-appointments', 'confirmed-appointments', 'cancelled-appointments'];
$allowedReportFeatures = ['add-report', 'delete-report', 'edit-report', 'view-report', 'search-report', 'report-analytics', 'pending-reports', 'completed-reports'];
$initialSection = 'overview';
$initialPatientFeature = '';
$initialAdminFeature = '';
$initialDoctorFeature = '';
$initialAppointmentFeature = '';
$initialReportFeature = '';

$sessionInitialSection = trim((string) ($_SESSION['admin_panel_initial_section'] ?? ''));
$sessionInitialFeature = trim((string) ($_SESSION['admin_panel_initial_feature'] ?? ''));
unset($_SESSION['admin_panel_initial_section'], $_SESSION['admin_panel_initial_feature']);
$queryInitialSection = trim((string) ($_GET['section'] ?? ''));
$queryInitialFeature = trim((string) ($_GET['feature'] ?? ''));

if (in_array($sessionInitialSection, $allowedInitialSections, true)) {
    $initialSection = $sessionInitialSection;
} elseif (in_array($queryInitialSection, $allowedInitialSections, true)) {
    $initialSection = $queryInitialSection;
}

if ($sessionInitialFeature !== '') {
    if ($initialSection === 'patients' && in_array($sessionInitialFeature, $allowedPatientFeatures, true)) {
        $initialPatientFeature = $sessionInitialFeature;
    }

    if ($initialSection === 'team-access' && in_array($sessionInitialFeature, $allowedAdminFeatures, true)) {
        $initialAdminFeature = $sessionInitialFeature;
    }

    if ($initialSection === 'doctors' && in_array($sessionInitialFeature, $allowedDoctorFeatures, true)) {
        $initialDoctorFeature = $sessionInitialFeature;
    }

    if ($initialSection === 'appointments' && in_array($sessionInitialFeature, $allowedAppointmentFeatures, true)) {
        $initialAppointmentFeature = $sessionInitialFeature;
    }

    if ($initialSection === 'reports' && in_array($sessionInitialFeature, $allowedReportFeatures, true)) {
        $initialReportFeature = $sessionInitialFeature;
    }
} elseif ($queryInitialFeature !== '') {
    if ($initialSection === 'patients' && in_array($queryInitialFeature, $allowedPatientFeatures, true)) {
        $initialPatientFeature = $queryInitialFeature;
    }

    if ($initialSection === 'team-access' && in_array($queryInitialFeature, $allowedAdminFeatures, true)) {
        $initialAdminFeature = $queryInitialFeature;
    }

    if ($initialSection === 'doctors' && in_array($queryInitialFeature, $allowedDoctorFeatures, true)) {
        $initialDoctorFeature = $queryInitialFeature;
    }

    if ($initialSection === 'appointments' && in_array($queryInitialFeature, $allowedAppointmentFeatures, true)) {
        $initialAppointmentFeature = $queryInitialFeature;
    }

    if ($initialSection === 'reports' && in_array($queryInitialFeature, $allowedReportFeatures, true)) {
        $initialReportFeature = $queryInitialFeature;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $requestedSection = trim((string) ($_POST['requested_section'] ?? ''));
    $requestedPatientFeature = trim((string) ($_POST['requested_patient_feature'] ?? ''));
    $requestedAppointmentFeature = trim((string) ($_POST['requested_appointment_feature'] ?? ''));
    $requestedReportFeature = trim((string) ($_POST['requested_report_feature'] ?? ''));

    if (in_array($requestedSection, $allowedInitialSections, true)) {
        $initialSection = $requestedSection;
    }

    if ($requestedPatientFeature !== '') {
        $initialPatientFeature = $requestedPatientFeature;
    }

    if ($requestedAppointmentFeature !== '' && in_array($requestedAppointmentFeature, $allowedAppointmentFeatures, true)) {
        $initialAppointmentFeature = $requestedAppointmentFeature;
    }

    if ($requestedReportFeature !== '' && in_array($requestedReportFeature, $allowedReportFeatures, true)) {
        $initialReportFeature = $requestedReportFeature;
    }
}

function panel_status_class(?string $status): string
{
    $value = strtolower(trim((string) $status));
    if (in_array($value, ['approved', 'active', 'confirmed', 'success'], true)) {
        return 'success';
    }
    if (in_array($value, ['pending', 'scheduled', 'warning', ''], true)) {
        return 'warning';
    }
    return 'danger';
}

function panel_format_date(?string $value, string $fallback = 'Not available'): string
{
    if (!$value) {
        return $fallback;
    }

    $timestamp = strtotime($value);
    return $timestamp ? date('d M Y h:i A', $timestamp) : $fallback;
}

function panel_fetch_count(mysqli $conn, string $sql): int
{
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_row($result);
    mysqli_free_result($result);
    return (int) ($row[0] ?? 0);
}

function panel_fetch_all(mysqli $conn, string $sql): array
{
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return [];
    }

    $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);
    return $rows;
}

function panel_fetch_assoc(mysqli $conn, string $sql): array
{
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return [];
    }

    $row = mysqli_fetch_assoc($result) ?: [];
    mysqli_free_result($result);

    return $row;
}

function panel_is_lazy_section(string $sectionId): bool
{
    static $lazySections = ['patients', 'doctors', 'appointments', 'reports', 'team-access', 'activity-logs', 'file-manager', 'departments', 'donation', 'hospital', 'settings', 'blog', 'wellness'];

    return in_array($sectionId, $lazySections, true);
}

function panel_render_section_placeholder(string $title, string $copy): string
{
    ob_start();
    ?>
    <div class="admin-section-placeholder" data-admin-section-placeholder>
        <div class="admin-section-placeholder-icon">
            <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
        </div>
        <h3><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h3>
        <p><?= htmlspecialchars($copy, ENT_QUOTES, 'UTF-8') ?></p>
    </div>
    <?php

    return (string) ob_get_clean();
}

function panel_render_activity_logs_markup(mysqli $conn): string
{
    $activityLogsFilterUserType = 'admin';
    $activityLogsPanelLabel = 'Admin';
    ob_start();
    require __DIR__ . '/others/activity_logs.php';

    return (string) ob_get_clean();
}

function panel_render_messages_markup(mysqli $conn): string
{
    return messages_render(messages_build_context($conn));
}

function panel_render_section_content(mysqli $conn, string $sectionId, string $panelUrl, string $searchQuery, string $csrfToken): string
{
    switch ($sectionId) {
        case 'patients':
            return patient_management_render(patient_management_build_context($conn));

        case 'doctors':
            return doctor_management_render(doctor_management_build_context($conn));

        case 'appointments':
            return appointment_management_render(appointment_management_build_context($conn));

        case 'reports':
            return report_management_render(report_management_build_context($conn));

        case 'team-access':
            return admin_management_render(admin_management_build_context($conn));

        case 'activity-logs':
            return panel_render_activity_logs_markup($conn);

        case 'messages':
            return panel_render_messages_markup($conn);

        case 'file-manager':
            return file_manager_render(file_manager_build_context($panelUrl, $searchQuery, $csrfToken));

        case 'departments':
        case 'donation':
        case 'hospital':
        case 'settings':
        case 'blog':
        case 'wellness':
            return site_modules_render_section($conn, $sectionId, $panelUrl, $csrfToken, 'admin');

        default:
            return '';
    }
}

function panel_fetch_overview_stats(mysqli $conn): array
{
    $stats = [
        'total_appointments' => 0,
        'pending_appointments' => 0,
        'total_patients' => 0,
        'active_admins' => 0,
        'total_doctors' => 0,
        'active_doctors' => 0,
    ];

    if (admin_table_exists($conn, 'appointments')) {
        $appointmentStats = panel_fetch_assoc(
            $conn,
            "SELECT
                COUNT(*) AS total_appointments,
                SUM(CASE WHEN LOWER(COALESCE(status, '')) = 'pending' THEN 1 ELSE 0 END) AS pending_appointments
            FROM appointments"
        );

        $stats['total_appointments'] = (int) ($appointmentStats['total_appointments'] ?? 0);
        $stats['pending_appointments'] = (int) ($appointmentStats['pending_appointments'] ?? 0);
    }

    if (admin_table_exists($conn, 'patients')) {
        $patientStats = panel_fetch_assoc($conn, "SELECT COUNT(*) AS total_patients FROM patients");
        $stats['total_patients'] = (int) ($patientStats['total_patients'] ?? 0);
    }

    if (admin_table_exists($conn, 'admin_users')) {
        $adminStats = panel_fetch_assoc(
            $conn,
            "SELECT SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active_admins FROM admin_users"
        );

        $stats['active_admins'] = (int) ($adminStats['active_admins'] ?? 0);
    }

    if (admin_table_exists($conn, 'doctors')) {
        $doctorStats = panel_fetch_assoc(
            $conn,
            "SELECT
                COUNT(*) AS total_doctors,
                SUM(CASE WHEN LOWER(COALESCE(status, '')) = 'active' THEN 1 ELSE 0 END) AS active_doctors
            FROM doctors"
        );

        $stats['total_doctors'] = (int) ($doctorStats['total_doctors'] ?? 0);
        $stats['active_doctors'] = (int) ($doctorStats['active_doctors'] ?? 0);
    }

    return $stats;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['panel_action'] ?? ''));

    if ($action === 'dispatch_admin_alerts') {
        header('Content-Type: application/json; charset=UTF-8');

        if (!hash_equals($csrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Invalid admin session token.']);
            exit;
        }

        echo json_encode([
            'status' => 'success',
            'sent' => admin_dispatch_queued_alerts(),
        ]);
        exit;
    }

    if ($action === 'admin_login') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $user = null;

        $stmt = mysqli_prepare($conn, "SELECT * FROM admin_users WHERE LOWER(username) = LOWER(TRIM(?)) AND is_active = 1 LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $username);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $user = $result ? mysqli_fetch_assoc($result) : null;
            mysqli_stmt_close($stmt);

            if ($user && password_verify($password, (string) $user['password'])) {
                admin_login_success($conn, $user);
                $_SESSION['success'] = 'Admin login successful.';
                header('Location: ' . $panelUrl);
                exit;
            }
        }

        admin_login_failure($conn, $username, 'Invalid admin credentials.', $user);
        $_SESSION['error'] = 'Invalid admin username or password.';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (!hash_equals($csrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
        $_SESSION['error'] = 'Invalid admin session token.';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'admin_logout') {
        admin_logout();
        $_SESSION['success'] = 'Admin logged out.';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (!admin_is_logged_in()) {
        $_SESSION['error'] = 'Please login as admin first.';
        header('Location: ' . $panelUrl);
        exit;
    }

    messages_handle_action($conn, $action, $panelUrl);
    site_modules_handle_action($conn, $action, $panelUrl, 'admin');

    if ($action === 'patient_edit_select') {
        $selectedPatientId = trim((string) ($_POST['patient_id'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'edit-patient';

        if ($selectedPatientId !== '') {
            $_SESSION['admin_panel_selected_edit_patient_id'] = $selectedPatientId;
        } else {
            unset($_SESSION['admin_panel_selected_edit_patient_id']);
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'patient_edit_clear') {
        unset($_SESSION['admin_panel_selected_edit_patient_id']);
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'edit-patient';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'patient_view_select') {
        $selectedPatientId = trim((string) ($_POST['patient_id'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'view-patient';

        if ($selectedPatientId !== '') {
            $_SESSION['admin_panel_selected_view_patient_id'] = $selectedPatientId;
        } else {
            unset($_SESSION['admin_panel_selected_view_patient_id']);
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'patient_view_clear') {
        unset($_SESSION['admin_panel_selected_view_patient_id']);
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'view-patient';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'patient_search') {
        $_SESSION['admin_panel_patient_search_term'] = trim((string) ($_POST['patient_search_term'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'search-patient';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'patient_search_clear') {
        unset($_SESSION['admin_panel_patient_search_term']);
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'search-patient';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'admin_search') {
        $_SESSION['admin_panel_admin_search_term'] = trim((string) ($_POST['admin_search_term'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'team-access';
        $_SESSION['admin_panel_initial_feature'] = 'search-admin';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'admin_search_clear') {
        unset($_SESSION['admin_panel_admin_search_term']);
        $_SESSION['admin_panel_initial_section'] = 'team-access';
        $_SESSION['admin_panel_initial_feature'] = 'search-admin';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'doctor_search') {
        $_SESSION['admin_panel_doctor_search_term'] = trim((string) ($_POST['doctor_search_term'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'doctors';
        $_SESSION['admin_panel_initial_feature'] = 'search-doctor';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'doctor_search_clear') {
        unset($_SESSION['admin_panel_doctor_search_term']);
        $_SESSION['admin_panel_initial_section'] = 'doctors';
        $_SESSION['admin_panel_initial_feature'] = 'search-doctor';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'appointment_search' || $action === 'appointment_search_clear') {
        $requestedAppointmentFeature = trim((string) ($_POST['requested_appointment_feature'] ?? 'search-appointment'));

        if (!in_array($requestedAppointmentFeature, $allowedAppointmentFeatures, true)) {
            $requestedAppointmentFeature = 'search-appointment';
        }

        if ($action === 'appointment_search_clear') {
            unset($_SESSION['admin_panel_appointment_search_term']);
        } else {
            $_SESSION['admin_panel_appointment_search_term'] = trim((string) ($_POST['appointment_search_term'] ?? ($_POST['search'] ?? '')));
        }

        $_SESSION['admin_panel_initial_section'] = 'appointments';
        $_SESSION['admin_panel_initial_feature'] = $requestedAppointmentFeature;
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'appointment_analytics_filter' || $action === 'appointment_analytics_reset') {
        if ($action === 'appointment_analytics_reset') {
            unset(
                $_SESSION['admin_panel_appointment_analytics_from_date'],
                $_SESSION['admin_panel_appointment_analytics_to_date']
            );
        } else {
            $_SESSION['admin_panel_appointment_analytics_from_date'] = trim((string) ($_POST['from_date'] ?? ''));
            $_SESSION['admin_panel_appointment_analytics_to_date'] = trim((string) ($_POST['to_date'] ?? ''));
        }

        $_SESSION['admin_panel_initial_section'] = 'appointments';
        $_SESSION['admin_panel_initial_feature'] = 'appointment-analytics';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'doctor_add') {
        if (!defined('DM_PROCESS_ONLY')) {
            define('DM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/doctor_management/add_doctors.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['doctor_delete', 'doctor_delete_search', 'doctor_delete_search_clear'], true)) {
        if (!defined('DM_PROCESS_ONLY')) {
            define('DM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/doctor_management/delete_doctors.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['doctor_edit_select', 'doctor_edit_clear', 'doctor_edit', 'doctor_edit_search', 'doctor_edit_search_clear', 'doctor_update'], true)) {
        if (!defined('DM_PROCESS_ONLY')) {
            define('DM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/doctor_management/edit_doctors.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['doctor_view_select', 'doctor_view_clear', 'doctor_view_search', 'doctor_view_search_clear'], true)) {
        if (!defined('DM_PROCESS_ONLY')) {
            define('DM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/doctor_management/view_doctors.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'patient_add') {
        define('PM_PROCESS_ONLY', true);
        require __DIR__ . '/patient_management/add_patients.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'admin_add') {
        if (!defined('AM_PROCESS_ONLY')) {
            define('AM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/admin_management/add_admin.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['admin_edit_select', 'admin_edit_clear', 'admin_edit'], true)) {
        if (!defined('AM_PROCESS_ONLY')) {
            define('AM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/admin_management/edit_admins.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['admin_view_select', 'admin_view_clear'], true)) {
        if (!defined('AM_PROCESS_ONLY')) {
            define('AM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/admin_management/view_admins.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['active_admin_view_select', 'active_admin_view_clear'], true)) {
        if (!defined('AM_PROCESS_ONLY')) {
            define('AM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/admin_management/active_admins.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'admin_delete') {
        if (!defined('AM_PROCESS_ONLY')) {
            define('AM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/admin_management/delete_admins.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'patient_delete') {
        if (!defined('PM_PROCESS_ONLY')) {
            define('PM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/patient_management/delete_patients.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'patient_edit') {
        if (!defined('PM_PROCESS_ONLY')) {
            define('PM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/patient_management/edit_patients.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['pending_patient_view', 'pending_patient_close_view', 'pending_patient_approve', 'pending_patient_reject'], true)) {
        if (!defined('PM_PROCESS_ONLY')) {
            define('PM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/patient_management/pending_patients.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['rejected_patient_view', 'rejected_patient_close_view', 'rejected_patient_pending', 'rejected_patient_approve'], true)) {
        if (!defined('PM_PROCESS_ONLY')) {
            define('PM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/patient_management/rejected_patients.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, ['approved_patient_view', 'approved_patient_close_view', 'approved_patient_pending', 'approved_patient_reject'], true)) {
        if (!defined('PM_PROCESS_ONLY')) {
            define('PM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/patient_management/approved_patients.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'appointment_save') {
        $appointmentId = (int) ($_POST['appointment_id'] ?? 0);
        $appointmentToken = trim((string) ($_POST['appointment_token'] ?? ''));
        $patientId = trim((string) ($_POST['patient_id'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $phone = trim((string) ($_POST['phone'] ?? ''));
        $department = trim((string) ($_POST['department'] ?? ''));
        $doctor = trim((string) ($_POST['doctor'] ?? ''));
        $date = trim((string) ($_POST['date'] ?? ''));
        $time = trim((string) ($_POST['time'] ?? ''));
        $visitType = trim((string) ($_POST['visit_type'] ?? 'OPD'));
        $status = trim((string) ($_POST['status'] ?? 'pending'));
        $symptoms = trim((string) ($_POST['symptoms'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $department === '' || $doctor === '' || $date === '' || $time === '') {
            $_SESSION['error'] = 'Appointment requires patient, contact, doctor and slot details.';
            header('Location: ' . $panelUrl);
            exit;
        }

        if ($appointmentId > 0) {
            $stmt = mysqli_prepare(
                $conn,
                "UPDATE appointments SET appointment_token = ?, patient_id = ?, name = ?, email = ?, phone = ?, department = ?, doctor = ?, date = ?, time = ?, visit_type = ?, status = ?, symptoms = ?, notes = ? WHERE id = ? LIMIT 1"
            );
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssssssssssssi', $appointmentToken, $patientId, $name, $email, $phone, $department, $doctor, $date, $time, $visitType, $status, $symptoms, $notes, $appointmentId);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $_SESSION['success'] = 'Appointment updated successfully.';
        } else {
            if ($appointmentToken === '') {
                $appointmentToken = 'APT-' . strtoupper(bin2hex(random_bytes(4))) . '-' . date('dm');
            }
            $stmt = mysqli_prepare(
                $conn,
                "INSERT INTO appointments (appointment_token, patient_id, name, email, phone, department, doctor, date, time, visit_type, status, symptoms, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssssssssssss', $appointmentToken, $patientId, $name, $email, $phone, $department, $doctor, $date, $time, $visitType, $status, $symptoms, $notes);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $_SESSION['success'] = 'Appointment created successfully.';
        }

        $_SESSION['admin_panel_initial_section'] = 'appointments';
        $_SESSION['admin_panel_initial_feature'] = 'add-appointment';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'appointment_delete') {
        $appointmentId = (int) ($_POST['appointment_id'] ?? 0);
        $stmt = mysqli_prepare($conn, "DELETE FROM appointments WHERE id = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $appointmentId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
        $_SESSION['success'] = 'Appointment deleted.';
        $_SESSION['admin_panel_initial_section'] = 'appointments';
        $_SESSION['admin_panel_initial_feature'] = 'delete-appointment';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_add') {
        if (!defined('RM_PROCESS_ONLY')) {
            define('RM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/others/report_management/add_reports.php';
        // Don't redirect - let user stay on report_management section with success message
        if (!defined('RM_PROCESS_ONLY') || !RM_PROCESS_ONLY) {
            header('Location: ' . $panelUrl);
            exit;
        }
    }

    if ($action === 'report_edit_select') {
        $selectedReportId = trim((string) ($_POST['report_id'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'reports';
        $_SESSION['admin_panel_initial_feature'] = 'edit-report';

        if ($selectedReportId !== '') {
            $_SESSION['admin_panel_selected_edit_report_id'] = $selectedReportId;
        } else {
            unset($_SESSION['admin_panel_selected_edit_report_id']);
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_edit_clear') {
        unset($_SESSION['admin_panel_selected_edit_report_id']);
        $_SESSION['admin_panel_initial_section'] = 'reports';
        $_SESSION['admin_panel_initial_feature'] = 'edit-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_delete_select') {
        $selectedReportId = trim((string) ($_POST['report_id'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'reports';
        $_SESSION['admin_panel_initial_feature'] = 'delete-report';

        if ($selectedReportId !== '') {
            $_SESSION['admin_panel_selected_delete_report_id'] = $selectedReportId;
        } else {
            unset($_SESSION['admin_panel_selected_delete_report_id']);
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_delete_clear') {
        unset($_SESSION['admin_panel_selected_delete_report_id']);
        $_SESSION['admin_panel_initial_section'] = 'reports';
        $_SESSION['admin_panel_initial_feature'] = 'delete-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_view_select') {
        $selectedReportId = trim((string) ($_POST['report_id'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'reports';
        $_SESSION['admin_panel_initial_feature'] = 'view-report';

        if ($selectedReportId !== '') {
            $_SESSION['admin_panel_selected_view_report_id'] = $selectedReportId;
        } else {
            unset($_SESSION['admin_panel_selected_view_report_id']);
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_view_clear') {
        unset($_SESSION['admin_panel_selected_view_report_id']);
        $_SESSION['admin_panel_initial_section'] = 'reports';
        $_SESSION['admin_panel_initial_feature'] = 'view-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_search') {
        $_SESSION['admin_panel_report_search_term'] = trim((string) ($_POST['report_search_term'] ?? ''));
        $_SESSION['admin_panel_initial_section'] = 'reports';
        $_SESSION['admin_panel_initial_feature'] = 'search-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_search_clear') {
        unset($_SESSION['admin_panel_report_search_term']);
        $_SESSION['admin_panel_initial_section'] = 'reports';
        $_SESSION['admin_panel_initial_feature'] = 'search-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_edit') {
        if (!defined('RM_PROCESS_ONLY')) {
            define('RM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/others/report_management/edit_reports.php';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_delete') {
        if (!defined('RM_PROCESS_ONLY')) {
            define('RM_PROCESS_ONLY', true);
        }
        require __DIR__ . '/others/report_management/delete_reports.php';
        // Don't redirect here - let delete_reports.php handle it
        if (!defined('RM_PROCESS_ONLY') || !RM_PROCESS_ONLY) {
            header('Location: ' . $panelUrl);
            exit;
        }
    }

    
    if ($action === 'admin_user_save') {
        $adminUserId = (int) ($_POST['admin_user_id'] ?? 0);
        $username = trim((string) ($_POST['username'] ?? ''));
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $isActive = (int) ($_POST['is_active'] ?? 1);

        if ($username === '' || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = 'Admin user requires username, name and valid email.';
            header('Location: ' . $panelUrl);
            exit;
        }

        if ($adminUserId > 0) {
            if ($password !== '') {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = mysqli_prepare($conn, "UPDATE admin_users SET username = ?, name = ?, email = ?, password = ?, is_active = ? WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ssssii', $username, $name, $email, $passwordHash, $isActive, $adminUserId);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
            } else {
                $stmt = mysqli_prepare($conn, "UPDATE admin_users SET username = ?, name = ?, email = ?, is_active = ? WHERE id = ? LIMIT 1");
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'sssii', $username, $name, $email, $isActive, $adminUserId);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                }
            }
            $_SESSION['success'] = 'Admin user updated.';
        } else {
            if ($password === '') {
                $_SESSION['error'] = 'Password is required for a new admin user.';
                header('Location: ' . $panelUrl);
                exit;
            }
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "INSERT INTO admin_users (username, name, email, password, role, is_active) VALUES (?, ?, ?, ?, 'admin', ?)");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ssssi', $username, $name, $email, $passwordHash, $isActive);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $_SESSION['success'] = 'New admin user created.';
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'admin_user_delete') {
        $adminUserId = (int) ($_POST['admin_user_id'] ?? 0);
        $adminCount = panel_fetch_count($conn, "SELECT COUNT(*) FROM admin_users");
        if ($adminCount <= 1 || $adminUserId === (int) ($_SESSION['admin_user_id'] ?? 0)) {
            $_SESSION['error'] = 'Current admin or last remaining admin cannot be deleted.';
        } else {
            $stmt = mysqli_prepare($conn, "DELETE FROM admin_users WHERE id = ? LIMIT 1");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'i', $adminUserId);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            $_SESSION['success'] = 'Admin user deleted.';
        }
        header('Location: ' . $panelUrl);
        exit;
    }

    if (in_array($action, [
        'file_create',
        'file_save',
        'file_delete',
        'folder_create',
        'folder_delete',
        'file_upload',
        'file_move',
        'folder_move',
    ], true)) {
        require_once __DIR__ . '/others/file_manager.php';
        file_manager_handle_action($action, $panelUrl);
    }
}

$handoffTarget = trim((string) ($_GET['handoff'] ?? ''));
if ($handoffTarget === 'reception') {
    if (!admin_is_logged_in()) {
        $_SESSION['error'] = 'Please login as admin first.';
        header('Location: ' . $panelUrl);
        exit;
    }

    reception_admin_handoff_grant();
    header('Location: ' . $receptionPanelUrl);
    exit;
}

if (!admin_is_logged_in()):
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login | AyurVedam</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= htmlspecialchars($appRoot . '/assets/css/admin-login.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="login-page">
<div class="admin-login-shell">
    <section class="admin-login-panel">
        <div class="admin-login-card">
            <div class="admin-login-topbar">
                <a class="admin-login-back" href="<?= htmlspecialchars($appRoot . '/index', ENT_QUOTES, 'UTF-8') ?>" aria-label="Back to home">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
                <div class="admin-login-brand admin-login-brand-title">
                    <h2 class="admin-login-title-top">Admin Login</h2>
                </div>
            </div>

            <p class="admin-login-subtitle">Access the admin control panel with your credentials. Golden theme intentionally premium.</p>

            <?php flash_message(); ?>

            <form class="admin-form" method="post" autocomplete="on">
                <input type="hidden" name="panel_action" value="admin_login">
                <div>
                    <label for="username">Admin Username</label>
                    <input id="username" type="text" name="username" placeholder="Admin User ID" required>
                </div>
                <div>
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" placeholder="Password" required>
                </div>
                <button class="admin-btn" type="submit">Sign In to Admin Panel</button>
            </form>

            <div class="admin-muted" style="margin-top: 5px;">
                A login alert email is sent after successful sign-in and after failed password attempts.
            </div>
        </div>
    </section>

    <aside class="admin-login-hero">
        <div class="admin-login-hero-content">
            <div class="admin-kicker">Admin access portal</div>
            <h2>Manage appointments, admin accounts, and website files securely.</h2>
            <p>Use the admin dashboard to review appointment requests, manage admin users, monitor login activity, and edit website files from one central location.</p>
        </div>
    </aside>
</div>
<script>
window.adminPanelBaseUrl = <?= json_encode($panelUrl) ?>;
window.csrfToken = <?= json_encode($csrfToken) ?>;
window.adminHasQueuedAlerts = <?= json_encode(admin_has_queued_alerts()) ?>;

(function () {
    if (!window.adminHasQueuedAlerts) {
        return;
    }

    const formData = new FormData();
    formData.append('panel_action', 'dispatch_admin_alerts');
    formData.append('csrf_token', window.csrfToken || '');

    fetch(window.adminPanelBaseUrl, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    }).catch(function () {
        return null;
    });
})();
</script>
</body>
</html>
<?php
exit;
endif;

require_once __DIR__ . '/patient_management/patient_management.php';
require_once __DIR__ . '/admin_management/admin_management.php';
require_once __DIR__ . '/doctor_management/doctor_management.php';
require_once __DIR__ . '/appointments/appointment_management/appointment_management.php';
require_once __DIR__ . '/others/report_management/report_management.php';
require_once __DIR__ . '/others/file_manager.php';

admin_ensure_schema($conn);
messages_ensure_schema($conn);

if (!$isFragmentRequest) {
    file_manager_capture_query_state($panelUrl);
}

$selectedFile = file_manager_selected_file();
if ($selectedFile !== null && $queryInitialSection === '' && $sessionInitialSection === '') {
    $initialSection = 'file-manager';
}

if ($isFragmentRequest && panel_is_lazy_section($fragmentSection)) {
    header('Content-Type: text/html; charset=UTF-8');
    echo panel_render_section_content($conn, $fragmentSection, $panelUrl, $searchQuery, $csrfToken);
    exit;
}

$GLOBALS['doctorManagementInitialFeature'] = $initialDoctorFeature;
$overviewStats = panel_fetch_overview_stats($conn);
$totalAppointments = (int) ($overviewStats['total_appointments'] ?? 0);
$pendingAppointments = (int) ($overviewStats['pending_appointments'] ?? 0);
$totalPatients = (int) ($overviewStats['total_patients'] ?? 0);
$activeAdmins = (int) ($overviewStats['active_admins'] ?? 0);
$totalDoctors = (int) ($overviewStats['total_doctors'] ?? 0);
$activeDoctorCount = (int) ($overviewStats['active_doctors'] ?? 0);
$messagesSummary = messages_fetch_summary($conn);
$openMessageCount = (int) ($messagesSummary['open'] ?? 0);
$preloadedSections = [
    'overview' => true,
    'messages' => true,
];

if (panel_is_lazy_section($initialSection)) {
    $preloadedSections[$initialSection] = true;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Panel | AyurVedam</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= htmlspecialchars($cssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($patientManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($adminManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($doctorManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($appointmentManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($reportManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($activityLogsCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($messagesCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($moduleOptionCardsCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<script defer src="<?= htmlspecialchars($appRoot . '/assets/js/admin/admin-panel.js', ENT_QUOTES, 'UTF-8') ?>"></script>
<script defer src="<?= htmlspecialchars($patientManagementJsUrl, ENT_QUOTES, 'UTF-8') ?>"></script>
<script defer src="<?= htmlspecialchars($adminManagementJsUrl, ENT_QUOTES, 'UTF-8') ?>"></script>
<script defer src="<?= htmlspecialchars($doctorManagementJsUrl, ENT_QUOTES, 'UTF-8') ?>"></script>
<script defer src="<?= htmlspecialchars($appointmentManagementJsUrl, ENT_QUOTES, 'UTF-8') ?>"></script>
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar" id="admin-sidebar">
        <div class="admin-brand">
            <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="AyurVedam logo">
            <div>
                <strong>AyurVedam</strong>
                <span>Admin Panel</span>
            </div>
        </div>

        <nav class="admin-nav">
                <a href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" class="active" data-admin-open-section="overview"><i class="fa-solid fa-chart-line"></i>Dashboard</a>
                <a href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" data-admin-open-section="patients"><i class="fa-solid fa-user-injured"></i>Patients</a>
                <a href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" data-admin-open-section="doctors"><i class="fa-solid fa-user-doctor"></i>Doctors</a>
                <a href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" data-admin-open-section="appointments"><i class="fa-solid fa-calendar-check"></i>Appointments</a>
                <a href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" data-admin-open-section="messages"><i class="fa-solid fa-envelope-open-text"></i>Messages</a>
                <a href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" data-admin-open-section="team-access"><i class="fa-solid fa-user-shield"></i>Team Access</a>
                <a href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" data-admin-open-section="file-manager"><i class="fa-solid fa-folder-tree"></i>File Manager</a>
                <a href="<?= htmlspecialchars($appointmentUrl, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-globe"></i>Public Booking</a>
            </nav>

        <small>Logged in as <?= htmlspecialchars((string) ($_SESSION['admin_name'] ?? 'Administrator'), ENT_QUOTES, 'UTF-8') ?></small>
    </aside>
    <button class="admin-sidebar-overlay" type="button" data-admin-sidebar-close aria-label="Close sidebar"></button>

    <div class="admin-main">
        <div class="admin-main-wrapper">
            <header class="admin-topbar">
            <div class="admin-topbar-start">
                <button
                    class="admin-sidebar-toggle"
                    type="button"
                    data-admin-sidebar-toggle
                    aria-label="Toggle admin menu"
                    aria-controls="admin-sidebar"
                    aria-expanded="false"
                >
                    <i class="fa-solid fa-bars" aria-hidden="true"></i>
                </button>
                <div class="admin-search admin-top-title">
                    <i class="fa-solid fa-shield-heart"></i>
                    <span>Admin Control Center</span>
                </div>
            </div>

            <div class="admin-top-actions">
                <div class="admin-pill"><?= htmlspecialchars((string) ($_SESSION['admin_username'] ?? 'admin'), ENT_QUOTES, 'UTF-8') ?></div>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="panel_action" value="admin_logout">
                    <button class="admin-btn danger" type="submit">Logout</button>
                </form>
            </div>
        </header>

        <main class="admin-content">
            <?php flash_message(); ?>

            <section class="admin-section admin-overview-shell" id="overview" data-admin-section="overview" aria-hidden="false">
                <section class="admin-hero">
                <div>
                    <p class="admin-kicker">Central control</p>
                    <h1>Golden admin dashboard with live control over core site operations.</h1>
                    <p>Appointments, admin users, recent login activity, and direct file editing are all consolidated here so the website can be managed from one screen.</p>
                    <div class="admin-hero-actions">
                        <button class="admin-btn primary" type="button" data-admin-open-section="patients">Open Patients</button>
                        <a href="<?= htmlspecialchars($appointmentUrl, ENT_QUOTES, 'UTF-8') ?>" class="admin-btn secondary">Public Booking</a>
                    </div>
                </div>

                <div class="admin-summary">
                    <div>
                        <span>Current admin</span>
                        <strong><?= htmlspecialchars((string) ($_SESSION['admin_name'] ?? 'Administrator'), ENT_QUOTES, 'UTF-8') ?></strong>
                    </div>
                    <div>
                        <span>Current module</span>
                        <strong>Dashboard and patient workspace</strong>
                    </div>
                    <div>
                        <span>File management</span>
                        <strong>Create, edit and delete editable site files</strong>
                    </div>
                    <div>
                        <span>Access level</span>
                        <strong>Full admin control</strong>
                    </div>
                </div>
                </section>

                <section class="admin-grid-4" aria-label="Dashboard statistics">
                <article class="admin-stat">
                    <div class="admin-stat-icon gold"><i class="fa-solid fa-calendar-days"></i></div>
                    <div><span>Total appointments</span><strong><?= $totalAppointments ?></strong></div>
                </article>
                <article class="admin-stat">
                    <div class="admin-stat-icon red"><i class="fa-solid fa-hourglass-half"></i></div>
                    <div><span>Pending appointments</span><strong><?= $pendingAppointments ?></strong></div>
                </article>
                <article class="admin-stat">
                    <div class="admin-stat-icon green"><i class="fa-solid fa-user-injured"></i></div>
                    <div><span>Patients</span><strong><?= $totalPatients ?></strong></div>
                </article>
                <article class="admin-stat">
                    <div class="admin-stat-icon brown"><i class="fa-solid fa-user-shield"></i></div>
                    <div><span>Active admins</span><strong><?= $activeAdmins ?></strong></div>
                </article>
                </section>

                <section class="admin-cards-container" aria-label="Admin Dashboard Cards">
                <!-- Patient Card -->
                <div class="admin-dashboard-card" data-card="patients" data-card-target="patients">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-user-injured"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Patients</h3>
                            <p><?= $totalPatients ?> Total</p>
                        </div>
                    </div>
                </div>

                <!-- Doctors Card -->
                <div class="admin-dashboard-card" data-card="doctors" data-card-target="team-access">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-user-shield"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Admin Users</h3>
                            <p><?= $activeAdmins ?> Active</p>
                        </div>
                    </div>
                </div>

                <!-- Doctors Management Card (Separate) -->
                <div class="admin-dashboard-card" data-card="doctors-management" data-card-target="doctors">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-user-doctor"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Doctors</h3>
                            <p><?= $totalDoctors > 0 ? $activeDoctorCount . ' Active' : '0 Total' ?></p>
                        </div>
                    </div>
                </div>

                <!-- Appointments Card -->
                <div class="admin-dashboard-card" data-card="appointments" data-card-target="appointments">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-calendar-days"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Appointments</h3>
                            <p><?= $pendingAppointments ?> Pending</p>
                        </div>
                    </div>
                </div>

                <!-- Activity Logs Card -->
                <div class="admin-dashboard-card" data-card="logs" data-card-target="activity-logs">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-clock-rotate-left"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Activity Logs</h3>
                            <p>Recent admin activity</p>
                        </div>
                    </div>
                </div>

                <!-- File Manager Card -->
                <div class="admin-dashboard-card" data-card="file-manager" data-card-target="file-manager">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-folder-tree"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>File Manager</h3>
                            <p>Website file control</p>
                        </div>
                    </div>
                </div>

                <!-- Departments Card -->
                <div class="admin-dashboard-card" data-card="departments" data-card-target="departments">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-hospital"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Departments</h3>
                            <p>Medical departments</p>
                        </div>
                    </div>
                </div>

                <!-- Donation Card -->
                <div class="admin-dashboard-card" data-card="donation" data-card-target="donation">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-hand-holding-heart"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Donation</h3>
                            <p>Blood & organ donation</p>
                        </div>
                    </div>
                </div>

                <!-- Hospital Info Card -->
                <div class="admin-dashboard-card" data-card="hospital" data-card-target="hospital">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-building"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Hospital</h3>
                            <p>Website content</p>
                        </div>
                    </div>
                </div>

                <!-- Website Settings Card -->
                <div class="admin-dashboard-card" data-card="settings" data-card-target="settings">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-gears"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Settings</h3>
                            <p>Website configuration</p>
                        </div>
                    </div>
                </div>

                <!-- Reports Card -->
                <div class="admin-dashboard-card" data-card="reports" data-card-target="reports">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-chart-bar"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Reports</h3>
                            <p>Analytics & statistics</p>
                        </div>
                    </div>
                </div>

                <!-- Contact Messages Card -->
                <div class="admin-dashboard-card admin-dashboard-card-message" data-card="messages" data-card-target="messages">
                    <span class="dashboard-message-badge" aria-label="<?= htmlspecialchars((string) $openMessageCount, ENT_QUOTES, 'UTF-8') ?> pending replies">
                        <?= htmlspecialchars((string) $openMessageCount, ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-envelope"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Messages</h3>
                            <p><?= $openMessageCount ?> pending replies</p>
                        </div>
                    </div>
                </div>

                <!-- Blog/News Card -->
                <div class="admin-dashboard-card" data-card="blog" data-card-target="blog">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-newspaper"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Blog</h3>
                            <p>News & articles</p>
                        </div>
                    </div>
                </div>

                <!-- Wellness Card -->
                <div class="admin-dashboard-card" data-card="wellness" data-card-target="wellness">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-spa"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Wellness</h3>
                            <p>Health programs</p>
                        </div>
                    </div>
                </div>

                <!-- Reception Access Card -->
                <a class="admin-dashboard-card" data-card="reception" href="<?= htmlspecialchars($receptionLaunchUrl, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="card-header-simple">
                        <div class="card-icon-large">
                            <i class="fa-solid fa-user-tie"></i>
                        </div>
                        <div class="card-info-vertical">
                            <h3>Reception</h3>
                            <p>Reception services</p>
                        </div>
                    </div>
                </a>
            </section>
            </section>

            <section
                class="admin-section admin-patient-section"
                id="patients"
                data-admin-section="patients"
                data-section-loaded="<?= isset($preloadedSections['patients']) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections['patients'])): ?>
                    <?= panel_render_section_content($conn, 'patients', $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder('Patients workspace', 'Patients section khulte hi live data aur tools load ho jayenge.') ?>
                <?php endif; ?>
            </section>

            <section
                class="admin-section admin-doctor-section"
                id="doctors"
                data-admin-section="doctors"
                data-section-loaded="<?= isset($preloadedSections['doctors']) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections['doctors'])): ?>
                    <?= panel_render_section_content($conn, 'doctors', $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder('Doctors workspace', 'Doctor management tools ko open karte hi current records render honge.') ?>
                <?php endif; ?>
            </section>

            <section
                class="admin-section admin-appointment-section"
                id="appointments"
                data-admin-section="appointments"
                data-section-loaded="<?= isset($preloadedSections['appointments']) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections['appointments'])): ?>
                    <?= panel_render_section_content($conn, 'appointments', $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder('Appointments workspace', 'Appointments ka detailed panel zarurat par hi load hoga.') ?>
                <?php endif; ?>
            </section>

            <section
                class="admin-section admin-report-section"
                id="reports"
                data-admin-section="reports"
                data-section-loaded="<?= isset($preloadedSections['reports']) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections['reports'])): ?>
                    <?= panel_render_section_content($conn, 'reports', $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder('Reports workspace', 'Reports section open hote hi analytics aur forms ready milenge.') ?>
                <?php endif; ?>
            </section>

            <section
                class="admin-section admin-admin-section"
                id="team-access"
                data-admin-section="team-access"
                data-section-loaded="<?= isset($preloadedSections['team-access']) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections['team-access'])): ?>
                    <?= panel_render_section_content($conn, 'team-access', $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder('Team access workspace', 'Admin users aur permissions ka panel demand par load hoga.') ?>
                <?php endif; ?>
            </section>

            <section
                class="admin-section admin-activity-section"
                id="activity-logs"
                data-admin-section="activity-logs"
                data-section-loaded="<?= isset($preloadedSections['activity-logs']) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections['activity-logs'])): ?>
                    <?= panel_render_section_content($conn, 'activity-logs', $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder('Activity logs workspace', 'Recent login activity open karte hi fetch hogi.') ?>
                <?php endif; ?>
            </section>

            <section
                class="admin-section admin-message-section"
                id="messages"
                data-admin-section="messages"
                data-section-loaded="<?= isset($preloadedSections['messages']) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections['messages'])): ?>
                    <?= panel_render_section_content($conn, 'messages', $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder('Messages workspace', 'Contact inquiries aur reply tools section open karte hi load honge.') ?>
                <?php endif; ?>
            </section>

            <section
                class="admin-section admin-file-section"
                id="file-manager"
                data-admin-section="file-manager"
                data-section-loaded="<?= isset($preloadedSections['file-manager']) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections['file-manager'])): ?>
                    <?= panel_render_section_content($conn, 'file-manager', $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder('File manager workspace', 'File tree aur editor tab khulte hi safely load honge.') ?>
                <?php endif; ?>
            </section>

            <?php
            $siteModuleMeta = [
                'departments' => ['Departments workspace', 'Medical departments aur status controls open karte hi load honge.'],
                'donation' => ['Donation desk', 'Blood aur organ donation requests open karte hi load honge.'],
                'hospital' => ['Hospital content', 'Services, About Us aur testimonials open karte hi load honge.'],
                'settings' => ['Website settings', 'Site configuration open karte hi load hogi.'],
                'blog' => ['Blog & articles', 'Blog posts aur publishing tools open karte hi load honge.'],
                'wellness' => ['Wellness programs', 'Mental wellness aur treatment programs open karte hi load honge.'],
            ];
            foreach ($siteModuleMeta as $moduleKey => [$moduleTitle, $moduleCopy]):
            ?>
            <section
                class="admin-section"
                id="<?= htmlspecialchars($moduleKey, ENT_QUOTES, 'UTF-8') ?>"
                data-admin-section="<?= htmlspecialchars($moduleKey, ENT_QUOTES, 'UTF-8') ?>"
                data-section-loaded="<?= isset($preloadedSections[$moduleKey]) ? 'true' : 'false' ?>"
                hidden
                aria-hidden="true"
            >
                <?php if (isset($preloadedSections[$moduleKey])): ?>
                    <?= panel_render_section_content($conn, $moduleKey, $panelUrl, $searchQuery, $csrfToken) ?>
                <?php else: ?>
                    <?= panel_render_section_placeholder($moduleTitle, $moduleCopy) ?>
                <?php endif; ?>
            </section>
            <?php endforeach; ?>
        </main>
        </div>
    </div>
</div>


<script>
// Set global variables for JavaScript
window.adminAppRoot = <?= json_encode($appRoot) ?>;
window.adminPanelBaseUrl = <?= json_encode($panelUrl) ?>;
window.csrfToken = <?= json_encode($csrfToken) ?>;
window.adminInitialSection = <?= json_encode($initialSection) ?>;
window.patientInitialFeature = <?= json_encode($initialPatientFeature) ?>;
window.adminManagementInitialFeature = <?= json_encode($initialAdminFeature) ?>;
window.doctorManagementInitialFeature = <?= json_encode($initialDoctorFeature) ?>;
window.appointmentManagementInitialFeature = <?= json_encode($initialAppointmentFeature) ?>;
window.reportManagementInitialFeature = <?= json_encode($initialReportFeature) ?>;
window.adminHasQueuedAlerts = <?= json_encode(admin_has_queued_alerts()) ?>;
</script>
</body>
</html>
