<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
reclub_require_login();

function reclub_report_find_target(
    mysqli $conn,
    string $type,
    int $targetId,
    int $reporterId
): ?array {
    if ($targetId <= 0) {
        return null;
    }

    if ($type === "pengguna") {
        if ($targetId === $reporterId) {
            return null;
        }

        $sql = "SELECT id_pengguna, nama_pengguna
                FROM pengguna
                WHERE id_pengguna = ?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "i", $targetId);
        mysqli_stmt_execute($stmt);
        $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
        mysqli_stmt_close($stmt);

        if ($target === null) {
            return null;
        }

        return [
            "id_dilaporkan" => (int) $target["id_pengguna"],
            "id_aktivitas" => null,
            "label" => "Pengguna: " . (string) $target["nama_pengguna"],
        ];
    }

    if ($type === "aktivitas") {
        $sql = "SELECT id_aktivitas, id_host, judul
                FROM aktivitas
                WHERE id_aktivitas = ?";
        $stmt = mysqli_prepare($conn, $sql);
        mysqli_stmt_bind_param($stmt, "i", $targetId);
        mysqli_stmt_execute($stmt);
        $target = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
        mysqli_stmt_close($stmt);

        if ($target === null || (int) $target["id_host"] === $reporterId) {
            return null;
        }

        return [
            "id_dilaporkan" => null,
            "id_aktivitas" => (int) $target["id_aktivitas"],
            "label" => "Aktivitas: " . (string) $target["judul"],
        ];
    }

    return null;
}

$method = $_SERVER["REQUEST_METHOD"] ?? "";
if (!in_array($method, ["GET", "POST"], true)) {
    http_response_code(405);
    header("Allow: GET, POST");
    exit("Metode permintaan tidak diizinkan.");
}

if (
    $method === "POST"
    && !reclub_validate_csrf_token($_POST["csrf_token"] ?? null)
) {
    http_response_code(403);
    exit("Permintaan ditolak karena token keamanan tidak valid.");
}

$reporterId = (int) $_SESSION["user_id"];
$rawType = $method === "POST"
    ? ($_POST["jenis"] ?? null)
    : ($_GET["jenis"] ?? null);
$type = is_string($rawType) ? $rawType : "";
$rawTargetId = $method === "POST"
    ? ($_POST["id"] ?? null)
    : ($_GET["id"] ?? null);
$targetId = is_scalar($rawTargetId)
    ? filter_var((string) $rawTargetId, FILTER_VALIDATE_INT)
    : false;

if (!in_array($type, ["pengguna", "aktivitas"], true) || $targetId === false || $targetId <= 0) {
    http_response_code(400);
    exit("Target laporan tidak valid.");
}

try {
    $target = reclub_report_find_target($conn, $type, (int) $targetId, $reporterId);
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "load report target");
}
if ($target === null) {
    http_response_code(404);
    exit("Target laporan tidak ditemukan.");
}

$csrfToken = reclub_csrf_token();
$title = "";
$body = "";
$errorMessage = "";

