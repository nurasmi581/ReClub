<?php
function reclub_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (session_status() === PHP_SESSION_DISABLED) {
        throw new RuntimeException("PHP sessions are disabled.");
    }

    $httpsValue = $_SERVER["HTTPS"] ?? "";
    $isHttps = is_string($httpsValue)
        && $httpsValue !== ""
        && strtolower($httpsValue) !== "off"
        && $httpsValue !== "0";

    $settings = [
        "session.use_strict_mode" => "1",
        "session.cookie_httponly" => "1",
        "session.cookie_samesite" => "Lax",
        "session.cookie_secure" => $isHttps ? "1" : "0",
    ];

    foreach ($settings as $setting => $value) {
        if (ini_set($setting, $value) === false) {
            throw new RuntimeException("Unable to configure PHP session setting: " . $setting);
        }
    }

    if (!session_start()) {
        throw new RuntimeException("Unable to start PHP session.");
    }
}
