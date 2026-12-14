<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    reclub_require_login();

    if (!reclub_is_admin($conn)) {
        header("Location: reclub.php");
        exit;
    }
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "admin access check");
}

function admin_reclub_query(mysqli $conn, string $sql): mysqli_result
{
    $result = mysqli_query($conn, $sql);
    if (!$result) {
        error_log("Dashboard Admin query gagal: " . mysqli_error($conn));
        http_response_code(500);
        exit("Dashboard Admin tidak dapat dimuat saat ini.");
    }

    return $result;
}

function admin_reclub_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
}

function admin_reclub_post_id(string $key): ?int
{
    $value = $_POST[$key] ?? null;
    if (!is_string($value) && !is_int($value)) {
        return null;
    }

    $id = filter_var((string) $value, FILTER_VALIDATE_INT);
    return $id !== false && $id > 0 ? $id : null;
}

function admin_reclub_category_form_data(): array
{
    $name = $_POST["nama_olahraga"] ?? null;
    $description = $_POST["deskripsi"] ?? "";
    if (!is_string($name) || !is_string($description)) {
        return ["error" => "Data kategori tidak valid."];
    }

    $name = trim($name);
    $description = trim($description);
    if ($name === "") {
        return ["error" => "Nama kategori wajib diisi."];
    }

    $nameLength = preg_match_all("/./us", $name);
    if ($nameLength === false) {
        return ["error" => "Nama kategori harus menggunakan teks UTF-8 yang valid."];
    }
    if ($nameLength > 50) {
        return ["error" => "Nama kategori maksimal 50 karakter agar sesuai dengan kolom olahraga pada aktivitas."];
    }

    return [
        "nama_olahraga" => $name,
        "deskripsi" => $description,
        "error" => null,
    ];
}

function admin_reclub_user_form_data(): array
{
    $username = $_POST["username"] ?? null;
    $password = $_POST["password"] ?? null;
    $passwordConfirmation = $_POST["password_confirmation"] ?? null;
    $role = $_POST["role"] ?? null;
    if (
        !is_string($username) ||
        !is_string($password) ||
        !is_string($passwordConfirmation) ||
        !is_string($role)
    ) {
        return ["error" => "Semua kolom pengguna wajib diisi dengan data yang valid."];
    }

    $username = trim($username);
    if ($username === "") {
        return ["error" => "Username wajib diisi."];
    }

    $usernameLength = preg_match_all("/./us", $username);
    if ($usernameLength === false) {
        return ["error" => "Username harus menggunakan teks UTF-8 yang valid."];
    }
    if ($usernameLength > 100) {
        return ["error" => "Username maksimal 100 karakter."];
    }

    $passwordError = reclub_password_validation_error($password);
    if ($passwordError !== null) {
        return ["error" => $passwordError];
    }
    if (!hash_equals($password, $passwordConfirmation)) {
        return ["error" => "Konfirmasi password tidak sama."];
    }
    if (!in_array($role, ["Administrator", "Pengguna"], true)) {
        return ["error" => "Peran yang dipilih tidak valid."];
    }

    return [
        "username" => $username,
        "password" => $password,
        "role" => $role,
        "error" => null,
    ];
}

function admin_reclub_user_edit_form_data(): array
{
    $userId = admin_reclub_post_id("id_pengguna");
    $username = $_POST["username"] ?? null;
    $newPassword = $_POST["new_password"] ?? null;
    $passwordConfirmation = $_POST["new_password_confirmation"] ?? null;
    $role = $_POST["role"] ?? null;
    if (
        $userId === null ||
        !is_string($username) ||
        !is_string($newPassword) ||
        !is_string($passwordConfirmation) ||
        !is_string($role)
    ) {
        return ["error" => "Data pengguna tidak valid."];
    }

    $username = trim($username);
    if ($username === "") {
        return ["error" => "Username wajib diisi."];
    }

    $usernameLength = preg_match_all("/./us", $username);
    if ($usernameLength === false) {
        return ["error" => "Username harus menggunakan teks UTF-8 yang valid."];
    }
    if ($usernameLength > 100) {
        return ["error" => "Username maksimal 100 karakter."];
    }

    if (!in_array($role, ["Administrator", "Pengguna"], true)) {
        return ["error" => "Peran yang dipilih tidak valid."];
    }

    $passwordProvided = $newPassword !== "" || $passwordConfirmation !== "";
    if ($passwordProvided && ($newPassword === "" || $passwordConfirmation === "")) {
        return ["error" => "Isi password baru dan konfirmasinya untuk mengganti password."];
    }
    if ($passwordProvided) {
        $passwordError = reclub_password_validation_error($newPassword, "Password baru");
        if ($passwordError !== null) {
            return ["error" => $passwordError];
        }
        if (!hash_equals($newPassword, $passwordConfirmation)) {
            return ["error" => "Konfirmasi password baru tidak sama."];
        }
    }

    return [
        "id_pengguna" => $userId,
        "username" => $username,
        "role" => $role,
        "password" => $passwordProvided ? $newPassword : null,
        "error" => null,
    ];
}

function admin_reclub_user_status_form_data(): array
{
    $userId = admin_reclub_post_id("id_pengguna");
    $status = $_POST["new_status"] ?? null;
    if ($userId === null || !is_string($status) || !in_array($status, ["Aktif", "Nonaktif"], true)) {
        return ["error" => "Data status pengguna tidak valid."];
    }

    return [
        "id_pengguna" => $userId,
        "status" => $status,
        "error" => null,
    ];
}

function admin_reclub_user_role_error(
    int $userId,
    string $currentRole,
    string $newRole,
    int $administratorCount
): ?string {
    if ($currentRole !== "Administrator" || $newRole !== "Pengguna") {
        return null;
    }
    if ($userId === (int) ($_SESSION["user_id"] ?? 0)) {
        return "Anda tidak dapat mengubah peran Administrator akun yang sedang digunakan.";
    }
    if ($administratorCount <= 1) {
        return "Peran Administrator terakhir tidak dapat diubah menjadi Pengguna.";
    }

    return null;
}

