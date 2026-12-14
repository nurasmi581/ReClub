<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
header("Content-Type: application/json; charset=utf-8");

function kirim_json(int $status, array $data): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    require_once __DIR__ . "/reclub_lib.php";
    if (!reclub_session_is_active($conn)) {
        reclub_clear_session();
        kirim_json(401, ["error" => "Silakan masuk terlebih dahulu."]);
    }

    $level = $_GET["tingkat"] ?? "";
    $parentCode = trim($_GET["kode_induk"] ?? "");

    $levels = [
        "Provinsi" => null,
        "Kabupaten/Kota" => "Provinsi",
        "Kecamatan" => "Kabupaten/Kota",
        "Desa/Kelurahan" => "Kecamatan",
    ];
    if (!array_key_exists($level, $levels)) {
        kirim_json(400, ["error" => "Tingkat wilayah tidak valid."]);
    }

    if ($level === "Provinsi") {
        $stmt = mysqli_prepare(
            $conn,
            "SELECT kode_wilayah AS kode, nama_wilayah AS nama
             FROM lokasi_tempat
             WHERE tingkat = ?
             ORDER BY nama_wilayah"
        );
        mysqli_stmt_bind_param($stmt, "s", $level);
    } else {
        if (
            $parentCode === "" ||
            !preg_match('/^\d{2}(?:\.\d{2}){0,2}(?:\.\d{4})?$/', $parentCode)
        ) {
            kirim_json(400, ["error" => "Kode wilayah induk tidak valid."]);
        }

        $stmt = mysqli_prepare(
            $conn,
            "SELECT kode_wilayah AS kode, nama_wilayah AS nama
             FROM lokasi_tempat
             WHERE tingkat = ? AND kode_induk = ?
             ORDER BY nama_wilayah"
        );
        mysqli_stmt_bind_param($stmt, "ss", $level, $parentCode);
    }

    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $items = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }
    mysqli_stmt_close($stmt);

    // Desa/Kelurahan belum terimpor: ambil dari wilayah.id sekali, simpan, lalu tampilkan.
    if (
        !$items
        && $level === "Desa/Kelurahan"
        && preg_match('/^\d{2}\.\d{2}\.\d{2}$/', $parentCode)
    ) {
        $check = mysqli_prepare(
            $conn,
            "SELECT 1 FROM lokasi_tempat WHERE kode_wilayah = ? AND tingkat = 'Kecamatan' LIMIT 1"
        );
        mysqli_stmt_bind_param($check, "s", $parentCode);
        mysqli_stmt_execute($check);
        $kecamatanAda = mysqli_fetch_row(mysqli_stmt_get_result($check)) !== null;
        mysqli_stmt_close($check);

        if ($kecamatanAda) {
            $context = stream_context_create(["http" => ["timeout" => 10, "header" => "Accept: application/json\r\n"]]);
            $raw = @file_get_contents("https://wilayah.id/api/villages/" . rawurlencode($parentCode) . ".json", false, $context);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded) && isset($decoded["data"]) && is_array($decoded["data"])) {
                $ins = mysqli_prepare(
                    $conn,
                    "INSERT INTO lokasi_tempat (kode_wilayah, nama_wilayah, tingkat, kode_induk)
                     VALUES (?, ?, 'Desa/Kelurahan', ?)
                     ON DUPLICATE KEY UPDATE nama_wilayah = VALUES(nama_wilayah)"
                );
                foreach ($decoded["data"] as $row) {
                    if (
                        is_array($row) && isset($row["code"], $row["name"])
                        && is_string($row["code"]) && is_string($row["name"])
                        && preg_match('/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/', $row["code"])
                        && strpos($row["code"], $parentCode . ".") === 0
                    ) {
                        $code = $row["code"];
                        $name = trim($row["name"]);
                        mysqli_stmt_bind_param($ins, "sss", $code, $name, $parentCode);
                        mysqli_stmt_execute($ins);
                    }
                }
                mysqli_stmt_close($ins);

                $stmt = mysqli_prepare(
                    $conn,
                    "SELECT kode_wilayah AS kode, nama_wilayah AS nama
                     FROM lokasi_tempat WHERE tingkat = ? AND kode_induk = ? ORDER BY nama_wilayah"
                );
                mysqli_stmt_bind_param($stmt, "ss", $level, $parentCode);
                mysqli_stmt_execute($stmt);
                $result = mysqli_stmt_get_result($stmt);
                while ($row = mysqli_fetch_assoc($result)) {
                    $items[] = $row;
                }
                mysqli_stmt_close($stmt);
            }
        }
    }

    kirim_json(200, ["data" => $items]);
} catch (Throwable $exception) {
    error_log("API wilayah: " . $exception->getMessage());
    kirim_json(500, ["error" => "Gagal mengambil data wilayah."]);
}
