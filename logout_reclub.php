<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();

require_once __DIR__ . "/reclub_csrf.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Logout hanya dapat dilakukan melalui POST.");
}

if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
    http_response_code(403);
    exit("Permintaan ditolak karena token keamanan tidak valid.");
}

$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $cookieParams = session_get_cookie_params();
    $cookieOptions = [
        "expires" => time() - 42000,
        "path" => $cookieParams["path"],
        "domain" => $cookieParams["domain"],
        "secure" => $cookieParams["secure"],
        "httponly" => $cookieParams["httponly"],
    ];
    if (!empty($cookieParams["samesite"])) {
        $cookieOptions["samesite"] = $cookieParams["samesite"];
    }
    setcookie(session_name(), "", $cookieOptions);
}
session_destroy();
header("Location: login_reclub.php", true, 303);
exit;
?>