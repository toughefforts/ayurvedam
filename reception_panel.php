<?php
if (ob_get_level() === 0) {
    ob_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/reception_auth.php';
require_once __DIR__ . '/others/messages.php';
require_once __DIR__ . '/others/site_modules.php';

reception_ensure_schema($conn);
reception_require_login();
require_once __DIR__ . '/patient_management/patient_management.php';
require_once __DIR__ . '/doctor_management/doctor_management.php';
require_once __DIR__ . '/appointments/appointment_management/appointment_management.php';
ob_start();
$activityLogsAutoRender = false;
require_once __DIR__ . '/others/activity_logs.php';
ob_end_clean();
unset($activityLogsAutoRender);
require_once __DIR__ . '/others/report_management/report_management.php';

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/reception_panel.php');
$appRoot = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
$appRoot = $appRoot === '/' ? '' : $appRoot;

$panelUrl = reception_url('/reception_panel');
define('PANEL_TYPE', 'reception');
$fragmentSection = trim((string) ($_GET['fragment'] ?? ''));
$isFragmentRequest = $fragmentSection !== '';
$overviewSectionUrl = $panelUrl;
$patientSectionUrl = $panelUrl;
$appointmentSectionUrl = $panelUrl;
$doctorSectionUrl = $panelUrl;
$reportSectionUrl = $panelUrl;
$activityLogsSectionUrl = $panelUrl;
$messagesSectionUrl = $panelUrl;
$panelCssUrl = $appRoot . '/assets/css/reception/reception_panel.css';
$moduleOptionCardsCssUrl = $appRoot . '/assets/css/module_option_cards.css';
$logoUrl = $appRoot . '/assets/images/AyurVedam.png';
$logoutUrl = reception_url('/reception_logout');
$patientManagementCssUrl = $appRoot . '/assets/css/admin/patient_management.css';
$doctorManagementCssUrl = $appRoot . '/assets/css/admin/doctor_management.css';
$appointmentManagementCssUrl = $appRoot . '/assets/css/appointment/appointment_management.css';
$reportManagementCssUrl = $appRoot . '/assets/css/admin/report_management.css';
$activityLogsCssUrl = $appRoot . '/assets/css/admin/activity_logs.css';
$messagesCssUrl = $appRoot . '/assets/css/admin/messages.css';
$patientManagementJsUrl = $appRoot . '/assets/js/admin/patient_management.js';
$doctorManagementJsUrl = $appRoot . '/assets/js/admin/doctor_management.js';
$appointmentManagementJsUrl = $appRoot . '/assets/js/admin/appointment_management.js';
$patientManagementSectionId = 'reception-patient-management';
$doctorManagementSectionId = 'reception-doctor-management';
$appointmentManagementSectionId = 'reception-appointment-management';
$reportManagementSectionId = 'reception-report-management';
$activityLogsSectionId = 'reception-activity-logs';

if (empty($_SESSION['reception_csrf'])) {
    $_SESSION['reception_csrf'] = bin2hex(random_bytes(24));
}
$csrfToken = (string) $_SESSION['reception_csrf'];

function rp_status_class(?string $status): string
{
    $value = strtolower(trim((string) $status));

    if (in_array($value, ['approved', 'confirmed', 'available', 'done', 'success', 'replied', 'reviewed', 'resolved'], true)) {
        return 'success';
    }

    if (in_array($value, ['pending', 'scheduled', 'live', 'warning', 'new', 'open', 'info', ''], true)) {
        return 'warning';
    }

    return 'danger';
}

function rp_format_date(?string $dateValue, string $fallback = 'Not available'): string
{
    if (!$dateValue) {
        return $fallback;
    }

    $timestamp = strtotime($dateValue);
    return $timestamp ? date('d M Y', $timestamp) : $fallback;
}

function rp_format_datetime(?string $dateValue, string $fallback = 'Not available'): string
{
    if (!$dateValue) {
        return $fallback;
    }

    $timestamp = strtotime($dateValue);
    return $timestamp ? date('d M Y h:i A', $timestamp) : $fallback;
}

function rp_format_time(?string $timeValue, string $fallback = 'TBD'): string
{
    if (!$timeValue) {
        return $fallback;
    }

    $timestamp = strtotime($timeValue);
    return $timestamp ? date('h:i A', $timestamp) : $fallback;
}

function rp_count(mysqli $conn, string $sql): int
{
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return 0;
    }

    $row = mysqli_fetch_row($result);
    mysqli_free_result($result);
    return (int) ($row[0] ?? 0);
}

function rp_fetch_all(mysqli $conn, string $sql): array
{
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        return [];
    }

    $rows = mysqli_fetch_all($result, MYSQLI_ASSOC);
    mysqli_free_result($result);
    return $rows;
}

function rp_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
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

function rp_excerpt(?string $text, int $length = 150): string
{
    $value = trim((string) $text);

    if ($value === '') {
        return 'No details shared yet.';
    }

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($value) > $length
            ? rtrim(mb_substr($value, 0, $length - 1)) . '...'
            : $value;
    }

    return strlen($value) > $length
        ? rtrim(substr($value, 0, $length - 1)) . '...'
        : $value;
}

function rp_patient_feature_from_action(string $action): string
{
    $action = strtolower(trim($action));

    if ($action === 'patient_add') {
        return 'add-patient';
    }

    if ($action === 'patient_delete') {
        return 'delete-patient';
    }

    if (in_array($action, ['patient_edit_select', 'patient_edit_clear', 'patient_edit'], true)) {
        return 'edit-patient';
    }

    if (in_array($action, ['patient_view_select', 'patient_view_clear'], true)) {
        return 'view-patient';
    }

    if (in_array($action, ['patient_search', 'patient_search_clear'], true)) {
        return 'search-patient';
    }

    if (in_array($action, ['pending_patient_view', 'pending_patient_close_view', 'pending_patient_approve', 'pending_patient_reject'], true)) {
        return 'pending-patients';
    }

    if (in_array($action, ['rejected_patient_view', 'rejected_patient_close_view', 'rejected_patient_pending', 'rejected_patient_approve'], true)) {
        return 'rejected-patients';
    }

    if (in_array($action, ['approved_patient_view', 'approved_patient_close_view', 'approved_patient_pending', 'approved_patient_reject'], true)) {
        return 'approved-patients';
    }

    return '';
}

function rp_doctor_feature_from_action(string $action): string
{
    $action = strtolower(trim($action));

    if ($action === 'doctor_add') {
        return 'add-doctor';
    }

    if (in_array($action, ['doctor_delete', 'doctor_delete_search', 'doctor_delete_search_clear'], true)) {
        return 'delete-doctor';
    }

    if (in_array($action, ['doctor_edit_select', 'doctor_edit_clear', 'doctor_edit_search', 'doctor_edit_search_clear', 'doctor_update'], true)) {
        return 'edit-doctor';
    }

    if (in_array($action, ['doctor_view_select', 'doctor_view_clear', 'doctor_view_search', 'doctor_view_search_clear'], true)) {
        return 'view-doctor';
    }

    if (in_array($action, ['doctor_search', 'doctor_search_clear'], true)) {
        return 'search-doctor';
    }

    return '';
}

function rp_appointment_feature_from_action(string $action, string $requestedFeature = ''): string
{
    $requestedFeature = strtolower(trim($requestedFeature));
    if ($requestedFeature !== '') {
        return $requestedFeature;
    }

    $action = strtolower(trim($action));

    if ($action === 'appointment_add') {
        return 'add-appointment';
    }

    if (in_array($action, ['appointment_delete_search', 'appointment_delete_record'], true)) {
        return 'delete-appointment';
    }

    if (in_array($action, ['appointment_search', 'appointment_search_clear'], true)) {
        return 'search-appointment';
    }

    if (in_array($action, ['appointment_pending_search', 'appointment_pending_search_reset', 'appointment_pending_status'], true)) {
        return 'pending-appointments';
    }

    if (in_array($action, ['appointment_confirmed_search', 'appointment_confirmed_search_reset'], true)) {
        return 'confirmed-appointments';
    }

    if (in_array($action, ['appointment_cancelled_search', 'appointment_cancelled_search_reset'], true)) {
        return 'cancelled-appointments';
    }

    if (in_array($action, ['appointment_analytics_filter', 'appointment_analytics_reset'], true)) {
        return 'appointment-analytics';
    }

    return '';
}

function rp_report_feature_from_action(string $action): string
{
    $action = strtolower(trim($action));

    if ($action === 'report_add') {
        return 'add-report';
    }

    if (in_array($action, ['report_delete', 'report_delete_search', 'report_delete_search_clear'], true)) {
        return 'delete-report';
    }

    if (in_array($action, ['report_edit_select', 'report_edit_clear', 'report_edit', 'report_edit_search', 'report_edit_search_clear', 'report_update'], true)) {
        return 'edit-report';
    }

    if (in_array($action, ['report_view_select', 'report_view_clear', 'report_view_search', 'report_view_search_clear'], true)) {
        return 'view-report';
    }

    if (in_array($action, ['report_search', 'report_search_clear'], true)) {
        return 'search-report';
    }

    if (in_array($action, ['report_analytics_filter', 'report_analytics_reset'], true)) {
        return 'report-analytics';
    }

    if (in_array($action, ['report_pending_search', 'report_pending_search_reset', 'report_pending_status'], true)) {
        return 'pending-reports';
    }

    if (in_array($action, ['report_completed_search', 'report_completed_search_reset'], true)) {
        return 'completed-reports';
    }

    return '';
}

function reception_panel_is_lazy_section(string $sectionId): bool
{
    static $lazySections = ['patients', 'doctors', 'appointments', 'reports', 'activity-logs', 'messages', 'departments', 'donation'];

    return in_array($sectionId, $lazySections, true);
}

function reception_render_section_placeholder(string $title, string $copy): string
{
    ob_start();
    ?>
    <div class="rp-section-placeholder" data-rp-section-placeholder>
        <div class="rp-section-placeholder-icon">
            <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
        </div>
        <h3><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></h3>
        <p><?= htmlspecialchars($copy, ENT_QUOTES, 'UTF-8') ?></p>
    </div>
    <?php

    return (string) ob_get_clean();
}

function reception_render_activity_logs_section(mysqli $conn): string
{
    $tableExists = function_exists('activity_logs_table_exists')
        ? activity_logs_table_exists($conn, 'login_logs')
        : false;
    $summary = function_exists('activity_logs_fetch_summary')
        ? activity_logs_fetch_summary($conn, 'reception')
        : ['total_logs' => 0, 'today_logs' => 0, 'success_logs' => 0, 'failed_logs' => 0, 'unique_users' => 0];
    $rows = function_exists('activity_logs_fetch_rows')
        ? activity_logs_fetch_rows($conn, 50, 'reception')
        : [];

    return function_exists('activity_logs_render')
        ? activity_logs_render($summary, $rows, $tableExists, ['user_type' => 'reception', 'panel_label' => 'Reception'])
        : '';
}

function reception_render_section_content(mysqli $conn, string $sectionId): string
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

        case 'activity-logs':
            return reception_render_activity_logs_section($conn);

        case 'messages':
            return messages_render(messages_build_context($conn));

        case 'departments':
        case 'donation':
            $rpCsrf = (string) ($_SESSION['reception_csrf'] ?? '');
            return site_modules_render_section($conn, $sectionId, reception_url('/reception_panel'), $rpCsrf, 'reception');

        default:
            return '';
    }
}

