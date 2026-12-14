<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
$pesan = $_SESSION["pesan_peserta"] ?? "";
unset($_SESSION["pesan_peserta"]);

require_once __DIR__ . "/reclub_lib.php";

reclub_require_login();
$csrfToken = reclub_csrf_token();

$id_pengguna = (int) $_SESSION["user_id"];

$id_aktivitas = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id_aktivitas) {
    header("Location: reclub.php");
    exit;
}

// Memastikan aktivitas milik Host yang sedang login
$stmt = mysqli_prepare($conn, "
    SELECT id_aktivitas, judul, kapasitas_peserta, status
    FROM aktivitas
    WHERE id_aktivitas = ? AND id_host = ?
");

mysqli_stmt_bind_param($stmt, "ii", $id_aktivitas, $id_pengguna);
mysqli_stmt_execute($stmt);

$aktivitas = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$aktivitas) {
    die("Aktivitas tidak ditemukan atau bukan milik Anda.");
}

// Mengambil daftar peserta aktivitas
$stmt = mysqli_prepare($conn, "
    SELECT p.id_peserta, p.id_pengguna, p.status, p.waktu_bergabung,
           u.nama_pengguna
    FROM peserta_aktivitas p
    JOIN pengguna u ON u.id_pengguna = p.id_pengguna
    WHERE p.id_aktivitas = ?
    ORDER BY p.waktu_bergabung DESC
");

mysqli_stmt_bind_param($stmt, "i", $id_aktivitas);
mysqli_stmt_execute($stmt);

$peserta = mysqli_stmt_get_result($stmt);

$stmt_summary = mysqli_prepare($conn, "
    SELECT
        COUNT(CASE WHEN status = 'Diterima' THEN id_peserta END) AS diterima,
        COUNT(CASE WHEN status = 'Menunggu' THEN id_peserta END) AS menunggu,
        COUNT(CASE WHEN status = 'Ditolak' THEN id_peserta END) AS ditolak
    FROM peserta_aktivitas
    WHERE id_aktivitas = ?
");
mysqli_stmt_bind_param($stmt_summary, "i", $id_aktivitas);
mysqli_stmt_execute($stmt_summary);
$ringkasan = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_summary));
mysqli_stmt_close($stmt_summary);
$jumlahPeserta = mysqli_num_rows($peserta);
$pesanSukses = in_array(
    $pesan,
    ["Peserta berhasil diterima.", "Permintaan peserta berhasil ditolak."],
    true
);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Peserta - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <link rel="stylesheet" href="reclub.css">
</head>
<body>

