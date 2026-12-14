<?php
if (PHP_SAPI !== "cli") {
    http_response_code(404);
    exit;
}

require_once __DIR__ . "/koneksi.php";

fwrite(STDOUT, "Koneksi database ReClub tersedia.\n");
