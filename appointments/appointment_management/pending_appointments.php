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
| Environment Configuration
|--------------------------------------------------------------------------
*/
require_once __DIR__ . '/../../includes/env.php';

/*
|--------------------------------------------------------------------------
| Asset Paths
|--------------------------------------------------------------------------
*/
$pendingAppointmentsCssHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $pendingAppointmentsCssHref = admin_url('/assets/css/appointment/appointment_management.css');
} else {
    $pendingAppointmentsCssHref = $isEmbeddedView
        ? 'assets/css/appointment/appointment_management.css'
        : '../../assets/css/appointment/appointment_management.css';
}

/*
|--------------------------------------------------------------------------
| Shared Helpers
|--------------------------------------------------------------------------
*/
if (!function_exists('pa_global_connection')) {
    function pa_global_connection(): ?mysqli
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
    $globalConn = pa_global_connection();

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

if (!function_exists('pa_clean_string')) {
    function pa_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('pa_display_value')) {
    function pa_display_value($value, string $fallback = 'N/A'): string
    {
        $text = trim((string) $value);
        return $text === '' ? $fallback : $text;
    }
}

if (!function_exists('pa_json_attribute')) {
    function pa_json_attribute(array $payload): string
    {
        $json = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
        );

        return $json === false ? '{}' : $json;
    }
}

if (!function_exists('pa_flash_storage_key')) {
    function pa_flash_storage_key(string $scope = 'default'): string
    {
        $scope = strtolower(trim($scope));

        if ($scope === '' || $scope === 'default') {
            return 'pa_flash';
        }

        $scope = preg_replace('/[^a-z0-9_-]+/', '_', $scope) ?? 'default';
        $scope = trim($scope, '_');

        return $scope === '' ? 'pa_flash' : 'pa_flash_' . $scope;
    }
}

