<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$host = getenv("MYSQLHOST") ?: "127.0.0.1";
$user = getenv("MYSQLUSER") ?: "root";
$password = getenv("MYSQLPASSWORD") ?: "";
$database = getenv("MYSQLDATABASE") ?: "reclub";
$port = (int)(getenv("MYSQLPORT") ?: 3307);

try {
    $conn = mysqli_connect(
        $host,
        $user,
        $password,
        $database,
        $port
    );

    mysqli_set_charset($conn, "utf8mb4");
} catch (Throwable $e) {
    error_log("ReClub database connection failed: " . $e->getMessage());
    http_response_code(500);
    exit("Layanan ReClub tidak tersedia saat ini.");
}

if (!$conn) {
    error_log("ReClub database connection failed: " . mysqli_connect_error());
    http_response_code(500);
    exit("Layanan ReClub tidak tersedia saat ini.");
}