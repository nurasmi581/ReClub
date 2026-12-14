<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$transactionStarted = false;

try {
    reclub_require_login();

    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        header("Location: reclub.php#aktivitas-saya");
        exit;
    }

    if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
        http_response_code(403);
        exit("Permintaan ditolak karena token keamanan tidak valid.");
    }

    $activityId = filter_var(
        $_POST["id_aktivitas"] ?? null,
        FILTER_VALIDATE_INT
    );
    if ($activityId === false || $activityId === null || $activityId <= 0) {
        throw new DomainException("Aktivitas tidak valid.");
    }

    $rating = filter_var($_POST["rating"] ?? null, FILTER_VALIDATE_INT);
    if ($rating === false || $rating === null || $rating < 1 || $rating > 5) {
        throw new DomainException("Pilih rating antara 1 sampai 5.");
    }

    $commentInput = $_POST["komentar"] ?? "";
    if (!is_string($commentInput)) {
        throw new DomainException("Komentar tidak valid.");
    }

    $comment = trim($commentInput);
    if (strlen($comment) > 65535) {
        throw new DomainException("Komentar melebihi kapasitas penyimpanan.");
    }
    if ($comment === "") {
        $comment = null;
    }

    $userId = (int) $_SESSION["user_id"];
    mysqli_begin_transaction($conn);
    $transactionStarted = true;

    $stmt_eligibility = mysqli_prepare($conn, "
        SELECT a.id_host, a.status AS status_aktivitas,
               p.status AS status_peserta, u.status AS status_pengguna
        FROM aktivitas a
        JOIN peserta_aktivitas p
          ON p.id_aktivitas = a.id_aktivitas
        JOIN pengguna u
          ON u.id_pengguna = p.id_pengguna
        WHERE a.id_aktivitas = ?
          AND p.id_pengguna = ?
        FOR UPDATE
    ");
    mysqli_stmt_bind_param($stmt_eligibility, "ii", $activityId, $userId);
    mysqli_stmt_execute($stmt_eligibility);
    $eligibility = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_eligibility));
    mysqli_stmt_close($stmt_eligibility);

    if (
        !$eligibility
        || $eligibility["status_pengguna"] !== "Aktif"
        || $eligibility["status_peserta"] !== "Diterima"
        || $eligibility["status_aktivitas"] !== "Selesai"
        || (int) $eligibility["id_host"] === $userId
    ) {
        throw new DomainException(
            "Ulasan hanya dapat dikirim oleh peserta yang diterima setelah aktivitas selesai."
        );
    }

    // The locked participant row serializes submissions for this activity and user.
    $stmt_existing_review = mysqli_prepare($conn, "
        SELECT id_ulasan
        FROM ulasan
        WHERE id_aktivitas = ?
          AND id_penilai = ?
          AND id_dinilai = ?
        LIMIT 1
    ");
    $hostId = (int) $eligibility["id_host"];
    mysqli_stmt_bind_param(
        $stmt_existing_review,
        "iii",
        $activityId,
        $userId,
        $hostId
    );
    mysqli_stmt_execute($stmt_existing_review);
    $existingReview = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_existing_review));
    mysqli_stmt_close($stmt_existing_review);

    if ($existingReview) {
        throw new DomainException("Kamu sudah memberikan ulasan untuk aktivitas ini.");
    }

    $stmt_insert_review = mysqli_prepare($conn, "
        INSERT INTO ulasan (
            id_aktivitas, id_penilai, id_dinilai, rating, komentar
        ) VALUES (?, ?, ?, ?, ?)
    ");
    mysqli_stmt_bind_param(
        $stmt_insert_review,
        "iiiis",
        $activityId,
        $userId,
        $hostId,
        $rating,
        $comment
    );
    mysqli_stmt_execute($stmt_insert_review);
    mysqli_stmt_close($stmt_insert_review);

    mysqli_commit($conn);
    $transactionStarted = false;

    $_SESSION["pesan_reclub"] = "Ulasan berhasil dikirim.";
    header("Location: reclub.php#aktivitas-saya");
    exit;
} catch (DomainException $exception) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }
    $_SESSION["pesan_reclub"] = $exception->getMessage();
    header("Location: reclub.php#aktivitas-saya");
    exit;
} catch (mysqli_sql_exception $exception) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }
    reclub_handle_database_failure($exception, "submit activity review");
}
