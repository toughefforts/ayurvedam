<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isEmbeddedView = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
$pendingPatientsCssHref = '';
$pendingPatientsJsHref = '';
$fontAwesomeHref = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css';

if (function_exists('admin_url')) {
    $pendingPatientsCssHref = admin_url('/assets/css/admin/patient_management.css');
    $pendingPatientsJsHref = admin_url('/assets/js/admin/patient_management.js');
} else {
    $pendingPatientsCssHref = $isEmbeddedView
        ? 'assets/css/admin/patient_management.css'
        : '../assets/css/admin/patient_management.css';
    $pendingPatientsJsHref = $isEmbeddedView
        ? 'assets/js/admin/patient_management.js'
        : '../assets/js/admin/patient_management.js';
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
if (!function_exists('pm_escape')) {
    function pm_escape(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('pm_clean_string')) {
    function pm_clean_string(?string $value): string
    {
        return trim((string) $value);
    }
}

if (!function_exists('pm_flash_storage_key')) {
    function pm_flash_storage_key(string $scope = 'default'): string
    {
        $scope = strtolower(trim($scope));

        if ($scope === '' || $scope === 'default') {
            return 'pm_flash';
        }

        $scope = preg_replace('/[^a-z0-9_-]+/', '_', $scope) ?? 'default';
        $scope = trim($scope, '_');

        return $scope === '' ? 'pm_flash' : 'pm_flash_' . $scope;
    }
}

if (!function_exists('pm_set_flash')) {
    function pm_set_flash(string $type, string $message, string $scope = 'default'): void
    {
        $_SESSION[pm_flash_storage_key($scope)] = [
            'type' => $type,
            'message' => $message,
        ];
    }
}

if (!function_exists('pm_get_flash')) {
    function pm_get_flash(string $scope = 'default'): array
    {
        $sessionKey = pm_flash_storage_key($scope);
        $flash = $_SESSION[$sessionKey] ?? [];
        unset($_SESSION[$sessionKey]);

        return is_array($flash) ? $flash : [];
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

if (!function_exists('pm_redirect_pending_page')) {
    function pm_redirect_pending_page(string $selectedPatientId = ''): void
    {
        $_SESSION['admin_panel_initial_section'] = 'patients';
        $_SESSION['admin_panel_initial_feature'] = 'pending-patients';

        if ($selectedPatientId !== '') {
            $_SESSION['pm_pending_selected_patient'] = $selectedPatientId;
        } else {
            unset($_SESSION['pm_pending_selected_patient']);
        }

        $target = trim((string) ($GLOBALS['panelUrl'] ?? ''));
        if ($target === '' && function_exists('admin_url')) {
            $target = admin_url('/admin_panel');
        }

        if ($target === '') {
            $target = $_SERVER['PHP_SELF'] ?? basename(__FILE__);
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Location: ' . $target);
        exit;
    }
}

if (!function_exists('pm_pending_panel_target')) {
    function pm_pending_panel_target(): string
    {
        $isEmbedded = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__;
        if (!$isEmbedded) {
            return $_SERVER['PHP_SELF'] ?? basename(__FILE__);
        }

        $target = trim((string) ($GLOBALS['panelUrl'] ?? ''));
        if ($target !== '') {
            return $target;
        }

        if (function_exists('admin_url')) {
            return admin_url('/admin_panel');
        }

        return $_SERVER['PHP_SELF'] ?? basename(__FILE__);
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
            mysqli_free_result($result);
        } elseif ($result) {
            mysqli_free_result($result);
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

        return $map[$field] ?? ucwords(str_replace('_', ' ', $field));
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

if (!function_exists('pm_pending_fetch_patients')) {
    function pm_pending_fetch_patients(mysqli $conn, string $search = ''): array
    {
        $columns = pm_get_table_columns($conn, 'patients');
        if (empty($columns)) {
            return [];
        }

        $statusColumn = pm_get_patient_status_column($conn);
        if ($statusColumn === '') {
            return [];
        }

        $selectColumns = [
            'id',
            'patient_id',
            'ayur_id',
            'name',
            'gender',
            'phone',
            'email',
            'approval_status',
            'status',
            'is_approved',
            'created_at',
        ];

        $finalSelect = [];
        foreach ($selectColumns as $column) {
            if (in_array($column, $columns, true)) {
                $finalSelect[] = "`{$column}`";
            }
        }

        if (empty($finalSelect)) {
            $finalSelect[] = '*';
        }

        $sql = "SELECT " . implode(', ', $finalSelect) . " FROM `patients`";
        $params = [];
        $types = '';

        if ($statusColumn === 'is_approved') {
            $whereParts = ["`is_approved` = 0"];
        } else {
            $whereParts = ["LOWER(`{$statusColumn}`) = 'pending'"];
        }

        if ($search !== '') {
            $searchParts = [];
            foreach (['ayur_id', 'name', 'phone', 'email'] as $col) {
                if (in_array($col, $columns, true)) {
                    $searchParts[] = "`{$col}` LIKE ?";
                    $params[] = '%' . $search . '%';
                    $types .= 's';
                }
            }

            if (!empty($searchParts)) {
                $whereParts[] = '(' . implode(' OR ', $searchParts) . ')';
            }
        }

        $sql .= ' WHERE ' . implode(' AND ', $whereParts);

        if (in_array('created_at', $columns, true)) {
            $sql .= " ORDER BY `created_at` DESC";
        } elseif (in_array('id', $columns, true)) {
            $sql .= " ORDER BY `id` DESC";
        } elseif (in_array('patient_id', $columns, true)) {
            $sql .= " ORDER BY `patient_id` DESC";
        } else {
            $sql .= " ORDER BY 1 DESC";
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

        $patients = [];
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $patients[] = $row;
            }
            mysqli_free_result($result);
        }

        mysqli_stmt_close($stmt);
        return $patients;
    }
}

if (!function_exists('pm_send_approval_email')) {
    function pm_send_approval_email(array $patient): bool
    {
        // Load mailer functions if not already loaded
        if (!function_exists('send_ayurvedam_mail')) {
            require_once __DIR__ . '/../includes/mailer.php';
        }

        $patientName = trim((string) ($patient['name'] ?? 'Patient'));
        $patientEmail = trim((string) ($patient['email'] ?? ''));
        $ayurId = trim((string) ($patient['ayur_id'] ?? ''));
        $patientPhone = trim((string) ($patient['phone'] ?? ''));

        if ($patientEmail === '') {
            return false; // No email address available
        }

        // Get credentials from environment for demonstration
        // Note: In production, you should NOT send passwords via email
        $demoPassword = AyurVedamEnv::get('PATIENT_DEMO_PASSWORD', 'YourRegistrationPassword');
        $loginId = AyurVedamEnv::get('PATIENT_DEMO_ID', $ayurId);

        // Generate login URL - ensure proper absolute URL
        $baseUrl = AyurVedamEnv::get('APP_URL', '');
        if ($baseUrl === '') {
            // Fallback to constructing URL from current request
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $basePath = rtrim(dirname(dirname($_SERVER['PHP_SELF'] ?? '/')), '/');
            $baseUrl = $protocol . '://' . $host . $basePath;
        }
        
        $loginUrl = $baseUrl . '/login';
        
        // Debug: Log the generated URL (you can remove this in production)
        error_log("Generated login URL: " . $loginUrl);
        
        // Create email subject
        $subject = "Your AyurVedam Registration Has Been Approved!";
        
        // Create HTML email body
        $htmlBody = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>AyurVedam - Registration Approved</title>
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
                .credentials-box {
                    background: #fff3cd;
                    padding: 20px;
                    border-radius: 8px;
                    margin: 20px 0;
                    border-left: 4px solid #ffc107;
                    border: 2px dashed #ffc107;
                }
                .credentials-box h3 {
                    color: #856404;
                    margin-top: 0;
                }
                .credential-item {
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
                .warning {
                    background: #f8d7da;
                    color: #721c24;
                    padding: 10px;
                    border-radius: 5px;
                    margin: 15px 0;
                    border: 1px solid #f5c6cb;
                }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="header">
                    <h1>🌿 AyurVedam</h1>
                    <h2>Registration Approved!</h2>
                </div>
                
                <div class="content">
                    <p>Dear <strong>' . htmlspecialchars($patientName) . '</strong>,</p>
                    
                    <p>We are pleased to inform you that your registration with AyurVedam has been <strong style="color: #047857;">successfully approved</strong>!</p>
                    
                    <div class="info-box">
                        <h3>Your Personal Details:</h3>
                        <p><strong>Ayur ID:</strong> ' . htmlspecialchars($ayurId) . '</p>
                        <p><strong>Email:</strong> ' . htmlspecialchars($patientEmail) . '</p>
                        <p><strong>Phone:</strong> ' . htmlspecialchars($patientPhone) . '</p>
                    </div>
                    
                    <div class="credentials-box">
                        <h3>🔐 Your Login Credentials:</h3>
                        <div class="credential-item">
                            <strong>Login ID:</strong> ' . htmlspecialchars($loginId) . '
                        </div>
                        <div class="credential-item">
                            <strong>Password:</strong> ' . htmlspecialchars($demoPassword) . '
                        </div>
                        <div class="warning">
                            <strong>⚠️ Security Notice:</strong> Please keep these credentials safe and change your password after first login.
                        </div>
                    </div>
                    
                    <p>You can now login to your patient dashboard using the credentials above.</p>
                    
                    <p style="text-align: center;">
                        <a href="' . htmlspecialchars($loginUrl) . '" class="login-btn">Login to Your Account</a>
                    </p>
                    
                    <p>If you have any questions or need assistance, please don\'t hesitate to contact our support team.</p>
                    
                    <p>Welcome to AyurVedam! We look forward to serving you.</p>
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

We are pleased to inform you that your registration with AyurVedam has been successfully approved!

Your Personal Details:
Ayur ID: {$ayurId}
Email: {$patientEmail}
Phone: {$patientPhone}

🔐 Your Login Credentials:
Login ID: {$loginId}
Password: {$demoPassword}

⚠️ Security Notice: Please keep these credentials safe and change your password after first login.

You can now login to your patient dashboard using the credentials above.

Login URL: {$loginUrl}

If you have any questions or need assistance, please don't hesitate to contact our support team.

Welcome to AyurVedam! We look forward to serving you.

© 2024 AyurVedam. All rights reserved.
This is an automated message. Please do not reply to this email.";

        // Send the email
        return send_ayurvedam_mail($patientEmail, $patientName, $subject, $htmlBody, $plainBody);
    }
}

if (!function_exists('pm_send_rejection_email')) {
    function pm_send_rejection_email(array $patient): bool
    {
        // Load mailer functions if not already loaded
        if (!function_exists('send_ayurvedam_mail')) {
            require_once __DIR__ . '/../includes/mailer.php';
        }

        $patientName = trim((string) ($patient['name'] ?? 'Patient'));
        $patientEmail = trim((string) ($patient['email'] ?? ''));
        $ayurId = trim((string) ($patient['ayur_id'] ?? ''));

        if ($patientEmail === '') {
            return false; // No email address available
        }

        // Generate login URL - ensure proper absolute URL
        $baseUrl = AyurVedamEnv::get('APP_URL', '');
        if ($baseUrl === '') {
            // Fallback to constructing URL from current request
            $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $basePath = rtrim(dirname(dirname($_SERVER['PHP_SELF'] ?? '/')), '/');
            $baseUrl = $protocol . '://' . $host . $basePath;
        }
        
        $loginUrl = $baseUrl . '/login';

        // Create email subject
        $subject = "Update on Your AyurVedam Registration";
        
        // Create HTML email body
        $htmlBody = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>AyurVedam - Registration Update</title>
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
                    <h2>Registration Update</h2>
                </div>
                
                <div class="content">
                    <p>Dear <strong>' . htmlspecialchars($patientName) . '</strong>,</p>
                    
                    <p>We regret to inform you that your registration with AyurVedam could not be approved at this time.</p>
                    
                    <div class="info-box">
                        <h3>Registration Details:</h3>
                        <p><strong>Ayur ID:</strong> ' . htmlspecialchars($ayurId) . '</p>
                        <p><strong>Email:</strong> ' . htmlspecialchars($patientEmail) . '</p>
                    </div>
                    
                    <p>This could be due to incomplete information or verification issues. If you believe this is an error, or if you would like to submit a new registration, please contact our support team for assistance.</p>
                    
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

We regret to inform you that your registration with AyurVedam could not be approved at this time.

Registration Details:
Ayur ID: {$ayurId}
Email: {$patientEmail}

This could be due to incomplete information or verification issues. If you believe this is an error, or if you would like to submit a new registration, please contact our support team for assistance.

Visit our website: {$loginUrl}

We appreciate your interest in AyurVedam and hope to serve you in the future.

© 2024 AyurVedam. All rights reserved.
This is an automated message. Please do not reply to this email.";

        // Send the email
        return send_ayurvedam_mail($patientEmail, $patientName, $subject, $htmlBody, $plainBody);
    }
}

if (!function_exists('pm_pending_update_status')) {
    function pm_pending_update_status(mysqli $conn, string $primaryKeyColumn, mixed $primaryKeyValue, string $newStatus): bool
    {
        $setParts = [];
        $types = '';
        $values = [];

        if (pm_column_exists($conn, 'patients', 'approval_status')) {
            $setParts[] = "`approval_status` = ?";
            $types .= 's';
            $values[] = $newStatus;
        }

        if (pm_column_exists($conn, 'patients', 'status')) {
            $setParts[] = "`status` = ?";
            $types .= 's';
            $values[] = $newStatus;
        }

        if (pm_column_exists($conn, 'patients', 'is_approved')) {
            $setParts[] = "`is_approved` = ?";
            $types .= 'i';
            $values[] = $newStatus === 'approved' ? 1 : 0;
        }

        if (pm_column_exists($conn, 'patients', 'updated_at')) {
            $setParts[] = "`updated_at` = NOW()";
        }

        if (empty($setParts)) {
            return false;
        }

        $safePrimary = str_replace('`', '``', $primaryKeyColumn);
        $sql = "UPDATE `patients` SET " . implode(', ', $setParts) . " WHERE `{$safePrimary}` = ? LIMIT 1";

        if (is_int($primaryKeyValue) || ctype_digit((string) $primaryKeyValue)) {
            $types .= 'i';
            $values[] = (int) $primaryKeyValue;
        } else {
            $types .= 's';
            $values[] = (string) $primaryKeyValue;
        }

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
| Page Data
|--------------------------------------------------------------------------
*/
$successMessage = '';
$errorMessage = '';
$searchTerm = pm_clean_string($_GET['search'] ?? '');
$adminCsrfToken = trim((string) ($GLOBALS['csrfToken'] ?? ($_SESSION['admin_csrf'] ?? '')));
$panelTarget = pm_pending_panel_target();

$flash = pm_get_flash('pending-patient');
if (!empty($flash)) {
    if (($flash['type'] ?? '') === 'success') {
        $successMessage = (string) ($flash['message'] ?? '');
    } elseif (($flash['type'] ?? '') === 'error') {
        $errorMessage = (string) ($flash['message'] ?? '');
    }
}

$hasDatabaseConnection = isset($conn) && $conn instanceof mysqli;
$patientTableExists = $hasDatabaseConnection && pm_table_exists($conn, 'patients');
$primaryKeyColumn = $patientTableExists ? pm_get_patient_primary_key($conn) : 'id';

$selectedViewId = pm_clean_string($_POST['view_id'] ?? ($_GET['view_id'] ?? ($_SESSION['pm_pending_selected_patient'] ?? '')));
if (isset($_SESSION['pm_pending_selected_patient'])) {
    unset($_SESSION['pm_pending_selected_patient']);
}

$selectedPatient = null;

/*
|--------------------------------------------------------------------------
| Handle Actions
|--------------------------------------------------------------------------
*/
$isPost = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
$panelAction = pm_clean_string($_POST['panel_action'] ?? '');

if ($isPost && $patientTableExists) {
    $patientId = pm_clean_string($_POST['patient_id'] ?? '');

    if ($panelAction === 'pending_patient_approve' || $panelAction === 'pending_patient_reject') {
        if ($patientId === '') {
            pm_set_flash('error', 'Patient not selected.', 'pending-patient');
            pm_redirect_pending_page();
        }

        $patient = pm_find_patient_by_id($conn, $primaryKeyColumn, $patientId);
        if (!$patient) {
            pm_set_flash('error', 'Selected patient not found.', 'pending-patient');
            pm_redirect_pending_page();
        }

        $newStatus = $panelAction === 'pending_patient_approve' ? 'approved' : 'rejected';
        $updated = pm_pending_update_status($conn, $primaryKeyColumn, $patientId, $newStatus);

        if ($updated) {
            $patientName = trim((string) ($patient['name'] ?? 'Patient'));
            
            // Send email notification based on approval status
            if ($newStatus === 'approved') {
                $emailSent = pm_send_approval_email($patient);
                if ($emailSent) {
                    pm_set_flash(
                        'success',
                        "Patient {$patientName} has been approved successfully. Approval email has been sent to the patient.",
                        'pending-patient'
                    );
                } else {
                    pm_set_flash(
                        'success',
                        "Patient {$patientName} has been approved successfully, but approval email could not be sent.",
                        'pending-patient'
                    );
                }
            } else {
                $emailSent = pm_send_rejection_email($patient);
                if ($emailSent) {
                    pm_set_flash(
                        'success',
                        "Patient {$patientName} has been rejected successfully. Rejection email has been sent to the patient.",
                        'pending-patient'
                    );
                } else {
                    pm_set_flash(
                        'success',
                        "Patient {$patientName} has been rejected successfully, but rejection email could not be sent.",
                        'pending-patient'
                    );
                }
            }
        } else {
            pm_set_flash('error', 'Status could not be updated.', 'pending-patient');
        }

        pm_redirect_pending_page();
    }

    if ($panelAction === 'pending_patient_view') {
        pm_redirect_pending_page($patientId);
    }

    if ($panelAction === 'pending_patient_close_view') {
        pm_redirect_pending_page();
    }
}

if (!$hasDatabaseConnection) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Database connection failed. Please check db.php file.';
} elseif (!$patientTableExists) {
    $errorMessage = $errorMessage !== '' ? $errorMessage : 'Patients table is not available in the database.';
} elseif ($selectedViewId !== '') {
    $selectedPatient = pm_find_patient_by_id($conn, $primaryKeyColumn, $selectedViewId);
}

$pendingPatients = ($hasDatabaseConnection && $patientTableExists)
    ? pm_pending_fetch_patients($conn, $searchTerm)
    : [];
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
    <title>Pending Patients</title>
    <link rel="stylesheet" href="<?php echo pm_escape($pendingPatientsCssHref); ?>">
    <link rel="stylesheet" href="<?php echo pm_escape($fontAwesomeHref); ?>">
</head>
<body>
<?php endif; ?>

<div class="delete-patient-page">
    <div class="delete-patient-container">

        <div class="page-header">
            <div>
                <p class="kicker">Patient Management</p>
                <h1>Pending Patients</h1>
                <p class="subtext">Pending patients ko view karo, phir approve ya reject karo. Action column me view, check aur cross icons diye gaye hain.</p>
            </div>
            <div class="record-count">
                <span>Pending Records</span>
                <strong><?php echo count($pendingPatients); ?></strong>
            </div>
        </div>

        <?php if ($successMessage !== ''): ?>
            <div class="alert alert-success alert-panel">
                <i class="fa-solid fa-circle-check"></i>
                <span><?php echo pm_escape($successMessage); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-danger alert-panel">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span><?php echo pm_escape($errorMessage); ?></span>
            </div>
        <?php endif; ?>

        <div class="toolbar-card">
            <form method="GET" action="<?php echo pm_escape($_SERVER['PHP_SELF'] ?? ''); ?>" class="search-form" autocomplete="off">
                <div class="search-box">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input
                        type="text"
                        name="search"
                        placeholder="Search pending patients by Ayur ID, name, phone, email"
                        value="<?php echo pm_escape($searchTerm); ?>"
                    >
                </div>

                <div class="toolbar-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-filter"></i>
                        Search
                    </button>

                    <a href="<?php echo pm_escape($_SERVER['PHP_SELF'] ?? ''); ?>" class="btn btn-light">
                        <i class="fa-solid fa-rotate-right"></i>
                        Reset
                    </a>
                </div>
            </form>
        </div>

        <div class="table-card">
            <div class="table-header">
                <h2>Pending Patient Records</h2>
                <p>Eye icon se detail dekho, check icon se approve karo, aur cross icon se reject karo.</p>
            </div>

            <div class="table-responsive">
                <table class="patients-table">
                    <thead>
                        <tr>
                            <th><i class="fa-solid fa-id-card"></i>Ayur ID</th>
                            <th><i class="fa-solid fa-user"></i>Name</th>
                            <th><i class="fa-solid fa-venus-mars"></i>Gender</th>
                            <th><i class="fa-solid fa-phone"></i>Phone</th>
                            <th><i class="fa-solid fa-envelope"></i>Email</th>
                            <th><i class="fa-solid fa-hourglass-half"></i>Status</th>
                            <th><i class="fa-solid fa-bolt"></i>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($pendingPatients)): ?>
                            <?php foreach ($pendingPatients as $patient): ?>
                                <?php
                                    $patientId = (string) ($patient[$primaryKeyColumn] ?? '');
                                ?>
                                <tr>
                                    <td><?php echo pm_escape($patient['ayur_id'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['name'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['gender'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['phone'] ?? 'N/A'); ?></td>
                                    <td><?php echo pm_escape($patient['email'] ?? 'N/A'); ?></td>
                                    <td>
                                        <span class="status-badge status-pending">Pending</span>
                                    </td>
                                    <td>
                                        <div class="pending-action-group">
                                            <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="pending_patient_view">
                                                <input type="hidden" name="patient_id" value="<?php echo pm_escape($patientId); ?>">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button
                                                    type="submit"
                                                    class="action-btn is-view"
                                                    title="View Patient"
                                                    aria-label="View Patient"
                                                >
                                                    <i class="fa-solid fa-eye"></i>
                                                </button>
                                            </form>

                                            <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="pending_patient_approve">
                                                <input type="hidden" name="patient_id" value="<?php echo pm_escape($patientId); ?>">
                                                <input type="hidden" name="requested_section" value="patients">
                                                <input type="hidden" name="requested_patient_feature" value="pending-patients">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button
                                                    type="submit"
                                                    class="action-btn is-approve"
                                                    title="Approve Patient"
                                                    aria-label="Approve Patient"
                                                >
                                                    <i class="fa-solid fa-check"></i>
                                                </button>
                                            </form>

                                            <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="action-form">
                                                <input type="hidden" name="panel_action" value="pending_patient_reject">
                                                <input type="hidden" name="patient_id" value="<?php echo pm_escape($patientId); ?>">
                                                <input type="hidden" name="requested_section" value="patients">
                                                <input type="hidden" name="requested_patient_feature" value="pending-patients">
                                                <?php if ($adminCsrfToken !== ''): ?>
                                                    <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                                                <?php endif; ?>
                                                <button
                                                    type="submit"
                                                    class="action-btn is-reject"
                                                    title="Reject Patient"
                                                    aria-label="Reject Patient"
                                                >
                                                    <i class="fa-solid fa-xmark"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="empty-state">
                                    <div class="empty-wrap">
                                        <i class="fa-solid fa-user-clock"></i>
                                        <p>No pending patient records found.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($selectedPatient): ?>
            <div class="section-card" data-pending-selected-card>
                <div class="page-header" style="margin-bottom:22px; padding-bottom:18px;">
                    <div>
                        <p class="kicker">Pending Patient Preview</p>
                        <h2>Patient Details</h2>
                        <p class="subtext">Approve ya reject karne se pehle yahan full details dekh sakte ho.</p>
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

                        if ($field === 'approval_status' || $field === 'status'):
                    ?>
                            <div class="view-card">
                                <span class="view-label"><?php echo pm_escape(pm_human_label($field)); ?></span>
                                <div class="view-value">
                                    <span class="status-badge status-pending">Pending</span>
                                </div>
                            </div>
                    <?php
                            continue;
                        endif;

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
                    <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="inline-reset-form">
                        <input type="hidden" name="panel_action" value="pending_patient_close_view">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                        <?php endif; ?>
                        <button type="submit" class="btn btn-light">
                            <i class="fa-solid fa-list"></i>
                            Back
                        </button>
                    </form>

                    <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="inline-reset-form">
                        <input type="hidden" name="panel_action" value="pending_patient_approve">
                        <input type="hidden" name="patient_id" value="<?php echo pm_escape((string) ($selectedPatient[$primaryKeyColumn] ?? '')); ?>">
                        <input type="hidden" name="requested_section" value="patients">
                        <input type="hidden" name="requested_patient_feature" value="pending-patients">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                        <?php endif; ?>
                        <button
                            type="submit"
                            class="btn btn-primary btn-approve"
                        >
                            <i class="fa-solid fa-check"></i>
                            Approve
                        </button>
                    </form>

                    <form method="POST" action="<?php echo pm_escape($panelTarget); ?>" class="inline-reset-form">
                        <input type="hidden" name="panel_action" value="pending_patient_reject">
                        <input type="hidden" name="patient_id" value="<?php echo pm_escape((string) ($selectedPatient[$primaryKeyColumn] ?? '')); ?>">
                        <input type="hidden" name="requested_section" value="patients">
                        <input type="hidden" name="requested_patient_feature" value="pending-patients">
                        <?php if ($adminCsrfToken !== ''): ?>
                            <input type="hidden" name="csrf_token" value="<?php echo pm_escape($adminCsrfToken); ?>">
                        <?php endif; ?>
                        <button
                            type="submit"
                            class="btn btn-danger btn-reject"
                        >
                            <i class="fa-solid fa-xmark"></i>
                            Reject
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>

    </div>
</div>

<?php if (!$isEmbeddedView): ?>
<script src="<?php echo pm_escape($pendingPatientsJsHref); ?>" defer></script>
</body>
</html>
<?php endif; ?>