if (!function_exists('pa_set_flash')) {
    function pa_set_flash(string $type, string $message, string $scope = 'default'): void
    {
        $_SESSION[pa_flash_storage_key($scope)] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('pa_get_flash')) {
    function pa_get_flash(string $scope = 'default'): array
    {
        $sessionKey = pa_flash_storage_key($scope);
        $flash = $_SESSION[$sessionKey] ?? [];
        unset($_SESSION[$sessionKey]);

        return is_array($flash) ? $flash : [];
    }
}

if (!function_exists('pa_same_page_url')) {
    function pa_same_page_url(string $feature = ''): string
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

if (!function_exists('pa_redirect_same_page')) {
    function pa_redirect_same_page(string $feature = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'appointments';
        $_SESSION['admin_panel_initial_feature'] = strtolower(trim($feature));

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . pa_same_page_url($feature));
        exit;
    }
}

if (!function_exists('pa_table_exists')) {
    function pa_table_exists(mysqli $conn, string $tableName): bool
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

if (!function_exists('pa_get_table_columns')) {
    function pa_get_table_columns(mysqli $conn, string $tableName): array
    {
        $columns = [];

        if (!pa_table_exists($conn, $tableName)) {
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

if (!function_exists('pa_format_date')) {
    function pa_format_date(?string $value, string $fallback = 'N/A'): string
    {
        if (!$value || $value === '0000-00-00') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y', $timestamp) : $fallback;
    }
}

if (!function_exists('pa_format_time')) {
    function pa_format_time(?string $value, string $fallback = 'N/A'): string
    {
        if (!$value || $value === '00:00:00') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('pa_format_datetime')) {
    function pa_format_datetime(?string $value, string $fallback = 'N/A'): string
    {
        if (!$value || $value === '0000-00-00 00:00:00') {
            return $fallback;
        }

        $timestamp = strtotime($value);
        return $timestamp ? date('d M Y, h:i A', $timestamp) : $fallback;
    }
}

if (!function_exists('pa_status_class')) {
    function pa_status_class(?string $status): string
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
| Pending Appointments Functions
|--------------------------------------------------------------------------
*/
if (!function_exists('pa_build_pending_select_query')) {
    function pa_build_pending_select_query(mysqli $conn, string $search = ''): string
    {
        $columns = pa_get_table_columns($conn, 'appointments');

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

        $selectParts = [];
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

        if (in_array('status', $columns, true)) {
            $conditions[] = "LOWER(TRIM(`status`)) = 'pending'";
        }

        if ($search !== '') {
            $searchEscaped = mysqli_real_escape_string($conn, $search);
            $searchableColumns = [];

            foreach (['appointment_token', 'patient_id', 'name', 'email', 'phone', 'department', 'doctor', 'status'] as $col) {
                if (in_array($col, $columns, true)) {
                    $searchableColumns[] = "`{$col}` LIKE '%{$searchEscaped}%'";
                }
            }

            if (!empty($searchableColumns)) {
                $conditions[] = '(' . implode(' OR ', $searchableColumns) . ')';
            }
        }

        if (!empty($conditions)) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        if (in_array('created_at', $columns, true)) {
            $sql .= " ORDER BY `created_at` DESC, `id` DESC";
        } elseif (in_array('date', $columns, true) && in_array('time', $columns, true)) {
            $sql .= " ORDER BY `date` DESC, `time` DESC";
        } elseif (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` DESC";
        }

        return $sql;
    }
}

if (!function_exists('pa_fetch_pending_appointments')) {
    function pa_fetch_pending_appointments(mysqli $conn, string $search = ''): array
    {
        $sql = pa_build_pending_select_query($conn, $search);
        $result = mysqli_query($conn, $sql);

        if (!$result) {
            return [];
        }

        $appointments = [];
        while ($row = mysqli_fetch_assoc($result)) {
            $appointments[] = $row;
        }

        mysqli_free_result($result);
        return $appointments;
    }
}

if (!function_exists('pa_find_appointment_by_id')) {
    function pa_find_appointment_by_id(mysqli $conn, int $appointmentId): ?array
    {
        $columns = pa_get_table_columns($conn, 'appointments');
        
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

        $selectParts = [];
        foreach ($allowedSelect as $column) {
            if (in_array($column, $columns, true)) {
                $selectParts[] = "`{$column}`";
            }
        }

        if (empty($selectParts)) {
            $selectParts[] = '*';
        }

        $sql = "SELECT " . implode(', ', $selectParts) . " FROM `appointments` WHERE `id` = ? LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);

        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, 'i', $appointmentId);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        $appointment = null;
        if ($result && $row = mysqli_fetch_assoc($result)) {
            $appointment = $row;
            mysqli_free_result($result);
        } elseif ($result) {
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $appointment;
    }
}

if (!function_exists('pa_send_appointment_approval_email')) {
    function pa_send_appointment_approval_email(array $appointment): bool
    {
        try {
            // Load mailer functions if not already loaded
            if (!function_exists('send_ayurvedam_mail')) {
                require_once __DIR__ . '/../../includes/mailer.php';
            }

            $patientName = trim((string) ($appointment['name'] ?? 'Patient'));
            $patientEmail = trim((string) ($appointment['email'] ?? ''));
            $appointmentToken = trim((string) ($appointment['appointment_token'] ?? ''));
            $department = trim((string) ($appointment['department'] ?? 'Not specified'));
            $doctor = trim((string) ($appointment['doctor'] ?? 'Not specified'));
            $date = trim((string) ($appointment['date'] ?? ''));
            $time = trim((string) ($appointment['time'] ?? ''));
            $phone = trim((string) ($appointment['phone'] ?? ''));

            // Debug: Log appointment details
            error_log("Attempting to send appointment approval email to: {$patientEmail} for appointment: {$appointmentToken}");

            if ($patientEmail === '') {
                error_log("Email sending failed: No patient email address provided");
                return false; // No email address available
            }

        // Generate login URL
        $baseUrl = AyurVedamEnv::get('APP_URL', '');
        if ($baseUrl === '') {
            // Fallback to constructing URL from current request
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $basePath = rtrim(dirname(dirname(dirname($_SERVER['PHP_SELF'] ?? '/'))), '/');
            $baseUrl = $protocol . '://' . $host . $basePath;
        }
        
        $loginUrl = $baseUrl . '/login';
        
        // Create email subject
        $subject = "Your AyurVedam Appointment Has Been Approved!";
        
        // Create HTML email body
        $htmlBody = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>AyurVedam - Appointment Approved</title>
            <style>
                body {
                    font-family: "Poppins", Arial, sans-serif;
                    line-height: 1.6;
                    color: #333;
                    max-width: 600px;
                    margin: 0 auto;
                    padding: 20px;
                    background-color: #f4f7f6;
                }
                .container {
                    background: white;
                    padding: 30px;
                    border-radius: 10px;
                    box-shadow: 0 0 20px rgba(0,0,0,0.1);
                }
                .header {
                    text-align: center;
                    padding-bottom: 20px;
                    border-bottom: 2px solid #0f6b5b;
                    margin-bottom: 30px;
                }
                .header h1 {
                    color: #0f6b5b;
                    margin: 0;
                    font-size: 28px;
                }
                .content {
                    margin-bottom: 30px;
                }
                .info-box {
                    background: #eef5f1;
                    padding: 20px;
                    border-radius: 8px;
                    margin: 20px 0;
                    border-left: 4px solid #0f6b5b;
                }
                .info-box h3 {
                    color: #0f6b5b;
                    margin-top: 0;
                }
                .appointment-box {
                    background: #fff3cd;
                    padding: 20px;
                    border-radius: 8px;
                    margin: 20px 0;
                    border-left: 4px solid #ffc107;
                    border: 2px dashed #ffc107;
                }
                .appointment-box h3 {
                    color: #856404;
                    margin-top: 0;
                }
                .appointment-item {
                    background: #fff;
                    padding: 10px;
                    margin: 8px 0;
                    border-radius: 5px;
                    font-family: "Courier New", monospace;
                    border: 1px solid #ddd;
                }
                .login-btn {
                    display: inline-block;
                    background: #0f6b5b;
                    color: white;
                    padding: 12px 30px;
                    text-decoration: none;
                    border-radius: 5px;
                    font-weight: bold;
                    margin: 20px 0;
                }
                .footer {
                    text-align: center;
                    padding-top: 20px;
                    border-top: 1px solid #eee;
                    font-size: 12px;
                    color: #666;
                }
                .success-highlight {
                    background: #d4edda;
                    color: #155724;
                    padding: 10px;
                    border-radius: 5px;
                    margin: 15px 0;
                    border: 1px solid #c3e6cb;
                }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🌿 AyurVedam</h1>
                    <h2>Appointment Approved!</h2>
                </div>
                
                <div class="content">
                    <p>Dear <strong>' . htmlspecialchars($patientName) . '</strong>,</p>
                    
                    <div class="success-highlight">
                        <strong>🎉 Great News!</strong> Your appointment request with AyurVedam has been <strong style="color: #047857;">successfully approved</strong>!
                    </div>
                    
                    <div class="info-box">
                        <h3>Your Personal Details:</h3>
                        <p><strong>Name:</strong> ' . htmlspecialchars($patientName) . '</p>
                        <p><strong>Email:</strong> ' . htmlspecialchars($patientEmail) . '</p>
                        <p><strong>Phone:</strong> ' . htmlspecialchars($phone) . '</p>
                    </div>
                    
                    <div class="appointment-box">
                        <h3>📅 Your Appointment Details:</h3>
                        <div class="appointment-item">
                            <strong>Appointment Token:</strong> ' . htmlspecialchars($appointmentToken) . '
                        </div>
                        <div class="appointment-item">
                            <strong>Department:</strong> ' . htmlspecialchars($department) . '
                        </div>
                        <div class="appointment-item">
                            <strong>Doctor:</strong> ' . htmlspecialchars($doctor) . '
                        </div>
                        <div class="appointment-item">
                            <strong>Date:</strong> ' . htmlspecialchars($date) . '
                        </div>
                        <div class="appointment-item">
                            <strong>Time:</strong> ' . htmlspecialchars($time) . '
                        </div>
                    </div>
                    
                    <p>Please arrive 15 minutes before your scheduled appointment time. Bring your ID proof and any relevant medical documents.</p>
                    
                    <p style="text-align: center;">
                        <a href="' . htmlspecialchars($loginUrl) . '" class="login-btn">Login to Your Account</a>
                    </p>
                    
                    <p>If you need to reschedule or have any questions, please contact our support team.</p>
                    
                    <p>We look forward to serving you at AyurVedam!</p>
                </div>
                
                <div class="footer">
                    <p>© 2024 AyurVedam. All rights reserved.</p>
                    <p>This is an automated message. Please do not reply to this email.</p>
                </div>
            </div>
        </body>
        </html>';

        // Create plain text version
        $plainBody = "Dear {$patientName},

🎉 Great News! Your appointment request with AyurVedam has been successfully approved!

Your Personal Details:
Name: {$patientName}
Email: {$patientEmail}
Phone: {$phone}

📅 Your Appointment Details:
Appointment Token: {$appointmentToken}
Department: {$department}
Doctor: {$doctor}
Date: {$date}
Time: {$time}

Please arrive 15 minutes before your scheduled appointment time. Bring your ID proof and any relevant medical documents.

Login to your account: {$loginUrl}

If you need to reschedule or have any questions, please contact our support team.

We look forward to serving you at AyurVedam!

© 2024 AyurVedam. All rights reserved.
This is an automated message. Please do not reply to this email.";

        // Send the email
        $result = send_ayurvedam_mail($patientEmail, $patientName, $subject, $htmlBody, $plainBody);
        
        // Debug: Log email sending result
        error_log("Appointment approval email sending result: " . ($result ? 'SUCCESS' : 'FAILED'));
        
        return $result;
        
        } catch (Exception $e) {
            error_log("Exception in appointment approval email: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('pa_send_appointment_rejection_email')) {
    function pa_send_appointment_rejection_email(array $appointment): bool
    {
        // Load mailer functions if not already loaded
        if (!function_exists('send_ayurvedam_mail')) {
            require_once __DIR__ . '/../../includes/mailer.php';
        }

        $patientName = trim((string) ($appointment['name'] ?? 'Patient'));
        $patientEmail = trim((string) ($appointment['email'] ?? ''));
        $appointmentToken = trim((string) ($appointment['appointment_token'] ?? ''));
        $department = trim((string) ($appointment['department'] ?? 'Not specified'));

        if ($patientEmail === '') {
            return false; // No email address available
        }

        // Generate login URL
        $baseUrl = AyurVedamEnv::get('APP_URL', '');
        if ($baseUrl === '') {
            // Fallback to constructing URL from current request
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $basePath = rtrim(dirname(dirname(dirname($_SERVER['PHP_SELF'] ?? '/'))), '/');
            $baseUrl = $protocol . '://' . $host . $basePath;
        }
        
        $loginUrl = $baseUrl . '/login';
        
        // Create email subject
        $subject = "Update on Your AyurVedam Appointment Request";
        
        // Create HTML email body
        $htmlBody = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>AyurVedam - Appointment Update</title>
            <style>
                body {
                    font-family: "Poppins", Arial, sans-serif;
                    line-height: 1.6;
                    color: #333;
                    max-width: 600px;
                    margin: 0 auto;
                    padding: 20px;
                    background-color: #f4f7f6;
                }
                .container {
                    background: white;
                    padding: 30px;
                    border-radius: 10px;
                    box-shadow: 0 0 20px rgba(0,0,0,0.1);
                }
                .header {
                    text-align: center;
                    padding-bottom: 20px;
                    border-bottom: 2px solid #dc2626;
                    margin-bottom: 30px;
                }
                .header h1 {
                    color: #0f6b5b;
                    margin: 0;
                    font-size: 28px;
                }
                .content {
                    margin-bottom: 30px;
                }
                .info-box {
                    background: #fef2f2;
                    padding: 20px;
                    border-radius: 8px;
                    margin: 20px 0;
                    border-left: 4px solid #dc2626;
                }
                .footer {
                    text-align: center;
                    padding-top: 20px;
                    border-top: 1px solid #eee;
                    font-size: 12px;
                    color: #666;
                }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🌿 AyurVedam</h1>
                    <h2>Appointment Update</h2>
                </div>
                
                <div class="content">
                    <p>Dear <strong>' . htmlspecialchars($patientName) . '</strong>,</p>
                    
                    <p>We regret to inform you that your appointment request with AyurVedam could not be approved at this time.</p>
                    
                    <div class="info-box">
                        <h3>Appointment Details:</h3>
                        <p><strong>Appointment Token:</strong> ' . htmlspecialchars($appointmentToken) . '</p>
                        <p><strong>Department:</strong> ' . htmlspecialchars($department) . '</p>
                        <p><strong>Email:</strong> ' . htmlspecialchars($patientEmail) . '</p>
                    </div>
                    
                    <p>This could be due to scheduling conflicts or doctor availability. If you believe this is an error, or if you would like to submit a new appointment request, please contact our support team for assistance.</p>
                    
                    <p>You can login to your account to submit a new appointment request.</p>
                    
                    <p>We appreciate your interest in AyurVedam and hope to serve you in the future.</p>
                </div>
                
                <div class="footer">
                    <p>© 2024 AyurVedam. All rights reserved.</p>
                    <p>This is an automated message. Please do not reply to this email.</p>
                </div>
            </div>
        </body>
        </html>';

        // Create plain text version
        $plainBody = "Dear {$patientName},

We regret to inform you that your appointment request with AyurVedam could not be approved at this time.

Appointment Details:
Appointment Token: {$appointmentToken}
Department: {$department}
Email: {$patientEmail}

This could be due to scheduling conflicts or doctor availability. If you believe this is an error, or if you would like to submit a new appointment request, please contact our support team for assistance.

You can login to your account to submit a new appointment request: {$loginUrl}

We appreciate your interest in AyurVedam and hope to serve you in the future.

© 2024 AyurVedam. All rights reserved.
This is an automated message. Please do not reply to this email.";

        // Send the email
        $result = send_ayurvedam_mail($patientEmail, $patientName, $subject, $htmlBody, $plainBody);
        
        // Debug: Log email sending result
        error_log("Appointment rejection email sending result: " . ($result ? 'SUCCESS' : 'FAILED'));
        
        return $result;
    }
}

if (!function_exists('pa_update_appointment_status')) {
    function pa_update_appointment_status(mysqli $conn, int $appointmentId, string $newStatus): bool
    {
        $columns = pa_get_table_columns($conn, 'appointments');

        if (!in_array('id', $columns, true) || !in_array('status', $columns, true)) {
            return false;
        }

        $safeStatus = mysqli_real_escape_string($conn, $newStatus);
        $safeId = (int) $appointmentId;

        if (in_array('updated_at', $columns, true)) {
            $sql = "UPDATE `appointments` SET `status` = '{$safeStatus}', `updated_at` = NOW() WHERE `id` = {$safeId} LIMIT 1";
        } else {
            $sql = "UPDATE `appointments` SET `status` = '{$safeStatus}' WHERE `id` = {$safeId} LIMIT 1";
        }

        return (bool) mysqli_query($conn, $sql);
    }
}

/*
|--------------------------------------------------------------------------
| Main Logic
|--------------------------------------------------------------------------
*/
$errorMessage = '';
$successMessage = '';
$appointments = [];
$storedSearchTerm = pa_clean_string($_SESSION['pa_pending_search_term'] ?? '');
$searchTerm = pa_clean_string($_POST['search'] ?? ($_GET['search'] ?? $storedSearchTerm));

$flash = pa_get_flash('pending-appointments');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$moduleActionUrl = pa_same_page_url('pending-appointments');
$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$panelAction = trim((string) ($_POST['panel_action'] ?? ''));
$isStatusSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    && ($panelAction === 'appointment_pending_status' || ($panelAction === '' && isset($_POST['appointment_action'], $_POST['appointment_id'])));
$isSearchSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST')
    && (
        $panelAction === 'appointment_pending_search'
        || ($panelAction === '' && isset($_POST['search']) && !isset($_POST['appointment_action'], $_POST['appointment_id']))
    );
$isResetSubmission = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') && ($panelAction === 'appointment_pending_search_reset');

if ($isSearchSubmission || $isResetSubmission || $isStatusSubmission) {
    $_SESSION['pa_pending_search_term'] = $isResetSubmission ? '' : $searchTerm;
    $searchTerm = pa_clean_string($_SESSION['pa_pending_search_term'] ?? '');
}

if ($isSearchSubmission || $isResetSubmission) {
    pa_redirect_same_page('pending-appointments');
}

/*
|--------------------------------------------------------------------------
| Handle Approve / Reject Action
|--------------------------------------------------------------------------
*/
if ($isStatusSubmission) {
    $actionType = strtolower(pa_clean_string($_POST['appointment_action'] ?? ''));
    $appointmentId = (int) ($_POST['appointment_id'] ?? 0);

    if ($adminCsrfToken !== '') {
        $postedToken = trim((string) ($_POST['csrf_token'] ?? ''));
        if ($postedToken === '' || !hash_equals($adminCsrfToken, $postedToken)) {
            $errorMessage = 'Invalid request token. Please refresh the page and try again.';
        }
    }

    if ($errorMessage === '') {
        if (!$hasDatabaseConnection) {
            $errorMessage = 'Database connection failed. Please check db.php file.';
        } elseif (!pa_table_exists($conn, 'appointments')) {
            $errorMessage = 'Appointments table is not available in the database.';
        } elseif ($appointmentId <= 0) {
            $errorMessage = 'Invalid appointment selected.';
        } elseif (!in_array($actionType, ['approve', 'reject'], true)) {
            $errorMessage = 'Invalid action requested.';
        } else {
            // Fetch appointment details before updating status
            $appointment = pa_find_appointment_by_id($conn, $appointmentId);
            if (!$appointment) {
                $errorMessage = 'Selected appointment not found.';
            } else {
                $newStatus = $actionType === 'approve' ? 'confirmed' : 'cancelled';
                $updated = pa_update_appointment_status($conn, $appointmentId, $newStatus);

                if ($updated) {
                    // Send email notification based on approval status
                    if ($actionType === 'approve') {
                        $emailSent = pa_send_appointment_approval_email($appointment);
                        if ($emailSent) {
                            $successText = 'Appointment approved successfully. Approval email has been sent to the patient.';
                        } else {
                            $successText = 'Appointment approved successfully, but approval email could not be sent.';
                        }
                    } else {
                        $emailSent = pa_send_appointment_rejection_email($appointment);
                        if ($emailSent) {
                            $successText = 'Appointment rejected successfully. Rejection email has been sent to the patient.';
                        } else {
                            $successText = 'Appointment rejected successfully, but rejection email could not be sent.';
                        }
                    }

                    // Debug: Log email sending result
                    error_log("Appointment {$actionType} result - Email sent: " . ($emailSent ? 'YES' : 'NO') . " - Patient Email: " . ($appointment['email'] ?? 'NO EMAIL'));

                    pa_set_flash('success', $successText, 'pending-appointments');
                    pa_redirect_same_page('pending-appointments');
                }

                $errorMessage = 'Unable to update appointment status.';
            }
        }
    }

    pa_set_flash('error', $errorMessage, 'pending-appointments');
    pa_redirect_same_page('pending-appointments');
}

/*
|--------------------------------------------------------------------------
| Fetch Pending Appointments
|--------------------------------------------------------------------------
*/
if ($errorMessage === '') {
    if ($hasDatabaseConnection && pa_table_exists($conn, 'appointments')) {
        $appointments = pa_fetch_pending_appointments($conn, $searchTerm);
    } elseif (!$hasDatabaseConnection) {
        $errorMessage = 'Database connection failed. Please check db.php file.';
    } else {
        $errorMessage = 'Appointments table is not available in the database.';
    }
}

$shouldAutoScrollOnLoad = $successMessage !== '' || $errorMessage !== '';
?>

<?php if (defined('AM_PROCESS_ONLY') && AM_PROCESS_ONLY): ?>
<?php return; ?>
<?php endif; ?>

<?php if (!$isEmbeddedView): ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pending Appointments</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars($pendingAppointmentsCssHref, ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars($fontAwesomeHref, ENT_QUOTES, 'UTF-8'); ?>">
    <style>
        .appointment-module-page {
            padding: 20px;
            background: #f7f8fc;
            min-height: 100vh;
        }

        .appointment-module-container {
            max-width: 1400px;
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
            min-width: 170px;
            text-align: center;
            background: #fff7ed;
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
            margin-bottom: 20px;
        }

        .alert-danger {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .alert-success {
            background: #ecfdf5;
            color: #166534;
            border: 1px solid #bbf7d0;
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
            transition: all .2s ease;
        }

        .btn:hover {
            transform: translateY(-1px);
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

        .btn-success {
            background: #16a34a;
            color: #fff;
        }

        .btn-danger {
            background: #dc2626;
            color: #fff;
        }

        .table-responsive {
            overflow-x: auto;
        }

        .appointments-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 700px;
        }

        .appointments-table th,
        .appointments-table td {
            padding: 14px 12px;
            border-bottom: 1px solid #e5e7eb;
            text-align: left;
            vertical-align: middle;
            white-space: nowrap;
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
            flex-wrap: wrap;
        }

        .action-btn {
            width: 42px;
            height: 42px;
            justify-content: center;
            padding: 0;
            border-radius: 12px;
        }

        .action-form {
            margin: 0;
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

            .appointments-table {
                min-width: 100%;
            }
        }
    </style>
</head>
<body>
<?php endif; ?>

<div
    class="appointment-module-page"
    data-pending-appointments-module
    data-auto-scroll-on-load="<?php echo $shouldAutoScrollOnLoad ? 'true' : 'false'; ?>"
>
    <div class="appointment-module-container">
        <div class="page-header">
            <div>
                <p class="kicker">Appointment Management</p>
                <h1>Pending Appointments</h1>
                <p class="subtext">Table me sirf important fields show hongi. Eye icon par click karne par niche full details show hongi.</p>
            </div>
            <div class="record-count">
                <span>Pending Records</span>
                <strong><?php echo count($appointments); ?></strong>
            </div>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger" data-pending-feedback>
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($successMessage !== ''): ?>
            <div class="alert alert-success" data-pending-feedback>
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endif; ?>

        <div class="toolbar-card">
            <form method="POST" action="<?php echo htmlspecialchars($moduleActionUrl, ENT_QUOTES, 'UTF-8'); ?>" class="search-form" autocomplete="off">
                <input type="hidden" name="requested_section" value="appointments">
                <input type="hidden" name="requested_appointment_feature" value="pending-appointments">

                <?php if ($adminCsrfToken !== ''): ?>
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                <?php endif; ?>

                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="search"
                        placeholder="Search pending appointments by token, name, phone, department"
                        value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>"
                    >
                </div>

                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary" name="panel_action" value="appointment_pending_search">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>

                    <button type="submit" class="btn btn-light" name="panel_action" value="appointment_pending_search_reset">
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </button>
                </div>
            </form>
        </div>

        <div class="table-card" data-pending-results-card>
            <div class="table-header">
                <h2>Pending Appointment Records</h2>
                <p>Sirf Token ID, Name, Phone, Department, Status aur Action table me dikh rahe hain. Eye icon par full detail niche open hogi.</p>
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
                                    $appointmentId = (int) ($appointment['id'] ?? 0);
                                    $appointmentKey = $appointmentToken !== '' ? $appointmentToken : (string) $appointmentId;

                                    $statusValue = (string) ($appointment['status'] ?? 'pending');
                                    $statusLabel = ucfirst(pa_display_value($statusValue, 'pending'));
                                    $statusClass = pa_status_class($statusValue);

                                    $nameDisplay = pa_display_value($appointment['name'] ?? '');
                                    $patientIdDisplay = pa_display_value($appointment['patient_id'] ?? '');
                                    $emailDisplay = pa_display_value($appointment['email'] ?? '');
                                    $phoneDisplay = pa_display_value($appointment['phone'] ?? '');
                                    $departmentDisplay = pa_display_value($appointment['department'] ?? '');
                                    $doctorDisplay = pa_display_value($appointment['doctor'] ?? '');
                                    $dateDisplay = pa_format_date((string) ($appointment['date'] ?? null));
                                    $timeDisplay = pa_format_time((string) ($appointment['time'] ?? null));
                                    $visitTypeDisplay = pa_display_value($appointment['visit_type'] ?? '');
                                    $symptomsDisplay = pa_display_value($appointment['symptoms'] ?? '', 'No symptoms provided');
                                    $notesDisplay = pa_display_value($appointment['notes'] ?? '', 'No notes added');
                                    $documentTypeDisplay = pa_display_value($appointment['document_type'] ?? '', 'No document type');
                                    $documentNameDisplay = pa_display_value($appointment['document_name'] ?? '', 'No document name');
                                    $documentIdDisplay = pa_display_value($appointment['document_id'] ?? '', 'No document ID');
                                    $documentPathDisplay = pa_display_value($appointment['document_path'] ?? '', 'No uploaded file');
                                    $createdAtDisplay = pa_format_datetime((string) ($appointment['created_at'] ?? ''), 'N/A');
                                    $updatedAtDisplay = pa_format_datetime((string) ($appointment['updated_at'] ?? ''), 'N/A');

                                    $previewPayload = [
                                        'appointmentKey'   => $appointmentKey,
                                        'appointmentToken' => $appointmentToken !== '' ? $appointmentToken : 'N/A',
                                        'appointmentId'    => $appointmentId > 0 ? (string) $appointmentId : 'N/A',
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
                                        'createdAt'        => $createdAtDisplay,
                                        'updatedAt'        => $updatedAtDisplay,
                                        'symptoms'         => $symptomsDisplay,
                                        'notes'            => $notesDisplay,
                                        'summaryText'      => 'Selected: ' . $nameDisplay . ' | Token: ' . ($appointmentToken !== '' ? $appointmentToken : 'N/A'),
                                    ];
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($appointmentToken !== '' ? $appointmentToken : 'N/A', ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($nameDisplay, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($phoneDisplay, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($departmentDisplay, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <span class="status-badge <?php echo htmlspecialchars($statusClass, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="action-group">
                                            <button
                                                type="button"
                                                class="btn btn-info action-btn js-preview-btn"
                                                title="View Details"
                                                aria-label="View Details"
                                                aria-expanded="false"
                                                data-appointment-payload="<?php echo htmlspecialchars(pa_json_attribute($previewPayload), ENT_QUOTES, 'UTF-8'); ?>"
                                            >
                                                <i class="fa-solid fa-eye"></i>
                                            </button>

                                            <form method="POST" action="<?php echo htmlspecialchars($moduleActionUrl, ENT_QUOTES, 'UTF-8'); ?>" class="action-form" onsubmit="return confirm('Are you sure you want to approve this appointment?');">
                                                <input type="hidden" name="panel_action" value="appointment_pending_status">
                                                <input type="hidden" name="appointment_action" value="approve">
                                                <input type="hidden" name="appointment_id" value="<?php echo (int) $appointmentId; ?>">
                                                <input type="hidden" name="requested_section" value="appointments">
                                                <input type="hidden" name="requested_appointment_feature" value="pending-appointments">
                                                <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>">

                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php endif; ?>

                                                <button type="submit" class="btn btn-success action-btn" title="Approve" aria-label="Approve">
                                                    <i class="fa-solid fa-check"></i>
                                                </button>
                                            </form>

                                            <form method="POST" action="<?php echo htmlspecialchars($moduleActionUrl, ENT_QUOTES, 'UTF-8'); ?>" class="action-form" onsubmit="return confirm('Are you sure you want to reject this appointment?');">
                                                <input type="hidden" name="panel_action" value="appointment_pending_status">
                                                <input type="hidden" name="appointment_action" value="reject">
                                                <input type="hidden" name="appointment_id" value="<?php echo (int) $appointmentId; ?>">
                                                <input type="hidden" name="requested_section" value="appointments">
                                                <input type="hidden" name="requested_appointment_feature" value="pending-appointments">
                                                <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm, ENT_QUOTES, 'UTF-8'); ?>">

                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($adminCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php endif; ?>

                                                <button type="submit" class="btn btn-danger action-btn" title="Reject" aria-label="Reject">
                                                    <i class="fa-solid fa-xmark"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-calendar-xmark"></i>
                                        <p>No pending appointment records found.</p>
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
                    <p>Eye icon par click kiya hua record yahan full details me show hoga.</p>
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
    const pendingModule = document.querySelector('[data-pending-appointments-module]');
    if (!pendingModule) {
        return;
    }

    const previewCard = pendingModule.querySelector('#appointmentPreviewCard');
    const previewStatusBadge = pendingModule.querySelector('#previewStatusBadge');
    const previewSummary = pendingModule.querySelector('#previewSummary');
    const closeBtn = pendingModule.querySelector('#previewCloseBtn');
    const previewButtons = pendingModule.querySelectorAll('.js-preview-btn');
    const previewFields = pendingModule.querySelectorAll('[data-preview-field]');

    function scrollToPendingTarget(element) {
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
        const field = pendingModule.querySelector('[data-preview-field="' + key + '"]');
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

            scrollToPendingTarget(previewCard);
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

    const runAutoScroll = function () {
        if (pendingModule.dataset.autoScrollOnLoad !== 'true') {
            return;
        }

        window.setTimeout(function () {
            const scrollTarget = pendingModule.querySelector('[data-pending-feedback]') || pendingModule.querySelector('[data-pending-results-card]') || pendingModule;
            scrollToPendingTarget(scrollTarget);
        }, 180);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', runAutoScroll, { once: true });
    } else {
        runAutoScroll();
    }
})();
</script>

<?php if (!$isEmbeddedView): ?>
</body>
</html>
<?php endif; ?>
