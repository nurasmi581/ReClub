<?php
function reclub_activity_read_post_string(string $key, string $default = ""): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : "";
}

function reclub_activity_character_length(string $value): int
{
    $count = preg_match_all('/./us', $value);
    return $count === false ? PHP_INT_MAX : $count;
}

function reclub_activity_parse_coordinates(string $latitudeValue, string $longitudeValue): array
{
    if (
        $latitudeValue === ""
        || $longitudeValue === ""
        || !is_numeric($latitudeValue)
        || !is_numeric($longitudeValue)
    ) {
        return ["valid" => false, "latitude" => null, "longitude" => null];
    }

    $latitude = (float) $latitudeValue;
    $longitude = (float) $longitudeValue;
    if (
        !is_finite($latitude)
        || !is_finite($longitude)
        || $latitude < -90
        || $latitude > 90
        || $longitude < -180
        || $longitude > 180
    ) {
        return ["valid" => false, "latitude" => null, "longitude" => null];
    }

    return [
        "valid" => true,
        "latitude" => round($latitude, 7),
        "longitude" => round($longitude, 7),
    ];
}

function reclub_activity_get_wilayah(
    mysqli $conn,
    string $code,
    string $expectedLevel
): ?array {
    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_lokasi, kode_wilayah, nama_wilayah, tingkat, kode_induk
         FROM lokasi_tempat
         WHERE kode_wilayah = ?"
    );
    mysqli_stmt_bind_param($stmt, "s", $code);
    mysqli_stmt_execute($stmt);
    $wilayah = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);

    return $wilayah && $wilayah["tingkat"] === $expectedLevel
        ? $wilayah
        : null;
}

function reclub_activity_resolve_location(mysqli $conn, array $codes): ?array
{
    $province = reclub_activity_get_wilayah(
        $conn,
        $codes["province"],
        "Provinsi"
    );
    $regency = reclub_activity_get_wilayah(
        $conn,
        $codes["regency"],
        "Kabupaten/Kota"
    );
    $district = reclub_activity_get_wilayah(
        $conn,
        $codes["district"],
        "Kecamatan"
    );
    $village = reclub_activity_get_wilayah(
        $conn,
        $codes["village"],
        "Desa/Kelurahan"
    );

    if (
        !$province
        || !$regency
        || !$district
        || !$village
        || $regency["kode_induk"] !== $province["kode_wilayah"]
        || $district["kode_induk"] !== $regency["kode_wilayah"]
        || $village["kode_induk"] !== $district["kode_wilayah"]
    ) {
        return null;
    }

    return [
        "id_lokasi" => (int) $village["id_lokasi"],
        "nama" => $village["nama_wilayah"]
            . ", " . $district["nama_wilayah"]
            . ", " . $regency["nama_wilayah"]
            . ", " . $province["nama_wilayah"],
    ];
}

function reclub_activity_location_codes(mysqli $conn, ?int $locationId): array
{
    $emptyCodes = [
        "province" => "",
        "regency" => "",
        "district" => "",
        "village" => "",
    ];
    if ($locationId === null || $locationId <= 0) {
        return $emptyCodes;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT province.kode_wilayah AS province,
                regency.kode_wilayah AS regency,
                district.kode_wilayah AS district,
                village.kode_wilayah AS village
         FROM lokasi_tempat AS village
         JOIN lokasi_tempat AS district
           ON district.kode_wilayah = village.kode_induk
          AND district.tingkat = 'Kecamatan'
         JOIN lokasi_tempat AS regency
           ON regency.kode_wilayah = district.kode_induk
          AND regency.tingkat = 'Kabupaten/Kota'
         JOIN lokasi_tempat AS province
           ON province.kode_wilayah = regency.kode_induk
          AND province.tingkat = 'Provinsi'
         WHERE village.id_lokasi = ?
           AND village.tingkat = 'Desa/Kelurahan'"
    );
    mysqli_stmt_bind_param($stmt, "i", $locationId);
    mysqli_stmt_execute($stmt);
    $codes = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);

    return $codes ?: $emptyCodes;
}

