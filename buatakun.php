
<?php
// Memanggil koneksi database
require_once __DIR__ . "/koneksi.php";

// Menyiapkan pesan untuk pengguna
$pesan = "";

// Memeriksa apakah formulir telah dikirim
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Mengambil username dari formulir
    $username = trim($_POST["username"] ?? "");

    // Mengambil password dari formulir
    $password = $_POST["password"] ?? "";

    // Memeriksa kelengkapan username dan panjang password
    if ($username === "" || strlen($password) < 8) {

        // Memberikan pesan jika data tidak memenuhi syarat
        $pesan = "Username wajib diisi dan password minimal 8 karakter.";

    } else {

        // Mengubah password menjadi hash yang aman
        $hash = password_hash($password, PASSWORD_DEFAULT);

        // Menyiapkan perintah untuk menyimpan akun
        $sql = mysqli_prepare(
            $conn,
            "INSERT INTO users (username, password) VALUES (?, ?)"
        );

        // Memasukkan username dan hash password ke perintah SQL
        mysqli_stmt_bind_param($sql, "ss", $username, $hash);

        // Menjalankan perintah penyimpanan akun
        try {
            mysqli_stmt_execute($sql);
            $pesan = "Akun berhasil dibuat. Silakan login.";
        } catch (mysqli_sql_exception $e) {
            // Menampilkan pesan untuk username yang sudah terdaftar
            if ($e->getCode() === 1062) {
                $pesan = "Username sudah digunakan. Silakan gunakan username lain atau login.";
            } else {
                $pesan = "Akun gagal dibuat.";
            }
        }

        // Menutup pernyataan SQL
        mysqli_stmt_close($sql);
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <!-- Mengatur karakter halaman -->
    <meta charset="UTF-8">

    <!-- Mengatur tampilan agar responsif -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Menentukan judul tab browser -->
    <title>Buat Akun Matador VBC</title>
</head>
<body>

    <!-- Menampilkan judul halaman -->
    <h2>Buat Akun Matador VBC</h2>

    <!-- Menampilkan pesan hasil pendaftaran -->
    <p><?= htmlspecialchars($pesan) ?></p>

    <!-- Formulir untuk membuat akun baru -->
    <form method="POST">

        <!-- Kolom untuk memasukkan username -->
        <label>Username:</label>
        <input type="text" name="username" required>

        <br><br>

        <!-- Kolom untuk memasukkan password -->
        <label>Password:</label>
        <input
            type="password"
            name="password"
            minlength="8"
            required
        >

        <br><br>

        <!-- Tombol untuk mengirim data akun -->
        <button type="submit">Buat Akun</button>
    </form>

    <!-- Tautan kembali ke halaman login -->
    <p><a href="index.php">Kembali ke Login</a></p>

</body>
</html>
