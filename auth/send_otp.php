<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/mailer.php';

function otp_app_root() {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/auth/send_otp.php');
    $appRoot = rtrim(str_replace('\\', '/', dirname(dirname($scriptName))), '/');
    return $appRoot === '/' ? '' : $appRoot;
}

function otp_url($path) {
    return otp_app_root() . $path;
}

function otp_redirect_login($sent = false) {
    $target = otp_url('/login');
    if ($sent) {
        $target .= '?otpSent=1';
    }
    header('Location: ' . $target);
    exit;
}

function otp_send_login_mail($recipientEmail, $recipientName, $otpCode) {
    $safeName = htmlspecialchars($recipientName ?: 'Patient', ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');

    $subject = 'AyurVedam Login OTP';
    $htmlBody = '
        <div style="font-family:Poppins,Arial,sans-serif;background:#f4f8f6;padding:24px;color:#17332d;">
            <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:18px;padding:32px;border:1px solid #e4efeb;">
                <p style="margin:0 0 8px;color:#0f6b5b;font-size:12px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;">AyurVedam Secure Login</p>
                <h2 style="margin:0 0 12px;font-size:28px;color:#17332d;">Your login verification code</h2>
                <p style="margin:0 0 18px;line-height:1.7;">Hello ' . $safeName . ', use the OTP below to sign in to your AyurVedam patient account.</p>
                <div style="margin:20px 0;padding:18px;border-radius:16px;background:#eff8f5;border:1px solid #cbe5dc;text-align:center;">
                    <div style="font-size:13px;color:#45645d;margin-bottom:8px;">One-time password</div>
                    <div style="font-size:34px;font-weight:700;letter-spacing:0.18em;color:#0a4e43;">' . $safeOtp . '</div>
                </div>
                <p style="margin:0;line-height:1.7;">This OTP is valid for 10 minutes. If you did not request login, ignore this email.</p>
            </div>
        </div>';
    $plainBody = "AyurVedam Login OTP\n\nHello {$recipientName},\nYour login OTP is {$otpCode}.\nIt is valid for 10 minutes.\nIf you did not request login, ignore this email.";

    return send_ayurvedam_mail($recipientEmail, $recipientName, $subject, $htmlBody, $plainBody);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    otp_redirect_login();
}

if (!csrf_valid($_POST['csrf_token'] ?? '', 'patient_auth')) {
    http_response_code(403);
    exit('Your OTP request form expired. Reload the page and try again.');
}

$email = trim($_POST['email'] ?? '');
$mobileInput = preg_replace('/\D+/', '', trim($_POST['mobile'] ?? ''));

$_SESSION['login_mode'] = 'otp';
$_SESSION['otp_email'] = $email;
$_SESSION['otp_mobile'] = trim($_POST['mobile'] ?? '');

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['error'] = 'Please enter a valid registered email address.';
    otp_redirect_login();
}

if ($mobileInput === '' || strlen($mobileInput) < 7 || strlen($mobileInput) > 15) {
    $_SESSION['error'] = 'Please enter a valid registered mobile number.';
    otp_redirect_login();
}

$stmt = mysqli_prepare(
    $conn,
    "SELECT * FROM patients
     WHERE LOWER(email) = LOWER(TRIM(?))
       AND REPLACE(REPLACE(REPLACE(phone, '+', ''), ' ', ''), '-', '') LIKE CONCAT('%', ?, '%')
     LIMIT 1"
);

if (!$stmt) {
    $_SESSION['error'] = 'Unable to process the OTP request right now. Please try again.';
    otp_redirect_login();
}

mysqli_stmt_bind_param($stmt, 'ss', $email, $mobileInput);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$user = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($stmt);

if (!$user) {
    $_SESSION['error'] = 'No patient account matches that registered email and mobile number.';
    otp_redirect_login();
}

$isApproved = true;
if (array_key_exists('approval_status', $user)) {
    $isApproved = strtolower(trim((string) $user['approval_status'])) === 'approved';
} elseif (array_key_exists('status', $user)) {
    $isApproved = (string) $user['status'] === '1';
} elseif (array_key_exists('is_approved', $user)) {
    $isApproved = (string) $user['is_approved'] === '1';
}

if (!$isApproved) {
    $_SESSION['error'] = 'Your registration is pending reception approval.';
    otp_redirect_login();
}

$otpCode = (string) random_int(100000, 999999);
$sent = otp_send_login_mail($user['email'], $user['name'] ?? 'Patient', $otpCode);

if (!$sent) {
    $_SESSION['error'] = 'OTP email could not be sent. Please check your PHPMailer SMTP settings.';
    otp_redirect_login();
}

$_SESSION['otp'] = $otpCode;
$_SESSION['otp_expiry'] = time() + 600;
$_SESSION['otp_user_id'] = $user['ayur_id'] ?? '';
$_SESSION['otp_user_name'] = $user['name'] ?? '';
$_SESSION['otp_user_phone'] = $user['phone'] ?? '';
$_SESSION['success'] = 'A login OTP has been sent to your registered email address.';

header('Location: ' . otp_url('/verify-otp'));
exit;
