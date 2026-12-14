<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";
if (isset($_SESSION["user_id"])) {
    reclub_require_login();
    header("Location: reclub.php");
    exit;
}

$csrfToken = reclub_csrf_token();
$pesan = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!reclub_validate_csrf_token($_POST["csrf_token"] ?? null)) {
        http_response_code(403);
        exit("Permintaan ditolak karena token keamanan tidak valid.");
    }

    $username = $_POST["username"] ?? null;
    $password = $_POST["password"] ?? null;

    if (
        !is_string($username)
        || !is_string($password)
        || trim($username) === ""
        || $password === ""
    ) {
        $pesan = "Username atau password salah!";
    } else {
        $username = trim($username);
        $reservation = null;

        try {
            $reservation = reclub_login_throttle_reserve($username);
            if ($reservation === null) {
                http_response_code(429);
                $user = null;
            } else {
                $user = reclub_authenticate_user($conn, $username, $password);
                reclub_login_throttle_finish($reservation, $user === null);
                $reservation = null;
            }
        } catch (Throwable $exception) {
            if ($reservation !== null) {
                try {
                    reclub_login_throttle_cancel($reservation);
                } catch (Throwable $cleanupException) {
                    error_log("ReClub login throttle cleanup failed: " . $cleanupException->getMessage());
                }
            }
            error_log("ReClub login authentication failed: " . $exception->getMessage());
            $user = null;
            $pesan = "Login belum dapat diproses. Silakan coba lagi.";
        }

        if ($user) {
            session_regenerate_id(true);
            $_SESSION["user_id"] = $user["id_pengguna"];
            $_SESSION["username"] = $user["nama_pengguna"];
            header("Location: reclub.php");
            exit;
        }

        if ($pesan === "") {
            $pesan = "Username atau password salah!";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <style>
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            font-family: Inter, Arial, sans-serif;
            background: linear-gradient(135deg, #eef3fb, #f9fbff);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .login-box {
            background: white;
            width: 390px;
            max-width: 95%;
            padding: 30px;
            border-radius: 12px;
            box-shadow: 0 16px 40px rgba(43, 36, 102, 0.12);
            border: 1px solid #ebeaf0;
        }
        h2 {
            margin: 0 0 12px;
            text-align: center;
            color: #0b2f6b;
            font-size: 30px;
        }
        .auth-logo {
            display: block;
            width: min(190px, 70%);
            height: auto;
            max-height: 120px;
            margin: 0 auto 12px;
            object-fit: contain;
        }
        input {
            width: 100%;
            padding: 12px;
            margin: 10px 0;
            border: 1px solid #e5e3ec;
            border-radius: 10px;
        }
        .password-field {
            position: relative;
        }
        .password-field input {
            padding-right: 48px;
        }
        .password-toggle {
            position: absolute;
            top: 50%;
            right: 8px;
            display: grid;
            width: 36px;
            height: 36px;
            padding: 7px;
            transform: translateY(-50%);
            place-items: center;
            border-radius: 8px;
            color: #0b2f6b;
            background: transparent;
        }
        .password-toggle:hover {
            background: #eef3fb;
        }
        .password-toggle:focus-visible {
            outline: 2px solid #7394c5;
            outline-offset: 2px;
        }
        .password-toggle svg {
            display: block;
            width: 20px;
            height: 20px;
            fill: none;
            stroke: currentColor;
            stroke-linecap: round;
            stroke-linejoin: round;
            stroke-width: 1.8;
        }
        .password-toggle svg[hidden] {
            display: none;
        }
        button {
            width: 100%;
            padding: 12px;
            background: #0b2f6b;
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: bold;
            cursor: pointer;
        }
        button:hover {
            background: #071f4b;
        }
        .daftar {
            margin-top: 18px;
            text-align: center;
        }
        .daftar a {
            color: #0b2f6b;
            font-weight: bold;
        }
        .pesan {
            color: red;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="login-box">
        <h2><img class="auth-logo" src="ReClub%20Sports%20Community%20Logo.png" alt="Logo ReClub"></h2>
        <p style="text-align:center">
            Temukan aktivitas olahraga bersama
        </p>
        <?php if ($pesan !== ""): ?>
            <p class="pesan">
                <?= htmlspecialchars($pesan) ?>
            </p>
        <?php endif; ?>
        <form method="POST" action="login_reclub.php">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>"
            >
            <input
                type="text"
                name="username"
                placeholder="Masukkan username"
                autocomplete="username"
                required
            >
            <div class="password-field">
                <input
                    id="login-password"
                    type="password"
                    name="password"
                    placeholder="Masukkan password"
                    autocomplete="current-password"
                    required
                >
                <button
                    class="password-toggle"
                    type="button"
                    aria-label="Tampilkan password"
                    aria-pressed="false"
                    aria-controls="login-password"
                >
                    <svg class="password-eye" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7Z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    <svg class="password-eye-off" viewBox="0 0 24 24" aria-hidden="true" focusable="false" hidden>
                        <path d="m3 3 18 18"></path>
                        <path d="M10.6 5.2A10.7 10.7 0 0 1 12 5c6.4 0 10 7 10 7a15.7 15.7 0 0 1-3.1 3.9"></path>
                        <path d="M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7a10.7 10.7 0 0 0 4-.8"></path>
                        <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"></path>
                    </svg>
                </button>
            </div>
            <button type="submit">Login</button>
        </form>
        <p class="daftar">
            Belum punya akun? <a href="daftar_reclub.php">Buat akun</a>
        </p>
    </div>
    <script>
        var passwordInput = document.getElementById("login-password");
        var passwordToggle = document.querySelector(".password-toggle");
        var eyeIcon = document.querySelector(".password-eye");
        var eyeOffIcon = document.querySelector(".password-eye-off");

        passwordToggle.addEventListener("click", function () {
            var showPassword = passwordInput.type === "password";
            passwordInput.type = showPassword ? "text" : "password";
            passwordToggle.setAttribute("aria-label", showPassword ? "Sembunyikan password" : "Tampilkan password");
            passwordToggle.setAttribute("aria-pressed", String(showPassword));
            eyeIcon.hidden = showPassword;
            eyeOffIcon.hidden = !showPassword;
        });
    </script>
</body>
</html>