<main class="participant-page">
    <a class="participant-back-link" href="dashboard_host.php">
        <span aria-hidden="true">&larr;</span> Kembali ke Dashboard Host
    </a>

    <header class="participant-header">
        <span class="eyebrow">RUANG KELOLA HOST</span>
        <h1>Kelola Peserta</h1>
        <p>Pantau permintaan bergabung dan status peserta aktivitasmu.</p>
    </header>

    <?php if ($pesan !== ""): ?>
        <div class="participant-notice <?= $pesanSukses ? "is-success" : "is-error" ?>"
             role="<?= $pesanSukses ? "status" : "alert" ?>">
            <?= htmlspecialchars($pesan, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
        </div>
    <?php endif; ?>

    <?php if ($aktivitas["status"] === "Dibatalkan"): ?>
        <div class="participant-notice is-error" role="status">
            Aktivitas ini Dibatalkan. Riwayat peserta tetap tersedia, tetapi permintaan tidak dapat diproses.
        </div>
    <?php elseif ($aktivitas["status"] !== "Aktif"): ?>
        <div class="participant-notice is-error" role="status">
            Aktivitas ini sudah tidak aktif. Riwayat peserta tetap tersedia, tetapi permintaan tidak dapat diproses.
        </div>
    <?php endif; ?>

    <section class="participant-summary-grid" aria-label="Ringkasan aktivitas dan peserta">
        <article class="participant-activity-summary">
            <span class="participant-summary-label">Aktivitas yang dikelola</span>
            <h2><?= htmlspecialchars($aktivitas["judul"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></h2>
            <span class="participant-capacity">
                Kapasitas <strong><?= (int) $aktivitas["kapasitas_peserta"] ?> peserta</strong>
            </span>
            <span class="participant-capacity">
                Status aktivitas <strong><?= htmlspecialchars($aktivitas["status"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></strong>
            </span>
        </article>

        <article class="participant-stat-card is-accepted">
            <span class="participant-stat-label">Diterima</span>
            <strong><?= (int) $ringkasan["diterima"] ?></strong>
            <span class="participant-stat-caption">peserta</span>
        </article>

        <article class="participant-stat-card is-pending">
            <span class="participant-stat-label">Menunggu</span>
            <strong><?= (int) $ringkasan["menunggu"] ?></strong>
            <span class="participant-stat-caption">permintaan</span>
        </article>

        <article class="participant-stat-card is-rejected">
            <span class="participant-stat-label">Ditolak</span>
            <strong><?= (int) $ringkasan["ditolak"] ?></strong>
            <span class="participant-stat-caption">permintaan</span>
        </article>
    </section>

    <section class="participant-list-section" aria-labelledby="participant-list-title">
        <div class="participant-list-heading">
            <div>
                <h2 id="participant-list-title">Daftar Peserta</h2>
                <p>Permintaan terbaru dan riwayat keputusan untuk aktivitas ini.</p>
            </div>
            <span class="participant-total"><?= $jumlahPeserta ?> peserta</span>
        </div>

        <?php if ($jumlahPeserta === 0): ?>
            <div class="participant-empty">
                <span class="participant-empty-mark" aria-hidden="true"></span>
                <strong>Belum ada permintaan bergabung</strong>
                <p>Pengajuan peserta akan muncul di sini saat seseorang ingin bergabung.</p>
            </div>
        <?php else: ?>
            <div class="participant-grid">
                <?php while ($row = mysqli_fetch_assoc($peserta)): ?>
                    <?php
                        $statusClass = "unknown";
                        if ($row["status"] === "Diterima") {
                            $statusClass = "accepted";
                        } elseif ($row["status"] === "Menunggu") {
                            $statusClass = "pending";
                        } elseif ($row["status"] === "Ditolak") {
                            $statusClass = "rejected";
                        }
                        $timestamp = strtotime($row["waktu_bergabung"]);
                        $waktuPermintaan = $timestamp === false
                            ? $row["waktu_bergabung"]
                            : date("d-m-Y H:i", $timestamp);
                    ?>
                    <article class="participant-card">
                        <div class="participant-card-heading">
                            <span class="participant-avatar" aria-hidden="true"></span>
                            <h3><?= htmlspecialchars($row["nama_pengguna"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></h3>
                            <span class="participant-status participant-status--<?= $statusClass ?>">
                                <?= htmlspecialchars($row["status"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
                            </span>
                        </div>

                        <div class="participant-request-time">
                            <span>Waktu permintaan</span>
                            <time><?= htmlspecialchars($waktuPermintaan, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></time>
                        </div>

                        <p class="participant-request-time">
                            <a class="button secondary" href="chat_aktivitas.php?id=<?= (int) $id_aktivitas ?>&amp;dengan=<?= (int) $row["id_pengguna"] ?>">Chat</a>
                        </p>

                        <?php if ($row["status"] === "Menunggu" && $aktivitas["status"] === "Aktif"): ?>
                            <form class="participant-actions" method="POST" action="proses_peserta.php">
                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                                <input type="hidden"
                                       name="id_peserta"
                                       value="<?= (int) $row["id_peserta"] ?>">
                                <input type="hidden"
                                       name="id_aktivitas"
                                       value="<?= (int) $id_aktivitas ?>">

                                <button class="button participant-action participant-action--accept"
                                        type="submit"
                                        name="aksi"
                                        value="terima">
                                    Terima
                                </button>
                                <button class="button participant-action participant-action--reject"
                                        type="submit"
                                        name="aksi"
                                        value="tolak">
                                    Tolak
                                </button>
                            </form>
                        <?php elseif ($row["status"] === "Menunggu"): ?>
                            <p class="participant-request-time">
                                Permintaan tetap tersimpan sebagai riwayat dan tidak dapat diproses karena aktivitas sudah tidak aktif.
                            </p>
                        <?php endif; ?>
                    </article>
                <?php endwhile; ?>
            </div>
        <?php endif; ?>
    </section>
</main>

</body>
</html>
