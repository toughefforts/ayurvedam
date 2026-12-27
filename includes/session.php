<?php
require_once __DIR__ . '/env.php';

if (session_status() === PHP_SESSION_NONE) {
    // Apply the configured cookie protections before PHP creates the session.
    $secureSetting = strtolower(trim((string) AyurVedamEnv::get('SESSION_SECURE', 'auto')));
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    $secureCookie = in_array($secureSetting, ['1', 'true', 'yes', 'on'], true)
        || ($secureSetting === 'auto' && $isHttps);
    $httpOnlySetting = strtolower(trim((string) AyurVedamEnv::get('SESSION_HTTP_ONLY', 'true')));
    $sameSite = ucfirst(strtolower(trim((string) AyurVedamEnv::get('SESSION_SAME_SITE', 'Lax'))));

    if (!in_array($sameSite, ['Lax', 'Strict', 'None'], true) || ($sameSite === 'None' && !$secureCookie)) {
        $sameSite = 'Lax';
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureCookie,
        'httponly' => in_array($httpOnlySetting, ['1', 'true', 'yes', 'on'], true),
        'samesite' => $sameSite,
    ]);
    session_start();
}

/* Flash Message Function */
function flash_message() {

    if (!empty($_SESSION['success'])) {
        // Check if this is a registration success message
        $isRegistrationSuccess = strpos($_SESSION['success'], 'Registration details sent successfully') !== false;
        $messageClass = $isRegistrationSuccess ? 'admin-flash-message success otp-notification' : 'admin-flash-message success';
        
        echo '<div class="' . $messageClass . '" id="flash-message">
                <div class="flash-icon">
                    <i class="fa-solid fa-' . ($isRegistrationSuccess ? 'envelope-open-text' : 'check-circle') . '"></i>
                </div>
                <div class="flash-content">
                    <h4>' . ($isRegistrationSuccess ? 'Registration Successful!' : 'Success!') . '</h4>
                    <p>' . htmlspecialchars($_SESSION['success']) . '</p>
                </div>
                <button class="flash-close" onclick="closeFlashMessage(event)">
                    <i class="fa-solid fa-times"></i>
                </button>
            </div>';
        unset($_SESSION['success']);
    }

    if (!empty($_SESSION['error'])) {
        echo '<div class="admin-flash-message error" id="flash-message">
                <div class="flash-icon">
                    <i class="fa-solid fa-exclamation-triangle"></i>
                </div>
                <div class="flash-content">
                    <h4>Error!</h4>
                    <p>' . htmlspecialchars($_SESSION['error']) . '</p>
                </div>
                <button class="flash-close" onclick="closeFlashMessage(event)">
                    <i class="fa-solid fa-times"></i>
                </button>
            </div>';
        unset($_SESSION['error']);
    }
    
    // Add JavaScript for close functionality
    echo '<script>
    function closeFlashMessage(event) {
        event.preventDefault();
        event.stopPropagation();
        const flashMessage = document.getElementById("flash-message");
        if (flashMessage) {
            flashMessage.style.animation = "fadeOut 0.3s ease-out forwards";
            setTimeout(() => {
                if (flashMessage && flashMessage.parentNode) {
                    flashMessage.parentNode.removeChild(flashMessage);
                }
            }, 300);
        }
    }
    
    // Auto-remove after 5 seconds for OTP notifications, 4 seconds for regular messages
    const timeout = document.querySelector(".otp-notification") ? 5000 : 4000;
    setTimeout(() => {
        closeFlashMessage(new Event("auto"));
    }, timeout);
    </script>';
}
