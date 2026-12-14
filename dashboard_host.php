<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    reclub_require_login();
    $csrfToken = reclub_csrf_token();

    $id_pengguna = (int) $_SESSION["user_id"];

    $stmt_profile = mysqli_prepare(
        $conn,
        "SELECT id_pengguna, nama_pengguna, peran
         FROM pengguna
         WHERE id_pengguna = ?"
    );
    mysqli_stmt_bind_param($stmt_profile, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_profile);
    $profile = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_profile));
    mysqli_stmt_close($stmt_profile);

    if (!$profile) {
        http_response_code(403);
        exit("Akun pengguna tidak ditemukan.");
    }
    $isAdmin = $profile["peran"] === "Administrator";

    $stmt_review_summary = mysqli_prepare($conn, "
        SELECT COUNT(*) AS jumlah_ulasan, AVG(r.rating) AS rata_rating
        FROM ulasan r
        JOIN aktivitas a
          ON a.id_aktivitas = r.id_aktivitas
         AND a.id_host = r.id_dinilai
        WHERE r.id_dinilai = ?
    ");
    mysqli_stmt_bind_param($stmt_review_summary, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_review_summary);
    $review_summary = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_review_summary));
    mysqli_stmt_close($stmt_review_summary);

    $stmt_host_reviews = mysqli_prepare($conn, "
        SELECT r.rating, r.komentar, r.dibuat_pada,
               reviewer.nama_pengguna AS nama_penilai,
               a.judul AS judul_aktivitas
        FROM ulasan r
        JOIN pengguna reviewer ON reviewer.id_pengguna = r.id_penilai
        JOIN aktivitas a ON a.id_aktivitas = r.id_aktivitas
        WHERE r.id_dinilai = ?
          AND a.id_host = r.id_dinilai
        ORDER BY r.dibuat_pada DESC, r.id_ulasan DESC
        LIMIT 5
    ");
    mysqli_stmt_bind_param($stmt_host_reviews, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_host_reviews);
    $host_reviews = mysqli_stmt_get_result($stmt_host_reviews);
    mysqli_stmt_close($stmt_host_reviews);

    $stmt_summary = mysqli_prepare($conn, "
    SELECT
        COUNT(DISTINCT a.id_aktivitas) AS total_aktivitas,
        COUNT(CASE WHEN p.status = 'Diterima' THEN p.id_peserta END) AS peserta_diterima,
        COUNT(CASE WHEN p.status = 'Menunggu' AND a.status = 'Aktif' THEN p.id_peserta END) AS permintaan_menunggu
    FROM aktivitas a
    LEFT JOIN peserta_aktivitas p ON p.id_aktivitas = a.id_aktivitas
    WHERE a.id_host = ?
");
    mysqli_stmt_bind_param($stmt_summary, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_summary);
    $summary = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt_summary));
    mysqli_stmt_close($stmt_summary);

    $stmt_activities = mysqli_prepare($conn, "
    SELECT
        a.id_aktivitas,
        a.judul,
        a.olahraga,
        a.tanggal_aktivitas,
        a.waktu_mulai,
        a.waktu_selesai,
        a.lokasi,
        a.kapasitas_peserta,
        a.status,
        (
            SELECT COUNT(*)
            FROM peserta_aktivitas p
            WHERE p.id_aktivitas = a.id_aktivitas
              AND p.status = 'Diterima'
        ) AS peserta_diterima,
        (
            SELECT COUNT(*)
            FROM peserta_aktivitas p
            WHERE p.id_aktivitas = a.id_aktivitas
              AND p.status = 'Menunggu'
        ) AS permintaan_menunggu
    FROM aktivitas a
    WHERE a.id_host = ?
    ORDER BY a.dibuat_pada DESC, a.id_aktivitas DESC
");
    mysqli_stmt_bind_param($stmt_activities, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_activities);
    $activities = mysqli_stmt_get_result($stmt_activities);

    $stmt_pending_requests = mysqli_prepare($conn, "
    SELECT p.waktu_bergabung, u.nama_pengguna, a.id_aktivitas, a.judul
    FROM peserta_aktivitas p
    JOIN aktivitas a ON a.id_aktivitas = p.id_aktivitas
    JOIN pengguna u ON u.id_pengguna = p.id_pengguna
    WHERE a.id_host = ? AND a.status = 'Aktif' AND p.status = 'Menunggu'
    ORDER BY p.waktu_bergabung DESC, p.id_peserta DESC
");
    mysqli_stmt_bind_param($stmt_pending_requests, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_pending_requests);
    $pending_requests = mysqli_stmt_get_result($stmt_pending_requests);
    mysqli_stmt_close($stmt_pending_requests);

    $stmt_notifications = mysqli_prepare($conn, "
    SELECT judul, isi_notifikasi, jenis, status, dibuat_pada
    FROM notifikasi
    WHERE id_pengguna = ?
    ORDER BY dibuat_pada DESC
    LIMIT 5
");
    mysqli_stmt_bind_param($stmt_notifications, "i", $id_pengguna);
    mysqli_stmt_execute($stmt_notifications);
    $notifications = mysqli_stmt_get_result($stmt_notifications);
} catch (mysqli_sql_exception $exception) {
    reclub_handle_database_failure($exception, "host dashboard data");
}

$activityNotice = $_SESSION["host_activity_notice"] ?? null;
unset($_SESSION["host_activity_notice"]);
if (
    !is_array($activityNotice)
    || !is_string($activityNotice["type"] ?? null)
    || !is_string($activityNotice["message"] ?? null)
) {
    $activityNotice = null;
}

$months = [
    1 => "Januari",
    2 => "Februari",
    3 => "Maret",
    4 => "April",
    5 => "Mei",
    6 => "Juni",
    7 => "Juli",
    8 => "Agustus",
    9 => "September",
    10 => "Oktober",
    11 => "November",
    12 => "Desember",
];

function dashboard_host_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, "UTF-8");
}

