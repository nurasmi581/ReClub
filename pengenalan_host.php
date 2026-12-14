<?php
require_once __DIR__ . "/reclub_session.php";
reclub_session_start();
require_once __DIR__ . "/reclub_lib.php";
reclub_require_login();

$username = $_SESSION["username"] ?? "Pengguna";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Menjadi Host - ReClub</title>
    <link rel="icon" type="image/png" href="assets/images/favicon-reclub.png">
    <style>
        * {
            box-sizing: border-box;
        }

        body.host-intro-page {
            --navy: #0b2f6b;
            --navy-dark: #071f4b;
            --orange: #f97316;
            --ink: #17243b;
            --muted: #64748b;
            --line: #e5eaf2;
            --surface: #ffffff;
            margin: 0;
            min-height: 100vh;
            color: var(--ink);
            background: #f5f7fb;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
        }

        .host-header {
            position: sticky;
            top: 0;
            z-index: 5;
            display: flex;
            min-height: 76px;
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

        .host-back-link {
            display: inline-flex;
            min-height: 42px;
            align-items: center;
            gap: 9px;
            padding: 0 14px;
            border: 1px solid var(--line);
            border-radius: 12px;
            color: var(--navy);
            background: var(--surface);
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            transition: background 160ms ease, border-color 160ms ease;
        }

        .host-back-link:hover {
            border-color: #cbd6e7;
            background: #f4f7fc;
        }

        .host-intro-container {
            width: min(1120px, calc(100% - 40px));
            margin: 38px auto 64px;
        }

        .host-hero {
            display: grid;
            grid-template-columns: minmax(0, 1.25fr) minmax(280px, 0.75fr);
            gap: 36px;
            align-items: center;
            padding: clamp(26px, 5vw, 54px);
            overflow: hidden;
            border: 1px solid #e1e9f4;
            border-radius: 26px;
            background: linear-gradient(120deg, #ffffff 12%, #edf3fc 72%, #fff3e8 100%);
            box-shadow: 0 18px 45px rgba(11, 47, 107, 0.08);
        }

        .host-eyebrow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--navy);
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }

        .host-eyebrow::before {
            width: 22px;
            height: 3px;
            border-radius: 5px;
            background: var(--orange);
            content: "";
        }

        .host-hero h1 {
            max-width: 700px;
            margin: 16px 0;
            color: var(--navy-dark);
            font-size: clamp(34px, 5vw, 58px);
            letter-spacing: -0.045em;
            line-height: 1.06;
        }

        .host-hero h1 span {
            color: var(--orange);
        }

        .host-hero-copy {
            max-width: 620px;
            margin: 0;
            color: var(--muted);
            font-size: 17px;
            line-height: 1.7;
        }

        .host-hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 26px;
        }

        .host-button {
            display: inline-flex;
            min-height: 48px;
            align-items: center;
            justify-content: center;
            gap: 9px;
            padding: 0 18px;
            border: 1px solid transparent;
            border-radius: 13px;
            color: #ffffff;
            background: var(--navy);
            font-size: 14px;
            font-weight: 800;
            text-decoration: none;
            transition: transform 160ms ease, background 160ms ease, box-shadow 160ms ease;
        }

        .host-button:hover {
            transform: translateY(-1px);
            background: var(--navy-dark);
            box-shadow: 0 8px 18px rgba(11, 47, 107, 0.2);
        }

        .host-button-primary {
            background: var(--orange);
        }

        .host-button-primary:hover {
            background: #dd5f0d;
            box-shadow: 0 8px 18px rgba(249, 115, 22, 0.22);
        }

        .host-button-secondary {
            border-color: #d7dfeb;
            color: var(--navy);
            background: #ffffff;
        }

        .host-button-secondary:hover {
            background: #f4f7fc;
            box-shadow: none;
        }

        .host-hero-card {
            padding: 24px;
            border: 1px solid rgba(11, 47, 107, 0.08);
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.88);
        }

        .host-hero-card h2 {
            margin: 0 0 18px;
            color: var(--navy);
            font-size: 19px;
        }

        .host-mini-step {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            padding: 13px 0;
            border-top: 1px solid var(--line);
        }

        .host-mini-step-number {
            display: grid;
            width: 30px;
            height: 30px;
            flex: 0 0 30px;
            place-items: center;
            border-radius: 10px;
            color: var(--navy);
            background: #edf3fc;
            font-size: 13px;
            font-weight: 800;
        }

        .host-mini-step p {
            margin: 4px 0 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.5;
        }

        .host-content-section {
            margin-top: 52px;
        }

        .host-section-heading {
            max-width: 680px;
            margin-bottom: 22px;
        }

        .host-section-heading h2 {
            margin: 8px 0;
            color: var(--navy-dark);
            font-size: clamp(25px, 3.5vw, 34px);
            letter-spacing: -0.03em;
        }

        .host-section-heading p {
            margin: 0;
            color: var(--muted);
            line-height: 1.65;
        }

        .host-card-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
        }

        .host-info-card {
            padding: 22px;
            border: 1px solid var(--line);
            border-radius: 18px;
            background: var(--surface);
            box-shadow: 0 10px 28px rgba(11, 47, 107, 0.045);
        }

        .host-card-marker {
            display: grid;
            width: 42px;
            height: 42px;
            place-items: center;
            border-radius: 13px;
            color: var(--orange);
            background: #fff3e8;
            font-size: 18px;
            font-weight: 900;
        }

        .host-info-card h3 {
            margin: 17px 0 8px;
            color: var(--navy);
            font-size: 17px;
        }

        .host-info-card p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.65;
        }

        .host-duty-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .host-step-list {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            counter-reset: host-step;
        }

        .host-step-card {
            position: relative;
            padding: 22px;
            border: 1px solid var(--line);
            border-radius: 18px;
            background: var(--surface);
            counter-increment: host-step;
        }

        .host-step-card::before {
            display: grid;
            width: 36px;
            height: 36px;
            place-items: center;
            border-radius: 12px;
            color: #ffffff;
            background: var(--navy);
            content: counter(host-step);
            font-size: 14px;
            font-weight: 800;
        }

        .host-step-card h3 {
            margin: 16px 0 7px;
            color: var(--navy);
            font-size: 16px;
        }

        .host-step-card p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.6;
        }

        .host-bottom-cta {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 22px;
            margin-top: 52px;
            padding: 26px;
            border-radius: 20px;
            color: #ffffff;
            background: var(--navy);
        }

        .host-bottom-cta h2 {
            margin: 0 0 6px;
            font-size: 22px;
        }

        .host-bottom-cta p {
            margin: 0;
            color: #d9e3f2;
            line-height: 1.5;
        }

        .host-bottom-cta .host-button {
            flex: 0 0 auto;
        }

        @media (max-width: 800px) {
            .host-hero {
                grid-template-columns: 1fr;
            }

            .host-card-grid,
            .host-step-list {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 560px) {
            .host-header {
                min-height: 68px;
                gap: 10px;
                padding: 8px 14px;
            }

            .host-brand img {
                width: 92px;
                height: 44px;
            }

            .host-back-link {
                min-height: 40px;
                padding: 0 10px;
                font-size: 12px;
            }

            .host-intro-container {
                width: min(100% - 24px, 1120px);
                margin: 20px auto 40px;
            }

            .host-hero {
                gap: 22px;
                padding: 22px 18px;
                border-radius: 20px;
            }

            .host-hero h1 {
                font-size: clamp(32px, 9vw, 42px);
            }

            .host-hero-copy {
                font-size: 15px;
            }

            .host-hero-actions {
                flex-direction: column;
            }

            .host-hero-actions .host-button {
                width: 100%;
            }

            .host-hero-card,
            .host-info-card,
            .host-step-card {
                padding: 18px;
            }

            .host-content-section {
                margin-top: 38px;
            }

            .host-card-grid,
            .host-duty-grid,
            .host-step-list {
                grid-template-columns: 1fr;
            }

            .host-bottom-cta {
                align-items: stretch;
                flex-direction: column;
                margin-top: 38px;
                padding: 22px 18px;
            }

            .host-bottom-cta .host-button {
                width: 100%;
            }
        }
    </style>
</head>
<body class="host-intro-page">
    <header class="host-header">
        <a class="host-brand" href="reclub.php" aria-label="Kembali ke Dashboard ReClub">
            <img src="ReClub%20Sports%20Community%20Logo.png" alt="Logo ReClub">
        </a>
        <nav aria-label="Navigasi halaman">
            <a class="host-back-link" href="reclub.php">
                <span aria-hidden="true">&larr;</span> Kembali ke Dashboard
            </a>
        </nav>
    </header>

    <main class="host-intro-container">
        <section class="host-hero" aria-labelledby="host-title">
            <div>
                <span class="host-eyebrow">Jadi bagian dari komunitas</span>
                <h1 id="host-title">Jadilah Host, <span>Mulai Aktivitas Olahragamu</span></h1>
                <p class="host-hero-copy">
                    Halo, <?= htmlspecialchars($username) ?>. Ajak orang lain bergerak bersama dengan membuat aktivitas olahraga yang sesuai jadwal dan lokasi pilihanmu.
                </p>
                <div class="host-hero-actions">
                    <a class="host-button host-button-primary" href="buat_aktivitas.php">
                        Mulai Menjadi Host <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a class="host-button host-button-secondary" href="reclub.php">Kembali ke Dashboard</a>
                </div>
            </div>

            <aside class="host-hero-card" aria-label="Ringkasan langkah menjadi Host">
                <h2>Mulai dengan tiga langkah</h2>
                <div class="host-mini-step">
                    <span class="host-mini-step-number">1</span>
                    <p>Pilih olahraga, waktu, dan lokasi aktivitas.</p>
                </div>
                <div class="host-mini-step">
                    <span class="host-mini-step-number">2</span>
                    <p>Lengkapi deskripsi dan kapasitas peserta.</p>
                </div>
                <div class="host-mini-step">
                    <span class="host-mini-step-number">3</span>
                    <p>Publikasikan, lalu kelola permintaan peserta.</p>
                </div>
            </aside>
        </section>

        <section class="host-content-section" aria-labelledby="host-about-title">
            <div class="host-section-heading">
                <span class="host-eyebrow">Mengenal peran Host</span>
                <h2 id="host-about-title">Apa itu Host di ReClub?</h2>
                <p>
                    Host adalah pengguna yang memulai dan mengatur aktivitas olahraga di ReClub. Host menentukan detail kegiatan, menerima permintaan peserta, dan membantu semua orang mengetahui rencana aktivitas dengan jelas.
                </p>
            </div>
        </section>

        <section class="host-content-section" aria-labelledby="host-benefits-title">
            <div class="host-section-heading">
                <span class="host-eyebrow">Manfaat menjadi Host</span>
                <h2 id="host-benefits-title">Buka lebih banyak kesempatan untuk berolahraga</h2>
            </div>
            <div class="host-card-grid">
                <article class="host-info-card">
                    <span class="host-card-marker" aria-hidden="true">01</span>
                    <h3>Atur aktivitasmu</h3>
                    <p>Tentukan cabang olahraga, jadwal, lokasi, tingkat, dan kapasitas sesuai rencana.</p>
                </article>
                <article class="host-info-card">
                    <span class="host-card-marker" aria-hidden="true">02</span>
                    <h3>Temukan teman bermain</h3>
                    <p>Bagikan kesempatan berolahraga dan temui orang lain dengan minat yang sama.</p>
                </article>
                <article class="host-info-card">
                    <span class="host-card-marker" aria-hidden="true">03</span>
                    <h3>Kelola peserta</h3>
                    <p>Lihat permintaan bergabung dan kelola peserta melalui fitur yang tersedia di ReClub.</p>
                </article>
            </div>
        </section>

        <section class="host-content-section" aria-labelledby="host-duties-title">
            <div class="host-section-heading">
                <span class="host-eyebrow">Bermain dengan nyaman</span>
                <h2 id="host-duties-title">Tanggung jawab Host</h2>
                <p>Hal sederhana yang membantu peserta merasa siap dan dihargai.</p>
            </div>
            <div class="host-card-grid host-duty-grid">
                <article class="host-info-card">
                    <span class="host-card-marker" aria-hidden="true">01</span>
                    <h3>Berikan informasi yang jelas</h3>
                    <p>Pastikan detail olahraga, waktu, tempat, kapasitas, dan deskripsi aktivitas akurat.</p>
                </article>
                <article class="host-info-card">
                    <span class="host-card-marker" aria-hidden="true">02</span>
                    <h3>Tanggapi permintaan peserta</h3>
                    <p>Periksa permintaan bergabung dan perbarui status peserta melalui halaman kelola peserta.</p>
                </article>
                <article class="host-info-card">
                    <span class="host-card-marker" aria-hidden="true">03</span>
                    <h3>Komunikasikan perubahan</h3>
                    <p>Jika ada perubahan rencana, sampaikan informasi terbaru kepada peserta secepatnya.</p>
                </article>
                <article class="host-info-card">
                    <span class="host-card-marker" aria-hidden="true">04</span>
                    <h3>Jaga suasana saling menghormati</h3>
                    <p>Dorong interaksi yang aman, ramah, dan menghargai semua orang yang ikut beraktivitas.</p>
                </article>
            </div>
        </section>

        <section class="host-content-section" aria-labelledby="host-steps-title">
            <div class="host-section-heading">
                <span class="host-eyebrow">Siap memulai?</span>
                <h2 id="host-steps-title">Cara membuat aktivitas pertamamu</h2>
            </div>
            <div class="host-step-list">
                <article class="host-step-card">
                    <h3>Isi detail aktivitas</h3>
                    <p>Pilih cabang olahraga, tulis deskripsi, lalu tentukan lokasi dan jadwal.</p>
                </article>
                <article class="host-step-card">
                    <h3>Tentukan kapasitas</h3>
                    <p>Atur jumlah peserta dan tingkat aktivitas agar sesuai dengan kebutuhanmu.</p>
                </article>
                <article class="host-step-card">
                    <h3>Publikasikan dan kelola</h3>
                    <p>Terbitkan aktivitas, lalu tinjau permintaan peserta melalui fitur kelola peserta.</p>
                </article>
            </div>
        </section>

        <section class="host-bottom-cta" aria-label="Mulai membuat aktivitas">
            <div>
                <h2>Aktivitas pertamamu dimulai di sini.</h2>
                <p>Siapkan detail kegiatan dan ajak komunitas berolahraga bersama.</p>
            </div>
            <a class="host-button host-button-primary" href="buat_aktivitas.php">Mulai Menjadi Host <span aria-hidden="true">&rarr;</span></a>
        </section>
    </main>
</body>
</html>
