<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    reclub_require_login();
    $csrfToken = reclub_csrf_token();

    $search = trim($_GET["q"] ?? "");
    $sport = trim($_GET["sport"] ?? "");
    $categoryId = filter_input(INPUT_GET, "category", FILTER_VALIDATE_INT);
    $categoryId = $categoryId && $categoryId > 0 ? $categoryId : 0;

    $sql = "SELECT a.*, u.nama_pengguna AS nama_host,
        (SELECT COUNT(*) FROM ulasan r WHERE r.id_dinilai = a.id_host) AS host_jumlah_ulasan,
        (SELECT AVG(r.rating) FROM ulasan r WHERE r.id_dinilai = a.id_host) AS host_rata_rating,
        (SELECT COUNT(*) FROM peserta_aktivitas p
         WHERE p.id_aktivitas = a.id_aktivitas AND p.status = 'Diterima') AS jumlah_peserta
        FROM aktivitas a
        JOIN pengguna u ON u.id_pengguna = a.id_host
        WHERE a.status = 'Aktif'";
    $params = [];
    $types = "";

    if ($search !== "") {
        $sql .= " AND (a.judul LIKE CONCAT('%', ?, '%') OR a.lokasi LIKE CONCAT('%', ?, '%'))";
        $types .= "ss";
        $params[] = $search;
        $params[] = $search;
    }
    if ($sport !== "") {
        $sql .= " AND a.olahraga = ?";
        $types .= "s";
        $params[] = $sport;
    }
    if ($categoryId > 0) {
        $sql .= " AND a.id_kategori = ?";
        $types .= "i";
        $params[] = $categoryId;
    }
    $sql .= " ORDER BY a.tanggal_aktivitas ASC, a.waktu_mulai ASC";

    $stmt = mysqli_prepare($conn, $sql);
    if ($params) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    $activities = mysqli_stmt_get_result($stmt);

    $stmt_active_activity_count = mysqli_prepare(
        $conn,
        "SELECT COUNT(*) AS total FROM aktivitas WHERE status = 'Aktif'"
    );
    mysqli_stmt_execute($stmt_active_activity_count);
    $active_activity_count_row = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt_active_activity_count)
    );
    $active_activity_count = (int) $active_activity_count_row["total"];

    $username = $_SESSION["username"] ?? "Pengguna";
    $id_pengguna = (int) $_SESSION["user_id"];
    $is_admin = reclub_is_admin($conn);

    $stmt_host_activity = mysqli_prepare(
        $conn,
        "SELECT 1 FROM aktivitas WHERE id_host = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt_host_activity, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_host_activity);
    $is_host = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_host_activity)) !== null;
    mysqli_stmt_close($stmt_host_activity);

    $stmt_categories = mysqli_prepare($conn, "
    SELECT k.id_kategori, k.nama_olahraga,
           COUNT(a.id_aktivitas) AS jumlah_aktivitas
    FROM kategori_olahraga k
    LEFT JOIN aktivitas a
        ON a.id_kategori = k.id_kategori AND a.status = 'Aktif'
    WHERE k.status = 'Aktif'
    GROUP BY k.id_kategori, k.nama_olahraga
    ORDER BY k.nama_olahraga
");
    mysqli_stmt_execute($stmt_categories);
    $categories = mysqli_stmt_get_result($stmt_categories);

    $sports = mysqli_query($conn, "
    SELECT DISTINCT olahraga
    FROM aktivitas
    WHERE status = 'Aktif'
    ORDER BY olahraga
");

    $stmt_latest = mysqli_prepare($conn, "
    SELECT a.*, u.nama_pengguna AS nama_host,
           (SELECT COUNT(*) FROM ulasan r WHERE r.id_dinilai = a.id_host) AS host_jumlah_ulasan,
           (SELECT AVG(r.rating) FROM ulasan r WHERE r.id_dinilai = a.id_host) AS host_rata_rating,
                      (SELECT COUNT(*) FROM peserta_aktivitas p
            WHERE p.id_aktivitas = a.id_aktivitas AND p.status = 'Diterima') AS jumlah_peserta
    FROM aktivitas a
    JOIN pengguna u ON u.id_pengguna = a.id_host
    WHERE a.status = 'Aktif'
    ORDER BY a.dibuat_pada DESC
    LIMIT 6
");
    mysqli_stmt_execute($stmt_latest);
    $latest_activities = mysqli_stmt_get_result($stmt_latest);

    $stmt_my_activities = mysqli_prepare($conn, "
    SELECT a.*, u.nama_pengguna AS nama_host,
           (SELECT COUNT(*) FROM peserta_aktivitas p
            WHERE p.id_aktivitas = a.id_aktivitas AND p.status = 'Diterima') AS jumlah_peserta,
           (SELECT COUNT(*) FROM ulasan r
            WHERE r.id_aktivitas = a.id_aktivitas
              AND r.id_dinilai = a.id_host) AS jumlah_ulasan,
           (SELECT AVG(r.rating) FROM ulasan r
            WHERE r.id_aktivitas = a.id_aktivitas
              AND r.id_dinilai = a.id_host) AS rata_rating,
           CASE
               WHEN a.id_host = ? THEN 'Host'
               ELSE COALESCE(
                   (SELECT p.status FROM peserta_aktivitas p
                    WHERE p.id_aktivitas = a.id_aktivitas
                      AND p.id_pengguna = ?
                    LIMIT 1),
                   'Peserta'
               )
           END AS status_saya
    FROM aktivitas a
    JOIN pengguna u ON u.id_pengguna = a.id_host
    WHERE a.id_host = ?
       OR EXISTS (
           SELECT 1 FROM peserta_aktivitas p
           WHERE p.id_aktivitas = a.id_aktivitas
             AND p.id_pengguna = ?
       )
    ORDER BY a.tanggal_aktivitas DESC, a.waktu_mulai DESC
    LIMIT 6
");
    mysqli_stmt_bind_param(
        $stmt_my_activities,
        "iiii",
        $id_pengguna,
        $id_pengguna,
        $id_pengguna,
        $id_pengguna
    );
    mysqli_stmt_execute($stmt_my_activities);
    $my_activities = mysqli_stmt_get_result($stmt_my_activities);

    $stmt_pending_reviews = mysqli_prepare($conn, "
        SELECT a.id_aktivitas, a.judul, a.olahraga, a.tanggal_aktivitas,
               a.waktu_mulai, u.nama_pengguna AS nama_host
        FROM aktivitas a
        JOIN peserta_aktivitas p
          ON p.id_aktivitas = a.id_aktivitas
        JOIN pengguna u
          ON u.id_pengguna = a.id_host
        WHERE p.id_pengguna = ?
          AND p.status = 'Diterima'
          AND a.status = 'Selesai'
          AND a.id_host <> p.id_pengguna
          AND NOT EXISTS (
              SELECT 1
              FROM ulasan r
              WHERE r.id_aktivitas = a.id_aktivitas
                AND r.id_penilai = p.id_pengguna
                AND r.id_dinilai = a.id_host
          )
        ORDER BY a.tanggal_aktivitas DESC, a.id_aktivitas DESC
    ");
    mysqli_stmt_bind_param($stmt_pending_reviews, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_pending_reviews);
    $pending_reviews = mysqli_stmt_get_result($stmt_pending_reviews);

    $stmt_my_activity_count = mysqli_prepare($conn, "
    SELECT COUNT(*) AS total
    FROM aktivitas a
    WHERE a.id_host = ?
       OR EXISTS (
           SELECT 1 FROM peserta_aktivitas p
           WHERE p.id_aktivitas = a.id_aktivitas
             AND p.id_pengguna = ?
       )
");
    mysqli_stmt_bind_param(
        $stmt_my_activity_count,
        "ii",
        $id_pengguna,
        $id_pengguna
    );
    mysqli_stmt_execute($stmt_my_activity_count);
    $my_activity_count_row = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt_my_activity_count)
    );
    $my_activity_count = (int) $my_activity_count_row["total"];

    $pesan_reclub = $_SESSION["pesan_reclub"] ?? "";
    unset($_SESSION["pesan_reclub"]);

    $stmt_notifikasi = mysqli_prepare($conn, "
    SELECT id_notifikasi, judul, isi_notifikasi, jenis, status, dibuat_pada
    FROM notifikasi
    WHERE id_pengguna = ?
    ORDER BY dibuat_pada DESC
    LIMIT 10
");

    mysqli_stmt_bind_param($stmt_notifikasi, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_notifikasi);
    $notifikasi = mysqli_stmt_get_result($stmt_notifikasi);

    $stmt_unread_notifications = mysqli_prepare($conn, "
    SELECT COUNT(*) AS jumlah
    FROM notifikasi
    WHERE id_pengguna = ? AND status = 'Belum Dibaca'
");
    mysqli_stmt_bind_param($stmt_unread_notifications, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_unread_notifications);
    $unread_notification_row = mysqli_fetch_assoc(
        mysqli_stmt_get_result($stmt_unread_notifications)
    );
    $jumlah_notifikasi_belum_dibaca = (int) $unread_notification_row["jumlah"];
    mysqli_stmt_close($stmt_unread_notifications);
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "main dashboard data");
}

function reclub_category_icon(string $category): array
{
    $icons = [
        "bersepeda" => ["fa-person-biking", ""],
        "bola basket" => ["fa-basketball", "category-icon--hoop"],
        "bola tangan" => ["fa-hand", ""],
        "bola voli" => ["fa-volleyball", ""],
        "bulu tangkis" => ["fa-feather", ""],
        "futsal" => ["fa-shoe-prints", ""],
        "hiking" => ["fa-person-hiking", ""],
        "lari" => ["fa-person-running", ""],
        "pencak silat" => ["fa-hand-fist", ""],
        "renang" => ["fa-person-swimming", ""],
        "senam" => ["fa-person-rays", ""],
        "sepak bola" => ["fa-futbol", ""],
        "tenis" => ["fa-table-tennis-paddle-ball", ""],
        "tenis meja" => ["fa-circle-dot", ""],
        "tes reclub" => ["fa-vial", ""],
        "yoga" => ["fa-person-praying", ""],
    ];

    return $icons[strtolower(trim($category))] ?? ["fa-medal", ""];
}

function reclub_activity_directions_url(array $activity): ?string
{
    $latitude = $activity["lintang"] ?? null;
    $longitude = $activity["bujur"] ?? null;
    $coordinatesValid =
        is_numeric($latitude) &&
        is_numeric($longitude) &&
        (float) $latitude >= -90 &&
        (float) $latitude <= 90 &&
        (float) $longitude >= -180 &&
        (float) $longitude <= 180;

    if ($coordinatesValid) {
        $destination = trim((string) $latitude) . "," . trim((string) $longitude);
    } else {
        $location = $activity["lokasi"] ?? "";
        $destination = is_string($location) ? trim($location) : "";
    }

    if ($destination === "") {
        return null;
    }

    return "https://www.google.com/maps/dir/?api=1&destination="
        . rawurlencode($destination);
}

function reclub_render_activity_card(array $activity, int $id_pengguna, string $csrfToken, bool $is_user_activity = false): void
{
    $directionsUrl = reclub_activity_directions_url($activity);
    $isHost = (int) $activity["id_host"] === $id_pengguna;
    $canAccessChat = $is_user_activity
        && in_array($activity["status_saya"], ["Host", "Diterima"], true)
        && in_array($activity["status"], ["Aktif", "Selesai", "Dibatalkan"], true);
    $canChatHost = !$isHost
        && in_array($activity["status"], ["Aktif", "Selesai", "Dibatalkan"], true)
        && ($activity["status"] === "Aktif" || $is_user_activity);
    $chatLabel = $isHost ? "Chat" : "Chat Grup";
    ?>
    <article class="activity-card">
        <div class="activity-cover"><i class="fa-solid fa-person-running"></i></div>
        <div class="activity-body">
            <?php if ($is_user_activity): ?>
                <span class="activity-badge"><?= htmlspecialchars($activity["status_saya"]) ?></span>
            <?php endif; ?>
            <h3><?= htmlspecialchars($activity["judul"]) ?></h3>
            <div class="activity-details">
                <span><i class="fa-solid fa-volleyball"></i> <?= htmlspecialchars($activity["olahraga"]) ?></span>
                <span>
                    <i class="fa-solid fa-calendar"></i>
                    <?= htmlspecialchars(date("d M Y", strtotime($activity["tanggal_aktivitas"]))) ?>,
                    <?= htmlspecialchars(substr($activity["waktu_mulai"], 0, 5)) ?>
                </span>
                <span><i class="fa-solid fa-location-dot"></i> <?= htmlspecialchars($activity["lokasi"]) ?></span>
                <span><i class="fa-solid fa-user"></i> Host: <?= htmlspecialchars($activity["nama_host"]) ?></span>
                <span>
                    <i class="fa-solid fa-users"></i>
                    <?= (int)$activity["jumlah_peserta"] ?>/<?= (int)$activity["kapasitas_peserta"] ?> peserta
                </span>
                <?php if ($is_user_activity): ?>
                    <span><i class="fa-regular fa-circle-check"></i> Status aktivitas: <?= htmlspecialchars($activity["status"]) ?></span>
                <?php endif; ?>
            </div>
            <?php if ($is_user_activity && (int) ($activity["jumlah_ulasan"] ?? 0) > 0): ?>
                <p class="activity-review-summary">
                    <span aria-hidden="true">★</span>
                    <strong><?= number_format((float) $activity["rata_rating"], 1) ?>/5</strong>
                    <span><?= (int) $activity["jumlah_ulasan"] ?> ulasan untuk Host</span>
                </p>
            <?php endif; ?>
            <?php if (!$is_user_activity && (int) ($activity["host_jumlah_ulasan"] ?? 0) > 0): ?>
                <p class="activity-review-summary">
                    <span aria-hidden="true">★</span>
                    <strong><?= number_format((float) $activity["host_rata_rating"], 1) ?>/5</strong>
                    <span>Rating Host (<?= (int) $activity["host_jumlah_ulasan"] ?> ulasan)</span>
                </p>
            <?php endif; ?>
            <div class="card-actions">
                <?php if ($canAccessChat): ?>
                    <a class="button secondary" href="chat_aktivitas.php?id=<?= (int) $activity["id_aktivitas"] ?>">
                        <?= $chatLabel ?>
                    </a>
                <?php endif; ?>
                <?php if ($canChatHost): ?>
                    <a class="button secondary" href="chat_aktivitas.php?id=<?= (int) $activity["id_aktivitas"] ?>&amp;dengan=<?= (int) $id_pengguna ?>">
                        Chat Host
                    </a>
                <?php endif; ?>
                <?php if ($directionsUrl !== null): ?>
                    <a
                        class="button secondary"
                        href="<?= htmlspecialchars($directionsUrl, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <i class="fa-solid fa-diamond-turn-right"></i> Petunjuk Arah
                    </a>
                <?php endif; ?>
                <?php if ($isHost): ?>
                    <a class="button" href="kelola_peserta.php?id=<?= (int)$activity["id_aktivitas"] ?>">
                        <i class="fa-solid fa-users"></i> Kelola Peserta
                    </a>
                <?php elseif (!$is_user_activity): ?>
                    <form method="POST" action="join_reclub.php">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                        <input type="hidden" name="activity_id" value="<?= (int)$activity["id_aktivitas"] ?>">
                        <button class="button" type="submit">Gabung</button>
                    </form>
                <?php endif; ?>
                <?php if (!$isHost): ?>
                    <a class="button secondary" href="laporkan.php?jenis=aktivitas&amp;id=<?= (int) $activity["id_aktivitas"] ?>">
                        Laporkan aktivitas
                    </a>
                    <a class="button secondary" href="laporkan.php?jenis=pengguna&amp;id=<?= (int) $activity["id_host"] ?>">
                        Laporkan Host
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <?php
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ReClub - Temukan Aktivitas Olahraga</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="reclub.css">
</head>
<body>
<header class="topbar dashboard-topbar">
    <a class="brand" href="reclub.php">
        <img class="brand-logo" src="ReClub%20Sports%20Community%20Logo.png" alt="ReClub">
    </a>
    <nav class="topnav dashboard-nav" aria-label="Navigasi utama">
        <a class="active" href="#beranda"><i class="fa-solid fa-house"></i> Beranda</a>
        <a href="#aktivitas"><i class="fa-solid fa-magnifying-glass"></i> Cari Aktivitas</a>
        <a href="#aktivitas-saya"><i class="fa-solid fa-calendar-check"></i> Aktivitas Saya</a>
        <a class="notification-nav-link"
           href="#pemberitahuan"
           aria-label="<?= $jumlah_notifikasi_belum_dibaca > 0
               ? $jumlah_notifikasi_belum_dibaca . " pemberitahuan belum dibaca"
               : "Pemberitahuan" ?>">
            <i class="fa-regular fa-bell" aria-hidden="true"></i>
            <span>Pemberitahuan</span>
            <?php if ($jumlah_notifikasi_belum_dibaca > 0): ?>
                <span class="notification-count" aria-hidden="true">
                    <?= $jumlah_notifikasi_belum_dibaca ?>
                </span>
            <?php endif; ?>
        </a>
        <a href="#profil"><i class="fa-regular fa-user"></i> Profil Saya</a>
    </nav>
    <div class="topbar-actions">
        <?php if ($is_host): ?>
            <a class="button host-button" href="dashboard_host.php">
                <i class="fa-solid fa-gauge-high"></i> Dashboard Host
            </a>
        <?php else: ?>
            <a class="button host-button" href="pengenalan_host.php">
                <i class="fa-solid fa-bolt"></i> Menjadi Host
            </a>
        <?php endif; ?>
        <?php if ($is_admin): ?>
            <a class="admin-link" href="admin_reclub.php">Admin</a>
        <?php endif; ?>
        <form class="logout-form" method="POST" action="logout_reclub.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
            <button class="logout-link" type="submit" aria-label="Keluar">
                <i class="fa-solid fa-right-from-bracket"></i>
            </button>
        </form>
    </div>
</header>

<main class="container dashboard-container">
    <?php if ($pesan_reclub !== ""): ?>
        <div class="message dashboard-flash" role="status">
            <?= htmlspecialchars($pesan_reclub) ?>
        </div>
    <?php endif; ?>

    <section class="hero welcome-hero" id="beranda" data-nav-section="beranda">
        <div>
            <span class="eyebrow">KOMUNITAS OLAHRAGA ReClub</span>
            <h1>Halo, <span><?= htmlspecialchars($username) ?></span></h1>
            <p>Selamat datang kembali. Temukan aktivitas seru, berolahraga bersama komunitas, atau mulai buat kegiatanmu sendiri.</p>
            <div class="hero-actions">
                <a class="button" href="#aktivitas"><i class="fa-solid fa-magnifying-glass"></i> Cari Aktivitas</a>
                <a class="button secondary" href="pengenalan_host.php">Kenali peran Host</a>
            </div>
        </div>
        <div class="hero-card">
            <div class="dashboard-stat-grid">
                <div class="stat">
                    <strong><?= $active_activity_count ?></strong>
                    <span>Aktivitas aktif</span>
                </div>
                <div class="stat">
                    <strong><?= mysqli_num_rows($categories) ?></strong>
                    <span>Kategori olahraga</span>
                </div>
                <div class="stat">
                    <strong><?= $my_activity_count ?></strong>
                    <span>Aktivitas saya</span>
                </div>
            </div>
        </div>
    </section>

    <section class="dashboard-section" data-nav-section="beranda" aria-labelledby="kategori-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">PILIH OLAHRAGAMU</span>
                <h2 id="kategori-title">Kategori olahraga</h2>
            </div>
            <a class="text-link" href="#aktivitas">Jelajahi aktivitas <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="category-grid">
            <?php if (mysqli_num_rows($categories) === 0): ?>
                <div class="empty">Kategori olahraga belum tersedia.</div>
            <?php else: ?>
                <?php while ($category = mysqli_fetch_assoc($categories)): ?>
                    <?php $categoryIcon = reclub_category_icon((string) $category["nama_olahraga"]); ?>
                    <a class="category-card" href="reclub.php?category=<?= (int)$category["id_kategori"] ?>#aktivitas">
                        <span class="category-icon <?= $categoryIcon[1] ?>" aria-hidden="true">
                            <i class="fa-solid <?= $categoryIcon[0] ?>"></i>
                        </span>
                        <span class="category-name"><?= htmlspecialchars($category["nama_olahraga"]) ?></span>
                        <span class="category-count"><?= (int)$category["jumlah_aktivitas"] ?> aktivitas</span>
                    </a>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="dashboard-section" data-nav-section="beranda" aria-labelledby="terbaru-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">BARU DI ReClub</span>
                <h2 id="terbaru-title">Aktivitas olahraga terbaru</h2>
            </div>
            <a class="text-link" href="#aktivitas">Lihat semua <i class="fa-solid fa-arrow-right"></i></a>
        </div>
        <div class="activity-grid">
            <?php if (mysqli_num_rows($latest_activities) === 0): ?>
                <div class="empty">Belum ada aktivitas aktif di ReClub.</div>
            <?php else: ?>
                <?php while ($activity = mysqli_fetch_assoc($latest_activities)): ?>
                    <?php reclub_render_activity_card($activity, $id_pengguna, $csrfToken); ?>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="dashboard-section" id="aktivitas-saya" data-nav-section="aktivitas-saya" aria-labelledby="aktivitas-saya-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">PERJALANAN OLAHRAGAMU</span>
                <h2 id="aktivitas-saya-title">Aktivitas saya</h2>
            </div>
        </div>
        <div class="activity-grid">
            <?php if (mysqli_num_rows($my_activities) === 0): ?>
                <div class="empty">Aktivitas yang kamu buat atau ikuti akan tampil di sini.</div>
            <?php else: ?>
                <?php while ($activity = mysqli_fetch_assoc($my_activities)): ?>
                    <?php reclub_render_activity_card($activity, $id_pengguna, $csrfToken, true); ?>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="dashboard-section" id="ulasan" aria-labelledby="ulasan-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">BAGIKAN PENGALAMANMU</span>
                <h2 id="ulasan-title">Aktivitas menunggu ulasan</h2>
            </div>
        </div>
        <div class="activity-grid">
            <?php if (mysqli_num_rows($pending_reviews) === 0): ?>
                <div class="empty">Tidak ada aktivitas selesai yang menunggu ulasan.</div>
            <?php else: ?>
                <?php while ($reviewActivity = mysqli_fetch_assoc($pending_reviews)): ?>
                    <article class="activity-card">
                        <div class="activity-cover"><i class="fa-solid fa-star"></i></div>
                        <div class="activity-body">
                            <span class="activity-badge">Selesai</span>
                            <h3><?= htmlspecialchars((string) $reviewActivity["judul"]) ?></h3>
                            <div class="activity-details">
                                <span><?= htmlspecialchars((string) $reviewActivity["olahraga"]) ?></span>
                                <span>
                                    <?= htmlspecialchars(date("d M Y", strtotime((string) $reviewActivity["tanggal_aktivitas"]))) ?>,
                                    <?= htmlspecialchars(substr((string) $reviewActivity["waktu_mulai"], 0, 5)) ?>
                                </span>
                                <span>Host: <?= htmlspecialchars((string) $reviewActivity["nama_host"]) ?></span>
                            </div>
                            <form class="activity-review-form" method="POST" action="kirim_ulasan.php">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                                <input type="hidden" name="id_aktivitas" value="<?= (int) $reviewActivity["id_aktivitas"] ?>">
                                <fieldset class="review-rating">
                                    <legend>Nilai Host</legend>
                                    <div class="review-rating-options">
                                        <?php for ($rating = 1; $rating <= 5; $rating++): ?>
                                            <label class="review-rating-option">
                                                <input type="radio" name="rating" value="<?= $rating ?>" required>
                                                <span aria-hidden="true"><?= str_repeat("★", $rating) ?></span>
                                                <small><?= $rating ?></small>
                                            </label>
                                        <?php endfor; ?>
                                    </div>
                                </fieldset>
                                <label class="review-comment-label" for="review-comment-<?= (int) $reviewActivity["id_aktivitas"] ?>">
                                    Komentar (opsional)
                                </label>
                                <textarea
                                    id="review-comment-<?= (int) $reviewActivity["id_aktivitas"] ?>"
                                    name="komentar"
                                    rows="3"
                                ></textarea>
                                <button class="button review-submit" type="submit">Kirim ulasan</button>
                            </form>
                        </div>
                    </article>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="dashboard-section" id="aktivitas" data-nav-section="aktivitas" aria-labelledby="aktivitas-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">TEMUKAN TEMAN BERMAIN</span>
                <h2 id="aktivitas-title">Cari aktivitas</h2>
            </div>
        </div>
        <form class="toolbar" method="GET" action="reclub.php">
            <input type="search" name="q" value="<?= htmlspecialchars($search) ?>" placeholder="Cari nama aktivitas atau lokasi" aria-label="Cari nama aktivitas atau lokasi">
            <select name="sport" aria-label="Pilih cabang olahraga">
                <option value="">Semua olahraga</option>
                <?php while ($option = mysqli_fetch_assoc($sports)): ?>
                    <option value="<?= htmlspecialchars($option["olahraga"], ENT_QUOTES, "UTF-8") ?>" <?= $sport === $option["olahraga"] ? "selected" : "" ?>>
                        <?= htmlspecialchars($option["olahraga"]) ?>
                    </option>
                <?php endwhile; ?>
            </select>
            <?php if ($categoryId > 0): ?>
                <input type="hidden" name="category" value="<?= $categoryId ?>">
            <?php endif; ?>
            <button class="button" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Cari</button>
        </form>

        <div class="activity-grid">
            <?php if (mysqli_num_rows($activities) === 0): ?>
                <div class="empty">Belum ada aktivitas yang cocok. Coba kata kunci lain atau pilih kategori lain.</div>
            <?php else: ?>
                <?php while ($activity = mysqli_fetch_assoc($activities)): ?>
                    <?php reclub_render_activity_card($activity, $id_pengguna, $csrfToken); ?>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="dashboard-section" id="pemberitahuan" data-nav-section="pemberitahuan" aria-labelledby="pemberitahuan-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">INFO TERBARU</span>
                <h2 id="pemberitahuan-title">Pemberitahuan</h2>
            </div>
        </div>
        <div class="notification-list">
            <?php if (mysqli_num_rows($notifikasi) === 0): ?>
                <div class="empty">Belum ada pemberitahuan.</div>
            <?php else: ?>
                <?php while ($notif = mysqli_fetch_assoc($notifikasi)): ?>
                    <?php $belumDibaca = $notif["status"] === "Belum Dibaca"; ?>
                    <article class="notification-card <?= $belumDibaca ? "is-unread" : "is-read" ?>">
                        <span class="notification-icon"><i class="fa-regular fa-bell"></i></span>
                        <div>
                            <strong><?= htmlspecialchars($notif["judul"]) ?></strong>
                            <p><?= htmlspecialchars($notif["isi_notifikasi"]) ?></p>
                            <small><?= htmlspecialchars($notif["dibuat_pada"]) ?></small>
                        </div>
                        <span class="notification-status"><?= htmlspecialchars($notif["status"]) ?></span>
                        <?php if ($belumDibaca): ?>
                            <form class="notification-actions" method="POST" action="baca_notifikasi.php">
                                <input type="hidden"
                                       name="csrf_token"
                                       value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                                <input type="hidden"
                                       name="id_notifikasi"
                                       value="<?= (int) $notif["id_notifikasi"] ?>">
                                <button class="notification-mark-read" type="submit">
                                    Tandai sudah dibaca
                                </button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </section>

    <section class="dashboard-section" id="profil" data-nav-section="profil" aria-labelledby="profil-title">
        <div class="section-heading">
            <div>
                <span class="eyebrow">AKUN ReClub</span>
                <h2 id="profil-title">Profil saya</h2>
            </div>
        </div>
        <div class="profile-card">
            <span class="profile-avatar"><i class="fa-regular fa-user"></i></span>
            <div>
                <strong><?= htmlspecialchars($username) ?></strong>
                <p>Profil akun ReClub</p>
            </div>
            <a class="button secondary" href="edit_profil_reclub.php">Edit Profil</a>
            <a class="button secondary" href="laporan_saya.php">Laporan Saya</a>
            <form class="profile-logout-form" method="POST" action="logout_reclub.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                <button class="text-link" type="submit">Keluar <i class="fa-solid fa-arrow-right-from-bracket"></i></button>
            </form>
        </div>
    </section>
</main>
<script>
    const navLinks = Array.from(document.querySelectorAll(".dashboard-nav a"));
    const trackedSections = Array.from(document.querySelectorAll("[data-nav-section]"));

    function updateActiveNavigation() {
        if (trackedSections.length === 0) {
            return;
        }

        const marker = window.scrollY + 140;
        let currentSection = trackedSections[0];

        trackedSections.forEach((section) => {
            if (section.getBoundingClientRect().top + window.scrollY <= marker) {
                currentSection = section;
            }
        });

        const activeHref = "#" + currentSection.dataset.navSection;
        navLinks.forEach((link) => {
            const isActive = link.getAttribute("href") === activeHref;
            link.classList.toggle("active", isActive);
            if (isActive) {
                link.setAttribute("aria-current", "location");
            } else {
                link.removeAttribute("aria-current");
            }
        });
    }

    window.addEventListener("scroll", updateActiveNavigation, { passive: true });
    window.addEventListener("resize", updateActiveNavigation);
    window.addEventListener("hashchange", updateActiveNavigation);
    updateActiveNavigation();
</script>
</body>
</html>