function dashboard_host_format_date(string $value, array $months): string
{
    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return dashboard_host_escape($value);
    }

    return date("j", $timestamp) . " " .
        $months[(int) date("n", $timestamp)] . " " .
        date("Y", $timestamp);
}

function dashboard_host_format_datetime(string $value, array $months): string
{
    $timestamp = strtotime($value);
    if ($timestamp === false) {
        return dashboard_host_escape($value);
    }

    return dashboard_host_format_date(date("Y-m-d", $timestamp), $months)
        . " pukul "
        . date("H:i", $timestamp);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Host - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <style>
        * {
            box-sizing: border-box;
        }

        body.host-dashboard {
            --navy: #0b2f6b;
            --navy-dark: #071f4b;
            --orange: #f97316;
            --ink: #17243b;
            --muted: #64748b;
            --line: #e5eaf2;
            --page: #f5f7fb;
            --white: #ffffff;
            margin: 0;
            min-height: 100vh;
            color: var(--ink);
            background: var(--page);
            font-family: Inter, "Segoe UI", Arial, sans-serif;
        }

        .host-topbar {
            position: sticky;
            top: 0;
            z-index: 5;
            display: flex;
            min-height: 74px;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 10px clamp(18px, 5vw, 72px);
            border-bottom: 1px solid var(--line);
            background: rgba(255, 255, 255, 0.96);
            backdrop-filter: blur(12px);
        }

        .host-brand {
            display: inline-flex;
            flex-shrink: 0;
            align-items: center;
        }

        .host-brand img {
            display: block;
            width: 108px;
            height: 50px;
            object-fit: contain;
        }

        .host-nav {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
        }

        .host-nav-link,
        .host-button {
            display: inline-flex;
            min-height: 42px;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 0 14px;
            border: 1px solid transparent;
            border-radius: 12px;
            color: var(--navy);
            background: transparent;
            font-size: 13px;
            font-weight: 750;
            text-decoration: none;
            transition: background 160ms ease, border-color 160ms ease, transform 160ms ease;
        }

        .host-nav-link:hover {
            background: #f2f5fa;
        }

        .host-button {
            min-height: 44px;
            padding: 0 17px;
            color: var(--white);
            background: var(--navy);
        }

        .host-button:hover {
            transform: translateY(-1px);
            background: var(--navy-dark);
        }

        .host-button-primary {
            background: var(--orange);
        }

        .host-button-primary:hover {
            background: #dd5f0d;
        }

        .host-button-danger {
            background: #b42332;
        }

        .host-button-danger:hover {
            background: #8f1d29;
        }

        .host-activity-notice {
            margin: 0 0 18px;
            padding: 14px 18px;
            border-radius: 12px;
            font-weight: 750;
        }

        .host-activity-notice.success {
            color: #176b3a;
            background: #eaf8ef;
        }

        .host-activity-notice.error {
            color: #a12635;
            background: #fff0f1;
        }

        .host-page {
            width: min(1200px, calc(100% - 40px));
            margin: 34px auto 60px;
        }

        .host-welcome {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            padding: clamp(24px, 4vw, 38px);
            overflow: hidden;
            border: 1px solid #e1e9f4;
            border-radius: 24px;
            background: linear-gradient(115deg, #ffffff 15%, #edf3fc 72%, #fff2e6 100%);
            box-shadow: 0 14px 36px rgba(11, 47, 107, 0.07);
        }

        .host-welcome-copy {
            max-width: 700px;
        }

        .host-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--navy);
            font-size: 11px;
            font-weight: 850;
            letter-spacing: 0.13em;
            text-transform: uppercase;
        }

        .host-eyebrow::before {
            width: 20px;
            height: 3px;
            border-radius: 4px;
            background: var(--orange);
            content: "";
        }

        .host-welcome h1 {
            margin: 11px 0 8px;
            color: var(--navy-dark);
            font-size: clamp(28px, 4vw, 42px);
            letter-spacing: -0.04em;
            line-height: 1.12;
        }

        .host-welcome p {
            margin: 0;
            color: var(--muted);
            line-height: 1.65;
        }

        .host-welcome-action {
            flex: 0 0 auto;
        }

        .host-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin: 22px 0 30px;
        }

        .host-stat-card {
            position: relative;
            min-height: 132px;
            padding: 22px;
            overflow: hidden;
            border: 1px solid var(--line);
            border-radius: 18px;
            background: var(--white);
            box-shadow: 0 8px 22px rgba(11, 47, 107, 0.04);
        }

        .host-stat-card::after {
            position: absolute;
            top: 18px;
            right: 18px;
            width: 34px;
            height: 34px;
            border-radius: 11px;
            background: #edf3fc;
            content: "";
        }

        .host-stat-card.pending::after {
            background: #fff1e5;
        }

        .host-stat-label {
            display: block;
            color: var(--muted);
            font-size: 13px;
            font-weight: 650;
        }

        .host-stat-value {
            display: block;
            margin-top: 12px;
            color: var(--navy);
            font-size: 32px;
            font-weight: 850;
            letter-spacing: -0.04em;
        }

        .host-stat-card.pending .host-stat-value {
            color: #d95f0b;
        }

        .host-pending-panel {
            margin-bottom: 20px;
        }

        .host-pending-list {
            padding: 0 22px;
        }

        .host-pending-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            padding: 18px 0;
            border-bottom: 1px solid var(--line);
        }

        .host-pending-item:last-child {
            border-bottom: 0;
        }

        .host-pending-main {
            display: grid;
            min-width: 0;
            gap: 6px;
        }

        .host-pending-applicant {
            margin: 0;
            color: var(--navy);
            font-size: 15px;
            overflow-wrap: anywhere;
        }

        .host-pending-activity,
        .host-pending-time {
            margin: 0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .host-pending-status {
            display: inline-flex;
            width: fit-content;
            padding: 5px 9px;
            border-radius: 999px;
            color: #9a570e;
            background: #fff2dc;
            font-size: 10px;
            font-weight: 800;
        }

        .host-pending-button {
            flex: 0 0 auto;
            min-height: 40px;
            padding: 0 14px;
            border-radius: 10px;
            font-size: 12px;
        }

        .host-pending-empty {
            padding: 22px 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
        }

        .host-content-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.65fr) minmax(280px, 0.8fr);
            gap: 20px;
            align-items: start;
        }

        .host-panel {
            min-width: 0;
            border: 1px solid var(--line);
            border-radius: 19px;
            background: var(--white);
            box-shadow: 0 8px 22px rgba(11, 47, 107, 0.04);
        }

        .host-panel-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 21px 22px;
            border-bottom: 1px solid var(--line);
        }

        .host-panel-heading h2 {
            margin: 0;
            color: var(--navy-dark);
            font-size: 18px;
            letter-spacing: -0.02em;
        }

        .host-panel-count {
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .host-activity-list {
            padding: 0 22px;
        }

        .host-activity {
            padding: 20px 0;
            border-bottom: 1px solid var(--line);
        }

        .host-activity:last-child {
            border-bottom: 0;
        }

        .host-activity-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
        }

        .host-sport-label {
            display: inline-block;
            margin-bottom: 7px;
            color: var(--orange);
            font-size: 11px;
            font-weight: 850;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .host-activity h3 {
            margin: 0;
            color: var(--navy);
            font-size: 17px;
            line-height: 1.35;
        }

        .host-activity-status {
            flex: 0 0 auto;
            padding: 6px 10px;
            border-radius: 999px;
            color: #166534;
            background: #e8f7ed;
            font-size: 11px;
            font-weight: 800;
        }

        .host-activity-status.other {
            color: #475569;
            background: #eef2f7;
        }

        .host-activity-details {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 11px 18px;
            margin: 16px 0;
        }

        .host-detail {
            min-width: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .host-detail strong {
            display: block;
            margin-bottom: 3px;
            color: var(--ink);
            font-size: 11px;
            font-weight: 750;
        }

        .host-activity-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-top: 14px;
        }

        .host-activity-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .host-activity-actions form {
            display: flex;
            margin: 0;
            border-top: 1px solid #f0f2f6;
        }

        .host-participant-counts {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            color: var(--muted);
            font-size: 12px;
        }

        .host-participant-counts strong {
            color: var(--navy);
        }

        .host-manage-button {
            min-height: 38px;
            padding: 0 13px;
            border-radius: 10px;
            font-size: 12px;
        }

        .host-empty {
            padding: 34px 22px;
            color: var(--muted);
            text-align: center;
        }

        .host-empty p {
            margin: 0 0 16px;
            line-height: 1.6;
        }

        .host-side-column {
            display: grid;
            gap: 18px;
        }

        .host-profile {
            padding: 22px;
        }

        .host-profile-heading {
            margin: 0 0 18px;
            color: var(--navy-dark);
            font-size: 17px;
        }

        .host-profile-user {
            display: flex;
            align-items: center;
            gap: 13px;
            padding-bottom: 18px;
            border-bottom: 1px solid var(--line);
        }

        .host-avatar {
            display: grid;
            width: 46px;
            height: 46px;
            flex: 0 0 46px;
            place-items: center;
            border-radius: 15px;
            color: var(--white);
            background: var(--navy);
            font-size: 17px;
            font-weight: 850;
        }

        .host-profile-user strong {
            display: block;
            color: var(--navy);
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .host-profile-user span {
            display: block;
            margin-top: 4px;
            color: var(--muted);
            font-size: 12px;
        }

        .host-profile-meta {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding-top: 14px;
            color: var(--muted);
            font-size: 12px;
        }

        .host-profile-meta strong {
            color: var(--ink);
            text-align: right;
        }

        .host-review-stars {
            color: #d97706;
            letter-spacing: 0.08em;
            white-space: nowrap;
        }

        .host-review-activity {
            margin: 6px 0;
            color: var(--muted);
            font-size: 11px;
            line-height: 1.5;
        }

        .host-notification-list {
            padding: 0 18px 4px;
        }

        .host-notification {
            display: block;
            padding: 15px 4px;
            border-bottom: 1px solid var(--line);
        }

        .host-notification:last-child {
            border-bottom: 0;
        }

        .host-notification-top {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 8px;
        }

        .host-notification strong {
            color: var(--navy);
            font-size: 13px;
            line-height: 1.4;
        }

        .host-notification p {
            margin: 6px 0;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.55;
        }

        .host-notification time {
            color: #8290a4;
            font-size: 11px;
        }

        .host-notification-status {
            flex: 0 0 auto;
            padding: 4px 7px;
            border-radius: 999px;
            color: #9a570e;
            background: #fff2dc;
            font-size: 9px;
            font-weight: 800;
        }

        .host-notification-status.read {
            color: #64748b;
            background: #edf1f6;
        }

        .host-notification-empty {
            padding: 22px 4px;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
        }

        .host-footer {
            padding: 24px 12px 0;
            color: #8491a4;
            font-size: 12px;
            text-align: center;
        }

        @media (max-width: 900px) {
            .host-content-grid {
                grid-template-columns: 1fr;
            }

            .host-side-column {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                align-items: start;
            }
        }

        @media (max-width: 620px) {
            .host-topbar {
                min-height: 66px;
                gap: 8px;
                padding: 8px 14px;
            }

            .host-brand img {
                width: 88px;
                height: 42px;
            }

            .host-nav {
                gap: 4px;
            }

            .host-nav-link {
                min-height: 38px;
                padding: 0 8px;
                font-size: 11px;
            }

            .host-nav-link.create {
                display: none;
            }

            .host-page {
                width: min(100% - 24px, 1200px);
                margin: 20px auto 40px;
            }

            .host-welcome {
                align-items: stretch;
                flex-direction: column;
                gap: 19px;
                padding: 22px 18px;
                border-radius: 19px;
            }

            .host-welcome-action,
            .host-welcome-action .host-button {
                width: 100%;
            }

            .host-stats {
                gap: 10px;
                margin: 14px 0 22px;
            }

            .host-stat-card {
                min-height: 108px;
                padding: 15px 13px;
                border-radius: 15px;
            }

            .host-stat-card::after {
                top: 13px;
                right: 12px;
                width: 24px;
                height: 24px;
                border-radius: 8px;
            }

            .host-stat-label {
                max-width: 75px;
                min-height: 30px;
                font-size: 11px;
                line-height: 1.35;
            }

            .host-stat-value {
                margin-top: 6px;
                font-size: 26px;
            }

            .host-panel-heading {
                padding: 17px;
            }

            .host-pending-list {
                padding: 0 17px;
            }

            .host-pending-item {
                align-items: stretch;
                flex-direction: column;
                gap: 12px;
            }

            .host-pending-button {
                width: 100%;
            }

            .host-activity-list {
                padding: 0 17px;
            }

            .host-activity-top {
                gap: 8px;
            }

            .host-activity h3 {
                font-size: 15px;
            }

            .host-activity-details {
                gap: 10px 12px;
            }

            .host-activity-footer {
                align-items: flex-start;
                flex-direction: column;
            }

            .host-activity-actions,
            .host-activity-actions .host-button,
            .host-activity-actions form {
                width: 100%;
            }

            .host-manage-button {
                width: 100%;
            }

            .host-side-column {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 380px) {
            .host-stats {
                grid-template-columns: 1fr;
            }

            .host-stat-card {
                min-height: 90px;
            }

            .host-stat-label {
                max-width: none;
                min-height: auto;
            }

            .host-stat-value {
                margin-top: 8px;
            }

            .host-activity-details {
                grid-template-columns: 1fr;
            }
        }

        body.host-dashboard {
            --page: #f6f7fb;
        }

        .host-topbar {
            padding-right: max(20px, calc((100vw - 1120px) / 2));
            padding-left: max(20px, calc((100vw - 1120px) / 2));
            box-shadow: 0 5px 18px rgba(11, 47, 107, 0.035);
        }

        .host-nav-link:focus-visible,
        .host-button:focus-visible {
            outline: 3px solid rgba(249, 115, 22, 0.35);
            outline-offset: 3px;
        }

        .host-button {
            border-radius: 11px;
            font-weight: 800;
        }

        .host-button-primary {
            box-shadow: 0 8px 16px rgba(249, 115, 22, 0.2);
        }

        .host-page {
            width: min(1120px, calc(100% - 40px));
            margin-top: 32px;
        }

        .host-welcome {
            position: relative;
            isolation: isolate;
            border-radius: 20px;
            box-shadow: 0 12px 30px rgba(11, 47, 107, 0.06);
        }

        .host-welcome::after {
            position: absolute;
            z-index: 0;
            top: -150px;
            right: 12%;
            width: 300px;
            height: 300px;
            border: 1px solid rgba(11, 47, 107, 0.06);
            border-radius: 50%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.7), rgba(255, 255, 255, 0));
            content: "";
            pointer-events: none;
        }

        .host-welcome-copy,
        .host-welcome-action {
            z-index: 1;
        }

        .host-welcome-copy {
            min-width: 0;
        }

        .host-welcome h1 {
            font-size: clamp(30px, 4vw, 42px);
        }

        .host-welcome p {
            max-width: 620px;
            font-size: 14px;
        }

        .host-welcome-action .host-button {
            min-height: 48px;
            padding: 0 20px;
        }

        .host-stats {
            gap: 14px;
            margin-top: 20px;
        }

        .host-stat-card {
            min-height: 126px;
            border-radius: 17px;
            box-shadow: 0 8px 22px rgba(11, 47, 107, 0.045);
        }

        .host-stat-card::after {
            width: 38px;
            height: 38px;
            border: 6px solid rgba(11, 47, 107, 0.045);
            border-radius: 14px;
            background: #edf3fc;
        }

        .host-stat-card.pending::after {
            border-color: rgba(249, 115, 22, 0.1);
            background: #fff1e5;
        }

        .host-stat-label {
            font-size: 12px;
        }

        .host-stat-value {
            margin-top: 10px;
            font-size: 34px;
        }

        .host-pending-panel {
            margin-bottom: 22px;
        }

        .host-panel {
            border-radius: 17px;
            box-shadow: 0 8px 22px rgba(11, 47, 107, 0.045);
        }

        .host-panel-heading {
            padding: 19px 21px;
        }

        .host-panel-heading h2 {
            font-size: 19px;
        }

        .host-panel-count {
            padding: 6px 10px;
            border-radius: 999px;
            color: var(--navy);
            background: #edf3fc;
            white-space: nowrap;
        }

        .host-pending-list {
            padding: 14px 18px 6px;
        }

        .host-pending-item {
            margin-bottom: 10px;
            padding: 16px;
            border: 1px solid var(--line);
            border-radius: 14px;
            background: #fbfcfe;
        }

        .host-pending-item:last-child {
            margin-bottom: 0;
            border-bottom: 1px solid var(--line);
        }

        .host-pending-status {
            padding: 6px 10px;
            font-size: 11px;
        }

        .host-pending-applicant {
            font-size: 16px;
        }

        .host-pending-button {
            min-height: 42px;
            border-radius: 11px;
            background: var(--navy);
        }

        .host-pending-button:hover {
            background: var(--navy-dark);
        }

        .host-pending-empty {
            display: flex;
            min-height: 100px;
            align-items: center;
            gap: 14px;
            padding: 20px 14px;
            border: 1px dashed #d5deeb;
            border-radius: 14px;
            color: var(--muted);
            background: #fbfcfe;
            line-height: 1.6;
        }

        .host-pending-empty::before {
            width: 36px;
            height: 36px;
            flex: 0 0 36px;
            border: 8px solid #edf3fc;
            border-radius: 50%;
            background: var(--orange);
            content: "";
        }

        .host-content-grid {
            gap: 18px;
        }

        .host-activity-list {
            padding: 13px 17px 5px;
        }

        .host-activity {
            margin-bottom: 12px;
            padding: 18px;
            border: 1px solid var(--line);
            border-radius: 14px;
            background: #fff;
            transition: border-color 160ms ease, box-shadow 160ms ease;
        }

        .host-activity:hover {
            border-color: #d7e1ef;
            box-shadow: 0 8px 18px rgba(11, 47, 107, 0.05);
        }

        .host-activity:last-child {
            margin-bottom: 0;
            border-bottom: 1px solid var(--line);
        }

        .host-activity-top > div {
            min-width: 0;
        }

        .host-sport-label {
            padding: 5px 8px;
            border-radius: 999px;
            background: #fff3e8;
            letter-spacing: 0.04em;
        }

        .host-activity h3 {
            overflow-wrap: anywhere;
        }

        .host-activity-details {
            margin-top: 17px;
        }

        .host-detail strong {
            color: var(--muted);
            font-size: 10px;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .host-participant-counts {
            gap: 8px 12px;
        }

        .host-participant-counts span {
            padding: 6px 9px;
            border-radius: 999px;
            background: #f4f6fa;
        }

        .host-participant-counts span:last-child strong {
            color: #c65a0a;
        }

        .host-manage-button {
            min-height: 40px;
            border-radius: 11px;
        }

        .host-empty {
            padding: 34px 22px;
        }

        .host-empty p {
            max-width: 430px;
            margin-right: auto;
            margin-left: auto;
        }

        .host-profile {
            padding: 21px;
        }

        .host-profile-user > div:last-child {
            min-width: 0;
        }

        .host-profile-meta strong {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .host-notification {
            padding: 16px 4px;
        }

        .host-notification-top > strong {
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .host-notification-empty {
            padding: 24px 4px;
        }

        .host-footer {
            padding-top: 28px;
        }

        @media (max-width: 900px) {
            .host-content-grid {
                grid-template-columns: minmax(0, 1fr);
            }

            .host-side-column {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 620px) {
            .host-topbar {
                min-height: 0;
                flex-wrap: wrap;
                justify-content: center;
                gap: 4px 12px;
                padding: 8px 14px 10px;
            }

            .host-topbar .host-brand {
                width: 100%;
                justify-content: center;
            }

            .host-brand img {
                width: 78px;
                height: 38px;
            }

            .host-nav {
                width: 100%;
                justify-content: space-between;
                gap: 8px;
            }

            .host-nav-link {
                min-height: 40px;
                padding: 0 10px;
                font-size: 12px;
                white-space: nowrap;
            }

            .host-nav .host-button {
                min-height: 40px;
                padding: 0 12px;
                font-size: 12px;
                white-space: nowrap;
            }

            .host-page {
                width: min(100% - 24px, 1120px);
                margin-top: 20px;
            }

            .host-welcome {
                gap: 18px;
                padding: 22px 18px;
                border-radius: 18px;
            }

            .host-welcome-action .host-button {
                min-height: 46px;
            }

            .host-stats {
                gap: 10px;
            }

            .host-stat-card {
                min-width: 0;
                padding: 15px 13px;
                border-radius: 15px;
            }

            .host-panel-heading {
                padding: 16px 17px;
            }

            .host-panel-heading h2 {
                font-size: 17px;
            }

            .host-pending-list {
                padding: 12px 12px 4px;
            }

            .host-pending-item {
                gap: 11px;
                padding: 14px;
            }

            .host-pending-button {
                width: 100%;
            }

            .host-activity-list {
                padding: 10px 12px 4px;
            }

            .host-activity {
                padding: 15px;
            }

            .host-activity-footer {
                gap: 12px;
            }

            .host-participant-counts {
                gap: 7px;
            }

            .host-side-column {
                grid-template-columns: minmax(0, 1fr);
            }
        }

        @media (max-width: 380px) {
            .host-nav {
                gap: 6px;
            }

            .host-nav-link {
                padding: 0 8px;
                font-size: 11px;
            }

            .host-nav .host-button {
                padding: 0 9px;
                font-size: 11px;
            }
        }
    </style>
</head>
<body class="host-dashboard">
    <header class="host-topbar">
        <a class="host-brand" href="reclub.php" aria-label="ReClub - Dashboard Pengguna">
            <img src="ReClub%20Sports%20Community%20Logo.png" alt="Logo ReClub">
        </a>
        <nav class="host-nav" aria-label="Navigasi Host">
            <a class="host-nav-link" href="reclub.php">Dashboard Pengguna</a>
            <a class="host-nav-link create" href="pengenalan_host.php">Tentang Host</a>
            <a class="host-button host-button-primary" href="buat_aktivitas.php">Buat Aktivitas Baru</a>
        </nav>
    </header>

    <main class="host-page">
        <section class="host-welcome" aria-labelledby="dashboard-title">
            <div class="host-welcome-copy">
                <span class="host-eyebrow">Ruang kelola aktivitas</span>
                <h1 id="dashboard-title">Dashboard Host</h1>
                <p>Halo, <?= dashboard_host_escape((string) $profile["nama_pengguna"]) ?>. Pantau aktivitas dan permintaan peserta yang kamu kelola.</p>
            </div>
            <div class="host-welcome-action">
                <a class="host-button host-button-primary" href="buat_aktivitas.php">+ Buat Aktivitas Baru</a>
            </div>
        </section>

        <?php if ($activityNotice !== null): ?>
            <?php $noticeType = $activityNotice["type"] === "success" ? "success" : "error"; ?>
            <div class="host-activity-notice <?= $noticeType ?>"
                 role="<?= $noticeType === "error" ? "alert" : "status" ?>">
                <?= dashboard_host_escape($activityNotice["message"]) ?>
            </div>
        <?php endif; ?>

        <section class="host-stats" aria-label="Ringkasan aktivitas Host">
            <article class="host-stat-card">
                <span class="host-stat-label">Seluruh aktivitas</span>
                <strong class="host-stat-value"><?= (int) $summary["total_aktivitas"] ?></strong>
            </article>
            <article class="host-stat-card">
                <span class="host-stat-label">Peserta diterima</span>
                <strong class="host-stat-value"><?= (int) $summary["peserta_diterima"] ?></strong>
            </article>
            <article class="host-stat-card pending">
                <span class="host-stat-label">Permintaan menunggu</span>
                <strong class="host-stat-value"><?= (int) $summary["permintaan_menunggu"] ?></strong>
            </article>
        </section>

        <section class="host-panel host-pending-panel" aria-labelledby="pending-requests-title">
            <div class="host-panel-heading">
                <h2 id="pending-requests-title">Pengajuan Bergabung</h2>
                <span class="host-panel-count"><?= (int) $summary["permintaan_menunggu"] ?> menunggu</span>
            </div>
            <div class="host-pending-list">
                <?php if (mysqli_num_rows($pending_requests) === 0): ?>
                    <div class="host-pending-empty">Belum ada pengajuan bergabung yang menunggu persetujuan.</div>
                <?php else: ?>
                    <?php while ($request = mysqli_fetch_assoc($pending_requests)): ?>
                        <article class="host-pending-item">
                            <div class="host-pending-main">
                                <span class="host-pending-status">Menunggu</span>
                                <h3 class="host-pending-applicant"><?= dashboard_host_escape((string) $request["nama_pengguna"]) ?></h3>
                                <p class="host-pending-activity">
                                    Aktivitas: <?= dashboard_host_escape((string) $request["judul"]) ?>
                                </p>
                                <time class="host-pending-time">
                                    Diajukan <?= dashboard_host_format_datetime((string) $request["waktu_bergabung"], $months) ?>
                                </time>
                            </div>
                            <a
                                class="host-button host-pending-button"
                                href="kelola_peserta.php?id=<?= (int) $request["id_aktivitas"] ?>"
                                aria-label="Tinjau pengajuan untuk <?= dashboard_host_escape((string) $request["judul"]) ?>"
                            >
                                Tinjau Pengajuan
                            </a>
                        </article>
                    <?php endwhile; ?>
                <?php endif; ?>
            </div>
        </section>

        <div class="host-content-grid">
            <section class="host-panel" aria-labelledby="activities-title">
                <div class="host-panel-heading">
                    <h2 id="activities-title">Aktivitas Saya</h2>
                    <span class="host-panel-count"><?= (int) $summary["total_aktivitas"] ?> aktivitas</span>
                </div>
                <div class="host-activity-list">
                    <?php if (mysqli_num_rows($activities) === 0): ?>
                        <div class="host-empty">
                            <p>Belum ada aktivitas yang kamu buat. Mulai dengan membuat aktivitas olahraga pertamamu.</p>
                            <a class="host-button host-button-primary" href="buat_aktivitas.php">Buat Aktivitas Baru</a>
                        </div>
                    <?php else: ?>
                        <?php while ($activity = mysqli_fetch_assoc($activities)): ?>
                            <?php $isActive = $activity["status"] === "Aktif"; ?>
                            <article class="host-activity">
                                <div class="host-activity-top">
                                    <div>
                                        <span class="host-sport-label"><?= dashboard_host_escape((string) $activity["olahraga"]) ?></span>
                                        <h3><?= dashboard_host_escape((string) $activity["judul"]) ?></h3>
                                    </div>
                                    <span class="host-activity-status<?= $isActive ? "" : " other" ?>">
                                        <?= dashboard_host_escape((string) $activity["status"]) ?>
                                    </span>
                                </div>
                                <div class="host-activity-details">
                                    <div class="host-detail">
                                        <strong>Tanggal</strong>
                                        <?= dashboard_host_format_date((string) $activity["tanggal_aktivitas"], $months) ?>
                                    </div>
                                    <div class="host-detail">
                                        <strong>Waktu</strong>
                                        <?= dashboard_host_escape(substr((string) $activity["waktu_mulai"], 0, 5)) ?>
                                        – <?= dashboard_host_escape(substr((string) $activity["waktu_selesai"], 0, 5)) ?>
                                    </div>
                                    <div class="host-detail">
                                        <strong>Lokasi</strong>
                                        <?= dashboard_host_escape((string) $activity["lokasi"]) ?>
                                    </div>
                                    <div class="host-detail">
                                        <strong>Kapasitas</strong>
                                        <?= (int) $activity["kapasitas_peserta"] ?> peserta
                                    </div>
                                </div>
                                <div class="host-activity-footer">
                                    <div class="host-participant-counts">
                                        <span><strong><?= (int) $activity["peserta_diterima"] ?></strong> diterima</span>
                                        <span>
                                            <strong><?= (int) $activity["permintaan_menunggu"] ?></strong>
                                            <?= $isActive ? "menunggu" : "pernah menunggu" ?>
                                        </span>
                                    </div>
                                    <div class="host-activity-actions">
                                        <?php if (in_array($activity["status"], ["Aktif", "Selesai", "Dibatalkan"], true)): ?>
                                            <a class="host-button host-manage-button" href="chat_aktivitas.php?id=<?= (int) $activity["id_aktivitas"] ?>">
                                                Chat
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($isActive): ?>
                                            <a class="host-button host-manage-button" href="edit_aktivitas.php?id=<?= (int) $activity["id_aktivitas"] ?>">
                                                Edit Aktivitas
                                            </a>
                                            <?php if (!$isAdmin): ?>
                                                <form method="POST" action="selesaikan_aktivitas.php"
                                                      onsubmit="return confirm('Tandai aktivitas ini sebagai selesai? Statusnya tidak dapat dikembalikan ke Aktif.');">
                                                    <input type="hidden" name="csrf_token" value="<?= dashboard_host_escape($csrfToken) ?>">
                                                    <input type="hidden" name="id_aktivitas" value="<?= (int) $activity["id_aktivitas"] ?>">
                                                    <button class="host-button host-manage-button" type="submit">
                                                        Tandai Selesai
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <form method="POST" action="batalkan_aktivitas.php"
                                                  onsubmit="return confirm('Batalkan aktivitas ini? Peserta yang diterima dan permintaan yang menunggu akan diberi notifikasi.');">
                                                <input type="hidden" name="csrf_token" value="<?= dashboard_host_escape($csrfToken) ?>">
                                                <input type="hidden" name="id_aktivitas" value="<?= (int) $activity["id_aktivitas"] ?>">
                                                <button class="host-button host-manage-button host-button-danger" type="submit">
                                                    Batalkan
                                                </button>
                                            </form>
                                            <a class="host-button host-manage-button" href="kelola_peserta.php?id=<?= (int) $activity["id_aktivitas"] ?>">
                                                Kelola Peserta
                                            </a>
                                        <?php else: ?>
                                            <a class="host-button host-manage-button" href="kelola_peserta.php?id=<?= (int) $activity["id_aktivitas"] ?>">
                                                Lihat Riwayat Peserta
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </article>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </div>
            </section>

            <aside class="host-side-column">
                <section class="host-panel host-profile" aria-labelledby="profile-title">
                    <h2 class="host-profile-heading" id="profile-title">Profil Saya</h2>
                    <div class="host-profile-user">
                        <div class="host-avatar" aria-hidden="true">
                            <?= dashboard_host_escape(strtoupper(substr((string) $profile["nama_pengguna"], 0, 1))) ?>
                        </div>
                        <div>
                            <strong><?= dashboard_host_escape((string) $profile["nama_pengguna"]) ?></strong>
                            <span>Host aktivitas ReClub</span>
                        </div>
                    </div>
                    <div class="host-profile-meta">
                        <span>Peran akun</span>
                        <strong><?= dashboard_host_escape((string) $profile["peran"]) ?></strong>
                    </div>
                    <div class="host-profile-meta">
                        <span>ID pengguna</span>
                        <strong>#<?= (int) $profile["id_pengguna"] ?></strong>
                    </div>
                    <div class="host-profile-meta">
                        <span>Rating rata-rata</span>
                        <strong>
                            <?= (int) $review_summary["jumlah_ulasan"] > 0
                                ? number_format((float) $review_summary["rata_rating"], 1) . " / 5"
                                : "Belum ada ulasan" ?>
                        </strong>
                    </div>
                    <a class="host-button" href="edit_profil_reclub.php">Edit Profil</a>
                </section>

                <section class="host-panel" aria-labelledby="host-reviews-title">
                    <div class="host-panel-heading">
                        <h2 id="host-reviews-title">Ulasan Terbaru</h2>
                        <span class="host-panel-count"><?= (int) $review_summary["jumlah_ulasan"] ?> ulasan</span>
                    </div>
                    <div class="host-notification-list">
                        <?php if (mysqli_num_rows($host_reviews) === 0): ?>
                            <div class="host-notification-empty">Belum ada ulasan untuk profil Host ini.</div>
                        <?php else: ?>
                            <?php while ($review = mysqli_fetch_assoc($host_reviews)): ?>
                                <?php
                                $rating = max(1, min(5, (int) $review["rating"]));
                                $comment = trim((string) ($review["komentar"] ?? ""));
                                ?>
                                <article class="host-notification">
                                    <div class="host-notification-top">
                                        <strong><?= dashboard_host_escape((string) $review["nama_penilai"]) ?></strong>
                                        <span class="host-review-stars" role="img" aria-label="Rating <?= $rating ?> dari 5">
                                            <?= str_repeat("★", $rating) ?>
                                        </span>
                                    </div>
                                    <p class="host-review-activity">
                                        Aktivitas: <?= dashboard_host_escape((string) $review["judul_aktivitas"]) ?>
                                    </p>
                                    <p><?= dashboard_host_escape($comment !== "" ? $comment : "Tanpa komentar.") ?></p>
                                    <time datetime="<?= dashboard_host_escape((string) $review["dibuat_pada"]) ?>">
                                        <?= dashboard_host_format_date((string) $review["dibuat_pada"], $months) ?>
                                    </time>
                                </article>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="host-panel" aria-labelledby="notifications-title">
                    <div class="host-panel-heading">
                        <h2 id="notifications-title">Notifikasi Terbaru</h2>
                    </div>
                    <div class="host-notification-list">
                        <?php if (mysqli_num_rows($notifications) === 0): ?>
                            <div class="host-notification-empty">Belum ada notifikasi terbaru.</div>
                        <?php else: ?>
                            <?php while ($notification = mysqli_fetch_assoc($notifications)): ?>
                                <?php $isUnread = $notification["status"] === "Belum Dibaca"; ?>
                                <article class="host-notification">
                                    <div class="host-notification-top">
                                        <strong><?= dashboard_host_escape((string) $notification["judul"]) ?></strong>
                                        <span class="host-notification-status<?= $isUnread ? "" : " read" ?>">
                                            <?= $isUnread ? "Baru" : "Dibaca" ?>
                                        </span>
                                    </div>
                                    <p><?= dashboard_host_escape((string) $notification["isi_notifikasi"]) ?></p>
                                    <time datetime="<?= dashboard_host_escape((string) $notification["dibuat_pada"]) ?>">
                                        <?= dashboard_host_format_date((string) $notification["dibuat_pada"], $months) ?>
                                    </time>
                                </article>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </aside>
        </div>

        <footer class="host-footer">ReClub · Bergerak bersama, lebih seru.</footer>
    </main>
</body>
</html>
