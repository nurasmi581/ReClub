<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();

require_once __DIR__ . "/reclub_lib.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

reclub_require_login();

$userId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
if ($userId === false || $userId <= 0) {
    reclub_clear_session();
    header("Location: login_reclub.php", true, 303);
    exit;
}
$userId = (int) $userId;
$csrfToken = reclub_csrf_token();
$passwordMaxBytes = reclub_password_max_bytes();
$flash = $_SESSION["edit_profil_flash"] ?? null;
unset($_SESSION["edit_profil_flash"]);
$notice = is_array($flash)
    && isset($flash["type"], $flash["message"])
    && is_string($flash["type"])
    && is_string($flash["message"])
    ? $flash
    : null;
$usernameValue = $notice !== null && isset($notice["username"]) && is_string($notice["username"])
    ? $notice["username"]
    : "";

function reclub_profile_redirect(string $type, string $message, string $username): void
{
    $_SESSION["edit_profil_flash"] = [
        "type" => $type,
        "message" => $message,
        "username" => $username,
    ];
    header("Location: edit_profil_reclub.php", true, 303);
    exit;
}

function reclub_profile_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
        http_response_code(403);
        exit("Permintaan ditolak karena token keamanan tidak valid.");
    }

    $rawUsername = $_POST["username"] ?? null;
    $currentPassword = $_POST["current_password"] ?? null;
    $newPassword = $_POST["new_password"] ?? null;
    $passwordConfirmation = $_POST["new_password_confirmation"] ?? null;

    if (
        !is_string($rawUsername)
        || !is_string($currentPassword)
        || !is_string($newPassword)
        || !is_string($passwordConfirmation)
    ) {
        reclub_profile_redirect("error", "Data formulir tidak valid.", "");
    }

    $username = trim($rawUsername);
    if ($username === "") {
        reclub_profile_redirect("error", "Username wajib diisi.", $username);
    }

    $usernameLength = preg_match_all("/./us", $username);
    if ($usernameLength === false) {
        reclub_profile_redirect("error", "Username harus menggunakan teks UTF-8 yang valid.", $username);
    }
    if ($usernameLength > 100) {
        reclub_profile_redirect("error", "Username maksimal 100 karakter.", $username);
    }
    if ($currentPassword === "") {
        reclub_profile_redirect("error", "Masukkan password saat ini untuk menyimpan perubahan.", $username);
    }

    $passwordProvided = $newPassword !== "" || $passwordConfirmation !== "";
    if ($passwordProvided && ($newPassword === "" || $passwordConfirmation === "")) {
        reclub_profile_redirect(
            "error",
            "Isi password baru dan konfirmasinya untuk mengganti password.",
            $username
        );
    }
    if ($passwordProvided) {
        $passwordError = reclub_password_validation_error($newPassword, "Password baru");
        if ($passwordError !== null) {
            reclub_profile_redirect("error", $passwordError, $username);
        }
        if (!hash_equals($newPassword, $passwordConfirmation)) {
            reclub_profile_redirect("error", "Konfirmasi password baru tidak sama.", $username);
        }
    }

    $transactionStarted = false;
    try {
        mysqli_begin_transaction($conn);
        $transactionStarted = true;

        $userStmt = mysqli_prepare(
            $conn,
            "SELECT nama_pengguna, kata_sandi, status
             FROM pengguna
             WHERE id_pengguna = ?
             FOR UPDATE"
        );
        mysqli_stmt_bind_param($userStmt, "i", $userId);
        mysqli_stmt_execute($userStmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($userStmt));
        mysqli_stmt_close($userStmt);

        if (!$user || $user["status"] !== "Aktif") {
            mysqli_rollback($conn);
            $transactionStarted = false;
            reclub_clear_session();
            header("Location: login_reclub.php", true, 303);
            exit;
        }

        if (!password_verify($currentPassword, $user["kata_sandi"])) {
            mysqli_rollback($conn);
            $transactionStarted = false;
            reclub_profile_redirect("error", "Password saat ini tidak sesuai.", $username);
        }

        $usernameChanged = $username !== $user["nama_pengguna"];
        if ($usernameChanged) {
            $duplicateStmt = mysqli_prepare(
                $conn,
                "SELECT id_pengguna
                 FROM pengguna
                 WHERE nama_pengguna = ? AND id_pengguna <> ?
                 LIMIT 1"
            );
            mysqli_stmt_bind_param($duplicateStmt, "si", $username, $userId);
            mysqli_stmt_execute($duplicateStmt);
            $duplicateUser = mysqli_fetch_assoc(mysqli_stmt_get_result($duplicateStmt));
            mysqli_stmt_close($duplicateStmt);

            if ($duplicateUser) {
                mysqli_rollback($conn);
                $transactionStarted = false;
                reclub_profile_redirect("error", "Username sudah digunakan oleh akun lain.", $username);
            }
        }

        if (!$usernameChanged && !$passwordProvided) {
            mysqli_rollback($conn);
            $transactionStarted = false;
            reclub_profile_redirect("info", "Tidak ada perubahan untuk disimpan.", $username);
        }

        if ($passwordProvided) {
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if (!is_string($passwordHash)) {
                mysqli_rollback($conn);
                $transactionStarted = false;
                error_log("ReClub edit profile: failed to hash the new password.");
                reclub_profile_redirect(
                    "error",
                    "Perubahan profil gagal disimpan. Silakan coba kembali.",
                    $username
                );
            }

            $updateStmt = mysqli_prepare(
                $conn,
                "UPDATE pengguna
                 SET nama_pengguna = ?, kata_sandi = ?
                 WHERE id_pengguna = ?"
            );
            mysqli_stmt_bind_param($updateStmt, "ssi", $username, $passwordHash, $userId);
        } else {
            $updateStmt = mysqli_prepare(
                $conn,
                "UPDATE pengguna
                 SET nama_pengguna = ?
                 WHERE id_pengguna = ?"
            );
            mysqli_stmt_bind_param($updateStmt, "si", $username, $userId);
        }

        mysqli_stmt_execute($updateStmt);
        mysqli_stmt_close($updateStmt);
        mysqli_commit($conn);
        $transactionStarted = false;

        $_SESSION["username"] = $username;
        reclub_profile_redirect("success", "Profil berhasil diperbarui.", $username);
    } catch (mysqli_sql_exception $exception) {
        if ($transactionStarted) {
            mysqli_rollback($conn);
        }

        if ($exception->getCode() === 1062) {
            reclub_profile_redirect("error", "Username sudah digunakan oleh akun lain.", $username);
        }

        error_log("ReClub edit profile failed: " . $exception->getMessage());
        reclub_profile_redirect(
            "error",
            "Perubahan profil gagal disimpan. Silakan coba kembali.",
            $username
        );
    }
} elseif ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    header("Allow: GET, POST");
    exit("Metode permintaan tidak diizinkan.");
}

