<?php

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/env.php';

function reception_settings(): array
{
    static $settings = null;

    if ($settings !== null) {
        return $settings;
    }

    $defaults = [
        'default_user_id' => AyurVedamEnv::get('RECEPTION_USER_ID', ''),
        'default_name' => 'Reception Desk',
        'default_email' => AyurVedamEnv::get('RECEPTION_EMAIL', ''),
        'default_password' => AyurVedamEnv::get('RECEPTION_PASSWORD', ''),
        'alert_email' => AyurVedamEnv::get('RECEPTION_ALERT_EMAIL', ''),
    ];

    // This file is retained as an environment-backed compatibility layer.
    $configPath = __DIR__ . '/../config/reception.php';
    if (is_file($configPath)) {
        $loaded = require $configPath;
        if (is_array($loaded)) {
            $settings = array_replace($defaults, $loaded);
            return $settings;
        }
    }

    $settings = $defaults;
    return $settings;
}

function reception_app_root(): string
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
            if (end($segments) === 'auth') {
                array_pop($segments);
            }
            $appRoot = empty($segments) ? '' : '/' . implode('/', $segments);
            return $appRoot;
        }
    }

    $appRoot = '';
    return $appRoot;
}

function reception_url(string $path): string
{
    return reception_app_root() . $path;
}

function reception_table_exists(mysqli $conn, string $tableName): bool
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

function reception_column_exists(mysqli $conn, string $tableName, string $columnName): bool
{
    $safeTable = mysqli_real_escape_string($conn, $tableName);
    $safeColumn = mysqli_real_escape_string($conn, $columnName);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `{$safeTable}` LIKE '{$safeColumn}'");
    if (!$result) {
        return false;
    }
    $exists = mysqli_num_rows($result) > 0;
    mysqli_free_result($result);
    return $exists;
}

function reception_client_ip(): string
{
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_CLIENT_IP', 'REMOTE_ADDR'] as $key) {
        $value = trim((string) ($_SERVER[$key] ?? ''));
        if ($value !== '') {
            return explode(',', $value)[0];
        }
    }
    return 'Unknown';
}

function reception_client_host(): string
{
    $host = trim((string) ($_SERVER['REMOTE_HOST'] ?? ''));
    if ($host !== '') {
        return $host;
    }

    return 'Unknown';
}

function reception_password_is_hash(string $value): bool
{
    return password_get_info($value)['algo'] !== null;
}

function reception_password_matches(string $plainPassword, string $storedPassword): bool
{
    if ($storedPassword === '') {
        return false;
    }

    if (reception_password_is_hash($storedPassword)) {
        return password_verify($plainPassword, $storedPassword);
    }

    return hash_equals($storedPassword, $plainPassword);
}

function reception_schema_session_key(string $scope): string
{
    $normalizedScope = preg_replace('/[^a-z0-9_]+/i', '_', trim($scope)) ?: 'default';

    return 'reception_schema_checked_' . strtolower($normalizedScope);
}

function reception_schema_is_recent(string $scope, int $ttlSeconds = 900): bool
{
    $lastCheckedAt = (int) ($_SESSION[reception_schema_session_key($scope)] ?? 0);

    return $lastCheckedAt > 0 && (time() - $lastCheckedAt) < $ttlSeconds;
}

function reception_schema_mark_checked(string $scope): void
{
    $_SESSION[reception_schema_session_key($scope)] = time();
}

