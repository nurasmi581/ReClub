
<?php
// Memulai sesi untuk membaca data login pengguna
session_start();

// Memeriksa apakah pengguna sudah login
if (!isset($_SESSION["user_id"])) {

    // Jika belum login, kembalikan pengguna ke halaman login
    header("Location: index.php");

    // Menghentikan program agar beranda tidak ditampilkan
    exit;
}

// Mengambil username dari sesi pengguna
$username = $_SESSION["username"];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <!-- Mengatur karakter dokumen -->
    <meta charset="UTF-8">

    <!-- Mengatur tampilan agar sesuai dengan layar perangkat -->
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Menentukan judul tab browser -->
    <title>Beranda Matador VBC</title>

    <!-- Menghubungkan pustaka ikon Font Awesome -->
    <link rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
        }

        nav {
            background-color: #ecde0f;
            min-height: 60px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 30px;
            gap: 20px;
            flex-wrap: wrap;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo img {
            width: 40px;
            height: 40px;
            object-fit: contain;
        }

        .logo span {
            color: rgb(15, 14, 14);
            font-size: 24px;
            font-weight: bold;
        }

        .menu {
            display: flex;
            gap: 25px;
            align-items: center;
            flex-wrap: wrap;
        }

        .menu a {
            color: rgb(10, 9, 9);
            text-decoration: none;
            font-size: 16px;
            font-weight: bold;
        }

        .menu i {
            margin-right: 7px;
        }

        .menu a:hover {
            color: #f30d21;
        }

        .hero {
            min-height: 280px;
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            padding: 30px 20px;
            background: linear-gradient(135deg, #eaf3ff, #ffffff);
        }

        .hero h1 {
            font-family: Georgia, 'Times New Roman', Times, serif;
            font-size: 40px;
            font-weight: bold;
            color: #af0d0d;
            margin-bottom: 15px;
        }

        .hero p {
            font-family: Georgia, 'Times New Roman', Times, serif;
            font-size: 28px;
            font-weight: bold;
            color: #af0d0d;
        }

        .welcome {
            text-align: center;
            margin: 25px;
            font-size: 18px;
        }

        .logout {
            background: #af0d0d;
            color: white !important;
            padding: 10px 14px;
            border-radius: 5px;
        }
    </style>
</head>
<body>

    <!-- Membuat navbar website -->
    <nav>

        <div class="logo">
            <img src="Matador Volleyball Team Crest.png" alt="Logo Matador VBC">
            <span>Matador VBC</span>
        </div>

        <div class="menu">

            <a href="beranda.php">
                <i class="fa-solid fa-house"></i>Beranda
            </a>
            <a href="#profil">
                <i class="fa-solid fa-user"></i>Profil
            </a>
            <a href="#pengaturan">
                <i class="fa-solid fa-gear"></i>Pengaturan
            </a>
            <a href="logout.php" class="logout">
                <i class="fa-solid fa-right-from-bracket"></i>Logout
            </a>
        </div>
    </nav>

    <div class="welcome">
        Selamat datang,
        <strong><?= htmlspecialchars($username, ENT_QUOTES, "UTF-8") ?></strong>!
    </div>

    <section class="hero">
        <div>
            <h1>
                Selamat Datang
                <i class="fa-solid fa-hand"></i>
            </h1>
            <p>Matador Muda.</p>
        </div>
    </section>
</body>
</html>
