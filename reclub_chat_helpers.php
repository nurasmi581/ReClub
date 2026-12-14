<?php
function reclub_chat_get_activity_access(
    mysqli $conn,
    int $activityId,
    int $userId,
    bool $lockActivity = false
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

    if (
        (!$isHost && !$isAcceptedParticipant)
        || !in_array($activity["status"], $readableStatuses, true)
    ) {
        return null;
    }

    return [
        "id_aktivitas" => (int) $activity["id_aktivitas"],
        "judul" => (string) $activity["judul"],
        "status" => (string) $activity["status"],
        "nama_host" => (string) $activity["nama_host"],
        "nama_pengguna" => (string) $activity["nama_pengguna"],
        "is_host" => $isHost,
        "can_send" => $activity["status"] === "Aktif",
    ];
}

function reclub_chat_fetch_recent_messages(mysqli $conn, int $activityId): array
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
            WHERE id_aktivitas = ?
            ORDER BY waktu_kirim DESC, id_pesan DESC
            LIMIT 100
        ) AS recent
        JOIN pengguna sender ON sender.id_pengguna = recent.id_pengirim
        ORDER BY recent.waktu_kirim ASC, recent.id_pesan ASC
    ");
    mysqli_stmt_bind_param($stmt, "i", $activityId);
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
