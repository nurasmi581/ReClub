<?php
function reclub_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new LogicException("CSRF token requires an active session.");
    }

    $token = $_SESSION["reclub_csrf_token"] ?? null;
    if (!is_string($token) || preg_match("/\\A[a-f0-9]{64}\\z/", $token) !== 1) {
        $token = bin2hex(random_bytes(32));
        $_SESSION["reclub_csrf_token"] = $token;
    }

    return $token;
}

function reclub_validate_csrf_token($submittedToken): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE || !is_string($submittedToken)) {
        return false;
    }

    $sessionToken = $_SESSION["reclub_csrf_token"] ?? null;
    return is_string($sessionToken)
        && preg_match("/\\A[a-f0-9]{64}\\z/", $sessionToken) === 1
        && hash_equals($sessionToken, $submittedToken);
}
