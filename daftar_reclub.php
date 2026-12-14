<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";

$csrfToken = reclub_csrf_token();
$maxPasswordBytes = reclub_password_max_bytes();
$pesan = "";
$berhasil = false;
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
        http_response_code(403);
        exit("Permintaan ditolak karena token keamanan tidak valid.");
    }

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $passwordError = is_string($password)
        ? reclub_password_validation_error($password)
        : "Password tidak valid.";

    if ($username === "") {
        $pesan = "Username wajib diisi.";
    } elseif ($passwordError !== null) {
        $pesan = $passwordError;
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $sql = mysqli_prepare(
            $conn,
            "INSERT INTO pengguna (nama_pengguna, kata_sandi) VALUES (?, ?)"
        );
        mysqli_stmt_bind_param($sql, "ss", $username, $hash);
        try {
            mysqli_stmt_execute($sql);
            $pesan = "Akun berhasil dibuat. Silakan login.";
            $berhasil = true;
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                $pesan = "Username sudah digunakan. Silakan gunakan username lain atau login.";
            } else {
                $pesan = "Akun gagal dibuat.";
            }
        }
        mysqli_stmt_close($sql);
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Akun - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 20px;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Inter, Arial, sans-serif;
            color: #17151f;
            background: linear-gradient(135deg, #eef3fb, #f9fbff);
        }
        .signup-box {
            width: 390px;
            max-width: 100%;
            padding: 30px;
            background: #fff;
            border: 1px solid #ebeaf0;
            border-radius: 12px;
            box-shadow: 0 16px 40px rgba(43, 36, 102, 0.12);
        }
        h1 {
            margin: 0;
            color: #0b2f6b;
            text-align: center;
        }
        .auth-logo {
            display: block;
            width: min(190px, 70%);
            height: auto;
            max-height: 120px;
            margin: 0 auto 12px;
            object-fit: contain;
        }
        .intro {
            margin: 10px 0 24px;
            color: #756f82;
            text-align: center;
            line-height: 1.5;
        }
        form {
            display: grid;
            gap: 10px;
        }
        label {
            margin-top: 4px;
            font-size: 14px;
            font-weight: 700;
        }
        input {
            width: 100%;
            min-height: 46px;
            padding: 0 12px;
            border: 1px solid #e5e3ec;
            border-radius: 10px;
            font: inherit;
        }
        input:focus {
            outline: 3px solid rgba(11, 47, 107, 0.16);
            border-color: #0b2f6b;
        }
        .hint {
            margin: -4px 0 4px;
            color: #756f82;
            font-size: 13px;
        }
        button {
            width: 100%;
            min-height: 46px;
            margin-top: 8px;
            border: 0;
            border-radius: 10px;
            color: #fff;
            background: #0b2f6b;
            font: inherit;
            font-weight: 700;
            cursor: pointer;
        }
        button:hover {
            background: #071f4b;
        }
        .pesan {
            margin: 0 0 18px;
            padding: 12px;
            border-radius: 10px;
            text-align: center;
            font-size: 14px;
        }
        .pesan.sukses {
            color: #176b3a;
            background: #eaf8ef;
        }
        .pesan.gagal {
            color: #a12635;
            background: #fff0f1;
        }
        .login {
            margin: 22px 0 0;
            color: #756f82;
            text-align: center;
            font-size: 14px;
        }
        .login a {
            color: #0b2f6b;
            font-weight: 700;
            text-decoration: none;
        }
        .login a:hover {
            text-decoration: underline;
        }
        @media (max-width: 420px) {
            .signup-box {
                padding: 26px 22px;
            }
        }
    </style>
</head>
<body>
    <main class="signup-box">
        <h1><img class="auth-logo" src="ReClub%20Sports%20Community%20Logo.png" alt="Logo ReClub"></h1>
        <p class="intro">Buat akun dan temukan aktivitas olahraga bersama.</p>
        <?php if ($pesan !== ""): ?>
            <p class="pesan <?= $berhasil ? "sukses" : "gagal" ?>" role="status">
                <?= htmlspecialchars($pesan) ?>
            </p>
        <?php endif; ?>
        <form method="POST" action="daftar_reclub.php">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>"
            >
            <label for="username">Username</label>
            <input
                type="text"
                id="username"
                name="username"
                placeholder="Masukkan username"
                autocomplete="username"
                required
            >
            <label for="password">Password</label>
            <input
                type="password"
                id="password"
                name="password"
                placeholder="Buat password"
                minlength="8"
                autocomplete="new-password"
                required
            >
            <p class="hint">
                Gunakan minimal 8 karakter<?php if ($maxPasswordBytes !== null): ?> dan maksimal <?= (int) $maxPasswordBytes ?> byte<?php endif; ?>.
            </p>
            <button type="submit">Buat Akun</button>
        </form>
        <p class="login">Sudah punya akun? <a href="login_reclub.php">Kembali ke Login</a></p>
    </main>
</body>
</html>
