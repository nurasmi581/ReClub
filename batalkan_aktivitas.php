<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();

require_once __DIR__ . "/reclub_lib.php";
require_once __DIR__ . "/reclub_activity_helpers.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

reclub_require_login();

if (($_SERVER["REQUEST_METHOD"] ?? "") !== "POST") {
    header("Location: dashboard_host.php", true, 303);
    exit;
}

if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
    http_response_code(403);
    exit("Permintaan ditolak karena token keamanan tidak valid.");
}

$hostId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
$rawActivityId = $_POST["id_aktivitas"] ?? null;
$activityId = is_scalar($rawActivityId)
    ? filter_var((string) $rawActivityId, FILTER_VALIDATE_INT)
    : false;
if (
    $hostId === false
    || $hostId <= 0
    || $activityId === false
    || $activityId <= 0
) {
    $_SESSION["host_activity_notice"] = [
        "type" => "error",
        "message" => "Aktivitas tidak ditemukan.",
    ];
    header("Location: dashboard_host.php", true, 303);
    exit;
}
$hostId = (int) $hostId;
$activityId = (int) $activityId;

$transactionStarted = false;
try {
    mysqli_begin_transaction($conn);
    $transactionStarted = true;

    $activityStmt = mysqli_prepare(
        $conn,
        "SELECT id_aktivitas, judul, status
         FROM aktivitas
         WHERE id_aktivitas = ? AND id_host = ?
         FOR UPDATE"
    );
    mysqli_stmt_bind_param($activityStmt, "ii", $activityId, $hostId);
    mysqli_stmt_execute($activityStmt);
    $activity = mysqli_fetch_assoc(mysqli_stmt_get_result($activityStmt));
    mysqli_stmt_close($activityStmt);

    if (!$activity) {
        throw new DomainException("Aktivitas tidak ditemukan atau bukan milik Anda.");
    }
    if ($activity["status"] !== "Aktif") {
        throw new DomainException("Aktivitas sudah tidak aktif dan tidak dapat dibatalkan lagi.");
    }

    $updateStmt = mysqli_prepare(
        $conn,
        "UPDATE aktivitas
         SET status = 'Dibatalkan'
         WHERE id_aktivitas = ? AND id_host = ? AND status = 'Aktif'"
    );
    mysqli_stmt_bind_param($updateStmt, "ii", $activityId, $hostId);
    mysqli_stmt_execute($updateStmt);
    $updated = mysqli_stmt_affected_rows($updateStmt) === 1;
    mysqli_stmt_close($updateStmt);
    if (!$updated) {
        throw new DomainException("Aktivitas sudah tidak aktif dan tidak dapat dibatalkan lagi.");
    }

    reclub_activity_notify_participants(
        $conn,
        $activityId,
        "Aktivitas Dibatalkan",
        "Host membatalkan aktivitas \"" . $activity["judul"]
            . "\". Riwayat permintaan dan status peserta tetap tersimpan.",
        "aktivitas_dibatalkan"
    );

    mysqli_commit($conn);
    $transactionStarted = false;
    $_SESSION["host_activity_notice"] = [
        "type" => "success",
        "message" => "Aktivitas berhasil dibatalkan. Peserta terkait telah diberi notifikasi.",
    ];
} catch (DomainException $exception) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }
    $_SESSION["host_activity_notice"] = [
        "type" => "error",
        "message" => $exception->getMessage(),
    ];
} catch (Throwable $exception) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }
    error_log("ReClub cancel activity failed: " . $exception->getMessage());
    $_SESSION["host_activity_notice"] = [
        "type" => "error",
        "message" => "Aktivitas gagal dibatalkan. Silakan coba kembali.",
    ];
}

header("Location: dashboard_host.php", true, 303);
exit;
