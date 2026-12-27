<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/reception_auth.php';

reception_ensure_schema($conn);

if (empty($_SESSION['reception_csrf'])) {
    $_SESSION['reception_csrf'] = bin2hex(random_bytes(24));
}

$csrfToken = (string) $_SESSION['reception_csrf'];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (string) ($_POST['panel_action'] ?? '') === 'dispatch_reception_alerts') {
    header('Content-Type: application/json; charset=UTF-8');

    if (!hash_equals($csrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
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

if (reception_is_logged_in()) {
    header('Location: ' . reception_url('/reception_panel'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        exit('Your reception login form expired. Reload the page and try again.');
    }

    $username = trim($_POST['user_id'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $_SESSION['error'] = 'Please enter both User ID and Password.';
        header('Location: ' . reception_url('/reception-login'));
        exit;
    }

    $stmt = mysqli_prepare($conn, "SELECT * FROM reception_users WHERE LOWER(username) = LOWER(TRIM(?)) LIMIT 1");
    if (!$stmt) {
        $_SESSION['error'] = 'Reception login is temporarily unavailable. Please try again.';
        header('Location: ' . reception_url('/reception-login'));
        exit;
    }

    mysqli_stmt_bind_param($stmt, 's', $username);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    if (!$user || empty($user['is_active'])) {
        reception_login_failure($conn, $username, 'Unknown or inactive reception user.', $user ?: null);
        $_SESSION['error'] = 'Invalid User ID or Password.';
        header('Location: ' . reception_url('/reception-login'));
        exit;
    }

    if (!reception_password_matches($password, (string) $user['password'])) {
        reception_login_failure($conn, $username, 'Incorrect password entered for reception account.', $user);
        $_SESSION['error'] = 'Invalid User ID or Password.';
        header('Location: ' . reception_url('/reception-login'));
        exit;
    }

    if (!reception_password_is_hash((string) $user['password']) || password_needs_rehash((string) $user['password'], PASSWORD_DEFAULT)) {
        $updatedHash = password_hash($password, PASSWORD_DEFAULT);
        $updateStmt = mysqli_prepare($conn, "UPDATE reception_users SET password = ? WHERE id = ? LIMIT 1");
        if ($updateStmt) {
            $userId = (int) $user['id'];
            mysqli_stmt_bind_param($updateStmt, 'si', $updatedHash, $userId);
            mysqli_stmt_execute($updateStmt);
            mysqli_stmt_close($updateStmt);
            $user['password'] = $updatedHash;
        }
    }

    reception_login_success($conn, $user);
    header('Location: ' . reception_url('/reception_panel'));
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Reception Login | AyurVedam</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= htmlspecialchars(reception_url('/assets/css/reception-login.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="auth-shell">
    <section class="auth-panel">
        <div class="auth-card auth-card-login">
            <div class="auth-topbar">
                <a class="auth-back" href="<?= htmlspecialchars(reception_url('/index'), ENT_QUOTES, 'UTF-8') ?>" aria-label="Back to home">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
                <div class="auth-brand auth-brand-title">
                    <h2 class="auth-title-top">Reception Login</h2>
                </div>
            </div>

            <p class="auth-subtitle">Access the reception workspace with your assigned User ID and Password.</p>

            <?php flash_message(); ?>

            <form class="auth-form" method="post" autocomplete="on">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <div>
                    <label class="auth-label" for="user_id">User ID</label>
                    <input id="user_id" type="text" name="user_id" placeholder="Reception User ID" required>
                </div>
                <div>
                    <label class="auth-label" for="password">Password</label>
                    <input id="password" type="password" name="password" placeholder="Password" required>
                </div>
                <button class="auth-button" type="submit">Sign In</button>
            </form>

            <div class="auth-note auth-note-tight">
                A login alert email is sent after successful sign-in and after failed password attempts.
            </div>
        </div>
    </section>

    <aside class="auth-hero">
        <div class="auth-hero-content">
            <div class="auth-kicker">Reception access portal</div>
            <h2>Manage registrations, appointments, and schedules securely.</h2>
            <p>Use the reception dashboard to review patient approvals, update appointment requests, manage doctor availability, and monitor operational alerts from one place.</p>
        </div>
    </aside>
</div>
<script>
window.receptionLoginUrl = <?= json_encode(reception_url('/reception-login')) ?>;
window.receptionCsrfToken = <?= json_encode($csrfToken) ?>;
window.receptionHasQueuedAlerts = <?= json_encode(reception_has_queued_alerts()) ?>;

(function () {
    if (!window.receptionHasQueuedAlerts) {
        return;
    }

    const formData = new FormData();
    formData.append('panel_action', 'dispatch_reception_alerts');
    formData.append('csrf_token', window.receptionCsrfToken || '');

    fetch(window.receptionLoginUrl, {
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
