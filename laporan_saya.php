<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
reclub_require_login();

$userId = (int) $_SESSION["user_id"];
$pageValue = $_GET["halaman"] ?? null;
$page = is_scalar($pageValue)
    ? filter_var((string) $pageValue, FILTER_VALIDATE_INT)
    : false;
$page = $page !== false && $page > 0 ? $page : 1;
$pageSize = 20;

try {
    $countStmt = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total FROM laporan WHERE id_pelapor = ?"
    );
    mysqli_stmt_bind_param($countStmt, "i", $userId);
    mysqli_stmt_execute($countStmt);
    $countRow = mysqli_fetch_assoc(mysqli_stmt_get_result($countStmt));
    mysqli_stmt_close($countStmt);
    $reportTotal = (int) $countRow["total"];
    $pageCount = max(1, (int) ceil($reportTotal / $pageSize));
    $page = min($page, $pageCount);
    $offset = ($page - 1) * $pageSize;

    $reportsStmt = mysqli_prepare($conn, "
        SELECT l.id_laporan, l.judul, l.isi_laporan, l.status,
               l.tanggapan_admin, l.dibuat_pada,
               target.nama_pengguna AS nama_dilaporkan,
               activity.judul AS judul_aktivitas
        FROM laporan l
        LEFT JOIN pengguna target ON target.id_pengguna = l.id_dilaporkan
        LEFT JOIN aktivitas activity ON activity.id_aktivitas = l.id_aktivitas
        WHERE l.id_pelapor = ?
        ORDER BY l.dibuat_pada DESC, l.id_laporan DESC
        LIMIT ? OFFSET ?
    ");
    mysqli_stmt_bind_param($reportsStmt, "iii", $userId, $pageSize, $offset);
    mysqli_stmt_execute($reportsStmt);
    $reports = mysqli_stmt_get_result($reportsStmt);
    mysqli_stmt_close($reportsStmt);
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "load user's reports");
}

$reportSubmitted = ($_GET["terkirim"] ?? null) === "1";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Saya - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <link rel="stylesheet" href="reclub.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="reclub.php">
        <img class="brand-logo" src="ReClub%20Sports%20Community%20Logo.png" alt="ReClub">
    </a>
    <nav class="topnav" aria-label="Navigasi laporan">
        <a href="reclub.php">Dashboard Pengguna</a>
    </nav>
</header>
<main class="container">
    <section class="panel">
        <div class="section-heading">
            <div>
                <span class="eyebrow">AKUN ReClub</span>
                <h1>Laporan Saya</h1>
            </div>
            <a class="button secondary" href="reclub.php">Kembali</a>
        </div>
        <?php if ($reportSubmitted): ?>
            <div class="message" role="status">Laporan berhasil dikirim dan menunggu peninjauan Admin.</div>
        <?php endif; ?>
        <?php if (mysqli_num_rows($reports) === 0): ?>
            <p>Belum ada laporan yang dikirim.</p>
        <?php else: ?>
            <div class="activity-grid">
                <?php while ($report = mysqli_fetch_assoc($reports)): ?>
                    <article class="activity-card">
                        <div class="activity-body">
                            <span class="activity-badge"><?= htmlspecialchars((string) $report["status"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></span>
                            <h2><?= htmlspecialchars((string) $report["judul"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></h2>
                            <p>
                                <?php if ($report["nama_dilaporkan"] !== null): ?>
                                    Pengguna dilaporkan: <?= htmlspecialchars((string) $report["nama_dilaporkan"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
                                <?php elseif ($report["judul_aktivitas"] !== null): ?>
                                    Aktivitas: <?= htmlspecialchars((string) $report["judul_aktivitas"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
                                <?php else: ?>
                                    Target tidak lagi tersedia.
                                <?php endif; ?>
                            </p>
                            <small><?= htmlspecialchars((string) $report["dibuat_pada"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></small>
                            <details>
                                <summary>Lihat detail laporan dan tanggapan</summary>
                                <h3>Isi laporan</h3>
                                <p><?= nl2br(htmlspecialchars((string) $report["isi_laporan"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8")) ?></p>
                                <h3>Tanggapan Admin</h3>
                                <p><?= $report["tanggapan_admin"] === null || $report["tanggapan_admin"] === "" ? "Belum ada tanggapan." : nl2br(htmlspecialchars((string) $report["tanggapan_admin"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8")) ?></p>
                            </details>
                        </div>
                    </article>
                <?php endwhile; ?>
            </div>
            <?php if ($pageCount > 1): ?>
                <nav class="hero-actions" aria-label="Halaman laporan">
                    <?php if ($page > 1): ?>
                        <a class="button secondary" href="laporan_saya.php?halaman=<?= $page - 1 ?>">Sebelumnya</a>
                    <?php endif; ?>
                    <span>Halaman <?= (int) $page ?> dari <?= (int) $pageCount ?></span>
                    <?php if ($page < $pageCount): ?>
                        <a class="button secondary" href="laporan_saya.php?halaman=<?= $page + 1 ?>">Berikutnya</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
