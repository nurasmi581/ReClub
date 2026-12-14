<?php
require_once __DIR__ . "/koneksi.php";
require_once __DIR__ . "/reclub_csrf.php";
require_once __DIR__ . "/reclub_login_security.php";

function reclub_handle_database_failure(Throwable $exception, string $context): void
{
    error_log(
        "ReClub database failure ({$context}): " .
        get_class($exception) .
        " [" . $exception->getCode() . "] " .
        $exception->getMessage()
    );
    http_response_code(500);
    exit("Layanan ReClub sedang mengalami gangguan. Silakan coba kembali nanti.");
}

function reclub_ensure_schema(mysqli $conn): void
{
    $statements = [
        "CREATE TABLE IF NOT EXISTS pengguna (
            id_pengguna INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nama_pengguna VARCHAR(100) NOT NULL,
            kata_sandi VARCHAR(255) NOT NULL,
            peran VARCHAR(20) NOT NULL DEFAULT 'Pengguna',
            status VARCHAR(20) NOT NULL DEFAULT 'Aktif',
            dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_pengguna),
            UNIQUE KEY unik_nama_pengguna (nama_pengguna)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE IF NOT EXISTS kategori_olahraga (
            id_kategori INT UNSIGNED NOT NULL AUTO_INCREMENT,
            nama_olahraga VARCHAR(100) NOT NULL,
            deskripsi TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Aktif',
            dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_kategori),
            UNIQUE KEY nama_olahraga (nama_olahraga)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE IF NOT EXISTS lokasi_tempat (
            id_lokasi INT UNSIGNED NOT NULL AUTO_INCREMENT,
            kode_wilayah VARCHAR(20) NOT NULL,
            nama_wilayah VARCHAR(100) NOT NULL,
            tingkat ENUM('Provinsi', 'Kabupaten/Kota', 'Kecamatan', 'Desa/Kelurahan') NOT NULL,
            kode_induk VARCHAR(20) NULL,
            dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_lokasi),
            UNIQUE KEY kode_wilayah (kode_wilayah),
            KEY kode_induk (kode_induk),
            KEY tingkat (tingkat)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE IF NOT EXISTS aktivitas (
            id_aktivitas INT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_host INT UNSIGNED NOT NULL,
            id_kategori INT UNSIGNED NULL,
            id_lokasi INT UNSIGNED NULL,
            judul VARCHAR(150) NOT NULL,
            olahraga VARCHAR(50) NOT NULL,
            deskripsi TEXT NOT NULL,
            lokasi VARCHAR(180) NOT NULL,
            lintang DECIMAL(10,7) NULL,
            bujur DECIMAL(10,7) NULL,
            tanggal_aktivitas DATE NOT NULL,
            waktu_mulai TIME NOT NULL,
            waktu_selesai TIME NOT NULL,
            kapasitas_peserta INT UNSIGNED NOT NULL DEFAULT 20,
            tingkat VARCHAR(30) NOT NULL DEFAULT 'Semua tingkat',
            status VARCHAR(20) NOT NULL DEFAULT 'Aktif',
            dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_aktivitas),
            INDEX idx_aktivitas_host (id_host),
            INDEX idx_aktivitas_olahraga (olahraga),
            INDEX idx_aktivitas_tanggal (tanggal_aktivitas),
            KEY fk_aktivitas_kategori (id_kategori),
            KEY fk_aktivitas_lokasi (id_lokasi),
            CONSTRAINT fk_aktivitas_host
                FOREIGN KEY (id_host) REFERENCES pengguna (id_pengguna)
                ON DELETE CASCADE,
            CONSTRAINT fk_aktivitas_kategori
                FOREIGN KEY (id_kategori) REFERENCES kategori_olahraga (id_kategori)
                ON DELETE SET NULL,
            CONSTRAINT fk_aktivitas_lokasi
                FOREIGN KEY (id_lokasi) REFERENCES lokasi_tempat (id_lokasi)
                ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE IF NOT EXISTS peserta_aktivitas (
            id_peserta INT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_aktivitas INT UNSIGNED NOT NULL,
            id_pengguna INT UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Menunggu',
            waktu_bergabung TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_peserta),
            UNIQUE KEY unik_peserta_aktivitas (id_aktivitas, id_pengguna),
            INDEX idx_peserta_pengguna (id_pengguna),
            CONSTRAINT fk_peserta_aktivitas
                FOREIGN KEY (id_aktivitas) REFERENCES aktivitas (id_aktivitas)
                ON DELETE CASCADE,
            CONSTRAINT fk_peserta_pengguna
                FOREIGN KEY (id_pengguna) REFERENCES pengguna (id_pengguna)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE IF NOT EXISTS notifikasi (
            id_notifikasi INT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_pengguna INT UNSIGNED NOT NULL,
            judul VARCHAR(150) NOT NULL,
            isi_notifikasi TEXT NOT NULL,
            jenis VARCHAR(50) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Belum Dibaca',
            dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_notifikasi),
            KEY idx_notifikasi_pengguna (id_pengguna),
            CONSTRAINT fk_notifikasi_pengguna
                FOREIGN KEY (id_pengguna)
                REFERENCES pengguna (id_pengguna)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE IF NOT EXISTS laporan (
            id_laporan INT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_pelapor INT UNSIGNED NOT NULL,
            id_dilaporkan INT UNSIGNED NULL,
            id_aktivitas INT UNSIGNED NULL,
            judul VARCHAR(150) NOT NULL,
            isi_laporan TEXT NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'Menunggu',
            tanggapan_admin TEXT NULL,
            dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_laporan),
            KEY idx_pelapor (id_pelapor),
            KEY idx_dilaporkan (id_dilaporkan),
            KEY idx_laporan_aktivitas (id_aktivitas),
            CONSTRAINT fk_laporan_aktivitas
                FOREIGN KEY (id_aktivitas) REFERENCES aktivitas (id_aktivitas)
                ON DELETE SET NULL,
            CONSTRAINT fk_laporan_dilaporkan
                FOREIGN KEY (id_dilaporkan) REFERENCES pengguna (id_pengguna)
                ON DELETE SET NULL,
            CONSTRAINT fk_laporan_pelapor
                FOREIGN KEY (id_pelapor) REFERENCES pengguna (id_pengguna)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE IF NOT EXISTS pesan (
            id_pesan INT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_aktivitas INT UNSIGNED NOT NULL,
            id_pengirim INT UNSIGNED NOT NULL,
            id_percakapan INT UNSIGNED NULL,
            isi_pesan TEXT NOT NULL,
            waktu_kirim TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_pesan),
            KEY idx_aktivitas (id_aktivitas),
            KEY idx_pengirim (id_pengirim),
            KEY idx_percakapan (id_aktivitas, id_percakapan),
            CONSTRAINT fk_pesan_aktivitas
                FOREIGN KEY (id_aktivitas) REFERENCES aktivitas (id_aktivitas)
                ON DELETE CASCADE,
            CONSTRAINT fk_pesan_pengguna
                FOREIGN KEY (id_pengirim) REFERENCES pengguna (id_pengguna)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
        "CREATE TABLE IF NOT EXISTS ulasan (
            id_ulasan INT UNSIGNED NOT NULL AUTO_INCREMENT,
            id_aktivitas INT UNSIGNED NOT NULL,
            id_penilai INT UNSIGNED NOT NULL,
            id_dinilai INT UNSIGNED NOT NULL,
            rating TINYINT UNSIGNED NOT NULL,
            komentar TEXT NULL,
            dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id_ulasan),
            KEY idx_ulasan_aktivitas (id_aktivitas),
            KEY idx_ulasan_penilai (id_penilai),
            KEY idx_ulasan_dinilai (id_dinilai),
            CONSTRAINT fk_ulasan_aktivitas
                FOREIGN KEY (id_aktivitas) REFERENCES aktivitas (id_aktivitas)
                ON DELETE CASCADE,
            CONSTRAINT fk_ulasan_dinilai
                FOREIGN KEY (id_dinilai) REFERENCES pengguna (id_pengguna)
                ON DELETE CASCADE,
            CONSTRAINT fk_ulasan_penilai
                FOREIGN KEY (id_penilai) REFERENCES pengguna (id_pengguna)
                ON DELETE CASCADE,
            CONSTRAINT chk_ulasan_rating CHECK (rating BETWEEN 1 AND 5)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
    ];

    try {
        foreach ($statements as $statement) {
            if (!mysqli_query($conn, $statement)) {
                throw new mysqli_sql_exception(mysqli_error($conn));
            }
        }
    } catch (mysqli_sql_exception $exception) {
        reclub_handle_database_failure($exception, "schema initialization");
    }
}

