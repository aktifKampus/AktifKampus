<?php
session_start();

if (!isset($_SESSION['yonetici_id'])) {
    header('Location: yonetici_login.php');
    exit();
}

$yoneticiId = (int) ($_SESSION['yonetici_id'] ?? 0);

if ($yoneticiId <= 0) {
    die('Gecersiz yonetici oturumu');
}

$conn = new mysqli('sql212.infinityfree.com', 'if0_41735815', 'aktifkampus1234', 'if0_41735815_aktif_kampus');
$conn->set_charset('utf8mb4');

if ($conn->connect_error) {
    die('Veritabani baglanti hatasi');
}

function temizle($deger)
{
    return htmlspecialchars((string) $deger, ENT_QUOTES, 'UTF-8');
}

function durumEtiketi($durum)
{
    switch ((string) $durum) {
        case 'aktif':
            return 'Aktif';
        case 'pasif':
            return 'Pasif';
        case 'tamamlandi':
            return 'Tamamlandi';
        default:
            return (string) $durum;
    }
}

if (!isset($_GET['id'])) {
    die('id yok');
}

$id = (int) ($_GET['id'] ?? 0);

if ($id <= 0) {
    die('Gecersiz etkinlik');
}

$hata = '';
$mesaj = '';
$yoneticiAdSoyad = trim((string) ($_SESSION['yonetici_ad_soyad'] ?? $_SESSION['yonetici_adsoyad'] ?? 'Kulup Yoneticisi'));
$yoneticiEmail = trim((string) ($_SESSION['yonetici_email'] ?? ''));

$kategoriListesi = [];
$kategoriSorgusu = $conn->prepare("SELECT DISTINCT kategori FROM etkinlikler WHERE kategori <> '' AND yonetici_id = ? ORDER BY kategori ASC");
$kategoriSorgusu->bind_param('i', $yoneticiId);
$kategoriSorgusu->execute();
$kategoriResult = $kategoriSorgusu->get_result();

if ($kategoriResult) {
    while ($kategoriSatir = $kategoriResult->fetch_assoc()) {
        $kategoriListesi[] = $kategoriSatir['kategori'];
    }
}

$stmt = $conn->prepare('SELECT * FROM etkinlikler WHERE id = ? AND yonetici_id = ? LIMIT 1');
$stmt->bind_param('ii', $id, $yoneticiId);
$stmt->execute();
$result = $stmt->get_result();
$row = $result ? $result->fetch_assoc() : null;

if (!$row) {
    die('Bu etkinlige erisim yetkin yok veya etkinlik bulunamadi');
}

