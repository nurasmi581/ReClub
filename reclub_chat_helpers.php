<?php
function reclub_chat_get_activity_access(
    mysqli $conn,
    int $activityId,
    int $userId,
    bool $lockActivity = false,
    ?int $threadUserId = null
): ?array
{
    if ($activityId <= 0 || $userId <= 0) {
        return null;
    }

    $sql = "
        SELECT
            a.id_aktivitas,
            a.id_host,
            a.judul,
            a.status,
            host.nama_pengguna AS nama_host,
            chat_user.nama_pengguna AS nama_pengguna,
            p.status AS status_peserta
        FROM aktivitas a
        JOIN pengguna host ON host.id_pengguna = a.id_host
        JOIN pengguna chat_user ON chat_user.id_pengguna = ?
        LEFT JOIN peserta_aktivitas p
            ON p.id_aktivitas = a.id_aktivitas
           AND p.id_pengguna = ?
        WHERE a.id_aktivitas = ?
        LIMIT 1
    ";
    if ($lockActivity) {
        $sql .= " FOR UPDATE";
    }

    $stmt = mysqli_prepare($conn, $sql);
    mysqli_stmt_bind_param($stmt, "iii", $userId, $userId, $activityId);
    mysqli_stmt_execute($stmt);
    $activity = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
    mysqli_stmt_close($stmt);

    if ($activity === null) {
        return null;
    }

    $isHost = (int) $activity["id_host"] === $userId;
    $isAcceptedParticipant = $activity["status_peserta"] === "Diterima";
    $readableStatuses = ["Aktif", "Selesai", "Dibatalkan"];

    if (!in_array($activity["status"], $readableStatuses, true)) {
        return null;
    }

    $threadUserName = null;
    if ($threadUserId === null) {
        // Chat grup: hanya Host dan peserta yang diterima.
        if (!$isHost && !$isAcceptedParticipant) {
            return null;
        }
    } else {
        // Chat pribadi pengguna <-> Host: pengguna hanya membuka percakapannya sendiri,
        // Host membuka percakapan dengan pengguna lain (bukan dirinya).
        if ($threadUserId <= 0 || $threadUserId === (int) $activity["id_host"]) {
            return null;
        }
        if (!$isHost && $threadUserId !== $userId) {
            return null;
        }
        $threadStmt = mysqli_prepare($conn, "SELECT nama_pengguna FROM pengguna WHERE id_pengguna = ? LIMIT 1");
        mysqli_stmt_bind_param($threadStmt, "i", $threadUserId);
        mysqli_stmt_execute($threadStmt);
        $threadRow = mysqli_fetch_assoc(mysqli_stmt_get_result($threadStmt));
        mysqli_stmt_close($threadStmt);
        if (!$threadRow) {
            return null;
        }
        $threadUserName = (string) $threadRow["nama_pengguna"];
    }

    return [
        "id_aktivitas" => (int) $activity["id_aktivitas"],
        "id_host" => (int) $activity["id_host"],
        "judul" => (string) $activity["judul"],
        "status" => (string) $activity["status"],
        "nama_host" => (string) $activity["nama_host"],
        "nama_pengguna" => (string) $activity["nama_pengguna"],
        "is_host" => $isHost,
        "is_accepted" => $isAcceptedParticipant,
        "is_private" => $threadUserId !== null,
        "thread_user_id" => $threadUserId,
        "nama_thread_user" => $threadUserName,
        "can_send" => $activity["status"] === "Aktif",
    ];
}

function reclub_chat_url(int $activityId, ?int $threadUserId = null): string
{
    return "chat_aktivitas.php?id=" . $activityId
        . ($threadUserId !== null ? "&dengan=" . $threadUserId : "");
}