try {
    $profileStmt = mysqli_prepare(
        $conn,
        "SELECT nama_pengguna, peran, status
         FROM pengguna
         WHERE id_pengguna = ?"
    );
    mysqli_stmt_bind_param($profileStmt, "i", $userId);
    mysqli_stmt_execute($profileStmt);
    $profile = mysqli_fetch_assoc(mysqli_stmt_get_result($profileStmt));
    mysqli_stmt_close($profileStmt);
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "edit profile load");
}

if (!$profile || $profile["status"] !== "Aktif") {
    reclub_clear_session();
    header("Location: login_reclub.php", true, 303);
    exit;
}

if ($usernameValue === "") {
    $usernameValue = $profile["nama_pengguna"];
}

$dashboardUrl = "reclub.php";
$dashboardLabel = "Dashboard Pengguna";
if ($profile["peran"] === "Host") {
    $dashboardUrl = "dashboard_host.php";
    $dashboardLabel = "Dashboard Host";
} elseif ($profile["peran"] === "Administrator") {
    $dashboardUrl = "admin_reclub.php";
    $dashboardLabel = "Dashboard Admin";
}
$backUrl = $profile["peran"] === "Pengguna"
    ? $dashboardUrl . "#profil"
    : $dashboardUrl;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Profil - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <link rel="stylesheet" href="reclub.css">
    <style>
        .profile-edit-container {
            max-width: 760px;
        }

        .profile-edit-panel {
            padding: clamp(20px, 4vw, 32px);
        }

        .profile-edit-panel h1 {
            margin: 0 0 8px;
            color: var(--primary);
        }

        .profile-edit-intro,
        .profile-edit-hint {
            color: var(--muted);
            line-height: 1.6;
        }

        .profile-edit-form {
            margin-top: 24px;
        }

        .profile-edit-form input {
            width: 100%;
        }

        .profile-edit-hint {
            margin: -7px 0 0;
            font-size: 13px;
        }

        .profile-edit-notice {
            margin: 18px 0;
            padding: 12px 14px;
            border-radius: 10px;
            line-height: 1.5;
        }

        .profile-edit-notice.success {
            color: #176b3a;
            background: #eaf8ef;
        }

        .profile-edit-notice.error {
            color: #a12635;
            background: #fff0f1;
        }

        .profile-edit-notice.info {
            color: #0b2f6b;
            background: #edf3fc;
        }

        .profile-edit-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 8px;
        }

        @media (max-width: 600px) {
            .profile-edit-actions .button {
                width: 100%;
            }
        }
    </style>
