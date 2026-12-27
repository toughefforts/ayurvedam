<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/env.php';

function admin_settings(): array
{
    static $settings = null;

    if ($settings !== null) {
        return $settings;
    }

    $settings = [
        'default_username' => AyurVedamEnv::get('ADMIN_USERNAME', ''),
        'default_name' => 'AyurVedam Administrator',
        'default_email' => AyurVedamEnv::get('ADMIN_EMAIL', ''),
        'default_password' => AyurVedamEnv::get('ADMIN_PASSWORD', ''),
        'alert_email' => AyurVedamEnv::get('ADMIN_ALERT_EMAIL', ''),
        'secondary_username' => AyurVedamEnv::get('ADMIN2_USERNAME', ''),
        'secondary_name' => 'System Admin',
        'secondary_email' => AyurVedamEnv::get('ADMIN2_EMAIL', ''),
        'secondary_password' => AyurVedamEnv::get('ADMIN2_PASSWORD', ''),
    ];

    return $settings;
}

function admin_app_root(): string
{
    static $appRoot = null;

    if ($appRoot !== null) {
        return $appRoot;
    }

    $documentRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
    $projectRoot = str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__));

    if ($documentRoot !== '' && $projectRoot !== '' && stripos($projectRoot, $documentRoot) === 0) {
        $relativePath = trim(substr($projectRoot, strlen($documentRoot)), '/');
        $appRoot = $relativePath === '' ? '' : '/' . $relativePath;
        return $appRoot;
    }

    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    if ($scriptName !== '') {
        $segments = array_values(array_filter(explode('/', trim($scriptName, '/'))));
        if (count($segments) > 1) {
            array_pop($segments);
            $appRoot = empty($segments) ? '' : '/' . implode('/', $segments);
            return $appRoot;
        }
    }

    $appRoot = '';
    return $appRoot;
}

function admin_url(string $path): string
{
    return admin_app_root() . $path;
}

function admin_table_exists(mysqli $conn, string $tableName): bool
{
    static $cache = [];

    $cacheKey = strtolower(trim($tableName));
    if ($cacheKey === '') {
        return false;
    }

    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    $safe = mysqli_real_escape_string($conn, $tableName);
    $result = mysqli_query($conn, "SHOW TABLES LIKE '{$safe}'");
    if (!$result) {
        return false;
    }

    $exists = mysqli_num_rows($result) > 0;
    mysqli_free_result($result);
    $cache[$cacheKey] = $exists;

    return $exists;
}

