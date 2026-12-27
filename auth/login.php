<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/captcha.php';

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/auth/login.php');
$appRoot = rtrim(str_replace('\\', '/', dirname(dirname($scriptName))), '/');
$appRoot = $appRoot === '/' ? '' : $appRoot;
$dashboardUrl = $appRoot . '/patient_dashboard';
$loginUrl = $appRoot . '/login';
$forgotPasswordUrl = $appRoot . '/forgot-password';
$registerUrl = $appRoot . '/register';
$sendOtpUrl = $appRoot . '/send-otp';
$verifyOtpUrl = $appRoot . '/verify-otp';
$homeUrl = $appRoot . '/index';
$csrfToken = csrf_token('patient_auth');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_valid($_POST['csrf_token'] ?? '', 'patient_auth')) {
    http_response_code(403);
    exit('Your login form expired. Reload the page and try again.');
}

$otpSent = isset($_GET['otpSent']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_mode'])) {
    $_SESSION['login_mode'] = $_POST['switch_mode'] === 'id' ? 'id' : 'otp';
    header('Location: ' . $loginUrl);
    exit;
}

$mode = $_SESSION['login_mode'] ?? 'id';
$email = $_SESSION['otp_email'] ?? '';
$mobile = $_SESSION['otp_mobile'] ?? '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && !$otpSent) {
    unset($_SESSION['otp'], $_SESSION['otp_email'], $_SESSION['otp_mobile'], $_SESSION['otp_expiry']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['patient_login'])) {
    $pid = trim($_POST['patient_id'] ?? '');
    $pass = trim($_POST['password'] ?? '');
    $captcha = trim($_POST['captcha_answer'] ?? '');

    if (!isset($_SESSION['captcha_answer']) || (int) $captcha !== (int) $_SESSION['captcha_answer']) {
        $_SESSION['error'] = 'Invalid captcha.';
        $_SESSION['login_mode'] = 'id';
        header('Location: ' . $loginUrl);
        exit;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT * FROM patients
         WHERE LOWER(TRIM(ayur_id)) = LOWER(TRIM(?))
         LIMIT 1"
    );

    if (!$stmt) {
        $_SESSION['error'] = 'Login failed. Please try again.';
        $_SESSION['login_mode'] = 'id';
        header('Location: ' . $loginUrl);
        exit;
    }

    mysqli_stmt_bind_param($stmt, 's', $pid);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = $result ? mysqli_fetch_assoc($result) : null;
    mysqli_stmt_close($stmt);

    $isApproved = true;
    if ($user) {
        if (array_key_exists('approval_status', $user)) {
            $isApproved = strtolower(trim((string) $user['approval_status'])) === 'approved';
        } elseif (array_key_exists('status', $user)) {
            $isApproved = (string) $user['status'] === '1';
        } elseif (array_key_exists('is_approved', $user)) {
            $isApproved = (string) $user['is_approved'] === '1';
        }
    }

    if ($user && password_verify($pass, $user['password'])) {
        if (!$isApproved) {
            $_SESSION['error'] = 'Your registration is pending reception approval.';
            $_SESSION['login_mode'] = 'id';
            header('Location: ' . $loginUrl);
            exit;
        }

        unset($_SESSION['captcha_answer'], $_SESSION['captcha_question']);

        session_regenerate_id(true);
        $_SESSION['patient_id'] = $user['ayur_id'];
        $_SESSION['patient_name'] = $user['name'] ?? $user['ayur_id'];
        $_SESSION['mobile'] = $user['phone'] ?? '';
        $_SESSION['success'] = 'Login successful.';

        header('Location: ' . $dashboardUrl);
        exit;
    }

    $_SESSION['error'] = 'Invalid Patient ID or Password.';
    $_SESSION['login_mode'] = 'id';
    header('Location: ' . $loginUrl);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>AyurVedam - Patient Login</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Login to your AyurVedam patient account with Patient ID or registered email OTP.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= htmlspecialchars($appRoot . '/assets/css/auth.css', ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="auth-shell">
    <section class="auth-panel">
        <div class="auth-card auth-card-login">
            <div class="auth-topbar">
                <a class="auth-back" href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>" aria-label="Back to home">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
                <div class="auth-brand auth-brand-title">
                    <h1 class="auth-title-top">Patient login</h1>
                </div>
            </div>

            <p class="auth-subtitle">Sign in securely with your Patient ID password or a one-time code sent to your registered email.</p>

            <?php flash_message(); ?>

            <div class="auth-toggle">
                <form method="post">
                    <?= csrf_field('patient_auth') ?>
                    <button type="submit" name="switch_mode" value="otp" class="<?= $mode === 'otp' ? 'active' : '' ?>">Email OTP</button>
                </form>
                <form method="post">
                    <?= csrf_field('patient_auth') ?>
                    <button type="submit" name="switch_mode" value="id" class="<?= $mode === 'id' ? 'active' : '' ?>">Patient ID</button>
                </form>
            </div>

            <?php if ($mode === 'otp'): ?>
                <form class="auth-form" method="post" action="<?= htmlspecialchars($sendOtpUrl, ENT_QUOTES, 'UTF-8') ?>">
                    <?= csrf_field('patient_auth') ?>
                    <div>
                        <label class="auth-label" for="mobile">Registered Mobile</label>
                        <input id="mobile" type="text" name="mobile" value="<?= htmlspecialchars((string) $mobile, ENT_QUOTES, 'UTF-8') ?>" placeholder="Registered mobile number" required>
                    </div>

                    <div>
                        <label class="auth-label" for="email">Registered Email</label>
                        <input id="email" type="email" name="email" value="<?= htmlspecialchars((string) $email, ENT_QUOTES, 'UTF-8') ?>" placeholder="Your registered email" required>
                    </div>

                    <div class="auth-note">
                        The OTP will be sent to your registered email address, and sign-in will complete after verification.
                    </div>

                    <button class="auth-button" type="submit">Send OTP</button>
                    <?php if ($otpSent): ?>
                        <a class="auth-button secondary" href="<?= htmlspecialchars($verifyOtpUrl, ENT_QUOTES, 'UTF-8') ?>">Verify Received OTP</a>
                    <?php endif; ?>
                </form>
            <?php else: ?>
                <form class="auth-form" method="post">
                    <?= csrf_field('patient_auth') ?>
                    <div>
                        <label class="auth-label" for="patient_id">Patient ID</label>
                        <input id="patient_id" type="text" name="patient_id" placeholder="Patient ID" required>
                    </div>

                    <div>
                        <label class="auth-label" for="password">Password</label>
                        <input id="password" type="password" name="password" placeholder="Password" required>
                    </div>

                    <div class="captcha-box">
                        <?= htmlspecialchars((string) ($_SESSION['captcha_question'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <div>
                        <label class="auth-label" for="captcha_answer">Captcha Answer</label>
                        <input id="captcha_answer" type="text" name="captcha_answer" placeholder="Enter Answer" required>
                    </div>

                    <button class="auth-button" type="submit" name="patient_login">Login</button>
                </form>
            <?php endif; ?>

            <div class="auth-links">
                <a href="<?= htmlspecialchars($forgotPasswordUrl, ENT_QUOTES, 'UTF-8') ?>">Forgot Password?</a>
                <a href="<?= htmlspecialchars($registerUrl, ENT_QUOTES, 'UTF-8') ?>">Register Now</a>
            </div>
        </div>
    </section>

    <aside class="auth-hero">
        <div class="auth-hero-content">
            <div class="auth-kicker">AyurVedam access portal</div>
            <h2>Secure digital entry for every verified patient.</h2>
            <p>Fast, secure access for every verified patient.</p>
            <div class="auth-hero-footer">
                <div class="auth-hero-quote">
                    <strong>Trusted patient access</strong>
                    <span>Secure sign-in options keep patient records protected while making access simple on desktop and mobile.</span>
                </div>
                <div class="auth-hero-metrics">
                    <strong>Built for smooth visits</strong>
                    <span>Use Patient ID login for regular access, email OTP for faster verification, and the reset flow whenever password recovery is needed.</span>
                </div>
            </div>
        </div>
    </aside>
</div>
</body>
</html>