</head>
<body>
<header class="topbar">
    <a class="brand" href="<?= reclub_profile_escape($dashboardUrl) ?>" aria-label="ReClub - <?= reclub_profile_escape($dashboardLabel) ?>">
        <img class="brand-logo" src="ReClub%20Sports%20Community%20Logo.png" alt="ReClub">
    </a>
    <nav class="topnav" aria-label="Navigasi profil">
        <a href="<?= reclub_profile_escape($dashboardUrl) ?>"><?= reclub_profile_escape($dashboardLabel) ?></a>
    </nav>
</header>

<main class="container profile-edit-container">
    <section class="panel profile-edit-panel">
        <h1>Edit Profil</h1>
        <p class="profile-edit-intro">
            Perbarui username akun ReClub. Password baru bersifat opsional.
        </p>

        <?php if ($notice !== null): ?>
            <?php
                $noticeType = in_array($notice["type"], ["success", "error", "info"], true)
                    ? $notice["type"]
                    : "error";
            ?>
            <div class="profile-edit-notice <?= $noticeType ?>"
                 role="<?= $noticeType === "error" ? "alert" : "status" ?>">
                <?= reclub_profile_escape($notice["message"]) ?>
            </div>
        <?php endif; ?>

        <form class="form-grid profile-edit-form" method="POST" action="edit_profil_reclub.php">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= reclub_profile_escape($csrfToken) ?>"
            >
            <label class="span-2">
                Username
                <input
                    type="text"
                    name="username"
                    maxlength="100"
                    autocomplete="username"
                    value="<?= reclub_profile_escape($usernameValue) ?>"
                    required
                >
            </label>
            <label class="span-2">
                Password saat ini
                <input
                    type="password"
                    name="current_password"
                    autocomplete="current-password"
                    required
                >
            </label>
            <label>
                Password baru (opsional)
                <input
                    type="password"
                    name="new_password"
                    minlength="8"
                    <?= $passwordMaxBytes !== null ? 'maxlength="' . (int) $passwordMaxBytes . '"' : "" ?>
                    autocomplete="new-password"
                >
            </label>
            <label>
                Konfirmasi password baru
                <input
                    type="password"
                    name="new_password_confirmation"
                    minlength="8"
                    <?= $passwordMaxBytes !== null ? 'maxlength="' . (int) $passwordMaxBytes . '"' : "" ?>
                    autocomplete="new-password"
                >
            </label>
            <p class="profile-edit-hint span-2">
                Kosongkan kedua kolom password baru jika hanya ingin mengubah username.
                Password baru minimal 8 karakter<?php if ($passwordMaxBytes !== null): ?> dan maksimal <?= (int) $passwordMaxBytes ?> byte<?php endif; ?>.
            </p>
            <div class="profile-edit-actions span-2">
                <button class="button" type="submit">Simpan Perubahan</button>
                <a class="button secondary" href="<?= reclub_profile_escape($backUrl) ?>">Kembali</a>
            </div>
        </form>
    </section>
</main>
</body>
</html>