function admin_columns(mysqli $conn, string $tableName): array
{
    static $cache = [];

    $cacheKey = strtolower(trim($tableName));
    if ($cacheKey === '') {
        return [];
    }

    if (array_key_exists($cacheKey, $cache)) {
        return $cache[$cacheKey];
    }

    if (!admin_table_exists($conn, $tableName)) {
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
    $cache[$cacheKey] = $columns;

    return $columns;
}

function admin_schema_session_key(string $scope): string
{
    $normalizedScope = preg_replace('/[^a-z0-9_]+/i', '_', trim($scope)) ?? 'default';
    $normalizedScope = trim($normalizedScope, '_');

    return 'admin_schema_checked_' . ($normalizedScope !== '' ? strtolower($normalizedScope) : 'default');
}

function admin_schema_is_recent(string $scope, int $ttlSeconds = 900): bool
{
    $lastCheckedAt = (int) ($_SESSION[admin_schema_session_key($scope)] ?? 0);

    return $lastCheckedAt > 0 && (time() - $lastCheckedAt) < $ttlSeconds;
}

function admin_schema_mark_checked(string $scope): void
{
    $_SESSION[admin_schema_session_key($scope)] = time();
}

function admin_ensure_login_logs_schema(mysqli $conn): void
{
    $sql = "CREATE TABLE IF NOT EXISTS `login_logs` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_type` VARCHAR(30) NOT NULL,
        `user_id` INT UNSIGNED NULL,
        `username` VARCHAR(120) NOT NULL,
        `ip_address` VARCHAR(60) NOT NULL,
        `status` VARCHAR(30) NOT NULL,
        `note` TEXT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `idx_login_logs_user_type` (`user_type`),
        KEY `idx_login_logs_status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    mysqli_query($conn, $sql);
}

function admin_ensure_appointment_schema(mysqli $conn): void
{
    $sql = "CREATE TABLE IF NOT EXISTS `appointments` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `appointment_token` VARCHAR(40) NOT NULL,
        `patient_id` VARCHAR(100) DEFAULT NULL,
        `name` VARCHAR(150) NOT NULL,
        `email` VARCHAR(150) NOT NULL,
        `phone` VARCHAR(30) NOT NULL,
        `department` VARCHAR(120) NOT NULL,
        `doctor` VARCHAR(150) NOT NULL,
        `date` DATE NOT NULL,
        `time` TIME NOT NULL,
        `visit_type` VARCHAR(60) NOT NULL DEFAULT 'OPD',
        `symptoms` TEXT DEFAULT NULL,
        `notes` TEXT DEFAULT NULL,
        `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_appointment_token` (`appointment_token`),
        KEY `idx_appointments_date` (`date`),
        KEY `idx_appointments_status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    mysqli_query($conn, $sql);

    $columnStatements = [
        'patient_id' => "ALTER TABLE `appointments` ADD COLUMN `patient_id` VARCHAR(100) DEFAULT NULL AFTER `appointment_token`",
        'updated_at' => "ALTER TABLE `appointments` ADD COLUMN `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`",
        'document_path' => "ALTER TABLE `appointments` ADD COLUMN `document_path` VARCHAR(255) DEFAULT NULL AFTER `updated_at`",
        'document_type' => "ALTER TABLE `appointments` ADD COLUMN `document_type` VARCHAR(100) DEFAULT NULL AFTER `document_path`",
        'document_name' => "ALTER TABLE `appointments` ADD COLUMN `document_name` VARCHAR(150) DEFAULT NULL AFTER `document_type`",
        'document_id' => "ALTER TABLE `appointments` ADD COLUMN `document_id` VARCHAR(100) DEFAULT NULL AFTER `document_name`",
    ];

    $existingColumns = array_flip(admin_columns($conn, 'appointments'));
    foreach ($columnStatements as $column => $statement) {
        if (!isset($existingColumns[$column])) {
            mysqli_query($conn, $statement);
        }
    }
}

function admin_ensure_schema(mysqli $conn): void
{
    if (admin_schema_is_recent('full')) {
        return;
    }

    admin_ensure_auth_schema($conn);
    admin_ensure_appointment_schema($conn);
    admin_schema_mark_checked('full');
}

function admin_ensure_auth_schema(mysqli $conn): void
{
    if (admin_schema_is_recent('auth')) {
        return;
    }

    admin_ensure_login_logs_schema($conn);

    $sql = "CREATE TABLE IF NOT EXISTS `admin_users` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `username` VARCHAR(80) NOT NULL,
        `name` VARCHAR(120) NOT NULL,
        `email` VARCHAR(150) NOT NULL,
        `password` VARCHAR(255) NOT NULL,
        `role` VARCHAR(40) NOT NULL DEFAULT 'super_admin',
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `last_login_at` DATETIME DEFAULT NULL,
        `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_admin_username` (`username`),
        UNIQUE KEY `uniq_admin_email` (`email`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    mysqli_query($conn, $sql);

    $settings = admin_settings();
    
    // Handle primary admin user
    $username = trim((string) ($settings['default_username'] ?? ''));
    $name = trim((string) ($settings['default_name'] ?? 'Website Administrator'));
    $email = trim((string) ($settings['default_email'] ?? ''));
    $password = (string) ($settings['default_password'] ?? '');

    if ($username !== '' && $email !== '' && $password !== '') {
        admin_ensure_user($conn, $username, $name, $email, $password);
    }

    // Handle secondary admin user
    $username2 = trim((string) ($settings['secondary_username'] ?? ''));
    $name2 = trim((string) ($settings['secondary_name'] ?? 'System Administrator'));
    $email2 = trim((string) ($settings['secondary_email'] ?? ''));
    $password2 = (string) ($settings['secondary_password'] ?? '');

    if ($username2 !== '' && $email2 !== '' && $password2 !== '') {
        admin_ensure_user($conn, $username2, $name2, $email2, $password2);
    }

    admin_schema_mark_checked('auth');
}

function admin_ensure_user(mysqli $conn, string $username, string $name, string $email, string $password): void
{
    $stmt = mysqli_prepare($conn, "SELECT id, username, name, email, password, role, is_active FROM admin_users WHERE LOWER(username) = LOWER(TRIM(?)) OR email = ? LIMIT 1");
    if (!$stmt) {
        return;
    }

    mysqli_stmt_bind_param($stmt, 'ss', $username, $email);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $existingUser = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if ($existingUser) {
        $userId = (int) $existingUser['id'];
        $currentUsername = trim((string) ($existingUser['username'] ?? ''));
        $currentName = trim((string) ($existingUser['name'] ?? ''));
        $currentEmail = trim((string) ($existingUser['email'] ?? ''));
        $currentPasswordHash = (string) ($existingUser['password'] ?? '');
        $currentRole = trim((string) ($existingUser['role'] ?? ''));
        $currentIsActive = (int) ($existingUser['is_active'] ?? 0);
        $requiresPasswordRefresh = $currentPasswordHash === '' || !password_verify($password, $currentPasswordHash);
        $requiresProfileRefresh = strcasecmp($currentUsername, $username) !== 0
            || strcmp($currentName, $name) !== 0
            || strcasecmp($currentEmail, $email) !== 0
            || strcasecmp($currentRole, 'super_admin') !== 0
            || $currentIsActive !== 1;

        if (!$requiresPasswordRefresh && !$requiresProfileRefresh) {
            return;
        }

        if ($requiresPasswordRefresh) {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $update = mysqli_prepare($conn, "UPDATE admin_users SET username = ?, name = ?, email = ?, password = ?, role = 'super_admin', is_active = 1 WHERE id = ? LIMIT 1");
            if ($update) {
                mysqli_stmt_bind_param($update, 'ssssi', $username, $name, $email, $passwordHash, $userId);
                mysqli_stmt_execute($update);
                mysqli_stmt_close($update);
            }

            return;
        }

        $update = mysqli_prepare($conn, "UPDATE admin_users SET username = ?, name = ?, email = ?, role = 'super_admin', is_active = 1 WHERE id = ? LIMIT 1");
        if ($update) {
            mysqli_stmt_bind_param($update, 'sssi', $username, $name, $email, $userId);
            mysqli_stmt_execute($update);
            mysqli_stmt_close($update);
        }
        return;
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $insert = mysqli_prepare($conn, "INSERT INTO admin_users (username, name, email, password, role, is_active) VALUES (?, ?, ?, ?, 'super_admin', 1)");
    if ($insert) {
        mysqli_stmt_bind_param($insert, 'ssss', $username, $name, $email, $passwordHash);
        mysqli_stmt_execute($insert);
        mysqli_stmt_close($insert);
    }
}

function admin_client_ip(): string
{
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'] as $key) {
        $value = trim((string) ($_SERVER[$key] ?? ''));
        if ($value !== '') {
            return explode(',', $value)[0];
        }
    }

    return 'Unknown';
}

function admin_client_host(): string
{
    $host = trim((string) ($_SERVER['REMOTE_HOST'] ?? ''));
    if ($host !== '') {
        return $host;
    }

    $ip = admin_client_ip();
    if ($ip === 'Unknown' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
        return 'Unknown';
    }

    $resolved = @gethostbyaddr($ip);
    return $resolved && $resolved !== $ip ? $resolved : 'Unknown';
}

function admin_send_alert(string $subject, string $headline, string $body, string $recipientEmail): bool
{
    // Golden theme with proper email structure
    $html = '
        <div style="font-family:Poppins,Arial,sans-serif;background:#fef9f3;padding:24px;color:#2c1810;">
            <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:18px;padding:32px;border:1px solid #d3a15d;">
                <p style="margin:0 0 8px;color:#d3a15d;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;">AyurVedam Admin Security</p>
                <h2 style="margin:0 0 12px;font-size:28px;color:#2c1810;">' . htmlspecialchars($headline, ENT_QUOTES, 'UTF-8') . '</h2>
                <p style="margin:0;line-height:1.7;">' . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</p>
            </div>
        </div>';

    return send_ayurvedam_mail($recipientEmail, 'Admin Team', $subject, $html, $body);
}

function admin_alert_queue_key(): string
{
    return 'admin_pending_alerts';
}

function admin_queue_alert(string $subject, string $headline, string $body, string $recipientEmail): void
{
    $recipient = trim($recipientEmail);
    if ($recipient === '') {
        return;
    }

    $queue = $_SESSION[admin_alert_queue_key()] ?? [];
    if (!is_array($queue)) {
        $queue = [];
    }

    $queue[] = [
        'subject' => $subject,
        'headline' => $headline,
        'body' => $body,
        'recipient' => $recipient,
    ];

    $_SESSION[admin_alert_queue_key()] = $queue;
}

function admin_has_queued_alerts(): bool
{
    $queue = $_SESSION[admin_alert_queue_key()] ?? [];

    return is_array($queue) && !empty($queue);
}

function admin_dispatch_queued_alerts(int $limit = 5): int
{
    $queue = $_SESSION[admin_alert_queue_key()] ?? [];
    if (!is_array($queue) || !$queue) {
        return 0;
    }

    unset($_SESSION[admin_alert_queue_key()]);

    $sentCount = 0;
    foreach (array_slice($queue, 0, max(1, $limit)) as $alert) {
        $subject = trim((string) ($alert['subject'] ?? ''));
        $headline = trim((string) ($alert['headline'] ?? ''));
        $body = trim((string) ($alert['body'] ?? ''));
        $recipient = trim((string) ($alert['recipient'] ?? ''));

        if ($subject === '' || $headline === '' || $body === '' || $recipient === '') {
            continue;
        }

        if (admin_send_alert($subject, $headline, $body, $recipient)) {
            $sentCount++;
        }
    }

    return $sentCount;
}

function admin_log_event(mysqli $conn, string $username, string $status, string $note = '', ?int $userId = null): void
{
    if (!admin_table_exists($conn, 'login_logs')) {
        return;
    }

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO login_logs (user_type, user_id, username, ip_address, status, note) VALUES ('admin', ?, ?, ?, ?, ?)"
    );

    if (!$stmt) {
        return;
    }

    $ip = admin_client_ip();
    mysqli_stmt_bind_param($stmt, 'issss', $userId, $username, $ip, $status, $note);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function admin_is_logged_in(): bool
{
    return !empty($_SESSION['admin_user_id']);
}

function admin_login_success(mysqli $conn, array $user): void
{
    session_regenerate_id(true);
    $_SESSION['admin_user_id'] = (int) ($user['id'] ?? 0);
    $_SESSION['admin_username'] = (string) ($user['username'] ?? '');
    $_SESSION['admin_name'] = (string) ($user['name'] ?? 'Administrator');
    $_SESSION['admin_email'] = (string) ($user['email'] ?? '');

    $stmt = mysqli_prepare($conn, "UPDATE admin_users SET last_login_at = NOW() WHERE id = ?");
    if ($stmt) {
        $userId = (int) ($user['id'] ?? 0);
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    admin_log_event($conn, (string) ($user['username'] ?? ''), 'success', 'Admin login successful.', (int) ($user['id'] ?? 0));

    // Send only one email to alert_email to avoid duplicate emails
    $settings = admin_settings();
    $recipient = (string) $settings['alert_email'];

    // Golden theme email for admin panel
    $message = "Admin login detected.\n\nUser ID: " . (string) $user['username'] . "\nNetwork IP: " . admin_client_ip() . "\nTime: " . date('d M Y h:i A');
    admin_queue_alert('Admin Login Alert', 'Admin login successful', $message, $recipient);
}

function admin_logout(): void
{
    unset(
        $_SESSION['admin_user_id'],
        $_SESSION['admin_username'],
        $_SESSION['admin_name'],
        $_SESSION['admin_email'],
        $_SESSION['reception_admin_handoff']
    );
}

function admin_login_failure(mysqli $conn, string $username, string $note, ?array $user = null): void
{
    admin_log_event($conn, $username, 'failed', $note, isset($user['id']) ? (int) $user['id'] : null);

    // Send only one email to alert_email to avoid duplicate emails
    $settings = admin_settings();
    $recipient = (string) $settings['alert_email'];

    // Exact same message format as reception panel for failed login
    $message = "A failed admin login attempt was detected.\n\nUser ID: {$username}\nNetwork IP: " . admin_client_ip() . "\nTime: " . date('d M Y h:i A') . "\nNote: {$note}";
    admin_queue_alert('Admin Login Alert', 'Failed admin login attempt', $message, $recipient);
}
