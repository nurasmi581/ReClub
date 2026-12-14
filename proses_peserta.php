
<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();

require_once __DIR__ . "/reclub_lib.php";

reclub_require_login();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: reclub.php");
    exit;
}

if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
    http_response_code(403);
    exit("Permintaan ditolak karena token keamanan tidak valid.");
}

$id_pengguna = (int) $_SESSION["user_id"];
$id_peserta = filter_input(INPUT_POST, "id_peserta", FILTER_VALIDATE_INT);
$id_aktivitas = filter_input(INPUT_POST, "id_aktivitas", FILTER_VALIDATE_INT);
$aksi = $_POST["aksi"] ?? "";

if (!$id_peserta || !$id_aktivitas || !in_array($aksi, ["terima", "tolak"], true)) {
    header("Location: reclub.php");
    exit;
}

try {
    mysqli_begin_transaction($conn);

    // Memastikan aktivitas milik Host yang sedang login
    $stmt = mysqli_prepare($conn, "
        SELECT id_aktivitas, judul, kapasitas_peserta, status
        FROM aktivitas
        WHERE id_aktivitas = ? AND id_host = ?
        FOR UPDATE
    ");

    mysqli_stmt_bind_param($stmt, "ii", $id_aktivitas, $id_pengguna);
    mysqli_stmt_execute($stmt);

    $aktivitas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$aktivitas) {
        throw new DomainException("Aktivitas tidak ditemukan atau bukan milik Anda.");
    }

    if ($aktivitas["status"] !== "Aktif") {
        throw new DomainException("Aktivitas ini sudah tidak aktif dan permintaan peserta tidak dapat diproses.");
    }

    // Memeriksa apakah peserta adalah Host aktivitas
$stmt = mysqli_prepare($conn, "
    SELECT id_pengguna
    FROM peserta_aktivitas
    WHERE id_peserta = ?
      AND id_aktivitas = ?
");

mysqli_stmt_bind_param($stmt, "ii", $id_peserta, $id_aktivitas);
mysqli_stmt_execute($stmt);

$data_peserta = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if ($data_peserta && (int)$data_peserta["id_pengguna"] === $id_pengguna) {
    throw new DomainException("Host tidak dapat menerima permintaan dari akunnya sendiri.");
}

    // Memastikan peserta benar-benar meminta bergabung
    $stmt = mysqli_prepare($conn, "
        SELECT id_peserta
        FROM peserta_aktivitas
        WHERE id_peserta = ?
          AND id_aktivitas = ?
          AND status = 'Menunggu'
        FOR UPDATE
    ");

    mysqli_stmt_bind_param($stmt, "ii", $id_peserta, $id_aktivitas);
    mysqli_stmt_execute($stmt);

    $peserta = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    if (!$peserta) {
        throw new DomainException("Permintaan peserta tidak ditemukan atau sudah diproses.");
    }

    if ($aksi === "terima") {

        // Menghitung peserta yang sudah diterima
        $stmt = mysqli_prepare($conn, "
            SELECT COUNT(*) AS total
            FROM peserta_aktivitas
            WHERE id_aktivitas = ? AND status = 'Diterima'
        ");

        mysqli_stmt_bind_param($stmt, "i", $id_aktivitas);
        mysqli_stmt_execute($stmt);

        $hasil = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);

        if ((int)$hasil["total"] >= (int)$aktivitas["kapasitas_peserta"]) {
            throw new DomainException("Kapasitas peserta sudah penuh.");
        }

        $status = "Diterima";

    } else {
        $status = "Ditolak";
    }

    // Memperbarui status peserta
    $stmt = mysqli_prepare($conn, "
        UPDATE peserta_aktivitas
        SET status = ?
        WHERE id_peserta = ?
          AND id_aktivitas = ?
          AND status = 'Menunggu'
    ");

    mysqli_stmt_bind_param($stmt, "sii", $status, $id_peserta, $id_aktivitas);
    mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

// Membuat pemberitahuan untuk peserta
if ($aksi === "terima") {
    $judul_notifikasi = "Permintaan Bergabung Diterima";
    $isi_notifikasi = "Permintaan bergabung kamu pada aktivitas " .
        $aktivitas["judul"] .
        " telah diterima oleh Host.";
} else {
    $judul_notifikasi = "Permintaan Bergabung Ditolak";
    $isi_notifikasi = "Mohon maaf, permintaan bergabung kamu pada aktivitas " .
        $aktivitas["judul"] .
        " telah ditolak oleh Host.";
}

$jenis_notifikasi = "status_permohonan";

$id_penerima = (int) $data_peserta["id_pengguna"];

$stmt = mysqli_prepare($conn, "
    INSERT INTO notifikasi
        (id_pengguna, judul, isi_notifikasi, jenis)
    VALUES (?, ?, ?, ?)
");

mysqli_stmt_bind_param(
    $stmt,
    "isss",
    $id_penerima,
    $judul_notifikasi,
    $isi_notifikasi,
    $jenis_notifikasi
);

mysqli_stmt_execute($stmt);
mysqli_stmt_close($stmt);

mysqli_commit($conn);
    $_SESSION["pesan_peserta"] = $aksi === "terima"
        ? "Peserta berhasil diterima."
        : "Permintaan peserta berhasil ditolak.";

} catch (DomainException $e) {
    mysqli_rollback($conn);
    $_SESSION["pesan_peserta"] = $e->getMessage();
} catch (Throwable $e) {
    mysqli_rollback($conn);
    error_log("ReClub participant decision failed: " . $e->getMessage());
    $_SESSION["pesan_peserta"] = "Permintaan gagal diproses. Silakan coba kembali.";
}

header("Location: kelola_peserta.php?id=" . $id_aktivitas);
exit;