if (($_GET['durum'] ?? '') === 'guncellendi') {
    $mesaj = 'Etkinlik bilgileri güncellendi.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $baslik = trim($_POST['baslik'] ?? '');
    $aciklama = trim($_POST['aciklama'] ?? '');
    $tarih = trim($_POST['tarih'] ?? '');
    $saat = trim($_POST['saat'] ?? '');
    $yer = trim($_POST['yer'] ?? '');
    $kategori = trim($_POST['kategori'] ?? '');
    $kontenjan = (int) ($_POST['kontenjan'] ?? 0);
    $durum = trim($_POST['durum'] ?? 'aktif');

    if ($baslik === '' || $aciklama === '' || $tarih === '' || $saat === '' || $yer === '' || $kategori === '' || $kontenjan <= 0) {
        $hata = 'Bos alan birakma veya hatali veri girme!';
    } else {
        $guncelle = $conn->prepare("
            UPDATE etkinlikler SET
                baslik = ?,
                aciklama = ?,
                kategori = ?,
                tarih = ?,
                saat = ?,
                yer = ?,
                kontenjan = ?,
                durum = ?
            WHERE id = ? AND yonetici_id = ?
        ");

        $guncelle->bind_param(
            'ssssssisii',
            $baslik,
            $aciklama,
            $kategori,
            $tarih,
            $saat,
            $yer,
            $kontenjan,
            $durum,
            $id,
            $yoneticiId
        );

        if ($guncelle->execute()) {
            header('Location: edit_event.php?id=' . $id . '&durum=guncellendi');
            exit();
        }

        $hata = 'Guncelleme basarisiz oldu.';
    }

    $row = [
        'baslik' => $baslik,
        'aciklama' => $aciklama,
        'tarih' => $tarih,
        'saat' => $saat,
        'yer' => $yer,
        'kategori' => $kategori,
        'kontenjan' => $kontenjan,
        'durum' => $durum,
    ] + $row;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Etkinlik Duzenle</title>
    <style>
        * {
            box-sizing: border-box;
        }

        :root {
            --bg-1: #f2fbfd;
            --bg-2: #e7f6fa;
            --panel: rgba(255, 255, 255, 0.96);
            --line: #cfeaf0;
            --text: #234455;
            --muted: #6d8795;
            --primary: #33b8d1;
            --primary-dark: #1a9cb8;
            --danger: #ec6e79;
            --success: #1f6b52;
            --shadow: 0 22px 55px rgba(42, 112, 129, 0.12);
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Arial, Helvetica, sans-serif;
            color: var(--text);
            background:
                radial-gradient(circle at top left, rgba(79, 202, 214, 0.18), transparent 22%),
                radial-gradient(circle at right center, rgba(122, 226, 211, 0.16), transparent 24%),
                linear-gradient(180deg, var(--bg-1) 0%, var(--bg-2) 100%);
        }

        .shell {
            width: 100%;
            margin: 0;
            padding: 22px 26px 28px 0;
            display: grid;
            grid-template-columns: 320px minmax(0, 1fr);
            gap: 24px;
            align-items: start;
        }

        .sidebar {
            position: sticky;
            top: 18px;
            left: 0;
            padding: 24px 20px 20px;
            border: 1px solid rgba(201, 233, 239, 0.95);
            border-radius: 0 34px 34px 0;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.97) 0%, rgba(238, 248, 251, 0.97) 100%);
            box-shadow: var(--shadow);
            min-height: calc(100vh - 36px);
            display: flex;
            flex-direction: column;
            gap: 18px;
            backdrop-filter: blur(10px);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .brand-icon {
            display: grid;
            width: 52px;
            height: 52px;
            place-items: center;
            border-radius: 18px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #ffffff;
            font-size: 18px;
            font-weight: 700;
            box-shadow: 0 16px 28px rgba(51, 184, 209, 0.22);
        }

        .brand h1 {
            margin: 0 0 4px;
            font-size: 20px;
            line-height: 1.1;
        }

        .brand p {
            margin: 0;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.08em;
        }

        .session-card {
            padding: 16px 16px 14px;
            border: 1px solid var(--line);
            border-radius: 22px;
            background: linear-gradient(180deg, #f3fbfd 0%, #edf7fa 100%);
        }

        .session-card span {
            display: block;
            margin-bottom: 8px;
            color: #6e8c99;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.12em;
            text-transform: uppercase;
        }

        .session-card strong {
            display: block;
            margin-bottom: 6px;
            font-size: 16px;
            color: #22475b;
            line-height: 1.3;
        }

        .session-card small {
            color: var(--muted);
            font-size: 13px;
        }

        .menu {
            display: grid;
            gap: 10px;
        }

        .menu-link,
        .logout-btn,
        .hero-btn,
        .form-button,
        .back-link {
            text-decoration: none;
            transition: transform 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
        }

        .menu-link {
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 48px;
            padding: 0 14px;
            border-radius: 18px;
            color: #5d7a89;
            font-size: 15px;
            font-weight: 700;
        }

        .menu-link:hover {
            transform: translateX(4px);
            background: #f4fbfd;
        }

        .menu-link.active {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 16px 28px rgba(51, 184, 209, 0.22);
        }

        .nav-icon {
            display: grid;
            width: 20px;
            height: 20px;
            place-items: center;
            flex-shrink: 0;
        }

        .nav-icon svg {
            width: 18px;
            height: 18px;
            stroke: currentColor;
            fill: none;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .tip-card {
            margin-top: 6px;
            padding: 16px 16px 14px;
            border: 1px solid var(--line);
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.62);
        }

        .tip-card h3 {
            margin: 0 0 8px;
            font-size: 15px;
            color: #22475b;
        }

        .tip-card p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.65;
        }

        .logout-btn {
            margin-top: auto;
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 12px;
            min-height: 48px;
            padding: 0 16px;
            border: 1px solid var(--line);
            border-radius: 18px;
            color: #5d7a89;
            font-size: 15px;
            font-weight: 700;
            background: rgba(255, 255, 255, 0.78);
        }

        .content {
            min-width: 0;
            display: grid;
            gap: 24px;
            padding-right: 6px;
        }

        .hero-card,
        .form-panel,
        .side-panel {
            border: 1px solid rgba(204, 234, 239, 0.92);
            border-radius: 34px;
            background: var(--panel);
            box-shadow: var(--shadow);
        }

        .hero-card {
            padding: 24px 28px;
            display: grid;
            grid-template-columns: minmax(0, 1.08fr) minmax(360px, 0.92fr);
            gap: 26px;
            align-items: stretch;
        }

        .hero-copy {
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 4px 0;
        }

        .eyebrow {
            display: inline-flex;
            width: fit-content;
            margin-bottom: 14px;
            padding: 7px 12px;
            border-radius: 999px;
            color: #138ca5;
            background: #e8f9fd;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .eyebrow.soft {
            margin-bottom: 10px;
            background: #f1fbfd;
        }

        .hero-card h2 {
            margin: 0 0 16px;
            font-size: 42px;
            line-height: 1.08;
            color: #1e4255;
            max-width: 640px;
        }

        .hero-card p {
            margin: 0 0 24px;
            color: var(--muted);
            font-size: 15px;
            line-height: 1.8;
            max-width: 680px;
        }

        .hero-actions,
        .form-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .hero-btn,
        .form-button,
        .back-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 18px;
            border-radius: 999px;
            font-size: 14px;
            font-weight: 700;
        }

        .hero-btn.primary,
        .form-button {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 16px 28px rgba(51, 184, 209, 0.22);
            border: 0;
            cursor: pointer;
        }

        .hero-btn.secondary,
        .back-link {
            color: var(--text);
            background: #ffffff;
            border: 1px solid var(--line);
        }

        .hero-media {
            position: relative;
            min-height: 420px;
            border-radius: 28px;
            overflow: hidden;
            background:
                linear-gradient(rgba(56, 199, 220, 0.12), rgba(56, 199, 220, 0.12)),
                url("assets/login-bg.jpg") center / cover no-repeat;
        }

        .hero-media::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.06), rgba(18, 110, 126, 0.12));
        }

        .hero-stats {
            position: absolute;
            left: 22px;
            right: 22px;
            bottom: 20px;
            z-index: 1;
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .hero-stat {
            padding: 16px 16px 14px;
            border-radius: 20px;
            background: rgba(53, 88, 96, 0.58);
            backdrop-filter: blur(8px);
            color: #ffffff;
        }

        .hero-stat span {
            display: block;
            margin-bottom: 6px;
            color: rgba(255, 255, 255, 0.82);
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .hero-stat strong {
            display: block;
            font-size: 28px;
            line-height: 1.1;
            font-weight: 700;
        }

        .form-shell {
            display: grid;
            grid-template-columns: minmax(0, 1.18fr) minmax(300px, 0.82fr);
            gap: 22px;
        }

        .form-panel,
        .side-panel {
            padding: 28px;
        }

        .panel-title {
            margin: 0 0 8px;
            font-size: 34px;
            line-height: 1.05;
            font-weight: 600;
            color: #17384a;
        }

        .panel-subtitle {
            margin: 0 0 22px;
            color: var(--muted);
            font-size: 15px;
            line-height: 1.8;
        }

        .alert,
        .success {
            margin-bottom: 18px;
            padding: 14px 16px;
            border-radius: 18px;
            font-size: 14px;
            font-weight: 600;
        }

        .alert {
            border: 1px solid #ffd0d4;
            color: #9a2d3c;
            background: #fff4f5;
        }

        .success {
            border: 1px solid #bfead8;
            color: var(--success);
            background: #effcf6;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .field {
            display: grid;
            gap: 8px;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        .field label {
            color: #3d5a66;
            font-size: 13px;
            font-weight: 700;
        }

        .field input,
        .field textarea,
        .field select {
            width: 100%;
            min-height: 48px;
            padding: 12px 14px;
            border: 1px solid #dbeef2;
            border-radius: 18px;
            background: #fbfeff;
            color: var(--text);
            font-size: 15px;
            font-family: inherit;
            transition: border-color 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
        }

        .field textarea {
            min-height: 140px;
            resize: vertical;
        }

        .field input:focus,
        .field textarea:focus,
        .field select:focus {
            border-color: var(--primary);
            outline: none;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(57, 199, 220, 0.12);
        }

        .field-note {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .side-panel h3 {
            margin: 0 0 18px;
            color: #17384a;
            font-size: 24px;
            font-weight: 600;
        }

        .mini-info {
            display: grid;
            gap: 14px;
        }

        .mini-info article {
            padding: 18px;
            border: 1px solid var(--line);
            border-radius: 22px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.97), rgba(245, 252, 253, 0.97));
        }

        .mini-info span {
            display: block;
            margin-bottom: 8px;
            color: #6f838c;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .mini-info strong {
            display: block;
            margin-bottom: 6px;
            color: #17384a;
            font-size: 18px;
            font-weight: 600;
        }

        .mini-info p {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        @media (max-width: 1180px) {
            .shell {
                grid-template-columns: 1fr;
                padding: 18px;
            }

            .sidebar {
                position: relative;
                top: 0;
                min-height: auto;
                border-radius: 28px;
            }

            .hero-card,
            .form-shell {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 760px) {
            .shell {
                padding: 12px;
                gap: 18px;
            }

            .sidebar,
            .hero-card,
            .form-panel,
            .side-panel {
                padding: 18px;
                border-radius: 24px;
            }

            .hero-card h2,
            .panel-title {
                font-size: 28px;
            }

            .hero-actions,
            .form-actions {
                flex-direction: column;
            }

            .hero-btn,
            .form-button,
            .back-link,
            .logout-btn {
                width: 100%;
            }

            .hero-media {
                min-height: 300px;
            }

            .hero-stats,
            .form-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="shell">
        <aside class="sidebar">
            <div class="brand">
                <div class="brand-icon">AK</div>
                <div>
                    <h1>Aktif Kampus</h1>
                    <p>YONETICI ALANI</p>
                </div>
            </div>

            <div class="session-card">
                <span>Aktif Oturum</span>
                <strong><?php echo temizle($yoneticiAdSoyad); ?></strong>
                <small><?php echo temizle($yoneticiEmail !== '' ? $yoneticiEmail : 'Kulup etkinliklerini buradan yonetebilirsin.'); ?></small>
            </div>

            <nav class="menu">
                <a class="menu-link" href="events.php">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24">
                            <line x1="8" y1="6" x2="21" y2="6"></line>
                            <line x1="8" y1="12" x2="21" y2="12"></line>
                            <line x1="8" y1="18" x2="21" y2="18"></line>
                            <line x1="3" y1="6" x2="3.01" y2="6"></line>
                            <line x1="3" y1="12" x2="3.01" y2="12"></line>
                            <line x1="3" y1="18" x2="3.01" y2="18"></line>
                        </svg>
                    </span>
                    <span>Etkinlik Listesi</span>
                </a>

                <a class="menu-link" href="dashboard.php">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24">
                            <path d="M3 13h8V3H3z"></path>
                            <path d="M13 21h8v-6h-8z"></path>
                            <path d="M13 3h8v6h-8z"></path>
                            <path d="M3 21h8v-4H3z"></path>
                        </svg>
                    </span>
                    <span>Dashboard</span>
                </a>

                <a class="menu-link" href="event_ekle.php">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                    </span>
                    <span>Yeni Etkinlik</span>
                </a>

                <a class="menu-link active" href="edit_event.php?id=<?php echo $id; ?>">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24">
                            <path d="M12 20h9"></path>
                            <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"></path>
                        </svg>
                    </span>
                    <span>Etkinlik Duzenleme</span>
                </a>

                <a class="menu-link" href="announcements.php">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24">
                            <path d="M3 11v3"></path>
                            <path d="M7 9.5v6"></path>
                            <path d="M11 8v9"></path>
                            <path d="M15 6.5v12"></path>
                            <path d="M19 5v14"></path>
                        </svg>
                    </span>
                    <span>Duyurular</span>
                </a>

                <a class="menu-link" href="events.php?sekme=aktif">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24">
                            <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                    </span>
                    <span>Aktif Etkinlikler</span>
                </a>

                <a class="menu-link" href="events.php?sekme=tamamlandi">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    </span>
                    <span>Tamamlananlar</span>
                </a>
            </nav>

            <div class="tip-card">
                <h3>Duzenleme Ipucu</h3>
                <p>Burada yaptigin degisiklikler etkinlik listesi ve ogrenci panelindeki gorunumu dogrudan etkiler.</p>
            </div>

            <a class="logout-btn" href="yonetici_logout.php">
                <span class="nav-icon">
                    <svg viewBox="0 0 24 24">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <polyline points="16 17 21 12 16 7"></polyline>
                        <line x1="21" y1="12" x2="9" y2="12"></line>
                    </svg>
                </span>
                <span>Cikis Yap</span>
            </a>
        </aside>

        <main class="content">
            <section class="hero-card">
                <div class="hero-copy">
                    <span class="eyebrow">Etkinlik Duzenleme</span>
                    <h2>Mevcut etkinligi guncelle ve ogrencilerin gordugu bilgileri aninda yenile.</h2>
                    <p>Baslik, aciklama, tarih, saat, kategori, yer, kontenjan ve durum alanlarini tek ekranda duzenleyebilirsin. Sagdaki resim alani sabittir ve mevcut gorsel korunmustur.</p>

                    <div class="hero-actions">
                        <a class="hero-btn primary" href="events.php">Etkinliklerim</a>
                        <a class="hero-btn secondary" href="announcements.php">Duyurular</a>
                    </div>
                </div>

                <div class="hero-media">
                    <div class="hero-stats">
                        <article class="hero-stat">
                            <span>Kontenjan</span>
                            <strong><?php echo (int) $row['kontenjan']; ?></strong>
                        </article>

                        <article class="hero-stat">
                            <span>Durum</span>
                            <strong><?php echo temizle(durumEtiketi($row['durum'])); ?></strong>
                        </article>
                    </div>
                </div>
            </section>

            <section class="form-shell">
                <section class="form-panel">
                    <span class="eyebrow soft">Düzenleme Formu</span>
                    <h2 class="panel-title">Etkinlik Bilgilerini Güncelle</h2>
                    <p class="panel-subtitle">Tüm alanları kontrol ederek kaydet. Eksik alan veya hatalı kontenjan girişi olduğunda güncelleme engellenir.</p>

                    <?php if ($hata !== ''): ?>
                        <div class="alert"><?php echo temizle($hata); ?></div>
                    <?php endif; ?>

                    <?php if ($mesaj !== ''): ?>
                        <div class="success"><?php echo temizle($mesaj); ?></div>
                    <?php endif; ?>

                    <form method="post" action="">
                        <div class="form-grid">
                            <div class="field full">
                                <label for="baslik">Başlık</label>
                                <input type="text" id="baslik" name="baslik" value="<?php echo temizle($row['baslik']); ?>" placeholder="Baslik">
                            </div>

                            <div class="field full">
                                <label for="aciklama">Açıklama</label>
                                <textarea id="aciklama" name="aciklama" placeholder="Aciklama"><?php echo temizle($row['aciklama']); ?></textarea>
                            </div>

                            <div class="field">
                                <label for="tarih">Tarih</label>
                                <input type="date" id="tarih" name="tarih" value="<?php echo temizle($row['tarih']); ?>">
                            </div>

                            <div class="field">
                                <label for="saat">Saat</label>
                                <input type="time" id="saat" name="saat" value="<?php echo temizle(substr((string) $row['saat'], 0, 5)); ?>">
                            </div>

                            <div class="field">
                                <label for="yer">Yer</label>
                                <input type="text" id="yer" name="yer" value="<?php echo temizle($row['yer']); ?>" placeholder="Yer">
                            </div>

                            <div class="field">
                                <label for="kategori">Kategori</label>
                                <input type="text" id="kategori" name="kategori" list="kategori_listesi" value="<?php echo temizle($row['kategori']); ?>" placeholder="Kategori">
                                <datalist id="kategori_listesi">
                                    <?php foreach ($kategoriListesi as $kategori): ?>
                                        <option value="<?php echo temizle($kategori); ?>">
                                    <?php endforeach; ?>
                                </datalist>
                            </div>

                            <div class="field">
                                <label for="kontenjan">Kontenjan</label>
                                <input type="number" id="kontenjan" name="kontenjan" min="1" value="<?php echo (int) $row['kontenjan']; ?>" placeholder="Kontenjan">
                            </div>

                            <div class="field">
                                <label for="durum">Durum</label>
                                <select id="durum" name="durum">
                                    <option value="aktif" <?php echo ($row['durum'] ?? '') === 'aktif' ? 'selected' : ''; ?>>Aktif</option>
                                    <option value="pasif" <?php echo ($row['durum'] ?? '') === 'pasif' ? 'selected' : ''; ?>>Pasif</option>
                                    <option value="tamamlandi" <?php echo ($row['durum'] ?? '') === 'tamamlandi' ? 'selected' : ''; ?>>Tamamlandi</option>
                                </select>
                                <p class="field-note">Durum değişikliği öğrenci panelindeki görünürlüğü ve etkinlik takibini doğrudan etkiler.</p>
                            </div>
                        </div>

                        <div class="form-actions">
                            <button class="form-button" type="submit">Güncelle</button>
                            <a class="back-link" href="events.php">Vazgeç</a>
                        </div>
                    </form>
                </section>

                <aside class="side-panel">
                    <h3>Hızlı Bilgiler</h3>

                    <div class="mini-info">
                        <article>
                            <span>Seçili Etkinlik</span>
                            <strong><?php echo temizle($row['baslik']); ?></strong>
                            <p>şu anda bu etkinliğin öğrenci tarafında görünen temel alanlarını düzenliyorsun.</p>
                        </article>

                        <article>
                            <span>Kategori</span>
                            <strong><?php echo temizle($row['kategori']); ?></strong>
                            <p>Kategori bilgisi öğrenci panelindeki ilgi alanları ve önerilen etkinlik listelerine yansır.</p>
                        </article>

                        <article>
                            <span>Tarih ve Saat</span>
                            <strong><?php echo temizle($row['tarih']); ?> / <?php echo temizle(substr((string) $row['saat'], 0, 5)); ?></strong>
                            <p>Tarih ve saat değişikligi listelerdeki sıralamayı ve öğrenci bilgilendirmesini doğrudan etkiler.</p>
                        </article>

                        <article>
                            <span>Durum Kontrolu</span>
                            <strong><?php echo temizle(durumEtiketi($row['durum'])); ?></strong>
                            <p>`aktif`, `pasif` ve `tamamlandı` seçimleri etkinliğin görünürlük durumunu belirler.</p>
                        </article>
                    </div>
                </aside>
            </section>
        </main>
    </div>
</body>
</html>
