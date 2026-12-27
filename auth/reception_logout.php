<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/reception_auth.php';

unset(
    $_SESSION['reception_user_id'],
    $_SESSION['reception_username'],
    $_SESSION['reception_name'],
    $_SESSION['reception_email'],
    $_SESSION['reception_admin_handoff']
);

$_SESSION['success'] = 'Reception logged out.';
header('Location: ' . reception_url('/reception-login'));
exit;
