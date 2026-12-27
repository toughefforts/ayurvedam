<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/mailer.php';

function auth_app_root() {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/auth/forgot_password.php');
    $appRoot = rtrim(str_replace('\\', '/', dirname(dirname($scriptName))), '/');
    return $appRoot === '/' ? '' : $appRoot;
}

function auth_url($path) {
    return auth_app_root() . $path;
}

function reset_flow_redirect() {
    header('Location: ' . auth_url('/forgot-password'));
    exit;
}

function reset_flow_clear() {
    unset(
        $_SESSION['password_reset_email'],
        $_SESSION['password_reset_name'],
        $_SESSION['password_reset_patient'],
        $_SESSION['password_reset_otp'],
        $_SESSION['password_reset_expires_at'],
        $_SESSION['password_reset_verified'],
        $_SESSION['password_reset_last_sent_at']
    );
}

function reset_password_stage() {
    if (!empty($_SESSION['password_reset_verified'])) {
        return 'password';
    }

    if (!empty($_SESSION['password_reset_otp']) && !empty($_SESSION['password_reset_email'])) {
        return 'otp';
    }

    return 'email';
}

function reset_generate_otp() {
    return (string) random_int(100000, 999999);
}

function reset_send_otp_mail($recipientEmail, $recipientName, $otpCode) {
    $safeName = htmlspecialchars($recipientName ?: 'Patient', ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');

    $subject = 'AyurVedam Password Reset OTP';
    $htmlBody = '
        <div style="font-family:Poppins,Arial,sans-serif;background:#f4f8f6;padding:24px;color:#17332d;">
            <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:18px;padding:32px;border:1px solid #e4efeb;">
                <p style="margin:0 0 8px;color:#0f6b5b;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;">AyurVedam Account Security</p>
                <h2 style="margin:0 0 12px;font-size:28px;color:#17332d;">Password reset verification</h2>
                <p style="margin:0 0 18px;line-height:1.7;">Hello ' . $safeName . ', we received a request to reset your AyurVedam patient account password.</p>
                <div style="margin:20px 0;padding:18px;border-radius:16px;background:#eff8f5;border:1px solid #cbe5dc;text-align:center;">
                    <div style="font-size:13px;color:#45645d;margin-bottom:8px;">Your one-time password</div>
                    <div style="font-size:34px;font-weight:700;letter-spacing:0.18em;color:#0a4e43;">' . $safeOtp . '</div>
                </div>
                <p style="margin:0;line-height:1.7;">This OTP is valid for 10 minutes. If you did not request a password reset, please ignore this email.</p>
            </div>
        </div>';
    $plainBody = "AyurVedam Password Reset OTP\n\nHello {$recipientName},\nYour OTP is {$otpCode}.\nIt is valid for 10 minutes.\nIf you did not request this reset, ignore this email.";

    return send_ayurvedam_mail($recipientEmail, $recipientName, $subject, $htmlBody, $plainBody);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['csrf_token'] ?? '', 'patient_reset')) {
        http_response_code(403);
        exit('Your password reset form expired. Reload the page and try again.');
    }

    if (isset($_POST['start_over'])) {
        reset_flow_clear();
        reset_flow_redirect();
    }

    if (isset($_POST['send_reset_otp'])) {
        $email = trim($_POST['email'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = 'Please enter a valid registered email address.';
            reset_flow_redirect();
        }

        $stmt = mysqli_prepare($conn, 'SELECT id, ayur_id, name, email FROM patients WHERE LOWER(email) = LOWER(TRIM(?)) LIMIT 1');
        if (!$stmt) {
            $_SESSION['error'] = 'Unable to process the reset request right now. Please try again.';
            reset_flow_redirect();
        }

        mysqli_stmt_bind_param($stmt, 's', $email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $patient = $result ? mysqli_fetch_assoc($result) : null;
        mysqli_stmt_close($stmt);

        if (!$patient) {
            $_SESSION['error'] = 'This email is not linked to any registered patient account.';
            reset_flow_redirect();
        }

        $otpCode = reset_generate_otp();
        $sent = reset_send_otp_mail($patient['email'], $patient['name'] ?? 'Patient', $otpCode);

        if (!$sent) {
            $_SESSION['error'] = 'OTP email could not be sent. Please check your mail configuration.';
            reset_flow_redirect();
        }

        $_SESSION['password_reset_email'] = $patient['email'];
        $_SESSION['password_reset_name'] = $patient['name'] ?? '';
        $_SESSION['password_reset_patient'] = $patient['ayur_id'] ?? '';
        $_SESSION['password_reset_otp'] = $otpCode;
        $_SESSION['password_reset_expires_at'] = time() + 600;
        $_SESSION['password_reset_verified'] = false;
        $_SESSION['password_reset_last_sent_at'] = time();
        $_SESSION['success'] = 'A password reset OTP has been sent to your registered email address.';
        reset_flow_redirect();
    }

    if (isset($_POST['resend_reset_otp'])) {
        $email = $_SESSION['password_reset_email'] ?? '';
        $name = $_SESSION['password_reset_name'] ?? 'Patient';
        $lastSentAt = (int) ($_SESSION['password_reset_last_sent_at'] ?? 0);

        if ($email === '') {
            $_SESSION['error'] = 'Your reset session has expired. Please start again.';
            reset_flow_redirect();
        }

        if ($lastSentAt > 0 && (time() - $lastSentAt) < 30) {
            $_SESSION['error'] = 'Please wait 30 seconds before requesting another OTP.';
            reset_flow_redirect();
        }

        $otpCode = reset_generate_otp();
        $sent = reset_send_otp_mail($email, $name, $otpCode);

        if (!$sent) {
            $_SESSION['error'] = 'The OTP could not be resent. Please check your mail settings.';
            reset_flow_redirect();
        }

        $_SESSION['password_reset_otp'] = $otpCode;
        $_SESSION['password_reset_expires_at'] = time() + 600;
        $_SESSION['password_reset_verified'] = false;
        $_SESSION['password_reset_last_sent_at'] = time();
        $_SESSION['success'] = 'A new OTP has been sent to your email address.';
        reset_flow_redirect();
    }

    if (isset($_POST['verify_reset_otp'])) {
        $enteredOtp = trim($_POST['otp'] ?? '');
        $storedOtp = (string) ($_SESSION['password_reset_otp'] ?? '');
        $expiresAt = (int) ($_SESSION['password_reset_expires_at'] ?? 0);

        if ($storedOtp === '' || empty($_SESSION['password_reset_email'])) {
            $_SESSION['error'] = 'Please send an OTP to your registered email first.';
            reset_flow_redirect();
        }

        if ($expiresAt < time()) {
            $_SESSION['error'] = 'This OTP has expired. Please request a new one.';
            $_SESSION['password_reset_verified'] = false;
            reset_flow_redirect();
        }

        if (!preg_match('/^\d{6}$/', $enteredOtp) || !hash_equals($storedOtp, $enteredOtp)) {
            $_SESSION['error'] = 'OTP verification failed. Please enter the correct 6-digit code.';
            reset_flow_redirect();
        }

        $_SESSION['password_reset_verified'] = true;
        $_SESSION['success'] = 'OTP verified successfully. You can now set a new password.';
        reset_flow_redirect();
    }

    if (isset($_POST['update_password'])) {
        $newPassword = trim($_POST['password'] ?? '');
        $confirmPassword = trim($_POST['confirm_password'] ?? '');
        $email = (string) ($_SESSION['password_reset_email'] ?? '');
        $expiresAt = (int) ($_SESSION['password_reset_expires_at'] ?? 0);

        if ($email === '' || empty($_SESSION['password_reset_verified'])) {
            $_SESSION['error'] = 'Please verify the OTP before changing your password.';
            reset_flow_redirect();
        }

        if ($expiresAt < time()) {
            $_SESSION['error'] = 'Your verification session has expired. Please verify the OTP again.';
            $_SESSION['password_reset_verified'] = false;
            reset_flow_redirect();
        }

        if (
            strlen($newPassword) < 8 ||
            !preg_match('/[A-Z]/', $newPassword) ||
            !preg_match('/[a-z]/', $newPassword) ||
            !preg_match('/\d/', $newPassword)
        ) {
            $_SESSION['error'] = 'Your password must be at least 8 characters and include uppercase, lowercase, and a number.';
            reset_flow_redirect();
        }

        if ($newPassword !== $confirmPassword) {
            $_SESSION['error'] = 'The confirmation password does not match.';
            reset_flow_redirect();
        }

        $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        $stmt = mysqli_prepare($conn, 'UPDATE patients SET password = ? WHERE LOWER(email) = LOWER(TRIM(?)) LIMIT 1');
        if (!$stmt) {
            $_SESSION['error'] = 'Unable to prepare the password update.';
            reset_flow_redirect();
        }

        mysqli_stmt_bind_param($stmt, 'ss', $passwordHash, $email);
        $executed = mysqli_stmt_execute($stmt);
        $affected = mysqli_stmt_affected_rows($stmt);
        mysqli_stmt_close($stmt);

        if (!$executed || $affected < 1) {
            $_SESSION['error'] = 'The password could not be updated. Please try again.';
            reset_flow_redirect();
        }

        reset_flow_clear();
        $_SESSION['login_mode'] = 'id';
        $_SESSION['success'] = 'Your password has been reset successfully. Please sign in.';
        header('Location: ' . auth_url('/login'));
        exit;
    }
}

$stage = reset_password_stage();
$email = (string) ($_SESSION['password_reset_email'] ?? '');
$maskedEmail = $email !== '' ? preg_replace('/(^.).*(@.*$)/', '$1******$2', $email) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Forgot Password | AyurVedam</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="Reset your AyurVedam patient login password using secure email OTP verification.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="<?= htmlspecialchars(auth_url('/assets/css/auth.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div class="auth-shell">
    <section class="auth-panel">
        <div class="auth-card auth-card-login">
            <div class="auth-topbar">
                <a class="auth-back" href="<?= htmlspecialchars(auth_url('/login'), ENT_QUOTES, 'UTF-8') ?>" aria-label="Back to login">
                    <i class="fa-solid fa-arrow-left"></i>
                </a>
                <div class="auth-brand auth-brand-title">
                    <h1 class="auth-title-top">Reset your password</h1>
                </div>
            </div>

            <p class="auth-subtitle">Reset your patient account password securely with a one-time code sent to your registered email.</p>

            <?php flash_message(); ?>

            <div class="auth-stage">
                <strong>Reset flow</strong>
                <div class="auth-stage-list">
                    <div class="auth-stage-item <?= $stage === 'email' ? 'active' : '' ?>">1. Email confirm</div>
                    <div class="auth-stage-item <?= $stage === 'otp' ? 'active' : '' ?>">2. OTP verify</div>
                    <div class="auth-stage-item <?= $stage === 'password' ? 'active' : '' ?>">3. New password</div>
                </div>
            </div>

            <?php if ($stage === 'email'): ?>
                <form class="auth-form" method="post" autocomplete="on">
                    <?= csrf_field('patient_reset') ?>
                    <div>
                        <label class="auth-label" for="email">Registered email address</label>
                        <input id="email" type="email" name="email" placeholder="example@domain.com" required>
                    </div>

                    <div class="auth-note">
                        The OTP will only be sent to the email address saved with your patient registration.
                    </div>

                    <button class="auth-button" type="submit" name="send_reset_otp">Send OTP</button>
                </form>
            <?php elseif ($stage === 'otp'): ?>
                <div class="auth-summary">
                    <strong>Email:</strong> <?= htmlspecialchars($maskedEmail, ENT_QUOTES, 'UTF-8') ?><br>
                    <strong>Patient ID:</strong> <?= htmlspecialchars((string) ($_SESSION['password_reset_patient'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') ?>
                </div>

                <form class="auth-form" method="post" autocomplete="one-time-code">
                    <?= csrf_field('patient_reset') ?>
                    <div>
                        <label class="auth-label" for="otp">6-digit OTP</label>
                        <input id="otp" type="text" name="otp" inputmode="numeric" maxlength="6" placeholder="Enter OTP" required>
                    </div>

                    <button class="auth-button" type="submit" name="verify_reset_otp">Verify OTP</button>
                </form>

                <div class="auth-links">
                    <form method="post">
                        <?= csrf_field('patient_reset') ?>
                        <button class="auth-button secondary" type="submit" name="resend_reset_otp">Resend OTP</button>
                    </form>
                    <form method="post">
                        <?= csrf_field('patient_reset') ?>
                        <button class="auth-button secondary" type="submit" name="start_over">Change Email</button>
                    </form>
                </div>
            <?php else: ?>
                <div class="auth-summary">
                    OTP verified for <strong><?= htmlspecialchars($maskedEmail, ENT_QUOTES, 'UTF-8') ?></strong>. Set your new password below.
                </div>

                <form class="auth-form" method="post" autocomplete="new-password">
                    <?= csrf_field('patient_reset') ?>
                    <div>
                        <label class="auth-label" for="password">New password</label>
                        <input id="password" type="password" name="password" placeholder="Min 8 chars, uppercase, lowercase, number" required>
                    </div>

                    <div>
                        <label class="auth-label" for="confirm_password">Confirm password</label>
                        <input id="confirm_password" type="password" name="confirm_password" placeholder="Re-enter password" required>
                    </div>

                    <button class="auth-button" type="submit" name="update_password">Update Password</button>
                </form>
            <?php endif; ?>

            <div class="auth-meta">
                Remembered your password? <a href="<?= htmlspecialchars(auth_url('/login'), ENT_QUOTES, 'UTF-8') ?>">Back to patient login</a>
            </div>
        </div>
    </section>

    <aside class="auth-hero">
        <div class="auth-hero-content">
            <div class="auth-kicker">Secure account recovery</div>
            <h2>Fast password reset, without reception follow-up.</h2>
            <p>Email-based OTP verification ensures only the registered patient can recover account access.</p>

            <ul class="auth-feature-list">
                <li>
                    <strong>Registered email validation</strong>
                    <span>Reset requests are accepted only for registered patient email addresses.</span>
                </li>
                <li>
                    <strong>Time-bound OTP verification</strong>
                    <span>The OTP expires in 10 minutes and resend requests are rate-limited.</span>
                </li>
                <li>
                    <strong>Strong password policy</strong>
                    <span>Your new password must meet the same security rules used for patient sign-in.</span>
                </li>
            </ul>
        </div>
    </aside>
</div>
</body>
</html>
