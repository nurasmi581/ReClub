
<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();

require_once __DIR__ . "/reclub_lib.php";

// Memastikan pengguna sudah login
reclub_require_login();

// Memastikan permintaan menggunakan POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: reclub.php");
    exit;
}

if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
    http_response_code(403);
    exit("Permintaan ditolak karena token keamanan tidak valid.");
}

$id_pengguna = (int) $_SESSION["user_id"];

$id_aktivitas = filter_input(
    INPUT_POST,
    "activity_id",
    FILTER_VALIDATE_INT
);

if ($id_aktivitas === false || $id_aktivitas === null || $id_aktivitas <= 0) {
    header("Location: reclub.php");
    exit;
}

// Menyimpan pengajuan dan seluruh pemberitahuan secara atomik.
$transactionStarted = false;
try {
    mysqli_begin_transaction($conn);
    $transactionStarted = true;

    $stmt = mysqli_prepare($conn, "
        SELECT id_aktivitas, id_host, judul, status
        FROM aktivitas
        WHERE id_aktivitas = ?
        FOR UPDATE
    ");
    mysqli_stmt_bind_param($stmt, "i", $id_aktivitas);
    mysqli_stmt_execute($stmt);
    $aktivitas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$aktivitas || $aktivitas["status"] !== "Aktif") {
        throw new DomainException("Aktivitas tidak tersedia untuk permintaan bergabung.");
    }

    if ((int) $aktivitas["id_host"] === $id_pengguna) {
        throw new DomainException(
            "Kamu adalah Host aktivitas ini dan tidak perlu mengajukan permintaan bergabung."
        );
    }

    $stmt = mysqli_prepare($conn, "
        SELECT id_peserta, status
        FROM peserta_aktivitas
        WHERE id_aktivitas = ? AND id_pengguna = ?
        FOR UPDATE
    ");
    mysqli_stmt_bind_param($stmt, "ii", $id_aktivitas, $id_pengguna);
    mysqli_stmt_execute($stmt);
    $peserta = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if ($peserta && $peserta["status"] === "Menunggu") {
        throw new DomainException("Permintaan kamu masih menunggu persetujuan Host.");
    }

    if ($peserta && $peserta["status"] === "Diterima") {
        throw new DomainException("Kamu sudah diterima sebagai peserta aktivitas ini.");
    }

    if ($peserta && $peserta["status"] === "Ditolak") {
        $stmt = mysqli_prepare($conn, "
            UPDATE peserta_aktivitas
            SET status = 'Menunggu',
                waktu_bergabung = CURRENT_TIMESTAMP
            WHERE id_peserta = ?
              AND id_aktivitas = ?
              AND id_pengguna = ?
              AND status = 'Ditolak'
        ");
        mysqli_stmt_bind_param(
            $stmt,
            "iii",
            $peserta["id_peserta"],
            $id_aktivitas,
            $id_pengguna
        );
        mysqli_stmt_execute($stmt);
        $updated = mysqli_stmt_affected_rows($stmt) === 1;
        mysqli_stmt_close($stmt);

        if (!$updated) {
            throw new DomainException("Permintaan tidak dapat diajukan kembali.");
        }
    } else {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO peserta_aktivitas
                (id_aktivitas, id_pengguna, status)
            VALUES (?, ?, 'Menunggu')
        ");
        mysqli_stmt_bind_param($stmt, "ii", $id_aktivitas, $id_pengguna);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
    }

    $stmt = mysqli_prepare($conn, "
        SELECT nama_pengguna
        FROM pengguna
        WHERE id_pengguna = ?
    ");
    mysqli_stmt_bind_param($stmt, "i", $id_pengguna);
    mysqli_stmt_execute($stmt);
    $pengguna = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$pengguna) {
        throw new DomainException("Akun pengguna tidak ditemukan.");
    }

    $judul_host = "Permintaan Bergabung Baru";
    $isi_host = $pengguna["nama_pengguna"] .
        " mengajukan permintaan bergabung pada aktivitas " .
        $aktivitas["judul"] . ".";
    $jenis_host = "permintaan_bergabung";

    $stmt = mysqli_prepare($conn, "
        INSERT INTO notifikasi
            (id_pengguna, judul, isi_notifikasi, jenis)
        VALUES (?, ?, ?, ?)
    ");
    mysqli_stmt_bind_param(
        $stmt,
        "isss",
        $aktivitas["id_host"],
        $judul_host,
        $isi_host,
        $jenis_host
    );
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    $judul_pengguna = "Permintaan Berhasil Dikirim";
    $isi_pengguna = "Permintaan bergabung pada aktivitas " .
        $aktivitas["judul"] .
        " berhasil dikirim. Menunggu persetujuan Host.";
    $jenis_pengguna = "status_permohonan";

    $stmt = mysqli_prepare($conn, "
        INSERT INTO notifikasi
            (id_pengguna, judul, isi_notifikasi, jenis)
        VALUES (?, ?, ?, ?)
    ");
    mysqli_stmt_bind_param(
        $stmt,
        "isss",
        $id_pengguna,
        $judul_pengguna,
        $isi_pengguna,
        $jenis_pengguna
    );
    mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);

    mysqli_commit($conn);
    $transactionStarted = false;
    $_SESSION["pesan_reclub"] =
        "Permintaan bergabung berhasil dikirim. Menunggu persetujuan Host.";
} catch (DomainException $e) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }
    $_SESSION["pesan_reclub"] = $e->getMessage();
} catch (Throwable $e) {
    if ($transactionStarted) {
        mysqli_rollback($conn);
    }
    error_log("Gagal menyimpan pengajuan bergabung: " . $e->getMessage());
    $_SESSION["pesan_reclub"] =
        "Permintaan bergabung gagal diproses. Silakan coba kembali.";
}

header("Location: reclub.php");
exit;

