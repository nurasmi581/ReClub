<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
header('Link: <assets/images/favicon-reclub.png>; rel="icon"; type="image/png"');
if (isset($_SESSION["user_id"])) {
    header("Location: reclub.php");
} else {
    header("Location: login_reclub.php");
}
exit;
