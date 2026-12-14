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
