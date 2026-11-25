<?php
session_start();
if (isset($_SESSION["user_id"])) {
    header("Location: reclub.php");
} else {
    header("Location: login_reclub.php");
}
exit;
