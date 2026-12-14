<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";
require_once __DIR__ . "/reclub_chat_helpers.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    reclub_require_login();

    $activityId = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
    if ($activityId === false || $activityId === null || $activityId <= 0) {
        http_response_code(404);
        exit("Percakapan tidak tersedia.");
    }

    $userId = filter_var($_SESSION["user_id"] ?? null, FILTER_VALIDATE_INT);
    if ($userId === false || $userId === null || $userId <= 0) {
        reclub_clear_session();
        header("Location: login_reclub.php");
        exit;
    }

    $threadUserId = filter_input(INPUT_GET, "dengan", FILTER_VALIDATE_INT);
    if ($threadUserId === false || $threadUserId === null || $threadUserId <= 0) {
        $threadUserId = null;
    }

    $access = reclub_chat_get_activity_access($conn, $activityId, $userId, false, $threadUserId);
    if ($access === null) {
        http_response_code(403);
        exit("Chat tidak tersedia atau kamu tidak memiliki akses.");
    }

    $messages = reclub_chat_fetch_recent_messages($conn, $activityId, $threadUserId);
    $threads = $access["is_host"] ? reclub_chat_list_threads($conn, $activityId) : [];
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "activity chat");
}

$chatNotice = $_SESSION["reclub_chat_notice"] ?? "";
unset($_SESSION["reclub_chat_notice"]);
if (!is_string($chatNotice)) {
    $chatNotice = "";
}

$backUrl = $access["is_host"]
    ? "dashboard_host.php#activities-title"
    : "reclub.php#aktivitas-saya";
$submissionToken = $access["can_send"]
    ? reclub_chat_create_submission_token($activityId)
    : null;
$tabs = [];
if ($access["is_host"]) {
    $tabs[] = ["Grup", reclub_chat_url($activityId), !$access["is_private"]];
    foreach ($threads as $t) {
        $tabs[] = [(string) $t["nama_pengguna"], reclub_chat_url($activityId, (int) $t["id_percakapan"]),
            $access["is_private"] && (int) $access["thread_user_id"] === (int) $t["id_percakapan"]];
    }
} else {
    if ($access["is_accepted"]) {
        $tabs[] = ["Grup", reclub_chat_url($activityId), !$access["is_private"]];
    }
    $tabs[] = ["Chat Host", reclub_chat_url($activityId, $userId), $access["is_private"]];
}
$chatTitleLabel = !$access["is_private"]
    ? "Chat grup"
    : ($access["is_host"]
        ? "Chat pribadi dengan " . $access["nama_thread_user"]
        : "Chat pribadi dengan Host " . $access["nama_host"]);
