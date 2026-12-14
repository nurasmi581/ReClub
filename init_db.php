<?php
// Mengimpor reclub_schema.sql saat container start. Aman diulang (IF NOT EXISTS).
mysqli_report(MYSQLI_REPORT_OFF);
$h = getenv("MYSQLHOST") ?: "127.0.0.1";
$u = getenv("MYSQLUSER") ?: "root";
$p = getenv("MYSQLPASSWORD") ?: "";
$port = (int)(getenv("MYSQLPORT") ?: 3307);
$db = getenv("MYSQLDATABASE") ?: "reclub";
for ($i = 0; $i < 30; $i++) {
    $c = @mysqli_connect($h, $u, $p, "", $port);
    if ($c) break;
    sleep(2);
}
if (!$c) { fwrite(STDERR, "init_db: database tidak terjangkau, lewati\n"); exit(0); }
$sql = file_get_contents(__DIR__ . "/reclub_schema.sql");
$sql = preg_replace('/^\s*(CREATE DATABASE[^;]*;|USE\s+\w+;)/mi', '', $sql);
mysqli_query($c, "CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4");
mysqli_select_db($c, $db);
if (!mysqli_multi_query($c, $sql)) { fwrite(STDERR, "init_db: " . mysqli_error($c) . "\n"); exit(0); }
do { mysqli_store_result($c); } while (mysqli_more_results($c) && mysqli_next_result($c));
if (mysqli_errno($c)) fwrite(STDERR, "init_db: " . mysqli_error($c) . "\n");
else echo "init_db: skema siap\n";

// Migrasi: kolom id_percakapan (chat pribadi pengguna dengan host) untuk database yang sudah ada.
$col = mysqli_query($c, "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesan' AND COLUMN_NAME = 'id_percakapan'");
if ($col && mysqli_num_rows($col) === 0) {
    if (mysqli_query($c, "ALTER TABLE pesan ADD COLUMN id_percakapan INT UNSIGNED NULL AFTER id_pengirim, ADD KEY idx_percakapan (id_aktivitas, id_percakapan)")) {
        echo "init_db: kolom id_percakapan ditambahkan\n";
    } else {
        fwrite(STDERR, "init_db: migrasi id_percakapan gagal: " . mysqli_error($c) . "\n");
    }
}

// Bootstrap admin: jadikan ADMIN_USERNAME seorang Administrator bila belum ada admin sama sekali.
$admin = getenv("ADMIN_USERNAME");
if (is_string($admin) && trim($admin) !== "") {
    $r = mysqli_query($c, "SELECT COUNT(*) FROM pengguna WHERE peran = 'Administrator'");
    $row = $r ? mysqli_fetch_row($r) : null;
    if ($row && (int)$row[0] === 0) {
        $st = mysqli_prepare($c, "UPDATE pengguna SET peran = 'Administrator' WHERE nama_pengguna = ?");
        $name = trim($admin);
        mysqli_stmt_bind_param($st, "s", $name);
        mysqli_stmt_execute($st);
        echo "init_db: admin diset untuk " . mysqli_stmt_affected_rows($st) . " akun\n";
    }
}

// Impor data wilayah di latar belakang bila data desa belum lengkap (aman diulang: upsert) (butuh waktu lama; aplikasi tetap berjalan).
$r = mysqli_query($c, "SELECT COUNT(*) FROM lokasi_tempat WHERE tingkat = 'Desa/Kelurahan'");
$row = $r ? mysqli_fetch_row($r) : null;
if ($row && (int)$row[0] === 0 && getenv("SKIP_WILAYAH_IMPORT") !== "1") {
    echo "init_db: impor wilayah dimulai di latar belakang\n";
    exec("nohup php " . escapeshellarg(__DIR__ . "/impor_wilayah.php") . " > /proc/1/fd/1 2>&1 &");
}

// Kategori olahraga awal, hanya bila tabel masih kosong (admin dapat mengubah/menonaktifkan lewat panel).
$r = mysqli_query($c, "SELECT COUNT(*) FROM kategori_olahraga");
$row = $r ? mysqli_fetch_row($r) : null;
if ($row && (int)$row[0] === 0) {
    foreach (["Futsal", "Sepak Bola", "Badminton", "Basket", "Voli", "Lari", "Bersepeda", "Renang", "Tenis Meja", "Tenis", "Senam", "Yoga"] as $nama) {
        $st = mysqli_prepare($c, "INSERT INTO kategori_olahraga (nama_olahraga, deskripsi, status) VALUES (?, ?, 'Aktif')");
        $desc = "Aktivitas " . $nama;
        mysqli_stmt_bind_param($st, "ss", $nama, $desc);
        mysqli_stmt_execute($st);
    }
    echo "init_db: kategori awal ditambahkan\n";
}
