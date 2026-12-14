<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";
require_once __DIR__ . "/reclub_chat_helpers.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$transactionStarted = false;

try {
    reclub_require_login();

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        header("Location: reclub.php");
        exit;
    }

    if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
        http_response_code(403);
        exit("Permintaan ditolak karena token keamanan tidak valid.");
    }

    $activityId = filter_input(INPUT_POST, "id_aktivitas", FILTER_VALIDATE_INT);
    if ($activityId === false || $activityId === null || $activityId <= 0) {
        http_response_code(404);
        exit("Percakapan tidak tersedia.");
    }

    $userId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
    if ($userId === false || $userId === null || $userId <= 0) {
        reclub_clear_session();
        header("Location: login_reclub.php");
        exit;
    }

    mysqli_begin_transaction($conn);
    $transactionStarted = true;

    $access = reclub_chat_get_activity_access($conn, $activityId, $userId, true);
    if ($access === null) {
        mysqli_rollback($conn);
        $transactionStarted = false;
        http_response_code(403);
        exit("Chat tidak tersedia atau kamu tidak memiliki akses.");
    }

    if (!$access["can_send"]) {
        mysqli_rollback($conn);
        $transactionStarted = false;
        $_SESSION["reclub_chat_notice"] =
            "Aktivitas sudah selesai atau dibatalkan. Riwayat hanya dapat dibaca.";
        header("Location: chat_aktivitas.php?id=" . $activityId);
        exit;
    }

    $message = $_POST["isi_pesan"] ?? null;
    if (!is_string($message) || preg_match("//u", $message) !== 1) {
        mysqli_rollback($conn);
        $transactionStarted = false;
        $_SESSION["reclub_chat_notice"] = "Pesan tidak valid. Periksa kembali isi pesan.";
        header("Location: chat_aktivitas.php?id=" . $activityId);
        exit;
    }

    $message = trim($message);
    if ($message === "" || preg_match("/\\A[\\s\\p{Z}]*\\z/u", $message) === 1) {
        mysqli_rollback($conn);
        $transactionStarted = false;
        $_SESSION["reclub_chat_notice"] = "Pesan tidak boleh kosong.";
        header("Location: chat_aktivitas.php?id=" . $activityId);
        exit;
    }

    $messageLength = reclub_chat_message_length($message);
    if ($messageLength === null || $messageLength > 1000) {
        mysqli_rollback($conn);
        $transactionStarted = false;
        $_SESSION["reclub_chat_notice"] = "Pesan maksimal 1.000 karakter.";
        header("Location: chat_aktivitas.php?id=" . $activityId);
        exit;
    }

    if (!reclub_chat_consume_submission_token($_POST["submission_token"] ?? null, $activityId)) {
        mysqli_rollback($conn);
        $transactionStarted = false;
        $_SESSION["reclub_chat_notice"] =
            "Pengiriman sudah diproses atau formulir kedaluwarsa. Muat ulang halaman Chat.";
        header("Location: chat_aktivitas.php?id=" . $activityId);
        exit;
    }

    $stmt = mysqli_prepare(
        $conn,
        "INSERT INTO pesan (id_aktivitas, id_pengirim, isi_pesan)
         VALUES (?, ?, ?)"
    );
    mysqli_stmt_bind_param($stmt, "iis", $activityId, $userId, $message);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    mysqli_commit($conn);
    $transactionStarted = false;

    header("Location: chat_aktivitas.php?id=" . $activityId);
    exit;
} catch (mysqli_sql_exception $exception) {
    if (!empty($transactionStarted)) {
        mysqli_rollback($conn);
    }
    reclub_handle_database_failure($exception, "send activity chat message");
}
