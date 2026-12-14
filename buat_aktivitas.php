<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";
require_once __DIR__ . "/reclub_activity_helpers.php";

reclub_require_login();
$csrfToken = reclub_csrf_token();
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    !reclub_validate_csrf_token($_POST["csrf_token"] ?? null)
) {
    http_response_code(403);
    exit("Permintaan ditolak karena token keamanan tidak valid.");
}

$stmt_categories = mysqli_prepare($conn, "
    SELECT id_kategori, nama_olahraga
    FROM kategori_olahraga
    WHERE status = 'Aktif'
    ORDER BY nama_olahraga
");
mysqli_stmt_execute($stmt_categories);
$categoryResult = mysqli_stmt_get_result($stmt_categories);
$categories = [];
$categoriesById = [];
while ($category = mysqli_fetch_assoc($categoryResult)) {
    $categoryId = (int) $category["id_kategori"];
    $categories[] = $category;
    $categoriesById[$categoryId] = $category["nama_olahraga"];
}
mysqli_stmt_close($stmt_categories);

$message = "";
$latitudeValue = reclub_activity_read_post_string("lintang");
$longitudeValue = reclub_activity_read_post_string("bujur");
$coordinates = reclub_activity_parse_coordinates($latitudeValue, $longitudeValue);
$coordinatesValid = $coordinates["valid"];
$latitude = $coordinates["latitude"];
$longitude = $coordinates["longitude"];

if (!$coordinatesValid) {
    $latitudeValue = "";
    $longitudeValue = "";
}

$selectedCategoryId = 0;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $fields = [
        "title" => reclub_activity_read_post_string("title"),
        "description" => reclub_activity_read_post_string("description"),
        "activity_date" => reclub_activity_read_post_string("activity_date"),
        "start_time" => reclub_activity_read_post_string("start_time"),
        "end_time" => reclub_activity_read_post_string("end_time"),
        "level" => reclub_activity_read_post_string("level", "Semua tingkat"),
    ];

    $rawCategoryId = $_POST["id_kategori"] ?? "";
    $categoryId = is_scalar($rawCategoryId)
        ? filter_var((string) $rawCategoryId, FILTER_VALIDATE_INT)
        : false;

    $selectedCategoryId = $categoryId !== false && $categoryId > 0
        ? (int) $categoryId
        : 0;

    $sportName = $categoriesById[$selectedCategoryId] ?? null;

    $locationCodes = [
        "province" => reclub_activity_read_post_string("kode_provinsi"),
        "regency" => reclub_activity_read_post_string("kode_kabupaten"),
        "district" => reclub_activity_read_post_string("kode_kecamatan"),
        "village" => reclub_activity_read_post_string("kode_desa"),
    ];

    $rawMax = $_POST["max_participants"] ?? "";
    $max = is_scalar($rawMax)
        ? filter_var((string) $rawMax, FILTER_VALIDATE_INT)
        : false;

    $validationError = reclub_activity_validation_error(
        $fields,
        $max,
        $locationCodes
    );

    if (!$coordinatesValid) {
        $message = "Pilih titik lokasi yang valid pada peta.";
    } elseif ($sportName === null) {
        $message = "Pilih kategori olahraga yang masih aktif.";
    } elseif ($validationError !== null) {
        $message = $validationError;
    } else {
        try {
            $resolvedLocation = reclub_activity_resolve_location(
                $conn,
                $locationCodes
            );

            if (!$resolvedLocation) {
                $message = "Pilihan wilayah tidak sesuai. Periksa kembali wilayah yang dipilih.";
            } else {
                $locationId = $resolvedLocation["id_lokasi"];
                $locationName = $resolvedLocation["nama"];

                if (
                    reclub_activity_character_length($locationName) > 180 ||
                    reclub_activity_character_length($sportName) > 50
                ) {
                    $message = "Nama lokasi atau kategori terlalu panjang.";
                } else {
                    $transactionStarted = false;

                    try {
                        mysqli_begin_transaction($conn);
                        $transactionStarted = true;

                        $categoryStmt = mysqli_prepare(
                            $conn,
                            "SELECT nama_olahraga
                             FROM kategori_olahraga
                             WHERE id_kategori = ? AND status = 'Aktif'
                             FOR UPDATE"
                        );
                        mysqli_stmt_bind_param(
                            $categoryStmt,
                            "i",
                            $selectedCategoryId
                        );
                        mysqli_stmt_execute($categoryStmt);
                        $categoryResult = mysqli_stmt_get_result($categoryStmt);
                        $activeCategory = mysqli_fetch_assoc($categoryResult);
                        mysqli_stmt_close($categoryStmt);

                        if (!$activeCategory) {
                            mysqli_rollback($conn);
                            $transactionStarted = false;
                            $message = "Kategori olahraga sudah tidak aktif. Pilih kategori lain.";
                        } else {
                            $sportName = $activeCategory["nama_olahraga"];
                            $hostId = (int) $_SESSION["user_id"];

                            $stmt = mysqli_prepare($conn, "
                                INSERT INTO aktivitas
                                (id_host, id_kategori, id_lokasi, judul, olahraga,
                                 deskripsi, lokasi, tanggal_aktivitas,
                                 waktu_mulai, waktu_selesai, kapasitas_peserta,
                                 tingkat, lintang, bujur)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");

                            mysqli_stmt_bind_param(
                                $stmt,
                                "iii" . str_repeat("s", 7) . "isdd",
                                $hostId,
                                $selectedCategoryId,
                                $locationId,
                                $fields["title"],
                                $sportName,
                                $fields["description"],
                                $locationName,
                                $fields["activity_date"],
                                $fields["start_time"],
                                $fields["end_time"],
                                $max,
                                $fields["level"],
                                $latitude,
                                $longitude
                            );

                            mysqli_stmt_execute($stmt);
                            mysqli_stmt_close($stmt);

                            mysqli_commit($conn);
                            $transactionStarted = false;

                            header("Location: reclub.php");
                            exit;
                        }
                    } catch (Throwable $exception) {
                        if ($transactionStarted) {
                            mysqli_rollback($conn);
                        }
                        throw $exception;
                    }
                }
            }
        } catch (Throwable $exception) {
            error_log(
                "ReClub buat_aktivitas: "
                . get_class($exception)
                . " - "
                . $exception->getMessage()
            );
            $message = "Aktivitas gagal dibuat. Silakan coba kembali.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Aktivitas - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="reclub.css">
    <link
        rel="stylesheet"
        href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
        integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY="
        crossorigin=""
    >
    <link rel="stylesheet" href="buat_aktivitas_peta.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="reclub.php">
        <img class="brand-logo" src="ReClub%20Sports%20Community%20Logo.png" alt="ReClub">
    </a>
    <nav class="topnav">
        <a href="reclub.php">Jelajah</a>
        <a class="active" href="buat_aktivitas.php">Buat Aktivitas</a>
        <form class="logout-form" method="POST" action="logout_reclub.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
            <button type="submit">Keluar</button>
        </form>
    </nav>
</header>
<main class="container">
    <section class="panel">
        <h1>Buat aktivitas olahraga</h1>
        <p style="color:var(--muted)">Atur jadwal, lokasi, dan kapasitas peserta.</p>
        <?php if ($message): ?><div class="message" style="color:#9b3d2f;background:#fff0ed"><?= htmlspecialchars($message) ?></div><?php endif; ?>
        <form class="form-grid" id="formAktivitas" method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
            <label>Nama aktivitas<input type="text" name="title" maxlength="150" required></label>
            <label>Cabang olahraga
                <select name="id_kategori" required>
                    <option value="">Pilih kategori olahraga</option>
                    <?php if (!$categories): ?>
                        <option value="" disabled>Kategori aktif belum tersedia</option>
                    <?php endif; ?>
                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= (int) $category["id_kategori"] ?>"
                            <?= $selectedCategoryId === (int) $category["id_kategori"] ? "selected" : "" ?>
                        >
                            <?= htmlspecialchars($category["nama_olahraga"], ENT_QUOTES, "UTF-8") ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="span-2">Deskripsi<textarea name="description" maxlength="5000" required></textarea></label>
            <label>Provinsi
                <select id="kode_provinsi" name="kode_provinsi" required>
                    <option value="">Memuat provinsi...</option>
                </select>
            </label>
            <label>Kabupaten/Kota
                <select id="kode_kabupaten" name="kode_kabupaten" required disabled>
                    <option value="">Pilih Kabupaten/Kota</option>
                </select>
            </label>
            <label>Kecamatan
                <select id="kode_kecamatan" name="kode_kecamatan" required disabled>
                    <option value="">Pilih Kecamatan</option>
                </select>
            </label>
            <label>Desa/Kelurahan
                <select id="kode_desa" name="kode_desa" required disabled>
                    <option value="">Pilih Desa/Kelurahan</option>
                </select>
            </label>
            <p class="span-2" id="pesanWilayah" role="status" aria-live="polite"></p>
            <div class="span-2 activity-location-picker">
                <div class="activity-location-heading">
                    <strong>Cari lapangan dan pilih titik lokasi</strong>
                    <p>Cari nama lapangan atau tempat, lalu pilih hasilnya. Anda juga dapat klik peta atau geser penanda untuk menyesuaikan titik.</p>
                </div>
                <div class="activity-location-search" id="activityLocationSearch" role="search">
                    <label class="sr-only" for="activityLocationQuery">Nama lapangan atau tempat</label>
                    <input
                        type="search"
                        id="activityLocationQuery"
                        name="q"
                        placeholder="Contoh: Lapangan Futsal, GOR, atau nama tempat"
                        maxlength="120"
                        autocomplete="off"
                    >
                    <button class="button" id="activityLocationSearchButton" type="button">Cari</button>
                </div>
                <div
                    class="activity-location-results"
                    id="activityLocationResults"
                    aria-live="polite"
                ></div>
                <div
                    class="activity-location-map"
                    id="activityLocationMap"
                    role="application"
                    aria-label="Peta untuk memilih titik lokasi aktivitas"
                    aria-describedby="activityLocationStatus activityLocationError"
                ></div>
                <p class="activity-location-status" id="activityLocationStatus" role="status" aria-live="polite">
                    Cari tempat atau klik peta untuk memilih titik lokasi.
                </p>
                <p class="activity-location-error" id="activityLocationError" role="status" aria-live="polite"></p>
                <input
                    type="hidden"
                    id="activityLatitude"
                    name="lintang"
                    value="<?= htmlspecialchars($latitudeValue, ENT_QUOTES, "UTF-8") ?>"
                >
                <input
                    type="hidden"
                    id="activityLongitude"
                    name="bujur"
                    value="<?= htmlspecialchars($longitudeValue, ENT_QUOTES, "UTF-8") ?>"
                >
            </div>
            <label>Tanggal<input type="date" name="activity_date" min="<?= date("Y-m-d") ?>" required></label>
            <label>Level
                <select name="level">
                    <option>Semua tingkat</option><option>Pemula</option><option>Menengah</option><option>Lanjutan</option>
                </select>
            </label>
            <label>Mulai<input type="time" name="start_time" required></label>
            <label>Selesai<input type="time" name="end_time" required></label>
            <label class="span-2">Kapasitas peserta<input type="number" name="max_participants" min="2" max="500" value="20" required></label>
            <div class="span-2"><button class="button" type="submit">Publikasikan Aktivitas</button></div>
        </form>
    </section>
</main>
<script src="wilayah_dropdown.js"></script>
<script
    src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
    integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo="
    crossorigin=""
></script>
<script src="buat_aktivitas_peta.js"></script>
</body>
</html>