function reception_sync_default_user(mysqli $conn, array $settings): void
{
    $username = trim((string) ($settings['default_user_id'] ?? ''));
    $name = trim((string) ($settings['default_name'] ?? 'Reception Desk'));
    $email = trim((string) ($settings['default_email'] ?? ''));
    $password = (string) ($settings['default_password'] ?? '');

    if ($username === '' || $password === '' || $email === '') {
        return;
    }

    $stmt = mysqli_prepare($conn, "SELECT id, username, name, email, password, is_active FROM reception_users WHERE LOWER(username) = LOWER(TRIM(?)) LIMIT 1");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 's', $username);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $existingUser = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        if ($existingUser) {
            $userId = (int) ($existingUser['id'] ?? 0);
            $currentUsername = trim((string) ($existingUser['username'] ?? ''));
            $currentName = trim((string) ($existingUser['name'] ?? ''));
            $currentEmail = trim((string) ($existingUser['email'] ?? ''));
            $currentPassword = (string) ($existingUser['password'] ?? '');
            $currentIsActive = (int) ($existingUser['is_active'] ?? 0);
            $requiresPasswordRefresh = $currentPassword === ''
                || !reception_password_is_hash($currentPassword)
                || password_needs_rehash($currentPassword, PASSWORD_DEFAULT)
                || !reception_password_matches($password, $currentPassword);
            $requiresProfileRefresh = strcasecmp($currentUsername, $username) !== 0
                || strcmp($currentName, $name) !== 0
                || strcasecmp($currentEmail, $email) !== 0
                || $currentIsActive !== 1;

            if (!$requiresPasswordRefresh && !$requiresProfileRefresh) {
                return;
            }

            if ($requiresPasswordRefresh) {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $update = mysqli_prepare($conn, "UPDATE reception_users SET username = ?, name = ?, email = ?, password = ?, is_active = 1 WHERE id = ? LIMIT 1");
                if ($update) {
                    mysqli_stmt_bind_param($update, 'ssssi', $username, $name, $email, $passwordHash, $userId);
                    mysqli_stmt_execute($update);
                    mysqli_stmt_close($update);
                }
                return;
            }

            $update = mysqli_prepare($conn, "UPDATE reception_users SET username = ?, name = ?, email = ?, is_active = 1 WHERE id = ? LIMIT 1");
            if ($update) {
                mysqli_stmt_bind_param($update, 'sssi', $username, $name, $email, $userId);
                mysqli_stmt_execute($update);
                mysqli_stmt_close($update);
            }
            return;
        }
    }

    $countResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM reception_users");
    $countRow = $countResult ? mysqli_fetch_assoc($countResult) : ['total' => 0];
    if ($countResult) {
        mysqli_free_result($countResult);
    }

    $totalUsers = (int) ($countRow['total'] ?? 0);
    if ($totalUsers === 1) {
        $firstUserResult = mysqli_query($conn, "SELECT id FROM reception_users ORDER BY id ASC LIMIT 1");
        $firstUser = $firstUserResult ? mysqli_fetch_assoc($firstUserResult) : null;
        if ($firstUserResult) {
            mysqli_free_result($firstUserResult);
        }

        if ($firstUser) {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $update = mysqli_prepare($conn, "UPDATE reception_users SET username = ?, name = ?, email = ?, password = ?, is_active = 1 WHERE id = ? LIMIT 1");
            if ($update) {
                $userId = (int) $firstUser['id'];
                mysqli_stmt_bind_param($update, 'ssssi', $username, $name, $email, $passwordHash, $userId);
                mysqli_stmt_execute($update);
                mysqli_stmt_close($update);
            }
            return;
        }
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $insert = mysqli_prepare($conn, "INSERT INTO reception_users (username, name, email, password, is_active) VALUES (?, ?, ?, ?, 1)");
    if ($insert) {
        mysqli_stmt_bind_param($insert, 'ssss', $username, $name, $email, $passwordHash);
        mysqli_stmt_execute($insert);
        mysqli_stmt_close($insert);
    }
}

function reception_ensure_schema(mysqli $conn): void
{
    if (reception_schema_is_recent('auth')) {
        return;
    }

    if (!reception_table_exists($conn, 'reception_users')) {
        return;
    }

    $settings = reception_settings();
    reception_sync_default_user($conn, $settings);
    reception_schema_mark_checked('auth');
}

function reception_log_event(mysqli $conn, string $username, string $status, string $note = '', ?int $userId = null): void
{
    if (!reception_table_exists($conn, 'login_logs')) {
        return;
    }

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO login_logs (user_type, user_id, username, ip_address, status, note) VALUES ('reception', ?, ?, ?, ?, ?)"
    );
    if (!$stmt) {
        return;
    }

    $ip = reception_client_ip();
    mysqli_stmt_bind_param($stmt, 'issss', $userId, $username, $ip, $status, $note);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
}

function reception_alert_queue_key(): string
{
    return 'reception_pending_alerts';
}

function reception_queue_alert(string $subject, string $headline, string $body, string $recipientEmail): void
{
    $recipient = trim($recipientEmail);
    if ($recipient === '') {
        return;
    }

    $queue = $_SESSION[reception_alert_queue_key()] ?? [];
    if (!is_array($queue)) {
        $queue = [];
    }

    $queue[] = [
        'subject' => $subject,
        'headline' => $headline,
        'body' => $body,
        'recipient' => $recipient,
    ];

    $_SESSION[reception_alert_queue_key()] = $queue;
}

function reception_has_queued_alerts(): bool
{
    $queue = $_SESSION[reception_alert_queue_key()] ?? [];

    return is_array($queue) && !empty($queue);
}

function reception_dispatch_queued_alerts(int $limit = 5): int
{
    $queue = $_SESSION[reception_alert_queue_key()] ?? [];
    if (!is_array($queue) || !$queue) {
        return 0;
    }

    unset($_SESSION[reception_alert_queue_key()]);

    $sentCount = 0;
    foreach (array_slice($queue, 0, max(1, $limit)) as $alert) {
        $subject = trim((string) ($alert['subject'] ?? ''));
        $headline = trim((string) ($alert['headline'] ?? ''));
        $body = trim((string) ($alert['body'] ?? ''));
        $recipient = trim((string) ($alert['recipient'] ?? ''));

        if ($subject === '' || $headline === '' || $body === '' || $recipient === '') {
            continue;
        }

        if (reception_send_alert($subject, $headline, $body, $recipient)) {
            $sentCount++;
        }
    }

    return $sentCount;
}

