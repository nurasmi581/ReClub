<?php
if (PHP_SAPI !== "cli") {
    http_response_code(403);
    exit("Jalankan file ini dari Command Prompt/PowerShell dengan PHP CLI.\n");
}

set_time_limit(0);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$statePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
    . "reclub-wilayah-" . hash("sha256", __DIR__) . ".json";
$lockPath = $statePath . ".lock";
$lock = fopen($lockPath, "c");

if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Proses impor wilayah lain sedang berjalan.\n");
    exit(1);
}

try {
    require_once __DIR__ . "/koneksi.php";

    $args = $argv ?? [];
    if (in_array("--help", $args, true)) {
        echo "Penggunaan: php impor_wilayah.php [--restart]\n";
        echo "             php impor_wilayah.php --check\n";
        echo "--restart menghapus checkpoint agar impor dimulai ulang.\n";
        echo "--check menguji API dan tabel tanpa menyimpan data.\n";
        exit(0);
    }

    $checkOnly = in_array("--check", $args, true);
    if (!$checkOnly && in_array("--restart", $args, true) && is_file($statePath)) {
        if (!unlink($statePath)) {
            throw new RuntimeException("Checkpoint impor tidak dapat dihapus.");
        }
    }

    $table = mysqli_query($conn, "SHOW TABLES LIKE 'lokasi_tempat'");
    if (mysqli_num_rows($table) === 0) {
        throw new RuntimeException(
            "Tabel lokasi_tempat tidak ditemukan pada database yang terhubung."
        );
    }

    $requiredColumns = [
        "kode_wilayah",
        "nama_wilayah",
        "tingkat",
        "kode_induk",
    ];
    $columnsResult = mysqli_query($conn, "SHOW COLUMNS FROM lokasi_tempat");
    $availableColumns = [];
    while ($column = mysqli_fetch_assoc($columnsResult)) {
        $availableColumns[] = $column["Field"];
    }
    foreach ($requiredColumns as $column) {
        if (!in_array($column, $availableColumns, true)) {
            throw new RuntimeException(
                "Kolom wajib lokasi_tempat tidak ditemukan: " . $column
            );
        }
    }

    $saveState = static function (array $state) use ($statePath): void {
        $temporaryPath = $statePath . ".tmp";
        $json = json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        if (file_put_contents($temporaryPath, $json, LOCK_EX) === false) {
            throw new RuntimeException("Checkpoint impor gagal disimpan.");
        }
        if (!rename($temporaryPath, $statePath)) {
            throw new RuntimeException("Checkpoint impor gagal diperbarui.");
        }
    };

    $fetchData = static function (string $url): array {
        $context = stream_context_create([
            "http" => [
                "method" => "GET",
                "timeout" => 25,
                "ignore_errors" => true,
                "header" => "Accept: application/json\r\n"
                    . "User-Agent: ReClub-Wilayah-Importer/1.0\r\n",
            ],
        ]);

        $lastError = "Tidak diketahui";
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $response = @file_get_contents($url, false, $context);
            $statusLine = $http_response_header[0] ?? "";
            if ($response !== false && preg_match('/\s200\s/', $statusLine)) {
                try {
                    $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $exception) {
                    throw new RuntimeException(
                        "Respons API bukan JSON yang valid: " . $url,
                        0,
                        $exception
                    );
                }

                if (!isset($decoded["data"]) || !is_array($decoded["data"])) {
                    throw new RuntimeException(
                        "Struktur data API tidak sesuai: " . $url
                    );
                }
                usleep(150000);
                return $decoded["data"];
            }

            $lastError = $statusLine !== ""
                ? $statusLine
                : "API tidak dapat dihubungi";
            if ($attempt < 3) {
                sleep($attempt);
            }
        }

        throw new RuntimeException(
            "Gagal mengambil " . $url . " setelah 3 percobaan (" . $lastError . ")."
        );
    };

    $upsertData = static function (
        array $items,
        string $level,
        ?string $parentCode
    ) use ($conn): void {
        $patterns = [
            "Provinsi" => '/\A\d{2}\z/',
            "Kabupaten/Kota" => '/\A\d{2}\.\d{2}\z/',
            "Kecamatan" => '/\A\d{2}\.\d{2}\.\d{2}\z/',
            "Desa/Kelurahan" => '/\A\d{2}\.\d{2}\.\d{2}\.\d{4}\z/',
        ];

        if (!isset($patterns[$level])) {
            throw new RuntimeException("Tingkat wilayah tidak dikenal.");
        }

        if ($level === "Provinsi") {
            if ($parentCode !== null) {
                throw new RuntimeException("Kode induk provinsi tidak valid.");
            }
        } elseif (
            !is_string($parentCode) ||
            !preg_match('/\A\d{2}(?:\.\d{2}){0,2}\z/', $parentCode)
        ) {
            throw new RuntimeException("Kode induk wilayah tidak valid.");
        }

        $stmt = mysqli_prepare($conn, "
            INSERT INTO lokasi_tempat
                (kode_wilayah, nama_wilayah, tingkat, kode_induk)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                nama_wilayah = VALUES(nama_wilayah),
                tingkat = VALUES(tingkat),
                kode_induk = VALUES(kode_induk)
        ");

        mysqli_begin_transaction($conn);

        try {
            foreach ($items as $item) {
                if (
                    !is_array($item) ||
                    !isset($item["code"], $item["name"]) ||
                    !is_string($item["code"]) ||
                    !is_string($item["name"])
                ) {
                    throw new RuntimeException("Format data wilayah tidak valid.");
                }

                $code = $item["code"];
                $name = trim($item["name"]);

                if (
                    !preg_match($patterns[$level], $code) ||
                    strlen($code) > 20
                ) {
                    throw new RuntimeException("Format kode wilayah tidak valid.");
                }

                if (
                    $name === "" ||
                    preg_match('/[\x00-\x1F\x7F]/', $name) ||
                    !preg_match('/\A.{1,100}\z/us', $name)
                ) {
                    throw new RuntimeException("Nama wilayah tidak valid.");
                }

                if (
                    $level !== "Provinsi" &&
                    !str_starts_with($code, $parentCode . ".")
                ) {
                    throw new RuntimeException("Hubungan kode wilayah tidak valid.");
                }

                mysqli_stmt_bind_param(
                    $stmt,
                    "ssss",
                    $code,
                    $name,
                    $level,
                    $parentCode
                );

                mysqli_stmt_execute($stmt);
            }

            mysqli_commit($conn);
        } catch (Throwable $exception) {
            mysqli_rollback($conn);
            mysqli_stmt_close($stmt);
            throw $exception;
        }

        mysqli_stmt_close($stmt);
    };

    $apiBase = "https://wilayah.id/api";
    if ($checkOnly) {
        $provinces = $fetchData($apiBase . "/provinces.json");
        echo "Koneksi database berhasil; tabel lokasi_tempat tersedia.\n";
        echo "API wilayah.id berhasil; provinsi ditemukan: "
            . count($provinces) . "\n";
        exit(0);
    }

    if (is_file($statePath)) {
        $savedJson = file_get_contents($statePath);

        if (!is_string($savedJson)) {
            throw new RuntimeException("Checkpoint tidak dapat dibaca.");
        }

        $state = json_decode($savedJson, true, 512, JSON_THROW_ON_ERROR);

        $validPhases = [
            "mulai",
            "kabupaten",
            "kecamatan",
            "desa",
            "selesai",
        ];

        $queuePatterns = [
            "antrian_provinsi" => '/\A\d{2}\z/',
            "antrian_kabupaten" => '/\A\d{2}\.\d{2}\z/',
            "antrian_kecamatan" => '/\A\d{2}\.\d{2}\.\d{2}\z/',
        ];

        $countKeys = [
            "provinsi",
            "kabupaten_kota",
            "kecamatan",
            "desa_kelurahan",
        ];

        if (
            !is_array($state) ||
            !isset($state["fase"]) ||
            !is_string($state["fase"]) ||
            !in_array($state["fase"], $validPhases, true) ||
            !isset(
                $state["antrian_provinsi"],
                $state["antrian_kabupaten"],
                $state["antrian_kecamatan"],
                $state["jumlah"]
            ) ||
            !is_array($state["jumlah"])
        ) {
            throw new RuntimeException(
                "Checkpoint rusak. Periksa file sementara atau jalankan dengan --restart."
            );
        }

        foreach ($queuePatterns as $queueName => $codePattern) {
            if (!is_array($state[$queueName])) {
                throw new RuntimeException("Antrean checkpoint tidak valid.");
            }

            foreach ($state[$queueName] as $queuedCode) {
                if (
                    !is_string($queuedCode) ||
                    !preg_match($codePattern, $queuedCode)
                ) {
                    throw new RuntimeException("Kode antrean checkpoint tidak valid.");
                }
            }
        }

        foreach ($countKeys as $countKey) {
            if (
                !array_key_exists($countKey, $state["jumlah"]) ||
                !is_int($state["jumlah"][$countKey]) ||
                $state["jumlah"][$countKey] < 0
            ) {
                throw new RuntimeException("Penghitung checkpoint tidak valid.");
            }
        }
    } else {
        $state = [
            "fase" => "mulai",
            "antrian_provinsi" => [],
            "antrian_kabupaten" => [],
            "antrian_kecamatan" => [],
            "jumlah" => [
                "provinsi" => 0,
                "kabupaten_kota" => 0,
                "kecamatan" => 0,
                "desa_kelurahan" => 0,
            ],
        ];
    }

    if ($state["fase"] === "selesai") {
        echo "Impor sudah selesai. Gunakan --restart jika ingin menyinkronkan ulang.\n";
        exit(0);
    }

    $processedParents = 0;

    while ($state["fase"] !== "selesai") {
        if ($state["fase"] === "mulai") {
            $items = $fetchData($apiBase . "/provinces.json");
            $upsertData($items, "Provinsi", null);
            $state["jumlah"]["provinsi"] = count($items);
            $state["antrian_provinsi"] = array_column($items, "code");
            $state["fase"] = "kabupaten";
            $saveState($state);
            echo "Provinsi disimpan: " . count($items) . "\n";
            continue;
        }

        if ($state["fase"] === "kabupaten") {
            if (!$state["antrian_provinsi"]) {
                $state["fase"] = "kecamatan";
                $saveState($state);
                continue;
            }

            $parentCode = array_shift($state["antrian_provinsi"]);
            $items = $fetchData(
                $apiBase . "/regencies/" . rawurlencode($parentCode) . ".json"
            );
            $upsertData($items, "Kabupaten/Kota", $parentCode);
            $state["jumlah"]["kabupaten_kota"] += count($items);
            $state["antrian_kabupaten"] = array_merge(
                $state["antrian_kabupaten"],
                array_column($items, "code")
            );
            $saveState($state);
            $processedParents++;
            if ($processedParents % 10 === 0) {
                echo "Kabupaten/kota diproses: "
                    . $state["jumlah"]["kabupaten_kota"] . "\n";
            }
            continue;
        }

        if ($state["fase"] === "kecamatan") {
            if (!$state["antrian_kabupaten"]) {
                $state["fase"] = "desa";
                $saveState($state);
                continue;
            }

            $parentCode = array_shift($state["antrian_kabupaten"]);
            $items = $fetchData(
                $apiBase . "/districts/" . rawurlencode($parentCode) . ".json"
            );
            $upsertData($items, "Kecamatan", $parentCode);
            $state["jumlah"]["kecamatan"] += count($items);
            $state["antrian_kecamatan"] = array_merge(
                $state["antrian_kecamatan"],
                array_column($items, "code")
            );
            $saveState($state);
            $processedParents++;
            if ($processedParents % 25 === 0) {
                echo "Kecamatan diproses: " . $state["jumlah"]["kecamatan"] . "\n";
            }
            continue;
        }

        if ($state["fase"] === "desa") {
            if (!$state["antrian_kecamatan"]) {
                $state["fase"] = "selesai";
                $saveState($state);
                continue;
            }

            $parentCode = array_shift($state["antrian_kecamatan"]);
            $items = $fetchData(
                $apiBase . "/villages/" . rawurlencode($parentCode) . ".json"
            );
            $upsertData($items, "Desa/Kelurahan", $parentCode);
            $state["jumlah"]["desa_kelurahan"] += count($items);
            $saveState($state);
            $processedParents++;
            if ($processedParents % 50 === 0) {
                echo "Desa/kelurahan diproses: "
                    . $state["jumlah"]["desa_kelurahan"] . "\n";
            }
            continue;
        }

        throw new RuntimeException("Tahap impor tidak dikenal: " . $state["fase"]);
    }

    echo "Impor wilayah selesai:\n";
    foreach ($state["jumlah"] as $level => $count) {
        echo "- " . $level . ": " . $count . "\n";
    }
    echo "Jika API gagal, jalankan kembali perintah yang sama untuk melanjutkan.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, "Impor wilayah gagal: " . $exception->getMessage() . "\n");
    exit(1);
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
