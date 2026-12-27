<?php

require_once __DIR__ . '/session.php';

/** Return a stable, session-bound token for the requested form group. */
function csrf_token(string $scope = 'default'): string
{
    $scope = preg_replace('/[^a-z0-9_-]/i', '_', trim($scope)) ?: 'default';

    if (!isset($_SESSION['_csrf_tokens']) || !is_array($_SESSION['_csrf_tokens'])) {
        $_SESSION['_csrf_tokens'] = [];
    }

    if (empty($_SESSION['_csrf_tokens'][$scope])) {
        $_SESSION['_csrf_tokens'][$scope] = bin2hex(random_bytes(32));
    }

    return (string) $_SESSION['_csrf_tokens'][$scope];
}

/** Compare a submitted token in constant time and reject missing tokens. */
function csrf_valid($submittedToken, string $scope = 'default'): bool
{
    $scope = preg_replace('/[^a-z0-9_-]/i', '_', trim($scope)) ?: 'default';
    $expectedToken = (string) ($_SESSION['_csrf_tokens'][$scope] ?? '');
    $submittedToken = is_string($submittedToken) ? $submittedToken : '';

    return $expectedToken !== '' && $submittedToken !== '' && hash_equals($expectedToken, $submittedToken);
}

/** Render a token field without duplicating escaping rules in each form. */
function csrf_field(string $scope = 'default'): string
{
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrf_token($scope), ENT_QUOTES, 'UTF-8')
        . '">';
}