function reception_send_alert(string $subject, string $headline, string $body, string $recipientEmail): bool
{
    $html = '
        <div style="font-family:Poppins,Arial,sans-serif;background:#f4f8f6;padding:24px;color:#17332d;">
            <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:18px;padding:32px;border:1px solid #e4efeb;">
                <p style="margin:0 0 8px;color:#0f6b5b;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;">AyurVedam Reception Security</p>
                <h2 style="margin:0 0 12px;font-size:28px;color:#17332d;">' . htmlspecialchars($headline, ENT_QUOTES, 'UTF-8') . '</h2>
                <p style="margin:0;line-height:1.7;">' . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</p>
            </div>
        </div>';

    return send_ayurvedam_mail($recipientEmail, 'Reception Team', $subject, $html, $body);
}

function reception_login_success(mysqli $conn, array $user): void
{
    reception_admin_handoff_clear();
    session_regenerate_id(true);
    $_SESSION['reception_user_id'] = (int) ($user['id'] ?? 0);
    $_SESSION['reception_username'] = (string) ($user['username'] ?? '');
    $_SESSION['reception_name'] = (string) ($user['name'] ?? 'Reception Desk');
    $_SESSION['reception_email'] = (string) ($user['email'] ?? '');
    $_SESSION['success'] = 'Reception login successful.';

    $stmt = mysqli_prepare($conn, "UPDATE reception_users SET last_login_at = NOW() WHERE id = ?");
    if ($stmt) {
        $userId = (int) $user['id'];
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    reception_log_event($conn, (string) $user['username'], 'success', 'Reception user signed in successfully.', (int) $user['id']);

    $settings = reception_settings();
    $recipient = filter_var((string) ($user['email'] ?? ''), FILTER_VALIDATE_EMAIL)
        ? (string) $user['email']
        : (string) $settings['alert_email'];

    $networkHost = reception_client_host();
    $hostLine = $networkHost !== 'Unknown' ? "\nNetwork Host: " . $networkHost : '';
    $message = "Reception login detected.\n\nUser ID: " . (string) $user['username'] . "\nNetwork IP: " . reception_client_ip() . $hostLine . "\nTime: " . date('d M Y h:i A');
    reception_queue_alert('Reception Login Alert', 'Reception login successful', $message, $recipient);
}

function reception_login_failure(mysqli $conn, string $username, string $note, ?array $user = null): void
{
    reception_log_event($conn, $username, 'failed', $note, isset($user['id']) ? (int) $user['id'] : null);

    $settings = reception_settings();
    $recipient = isset($user['email']) && filter_var((string) $user['email'], FILTER_VALIDATE_EMAIL)
        ? (string) $user['email']
        : (string) $settings['alert_email'];

    $networkHost = reception_client_host();
    $hostLine = $networkHost !== 'Unknown' ? "\nNetwork Host: " . $networkHost : '';
    $message = "A failed reception login attempt was detected.\n\nUser ID: {$username}\nNetwork IP: " . reception_client_ip() . $hostLine . "\nTime: " . date('d M Y h:i A') . "\nNote: {$note}";
    reception_queue_alert('Reception Login Alert', 'Failed reception login attempt', $message, $recipient);
}

function reception_is_logged_in(): bool
{
    return !empty($_SESSION['reception_user_id']);
}

function reception_admin_handoff_key(): string
{
    return 'reception_admin_handoff';
}

function reception_admin_handoff_grant(): void
{
    if (empty($_SESSION['admin_user_id'])) {
        reception_admin_handoff_clear();
        return;
    }

    $_SESSION[reception_admin_handoff_key()] = [
        'admin_user_id' => (int) $_SESSION['admin_user_id'],
        'granted_at' => time(),
    ];
}

function reception_admin_handoff_clear(): void
{
    unset($_SESSION[reception_admin_handoff_key()]);
}

function reception_admin_bypass_is_active(): bool
{
    $adminUserId = (int) ($_SESSION['admin_user_id'] ?? 0);
    if ($adminUserId <= 0) {
        reception_admin_handoff_clear();
        return false;
    }

    $handoff = $_SESSION[reception_admin_handoff_key()] ?? null;
    if (!is_array($handoff)) {
        return false;
    }

    if ((int) ($handoff['admin_user_id'] ?? 0) !== $adminUserId) {
        reception_admin_handoff_clear();
        return false;
    }

    return true;
}

function reception_require_login(): void
{
    if (!reception_is_logged_in() && !reception_admin_bypass_is_active()) {
        header('Location: ' . reception_url('/reception-login'));
        exit;
    }
}
