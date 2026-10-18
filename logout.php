
<?php
// Memulai sesi pengguna
session_start();

// Menghapus seluruh data login dari variabel sesi
$_SESSION = [];

// Menghapus sesi login yang sedang digunakan
session_destroy();

// Mengarahkan pengguna kembali ke halaman login
header("Location: index.php");

// Menghentikan program setelah berpindah halaman
exit;
?>