if ($method === "POST") {
    $rawTitle = $_POST["judul"] ?? null;
    $rawBody = $_POST["isi_laporan"] ?? null;
    if (!is_string($rawTitle) || !is_string($rawBody)) {
        $errorMessage = "Judul dan isi laporan harus berupa teks.";
    } elseif (preg_match("//u", $rawTitle) !== 1 || preg_match("//u", $rawBody) !== 1) {
        $errorMessage = "Judul dan isi laporan harus menggunakan teks UTF-8 yang valid.";
    } else {
        $title = trim($rawTitle);
        $body = trim($rawBody);
        $titleLength = preg_match_all("/./us", $title);
        $bodyLength = preg_match_all("/./us", $body);

        if (
            $title === ""
            || $titleLength === false
            || $titleLength > 150
        ) {
            $errorMessage = "Judul laporan wajib diisi maksimal 150 karakter.";
        } elseif (
            $body === ""
            || preg_match("/\\A[\\s\\p{Z}]*\\z/u", $body) === 1
            || $bodyLength === false
            || $bodyLength > 5000
        ) {
            $errorMessage = "Isi laporan wajib diisi maksimal 5.000 karakter.";
        }
    }

    if ($errorMessage === "") {
        $transactionStarted = false;
        try {
            mysqli_begin_transaction($conn);
            $transactionStarted = true;

            $reporterStmt = mysqli_prepare(
                $conn,
                "SELECT id_pengguna
                 FROM pengguna
                 WHERE id_pengguna = ? AND status = 'Aktif'
                 FOR UPDATE"
            );
            mysqli_stmt_bind_param($reporterStmt, "i", $reporterId);
            mysqli_stmt_execute($reporterStmt);
            $activeReporter = mysqli_fetch_assoc(mysqli_stmt_get_result($reporterStmt));
            mysqli_stmt_close($reporterStmt);
            if (!$activeReporter) {
                throw new DomainException("Akun tidak aktif dan tidak dapat mengirim laporan.");
            }

            $target = reclub_report_find_target(
                $conn,
                $type,
                (int) $targetId,
                $reporterId
            );
            if ($target === null) {
                throw new DomainException("Target laporan tidak ditemukan atau tidak valid.");
            }

            $rateLimitStmt = mysqli_prepare($conn, "
                SELECT COUNT(*) AS total
                FROM laporan
                WHERE id_pelapor = ?
                  AND dibuat_pada >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 1 HOUR)
            ");
            mysqli_stmt_bind_param($rateLimitStmt, "i", $reporterId);
            mysqli_stmt_execute($rateLimitStmt);
            $rateLimitRow = mysqli_fetch_assoc(mysqli_stmt_get_result($rateLimitStmt));
            mysqli_stmt_close($rateLimitStmt);
            if ((int) $rateLimitRow["total"] >= 5) {
                throw new DomainException(
                    "Batas pengiriman tercapai. Coba kembali setelah satu jam."
                );
            }

            $reportedUserId = $target["id_dilaporkan"];
            $reportedActivityId = $target["id_aktivitas"];
            $insertStmt = mysqli_prepare($conn, "
                INSERT INTO laporan
                    (id_pelapor, id_dilaporkan, id_aktivitas, judul, isi_laporan)
                VALUES (?, ?, ?, ?, ?)
            ");
            mysqli_stmt_bind_param(
                $insertStmt,
                "iiiss",
                $reporterId,
                $reportedUserId,
                $reportedActivityId,
                $title,
                $body
            );
            mysqli_stmt_execute($insertStmt);
            mysqli_stmt_close($insertStmt);

            mysqli_commit($conn);
            $transactionStarted = false;
            header("Location: laporan_saya.php?terkirim=1", true, 303);
            exit;
        } catch (DomainException $exception) {
            if ($transactionStarted) {
                mysqli_rollback($conn);
            }
            $errorMessage = $exception->getMessage();
        } catch (mysqli_sql_exception $exception) {
            if ($transactionStarted) {
                mysqli_rollback($conn);
            }
            reclub_handle_database_failure($exception, "submit user report");
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporkan - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <link rel="stylesheet" href="reclub.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="reclub.php">
        <img class="brand-logo" src="ReClub%20Sports%20Community%20Logo.png" alt="ReClub">
    </a>
    <nav class="topnav" aria-label="Navigasi laporan">
        <a href="laporan_saya.php">Laporan Saya</a>
        <a href="reclub.php">Dashboard Pengguna</a>
    </nav>
</header>
<main class="container">
    <section class="panel">
        <h1>Laporkan <?= $type === "pengguna" ? "Pengguna" : "Aktivitas" ?></h1>
        <p><?= htmlspecialchars($target["label"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></p>
        <p>Identitas pelapor hanya digunakan oleh Admin untuk meninjau laporan.</p>
        <?php if ($errorMessage !== ""): ?>
            <div class="message" role="alert">
                <?= htmlspecialchars($errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
            </div>
        <?php endif; ?>
        <form class="form-grid" method="POST" action="laporkan.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
            <input type="hidden" name="jenis" value="<?= htmlspecialchars($type, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
            <input type="hidden" name="id" value="<?= (int) $targetId ?>">
            <label class="span-2">
                Judul laporan
                <input type="text" name="judul" maxlength="150" value="<?= htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>" required>
            </label>
            <label class="span-2">
                Isi laporan
                <textarea name="isi_laporan" maxlength="5000" rows="7" required><?= htmlspecialchars($body, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></textarea>
            </label>
            <div class="span-2 hero-actions">
                <button class="button" type="submit">Kirim Laporan</button>
                <a class="button secondary" href="reclub.php">Batal</a>
            </div>
        </form>
    </section>
</main>
</body>
</html>