function reclub_authenticate_user(mysqli $conn, mixed $username, mixed $password): ?array
{
    if (!is_string($username) || !is_string($password)) {
        return null;
    }

    $username = trim($username);
    if ($username === "" || $password === "") {
        return null;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_pengguna, nama_pengguna, kata_sandi, status
         FROM pengguna
         WHERE nama_pengguna = ?"
    );

    if (!$stmt) {
        throw new mysqli_sql_exception(mysqli_error($conn), mysqli_errno($conn));
    }

    try {
        if (!mysqli_stmt_bind_param($stmt, "s", $username)) {
            throw new mysqli_sql_exception(mysqli_stmt_error($stmt), mysqli_stmt_errno($stmt));
        }
        if (!mysqli_stmt_execute($stmt)) {
            throw new mysqli_sql_exception(mysqli_stmt_error($stmt), mysqli_stmt_errno($stmt));
        }

        $result = mysqli_stmt_get_result($stmt);
        if (!$result) {
            throw new mysqli_sql_exception(mysqli_stmt_error($stmt), mysqli_stmt_errno($stmt));
        }
        $user = mysqli_fetch_assoc($result) ?: null;
    } finally {
        mysqli_stmt_close($stmt);
    }

    $storedHash = $user && is_string($user["kata_sandi"] ?? null)
        ? $user["kata_sandi"]
        : null;
    $passwordMatches = reclub_verify_login_password($password, $storedHash);

    if (!$user || $user["status"] !== "Aktif" || !$passwordMatches) {
        return null;
    }

    return [
        "id_pengguna" => (int) $user["id_pengguna"],
        "nama_pengguna" => $user["nama_pengguna"],
    ];
}

