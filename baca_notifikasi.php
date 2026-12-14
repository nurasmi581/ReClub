<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();

require_once __DIR__ . "/reclub_lib.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    reclub_require_login();

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        header("Location: reclub.php#pemberitahuan");
        exit;
    }

    if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
        http_response_code(403);
        exit("Permintaan ditolak karena token keamanan tidak valid.");
    }

    $id_notifikasi = filter_input(INPUT_POST, "id_notifikasi", FILTER_VALIDATE_INT);
    if ($id_notifikasi === false || $id_notifikasi === null || $id_notifikasi <= 0) {
        $_SESSION["pesan_reclub"] = "Pemberitahuan tidak ditemukan atau sudah dibaca.";
        header("Location: reclub.php#pemberitahuan");
        exit;
    }

    $id_pengguna = (int) $_SESSION["user_id"];
    $stmt = mysqli_prepare($conn, "
        UPDATE notifikasi
        SET status = 'Sudah Dibaca'
        WHERE id_notifikasi = ?
          AND id_pengguna = ?
          AND status = 'Belum Dibaca'
    ");
    mysqli_stmt_bind_param($stmt, "ii", $id_notifikasi, $id_pengguna);
    mysqli_stmt_execute($stmt);
    $updated = mysqli_stmt_affected_rows($stmt) === 1;
    mysqli_stmt_close($stmt);

    $_SESSION["pesan_reclub"] = $updated
        ? "Pemberitahuan berhasil ditandai sudah dibaca."
        : "Pemberitahuan tidak ditemukan atau sudah dibaca.";

    header("Location: reclub.php#pemberitahuan");
    exit;
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "mark notification as read");
}
