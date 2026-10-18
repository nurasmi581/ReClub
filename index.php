
<?php
// Memulai sesi untuk menyimpan status login
session_start();

// Menghubungkan halaman login dengan database
require_once "koneksi.php";

// Jika pengguna sudah login, langsung buka beranda
if (isset($_SESSION["user_id"])) {
    header("Location: beranda.php");
    exit;
}

// Menyiapkan pesan kesalahan
$pesan = "";

// Memeriksa apakah formulir login dikirim
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Mengambil username dari formulir
    $username = trim($_POST["username"] ?? "");

    // Mengambil password dari formulir
    $password = $_POST["password"] ?? "";

    // Mencari akun berdasarkan username
    $sql = mysqli_prepare(
        $conn,
        "SELECT id, username, password FROM users WHERE username = ?"
    );

    // Memasukkan username ke parameter SQL
    mysqli_stmt_bind_param($sql, "s", $username);

    // Menjalankan pencarian akun
    mysqli_stmt_execute($sql);

    // Mengambil hasil pencarian
    $hasil = mysqli_stmt_get_result($sql);

    // Mengambil satu baris data pengguna
    $user = mysqli_fetch_assoc($hasil);

    // Memeriksa apakah akun ditemukan dan password cocok
    if ($user && password_verify($password, $user["password"])) {

        // Mengganti ID sesi untuk keamanan setelah login
        session_regenerate_id(true);

        // Menyimpan ID pengguna dalam sesi
        $_SESSION["user_id"] = $user["id"];

        // Menyimpan username dalam sesi
        $_SESSION["username"] = $user["username"];

        // Mengarahkan pengguna ke halaman beranda
        header("Location: beranda.php");
        exit;

    } else {

        // Menampilkan pesan jika login gagal
        $pesan = "Username atau password salah!";
    }

    // Menutup pernyataan SQL
    mysqli_stmt_close($sql);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <!-- Mengatur karakter halaman -->
    <meta charset="UTF-8">

    <!-- Membuat tampilan responsif -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Judul halaman login -->
    <title>Login Matador VBC</title>

    <style>
        /* Mengatur ukuran elemen agar lebih mudah dikendalikan */
        * {
            box-sizing: border-box;
        }

        /* Mengatur tampilan seluruh halaman */
        body {
            margin: 0;
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, #ecde0f, #ffffff);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        /* Membuat kotak login */
        .login-box {
            background: white;
            width: 350px;
            max-width: 95%;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 5px 20px #0002;
        }

        /* Mengatur judul login */
        h2 {
            text-align: center;
            color: #af0d0d;
        }

        /* Mengatur kolom input */
        input {
            width: 100%;
            padding: 12px;
            margin: 10px 0;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        /* Mengatur tombol login */
        button {
            width: 100%;
            padding: 12px;
            background: #ecde0f;
            border: none;
            border-radius: 5px;
            font-weight: bold;
            cursor: pointer;
        }

        /* Tautan untuk pengguna yang belum memiliki akun */
        .daftar {
            margin-top: 18px;
            text-align: center;
        }

        .daftar a {
            color: #af0d0d;
            font-weight: bold;
        }

        /* Mengatur pesan kesalahan */
        .pesan {
            color: red;
            text-align: center;
        }
    </style>
</head>
<body>

    <!-- Kotak utama login -->
    <div class="login-box">

        <!-- Nama website -->
        <h2>Matador VBC</h2>

        <!-- Petunjuk login -->
        <p style="text-align:center">
            Silakan login terlebih dahulu
        </p>

        <!-- Menampilkan pesan kesalahan jika ada -->
        <?php if ($pesan !== ""): ?>
            <p class="pesan">
                <?= htmlspecialchars($pesan) ?>
            </p>
        <?php endif; ?>

        <!-- Mengirim username dan password ke PHP -->
        <form method="POST" action="index.php">

            <!-- Kolom username -->
            <input
                type="text"
                name="username"
                placeholder="Masukkan username"
                autocomplete="username"
                required
            >

            <!-- Kolom password -->
            <input
                type="password"
                name="password"
                placeholder="Masukkan password"
                autocomplete="current-password"
                required
            >

            <!-- Tombol untuk menjalankan proses login -->
            <button type="submit">Login</button>
        </form>

        <p class="daftar">
            Belum punya akun? <a href="buatakun.php">Buat akun</a>
        </p>
    </div>

</body>
</html>