function reclub_password_max_bytes(): ?int
{
    return PASSWORD_DEFAULT === PASSWORD_BCRYPT ? 72 : null;
}

function reclub_password_validation_error(string $password, string $label = "Password"): ?string
{
    if (strlen($password) < 8) {
        return $label . " minimal 8 karakter.";
    }

    $maxBytes = reclub_password_max_bytes();
    if ($maxBytes !== null && strlen($password) > $maxBytes) {
        return $label . " maksimal " . $maxBytes . " byte agar seluruh password ikut diverifikasi.";
    }

    return null;
}

function reclub_get_session_user(mysqli $conn): ?array
{
    $userId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
    if ($userId === false || $userId <= 0) {
        return null;
    }

    $stmt = mysqli_prepare(
        $conn,
        "SELECT id_pengguna, peran, status
         FROM pengguna
         WHERE id_pengguna = ?"
    );
    mysqli_stmt_bind_param($stmt, "i", $userId);
    mysqli_stmt_execute($stmt);
    $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);

    return $user;
}

function reclub_session_is_active(mysqli $conn): bool
{
    $user = reclub_get_session_user($conn);
    return $user !== null && $user["status"] === "Aktif";
}

function reclub_clear_session(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function reclub_require_login(): void
{
    global $conn;

    if (!reclub_session_is_active($conn)) {
        reclub_clear_session();
        header("Location: login_reclub.php");
        exit;
    }
}

function reclub_is_admin(mysqli $conn): bool
{
    $user = reclub_get_session_user($conn);
    return $user !== null
        && $user["status"] === "Aktif"
        && $user["peran"] === "Administrator";
}
