<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();

require_once __DIR__ . "/reclub_lib.php";
require_once __DIR__ . "/reclub_activity_helpers.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

reclub_require_login();

$hostId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
if ($hostId === false || $hostId <= 0) {
    reclub_clear_session();
    header("Location: login_reclub.php", true, 303);
    exit;
}
$hostId = (int) $hostId;
$csrfToken = reclub_csrf_token();

function reclub_activity_edit_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function reclub_activity_edit_redirect(
    int $activityId,
    string $type,
    string $message,
    ?array $formValues = null
): void {
    $_SESSION["edit_aktivitas_flash"] = [
        "id_aktivitas" => $activityId,
        "type" => $type,
        "message" => $message,
        "form" => $formValues,
    ];
    header("Location: edit_aktivitas.php?id=" . $activityId, true, 303);
    exit;
}

if (!in_array($_SERVER["REQUEST_METHOD"] ?? "", ["GET", "POST"], true)) {
    http_response_code(405);
    header("Allow: GET, POST");
    exit("Metode permintaan tidak diizinkan.");
}

$rawActivityId = $_SERVER["REQUEST_METHOD"] === "POST"
    ? ($_POST["id_aktivitas"] ?? null)
    : ($_GET["id"] ?? null);
$activityId = is_scalar($rawActivityId)
    ? filter_var((string) $rawActivityId, FILTER_VALIDATE_INT)
    : false;
if ($activityId === false || $activityId <= 0) {
    http_response_code(404);
    exit("Aktivitas tidak ditemukan.");
}
$activityId = (int) $activityId;

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && !reclub_validate_csrf_token($_POST["csrf_token"] ?? null)
) {
    http_response_code(403);
    exit("Permintaan ditolak karena token keamanan tidak valid.");
}

$activityStmt = mysqli_prepare(
    $conn,
    "SELECT id_aktivitas, id_kategori, id_lokasi, judul, olahraga,
            deskripsi, lokasi, tanggal_aktivitas, waktu_mulai,
            waktu_selesai, kapasitas_peserta, tingkat, status,
            lintang, bujur
     FROM aktivitas
     WHERE id_aktivitas = ? AND id_host = ?"
);
mysqli_stmt_bind_param($activityStmt, "ii", $activityId, $hostId);
mysqli_stmt_execute($activityStmt);
$activity = mysqli_fetch_assoc(mysqli_stmt_get_result($activityStmt));
mysqli_stmt_close($activityStmt);

if (!$activity) {
    http_response_code(404);
    exit("Aktivitas tidak ditemukan.");
}
if ($activity["status"] !== "Aktif") {
    $_SESSION["host_activity_notice"] = [
        "type" => "error",
        "message" => "Aktivitas yang sudah tidak aktif tidak dapat diedit.",
    ];
    header("Location: dashboard_host.php", true, 303);
    exit;
}

$currentCategoryId = $activity["id_kategori"] === null
    ? 0
    : (int) $activity["id_kategori"];
$categoriesStmt = mysqli_prepare(
    $conn,
    "SELECT id_kategori, nama_olahraga, status
     FROM kategori_olahraga
     WHERE status = 'Aktif' OR id_kategori = ?
     ORDER BY nama_olahraga"
);
mysqli_stmt_bind_param($categoriesStmt, "i", $currentCategoryId);
mysqli_stmt_execute($categoriesStmt);
$categoriesResult = mysqli_stmt_get_result($categoriesStmt);
$categories = [];
$categoriesById = [];
while ($category = mysqli_fetch_assoc($categoriesResult)) {
    $categoryId = (int) $category["id_kategori"];
    $categories[] = $category;
    $categoriesById[$categoryId] = $category;
}
mysqli_stmt_close($categoriesStmt);

$flash = $_SESSION["edit_aktivitas_flash"] ?? null;
unset($_SESSION["edit_aktivitas_flash"]);
$notice = is_array($flash)
    && ($flash["id_aktivitas"] ?? null) === $activityId
    && is_string($flash["type"] ?? null)
    && is_string($flash["message"] ?? null)
    ? $flash
    : null;
$locationCodes = reclub_activity_location_codes(
    $conn,
    $activity["id_lokasi"] === null ? null : (int) $activity["id_lokasi"]
);
$formValues = [
    "title" => (string) $activity["judul"],
    "description" => (string) $activity["deskripsi"],
    "activity_date" => (string) $activity["tanggal_aktivitas"],
    "start_time" => substr((string) $activity["waktu_mulai"], 0, 5),
    "end_time" => substr((string) $activity["waktu_selesai"], 0, 5),
    "level" => (string) $activity["tingkat"],
    "category_id" => $currentCategoryId > 0 ? (string) $currentCategoryId : "",
    "capacity" => (string) $activity["kapasitas_peserta"],
    "lintang" => $activity["lintang"] === null ? "" : (string) $activity["lintang"],
    "bujur" => $activity["bujur"] === null ? "" : (string) $activity["bujur"],
];