function reclub_activity_notify_participants(
    mysqli $conn,
    int $activityId,
    string $title,
    string $message,
    string $type
): int {
    $participantsStmt = mysqli_prepare(
        $conn,
        "SELECT id_pengguna
         FROM peserta_aktivitas
         WHERE id_aktivitas = ?
           AND status IN ('Diterima', 'Menunggu')
         FOR UPDATE"
    );
    mysqli_stmt_bind_param($participantsStmt, "i", $activityId);
    mysqli_stmt_execute($participantsStmt);
    $participants = mysqli_stmt_get_result($participantsStmt);

    $notificationStmt = mysqli_prepare(
        $conn,
        "INSERT INTO notifikasi (id_pengguna, judul, isi_notifikasi, jenis)
         VALUES (?, ?, ?, ?)"
    );
    $recipientId = 0;
    mysqli_stmt_bind_param(
        $notificationStmt,
        "isss",
        $recipientId,
        $title,
        $message,
        $type
    );

    $notificationCount = 0;
    while ($participant = mysqli_fetch_assoc($participants)) {
        $recipientId = (int) $participant["id_pengguna"];
        mysqli_stmt_execute($notificationStmt);
        $notificationCount++;
    }

    mysqli_stmt_close($notificationStmt);
    mysqli_stmt_close($participantsStmt);

    return $notificationCount;
}

function reclub_activity_validation_error(
    array $fields,
    $capacity,
    array $locationCodes,
    ?string $existingDate = null
): ?string {
    $titleLength = reclub_activity_character_length($fields["title"]);
    $descriptionLength = reclub_activity_character_length($fields["description"]);
    if (
        $fields["title"] === ""
        || $titleLength > 150
        || $fields["description"] === ""
        || $descriptionLength > 5000
    ) {
        return "Judul wajib diisi maksimal 150 karakter dan deskripsi maksimal 5.000 karakter.";
    }

    $dateValid = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fields["activity_date"]) === 1;
    if ($dateValid) {
        $dateObject = DateTimeImmutable::createFromFormat(
            "!Y-m-d",
            $fields["activity_date"]
        );
        $dateErrors = DateTimeImmutable::getLastErrors();
        $dateValid = $dateObject !== false
            && ($dateErrors === false
                || ($dateErrors["warning_count"] === 0
                    && $dateErrors["error_count"] === 0))
            && $dateObject->format("Y-m-d") === $fields["activity_date"]
            && (
                $fields["activity_date"] >= date("Y-m-d")
                || $fields["activity_date"] === $existingDate
            );
    }
    if (!$dateValid) {
        return "Tanggal aktivitas tidak valid atau sudah berlalu.";
    }

    $timePattern = '/^(?:[01]\d|2[0-3]):[0-5]\d$/';
    $timesValid = preg_match($timePattern, $fields["start_time"]) === 1
        && preg_match($timePattern, $fields["end_time"]) === 1
        && $fields["end_time"] > $fields["start_time"];
    if (!$timesValid) {
        return "Periksa kembali waktu mulai dan waktu selesai.";
    }

    if (!in_array(
        $fields["level"],
        ["Semua tingkat", "Pemula", "Menengah", "Lanjutan"],
        true
    )) {
        return "Tingkat aktivitas tidak valid.";
    }

    foreach (["province", "regency", "district", "village"] as $key) {
        if (
            !isset($locationCodes[$key])
            || !is_string($locationCodes[$key])
            || $locationCodes[$key] === ""
            || strlen($locationCodes[$key]) > 20
        ) {
            return "Lengkapi pilihan wilayah dengan benar.";
        }
    }

    if (!is_int($capacity) || $capacity < 2 || $capacity > 500) {
        return "Kapasitas peserta harus antara 2 sampai 500 orang.";
    }

    return null;
}