function admin_reclub_lock_administrators(mysqli $conn): array
{
    $administratorRole = "Administrator";
    $administratorLockStmt = mysqli_prepare($conn, "
        SELECT id_pengguna, status
        FROM pengguna
        WHERE peran = ?
        ORDER BY id_pengguna
        FOR UPDATE
    ");
    mysqli_stmt_bind_param($administratorLockStmt, "s", $administratorRole);
    admin_reclub_execute($administratorLockStmt);
    $administratorResult = mysqli_stmt_get_result($administratorLockStmt);

    $administratorCount = 0;
    $activeAdministratorCount = 0;
    $sessionUserId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
    $currentSessionIsActiveAdministrator = false;
    while ($administrator = mysqli_fetch_assoc($administratorResult)) {
        $administratorCount++;
        if ($administrator["status"] === "Aktif") {
            $activeAdministratorCount++;
            if (
                $sessionUserId !== false &&
                $sessionUserId > 0 &&
                (int) $administrator["id_pengguna"] === $sessionUserId
            ) {
                $currentSessionIsActiveAdministrator = true;
            }
        }
    }
    mysqli_stmt_close($administratorLockStmt);

    return [
        "administrator_count" => $administratorCount,
        "active_administrator_count" => $activeAdministratorCount,
        "current_session_is_active_administrator" => $currentSessionIsActiveAdministrator,
    ];
}

function admin_reclub_user_status_error(
    int $userId,
    string $currentRole,
    string $currentStatus,
    string $newStatus,
    int $activeAdministratorCount
): ?string {
    if (!in_array($currentStatus, ["Aktif", "Nonaktif"], true)) {
        return "Status pengguna saat ini tidak valid.";
    }
    if ($newStatus !== "Nonaktif") {
        return null;
    }
    if ($userId === (int) ($_SESSION["user_id"] ?? 0)) {
        return "Anda tidak dapat menonaktifkan akun Administrator yang sedang digunakan.";
    }
    if (
        $currentRole === "Administrator" &&
        $currentStatus === "Aktif" &&
        $activeAdministratorCount <= 1
    ) {
        return "Administrator aktif terakhir tidak dapat dinonaktifkan.";
    }

    return null;
}

function admin_reclub_execute(mysqli_stmt $stmt): void
{
    if (!mysqli_stmt_execute($stmt)) {
        throw new mysqli_sql_exception(
            mysqli_stmt_error($stmt),
            mysqli_stmt_errno($stmt)
        );
    }
}

function admin_reclub_category_redirect(string $type, string $message): void
{
    $_SESSION["admin_category_notice"] = [
        "type" => $type,
        "message" => $message,
    ];
    header("Location: admin_reclub.php#kategori", true, 303);
    exit;
}

function admin_reclub_user_redirect(string $type, string $message): void
{
    $_SESSION["admin_user_notice"] = [
        "type" => $type,
        "message" => $message,
    ];
    header("Location: admin_reclub.php#pengguna", true, 303);
    exit;
}

function admin_reclub_report_redirect(string $type, string $message): void
{
    $_SESSION["admin_report_notice"] = [
        "type" => $type,
        "message" => $message,
    ];
    header("Location: admin_reclub.php#laporan", true, 303);
    exit;
}

try {
if (
    !isset($_SESSION["admin_category_csrf"]) ||
    !is_string($_SESSION["admin_category_csrf"]) ||
    preg_match("/\\A[a-f0-9]{64}\\z/", $_SESSION["admin_category_csrf"]) !== 1
) {
    $_SESSION["admin_category_csrf"] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION["admin_category_csrf"];
$logoutCsrfToken = reclub_csrf_token();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = $_POST["csrf_token"] ?? null;
    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        http_response_code(403);
        exit("Permintaan ditolak karena token keamanan tidak valid.");
    }

    $reportAction = $_POST["report_action"] ?? null;
    if ($reportAction !== null) {
        if (!is_string($reportAction) || $reportAction !== "update_report") {
            http_response_code(400);
            exit("Tindakan laporan tidak valid.");
        }

        $reportId = admin_reclub_post_id("id_laporan");
        $reportStatus = $_POST["status_laporan"] ?? null;
        $adminResponse = $_POST["tanggapan_admin"] ?? null;
        $allowedReportStatuses = ["Menunggu", "Ditinjau", "Selesai", "Ditolak"];
        if (
            $reportId === null ||
            !is_string($reportStatus) ||
            !in_array($reportStatus, $allowedReportStatuses, true) ||
            !is_string($adminResponse) ||
            preg_match("//u", $adminResponse) !== 1
        ) {
            admin_reclub_report_redirect("error", "Data tindak lanjut laporan tidak valid.");
        }

        $responseLength = preg_match_all("/./us", $adminResponse);
        if ($responseLength === false || $responseLength > 5000) {
            admin_reclub_report_redirect("error", "Tanggapan Admin maksimal 5.000 karakter.");
        }
        $adminResponse = trim($adminResponse);
        if (preg_match("/\\A[\\s\\p{Z}]*\\z/u", $adminResponse) === 1) {
            $adminResponse = null;
        }

        $reportTransactionStarted = false;
        try {
            mysqli_begin_transaction($conn);
            $reportTransactionStarted = true;

            $administratorState = admin_reclub_lock_administrators($conn);
            if (!$administratorState["current_session_is_active_administrator"]) {
                mysqli_rollback($conn);
                $reportTransactionStarted = false;
                http_response_code(403);
                exit("Akses Administrator sudah tidak berlaku.");
            }

            $reportLockStmt = mysqli_prepare(
                $conn,
                "SELECT id_laporan FROM laporan WHERE id_laporan = ? FOR UPDATE"
            );
            mysqli_stmt_bind_param($reportLockStmt, "i", $reportId);
            admin_reclub_execute($reportLockStmt);
            $existingReport = mysqli_fetch_assoc(mysqli_stmt_get_result($reportLockStmt));
            mysqli_stmt_close($reportLockStmt);
            if (!$existingReport) {
                mysqli_rollback($conn);
                $reportTransactionStarted = false;
                admin_reclub_report_redirect("error", "Laporan tidak ditemukan.");
            }

            $updateReportStmt = mysqli_prepare(
                $conn,
                "UPDATE laporan
                 SET status = ?, tanggapan_admin = ?
                 WHERE id_laporan = ?"
            );
            mysqli_stmt_bind_param(
                $updateReportStmt,
                "ssi",
                $reportStatus,
                $adminResponse,
                $reportId
            );
            admin_reclub_execute($updateReportStmt);
            mysqli_stmt_close($updateReportStmt);

            if (!mysqli_commit($conn)) {
                throw new mysqli_sql_exception(mysqli_error($conn), mysqli_errno($conn));
            }
            $reportTransactionStarted = false;
        } catch (mysqli_sql_exception $exception) {
            if ($reportTransactionStarted) {
                mysqli_rollback($conn);
            }
            error_log("Gagal menindaklanjuti laporan {$reportId}: " . $exception->getMessage());
            admin_reclub_report_redirect("error", "Tindak lanjut laporan gagal disimpan.");
        }

        admin_reclub_report_redirect("success", "Tindak lanjut laporan berhasil disimpan.");
    }

    $userAction = $_POST["user_action"] ?? null;
    if ($userAction !== null) {
        if (
            !is_string($userAction) ||
            !in_array($userAction, ["add_user", "edit_user", "set_user_status"], true)
        ) {
            http_response_code(400);
            exit("Tindakan pengguna tidak valid.");
        }

        if ($userAction === "set_user_status") {
            $formData = admin_reclub_user_status_form_data();
            if ($formData["error"] !== null) {
                admin_reclub_user_redirect("error", $formData["error"]);
            }

            mysqli_begin_transaction($conn);
            try {
                $administratorState = admin_reclub_lock_administrators($conn);
                if (!$administratorState["current_session_is_active_administrator"]) {
                    mysqli_rollback($conn);
                    http_response_code(403);
                    exit("Akses Administrator sudah tidak berlaku.");
                }

                $targetStmt = mysqli_prepare($conn, "
                    SELECT id_pengguna, peran, status
                    FROM pengguna
                    WHERE id_pengguna = ?
                    FOR UPDATE
                ");
                mysqli_stmt_bind_param($targetStmt, "i", $formData["id_pengguna"]);
                admin_reclub_execute($targetStmt);
                $targetUser = mysqli_fetch_assoc(mysqli_stmt_get_result($targetStmt));
                mysqli_stmt_close($targetStmt);

                if (!$targetUser) {
                    mysqli_rollback($conn);
                    admin_reclub_user_redirect("error", "Pengguna tidak ditemukan.");
                }

                if ($targetUser["status"] === $formData["status"]) {
                    if (!mysqli_commit($conn)) {
                        throw new mysqli_sql_exception(mysqli_error($conn), mysqli_errno($conn));
                    }
                    admin_reclub_user_redirect("success", "Status akun sudah sesuai.");
                }

                $statusError = admin_reclub_user_status_error(
                    (int) $targetUser["id_pengguna"],
                    (string) $targetUser["peran"],
                    (string) $targetUser["status"],
                    $formData["status"],
                    $administratorState["active_administrator_count"]
                );
                if ($statusError !== null) {
                    mysqli_rollback($conn);
                    admin_reclub_user_redirect("error", $statusError);
                }

                $updateStmt = mysqli_prepare(
                    $conn,
                    "UPDATE pengguna SET status = ? WHERE id_pengguna = ?"
                );
                mysqli_stmt_bind_param(
                    $updateStmt,
                    "si",
                    $formData["status"],
                    $formData["id_pengguna"]
                );
                try {
                    admin_reclub_execute($updateStmt);
                } finally {
                    mysqli_stmt_close($updateStmt);
                }

                if (!mysqli_commit($conn)) {
                    throw new mysqli_sql_exception(mysqli_error($conn), mysqli_errno($conn));
                }
                $notice = [
                    "success",
                    $formData["status"] === "Aktif"
                        ? "Akun pengguna berhasil diaktifkan."
                        : "Akun pengguna berhasil dinonaktifkan.",
                ];
            } catch (mysqli_sql_exception $exception) {
                mysqli_rollback($conn);
                error_log(
                    "Gagal mengubah status pengguna {$formData["id_pengguna"]}: " .
                    $exception->getMessage()
                );
                $notice = ["error", "Status akun gagal diubah. Silakan coba kembali."];
            }

            admin_reclub_user_redirect($notice[0], $notice[1]);
        }

        if ($userAction === "edit_user") {
            $formData = admin_reclub_user_edit_form_data();
            if ($formData["error"] !== null) {
                admin_reclub_user_redirect("error", $formData["error"]);
            }

            $passwordHash = null;
            if ($formData["password"] !== null) {
                $passwordHash = password_hash($formData["password"], PASSWORD_DEFAULT);
                if (!is_string($passwordHash)) {
                    error_log("Gagal membuat hash password baru untuk akun pengguna Admin.");
                    admin_reclub_user_redirect("error", "Perubahan akun gagal. Silakan coba kembali.");
                }
            }

            mysqli_begin_transaction($conn);
            try {
                $administratorState = admin_reclub_lock_administrators($conn);
                if (!$administratorState["current_session_is_active_administrator"]) {
                    mysqli_rollback($conn);
                    http_response_code(403);
                    exit("Akses Administrator sudah tidak berlaku.");
                }
                $administratorCount = $administratorState["administrator_count"];

                $targetStmt = mysqli_prepare($conn, "
                    SELECT id_pengguna, peran
                    FROM pengguna
                    WHERE id_pengguna = ?
                    FOR UPDATE
                ");
                mysqli_stmt_bind_param($targetStmt, "i", $formData["id_pengguna"]);
                admin_reclub_execute($targetStmt);
                $targetResult = mysqli_stmt_get_result($targetStmt);
                $targetUser = mysqli_fetch_assoc($targetResult);
                mysqli_stmt_close($targetStmt);

                if (!$targetUser) {
                    mysqli_rollback($conn);
                    admin_reclub_user_redirect("error", "Pengguna tidak ditemukan.");
                }

                $roleError = admin_reclub_user_role_error(
                    (int) $targetUser["id_pengguna"],
                    (string) $targetUser["peran"],
                    $formData["role"],
                    $administratorCount
                );
                if ($roleError !== null) {
                    mysqli_rollback($conn);
                    admin_reclub_user_redirect("error", $roleError);
                }

                if ($passwordHash === null) {
                    $updateStmt = mysqli_prepare($conn, "
                        UPDATE pengguna
                        SET nama_pengguna = ?, peran = ?
                        WHERE id_pengguna = ?
                    ");
                    mysqli_stmt_bind_param(
                        $updateStmt,
                        "ssi",
                        $formData["username"],
                        $formData["role"],
                        $formData["id_pengguna"]
                    );
                } else {
                    $updateStmt = mysqli_prepare($conn, "
                        UPDATE pengguna
                        SET nama_pengguna = ?, peran = ?, kata_sandi = ?
                        WHERE id_pengguna = ?
                    ");
                    mysqli_stmt_bind_param(
                        $updateStmt,
                        "sssi",
                        $formData["username"],
                        $formData["role"],
                        $passwordHash,
                        $formData["id_pengguna"]
                    );
                }
                try {
                    admin_reclub_execute($updateStmt);
                } finally {
                    mysqli_stmt_close($updateStmt);
                }

                if (!mysqli_commit($conn)) {
                    throw new mysqli_sql_exception(mysqli_error($conn), mysqli_errno($conn));
                }
                if ((int) $_SESSION["user_id"] === $formData["id_pengguna"]) {
                    $_SESSION["username"] = $formData["username"];
                }
                $notice = ["success", "Data pengguna berhasil diperbarui."];
            } catch (mysqli_sql_exception $exception) {
                mysqli_rollback($conn);
                if ($exception->getCode() === 1062) {
                    $notice = ["error", "Username tersebut sudah digunakan."];
                } else {
                    error_log("Gagal memperbarui pengguna {$formData["id_pengguna"]}: " . $exception->getMessage());
                    $notice = ["error", "Perubahan akun gagal. Silakan coba kembali."];
                }
            }

            admin_reclub_user_redirect($notice[0], $notice[1]);
        }

        $formData = admin_reclub_user_form_data();
        if ($formData["error"] !== null) {
            admin_reclub_user_redirect("error", $formData["error"]);
        }

        $passwordHash = password_hash($formData["password"], PASSWORD_DEFAULT);
        if (!is_string($passwordHash)) {
            error_log("Gagal membuat hash password untuk akun pengguna Admin.");
            admin_reclub_user_redirect("error", "Akun gagal dibuat. Silakan coba kembali.");
        }

        mysqli_begin_transaction($conn);
        try {
            $administratorState = admin_reclub_lock_administrators($conn);
            if (!$administratorState["current_session_is_active_administrator"]) {
                mysqli_rollback($conn);
                http_response_code(403);
                exit("Akses Administrator sudah tidak berlaku.");
            }

            $stmt = mysqli_prepare($conn, "
                INSERT INTO pengguna (nama_pengguna, kata_sandi, peran)
                VALUES (?, ?, ?)
            ");
            mysqli_stmt_bind_param(
                $stmt,
                "sss",
                $formData["username"],
                $passwordHash,
                $formData["role"]
            );
            try {
                admin_reclub_execute($stmt);
            } finally {
                mysqli_stmt_close($stmt);
            }
            if (!mysqli_commit($conn)) {
                throw new mysqli_sql_exception(mysqli_error($conn), mysqli_errno($conn));
            }
            $notice = ["success", "Pengguna berhasil ditambahkan."];
        } catch (mysqli_sql_exception $exception) {
            mysqli_rollback($conn);
            if ($exception->getCode() === 1062) {
                $notice = ["error", "Username sudah digunakan. Silakan gunakan username lain."];
            } else {
                error_log("Gagal menambahkan pengguna dari Admin: " . $exception->getMessage());
                $notice = ["error", "Akun gagal dibuat. Silakan coba kembali."];
            }
        }

        admin_reclub_user_redirect($notice[0], $notice[1]);
    }

    $action = $_POST["category_action"] ?? "";
    if (!is_string($action)) {
        http_response_code(400);
        exit("Tindakan kategori tidak valid.");
    }

    if ($action === "add_category") {
        $formData = admin_reclub_category_form_data();
        if ($formData["error"] !== null) {
            admin_reclub_category_redirect("error", $formData["error"]);
        }

        $stmt = mysqli_prepare($conn, "
            INSERT INTO kategori_olahraga (nama_olahraga, deskripsi, status)
            VALUES (?, ?, 'Aktif')
        ");
        mysqli_stmt_bind_param(
            $stmt,
            "ss",
            $formData["nama_olahraga"],
            $formData["deskripsi"]
        );
        try {
            admin_reclub_execute($stmt);
            $notice = ["success", "Kategori olahraga berhasil ditambahkan."];
        } catch (mysqli_sql_exception $exception) {
            if ($exception->getCode() === 1062) {
                $notice = ["error", "Nama kategori tersebut sudah digunakan."];
            } else {
                error_log("Gagal menambahkan kategori olahraga: " . $exception->getMessage());
                $notice = ["error", "Kategori gagal ditambahkan. Silakan coba kembali."];
            }
        } finally {
            mysqli_stmt_close($stmt);
        }

        admin_reclub_category_redirect($notice[0], $notice[1]);
    }

    if ($action === "edit_category") {
        $categoryId = admin_reclub_post_id("id_kategori");
        if ($categoryId === null) {
            admin_reclub_category_redirect("error", "ID kategori tidak valid.");
        }

        $formData = admin_reclub_category_form_data();
        if ($formData["error"] !== null) {
            admin_reclub_category_redirect("error", $formData["error"]);
        }

        mysqli_begin_transaction($conn);
        try {
            $findStmt = mysqli_prepare(
                $conn,
                "SELECT nama_olahraga FROM kategori_olahraga WHERE id_kategori = ? FOR UPDATE"
            );
            mysqli_stmt_bind_param($findStmt, "i", $categoryId);
            admin_reclub_execute($findStmt);
            $categoryResult = mysqli_stmt_get_result($findStmt);
            $existingCategory = mysqli_fetch_assoc($categoryResult);
            mysqli_stmt_close($findStmt);

            if (!$existingCategory) {
                mysqli_rollback($conn);
                admin_reclub_category_redirect("error", "Kategori tidak ditemukan.");
            }

            $nameChanged = $existingCategory["nama_olahraga"] !== $formData["nama_olahraga"];
            $updateCategoryStmt = mysqli_prepare(
                $conn,
                "UPDATE kategori_olahraga SET nama_olahraga = ?, deskripsi = ? WHERE id_kategori = ?"
            );
            mysqli_stmt_bind_param(
                $updateCategoryStmt,
                "ssi",
                $formData["nama_olahraga"],
                $formData["deskripsi"],
                $categoryId
            );
            admin_reclub_execute($updateCategoryStmt);
            mysqli_stmt_close($updateCategoryStmt);

            if ($nameChanged) {
                $updateActivitiesStmt = mysqli_prepare(
                    $conn,
                    "UPDATE aktivitas SET olahraga = ? WHERE id_kategori = ?"
                );
                mysqli_stmt_bind_param(
                    $updateActivitiesStmt,
                    "si",
                    $formData["nama_olahraga"],
                    $categoryId
                );
                admin_reclub_execute($updateActivitiesStmt);
                mysqli_stmt_close($updateActivitiesStmt);
            }

            if (!mysqli_commit($conn)) {
                throw new mysqli_sql_exception(mysqli_error($conn), mysqli_errno($conn));
            }
            $notice = ["success", "Kategori olahraga berhasil diperbarui."];
        } catch (mysqli_sql_exception $exception) {
            mysqli_rollback($conn);
            if ($exception->getCode() === 1062) {
                $notice = ["error", "Nama kategori tersebut sudah digunakan."];
            } else {
                error_log("Gagal memperbarui kategori {$categoryId}: " . $exception->getMessage());
                $notice = ["error", "Perubahan kategori gagal. Seluruh perubahan telah dibatalkan."];
            }
        }

        admin_reclub_category_redirect($notice[0], $notice[1]);
    }

    if ($action === "toggle_category") {
        $categoryId = admin_reclub_post_id("id_kategori");
        $targetStatus = $_POST["status"] ?? null;
        if (
            $categoryId === null ||
            !is_string($targetStatus) ||
            !in_array($targetStatus, ["Aktif", "Nonaktif"], true)
        ) {
            admin_reclub_category_redirect("error", "ID atau status kategori tidak valid.");
        }

        mysqli_begin_transaction($conn);
        try {
            $findStmt = mysqli_prepare(
                $conn,
                "SELECT status FROM kategori_olahraga WHERE id_kategori = ? FOR UPDATE"
            );
            mysqli_stmt_bind_param($findStmt, "i", $categoryId);
            admin_reclub_execute($findStmt);
            $categoryResult = mysqli_stmt_get_result($findStmt);
            $existingCategory = mysqli_fetch_assoc($categoryResult);
            mysqli_stmt_close($findStmt);

            if (!$existingCategory) {
                mysqli_rollback($conn);
                admin_reclub_category_redirect("error", "Kategori tidak ditemukan.");
            }
            if (!in_array($existingCategory["status"], ["Aktif", "Nonaktif"], true)) {
                mysqli_rollback($conn);
                admin_reclub_category_redirect("error", "Status kategori saat ini tidak dapat diubah.");
            }

            $expectedStatus = $existingCategory["status"] === "Aktif"
                ? "Nonaktif"
                : "Aktif";
            if ($targetStatus !== $expectedStatus) {
                mysqli_rollback($conn);
                admin_reclub_category_redirect("error", "Status kategori telah berubah. Muat ulang halaman.");
            }

            $updateStatusStmt = mysqli_prepare(
                $conn,
                "UPDATE kategori_olahraga SET status = ? WHERE id_kategori = ?"
            );
            mysqli_stmt_bind_param($updateStatusStmt, "si", $targetStatus, $categoryId);
            admin_reclub_execute($updateStatusStmt);
            mysqli_stmt_close($updateStatusStmt);

            if (!mysqli_commit($conn)) {
                throw new mysqli_sql_exception(mysqli_error($conn), mysqli_errno($conn));
            }
            $notice = [
                "success",
                $targetStatus === "Aktif"
                    ? "Kategori berhasil diaktifkan."
                    : "Kategori berhasil dinonaktifkan.",
            ];
        } catch (mysqli_sql_exception $exception) {
            mysqli_rollback($conn);
            error_log("Gagal mengubah status kategori {$categoryId}: " . $exception->getMessage());
            $notice = ["error", "Status kategori gagal diubah. Tidak ada perubahan yang disimpan."];
        }

        admin_reclub_category_redirect($notice[0], $notice[1]);
    }

    http_response_code(400);
    exit("Tindakan kategori tidak dikenal.");
}

$categoryNotice = $_SESSION["admin_category_notice"] ?? null;
unset($_SESSION["admin_category_notice"]);
$userNotice = $_SESSION["admin_user_notice"] ?? null;
unset($_SESSION["admin_user_notice"]);
$reportNotice = $_SESSION["admin_report_notice"] ?? null;
unset($_SESSION["admin_report_notice"]);
$categorySearch = $_GET["q_kategori"] ?? "";
$categorySearch = is_string($categorySearch) ? trim($categorySearch) : "";
$categoryStatusFilter = $_GET["status_kategori"] ?? "Aktif";
if (
    !is_string($categoryStatusFilter)
    || !in_array($categoryStatusFilter, ["Aktif", "Nonaktif", "Semua"], true)
) {
    $categoryStatusFilter = "Aktif";
}
$categorySearchPattern = "%" . $categorySearch . "%";
$categoryStmt = mysqli_prepare($conn, "
    SELECT
        k.id_kategori,
        k.nama_olahraga,
        k.deskripsi,
        k.status,
        COUNT(a.id_aktivitas) AS jumlah_aktivitas
    FROM kategori_olahraga k
    LEFT JOIN aktivitas a ON a.id_kategori = k.id_kategori
    WHERE (
        k.nama_olahraga LIKE ?
        OR COALESCE(k.deskripsi, '') LIKE ?
        OR k.status LIKE ?
        OR CAST(k.id_kategori AS CHAR) LIKE ?
    )
      AND (? = 'Semua' OR k.status = ?)
    GROUP BY k.id_kategori, k.nama_olahraga, k.deskripsi, k.status
    ORDER BY k.nama_olahraga, k.id_kategori
");
mysqli_stmt_bind_param(
    $categoryStmt,
    "ssssss",
    $categorySearchPattern,
    $categorySearchPattern,
    $categorySearchPattern,
    $categorySearchPattern,
    $categoryStatusFilter,
    $categoryStatusFilter
);
admin_reclub_execute($categoryStmt);
$categories = mysqli_stmt_get_result($categoryStmt);

$userSearch = $_GET["q_pengguna"] ?? "";
$userSearch = is_string($userSearch) ? trim($userSearch) : "";
$userSearchPattern = "%" . $userSearch . "%";
$userStmt = mysqli_prepare($conn, "
    SELECT id_pengguna, nama_pengguna, peran, status, dibuat_pada
    FROM pengguna
    WHERE nama_pengguna LIKE ?
    ORDER BY id_pengguna DESC
");
mysqli_stmt_bind_param($userStmt, "s", $userSearchPattern);
admin_reclub_execute($userStmt);
$users = mysqli_stmt_get_result($userStmt);

$statsResult = admin_reclub_query($conn, "
    SELECT
        (SELECT COUNT(*) FROM pengguna) AS total_pengguna,
        (SELECT COUNT(*) FROM aktivitas) AS total_aktivitas,
        (SELECT COUNT(*) FROM aktivitas WHERE status = 'Aktif') AS aktivitas_aktif,
        (SELECT COUNT(*) FROM aktivitas WHERE status = 'Selesai') AS aktivitas_selesai,
        (SELECT COUNT(*) FROM laporan WHERE status = 'Menunggu') AS laporan_menunggu,
        (SELECT AVG(rating) FROM ulasan) AS rata_rata_rating
");
$stats = mysqli_fetch_assoc($statsResult);

$activities = admin_reclub_query($conn, "
    SELECT
        a.id_aktivitas,
        a.judul,
        a.olahraga,
        a.tanggal_aktivitas,
        a.waktu_mulai,
        a.status,
        a.dibuat_pada,
        u.nama_pengguna AS nama_host,
        (
            SELECT COUNT(*)
            FROM peserta_aktivitas p
            WHERE p.id_aktivitas = a.id_aktivitas
              AND p.status = 'Diterima'
        ) AS peserta_diterima
    FROM aktivitas a
    LEFT JOIN pengguna u ON u.id_pengguna = a.id_host
    ORDER BY a.dibuat_pada DESC
    LIMIT 5
");

$reportPageValue = $_GET["halaman_laporan"] ?? null;
$reportPage = is_scalar($reportPageValue)
    ? filter_var((string) $reportPageValue, FILTER_VALIDATE_INT)
    : false;
$reportPage = $reportPage !== false && $reportPage > 0 ? $reportPage : 1;
$reportPageSize = 20;
$reportCountResult = admin_reclub_query($conn, "SELECT COUNT(*) AS total FROM laporan");
$reportCountRow = mysqli_fetch_assoc($reportCountResult);
$reportTotal = (int) $reportCountRow["total"];
$reportPageCount = max(1, (int) ceil($reportTotal / $reportPageSize));
$reportPage = min($reportPage, $reportPageCount);
$reportOffset = ($reportPage - 1) * $reportPageSize;
$reportsStmt = mysqli_prepare($conn, "
    SELECT
        l.id_laporan,
        l.id_dilaporkan,
        l.id_aktivitas,
        l.judul,
        l.isi_laporan,
        l.status,
        l.tanggapan_admin,
        l.dibuat_pada,
        pelapor.nama_pengguna AS nama_pelapor,
        dilaporkan.nama_pengguna AS nama_dilaporkan,
        a.judul AS judul_aktivitas
    FROM laporan l
    LEFT JOIN pengguna pelapor ON pelapor.id_pengguna = l.id_pelapor
    LEFT JOIN pengguna dilaporkan ON dilaporkan.id_pengguna = l.id_dilaporkan
    LEFT JOIN aktivitas a ON a.id_aktivitas = l.id_aktivitas
    ORDER BY l.dibuat_pada DESC, l.id_laporan DESC
    LIMIT ? OFFSET ?
");
mysqli_stmt_bind_param($reportsStmt, "ii", $reportPageSize, $reportOffset);
admin_reclub_execute($reportsStmt);
$reports = mysqli_stmt_get_result($reportsStmt);
mysqli_stmt_close($reportsStmt);

$locations = admin_reclub_query($conn, "
    SELECT tingkat, COUNT(*) AS jumlah
    FROM lokasi_tempat
    GROUP BY tingkat
    ORDER BY CASE tingkat
        WHEN 'Provinsi' THEN 1
        WHEN 'Kabupaten/Kota' THEN 2
        WHEN 'Kecamatan' THEN 3
        WHEN 'Desa/Kelurahan' THEN 4
        ELSE 5
    END
");

$reviews = admin_reclub_query($conn, "
    SELECT
        r.rating,
        r.komentar,
        r.dibuat_pada,
        a.judul AS judul_aktivitas,
        penilai.nama_pengguna AS nama_penilai,
        dinilai.nama_pengguna AS nama_dinilai
    FROM ulasan r
    LEFT JOIN aktivitas a ON a.id_aktivitas = r.id_aktivitas
    LEFT JOIN pengguna penilai ON penilai.id_pengguna = r.id_penilai
    LEFT JOIN pengguna dinilai ON dinilai.id_pengguna = r.id_dinilai
    ORDER BY r.dibuat_pada DESC
    LIMIT 5
");

$adminName = $_SESSION["username"] ?? "Administrator";
$averageRating = $stats["rata_rata_rating"] === null
    ? "—"
    : number_format((float) $stats["rata_rata_rating"], 1, ",", ".");
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "admin dashboard request");
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <link rel="stylesheet" href="admin_reclub.css">
</head>
<body class="admin-dashboard">
    <header class="admin-header">
        <a class="admin-brand" href="admin_reclub.php" aria-label="ReClub Dashboard Admin">
            <img src="ReClub%20Sports%20Community%20Logo.png" alt="Logo ReClub">
        </a>
        <div class="admin-header-title">
            <span>Panel administrasi</span>
            <h1>Dashboard Admin</h1>
        </div>
        <div class="admin-header-actions">
            <div class="admin-account">
                <span class="admin-avatar" aria-hidden="true"><?= admin_reclub_escape(strtoupper(substr((string) $adminName, 0, 1))) ?></span>
                <span class="admin-account-name"><?= admin_reclub_escape((string) $adminName) ?><small>Administrator</small></span>
            </div>
            <a class="admin-header-link" href="reclub.php">Dashboard Pengguna</a>
            <form class="admin-logout-form" method="POST" action="logout_reclub.php">
                <input type="hidden" name="csrf_token" value="<?= admin_reclub_escape($logoutCsrfToken) ?>">
                <button class="admin-header-link logout" type="submit">Keluar</button>
            </form>
        </div>
    </header>

    <div class="admin-layout">
        <aside class="admin-sidebar">
            <div class="sidebar-heading">Menu Admin</div>
            <nav class="admin-navigation" aria-label="Navigasi Admin">
                <a class="active" href="#dashboard"><span>01</span>Dashboard</a>
                <a href="#pengguna"><span>02</span>Pengguna</a>
                <a href="#aktivitas"><span>03</span>Aktivitas</a>
                <a href="#kategori"><span>04</span>Kategori Olahraga</a>
                <a href="#lokasi"><span>05</span>Lokasi</a>
                <a href="#laporan"><span>06</span>Laporan</a>
                <a href="#ulasan"><span>07</span>Ulasan</a>
                <a href="edit_profil_reclub.php"><span>08</span>Edit Profil</a>
            </nav>
            <div class="sidebar-note">
                <strong>ReClub Admin</strong>
                <span>Pantau komunitas dan aktivitas olahraga.</span>
            </div>
        </aside>

        <main class="admin-main">
            <section class="admin-welcome" id="dashboard">
                <div>
                    <span class="section-eyebrow">Ringkasan ReClub</span>
                    <h2>Selamat datang, <?= admin_reclub_escape((string) $adminName) ?></h2>
                    <p>Pantau perkembangan pengguna, aktivitas, laporan, dan komunitas ReClub dari satu tempat.</p>
                </div>
                <div class="welcome-mark" aria-hidden="true">RC</div>
            </section>

            <section class="admin-stats" aria-label="Statistik aplikasi ReClub">
                <article class="stat-card">
                    <span class="stat-label">Total pengguna</span>
                    <strong><?= (int) $stats["total_pengguna"] ?></strong>
                    <small>Seluruh akun terdaftar</small>
                </article>
                <article class="stat-card">
                    <span class="stat-label">Total aktivitas</span>
                    <strong><?= (int) $stats["total_aktivitas"] ?></strong>
                    <small>Semua aktivitas olahraga</small>
                </article>
                <article class="stat-card">
                    <span class="stat-label">Aktivitas aktif</span>
                    <strong><?= (int) $stats["aktivitas_aktif"] ?></strong>
                    <small>Status Aktif</small>
                </article>
                <article class="stat-card">
                    <span class="stat-label">Aktivitas selesai</span>
                    <strong><?= (int) $stats["aktivitas_selesai"] ?></strong>
                    <small>Status Selesai</small>
                </article>
                <article class="stat-card stat-card-alert">
                    <span class="stat-label">Laporan menunggu</span>
                    <strong><?= (int) $stats["laporan_menunggu"] ?></strong>
                    <small>Perlu ditinjau</small>
                </article>
                <article class="stat-card stat-card-rating">
                    <span class="stat-label">Rata-rata rating</span>
                    <strong><?= admin_reclub_escape($averageRating) ?><small class="rating-scale"><?= $stats["rata_rata_rating"] === null ? "" : " / 5" ?></small></strong>
                    <small><?= $stats["rata_rata_rating"] === null ? "Belum ada ulasan" : "Dari seluruh ulasan" ?></small>
                </article>
            </section>

            <div class="admin-content-grid">
                <section class="admin-panel" id="aktivitas">
                    <div class="panel-heading">
                        <div>
                            <span class="section-eyebrow">Terbaru</span>
                            <h2>Aktivitas terbaru</h2>
                        </div>
                        <span class="panel-count">5 terakhir</span>
                    </div>
                    <div class="panel-list">
                        <?php if (mysqli_num_rows($activities) === 0): ?>
                            <p class="empty-state">Belum ada aktivitas yang tercatat.</p>
                        <?php else: ?>
                            <?php while ($activity = mysqli_fetch_assoc($activities)): ?>
                                <article class="list-item">
                                    <div class="list-item-main">
                                        <h3><?= admin_reclub_escape($activity["judul"]) ?></h3>
                                        <p><?= admin_reclub_escape($activity["olahraga"]) ?> · Host: <?= admin_reclub_escape($activity["nama_host"] ?? "Tidak diketahui") ?></p>
                                        <small><?= admin_reclub_escape(date("d-m-Y H:i", strtotime((string) $activity["dibuat_pada"]))) ?> · <?= (int) $activity["peserta_diterima"] ?> peserta diterima</small>
                                    </div>
                                    <span class="status-pill<?= $activity["status"] === "Aktif" ? " status-active" : "" ?>">
                                        <?= admin_reclub_escape($activity["status"]) ?>
                                    </span>
                                </article>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="admin-panel" id="pengguna">
                    <div class="panel-heading">
                        <div>
                            <span class="section-eyebrow">Komunitas</span>
                            <h2>Daftar Pengguna</h2>
                        </div>
                        <span class="panel-count"><?= mysqli_num_rows($users) ?> akun</span>
                    </div>
                    <div class="user-management">
                        <?php if (is_array($userNotice) && isset($userNotice["type"], $userNotice["message"])): ?>
                            <div class="user-notice <?= $userNotice["type"] === "success" ? "notice-success" : "notice-error" ?>" role="status">
                                <?= admin_reclub_escape($userNotice["message"]) ?>
                            </div>
                        <?php endif; ?>

                        <div class="user-toolbar">
                            <form class="user-search" method="GET" action="admin_reclub.php#pengguna">
                                <label class="visually-hidden" for="user-search-input">Cari berdasarkan username</label>
                                <input
                                    id="user-search-input"
                                    type="search"
                                    name="q_pengguna"
                                    value="<?= admin_reclub_escape($userSearch) ?>"
                                    placeholder="Cari username"
                                >
                                <button type="submit">Cari</button>
                            </form>
                            <details class="user-add">
                                <summary class="user-add-button">+ Tambah Pengguna</summary>
                                <form class="user-add-form" method="POST" action="admin_reclub.php#pengguna">
                                    <input type="hidden" name="csrf_token" value="<?= admin_reclub_escape($csrfToken) ?>">
                                    <input type="hidden" name="user_action" value="add_user">
                                    <h3>Tambah akun pengguna</h3>
                                    <label>
                                        Username
                                        <input
                                            type="text"
                                            name="username"
                                            maxlength="100"
                                            autocomplete="username"
                                            required
                                        >
                                    </label>
                                    <label>
                                        Password
                                        <input
                                            type="password"
                                            name="password"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            required
                                        >
                                    </label>
                                    <label>
                                        Konfirmasi Password
                                        <input
                                            type="password"
                                            name="password_confirmation"
                                            minlength="8"
                                            maxlength="72"
                                            autocomplete="new-password"
                                            required
                                        >
                                    </label>
                                    <label>
                                        Peran
                                        <select name="role" required>
                                            <option value="Pengguna">Pengguna</option>
                                            <option value="Administrator">Administrator</option>
                                        </select>
                                    </label>
                                    <button class="user-add-submit" type="submit">Simpan Pengguna</button>
                                </form>
                            </details>
                        </div>

                        <?php if (mysqli_num_rows($users) === 0): ?>
                            <p class="empty-state">
                                <?= $userSearch === ""
                                    ? "Belum ada pengguna yang terdaftar."
                                    : "Tidak ada pengguna dengan username yang cocok dengan pencarian \"" . admin_reclub_escape($userSearch) . "\"." ?>
                            </p>
                        <?php else: ?>
                            <div class="user-table-wrap">
                                <table class="user-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">ID Pengguna</th>
                                            <th scope="col">Username</th>
                                            <th scope="col">Peran</th>
                                            <th scope="col">Status</th>
                                            <th scope="col">Tanggal Bergabung</th>
                                            <th scope="col">Tindakan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($user = mysqli_fetch_assoc($users)): ?>
                                            <?php $isCurrentUser = (int) $user["id_pengguna"] === (int) $_SESSION["user_id"]; ?>
                                            <?php
                                            $userStatus = (string) $user["status"];
                                            $requestedStatus = $userStatus === "Aktif"
                                                ? "Nonaktif"
                                                : ($userStatus === "Nonaktif" ? "Aktif" : null);
                                            ?>
                                            <tr>
                                                <td><?= (int) $user["id_pengguna"] ?></td>
                                                <td><?= admin_reclub_escape($user["nama_pengguna"]) ?></td>
                                                <td><?= admin_reclub_escape($user["peran"]) ?></td>
                                                <td>
                                                    <span class="status-pill <?= $userStatus === "Aktif" ? "status-active" : "" ?>">
                                                        <?= admin_reclub_escape($userStatus) ?>
                                                    </span>
                                                </td>
                                                <td><?= admin_reclub_escape(date("d-m-Y H:i", strtotime((string) $user["dibuat_pada"]))) ?></td>
                                                <td>
                                                    <details class="user-edit">
                                                        <summary class="user-edit-button">Edit</summary>
                                                        <form class="user-edit-form" method="POST" action="admin_reclub.php#pengguna">
                                                            <input type="hidden" name="csrf_token" value="<?= admin_reclub_escape($csrfToken) ?>">
                                                            <input type="hidden" name="user_action" value="edit_user">
                                                            <input type="hidden" name="id_pengguna" value="<?= (int) $user["id_pengguna"] ?>">
                                                            <h3>Edit Pengguna #<?= (int) $user["id_pengguna"] ?></h3>
                                                            <label>
                                                                Username
                                                                <input
                                                                    type="text"
                                                                    name="username"
                                                                    maxlength="100"
                                                                    autocomplete="username"
                                                                    value="<?= admin_reclub_escape($user["nama_pengguna"]) ?>"
                                                                    required
                                                                >
                                                            </label>
                                                            <label>
                                                                Peran
                                                                <select name="role" required>
                                                                    <option value="Administrator" <?= $user["peran"] === "Administrator" ? "selected" : "" ?>>Administrator</option>
                                                                    <option value="Pengguna" <?= $user["peran"] === "Pengguna" ? "selected" : "" ?><?= $isCurrentUser ? " disabled" : "" ?>>Pengguna</option>
                                                                </select>
                                                            </label>
                                                            <?php if ($isCurrentUser): ?>
                                                                <p class="user-edit-note">Peran Administrator akun yang sedang digunakan tidak dapat diturunkan.</p>
                                                            <?php endif; ?>
                                                            <label>
                                                                Password Baru (opsional)
                                                                <input
                                                                    type="password"
                                                                    name="new_password"
                                                                    minlength="8"
                                                                    maxlength="72"
                                                                    autocomplete="new-password"
                                                                >
                                                            </label>
                                                            <label>
                                                                Konfirmasi Password Baru
                                                                <input
                                                                    type="password"
                                                                    name="new_password_confirmation"
                                                                    minlength="8"
                                                                    maxlength="72"
                                                                    autocomplete="new-password"
                                                                >
                                                            </label>
                                                            <p class="user-edit-note">Kosongkan kedua kolom password untuk mempertahankan password lama.</p>
                                                            <button class="user-add-submit" type="submit">Simpan Perubahan</button>
                                                        </form>
                                                    </details>
                                                    <?php if ($requestedStatus === null): ?>
                                                        <p class="user-edit-note">Status akun tidak valid.</p>
                                                    <?php elseif ($isCurrentUser && $requestedStatus === "Nonaktif"): ?>
                                                        <button
                                                            class="user-edit-button"
                                                            type="button"
                                                            disabled
                                                            title="Anda tidak dapat menonaktifkan akun yang sedang digunakan."
                                                        >Nonaktifkan</button>
                                                        <p class="user-edit-note">Akun yang sedang digunakan tidak dapat dinonaktifkan.</p>
                                                    <?php else: ?>
                                                        <form
                                                            class="user-status-form"
                                                            method="POST"
                                                            action="admin_reclub.php#pengguna"
                                                            onsubmit="return confirm('<?= $requestedStatus === "Nonaktif" ? "Yakin ingin menonaktifkan akun ini?" : "Yakin ingin mengaktifkan akun ini?" ?>');"
                                                        >
                                                            <input type="hidden" name="csrf_token" value="<?= admin_reclub_escape($csrfToken) ?>">
                                                            <input type="hidden" name="user_action" value="set_user_status">
                                                            <input type="hidden" name="id_pengguna" value="<?= (int) $user["id_pengguna"] ?>">
                                                            <input type="hidden" name="new_status" value="<?= admin_reclub_escape($requestedStatus) ?>">
                                                            <button class="user-edit-button" type="submit">
                                                                <?= $requestedStatus === "Nonaktif" ? "Nonaktifkan" : "Aktifkan" ?>
                                                            </button>
                                                        </form>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="admin-panel admin-panel-wide" id="laporan">
                    <div class="panel-heading">
                        <div>
                            <span class="section-eyebrow">Perlu perhatian</span>
                            <h2>Pengelolaan laporan</h2>
                        </div>
                        <span class="panel-count"><?= number_format($reportTotal, 0, ",", ".") ?> laporan</span>
                    </div>
                    <div class="panel-list">
                        <?php if (is_array($reportNotice) && is_string($reportNotice["message"] ?? null)): ?>
                            <?php $reportNoticeType = ($reportNotice["type"] ?? null) === "success" ? "notice-success" : "notice-error"; ?>
                            <div class="user-notice <?= $reportNoticeType ?>" role="<?= $reportNoticeType === "notice-error" ? "alert" : "status" ?>">
                                <?= admin_reclub_escape($reportNotice["message"]) ?>
                            </div>
                        <?php endif; ?>
                        <?php if (mysqli_num_rows($reports) === 0): ?>
                            <p class="empty-state">Belum ada laporan pengguna.</p>
                        <?php else: ?>
                            <?php while ($report = mysqli_fetch_assoc($reports)): ?>
                                <article class="list-item report-item">
                                    <div class="report-mark" aria-hidden="true">!</div>
                                    <div class="list-item-main">
                                        <h3><?= admin_reclub_escape($report["judul"]) ?></h3>
                                        <p>
                                            Pelapor: <?= admin_reclub_escape($report["nama_pelapor"] ?? "Tidak diketahui") ?>
                                            <?php if (!empty($report["nama_dilaporkan"])): ?>
                                                · Pengguna dilaporkan: <?= admin_reclub_escape($report["nama_dilaporkan"]) ?>
                                            <?php elseif (!empty($report["judul_aktivitas"])): ?>
                                                · Aktivitas: <?= admin_reclub_escape($report["judul_aktivitas"]) ?>
                                            <?php endif; ?>
                                        </p>
                                        <small><?= admin_reclub_escape(date("d-m-Y H:i", strtotime((string) $report["dibuat_pada"]))) ?></small>
                                    </div>
                                    <span class="status-pill<?= $report["status"] === "Menunggu" ? " status-pending" : "" ?>">
                                        <?= admin_reclub_escape($report["status"]) ?>
                                    </span>
                                    <details class="report-details">
                                        <summary>Baca isi dan tindak lanjuti</summary>
                                        <div class="report-detail-content">
                                            <h3>Isi laporan</h3>
                                            <p class="report-text"><?= nl2br(admin_reclub_escape((string) $report["isi_laporan"])) ?></p>
                                            <h3>Tanggapan Admin saat ini</h3>
                                            <p class="report-text"><?= $report["tanggapan_admin"] === null || $report["tanggapan_admin"] === "" ? "Belum ada tanggapan." : nl2br(admin_reclub_escape((string) $report["tanggapan_admin"])) ?></p>
                                            <form class="report-action-form" method="POST" action="admin_reclub.php#laporan">
                                                <input type="hidden" name="csrf_token" value="<?= admin_reclub_escape($csrfToken) ?>">
                                                <input type="hidden" name="report_action" value="update_report">
                                                <input type="hidden" name="id_laporan" value="<?= (int) $report["id_laporan"] ?>">
                                                <label>
                                                    Status
                                                    <select name="status_laporan" required>
                                                        <?php foreach (["Menunggu", "Ditinjau", "Selesai", "Ditolak"] as $allowedReportStatus): ?>
                                                            <option value="<?= admin_reclub_escape($allowedReportStatus) ?>" <?= $report["status"] === $allowedReportStatus ? "selected" : "" ?>>
                                                                <?= admin_reclub_escape($allowedReportStatus) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </label>
                                                <label>
                                                    Tanggapan Admin
                                                    <textarea name="tanggapan_admin" maxlength="5000" rows="4"><?= admin_reclub_escape((string) ($report["tanggapan_admin"] ?? "")) ?></textarea>
                                                </label>
                                                <button class="report-action-button" type="submit">Simpan tindak lanjut</button>
                                            </form>
                                        </div>
                                    </details>
                                </article>
                            <?php endwhile; ?>
                        <?php endif; ?>
                        <?php if ($reportPageCount > 1): ?>
                            <nav class="report-pagination" aria-label="Halaman laporan">
                                <?php if ($reportPage > 1): ?>
                                    <a class="admin-header-link" href="admin_reclub.php?halaman_laporan=<?= $reportPage - 1 ?>#laporan">Sebelumnya</a>
                                <?php endif; ?>
                                <span>Halaman <?= (int) $reportPage ?> dari <?= (int) $reportPageCount ?></span>
                                <?php if ($reportPage < $reportPageCount): ?>
                                    <a class="admin-header-link" href="admin_reclub.php?halaman_laporan=<?= $reportPage + 1 ?>#laporan">Berikutnya</a>
                                <?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="admin-panel" id="kategori">
                    <div class="panel-heading">
                        <div>
                            <span class="section-eyebrow">Cabang olahraga</span>
                            <h2>Kategori olahraga</h2>
                        </div>
                        <span class="panel-count"><?= number_format(mysqli_num_rows($categories), 0, ",", ".") ?> hasil</span>
                    </div>
                    <div class="category-management">
                        <?php if (is_array($categoryNotice) && isset($categoryNotice["type"], $categoryNotice["message"])): ?>
                            <div class="category-notice <?= $categoryNotice["type"] === "success" ? "notice-success" : "notice-error" ?>" role="status">
                                <?= admin_reclub_escape($categoryNotice["message"]) ?>
                            </div>
                        <?php endif; ?>

                        <div class="category-toolbar">
                            <form class="category-search" method="GET" action="admin_reclub.php#kategori">
                                <label class="visually-hidden" for="category-search-input">Cari kategori olahraga</label>
                                <input
                                    id="category-search-input"
                                    type="search"
                                    name="q_kategori"
                                    value="<?= admin_reclub_escape($categorySearch) ?>"
                                    placeholder="Cari ID, nama, deskripsi, atau status"
                                >
                                <label class="visually-hidden" for="category-status-filter">Filter status kategori</label>
                                <select
                                    id="category-status-filter"
                                    class="category-button category-button-secondary"
                                    name="status_kategori"
                                >
                                    <option value="Aktif" <?= $categoryStatusFilter === "Aktif" ? "selected" : "" ?>>Aktif</option>
                                    <option value="Nonaktif" <?= $categoryStatusFilter === "Nonaktif" ? "selected" : "" ?>>Nonaktif</option>
                                    <option value="Semua" <?= $categoryStatusFilter === "Semua" ? "selected" : "" ?>>Semua</option>
                                </select>
                                <button class="category-button category-button-secondary" type="submit">Cari</button>
                                <?php if ($categorySearch !== "" || $categoryStatusFilter !== "Aktif"): ?>
                                    <a class="category-reset" href="admin_reclub.php#kategori">Reset</a>
                                <?php endif; ?>
                            </form>

                            <details class="category-add" id="tambah-kategori">
                                <summary class="category-button category-button-primary">+ Tambah Kategori</summary>
                                <form class="category-form category-add-form" method="POST" action="admin_reclub.php#kategori">
                                    <input type="hidden" name="csrf_token" value="<?= admin_reclub_escape($csrfToken) ?>">
                                    <input type="hidden" name="category_action" value="add_category">
                                    <h3>Tambah kategori olahraga</h3>
                                    <label>
                                        Nama olahraga
                                        <input type="text" name="nama_olahraga" maxlength="50" required>
                                    </label>
                                    <label>
                                        Deskripsi
                                        <textarea name="deskripsi" rows="3"></textarea>
                                    </label>
                                    <p class="category-form-note">Status kategori baru akan otomatis Aktif.</p>
                                    <button class="category-button category-button-primary" type="submit">Simpan Kategori</button>
                                </form>
                            </details>
                        </div>

                        <div class="category-table-wrap">
                            <table class="category-table">
                                <thead>
                                    <tr>
                                        <th scope="col">ID</th>
                                        <th scope="col">Nama olahraga</th>
                                        <th scope="col">Deskripsi</th>
                                        <th scope="col">Status</th>
                                        <th scope="col">Aktivitas</th>
                                        <th scope="col">Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (mysqli_num_rows($categories) === 0): ?>
                                        <tr>
                                            <td class="category-empty" colspan="6">
                                                <?= $categorySearch === "" ? "Belum ada kategori olahraga." : "Kategori tidak ditemukan." ?>
                                            </td>
                                        </tr>
                                    <?php else: ?>
                                        <?php while ($category = mysqli_fetch_assoc($categories)): ?>
                                            <?php
                                                $statusClass = $category["status"] === "Aktif"
                                                    ? "status-active"
                                                    : ($category["status"] === "Nonaktif" ? "status-inactive" : "status-unknown");
                                                $nextStatus = $category["status"] === "Aktif" ? "Nonaktif" : "Aktif";
                                            ?>
                                            <tr>
                                                <td class="category-id">#<?= (int) $category["id_kategori"] ?></td>
                                                <td class="category-name"><?= admin_reclub_escape($category["nama_olahraga"]) ?></td>
                                                <td class="category-description">
                                                    <?= $category["deskripsi"] === null || $category["deskripsi"] === ""
                                                        ? "—"
                                                        : admin_reclub_escape($category["deskripsi"]) ?>
                                                </td>
                                                <td>
                                                    <span class="category-status <?= $statusClass ?>">
                                                        <?= admin_reclub_escape($category["status"]) ?>
                                                    </span>
                                                </td>
                                                <td><?= (int) $category["jumlah_aktivitas"] ?></td>
                                                <td>
                                                    <div class="category-actions">
                                                        <details class="category-edit">
                                                            <summary class="category-button category-button-small">Edit</summary>
                                                            <form class="category-form category-edit-form" method="POST" action="admin_reclub.php#kategori">
                                                                <input type="hidden" name="csrf_token" value="<?= admin_reclub_escape($csrfToken) ?>">
                                                                <input type="hidden" name="category_action" value="edit_category">
                                                                <input type="hidden" name="id_kategori" value="<?= (int) $category["id_kategori"] ?>">
                                                                <h3>Edit kategori #<?= (int) $category["id_kategori"] ?></h3>
                                                                <label>
                                                                    Nama olahraga
                                                                    <input
                                                                        type="text"
                                                                        name="nama_olahraga"
                                                                        maxlength="50"
                                                                        value="<?= admin_reclub_escape($category["nama_olahraga"]) ?>"
                                                                        required
                                                                    >
                                                                </label>
                                                                <label>
                                                                    Deskripsi
                                                                    <textarea name="deskripsi" rows="3"><?= admin_reclub_escape($category["deskripsi"] ?? "") ?></textarea>
                                                                </label>
                                                                <button class="category-button category-button-primary" type="submit">Simpan Perubahan</button>
                                                            </form>
                                                        </details>
                                                        <?php if (in_array($category["status"], ["Aktif", "Nonaktif"], true)): ?>
                                                            <form method="POST" action="admin_reclub.php#kategori">
                                                                <input type="hidden" name="csrf_token" value="<?= admin_reclub_escape($csrfToken) ?>">
                                                                <input type="hidden" name="category_action" value="toggle_category">
                                                                <input type="hidden" name="id_kategori" value="<?= (int) $category["id_kategori"] ?>">
                                                                <input type="hidden" name="status" value="<?= admin_reclub_escape($nextStatus) ?>">
                                                                <button
                                                                    class="category-button category-button-small <?= $nextStatus === "Aktif" ? "category-enable" : "category-disable" ?>"
                                                                    type="submit"
                                                                >
                                                                    <?= $nextStatus === "Aktif" ? "Aktifkan" : "Nonaktifkan" ?>
                                                                </button>
                                                            </form>
                                                        <?php else: ?>
                                                            <span class="category-action-note">Status tidak dikenali</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <?php mysqli_stmt_close($categoryStmt); ?>
                </section>

                <section class="admin-panel" id="lokasi">
                    <div class="panel-heading">
                        <div>
                            <span class="section-eyebrow">Wilayah Indonesia</span>
                            <h2>Lokasi</h2>
                        </div>
                        <span class="panel-count">Data tersedia</span>
                    </div>
                    <div class="compact-list">
                        <?php if (mysqli_num_rows($locations) === 0): ?>
                            <p class="empty-state">Belum ada data lokasi.</p>
                        <?php else: ?>
                            <?php while ($location = mysqli_fetch_assoc($locations)): ?>
                                <div class="compact-item">
                                    <span><?= admin_reclub_escape($location["tingkat"]) ?></span>
                                    <small><?= number_format((int) $location["jumlah"], 0, ",", ".") ?></small>
                                </div>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="admin-panel admin-panel-wide" id="ulasan">
                    <div class="panel-heading">
                        <div>
                            <span class="section-eyebrow">Umpan balik komunitas</span>
                            <h2>Ulasan terbaru</h2>
                        </div>
                        <span class="panel-count">5 terakhir</span>
                    </div>
                    <div class="panel-list review-list">
                        <?php if (mysqli_num_rows($reviews) === 0): ?>
                            <p class="empty-state">Belum ada ulasan yang diberikan.</p>
                        <?php else: ?>
                            <?php while ($review = mysqli_fetch_assoc($reviews)): ?>
                                <article class="list-item review-item">
                                    <div class="rating-badge"><?= (int) $review["rating"] ?><small>/5</small></div>
                                    <div class="list-item-main">
                                        <h3><?= admin_reclub_escape($review["judul_aktivitas"] ?? "Aktivitas") ?></h3>
                                        <p>
                                            <?= admin_reclub_escape($review["nama_penilai"] ?? "Pengguna") ?>
                                            memberi ulasan kepada <?= admin_reclub_escape($review["nama_dinilai"] ?? "Pengguna") ?>
                                        </p>
                                        <?php if (!empty($review["komentar"])): ?>
                                            <small><?= admin_reclub_escape($review["komentar"]) ?></small>
                                        <?php endif; ?>
                                    </div>
                                    <time><?= admin_reclub_escape(date("d-m-Y", strtotime((string) $review["dibuat_pada"]))) ?></time>
                                </article>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </div>

            <footer class="admin-footer">ReClub Admin · Informasi ditampilkan dari database ReClub.</footer>
        </main>
    </div>
</body>
</html>