if (
    $notice !== null
    && is_array($notice["form"] ?? null)
) {
    foreach ($formValues as $key => $value) {
        if (isset($notice["form"][$key]) && is_string($notice["form"][$key])) {
            $formValues[$key] = $notice["form"][$key];
        }
    }
    if (is_array($notice["form"]["location_codes"] ?? null)) {
        foreach ($locationCodes as $key => $value) {
            if (
                isset($notice["form"]["location_codes"][$key])
                && is_string($notice["form"]["location_codes"][$key])
            ) {
                $locationCodes[$key] = $notice["form"]["location_codes"][$key];
            }
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $formValues = [
        "title" => reclub_activity_read_post_string("title"),
        "description" => reclub_activity_read_post_string("description"),
        "activity_date" => reclub_activity_read_post_string("activity_date"),
        "start_time" => reclub_activity_read_post_string("start_time"),
        "end_time" => reclub_activity_read_post_string("end_time"),
        "level" => reclub_activity_read_post_string("level"),
        "category_id" => "",
        "capacity" => reclub_activity_read_post_string("max_participants"),
        "lintang" => reclub_activity_read_post_string("lintang"),
        "bujur" => reclub_activity_read_post_string("bujur"),
    ];
    $rawCategoryId = $_POST["id_kategori"] ?? null;
    $categoryId = is_scalar($rawCategoryId)
        ? filter_var((string) $rawCategoryId, FILTER_VALIDATE_INT)
        : false;
    if ($categoryId !== false && $categoryId > 0) {
        $formValues["category_id"] = (string) $categoryId;
    }
    $categoryId = $categoryId !== false && $categoryId > 0
        ? (int) $categoryId
        : 0;

    $rawCapacity = $_POST["max_participants"] ?? null;
    $capacity = is_scalar($rawCapacity)
        ? filter_var((string) $rawCapacity, FILTER_VALIDATE_INT)
        : false;
    $locationCodes = [
        "province" => reclub_activity_read_post_string("kode_provinsi"),
        "regency" => reclub_activity_read_post_string("kode_kabupaten"),
        "district" => reclub_activity_read_post_string("kode_kecamatan"),
        "village" => reclub_activity_read_post_string("kode_desa"),
    ];
    $coordinateValues = reclub_activity_parse_coordinates(
        $formValues["lintang"],
        $formValues["bujur"]
    );
    $fields = [
        "title" => $formValues["title"],
        "description" => $formValues["description"],
        "activity_date" => $formValues["activity_date"],
        "start_time" => $formValues["start_time"],
        "end_time" => $formValues["end_time"],
        "level" => $formValues["level"],
    ];
    $selectedCategory = $categoriesById[$categoryId] ?? null;
    $selectedSport = null;
    if ($selectedCategory && $selectedCategory["status"] === "Aktif") {
        $selectedSport = (string) $selectedCategory["nama_olahraga"];
    } elseif (
        $selectedCategory
        && $categoryId === $currentCategoryId
    ) {
        $selectedSport = (string) $activity["olahraga"];
    }

    if (!$coordinateValues["valid"]) {
        reclub_activity_edit_redirect(
            $activityId,
            "error",
            "Pilih titik lokasi yang valid pada peta.",
            $formValues + ["location_codes" => $locationCodes]
        );
    }
    if ($selectedSport === null) {
        reclub_activity_edit_redirect(
            $activityId,
            "error",
            "Pilih kategori olahraga yang masih aktif.",
            $formValues + ["location_codes" => $locationCodes]
        );
    }
    $validationError = reclub_activity_validation_error(
        $fields,
        $capacity,
        $locationCodes,
        (string) $activity["tanggal_aktivitas"]
    );
    if ($validationError !== null) {
        reclub_activity_edit_redirect(
            $activityId,
            "error",
            $validationError,
            $formValues + ["location_codes" => $locationCodes]
        );
    }
    if (reclub_activity_character_length($selectedSport) > 50) {
        reclub_activity_edit_redirect(
            $activityId,
            "error",
            "Nama kategori olahraga terlalu panjang untuk aktivitas.",
            $formValues + ["location_codes" => $locationCodes]
        );
    }

    $transactionStarted = false;
    try {
        mysqli_begin_transaction($conn);
        $transactionStarted = true;

        $categoryStmt = mysqli_prepare(
            $conn,
            "SELECT nama_olahraga, status
             FROM kategori_olahraga
             WHERE id_kategori = ?
             FOR UPDATE"
        );
        mysqli_stmt_bind_param($categoryStmt, "i", $categoryId);
        mysqli_stmt_execute($categoryStmt);
        $lockedCategory = mysqli_fetch_assoc(
            mysqli_stmt_get_result($categoryStmt)
        );
        mysqli_stmt_close($categoryStmt);

        $lockedActivityStmt = mysqli_prepare(
            $conn,
            "SELECT id_aktivitas, id_kategori, id_lokasi, judul, olahraga,
                    deskripsi, lokasi, tanggal_aktivitas, waktu_mulai,
                    waktu_selesai, kapasitas_peserta, tingkat, status,
                    lintang, bujur
             FROM aktivitas
             WHERE id_aktivitas = ? AND id_host = ?
             FOR UPDATE"
        );
        mysqli_stmt_bind_param($lockedActivityStmt, "ii", $activityId, $hostId);
        mysqli_stmt_execute($lockedActivityStmt);
        $lockedActivity = mysqli_fetch_assoc(
            mysqli_stmt_get_result($lockedActivityStmt)
        );
        mysqli_stmt_close($lockedActivityStmt);

        if (!$lockedActivity || $lockedActivity["status"] !== "Aktif") {
            throw new DomainException(
                "Aktivitas tidak ditemukan, bukan milik Anda, atau sudah tidak aktif."
            );
        }
        $lockedValidationError = reclub_activity_validation_error(
            $fields,
            $capacity,
            $locationCodes,
            (string) $lockedActivity["tanggal_aktivitas"]
        );
        if ($lockedValidationError !== null) {
            throw new DomainException($lockedValidationError);
        }

        $keepingInactiveCategory = $lockedActivity["id_kategori"] !== null
            && (int) $lockedActivity["id_kategori"] === $categoryId;
        if ($lockedCategory && $lockedCategory["status"] === "Aktif") {
            $sportName = (string) $lockedCategory["nama_olahraga"];
        } elseif ($keepingInactiveCategory) {
            $sportName = (string) $lockedActivity["olahraga"];
        } else {
            throw new DomainException("Kategori olahraga sudah tidak aktif.");
        }
        if (reclub_activity_character_length($sportName) > 50) {
            throw new DomainException(
                "Nama kategori olahraga terlalu panjang untuk aktivitas."
            );
        }

        $resolvedLocation = reclub_activity_resolve_location(
            $conn,
            $locationCodes
        );
        if (!$resolvedLocation) {
            throw new DomainException(
                "Pilihan wilayah tidak sesuai. Periksa kembali wilayah yang dipilih."
            );
        }
        $locationName = (string) $resolvedLocation["nama"];
        if (reclub_activity_character_length($locationName) > 180) {
            throw new DomainException("Nama lokasi terlalu panjang.");
        }
        $locationId = (int) $resolvedLocation["id_lokasi"];

        $acceptedStmt = mysqli_prepare(
            $conn,
            "SELECT COUNT(*) AS total
             FROM peserta_aktivitas
             WHERE id_aktivitas = ? AND status = 'Diterima'"
        );
        mysqli_stmt_bind_param($acceptedStmt, "i", $activityId);
        mysqli_stmt_execute($acceptedStmt);
        $acceptedRow = mysqli_fetch_assoc(mysqli_stmt_get_result($acceptedStmt));
        mysqli_stmt_close($acceptedStmt);
        if ($capacity < (int) $acceptedRow["total"]) {
            throw new DomainException(
                "Kapasitas tidak boleh lebih kecil daripada jumlah peserta yang sudah diterima."
            );
        }

        $oldLatitude = $lockedActivity["lintang"] === null
            ? null
            : (float) $lockedActivity["lintang"];
        $oldLongitude = $lockedActivity["bujur"] === null
            ? null
            : (float) $lockedActivity["bujur"];
        $locationChanged = (int) ($lockedActivity["id_lokasi"] ?? 0) !== $locationId
            || $lockedActivity["lokasi"] !== $locationName
            || $oldLatitude !== $coordinateValues["latitude"]
            || $oldLongitude !== $coordinateValues["longitude"];
        $scheduleOrLocationChanged = $lockedActivity["tanggal_aktivitas"] !== $fields["activity_date"]
            || substr((string) $lockedActivity["waktu_mulai"], 0, 5) !== $fields["start_time"]
            || substr((string) $lockedActivity["waktu_selesai"], 0, 5) !== $fields["end_time"]
            || $locationChanged;

        $updateStmt = mysqli_prepare(
            $conn,
            "UPDATE aktivitas
             SET id_kategori = ?, id_lokasi = ?, judul = ?, olahraga = ?,
                 deskripsi = ?, lokasi = ?, tanggal_aktivitas = ?,
                 waktu_mulai = ?, waktu_selesai = ?, kapasitas_peserta = ?,
                 tingkat = ?, lintang = ?, bujur = ?
             WHERE id_aktivitas = ? AND id_host = ?"
        );
        mysqli_stmt_bind_param(
            $updateStmt,
            "ii" . str_repeat("s", 7) . "isddii",
            $categoryId,
            $locationId,
            $fields["title"],
            $sportName,
            $fields["description"],
            $locationName,
            $fields["activity_date"],
            $fields["start_time"],
            $fields["end_time"],
            $capacity,
            $fields["level"],
            $coordinateValues["latitude"],
            $coordinateValues["longitude"],
            $activityId,
            $hostId
        );
        mysqli_stmt_execute($updateStmt);
        mysqli_stmt_close($updateStmt);

        if ($scheduleOrLocationChanged) {
            reclub_activity_notify_participants(
                $conn,
                $activityId,
                "Detail Aktivitas Berubah",
                "Jadwal atau lokasi aktivitas \"" . $fields["title"]
                    . "\" telah berubah. Silakan lihat detail terbaru di ReClub.",
                "perubahan_aktivitas"
            );
        }

        mysqli_commit($conn);
        $transactionStarted = false;
        reclub_activity_edit_redirect(
            $activityId,
            "success",
            "Aktivitas berhasil diperbarui."
        );
    } catch (DomainException $exception) {
        if ($transactionStarted) {
            mysqli_rollback($conn);
        }
        reclub_activity_edit_redirect(
            $activityId,
            "error",
            $exception->getMessage(),
            $formValues + ["location_codes" => $locationCodes]
        );
    } catch (Throwable $exception) {
        if ($transactionStarted) {
            mysqli_rollback($conn);
        }
        error_log("ReClub edit activity failed: " . $exception->getMessage());
        reclub_activity_edit_redirect(
            $activityId,
            "error",
            "Perubahan aktivitas gagal disimpan. Silakan coba kembali.",
            $formValues + ["location_codes" => $locationCodes]
        );
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Aktivitas - ReClub</title>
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
    <a class="brand" href="dashboard_host.php" aria-label="Kembali ke Dashboard Host">
        <img class="brand-logo" src="ReClub%20Sports%20Community%20Logo.png" alt="ReClub">
    </a>
    <nav class="topnav">
        <a href="dashboard_host.php">Dashboard Host</a>
        <a class="active" href="#formAktivitas">Edit Aktivitas</a>
    </nav>
</header>
<main class="container">
    <section class="panel">
        <h1>Edit Aktivitas</h1>
        <p style="color:var(--muted)">Perbarui informasi aktivitas. Peserta yang diterima akan tetap tercatat.</p>
        <?php if ($notice !== null): ?>
            <?php $noticeType = in_array($notice["type"], ["success", "error"], true) ? $notice["type"] : "error"; ?>
            <div class="message" role="<?= $noticeType === "error" ? "alert" : "status" ?>">
                <?= reclub_activity_edit_escape($notice["message"]) ?>
            </div>
        <?php endif; ?>
        <form class="form-grid" id="formAktivitas" method="POST" action="edit_aktivitas.php?id=<?= $activityId ?>">
            <input type="hidden" name="csrf_token" value="<?= reclub_activity_edit_escape($csrfToken) ?>">
            <input type="hidden" name="id_aktivitas" value="<?= $activityId ?>">
            <label>Nama aktivitas
                <input type="text" name="title" maxlength="150" value="<?= reclub_activity_edit_escape($formValues["title"]) ?>" required>
            </label>
            <label>Cabang olahraga
                <select name="id_kategori" required>
                    <option value="">Pilih kategori olahraga</option>
                    <?php foreach ($categories as $category): ?>
                        <?php $categoryOptionId = (int) $category["id_kategori"]; ?>
                        <option
                            value="<?= $categoryOptionId ?>"
                            <?= $formValues["category_id"] === (string) $categoryOptionId ? "selected" : "" ?>
                        >
                            <?= reclub_activity_edit_escape((string) $category["nama_olahraga"]) ?>
                            <?= $category["status"] === "Aktif" ? "" : " (kategori saat ini nonaktif)" ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="span-2">Deskripsi
                <textarea name="description" maxlength="5000" required><?= reclub_activity_edit_escape($formValues["description"]) ?></textarea>
            </label>
            <label>Provinsi
                <select id="kode_provinsi" name="kode_provinsi" data-initial-code="<?= reclub_activity_edit_escape($locationCodes["province"]) ?>" required>
                    <option value="">Memuat provinsi...</option>
                </select>
            </label>
            <label>Kabupaten/Kota
                <select id="kode_kabupaten" name="kode_kabupaten" data-initial-code="<?= reclub_activity_edit_escape($locationCodes["regency"]) ?>" required disabled>
                    <option value="">Pilih Kabupaten/Kota</option>
                </select>
            </label>
            <label>Kecamatan
                <select id="kode_kecamatan" name="kode_kecamatan" data-initial-code="<?= reclub_activity_edit_escape($locationCodes["district"]) ?>" required disabled>
                    <option value="">Pilih Kecamatan</option>
                </select>
            </label>
            <label>Desa/Kelurahan
                <select id="kode_desa" name="kode_desa" data-initial-code="<?= reclub_activity_edit_escape($locationCodes["village"]) ?>" required disabled>
                    <option value="">Pilih Desa/Kelurahan</option>
                </select>
            </label>
            <p class="span-2" id="pesanWilayah" role="status" aria-live="polite"></p>
            <div class="span-2 activity-location-picker">
                <div class="activity-location-heading">
                    <strong>Pilih lokasi pada peta</strong>
                    <p>Cari tempat atau pilih titik langsung pada peta untuk memperbarui koordinat aktivitas.</p>
                </div>
                <div class="activity-location-search" id="activityLocationSearch" role="search">
                    <label class="sr-only" for="activityLocationQuery">Nama lapangan atau tempat</label>
                    <input type="search" id="activityLocationQuery" name="q" placeholder="Cari lapangan atau tempat" maxlength="120" autocomplete="off">
                    <button class="button" id="activityLocationSearchButton" type="button">Cari</button>
                </div>
                <div class="activity-location-results" id="activityLocationResults" aria-live="polite"></div>
                <div
                    class="activity-location-map"
                    id="activityLocationMap"
                    role="application"
                    aria-label="Peta untuk memilih titik lokasi aktivitas"
                    aria-describedby="activityLocationStatus activityLocationError"
                ></div>
                <p class="activity-location-status" id="activityLocationStatus" role="status" aria-live="polite">
                    Koordinat saat ini ditampilkan pada peta. Pilih titik baru untuk mengubahnya.
                </p>
                <p class="activity-location-error" id="activityLocationError" role="status" aria-live="polite"></p>
                <input type="hidden" id="activityLatitude" name="lintang" value="<?= reclub_activity_edit_escape($formValues["lintang"]) ?>">
                <input type="hidden" id="activityLongitude" name="bujur" value="<?= reclub_activity_edit_escape($formValues["bujur"]) ?>">
            </div>
            <label>Tanggal
                <?php
                    $minimumDate = date("Y-m-d");
                    if ($activity["tanggal_aktivitas"] < $minimumDate) {
                        $minimumDate = (string) $activity["tanggal_aktivitas"];
                    }
                ?>
                <input type="date" name="activity_date" min="<?= reclub_activity_edit_escape($minimumDate) ?>" value="<?= reclub_activity_edit_escape($formValues["activity_date"]) ?>" required>
            </label>
            <label>Tingkat
                <select name="level" required>
                    <?php foreach (["Semua tingkat", "Pemula", "Menengah", "Lanjutan"] as $level): ?>
                        <option value="<?= reclub_activity_edit_escape($level) ?>" <?= $formValues["level"] === $level ? "selected" : "" ?>>
                            <?= reclub_activity_edit_escape($level) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Waktu mulai
                <input type="time" name="start_time" value="<?= reclub_activity_edit_escape($formValues["start_time"]) ?>" required>
            </label>
            <label>Waktu selesai
                <input type="time" name="end_time" value="<?= reclub_activity_edit_escape($formValues["end_time"]) ?>" required>
            </label>
            <label class="span-2">Kapasitas peserta
                <input type="number" name="max_participants" min="2" max="500" value="<?= reclub_activity_edit_escape($formValues["capacity"]) ?>" required>
            </label>
            <div class="span-2" style="display:flex;flex-wrap:wrap;gap:10px">
                <button class="button" type="submit">Simpan Perubahan</button>
                <a class="button secondary" href="dashboard_host.php">Kembali</a>
            </div>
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