$chatStatusLabel = $access["status"] === "Aktif"
    ? "Aktif"
    : $access["status"];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chat Aktivitas - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <link rel="stylesheet" href="reclub.css">
    <style>
        .chat-page {
            width: min(920px, calc(100% - 32px));
            margin: 36px auto;
        }

        .chat-panel {
            overflow: hidden;
            border: 1px solid #e5eaf2;
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 16px 40px rgba(11, 47, 107, 0.08);
        }

        .chat-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            padding: 22px 24px;
            border-bottom: 1px solid #e5eaf2;
        }

        .chat-heading h1 {
            margin: 4px 0 8px;
            color: #0b2f6b;
            font-size: clamp(22px, 4vw, 30px);
        }

        .chat-heading p,
        .chat-meta {
            margin: 0;
            color: #64748b;
        }

        .chat-eyebrow {
            color: #f97316;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .chat-back {
            flex-shrink: 0;
        }

        .chat-tabs { display: flex; flex-wrap: wrap; gap: 8px; padding: 12px 24px 0; }
        .chat-tab { padding: 7px 14px; border: 1px solid #cbd5e1; border-radius: 999px; color: #0b2f6b; font-size: 14px; text-decoration: none; }
        .chat-tab.is-active { background: #0b2f6b; border-color: #0b2f6b; color: #fff; }

        .chat-notice {
            margin: 16px 24px 0;
            padding: 12px 14px;
            border-radius: 10px;
            background: #fff7ed;
            color: #9a3412;
        }

        .chat-history {
            display: flex;
            min-height: 280px;
            max-height: 58vh;
            flex-direction: column;
            gap: 14px;
            overflow-y: auto;
            padding: 22px 24px;
            background: #f8fafc;
        }

        .chat-empty {
            margin: auto;
            color: #64748b;
            text-align: center;
        }

        .chat-message {
            max-width: min(78%, 680px);
            padding: 12px 14px;
            border: 1px solid #e5eaf2;
            border-radius: 14px 14px 14px 4px;
            background: #fff;
            overflow-wrap: anywhere;
        }

        .chat-message.is-mine {
            align-self: flex-end;
            border-color: #bfdbfe;
            border-radius: 14px 14px 4px 14px;
            background: #eff6ff;
        }

        .chat-message-header {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            justify-content: space-between;
            gap: 4px 12px;
            margin-bottom: 6px;
        }

        .chat-message-header strong {
            color: #0b2f6b;
        }

        .chat-message-header time {
            color: #64748b;
            font-size: 12px;
        }

        .chat-message-body {
            margin: 0;
            color: #17243b;
            line-height: 1.55;
            white-space: pre-wrap;
        }

        .chat-compose {
            padding: 18px 24px 22px;
            border-top: 1px solid #e5eaf2;
        }

        .chat-compose label {
            display: block;
            margin-bottom: 8px;
            color: #17243b;
            font-weight: 700;
        }

        .chat-compose textarea {
            display: block;
            width: 100%;
            min-height: 104px;
            resize: vertical;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            font: inherit;
        }

        .chat-compose-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-top: 12px;
        }

        .chat-compose-hint,
        .chat-readonly {
            margin: 0;
            color: #64748b;
            font-size: 14px;
        }

        @media (max-width: 600px) {
            .chat-page {
                width: min(100% - 20px, 920px);
                margin: 14px auto;
            }

            .chat-heading {
                flex-direction: column;
                padding: 18px;
            }

            .chat-history {
                min-height: 240px;
                max-height: 60vh;
                padding: 16px 12px;
            }

            .chat-message {
                max-width: 92%;
            }

            .chat-compose {
                padding: 16px 14px 18px;
            }

            .chat-compose-actions {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
<main class="chat-page">
    <section class="chat-panel" aria-labelledby="chat-title">
        <header class="chat-heading">
            <div>
                <span class="chat-eyebrow"><?= htmlspecialchars($chatTitleLabel, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?> · <?= htmlspecialchars($chatStatusLabel, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></span>
                <h1 id="chat-title"><?= htmlspecialchars($access["judul"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></h1>
                <p class="chat-meta">
                    Kamu: <?= htmlspecialchars($access["nama_pengguna"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
                    · Host: <?= htmlspecialchars($access["nama_host"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
                </p>
            </div>
            <a class="button secondary chat-back" href="<?= htmlspecialchars($backUrl, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                Kembali
            </a>
        </header>

        <nav class="chat-tabs" aria-label="Percakapan">
            <?php foreach ($tabs as [$tabLabel, $tabUrl, $tabActive]): ?>
                <a class="chat-tab<?= $tabActive ? " is-active" : "" ?>" href="<?= htmlspecialchars($tabUrl, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>"><?= htmlspecialchars($tabLabel, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></a>
            <?php endforeach; ?>
            <?php if ($access["is_host"] && $threads === []): ?>
                <span class="chat-readonly" style="align-self:center">Belum ada chat pribadi dari pengguna.</span>
            <?php endif; ?>
        </nav>

        <?php if ($chatNotice !== ""): ?>
            <p class="chat-notice" role="status"><?= htmlspecialchars($chatNotice, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></p>
        <?php endif; ?>

        <div class="chat-history" aria-label="Riwayat pesan">
            <?php if ($messages === []): ?>
                <p class="chat-empty">Belum ada pesan di percakapan ini.</p>
            <?php else: ?>
                <?php foreach ($messages as $message): ?>
                    <?php
                    $isMine = (int) $message["id_pengirim"] === $userId;
                    $sentAt = (string) $message["waktu_kirim"];
                    $sentTimestamp = strtotime($sentAt);
                    $displayTime = $sentTimestamp === false
                        ? $sentAt
                        : date("d M Y, H:i", $sentTimestamp);
                    ?>
                    <article class="chat-message<?= $isMine ? " is-mine" : "" ?>">
                        <div class="chat-message-header">
                            <strong><?= htmlspecialchars((string) $message["nama_pengguna"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></strong>
                            <time datetime="<?= htmlspecialchars($sentAt, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                                <?= htmlspecialchars($displayTime, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>
                            </time>
                        </div>
                        <p class="chat-message-body"><?= htmlspecialchars((string) $message["isi_pesan"], ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?></p>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <?php if ($access["can_send"]): ?>
            <form class="chat-compose" method="POST" action="kirim_pesan.php">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(reclub_csrf_token(), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                <input type="hidden" name="id_aktivitas" value="<?= (int) $access["id_aktivitas"] ?>">
                <?php if ($access["is_private"]): ?>
                    <input type="hidden" name="id_percakapan" value="<?= (int) $access["thread_user_id"] ?>">
                <?php endif; ?>
                <input type="hidden" name="submission_token" value="<?= htmlspecialchars($submissionToken, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>">
                <label for="isi-pesan">Tulis pesan</label>
                <textarea id="isi-pesan" name="isi_pesan" required maxlength="1000" aria-describedby="chat-compose-hint"></textarea>
                <div class="chat-compose-actions">
                    <p class="chat-compose-hint" id="chat-compose-hint">Maksimal 1.000 karakter. Pesan ditampilkan sebagai teks biasa.</p>
                    <button class="button" type="submit">Kirim Pesan</button>
                </div>
            </form>
        <?php else: ?>
            <div class="chat-compose">
                <p class="chat-readonly">Aktivitas <?= htmlspecialchars(strtolower($chatStatusLabel), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") ?>. Riwayat dapat dibaca, tetapi pesan baru tidak dapat dikirim.</p>
            </div>
        <?php endif; ?>
    </section>
</main>
<script>
(function () {
    var box = function () { return document.querySelector(".chat-history"); };
    var h = box();
    if (h) { h.scrollTop = h.scrollHeight; }
    setInterval(function () {
        if (document.hidden) { return; }
        fetch(location.href, { credentials: "same-origin" })
            .then(function (r) { return r.ok ? r.text() : null; })
            .then(function (t) {
                if (!t) { return; }
                var next = new DOMParser().parseFromString(t, "text/html").querySelector(".chat-history");
                var cur = box();
                if (!next || !cur || next.innerHTML === cur.innerHTML) { return; }
                var near = cur.scrollHeight - cur.scrollTop - cur.clientHeight < 80;
                cur.innerHTML = next.innerHTML;
                if (near) { cur.scrollTop = cur.scrollHeight; }
            })
            .catch(function () {});
    }, 5000);
})();
</script>
</body>
</html>