function reclub_chat_list_threads(mysqli $conn, int $activityId): array
{
    $stmt = mysqli_prepare($conn, "
        SELECT m.id_percakapan, u.nama_pengguna,
               COUNT(*) AS jumlah, MAX(m.waktu_kirim) AS terakhir
        FROM pesan m
        JOIN pengguna u ON u.id_pengguna = m.id_percakapan
        WHERE m.id_aktivitas = ? AND m.id_percakapan IS NOT NULL
        GROUP BY m.id_percakapan, u.nama_pengguna
        ORDER BY terakhir DESC
    ");
    mysqli_stmt_bind_param($stmt, "i", $activityId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $threads = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $threads[] = $row;
    }
    mysqli_stmt_close($stmt);
    return $threads;
}

function reclub_chat_fetch_recent_messages(mysqli $conn, int $activityId, ?int $threadUserId = null): array
{
    $stmt = mysqli_prepare($conn, "
        SELECT
            recent.id_pesan,
            recent.id_pengirim,
            recent.isi_pesan,
            recent.waktu_kirim,
            sender.nama_pengguna
        FROM (
            SELECT id_pesan, id_pengirim, isi_pesan, waktu_kirim
            FROM pesan
            WHERE id_aktivitas = ? AND id_percakapan <=> ?
            ORDER BY waktu_kirim DESC, id_pesan DESC
            LIMIT 100
        ) AS recent
        JOIN pengguna sender ON sender.id_pengguna = recent.id_pengirim
        ORDER BY recent.waktu_kirim ASC, recent.id_pesan ASC
    ");
    mysqli_stmt_bind_param($stmt, "ii", $activityId, $threadUserId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $messages = [];

    while ($message = mysqli_fetch_assoc($result)) {
        $messages[] = $message;
    }

    mysqli_stmt_close($stmt);
    return $messages;
}

function reclub_chat_message_length(string $message): ?int
{
    if (preg_match("//u", $message) !== 1 || strlen($message) > 4000) {
        return null;
    }

    if (function_exists("mb_strlen")) {
        return mb_strlen($message, "UTF-8");
    }

    $length = preg_match_all("/./us", $message);
    return $length === false ? null : $length;
}

function reclub_chat_create_submission_token(int $activityId): string
{
    if (session_status() !== PHP_SESSION_ACTIVE || $activityId <= 0) {
        throw new LogicException("Chat submission token requires an active session and activity.");
    }

    $sessionKey = "reclub_chat_submission_tokens";
    $tokens = $_SESSION[$sessionKey] ?? [];
    if (!is_array($tokens)) {
        $tokens = [];
    }

    $now = time();
    foreach ($tokens as $token => $entry) {
        $issuedAt = is_array($entry) ? ($entry["issued_at"] ?? null) : null;
        if (
            !is_string($token)
            || !is_int($issuedAt)
            || $issuedAt > $now
            || $issuedAt < $now - 3600
        ) {
            unset($tokens[$token]);
        }
    }

    while (count($tokens) >= 10) {
        $oldestToken = null;
        $oldestIssuedAt = PHP_INT_MAX;
        foreach ($tokens as $token => $entry) {
            $issuedAt = $entry["issued_at"];
            if ($issuedAt < $oldestIssuedAt) {
                $oldestToken = $token;
                $oldestIssuedAt = $issuedAt;
            }
        }
        if ($oldestToken === null) {
            break;
        }
        unset($tokens[$oldestToken]);
    }

    $token = bin2hex(random_bytes(32));
    $tokens[$token] = [
        "activity_id" => $activityId,
        "issued_at" => $now,
    ];
    $_SESSION[$sessionKey] = $tokens;

    return $token;
}

function reclub_chat_consume_submission_token($submittedToken, int $activityId): bool
{
    if (
        session_status() !== PHP_SESSION_ACTIVE
        || !is_string($submittedToken)
        || preg_match("/\\A[a-f0-9]{64}\\z/", $submittedToken) !== 1
        || $activityId <= 0
    ) {
        return false;
    }

    $sessionKey = "reclub_chat_submission_tokens";
    $tokens = $_SESSION[$sessionKey] ?? [];
    if (!is_array($tokens)) {
        return false;
    }

    $entry = $tokens[$submittedToken] ?? null;
    unset($tokens[$submittedToken]);
    $_SESSION[$sessionKey] = $tokens;

    if (!is_array($entry)) {
        return false;
    }

    $issuedAt = $entry["issued_at"] ?? null;
    return ($entry["activity_id"] ?? null) === $activityId
        && is_int($issuedAt)
        && $issuedAt <= time()
        && $issuedAt >= time() - 3600;
}