function rp_send_patient_approval_email(array $patient): bool
{
    $email = trim((string) ($patient['email'] ?? ''));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $patientName = (string) ($patient['name'] ?? 'Patient');
    $patientId = (string) ($patient['ayur_id'] ?? '');
    if ($patientId === '') {
        return false;
    }

    $subject = 'AyurVedam Registration Approved';
    $headline = 'Your patient registration has been approved';
    $plainBody = "Dear {$patientName},\n\nYour AyurVedam registration has been approved by the reception team.\n\nPatient ID: {$patientId}\n\nUse this patient ID for future login, appointments, and support requests.\n\nRegards,\nAyurVedam Reception";

    $htmlBody = '
        <div style="font-family:Poppins,Arial,sans-serif;background:#f4f8f6;padding:24px;color:#17332d;">
            <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:18px;padding:32px;border:1px solid #e4efeb;">
                <p style="margin:0 0 8px;color:#0f6b5b;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;">AyurVedam Patient Registration</p>
                <h2 style="margin:0 0 12px;font-size:28px;color:#17332d;">' . htmlspecialchars($headline, ENT_QUOTES, 'UTF-8') . '</h2>
                <p style="margin:0 0 14px;line-height:1.7;">Dear ' . htmlspecialchars($patientName, ENT_QUOTES, 'UTF-8') . ', your registration has been approved by the reception team.</p>
                <div style="margin:0 0 14px;padding:16px 18px;border-radius:16px;background:#f8fbfa;border:1px solid #dcebe6;">
                    <span style="display:block;font-size:12px;letter-spacing:0.08em;text-transform:uppercase;color:#60746f;">Patient ID</span>
                    <strong style="display:block;margin-top:6px;font-size:26px;color:#0f6b5b;">' . htmlspecialchars($patientId, ENT_QUOTES, 'UTF-8') . '</strong>
                </div>
                <p style="margin:0;line-height:1.7;">Please use this patient ID for future login, appointments, and support requests.</p>
            </div>
        </div>';

    return send_ayurvedam_mail($email, $patientName, $subject, $htmlBody, $plainBody);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['panel_action'] ?? ''));
    $postedToken = (string) ($_POST['csrf_token'] ?? '');

    if ($action === 'dispatch_reception_alerts') {
        header('Content-Type: application/json; charset=UTF-8');

        if (!hash_equals($csrfToken, $postedToken)) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'Invalid reception session token.']);
            exit;
        }

        echo json_encode([
            'status' => 'success',
            'sent' => reception_dispatch_queued_alerts(),
        ]);
        exit;
    }

    if (!hash_equals($csrfToken, $postedToken)) {
        $_SESSION['error'] = 'Your session token is invalid. Please refresh and try again.';

        $requestedSection = trim((string) ($_POST['requested_section'] ?? 'patients'));
        $requestedFeature = trim((string) (
            $_POST['requested_feature']
            ?? $_POST['requested_patient_feature']
            ?? $_POST['requested_doctor_feature']
            ?? $_POST['requested_appointment_feature']
            ?? 'pending-patients'
        ));

        $_SESSION['reception_panel_initial_section'] = $requestedSection !== '' ? $requestedSection : 'patients';
        $_SESSION['reception_panel_initial_feature'] = $requestedFeature !== '' ? $requestedFeature : 'pending-patients';

        header('Location: ' . $panelUrl);
        exit;
    }

    messages_handle_action($conn, $action, $panelUrl);
    site_modules_handle_action($conn, $action, $panelUrl, 'reception');

    if (isset($_POST['patient_action'], $_POST['patient_id'])) {
        $patientId = (int) $_POST['patient_id'];
        $status = $_POST['patient_action'] === 'approve' ? 'approved' : 'rejected';

        $patientStmt = mysqli_prepare($conn, "SELECT id, ayur_id, name, email FROM patients WHERE id = ? LIMIT 1");
        $patient = null;

        if ($patientStmt) {
            mysqli_stmt_bind_param($patientStmt, 'i', $patientId);
            mysqli_stmt_execute($patientStmt);
            $patientResult = mysqli_stmt_get_result($patientStmt);
            $patient = $patientResult ? mysqli_fetch_assoc($patientResult) : null;
            mysqli_stmt_close($patientStmt);
        }

        $stmt = mysqli_prepare($conn, "UPDATE patients SET approval_status = ? WHERE id = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'si', $status, $patientId);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

            if ($status === 'approved') {
                $mailSent = $patient ? rp_send_patient_approval_email($patient) : false;
                $_SESSION['success'] = $mailSent
                    ? 'Patient registration approved and patient ID email sent successfully.'
                    : 'Patient registration approved successfully.';
            } else {
                $_SESSION['success'] = 'Patient registration rejected successfully.';
            }
        } else {
            $_SESSION['error'] = 'Unable to update the patient approval status.';
        }

        $requestedSection = trim((string) ($_POST['requested_section'] ?? 'patients'));
        $requestedFeature = trim((string) (
            $_POST['requested_feature']
            ?? $_POST['requested_patient_feature']
            ?? 'pending-patients'
        ));

        $_SESSION['reception_panel_initial_section'] = $requestedSection !== '' ? $requestedSection : 'patients';
        $_SESSION['reception_panel_initial_feature'] = $requestedFeature !== '' ? $requestedFeature : 'pending-patients';

        header('Location: ' . $panelUrl);
        exit;
    }

    if (isset($_POST['appointment_action'], $_POST['appointment_id'])) {
        $appointmentId = (int) $_POST['appointment_id'];
        $statusMap = [
            'confirm' => 'confirmed',
            'approve' => 'confirmed',
            'confirmed' => 'confirmed',
            'reject' => 'rejected',
            'pending' => 'pending',
        ];
        $nextStatus = $statusMap[$_POST['appointment_action']] ?? 'pending';

        // Fetch appointment details before updating for email
        $appointmentStmt = mysqli_prepare($conn, "SELECT * FROM appointments WHERE id = ? LIMIT 1");
        $appointment = null;
        if ($appointmentStmt) {
            mysqli_stmt_bind_param($appointmentStmt, 'i', $appointmentId);
            mysqli_stmt_execute($appointmentStmt);
            $result = mysqli_stmt_get_result($appointmentStmt);
            if ($result && $row = mysqli_fetch_assoc($result)) {
                $appointment = $row;
            }
            mysqli_stmt_close($appointmentStmt);
        }

        $stmt = mysqli_prepare($conn, "UPDATE appointments SET status = ? WHERE id = ? LIMIT 1");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'si', $nextStatus, $appointmentId);
            $updated = mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            
            if ($updated) {
                // Send email notification if appointment was found and status changed
                if ($appointment && in_array($nextStatus, ['confirmed', 'rejected'])) {
                    require_once __DIR__ . '/includes/env.php';
                    require_once __DIR__ . '/includes/mailer.php';
                    
                    $patientName = trim((string) ($appointment['name'] ?? 'Patient'));
                    $patientEmail = trim((string) ($appointment['email'] ?? ''));
                    $appointmentToken = trim((string) ($appointment['appointment_token'] ?? ''));
                    $department = trim((string) ($appointment['department'] ?? 'Not specified'));
                    $doctor = trim((string) ($appointment['doctor'] ?? 'Not specified'));
                    $date = trim((string) ($appointment['date'] ?? ''));
                    $time = trim((string) ($appointment['time'] ?? ''));
                    $phone = trim((string) ($appointment['phone'] ?? ''));

                    if ($patientEmail !== '') {
                        // Generate login URL
                        $baseUrl = AyurVedamEnv::get('APP_URL', 'http://localhost/ayurvedam');
                        $loginUrl = $baseUrl . '/login';
                        
                        if ($nextStatus === 'confirmed') {
                            $subject = "Your AyurVedam Appointment Has Been Approved!";
                            
                            $htmlBody = '
                            <!DOCTYPE html>
                            <html>
                            <head>
                                <meta charset="UTF-8">
                                <title>AyurVedam - Appointment Approved</title>
                            </head>
                            <body style="font-family: Arial, sans-serif; padding: 20px; background: #f4f7f6;">
                                <div style="max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 0 20px rgba(0,0,0,0.1);">
                                    <h1 style="color: #0f6b5b; text-align: center;">🌿 AyurVedam</h1>
                                    <h2 style="color: #0f6b5b; text-align: center;">Appointment Approved!</h2>
                                    
                                    <p>Dear <strong>' . htmlspecialchars($patientName) . '</strong>,</p>
                                    
                                    <div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin: 20px 0; border: 1px solid #c3e6cb;">
                                        <strong>🎉 Great News!</strong> Your appointment request with AyurVedam has been <strong style="color: #047857;">successfully approved</strong>!
                                    </div>
                                    
                                    <div style="background: #eef5f1; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #0f6b5b;">
                                        <h3 style="color: #0f6b5b; margin-top: 0;">📅 Your Appointment Details:</h3>
                                        <p><strong>Appointment Token:</strong> ' . htmlspecialchars($appointmentToken) . '</p>
                                        <p><strong>Department:</strong> ' . htmlspecialchars($department) . '</p>
                                        <p><strong>Doctor:</strong> ' . htmlspecialchars($doctor) . '</p>
                                        <p><strong>Date:</strong> ' . htmlspecialchars($date) . '</p>
                                        <p><strong>Time:</strong> ' . htmlspecialchars($time) . '</p>
                                    </div>
                                    
                                    <p>Please arrive 15 minutes before your scheduled appointment time. Bring your ID proof and any relevant medical documents.</p>
                                    
                                    <p style="text-align: center; margin: 30px 0;">
                                        <a href="' . htmlspecialchars($loginUrl) . '" style="background: #0f6b5b; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; font-weight: bold;">Login to Your Account</a>
                                    </p>
                                    
                                    <p>We look forward to serving you at AyurVedam!</p>
                                    
                                    <div style="text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666;">
                                        <p>© 2024 AyurVedam. All rights reserved.</p>
                                        <p>This is an automated message. Please do not reply to this email.</p>
                                    </div>
                                </div>
                            </body>
                            </html>';
                            
                            $plainBody = "Dear {$patientName},

🎉 Great News! Your appointment request with AyurVedam has been successfully approved!

📅 Your Appointment Details:
Appointment Token: {$appointmentToken}
Department: {$department}
Doctor: {$doctor}
Date: {$date}
Time: {$time}

Please arrive 15 minutes before your scheduled appointment time. Bring your ID proof and any relevant medical documents.

Login to your account: {$loginUrl}

We look forward to serving you at AyurVedam!

© 2024 AyurVedam. All rights reserved.
This is an automated message. Please do not reply to this email.";
                            
                        } else {
                            $subject = "Update on Your AyurVedam Appointment Request";
                            
                            $htmlBody = '
                            <!DOCTYPE html>
                            <html>
                            <head>
                                <meta charset="UTF-8">
                                <title>AyurVedam - Appointment Update</title>
                            </head>
                            <body style="font-family: Arial, sans-serif; padding: 20px; background: #f4f7f6;">
                                <div style="max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 0 20px rgba(0,0,0,0.1);">
                                    <h1 style="color: #0f6b5b; text-align: center;">🌿 AyurVedam</h1>
                                    <h2 style="color: #dc2626; text-align: center;">Appointment Update</h2>
                                    
                                    <p>Dear <strong>' . htmlspecialchars($patientName) . '</strong>,</p>
                                    
                                    <p>We regret to inform you that your appointment request with AyurVedam could not be approved at this time.</p>
                                    
                                    <div style="background: #fef2f2; padding: 20px; border-radius: 8px; margin: 20px 0; border-left: 4px solid #dc2626;">
                                        <h3 style="color: #dc2626; margin-top: 0;">Appointment Details:</h3>
                                        <p><strong>Appointment Token:</strong> ' . htmlspecialchars($appointmentToken) . '</p>
                                        <p><strong>Department:</strong> ' . htmlspecialchars($department) . '</p>
                                    </div>
                                    
                                    <p>This could be due to scheduling conflicts or doctor availability. If you believe this is an error, or if you would like to submit a new appointment request, please contact our support team for assistance.</p>
                                    
                                    <p style="text-align: center; margin: 30px 0;">
                                        <a href="' . htmlspecialchars($loginUrl) . '" style="background: #0f6b5b; color: white; padding: 12px 30px; text-decoration: none; border-radius: 5px; font-weight: bold;">Login to Your Account</a>
                                    </p>
                                    
                                    <p>We appreciate your interest in AyurVedam and hope to serve you in the future.</p>
                                    
                                    <div style="text-align: center; margin-top: 30px; padding-top: 20px; border-top: 1px solid #eee; font-size: 12px; color: #666;">
                                        <p>© 2024 AyurVedam. All rights reserved.</p>
                                        <p>This is an automated message. Please do not reply to this email.</p>
                                    </div>
                                </div>
                            </body>
                            </html>';
                            
                            $plainBody = "Dear {$patientName},

We regret to inform you that your appointment request with AyurVedam could not be approved at this time.

Appointment Details:
Appointment Token: {$appointmentToken}
Department: {$department}

This could be due to scheduling conflicts or doctor availability. If you believe this is an error, or if you would like to submit a new appointment request, please contact our support team for assistance.

Login to your account: {$loginUrl}

We appreciate your interest in AyurVedam and hope to serve you in the future.

© 2024 AyurVedam. All rights reserved.
This is an automated message. Please do not reply to this email.";
                        }
                        
                        // Send email
                        $emailSent = send_ayurvedam_mail($patientEmail, $patientName, $subject, $htmlBody, $plainBody);
                        
                        // Log email sending result
                        error_log("Reception Panel Appointment {$nextStatus} - Email sent: " . ($emailSent ? 'YES' : 'NO') . " - Patient: {$patientName} - Email: {$patientEmail}");
                        
                        if ($emailSent) {
                            $_SESSION['success'] = 'Appointment status updated successfully. ' . ($nextStatus === 'confirmed' ? 'Approval' : 'Rejection') . ' email has been sent to the patient.';
                        } else {
                            $_SESSION['success'] = 'Appointment status updated successfully, but ' . ($nextStatus === 'confirmed' ? 'approval' : 'rejection') . ' email could not be sent.';
                        }
                    } else {
                        $_SESSION['success'] = 'Appointment status updated successfully.';
                    }
                } else {
                    $_SESSION['success'] = 'Appointment status updated successfully.';
                }
            } else {
                $_SESSION['error'] = 'Unable to update the appointment status.';
            }
        } else {
            $_SESSION['error'] = 'Unable to update the appointment status.';
        }

        $requestedSection = trim((string) ($_POST['requested_section'] ?? 'appointments'));
        $requestedFeature = trim((string) (
            $_POST['requested_feature']
            ?? $_POST['requested_appointment_feature']
            ?? 'pending-appointments'
        ));

        $_SESSION['reception_panel_initial_section'] = $requestedSection !== '' ? $requestedSection : 'appointments';
        $_SESSION['reception_panel_initial_feature'] = $requestedFeature !== '' ? $requestedFeature : 'pending-appointments';

        header('Location: ' . $panelUrl);
        exit;
    }

    if (isset($_POST['doctor_id'], $_POST['doctor_availability'])) {
        $doctorId = (int) $_POST['doctor_id'];
        $availability = trim((string) ($_POST['doctor_availability'] ?? ''));

        if ($availability === '') {
            $_SESSION['error'] = 'Please enter an availability value for the doctor.';
        } else {
            $stmt = mysqli_prepare($conn, "UPDATE doctors SET availability = ? WHERE id = ? LIMIT 1");
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'si', $availability, $doctorId);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $_SESSION['success'] = 'Doctor availability updated successfully.';
            } else {
                $_SESSION['error'] = 'Unable to update doctor availability.';
            }
        }

        $requestedSection = trim((string) ($_POST['requested_section'] ?? 'doctors'));
        $requestedFeature = trim((string) (
            $_POST['requested_feature']
            ?? $_POST['requested_doctor_feature']
            ?? 'edit-doctor'
        ));

        $_SESSION['reception_panel_initial_section'] = $requestedSection !== '' ? $requestedSection : 'doctors';
        $_SESSION['reception_panel_initial_feature'] = $requestedFeature !== '' ? $requestedFeature : 'edit-doctor';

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
        $_SESSION['reception_panel_initial_section'] = 'reports';
        $_SESSION['reception_panel_initial_feature'] = 'edit-report';

        if ($selectedReportId !== '') {
            $_SESSION['reception_panel_selected_edit_report_id'] = $selectedReportId;
        } else {
            unset($_SESSION['reception_panel_selected_edit_report_id']);
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_edit_clear') {
        unset($_SESSION['reception_panel_selected_edit_report_id']);
        $_SESSION['reception_panel_initial_section'] = 'reports';
        $_SESSION['reception_panel_initial_feature'] = 'edit-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_delete_select') {
        $selectedReportId = trim((string) ($_POST['report_id'] ?? ''));
        $_SESSION['reception_panel_initial_section'] = 'reports';
        $_SESSION['reception_panel_initial_feature'] = 'delete-report';

        if ($selectedReportId !== '') {
            $_SESSION['reception_panel_selected_delete_report_id'] = $selectedReportId;
        } else {
            unset($_SESSION['reception_panel_selected_delete_report_id']);
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_delete_clear') {
        unset($_SESSION['reception_panel_selected_delete_report_id']);
        $_SESSION['reception_panel_initial_section'] = 'reports';
        $_SESSION['reception_panel_initial_feature'] = 'delete-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_view_select') {
        $selectedReportId = trim((string) ($_POST['report_id'] ?? ''));
        $_SESSION['reception_panel_initial_section'] = 'reports';
        $_SESSION['reception_panel_initial_feature'] = 'view-report';

        if ($selectedReportId !== '') {
            $_SESSION['reception_panel_selected_view_report_id'] = $selectedReportId;
        } else {
            unset($_SESSION['reception_panel_selected_view_report_id']);
        }

        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_view_clear') {
        unset($_SESSION['reception_panel_selected_view_report_id']);
        $_SESSION['reception_panel_initial_section'] = 'reports';
        $_SESSION['reception_panel_initial_feature'] = 'view-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_search') {
        $_SESSION['reception_panel_report_search_term'] = trim((string) ($_POST['report_search_term'] ?? ''));
        $_SESSION['reception_panel_initial_section'] = 'reports';
        $_SESSION['reception_panel_initial_feature'] = 'search-report';
        header('Location: ' . $panelUrl);
        exit;
    }

    if ($action === 'report_search_clear') {
        unset($_SESSION['reception_panel_report_search_term']);
        $_SESSION['reception_panel_initial_section'] = 'reports';
        $_SESSION['reception_panel_initial_feature'] = 'search-report';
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
}

$pendingPatients = reception_table_exists($conn, 'patients')
    ? rp_fetch_all(
        $conn,
        "SELECT id, ayur_id, name, email, phone, created_at, approval_status
         FROM patients
         WHERE approval_status = 'pending'
         ORDER BY created_at DESC
         LIMIT 8"
    )
    : [];

$recentPatients = reception_table_exists($conn, 'patients')
    ? rp_fetch_all(
        $conn,
        "SELECT id, ayur_id, name, city, phone, email, approval_status, created_at
         FROM patients
         ORDER BY created_at DESC
         LIMIT 8"
    )
    : [];

$appointments = reception_table_exists($conn, 'appointments')
    ? rp_fetch_all(
        $conn,
        "SELECT id, name, email, department, doctor, date, time, status, created_at
         FROM appointments
         ORDER BY created_at DESC
         LIMIT 8"
    )
    : [];

$doctors = reception_table_exists($conn, 'doctors')
    ? rp_fetch_all(
        $conn,
        "SELECT id, name, qualification, specialty, experience, availability, department
         FROM doctors
         ORDER BY name ASC
         LIMIT 8"
    )
    : [];

messages_ensure_schema($conn);
$recentMessages = messages_fetch_rows($conn, 8);
$messageSummary = messages_fetch_summary($conn);

$departmentCatalog = reception_table_exists($conn, 'departments')
    ? rp_fetch_all(
        $conn,
        "SELECT id, name, description, link, type, status
         FROM departments
         WHERE status = 1
         ORDER BY FIELD(type, 'top', 'more'), name ASC
         LIMIT 8"
    )
    : [];

$bloodDonationQueue = reception_table_exists($conn, 'blood_donations')
    ? rp_fetch_all(
        $conn,
        "SELECT id, donor_id, full_name, blood_group, mobile, preferred_date, preferred_time, donation_center, admin_status, created_at
         FROM blood_donations
         ORDER BY created_at DESC
         LIMIT 8"
    )
    : [];

$logs = reception_table_exists($conn, 'login_logs')
    ? rp_fetch_all(
        $conn,
        "SELECT username, ip_address, status, note, created_at
         FROM login_logs
         WHERE user_type = 'reception'
         ORDER BY created_at DESC
         LIMIT 8"
    )
    : [];

$totalPatients = reception_table_exists($conn, 'patients') ? rp_count($conn, 'SELECT COUNT(*) FROM patients') : 0;
$pendingRegistrations = reception_table_exists($conn, 'patients') ? rp_count($conn, "SELECT COUNT(*) FROM patients WHERE approval_status = 'pending'") : 0;
$approvedPatients = reception_table_exists($conn, 'patients') ? rp_count($conn, "SELECT COUNT(*) FROM patients WHERE approval_status = 'approved'") : 0;
$todayAppointments = reception_table_exists($conn, 'appointments') ? rp_count($conn, "SELECT COUNT(*) FROM appointments WHERE date = CURDATE()") : 0;
$pendingAppointments = reception_table_exists($conn, 'appointments') ? rp_count($conn, "SELECT COUNT(*) FROM appointments WHERE LOWER(status) = 'pending'") : 0;
$confirmedAppointmentsCount = reception_table_exists($conn, 'appointments') ? rp_count($conn, "SELECT COUNT(*) FROM appointments WHERE LOWER(status) = 'confirmed'") : 0;
$totalDoctors = reception_table_exists($conn, 'doctors') ? rp_count($conn, 'SELECT COUNT(*) FROM doctors') : 0;
$availableDoctors = reception_table_exists($conn, 'doctors') ? rp_count($conn, "SELECT COUNT(*) FROM doctors WHERE availability IS NOT NULL AND TRIM(availability) <> ''") : 0;
$totalMessages = (int) ($messageSummary['total'] ?? 0);
$openMessages = (int) ($messageSummary['open'] ?? 0);
$activeDepartments = reception_table_exists($conn, 'departments') ? rp_count($conn, "SELECT COUNT(*) FROM departments WHERE status = 1") : 0;
$totalBloodDonations = reception_table_exists($conn, 'blood_donations') ? rp_count($conn, 'SELECT COUNT(*) FROM blood_donations') : 0;
$organDonationCount = reception_table_exists($conn, 'organ_donations') ? rp_count($conn, 'SELECT COUNT(*) FROM organ_donations') : 0;
$totalDonationRequests = $totalBloodDonations + $organDonationCount;
$pendingDonationReviews = reception_table_exists($conn, 'blood_donations')
    ? rp_count($conn, "SELECT COUNT(*) FROM blood_donations WHERE LOWER(COALESCE(admin_status, 'new')) = 'new'")
    : 0;
$failedLogins = reception_table_exists($conn, 'login_logs')
    ? rp_count($conn, "SELECT COUNT(*) FROM login_logs WHERE user_type = 'reception' AND status = 'failed'")
    : 0;

$notifications = [
    ['title' => 'Patient approval queue', 'text' => $pendingRegistrations . ' registrations require reception approval.', 'type' => 'warning'],
    ['title' => 'Appointments awaiting action', 'text' => $pendingAppointments . ' appointment requests need confirmation or rejection.', 'type' => 'warning'],
    ['title' => 'Message follow-up', 'text' => $openMessages . ' inquiries are waiting for reception review.', 'type' => 'warning'],
    ['title' => 'Security attention', 'text' => $failedLogins . ' failed reception login attempts have been logged.', 'type' => 'danger'],
];

$patientManagementSummary = function_exists('patient_management_fetch_summary')
    ? patient_management_fetch_summary($conn)
    : ['total' => 0, 'approved' => 0, 'pending' => 0, 'rejected' => 0, 'new_this_month' => 0];
$patientManagementRows = function_exists('patient_management_fetch_rows')
    ? patient_management_fetch_rows($conn, 6)
    : [];
$patientSystemStats = [
    ['label' => 'Total Patients', 'value' => (int) ($patientManagementSummary['total'] ?? 0)],
    ['label' => 'Approved', 'value' => (int) ($patientManagementSummary['approved'] ?? 0)],
    ['label' => 'Pending', 'value' => (int) ($patientManagementSummary['pending'] ?? 0)],
    ['label' => 'Rejected', 'value' => (int) ($patientManagementSummary['rejected'] ?? 0)],
    ['label' => 'New This Month', 'value' => (int) ($patientManagementSummary['new_this_month'] ?? 0)],
];

$doctorManagementSummary = function_exists('doctor_management_fetch_summary')
    ? doctor_management_fetch_summary($conn)
    : ['total' => 0, 'active' => 0, 'inactive' => 0, 'new_this_month' => 0];
$doctorManagementRows = function_exists('doctor_management_fetch_rows')
    ? doctor_management_fetch_rows($conn, 6)
    : [];
$doctorSystemStats = [
    ['label' => 'Total Doctors', 'value' => (int) ($doctorManagementSummary['total'] ?? 0)],
    ['label' => 'Active', 'value' => (int) ($doctorManagementSummary['active'] ?? 0)],
    ['label' => 'Inactive', 'value' => (int) ($doctorManagementSummary['inactive'] ?? 0)],
    ['label' => 'New This Month', 'value' => (int) ($doctorManagementSummary['new_this_month'] ?? 0)],
];

$appointmentManagementSummary = function_exists('appointment_management_fetch_summary')
    ? appointment_management_fetch_summary($conn)
    : ['total' => 0, 'pending' => 0, 'confirmed' => 0, 'cancelled' => 0, 'new_this_month' => 0];
$appointmentManagementRows = function_exists('appointment_management_fetch_rows')
    ? appointment_management_fetch_rows($conn, 6)
    : [];
$appointmentSystemStats = [
    ['label' => 'Total Appointments', 'value' => (int) ($appointmentManagementSummary['total'] ?? 0)],
    ['label' => 'Pending', 'value' => (int) ($appointmentManagementSummary['pending'] ?? 0)],
    ['label' => 'Confirmed', 'value' => (int) ($appointmentManagementSummary['confirmed'] ?? 0)],
    ['label' => 'Cancelled', 'value' => (int) ($appointmentManagementSummary['cancelled'] ?? 0)],
    ['label' => 'New This Month', 'value' => (int) ($appointmentManagementSummary['new_this_month'] ?? 0)],
];

$reportManagementSummary = function_exists('report_management_fetch_summary')
    ? report_management_fetch_summary($conn)
    : ['total' => 0, 'pending' => 0, 'completed' => 0, 'new_this_month' => 0];
$reportManagementRows = function_exists('report_management_fetch_rows')
    ? report_management_fetch_rows($conn, 6)
    : [];
$reportSystemStats = [
    ['label' => 'Total Reports', 'value' => (int) ($reportManagementSummary['total'] ?? 0)],
    ['label' => 'Pending', 'value' => (int) ($reportManagementSummary['pending'] ?? 0)],
    ['label' => 'Completed', 'value' => (int) ($reportManagementSummary['completed'] ?? 0)],
    ['label' => 'New This Month', 'value' => (int) ($reportManagementSummary['new_this_month'] ?? 0)],
];

$activityLogsTableAvailable = function_exists('activity_logs_table_exists')
    ? activity_logs_table_exists($conn, 'login_logs')
    : false;
$activityLogsSummaryData = function_exists('activity_logs_fetch_summary')
    ? activity_logs_fetch_summary($conn, 'reception')
    : ['total_logs' => 0, 'today_logs' => 0, 'success_logs' => 0, 'failed_logs' => 0, 'unique_users' => 0];
$activityLogsSystemRows = function_exists('activity_logs_fetch_rows')
    ? activity_logs_fetch_rows($conn, 12, 'reception')
    : [];
$activityLogSystemStats = [
    ['label' => 'Total Logs', 'value' => (int) ($activityLogsSummaryData['total_logs'] ?? 0)],
    ['label' => 'Today', 'value' => (int) ($activityLogsSummaryData['today_logs'] ?? 0)],
    ['label' => 'Success', 'value' => (int) ($activityLogsSummaryData['success_logs'] ?? 0)],
    ['label' => 'Failed', 'value' => (int) ($activityLogsSummaryData['failed_logs'] ?? 0)],
    ['label' => 'Unique Users', 'value' => (int) ($activityLogsSummaryData['unique_users'] ?? 0)],
];

$allowedInitialSections = ['overview', 'patients', 'doctors', 'appointments', 'reports', 'activity-logs', 'messages', 'departments', 'donation'];
$allowedPatientFeatures = ['add-patient', 'delete-patient', 'edit-patient', 'view-patient', 'search-patient', 'patient-analytics', 'pending-patients', 'rejected-patients', 'approved-patients'];
$allowedDoctorFeatures = ['add-doctor', 'delete-doctor', 'edit-doctor', 'view-doctor', 'search-doctor', 'doctor-analytics'];
$allowedAppointmentFeatures = ['add-appointment', 'delete-appointment', 'view-appointment', 'search-appointment', 'appointment-analytics', 'pending-appointments', 'confirmed-appointments', 'cancelled-appointments'];
$allowedReportFeatures = ['add-report', 'delete-report', 'edit-report', 'view-report', 'search-report', 'report-analytics', 'pending-reports', 'completed-reports'];

$initialSection = 'overview';
$initialPatientFeature = '';
$initialDoctorFeature = '';
$initialReportFeature = '';
$initialAppointmentFeature = '';
$hasServerSelectedInitialState = false;

$sessionInitialSection = trim((string) ($_SESSION['reception_panel_initial_section'] ?? ''));
$sessionInitialFeature = trim((string) ($_SESSION['reception_panel_initial_feature'] ?? ''));
$queryInitialSection = trim((string) ($_GET['section'] ?? ''));
$queryInitialFeature = trim((string) ($_GET['feature'] ?? ''));

if (!$isFragmentRequest && ($queryInitialSection !== '' || $queryInitialFeature !== '')) {
    $redirectSection = in_array($queryInitialSection, $allowedInitialSections, true) ? $queryInitialSection : 'overview';
    $redirectFeature = '';
    $queryDoctorId = trim((string) ($_GET['doctor_id'] ?? ''));

    if ($redirectSection === 'patients' && in_array($queryInitialFeature, $allowedPatientFeatures, true)) {
        $redirectFeature = $queryInitialFeature;
    }

    if ($redirectSection === 'doctors' && in_array($queryInitialFeature, $allowedDoctorFeatures, true)) {
        $redirectFeature = $queryInitialFeature;
    }

    if ($redirectSection === 'appointments' && in_array($queryInitialFeature, $allowedAppointmentFeatures, true)) {
        $redirectFeature = $queryInitialFeature;
    }

    if ($redirectSection === 'reports' && in_array($queryInitialFeature, $allowedReportFeatures, true)) {
        $redirectFeature = $queryInitialFeature;
    }

    $_SESSION['reception_panel_initial_section'] = $redirectSection;

    if ($redirectFeature !== '') {
        $_SESSION['reception_panel_initial_feature'] = $redirectFeature;
    } else {
        unset($_SESSION['reception_panel_initial_feature']);
    }

    if ($redirectSection === 'doctors') {
        if ($redirectFeature === 'edit-doctor' && $queryDoctorId !== '' && ctype_digit($queryDoctorId)) {
            $_SESSION['reception_panel_selected_edit_doctor_id'] = $queryDoctorId;
        }

        if ($redirectFeature === 'view-doctor' && $queryDoctorId !== '' && ctype_digit($queryDoctorId)) {
            $_SESSION['reception_panel_selected_view_doctor_id'] = $queryDoctorId;
        }
    }

    header('Location: ' . $panelUrl);
    exit;
}

unset($_SESSION['reception_panel_initial_section'], $_SESSION['reception_panel_initial_feature']);

if (in_array($sessionInitialSection, $allowedInitialSections, true)) {
    $initialSection = $sessionInitialSection;
    $hasServerSelectedInitialState = true;
}

if ($sessionInitialFeature !== '') {
    if ($initialSection === 'patients' && in_array($sessionInitialFeature, $allowedPatientFeatures, true)) {
        $initialPatientFeature = $sessionInitialFeature;
        $hasServerSelectedInitialState = true;
    }

    if ($initialSection === 'doctors' && in_array($sessionInitialFeature, $allowedDoctorFeatures, true)) {
        $initialDoctorFeature = $sessionInitialFeature;
        $hasServerSelectedInitialState = true;
    }

    if ($initialSection === 'appointments' && in_array($sessionInitialFeature, $allowedAppointmentFeatures, true)) {
        $initialAppointmentFeature = $sessionInitialFeature;
        $hasServerSelectedInitialState = true;
    }

    if ($initialSection === 'reports' && in_array($sessionInitialFeature, $allowedReportFeatures, true)) {
        $initialReportFeature = $sessionInitialFeature;
        $hasServerSelectedInitialState = true;
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $requestedSection = trim((string) ($_POST['requested_section'] ?? ''));
    $panelAction = trim((string) ($_POST['panel_action'] ?? ''));
    $requestedAppointmentFeature = trim((string) ($_POST['requested_appointment_feature'] ?? ''));
    $requestedReportFeature = trim((string) ($_POST['requested_report_feature'] ?? ''));

    if (in_array($requestedSection, $allowedInitialSections, true)) {
        $initialSection = $requestedSection;
        $hasServerSelectedInitialState = true;
    }

    $patientFeature = rp_patient_feature_from_action($panelAction);
    if ($patientFeature !== '') {
        $initialSection = 'patients';
        $hasServerSelectedInitialState = true;
        if (in_array($patientFeature, $allowedPatientFeatures, true)) {
            $initialPatientFeature = $patientFeature;
        }
    }

    $doctorFeature = rp_doctor_feature_from_action($panelAction);
    if ($doctorFeature !== '') {
        $initialSection = 'doctors';
        $hasServerSelectedInitialState = true;
        if (in_array($doctorFeature, $allowedDoctorFeatures, true)) {
            $initialDoctorFeature = $doctorFeature;
        }
    }

    $appointmentFeature = rp_appointment_feature_from_action($panelAction, $requestedAppointmentFeature);
    if ($appointmentFeature !== '' && in_array($appointmentFeature, $allowedAppointmentFeatures, true)) {
        $initialSection = 'appointments';
        $initialAppointmentFeature = $appointmentFeature;
        $hasServerSelectedInitialState = true;
    }

    $reportFeature = rp_report_feature_from_action($panelAction);
    if ($reportFeature !== '' && in_array($reportFeature, $allowedReportFeatures, true)) {
        $initialSection = 'reports';
        $initialReportFeature = $reportFeature;
        $hasServerSelectedInitialState = true;
    }

    if ($requestedReportFeature !== '' && in_array($requestedReportFeature, $allowedReportFeatures, true)) {
        $initialSection = 'reports';
        $initialReportFeature = $requestedReportFeature;
        $hasServerSelectedInitialState = true;
    }
}

$GLOBALS['doctorManagementInitialFeature'] = $initialDoctorFeature;
$GLOBALS['reportManagementInitialFeature'] = $initialReportFeature;

if ($isFragmentRequest && reception_panel_is_lazy_section($fragmentSection)) {
    header('Content-Type: text/html; charset=UTF-8');
    echo reception_render_section_content($conn, $fragmentSection);
    exit;
}

$preloadedSections = ['overview' => true];
if (reception_panel_is_lazy_section($initialSection)) {
    $preloadedSections[$initialSection] = true;
}

$patientManagement = isset($preloadedSections['patients']) ? patient_management_build_context($conn) : null;
$doctorManagement = isset($preloadedSections['doctors']) ? doctor_management_build_context($conn) : null;
$appointmentManagement = isset($preloadedSections['appointments']) ? appointment_management_build_context($conn) : null;
$reportManagement = isset($preloadedSections['reports']) ? report_management_build_context($conn) : null;
$activityLogsSectionMarkup = isset($preloadedSections['activity-logs']) ? reception_render_activity_logs_section($conn) : '';
$messagesSectionMarkup = isset($preloadedSections['messages']) ? messages_render(messages_build_context($conn)) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Reception Panel | AyurVedam</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= htmlspecialchars($patientManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($doctorManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($appointmentManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($reportManagementCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($activityLogsCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($messagesCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($panelCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<link rel="stylesheet" href="<?= htmlspecialchars($moduleOptionCardsCssUrl, ENT_QUOTES, 'UTF-8') ?>">
<script>
window.csrfToken = <?= json_encode($csrfToken) ?>;
window.receptionInitialSection = <?= json_encode($initialSection) ?>;
window.receptionHasServerInitialState = <?= json_encode($hasServerSelectedInitialState) ?>;
window.receptionPanelBaseUrl = <?= json_encode($panelUrl) ?>;
window.patientInitialFeature = <?= json_encode($initialPatientFeature) ?>;
window.doctorManagementInitialFeature = <?= json_encode($initialDoctorFeature) ?>;
window.appointmentManagementInitialFeature = <?= json_encode($initialAppointmentFeature) ?>;
window.reportManagementInitialFeature = <?= json_encode($initialReportFeature) ?>;
window.receptionHasQueuedAlerts = <?= json_encode(reception_has_queued_alerts()) ?>;
</script>
<script src="<?= htmlspecialchars($patientManagementJsUrl, ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($doctorManagementJsUrl, ENT_QUOTES, 'UTF-8') ?>" defer></script>
<script src="<?= htmlspecialchars($appointmentManagementJsUrl, ENT_QUOTES, 'UTF-8') ?>" defer></script>
</head>
<body>
<div class="rp-shell">
    <aside class="rp-sidebar" id="rp-sidebar">
        <div class="rp-brand">
            <img src="<?= htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="AyurVedam">
            <div>
                <strong>AyurVedam</strong>
                <span>Reception Panel</span>
            </div>
        </div>

        <nav class="rp-nav">
            <a href="<?= htmlspecialchars($overviewSectionUrl, ENT_QUOTES, 'UTF-8') ?>" class="<?= $initialSection === 'overview' ? 'active' : '' ?>" data-rp-open-section="overview"><i class="fa-solid fa-chart-line"></i>Dashboard</a>
            <a href="<?= htmlspecialchars($patientSectionUrl, ENT_QUOTES, 'UTF-8') ?>" class="<?= $initialSection === 'patients' ? 'active' : '' ?>" data-rp-open-section="patients"><i class="fa-solid fa-user-check"></i>Patients</a>
            <a href="<?= htmlspecialchars($appointmentSectionUrl, ENT_QUOTES, 'UTF-8') ?>" class="<?= $initialSection === 'appointments' ? 'active' : '' ?>" data-rp-open-section="appointments"><i class="fa-solid fa-calendar-check"></i>Appointments</a>
            <a href="<?= htmlspecialchars($doctorSectionUrl, ENT_QUOTES, 'UTF-8') ?>" class="<?= $initialSection === 'doctors' ? 'active' : '' ?>" data-rp-open-section="doctors"><i class="fa-solid fa-user-doctor"></i>Doctors</a>
            <a href="<?= htmlspecialchars($reportSectionUrl, ENT_QUOTES, 'UTF-8') ?>" class="<?= $initialSection === 'reports' ? 'active' : '' ?>" data-rp-open-section="reports"><i class="fa-solid fa-chart-bar"></i>Reports</a>
            <a href="<?= htmlspecialchars($messagesSectionUrl, ENT_QUOTES, 'UTF-8') ?>" class="<?= $initialSection === 'messages' ? 'active' : '' ?>" data-rp-open-section="messages"><i class="fa-solid fa-envelope"></i>Messages</a>
            <a href="<?= htmlspecialchars($logoutUrl, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-arrow-right-from-bracket"></i>Logout</a>
        </nav>

        <small>Logged in as <?= htmlspecialchars((string) ($_SESSION['reception_name'] ?? 'Reception Desk'), ENT_QUOTES, 'UTF-8') ?></small>
    </aside>
    <button class="rp-sidebar-overlay" type="button" data-rp-sidebar-close aria-label="Close menu"></button>

    <div class="rp-main">
        <div class="rp-main-wrapper">
            <header class="rp-topbar">
                <div class="rp-topbar-start">
                    <button
                        class="rp-sidebar-toggle"
                        type="button"
                        data-rp-sidebar-toggle
                        aria-label="Toggle reception menu"
                        aria-controls="rp-sidebar"
                        aria-expanded="false"
                    >
                        <i class="fa-solid fa-bars" aria-hidden="true"></i>
                    </button>
                    <div class="rp-search-static">
                        <i class="fa-solid fa-shield-heart"></i>
                        <span>Reception Control Center</span>
                    </div>
                </div>

                <div class="rp-top-actions">
                    <div class="rp-pill"><?= htmlspecialchars((string) ($_SESSION['reception_username'] ?? 'reception'), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </header>

            <main class="rp-content">
                <?php flash_message(); ?>

                <section
                    class="rp-section rp-overview-shell<?= $initialSection === 'overview' ? ' is-active' : '' ?>"
                    id="overview"
                    data-rp-section="overview"
                    <?= $initialSection === 'overview' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'overview' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'overview' ? 'grid' : 'none' ?>;"
                >
                    <section class="rp-hero">
                        <div>
                            <p class="rp-kicker">Reception workspace</p>
                            <h1>Reception dashboard with patient approvals, appointment handling, doctor schedules, and front desk monitoring.</h1>
                            <p>Use this panel to manage pending registrations, appointment requests, doctor availability, patient messages, departments, donation desk requests, and reception activity from one place.</p>
                            <div class="rp-hero-actions">
                                <a class="rp-btn primary" href="<?= htmlspecialchars($patientSectionUrl, ENT_QUOTES, 'UTF-8') ?>" data-rp-open-section="patients">Patients Overview</a>
                                <a class="rp-btn secondary" href="<?= htmlspecialchars($appointmentSectionUrl, ENT_QUOTES, 'UTF-8') ?>" data-rp-open-section="appointments">Appointments Overview</a>
                            </div>
                        </div>

                        <div class="rp-summary">
                            <div>
                                <span>Reception user</span>
                                <strong><?= htmlspecialchars((string) ($_SESSION['reception_name'] ?? 'Reception Desk'), ENT_QUOTES, 'UTF-8') ?></strong>
                            </div>
                            <div>
                                <span>Pending approvals</span>
                                <strong><?= $pendingRegistrations ?></strong>
                            </div>
                            <div>
                                <span>Today's appointments</span>
                                <strong><?= $todayAppointments ?></strong>
                            </div>
                            <div>
                                <span>Failed login alerts</span>
                                <strong><?= $failedLogins ?></strong>
                            </div>
                        </div>
                    </section>

                    <section class="rp-grid-4" aria-label="Reception statistics">
                        <article class="rp-stat">
                            <div class="rp-stat-icon blue"><i class="fa-solid fa-hospital-user"></i></div>
                            <div><span>Total Patients</span><strong><?= $totalPatients ?></strong></div>
                        </article>
                        <article class="rp-stat">
                            <div class="rp-stat-icon gold"><i class="fa-solid fa-user-clock"></i></div>
                            <div><span>Pending Registrations</span><strong><?= $pendingRegistrations ?></strong></div>
                        </article>
                        <article class="rp-stat">
                            <div class="rp-stat-icon green"><i class="fa-solid fa-calendar-day"></i></div>
                            <div><span>Today's Appointments</span><strong><?= $todayAppointments ?></strong></div>
                        </article>
                        <article class="rp-stat">
                            <div class="rp-stat-icon red"><i class="fa-solid fa-user-doctor"></i></div>
                            <div><span>Doctors With Schedule</span><strong><?= $availableDoctors ?></strong></div>
                        </article>
                    </section>

                    <section class="rp-cards-container" aria-label="Reception dashboard cards">
                        <a class="rp-dashboard-card" href="<?= htmlspecialchars($patientSectionUrl, ENT_QUOTES, 'UTF-8') ?>" data-card="patients" data-rp-open-section="patients" aria-controls="patients">
                            <div class="rp-card-header">
                                <div class="rp-card-icon"><i class="fa-solid fa-user-check"></i></div>
                                <div class="rp-card-info">
                                    <h3>Patients</h3>
                                    <p><?= $pendingRegistrations ?> pending approvals</p>
                                </div>
                            </div>
                        </a>

                        <a class="rp-dashboard-card" href="<?= htmlspecialchars($appointmentSectionUrl, ENT_QUOTES, 'UTF-8') ?>" data-card="appointments" data-rp-open-section="appointments" aria-controls="appointments">
                            <div class="rp-card-header">
                                <div class="rp-card-icon"><i class="fa-solid fa-calendar-days"></i></div>
                                <div class="rp-card-info">
                                    <h3>Appointments</h3>
                                    <p><?= $pendingAppointments ?> pending requests</p>
                                </div>
                            </div>
                        </a>

                        <a class="rp-dashboard-card" href="<?= htmlspecialchars($doctorSectionUrl, ENT_QUOTES, 'UTF-8') ?>" data-card="doctors" data-rp-open-section="doctors" aria-controls="doctors">
                            <div class="rp-card-header">
                                <div class="rp-card-icon"><i class="fa-solid fa-user-doctor"></i></div>
                                <div class="rp-card-info">
                                    <h3>Doctors</h3>
                                    <p><?= $availableDoctors ?> scheduled doctors</p>
                                </div>
                            </div>
                        </a>

                        <a class="rp-dashboard-card rp-dashboard-card-message" href="<?= htmlspecialchars($messagesSectionUrl, ENT_QUOTES, 'UTF-8') ?>" data-card="messages" data-rp-open-section="messages" aria-controls="messages">
                            <span class="dashboard-message-badge" aria-label="<?= htmlspecialchars((string) $openMessages, ENT_QUOTES, 'UTF-8') ?> pending replies">
                                <?= htmlspecialchars((string) $openMessages, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <div class="rp-card-header">
                                <div class="rp-card-icon"><i class="fa-solid fa-envelope"></i></div>
                                <div class="rp-card-info">
                                    <h3>Messages</h3>
                                    <p><?= $openMessages ?> pending replies</p>
                                </div>
                            </div>
                        </a>

                        <a class="rp-dashboard-card" href="<?= htmlspecialchars($reportSectionUrl, ENT_QUOTES, 'UTF-8') ?>" data-card="reports" data-rp-open-section="reports" aria-controls="reports">
                            <div class="rp-card-header">
                                <div class="rp-card-icon"><i class="fa-solid fa-chart-column"></i></div>
                                <div class="rp-card-info">
                                    <h3>Reports</h3>
                                    <p>Reception operational alerts</p>
                                </div>
                            </div>
                        </a>

                        <a class="rp-dashboard-card" href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" data-card="departments" data-rp-open-section="departments" aria-controls="departments">
                            <div class="rp-card-header">
                                <div class="rp-card-icon"><i class="fa-solid fa-hospital"></i></div>
                                <div class="rp-card-info">
                                    <h3>Departments</h3>
                                    <p><?= $activeDepartments ?> active departments</p>
                                </div>
                            </div>
                        </a>

                        <a class="rp-dashboard-card" href="<?= htmlspecialchars($panelUrl, ENT_QUOTES, 'UTF-8') ?>" data-card="donation" data-rp-open-section="donation" aria-controls="donation">
                            <div class="rp-card-header">
                                <div class="rp-card-icon"><i class="fa-solid fa-hand-holding-heart"></i></div>
                                <div class="rp-card-info">
                                    <h3>Donation</h3>
                                    <p><?= $totalDonationRequests ?> total requests</p>
                                </div>
                            </div>
                        </a>

                        <a class="rp-dashboard-card" href="<?= htmlspecialchars($activityLogsSectionUrl, ENT_QUOTES, 'UTF-8') ?>" data-card="activity-logs" data-rp-open-section="activity-logs" aria-controls="activity-logs">
                            <div class="rp-card-header">
                                <div class="rp-card-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                                <div class="rp-card-info">
                                    <h3>Activity Logs</h3>
                                    <p>Recent reception login activity</p>
                                </div>
                            </div>
                        </a>
                    </section>

                    <section class="rp-system-stack" aria-label="Connected management systems">
                        <div class="rp-system-nav">
                            <a href="#<?= htmlspecialchars($patientManagementSectionId, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-user-check"></i>Patient Management</a>
                            <a href="#<?= htmlspecialchars($appointmentManagementSectionId, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-calendar-days"></i>Appointment Management</a>
                            <a href="#<?= htmlspecialchars($doctorManagementSectionId, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-user-doctor"></i>Doctor Management</a>
                            <a href="#<?= htmlspecialchars($reportManagementSectionId, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-chart-bar"></i>Report Management</a>
                            <a href="#<?= htmlspecialchars($activityLogsSectionId, ENT_QUOTES, 'UTF-8') ?>"><i class="fa-solid fa-clock-rotate-left"></i>Activity Logs</a>
                        </div>

                        <section class="rp-system-panel" id="<?= htmlspecialchars($patientManagementSectionId, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="rp-system-head">
                                <div>
                                    <p class="rp-kicker">Connected module</p>
                                    <h2>Patient Management</h2>
                                    <p>Live patient records from the patient management system are now visible inside the reception panel.</p>
                                </div>
                                <span class="rp-system-chip">Patients</span>
                            </div>

                            <div class="rp-system-stats">
                                <?php foreach ($patientSystemStats as $stat): ?>
                                    <article class="rp-system-stat">
                                        <span><?= htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <strong><?= (int) $stat['value'] ?></strong>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($patientManagementRows): ?>
                                <div class="rp-system-table-wrap">
                                    <table class="rp-system-table">
                                        <thead>
                                            <tr>
                                                <th>Ayur ID</th>
                                                <th>Name</th>
                                                <th>Contact</th>
                                                <th>Location</th>
                                                <th>Status</th>
                                                <th>Registered</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($patientManagementRows as $row): ?>
                                                <?php $location = trim(((string) ($row['city'] ?? '')) . ', ' . ((string) ($row['state'] ?? '')), ', '); ?>
                                                <tr>
                                                    <td><span class="rp-id-chip"><?= htmlspecialchars((string) ($row['ayur_id'] ?? 'Pending ID'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['name'] ?? 'Unknown patient'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars((string) ($row['email'] ?? 'Email not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['phone'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars((string) ($row['blood_group'] ?? 'NA'), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td><?= htmlspecialchars($location !== '' ? $location : 'Location not available', ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td>
                                                        <span class="rp-status-badge <?= htmlspecialchars(patient_management_status_class((string) ($row['approval_status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>">
                                                            <?= htmlspecialchars(ucfirst((string) ($row['approval_status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars(patient_management_format_date((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="rp-system-empty">
                                    <i class="fa-solid fa-users"></i>
                                    <strong>No patient records available</strong>
                                    <span>Patient management data abhi is panel ke liye available nahi hai.</span>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="rp-system-panel" id="<?= htmlspecialchars($appointmentManagementSectionId, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="rp-system-head">
                                <div>
                                    <p class="rp-kicker">Connected module</p>
                                    <h2>Appointment Management</h2>
                                    <p>Appointment management ka latest content ab reception panel ke andar hi visible hai.</p>
                                </div>
                                <span class="rp-system-chip">Appointments</span>
                            </div>

                            <div class="rp-system-stats">
                                <?php foreach ($appointmentSystemStats as $stat): ?>
                                    <article class="rp-system-stat">
                                        <span><?= htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <strong><?= (int) $stat['value'] ?></strong>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($appointmentManagementRows): ?>
                                <div class="rp-system-table-wrap">
                                    <table class="rp-system-table">
                                        <thead>
                                            <tr>
                                                <th>Token</th>
                                                <th>Patient</th>
                                                <th>Doctor / Department</th>
                                                <th>Contact</th>
                                                <th>Visit</th>
                                                <th>Date & Time</th>
                                                <th>Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($appointmentManagementRows as $row): ?>
                                                <tr>
                                                    <td><span class="rp-id-chip"><?= htmlspecialchars((string) ($row['appointment_token'] ?? 'Pending Token'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['name'] ?? 'Unknown patient'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars((string) (($row['patient_id'] ?? '') !== '' ? $row['patient_id'] : 'Patient ID not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['doctor'] ?? 'Doctor not assigned'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars((string) ($row['department'] ?? 'Department not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['phone'] ?? 'Phone not available'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars((string) ($row['email'] ?? 'Email not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['visit_type'] ?? 'Visit type not available'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars((string) ($row['document_type'] ?? 'No document type'), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars(appointment_management_format_date((string) ($row['date'] ?? null)), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars(appointment_management_format_time((string) ($row['time'] ?? null)), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span class="rp-status-badge <?= htmlspecialchars(appointment_management_status_class((string) ($row['status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>">
                                                            <?= htmlspecialchars(ucfirst((string) ($row['status'] ?? 'pending')), ENT_QUOTES, 'UTF-8') ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="rp-system-empty">
                                    <i class="fa-solid fa-calendar-xmark"></i>
                                    <strong>No appointment records available</strong>
                                    <span>Appointment management data abhi is panel me show karne ke liye available nahi hai.</span>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="rp-system-panel" id="<?= htmlspecialchars($doctorManagementSectionId, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="rp-system-head">
                                <div>
                                    <p class="rp-kicker">Connected module</p>
                                    <h2>Doctor Management</h2>
                                    <p>Doctor management system ka live snapshot reception panel par bhi render ho raha hai.</p>
                                </div>
                                <span class="rp-system-chip">Doctors</span>
                            </div>

                            <div class="rp-system-stats">
                                <?php foreach ($doctorSystemStats as $stat): ?>
                                    <article class="rp-system-stat">
                                        <span><?= htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <strong><?= (int) $stat['value'] ?></strong>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($doctorManagementRows): ?>
                                <div class="rp-system-table-wrap">
                                    <table class="rp-system-table">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>Doctor</th>
                                                <th>Qualification</th>
                                                <th>Specialty</th>
                                                <th>Availability</th>
                                                <th>Status</th>
                                                <th>Created</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($doctorManagementRows as $row): ?>
                                                <tr>
                                                    <td><span class="rp-id-chip">#<?= htmlspecialchars((string) ($row['id'] ?? '0'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['name'] ?? 'Unknown doctor'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars((string) ($row['experience'] ?? 'Experience not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td><?= htmlspecialchars((string) ($row['qualification'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['specialty'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars((string) ($row['department'] ?? 'Department not available'), ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td><?= htmlspecialchars((string) ($row['availability'] ?? 'Not available'), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td>
                                                        <span class="rp-status-badge <?= htmlspecialchars(doctor_management_status_class((string) ($row['status'] ?? 'inactive')), ENT_QUOTES, 'UTF-8') ?>">
                                                            <?= htmlspecialchars(ucfirst((string) ($row['status'] ?? 'inactive')), ENT_QUOTES, 'UTF-8') ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars(doctor_management_format_date((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="rp-system-empty">
                                    <i class="fa-solid fa-user-doctor"></i>
                                    <strong>No doctor records available</strong>
                                    <span>Doctor management data abhi reception panel par load nahi ho pa rahi.</span>
                                </div>
                            <?php endif; ?>
                        </section>

                        <section class="rp-system-panel" id="<?= htmlspecialchars($reportManagementSectionId, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="rp-system-head">
                                <div>
                                    <p class="rp-kicker">Connected module</p>
                                    <h2>Report Management</h2>
                                    <p>Live report records from the report management system are now visible inside the reception panel.</p>
                                </div>
                                <span class="rp-system-chip">Reports</span>
                            </div>

                            <div class="rp-system-stats">
                                <?php foreach ($reportSystemStats as $stat): ?>
                                    <article class="rp-system-stat">
                                        <span><?= htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <strong><?= (int) $stat['value'] ?></strong>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        </section>

                        <section class="rp-system-panel" id="<?= htmlspecialchars($activityLogsSectionId, ENT_QUOTES, 'UTF-8') ?>">
                            <div class="rp-system-head">
                                <div>
                                    <p class="rp-kicker">Connected module</p>
                                    <h2>Reception Activity Logs</h2>
                                    <p>Yahan sirf reception panel ke login activity records visible hain.</p>
                                </div>
                                <span class="rp-system-chip">Reception</span>
                            </div>

                            <div class="rp-system-stats">
                                <?php foreach ($activityLogSystemStats as $stat): ?>
                                    <article class="rp-system-stat">
                                        <span><?= htmlspecialchars($stat['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                        <strong><?= (int) $stat['value'] ?></strong>
                                    </article>
                                <?php endforeach; ?>
                            </div>

                            <?php if ($activityLogsTableAvailable && $activityLogsSystemRows): ?>
                                <div class="rp-system-table-wrap">
                                    <table class="rp-system-table">
                                        <thead>
                                            <tr>
                                                <th>ID</th>
                                                <th>User</th>
                                                <th>User Type</th>
                                                <th>Status</th>
                                                <th>IP Address</th>
                                                <th>Created At</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($activityLogsSystemRows as $row): ?>
                                                <tr>
                                                    <td><span class="rp-id-chip">#<?= htmlspecialchars((string) ($row['id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span></td>
                                                    <td>
                                                        <div class="rp-system-cell">
                                                            <strong><?= htmlspecialchars((string) ($row['username'] ?? 'Unknown user'), ENT_QUOTES, 'UTF-8') ?></strong>
                                                            <span><?= htmlspecialchars(($row['user_id'] ?? null) !== null ? 'User ID: ' . (string) $row['user_id'] : 'User ID: N/A', ENT_QUOTES, 'UTF-8') ?></span>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span class="rp-status-badge <?= htmlspecialchars(activity_logs_user_type_class((string) ($row['user_type'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
                                                            <?= htmlspecialchars(activity_logs_pretty_text((string) ($row['user_type'] ?? ''), 'Unknown Type'), ENT_QUOTES, 'UTF-8') ?>
                                                        </span>
                                                    </td>
                                                    <td>
                                                        <span class="rp-status-badge <?= htmlspecialchars(activity_logs_status_class((string) ($row['status'] ?? '')), ENT_QUOTES, 'UTF-8') ?>">
                                                            <?= htmlspecialchars(activity_logs_pretty_text((string) ($row['status'] ?? ''), 'Unknown Status'), ENT_QUOTES, 'UTF-8') ?>
                                                        </span>
                                                    </td>
                                                    <td><?= htmlspecialchars((string) ($row['ip_address'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?></td>
                                                    <td><?= htmlspecialchars(activity_logs_format_datetime((string) ($row['created_at'] ?? null)), ENT_QUOTES, 'UTF-8') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php elseif ($activityLogsTableAvailable): ?>
                                <div class="rp-system-empty">
                                    <i class="fa-solid fa-clock-rotate-left"></i>
                                    <strong>No login logs found</strong>
                                    <span>login_logs table available hai, lekin abhi koi records nahi mile.</span>
                                </div>
                            <?php else: ?>
                                <div class="rp-system-empty">
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                    <strong>Activity log table missing</strong>
                                    <span><code>login_logs</code> table database me available nahi mili.</span>
                                </div>
                            <?php endif; ?>
                        </section>
                    </section>
                </section>

                <section
                    class="rp-section rp-module-section admin-patient-section<?= $initialSection === 'patients' ? ' is-active' : '' ?>"
                    id="patients"
                    data-rp-section="patients"
                    data-section-loaded="<?= isset($preloadedSections['patients']) ? 'true' : 'false' ?>"
                    data-section-initialized="<?= isset($preloadedSections['patients']) ? 'true' : 'false' ?>"
                    <?= $initialSection === 'patients' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'patients' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'patients' ? 'block' : 'none' ?>;"
                >
                    <?= isset($preloadedSections['patients'])
                        ? patient_management_render($patientManagement)
                        : reception_render_section_placeholder('Patients workspace', 'Patient approval aur update tools zarurat par hi load honge.') ?>
                </section>

                <section
                    class="rp-section rp-module-section admin-doctor-section<?= $initialSection === 'doctors' ? ' is-active' : '' ?>"
                    id="doctors"
                    data-rp-section="doctors"
                    data-section-loaded="<?= isset($preloadedSections['doctors']) ? 'true' : 'false' ?>"
                    data-section-initialized="<?= isset($preloadedSections['doctors']) ? 'true' : 'false' ?>"
                    <?= $initialSection === 'doctors' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'doctors' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'doctors' ? 'block' : 'none' ?>;"
                >
                    <?= isset($preloadedSections['doctors'])
                        ? doctor_management_render($doctorManagement)
                        : reception_render_section_placeholder('Doctors workspace', 'Doctor management tools tab khulenge jab aap doctors section open karoge.') ?>
                </section>

                <section
                    class="rp-section rp-module-section admin-appointment-section<?= $initialSection === 'appointments' ? ' is-active' : '' ?>"
                    id="appointments"
                    data-rp-section="appointments"
                    data-section-loaded="<?= isset($preloadedSections['appointments']) ? 'true' : 'false' ?>"
                    data-section-initialized="<?= isset($preloadedSections['appointments']) ? 'true' : 'false' ?>"
                    <?= $initialSection === 'appointments' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'appointments' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'appointments' ? 'block' : 'none' ?>;"
                >
                    <?= isset($preloadedSections['appointments'])
                        ? appointment_management_render($appointmentManagement)
                        : reception_render_section_placeholder('Appointments workspace', 'Appointment actions aur queue data demand par load kiya jayega.') ?>
                </section>

                <section
                    class="rp-section rp-module-section admin-report-section<?= $initialSection === 'reports' ? ' is-active' : '' ?>"
                    id="reports"
                    data-rp-section="reports"
                    data-section-loaded="<?= isset($preloadedSections['reports']) ? 'true' : 'false' ?>"
                    data-section-initialized="<?= isset($preloadedSections['reports']) ? 'true' : 'false' ?>"
                    <?= $initialSection === 'reports' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'reports' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'reports' ? 'block' : 'none' ?>;"
                >
                    <?= isset($preloadedSections['reports'])
                        ? report_management_render($reportManagement)
                        : reception_render_section_placeholder('Reports workspace', 'Reports module click karte hi fresh controls aur records load honge.') ?>
                </section>

                <section
                    class="rp-section rp-module-section admin-activity-section<?= $initialSection === 'activity-logs' ? ' is-active' : '' ?>"
                    id="activity-logs"
                    data-rp-section="activity-logs"
                    data-section-loaded="<?= isset($preloadedSections['activity-logs']) ? 'true' : 'false' ?>"
                    data-section-initialized="<?= isset($preloadedSections['activity-logs']) ? 'true' : 'false' ?>"
                    <?= $initialSection === 'activity-logs' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'activity-logs' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'activity-logs' ? 'block' : 'none' ?>;"
                >
                    <?= isset($preloadedSections['activity-logs'])
                        ? $activityLogsSectionMarkup
                        : reception_render_section_placeholder('Activity logs workspace', 'Login activity details zarurat padte hi live load hongi.') ?>
                </section>

                <section
                    class="rp-section rp-module-section admin-message-section<?= $initialSection === 'messages' ? ' is-active' : '' ?>"
                    id="messages"
                    data-rp-section="messages"
                    data-section-loaded="<?= isset($preloadedSections['messages']) ? 'true' : 'false' ?>"
                    data-section-initialized="<?= isset($preloadedSections['messages']) ? 'true' : 'false' ?>"
                    <?= $initialSection === 'messages' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'messages' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'messages' ? 'block' : 'none' ?>;"
                >
                    <?= isset($preloadedSections['messages'])
                        ? $messagesSectionMarkup
                        : reception_render_section_placeholder('Messages workspace', 'Inquiry inbox aur reply tools section open karte hi load honge.') ?>
                </section>

                <section
                    class="rp-section rp-module-section<?= $initialSection === 'departments' ? ' is-active' : '' ?>"
                    id="departments"
                    data-rp-section="departments"
                    data-section-loaded="<?= isset($preloadedSections['departments']) ? 'true' : 'false' ?>"
                    data-section-initialized="<?= isset($preloadedSections['departments']) ? 'true' : 'false' ?>"
                    <?= $initialSection === 'departments' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'departments' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'departments' ? 'block' : 'none' ?>;"
                >
                    <?= isset($preloadedSections['departments'])
                        ? reception_render_section_content($conn, 'departments')
                        : reception_render_section_placeholder('Departments workspace', 'Active departments aur status controls open karte hi load honge.') ?>
                </section>

                <section
                    class="rp-section rp-module-section<?= $initialSection === 'donation' ? ' is-active' : '' ?>"
                    id="donation"
                    data-rp-section="donation"
                    data-section-loaded="<?= isset($preloadedSections['donation']) ? 'true' : 'false' ?>"
                    data-section-initialized="<?= isset($preloadedSections['donation']) ? 'true' : 'false' ?>"
                    <?= $initialSection === 'donation' ? '' : 'hidden' ?>
                    aria-hidden="<?= $initialSection === 'donation' ? 'false' : 'true' ?>"
                    style="display: <?= $initialSection === 'donation' ? 'block' : 'none' ?>;"
                >
                    <?= isset($preloadedSections['donation'])
                        ? reception_render_section_content($conn, 'donation')
                        : reception_render_section_placeholder('Donation desk', 'Blood aur organ donation queue open karte hi load hogi.') ?>
                </section>
            </main>
        </div>
    </div>
</div>

<script>
window.scrollAdminElementIntoView = function(element) {
    if (!element) {
        return;
    }

    const scrollContainer = document.querySelector('.rp-main');
    const topbar = document.querySelector('.rp-topbar');
    const topbarHeight = topbar ? topbar.offsetHeight + 16 : 96;
    const containerStyles = scrollContainer ? window.getComputedStyle(scrollContainer) : null;
    const containerOwnsScroll = Boolean(
        scrollContainer
        && containerStyles
        && containerStyles.maxHeight !== 'none'
        && containerStyles.overflowY !== 'visible'
    );

    if (containerOwnsScroll) {
        const containerRect = scrollContainer.getBoundingClientRect();
        const elementRect = element.getBoundingClientRect();
        const targetTop = scrollContainer.scrollTop + (elementRect.top - containerRect.top) - topbarHeight;

        scrollContainer.scrollTo({
            top: Math.max(0, targetTop),
            behavior: 'smooth'
        });
        return;
    }

    const absoluteTop = window.scrollY + element.getBoundingClientRect().top - topbarHeight;
    window.scrollTo({
        top: Math.max(0, absoluteTop),
        behavior: 'smooth'
    });
};

document.addEventListener('DOMContentLoaded', function() {
    const MOBILE_SIDEBAR_BREAKPOINT = 768;
    const RECEPTION_LAZY_SECTIONS = new Set(['patients', 'doctors', 'appointments', 'reports', 'activity-logs', 'messages', 'departments', 'donation']);
    const RECEPTION_SECTION_LOAD_PROMISES = new Map();
    const sections = Array.from(document.querySelectorAll('[data-rp-section]'));
    const triggers = Array.from(document.querySelectorAll('[data-rp-open-section]'));
    const cards = Array.from(document.querySelectorAll('.rp-dashboard-card[data-rp-open-section]'));
    const sidebar = document.getElementById('rp-sidebar');
    const sidebarToggle = document.querySelector('[data-rp-sidebar-toggle]');
    const sidebarCloseButtons = Array.from(document.querySelectorAll('[data-rp-sidebar-close]'));

    const normalizeFeatureKey = (value) => String(value || '').trim().toLowerCase();
    const serverHasExplicitState = Boolean(window.receptionHasServerInitialState);
    const isMobileSidebarViewport = () => window.matchMedia(`(max-width: ${MOBILE_SIDEBAR_BREAKPOINT}px)`).matches;

    const setReceptionSidebarState = (isOpen) => {
        const shouldOpen = Boolean(isOpen) && isMobileSidebarViewport();

        document.body.classList.toggle('rp-sidebar-open', shouldOpen);

        if (sidebarToggle) {
            sidebarToggle.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');
        }

        if (sidebar) {
            sidebar.setAttribute('aria-hidden', isMobileSidebarViewport() && !shouldOpen ? 'true' : 'false');
        }
    };

    const closeReceptionSidebar = () => {
        setReceptionSidebarState(false);
    };

    if (sidebarToggle) {
        sidebarToggle.addEventListener('click', function() {
            const isOpen = document.body.classList.contains('rp-sidebar-open');
            setReceptionSidebarState(!isOpen);
        });
    }

    sidebarCloseButtons.forEach((button) => {
        button.addEventListener('click', function() {
            closeReceptionSidebar();
        });
    });

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeReceptionSidebar();
        }
    });

    window.addEventListener('resize', function() {
        if (!isMobileSidebarViewport()) {
            closeReceptionSidebar();
            return;
        }

        setReceptionSidebarState(document.body.classList.contains('rp-sidebar-open'));
    });

    setReceptionSidebarState(false);

    const defaultFeatureForSection = () => '';

    const getReceptionPanelUrl = () => {
        return window.receptionPanelBaseUrl || window.location.pathname || '/reception_panel';
    };

    const getLazySectionLabel = (sectionId) => {
        const labels = {
            patients: 'patients workspace',
            doctors: 'doctors workspace',
            appointments: 'appointments workspace',
            reports: 'reports workspace',
            'activity-logs': 'activity logs workspace',
            messages: 'messages workspace'
        };

        return labels[sectionId] || 'section';
    };

    const createSectionLoadingMarkup = (sectionId) => {
        const label = getLazySectionLabel(sectionId);

        return `
            <div class="rp-section-placeholder is-loading" data-rp-section-placeholder>
                <div class="rp-section-placeholder-icon">
                    <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                </div>
                <h3>Loading ${label}</h3>
                <p>Fresh data aur controls abhi load ho rahe hain.</p>
            </div>
        `;
    };

    const createSectionErrorMarkup = (sectionId) => {
        const label = getLazySectionLabel(sectionId);

        return `
            <div class="rp-section-placeholder is-error" data-rp-section-placeholder>
                <div class="rp-section-placeholder-icon">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                </div>
                <h3>Unable to load ${label}</h3>
                <p>Please retry once. Agar issue repeat ho to page refresh kar sakte hain.</p>
            </div>
        `;
    };

    const executeSectionScripts = (scope) => {
        if (!scope) {
            return;
        }

        const scripts = Array.from(scope.querySelectorAll('script'));
        scripts.forEach((oldScript) => {
            const newScript = document.createElement('script');

            Array.from(oldScript.attributes).forEach((attribute) => {
                newScript.setAttribute(attribute.name, attribute.value);
            });

            if (!oldScript.src) {
                newScript.textContent = oldScript.textContent;
            }

            oldScript.parentNode.replaceChild(newScript, oldScript);
        });
    };

    const findSection = (sectionId) => {
        return document.querySelector('[data-rp-section="' + sectionId + '"]');
    };

    const initializeLazySectionFeatures = (section) => {
        if (!section || section.dataset.sectionInitialized === 'true') {
            return;
        }

        if (section.dataset.sectionInjected === 'true') {
            executeSectionScripts(section);
        }

        section.dataset.sectionInitialized = 'true';

        if (section.id === 'patients') {
            window.initializePatientManagement?.();
            window.initializePatientAsyncForms?.();
            window.initializePendingPatientUi?.();
            return;
        }

        if (section.id === 'doctors') {
            window.initializeDoctorManagement?.();
            window.initializeDoctorAsyncForms?.();
            return;
        }

        if (section.id === 'appointments') {
            window.initializeAppointmentManagement?.();
            window.initializeAppointmentAsyncForms?.();
            window.initializeDeleteAppointmentPreview?.();
        }
    };

    const resetSectionFeatureWorkspace = (sectionId) => {
        const section = findSection(sectionId);
        if (!section) {
            return;
        }

        const workspaceSelectors = {
            patients: '[data-patient-workspace]',
            doctors: '[data-doctor-workspace]',
            appointments: '[data-appointment-workspace]',
            reports: '[data-report-workspace]'
        };
        const buttonSelectors = {
            patients: '[data-patient-planned-action]',
            doctors: '[data-doctor-planned-action]',
            appointments: '[data-appointment-planned-action]',
            reports: '[data-report-planned-action]'
        };

        const workspaceSelector = workspaceSelectors[sectionId] || '';
        const buttonSelector = buttonSelectors[sectionId] || '';
        const workspace = workspaceSelector ? section.querySelector(workspaceSelector) : null;

        if (workspace) {
            workspace.hidden = true;
        }

        section.querySelectorAll('[data-feature-panel]').forEach((panel) => {
            panel.hidden = true;
        });

        if (buttonSelector) {
            section.querySelectorAll(buttonSelector).forEach((button) => {
                button.classList.remove('is-active');
            });
        }
    };

    const ensureSectionLoaded = async (sectionId) => {
        const section = findSection(sectionId);
        if (!section) {
            return null;
        }

        if (!RECEPTION_LAZY_SECTIONS.has(sectionId)) {
            return section;
        }

        if (section.dataset.sectionLoaded === 'true') {
            initializeLazySectionFeatures(section);
            return section;
        }

        if (RECEPTION_SECTION_LOAD_PROMISES.has(sectionId)) {
            return RECEPTION_SECTION_LOAD_PROMISES.get(sectionId);
        }

        section.dataset.sectionLoading = 'true';
        section.innerHTML = createSectionLoadingMarkup(sectionId);

        const loadPromise = fetch(buildSectionFragmentUrl(sectionId), {
            method: 'GET',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        })
            .then(async (response) => {
                if (!response.ok) {
                    throw new Error('Unable to load section');
                }

                const markup = await response.text();
                section.innerHTML = markup;
                section.dataset.sectionLoaded = 'true';
                section.dataset.sectionInjected = 'true';
                section.dataset.sectionLoading = 'false';
                initializeLazySectionFeatures(section);
                return section;
            })
            .catch(() => {
                section.innerHTML = createSectionErrorMarkup(sectionId);
                section.dataset.sectionLoaded = 'false';
                section.dataset.sectionLoading = 'false';
                return section;
            })
            .finally(() => {
                RECEPTION_SECTION_LOAD_PROMISES.delete(sectionId);
            });

        RECEPTION_SECTION_LOAD_PROMISES.set(sectionId, loadPromise);
        return loadPromise;
    };

    const initializeReceptionPrefetch = () => {
        document.querySelectorAll('.rp-dashboard-card[data-rp-open-section], [data-rp-open-section]').forEach((el) => {
            const targetId = el.dataset.rpOpenSection || '';
            if (!targetId || !RECEPTION_LAZY_SECTIONS.has(targetId)) {
                return;
            }
            const warm = () => { ensureSectionLoaded(targetId); };
            el.addEventListener('pointerenter', warm, { once: true, passive: true });
            el.addEventListener('focusin', warm, { once: true, passive: true });
        });

        const runIdlePrefetch = () => {
            const queue = Array.from(RECEPTION_LAZY_SECTIONS);
            let idx = 0;
            const next = () => {
                if (idx >= queue.length) return;
                const secId = queue[idx++];
                ensureSectionLoaded(secId).finally(() => {
                    window.setTimeout(next, 60);
                });
            };
            next();
        };

        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(runIdlePrefetch, { timeout: 1200 });
        } else {
            window.setTimeout(runIdlePrefetch, 250);
        }
    };

    initializeReceptionPrefetch();

    const setActiveUi = (sectionId) => {
        document.querySelectorAll('.rp-nav [data-rp-open-section]').forEach((link) => {
            link.classList.toggle('active', link.dataset.rpOpenSection === sectionId);
        });

        cards.forEach((card) => {
            card.classList.toggle('is-active', card.dataset.rpOpenSection === sectionId);
        });
    };

    const getSectionFeature = (sectionId) => {
        if (sectionId === 'patients') {
            return normalizeFeatureKey(window.patientInitialFeature || '');
        }

        if (sectionId === 'doctors') {
            return normalizeFeatureKey(window.doctorManagementInitialFeature || '');
        }

        if (sectionId === 'appointments') {
            return normalizeFeatureKey(window.appointmentManagementInitialFeature || '');
        }

        if (sectionId === 'reports') {
            return normalizeFeatureKey(window.reportManagementInitialFeature || '');
        }

        return '';
    };

    const setSectionFeature = (sectionId, featureKey) => {
        const normalizedFeature = normalizeFeatureKey(featureKey);

        if (sectionId === 'patients') {
            window.patientInitialFeature = normalizedFeature;
            return;
        }

        if (sectionId === 'doctors') {
            window.doctorManagementInitialFeature = normalizedFeature;
            return;
        }

        if (sectionId === 'appointments') {
            window.appointmentManagementInitialFeature = normalizedFeature;
            return;
        }

        if (sectionId === 'reports') {
            window.reportManagementInitialFeature = normalizedFeature;
        }
    };

    const buildSectionUrl = (sectionId, featureKey) => {
        const baseUrl = String(window.receptionPanelBaseUrl || window.location.pathname || '/reception_panel').trim()
            || window.location.pathname
            || '/reception_panel';
        return new URL(baseUrl, window.location.origin);
    };

    const buildSectionFragmentUrl = (sectionId) => {
        const fragmentUrl = buildSectionUrl(sectionId, getSectionFeature(sectionId));
        fragmentUrl.searchParams.set('fragment', sectionId);
        return fragmentUrl.toString();
    };

    const normalizeReceptionPanelUrl = () => {
        if (!window.history || typeof window.history.replaceState !== 'function') {
            return;
        }

        const cleanUrl = buildSectionUrl().pathname;
        const currentState = window.history.state && typeof window.history.state === 'object'
            ? window.history.state
            : null;

        if (
            window.location.pathname === cleanUrl
            && window.location.search === ''
            && window.location.hash === ''
        ) {
            return;
        }

        window.history.replaceState(currentState, '', cleanUrl);
    };

    const savePanelState = (sectionId, featureKey) => {
        try {
            const normalizedSection = String(sectionId || '').trim().toLowerCase() || 'overview';
            const normalizedFeature = normalizeFeatureKey(featureKey);

            sessionStorage.setItem('reception_active_section', normalizedSection);

            if (normalizedSection === 'patients') {
                sessionStorage.setItem('reception_active_feature_patients', normalizedFeature);
            }

            if (normalizedSection === 'doctors') {
                sessionStorage.setItem('reception_active_feature_doctors', normalizedFeature);
            }

            if (normalizedSection === 'appointments') {
                sessionStorage.setItem('reception_active_feature_appointments', normalizedFeature);
            }

            if (normalizedSection === 'reports') {
                sessionStorage.setItem('reception_active_feature_reports', normalizedFeature);
            }
        } catch (error) {
            // ignore storage errors
        }
    };

    const getStoredSectionState = () => {
        try {
            return {
                section: sessionStorage.getItem('reception_active_section') || '',
                patientFeature: sessionStorage.getItem('reception_active_feature_patients') || '',
                doctorFeature: sessionStorage.getItem('reception_active_feature_doctors') || '',
                appointmentFeature: sessionStorage.getItem('reception_active_feature_appointments') || '',
                reportFeature: sessionStorage.getItem('reception_active_feature_reports') || ''
            };
        } catch (error) {
            return {
                section: '',
                patientFeature: '',
                doctorFeature: '',
                appointmentFeature: '',
                reportFeature: ''
            };
        }
    };

    const syncSectionUrl = (sectionId, historyMode, featureKey) => {
        if (!window.history) {
            return;
        }

        const stateMethod = historyMode === 'push' ? 'pushState' : 'replaceState';
        if (typeof window.history[stateMethod] !== 'function') {
            return;
        }

        const normalizedSection = String(sectionId || '').trim().toLowerCase() || 'overview';
        const resolvedFeature = normalizeFeatureKey(
            typeof featureKey === 'undefined' ? getSectionFeature(normalizedSection) : featureKey
        );

        savePanelState(normalizedSection, resolvedFeature);

        const nextUrl = buildSectionUrl(normalizedSection, resolvedFeature);
        const cleanUrl = nextUrl.pathname;
        const currentStateSection = window.history.state && typeof window.history.state.section === 'string'
            ? String(window.history.state.section).trim().toLowerCase()
            : '';
        const currentStateFeature = window.history.state && typeof window.history.state.feature === 'string'
            ? normalizeFeatureKey(window.history.state.feature)
            : '';

        if (
            window.location.pathname === cleanUrl &&
            window.location.search === '' &&
            window.location.hash === '' &&
            currentStateSection === normalizedSection &&
            currentStateFeature === resolvedFeature
        ) {
            return;
        }

        window.history[stateMethod](
            { section: normalizedSection, feature: resolvedFeature },
            '',
            cleanUrl
        );
    };

    window.syncReceptionPanelFeature = function(sectionId, featureKey, options) {
        const normalizedSection = String(sectionId || '').trim().toLowerCase();
        const normalizedFeature = normalizeFeatureKey(featureKey);
        const config = options || {};

        if (normalizedSection === '') {
            return;
        }

        setSectionFeature(normalizedSection, normalizedFeature);
        savePanelState(normalizedSection, normalizedFeature);
        syncSectionUrl(normalizedSection, config.historyMode || 'replace', normalizedFeature);
    };

    const showSection = async (sectionId, options) => {
        const config = options || {};
        const normalizedSection = String(sectionId || '').trim().toLowerCase() || 'overview';
        const targetSection = findSection(normalizedSection) || findSection('overview');

        if (!targetSection) {
            return '';
        }

        if (normalizedSection !== 'overview') {
            const activeFeature = normalizeFeatureKey(getSectionFeature(normalizedSection));
            setSectionFeature(normalizedSection, activeFeature);
        }

        sections.forEach((section) => {
            const isActive = section === targetSection;
            const activeDisplay = section.id === 'overview' ? 'grid' : 'block';
            section.hidden = !isActive;
            section.style.display = isActive ? activeDisplay : 'none';
            section.setAttribute('aria-hidden', isActive ? 'false' : 'true');
            section.classList.toggle('is-active', isActive);
        });

        setActiveUi(targetSection.id);
        savePanelState(targetSection.id, getSectionFeature(targetSection.id));

        if (config.updateUrl !== false) {
            syncSectionUrl(targetSection.id, config.historyMode || 'replace');
        }

        if (config.closeSidebar !== false) {
            closeReceptionSidebar();
        }

        const loadedSection = await ensureSectionLoaded(targetSection.id);

        if (config.scroll) {
            window.setTimeout(() => {
                window.scrollAdminElementIntoView(loadedSection || targetSection);
            }, 80);
        }

        return targetSection.id;
    };

    triggers.forEach((trigger) => {
        trigger.addEventListener('click', async function(event) {
            const targetId = this.dataset.rpOpenSection || 'overview';
            const targetSection = findSection(targetId);

            if (!targetSection) {
                return;
            }

            event.preventDefault();
            if (targetId !== 'overview') {
                setSectionFeature(targetId, '');
                resetSectionFeatureWorkspace(targetId);
            }
            await showSection(targetId, {
                scroll: true,
                updateUrl: true,
                historyMode: 'push'
            });
        });

        if (!trigger.matches('a, button')) {
            trigger.addEventListener('keydown', async function(event) {
                if (event.key !== 'Enter' && event.key !== ' ') {
                    return;
                }

                const targetId = this.dataset.rpOpenSection || 'overview';
                const targetSection = findSection(targetId);

                if (!targetSection) {
                    return;
                }

                event.preventDefault();
                if (targetId !== 'overview') {
                    setSectionFeature(targetId, '');
                    resetSectionFeatureWorkspace(targetId);
                }
                await showSection(targetId, {
                    scroll: true,
                    updateUrl: true,
                    historyMode: 'push'
                });
            });
        }
    });

    document.querySelectorAll('.rp-nav a:not([data-rp-open-section])').forEach((link) => {
        link.addEventListener('click', function() {
            closeReceptionSidebar();
        });
    });

    function nextFeatureNeedsApply(sectionId, storedFeature) {
        if (!storedFeature) {
            return false;
        }

        if (!serverHasExplicitState) {
            return true;
        }

        if (sectionId === 'patients' && !window.patientInitialFeature) {
            return true;
        }

        if (sectionId === 'doctors' && !window.doctorManagementInitialFeature) {
            return true;
        }

        if (sectionId === 'appointments' && !window.appointmentManagementInitialFeature) {
            return true;
        }

        if (sectionId === 'reports' && !window.reportManagementInitialFeature) {
            return true;
        }

        return false;
    }

    window.addEventListener('popstate', function(event) {
        const storedState = getStoredSectionState();
        const hasExplicitStateFeature = Boolean(
            event.state
            && Object.prototype.hasOwnProperty.call(event.state, 'feature')
        );

        if (nextFeatureNeedsApply('patients', storedState.patientFeature)) {
            window.patientInitialFeature = storedState.patientFeature;
        }

        if (nextFeatureNeedsApply('doctors', storedState.doctorFeature)) {
            window.doctorManagementInitialFeature = storedState.doctorFeature;
        }

        if (nextFeatureNeedsApply('appointments', storedState.appointmentFeature)) {
            window.appointmentManagementInitialFeature = storedState.appointmentFeature;
        }

        if (nextFeatureNeedsApply('reports', storedState.reportFeature)) {
            window.reportManagementInitialFeature = storedState.reportFeature;
        }

        const nextSection = event.state && typeof event.state.section === 'string'
            ? event.state.section
            : (storedState.section || 'overview');

        const nextFeature = event.state && typeof event.state.feature === 'string'
            ? normalizeFeatureKey(event.state.feature)
            : '';

        window.patientInitialFeature = '';
        window.doctorManagementInitialFeature = '';
        window.appointmentManagementInitialFeature = '';
        window.reportManagementInitialFeature = '';

        if (nextSection === 'patients') {
            window.patientInitialFeature = hasExplicitStateFeature ? nextFeature : '';
        }

        if (nextSection === 'doctors') {
            window.doctorManagementInitialFeature = hasExplicitStateFeature ? nextFeature : '';
        }

        if (nextSection === 'appointments') {
            window.appointmentManagementInitialFeature = hasExplicitStateFeature ? nextFeature : '';
        }

        if (nextSection === 'reports') {
            window.reportManagementInitialFeature = hasExplicitStateFeature ? nextFeature : '';
        }

        showSection(nextSection, {
            scroll: false,
            updateUrl: false
        });
    });

    document.addEventListener('submit', function(event) {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || event.defaultPrevented) {
            return;
        }

        const submitter = event.submitter || null;

        const ensureHiddenField = (name, value) => {
            let input = form.querySelector('input[name="' + name + '"]');
            if (!input) {
                input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                form.appendChild(input);
            }
            input.value = value;
        };

        if (form.closest('[data-patient-management]')) {
            ensureHiddenField('requested_section', 'patients');
            ensureHiddenField('requested_feature', window.patientInitialFeature || '');
            ensureHiddenField('requested_patient_feature', window.patientInitialFeature || '');

            if (typeof window.submitPatientFormAsync === 'function') {
                event.preventDefault();
                window.submitPatientFormAsync(form, submitter);
                return;
            }
        }

        if (form.closest('[data-doctor-management]')) {
            ensureHiddenField('requested_section', 'doctors');
            ensureHiddenField('requested_feature', window.doctorManagementInitialFeature || '');
            ensureHiddenField('requested_doctor_feature', window.doctorManagementInitialFeature || '');

            if (typeof window.submitDoctorFormAsync === 'function') {
                event.preventDefault();
                window.submitDoctorFormAsync(form, submitter);
                return;
            }
        }

        if (form.closest('[data-appointment-management]')) {
            ensureHiddenField('requested_section', 'appointments');
            ensureHiddenField('requested_feature', window.appointmentManagementInitialFeature || '');
            ensureHiddenField('requested_appointment_feature', window.appointmentManagementInitialFeature || '');

            if (typeof window.submitAppointmentFormAsync === 'function') {
                event.preventDefault();
                window.submitAppointmentFormAsync(form, submitter);
            }
        }

        if (form.closest('[data-report-management]')) {
            ensureHiddenField('requested_section', 'reports');
            ensureHiddenField('requested_feature', window.reportManagementInitialFeature || '');
        }
    });

    const storedState = getStoredSectionState();
    const initialSectionFromServer = String(window.receptionInitialSection || '').trim().toLowerCase();
    const initialSectionFromStorage = String(storedState.section || '').trim().toLowerCase();

    const resolveInitialFeatureValue = (sectionId, currentValue, storedValue) => {
        const normalizedCurrentValue = normalizeFeatureKey(currentValue || '');
        const normalizedStoredValue = normalizeFeatureKey(storedValue || '');

        if (serverHasExplicitState && initialSectionFromServer === sectionId) {
            return normalizedCurrentValue;
        }

        if (initialSectionFromStorage === sectionId) {
            return normalizedStoredValue;
        }

        if (!serverHasExplicitState) {
            return '';
        }

        return '';
    };

    window.patientInitialFeature = resolveInitialFeatureValue('patients', window.patientInitialFeature, storedState.patientFeature);
    window.doctorManagementInitialFeature = resolveInitialFeatureValue('doctors', window.doctorManagementInitialFeature, storedState.doctorFeature);
    window.appointmentManagementInitialFeature = resolveInitialFeatureValue('appointments', window.appointmentManagementInitialFeature, storedState.appointmentFeature);
    window.reportManagementInitialFeature = resolveInitialFeatureValue('reports', window.reportManagementInitialFeature, storedState.reportFeature);

    const finalInitialSection = serverHasExplicitState
        ? (initialSectionFromServer || initialSectionFromStorage || 'overview')
        : (initialSectionFromStorage || initialSectionFromServer || 'overview');

    normalizeReceptionPanelUrl();

showSection(finalInitialSection, {
        scroll: false,
        updateUrl: true,
        historyMode: 'replace'
    });

    if (window.receptionHasQueuedAlerts) {
        const formData = new FormData();
        formData.append('panel_action', 'dispatch_reception_alerts');
        formData.append('csrf_token', window.csrfToken || '');

        fetch(getReceptionPanelUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: formData
        }).catch(function () {
            return null;
        });
    }
});
</script>
</body>
</html>
