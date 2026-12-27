<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';

function verify_app_root() {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/auth/verify_otp.php');
    $appRoot = rtrim(str_replace('\\', '/', dirname(dirname($scriptName))), '/');
    return $appRoot === '/' ? '' : $appRoot;
}

function verify_url($path) {
    return verify_app_root() . $path;
}

function verify_redirect_login() {
    header('Location: ' . verify_url('/login?otpSent=1'));
    exit;
}

if (empty($_SESSION['otp']) || empty($_SESSION['otp_email'])) {
    $_SESSION['error'] = 'Please request a login OTP first.';
    header('Location: ' . verify_url('/login'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? '', 'patient_auth')) {
        http_response_code(403);
        exit('Your verification form expired. Reload the page and try again.');
    }

    if (isset($_POST['resend_otp'])) {
        header('Location: ' . verify_url('/login?otpSent=1'));
        exit;
    }

    $enteredOtp = trim($_POST['otp'] ?? '');
    $storedOtp = (string) ($_SESSION['otp'] ?? '');
    $expiry = (int) ($_SESSION['otp_expiry'] ?? 0);

    if ($expiry < time()) {
        $_SESSION['error'] = 'This OTP has expired. Please request a new code.';
        unset($_SESSION['otp'], $_SESSION['otp_expiry']);
        verify_redirect_login();
    }

    if (!preg_match('/^\d{6}$/', $enteredOtp) || !hash_equals($storedOtp, $enteredOtp)) {
        $_SESSION['error'] = 'Invalid OTP. Please enter the correct 6-digit code.';
        verify_redirect_login();
    }

    session_regenerate_id(true);
    $_SESSION['patient_id'] = $_SESSION['otp_user_id'] ?? '';
    $_SESSION['patient_name'] = $_SESSION['otp_user_name'] ?? ($_SESSION['otp_email'] ?? 'Patient');
    $_SESSION['mobile'] = $_SESSION['otp_user_phone'] ?? ($_SESSION['otp_mobile'] ?? '');
    $_SESSION['success'] = 'OTP verified. Login successful.';

    unset(
        $_SESSION['otp'],
        $_SESSION['otp_expiry'],
        $_SESSION['otp_email'],
        $_SESSION['otp_mobile'],
        $_SESSION['otp_user_id'],
        $_SESSION['otp_user_name'],
        $_SESSION['otp_user_phone']
    );

    header('Location: ' . verify_url('/patient_dashboard'));
    exit;
}

$email = (string) ($_SESSION['otp_email'] ?? '');
$maskedEmail = $email !== '' ? preg_replace('/(^.).*(@.*$)/', '$1******$2', $email) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Verify OTP | AyurVedam</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= htmlspecialchars(verify_url('/assets/css/auth.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="auth-shell">
    <section class="auth-panel">
        <div class="auth-card">
            <a class="auth-back" href="<?= htmlspecialchars(verify_url('/login?otpSent=1'), ENT_QUOTES, 'UTF-8') ?>" aria-label="Back to login">
                <i class="fa-solid fa-arrow-left"></i>
            </a>

            <img class="auth-logo" src="<?= htmlspecialchars(verify_url('/assets/images/AyurVedamLogo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="AyurVedam Logo">
            <h1>Verify login OTP</h1>
            <p class="auth-subtitle">Your OTP was sent to <strong><?= htmlspecialchars($maskedEmail, ENT_QUOTES, 'UTF-8') ?></strong>. Enter the 6-digit code to complete sign-in.</p>

            <?php flash_message(); ?>

            <form class="auth-form" method="post" autocomplete="one-time-code">
                <?= csrf_field('patient_auth') ?>
                <div>
                    <label class="auth-label" for="otp">6-digit OTP</label>
                    <input id="otp" type="text" name="otp" inputmode="numeric" maxlength="6" placeholder="Enter OTP" required>
                </div>

                <button class="auth-button" type="submit">Verify & Login</button>
            </form>

            <div class="auth-links">
                <a href="<?= htmlspecialchars(verify_url('/login?otpSent=1'), ENT_QUOTES, 'UTF-8') ?>">Back to login</a>
                <a href="<?= htmlspecialchars(verify_url('/forgot-password'), ENT_QUOTES, 'UTF-8') ?>">Forgot Password?</a>
            </div>
        </div>
    </section>

    <aside class="auth-hero">
        <div class="auth-hero-content">
            <div class="auth-kicker">OTP verification</div>
            <h2>One quick step before secure access.</h2>
            <p>Complete one quick verification step to securely access the patient dashboard.</p>
        </div>
    </aside>
</div>
</body>
</html>
