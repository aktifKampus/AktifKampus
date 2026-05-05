<?php
session_start();

if (!isset($_SESSION['yonetici_id'])) {
    header('Location: yonetici_login.php');
    exit();
}

$yoneticiId = (int) ($_SESSION['yonetici_id'] ?? 0);

if ($yoneticiId <= 0) {
    die('Geçersiz yönetici oturumu');
}

$conn = new mysqli('sql212.infinityfree.com', 'if0_41735815', 'aktifkampus1234', 'if0_41735815_aktif_kampus');
$conn->set_charset('utf8mb4');

if ($conn->connect_error) {
    die('Veritabanı hatası');
}

function temizle($deger)
{
    return htmlspecialchars((string) $deger, ENT_QUOTES, 'UTF-8');
}

function durumSinifi($durum)
{
    switch ((string) $durum) {
        case 'beklemede':
            return 'pending';
        case 'onaylandi':
        case 'katildi':
            return 'approved';
        case 'reddedildi':
            return 'rejected';
        default:
            return 'neutral';
    }
}

function durumEtiketi($durum)
{
    switch ((string) $durum) {
        case 'beklemede':
            return 'Beklemede';
        case 'onaylandi':
            return 'Onaylandı';
        case 'katildi':
            return 'Katıldı';
        case 'reddedildi':
            return 'Reddedildi';
        default:
            return 'Bilinmiyor';
    }
}

const ETKINLIK_KATILIM_PUANI = 10;

if (!isset($_GET['event_id'])) {
    die('event_id yok');
}

$event_id = (int) ($_GET['event_id'] ?? 0);

if ($event_id <= 0) {
    die('Geçersiz etkinlik');
}

$hata = '';
$mesaj = '';
$yoneticiAdSoyad = trim((string) ($_SESSION['yonetici_ad_soyad'] ?? $_SESSION['yonetici_adsoyad'] ?? 'Kulüp Yöneticisi'));
$yoneticiEmail = trim((string) ($_SESSION['yonetici_email'] ?? ''));

$eventStmt = $conn->prepare('SELECT id, baslik, kontenjan FROM etkinlikler WHERE id = ? AND yonetici_id = ? LIMIT 1');
$eventStmt->bind_param('ii', $event_id, $yoneticiId);
$eventStmt->execute();
$event = $eventStmt->get_result()->fetch_assoc();

if (!$event) {
    die('Bu etkinliğe erişim yetkin yok veya etkinlik bulunamadı');
}

$countStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM ogrenci_etkinlik_katilimlari
    WHERE etkinlik_id = ? AND katilim_durumu IN ('onaylandi', 'katildi')
");
$countStmt->bind_param('i', $event_id);
$countStmt->execute();
$count = (int) $countStmt->get_result()->fetch_assoc()['total'];

if (isset($_GET['onayla'])) {
    $id = (int) ($_GET['onayla'] ?? 0);

    if ($count >= (int) $event['kontenjan']) {
        $hata = 'Kontenjan dolu. Yeni katılımcı onaylanamaz.';
    } else {
        $stmt = $conn->prepare("
            UPDATE ogrenci_etkinlik_katilimlari
            SET katilim_durumu = 'onaylandi'
            WHERE id = ? AND etkinlik_id = ?
        ");
        $stmt->bind_param('ii', $id, $event_id);
        $stmt->execute();

        header('Location: participants.php?event_id=' . $event_id);
        exit();
    }
}

if (isset($_GET['reddet'])) {
    $id = (int) ($_GET['reddet'] ?? 0);

    $stmt = $conn->prepare("
        UPDATE ogrenci_etkinlik_katilimlari
        SET katilim_durumu = 'reddedildi'
        WHERE id = ? AND etkinlik_id = ?
    ");
    $stmt->bind_param('ii', $id, $event_id);
    $stmt->execute();

    header('Location: participants.php?event_id=' . $event_id);
    exit();
}

if (isset($_GET['katildi'])) {
    $id = (int) ($_GET['katildi'] ?? 0);

    $stmt = $conn->prepare("
        UPDATE ogrenci_etkinlik_katilimlari
        SET katilim_durumu = 'katildi',
            puan = ?
        WHERE id = ? AND etkinlik_id = ? AND katilim_durumu = 'onaylandi'
    ");
    $katilimPuani = ETKINLIK_KATILIM_PUANI;
    $stmt->bind_param('iii', $katilimPuani, $id, $event_id);
    $stmt->execute();

    header('Location: participants.php?event_id=' . $event_id);
    exit();
}

if (isset($_GET['sil'])) {
    $id = (int) ($_GET['sil'] ?? 0);

    $stmt = $conn->prepare("
        DELETE FROM ogrenci_etkinlik_katilimlari
        WHERE id = ? AND etkinlik_id = ?
    ");
    $stmt->bind_param('ii', $id, $event_id);
    $stmt->execute();

    header('Location: participants.php?event_id=' . $event_id);
    exit();
}

$countStmt = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM ogrenci_etkinlik_katilimlari
    WHERE etkinlik_id = ? AND katilim_durumu IN ('onaylandi', 'katildi')
");
$countStmt->bind_param('i', $event_id);
$countStmt->execute();
$count = (int) $countStmt->get_result()->fetch_assoc()['total'];

$listStmt = $conn->prepare("
    SELECT
        k.id,
        k.katilim_durumu,
        k.puan,
        o.ad_soyad,
        o.ogrenci_no,
        o.bolum
    FROM ogrenci_etkinlik_katilimlari k
    INNER JOIN ogrenciler o ON o.id = k.ogrenci_id
    WHERE k.etkinlik_id = ?
    ORDER BY k.created_at DESC
");
$listStmt->bind_param('i', $event_id);
$listStmt->execute();
$result = $listStmt->get_result();

$participants = [];
$beklemedeSayisi = 0;
$onayliSayisi = 0;
$katildiSayisi = 0;
$reddedildiSayisi = 0;

while ($row = $result->fetch_assoc()) {
    $participants[] = $row;

    if ($row['katilim_durumu'] === 'beklemede') {
        $beklemedeSayisi++;
    } elseif ($row['katilim_durumu'] === 'onaylandi') {
        $onayliSayisi++;
    } elseif ($row['katilim_durumu'] === 'katildi') {
        $katildiSayisi++;
    } elseif ($row['katilim_durumu'] === 'reddedildi') {
        $reddedildiSayisi++;
    }
}

$toplamBasvuru = count($participants);
$kontenjan = (int) $event['kontenjan'];
$kontenjanDoldu = $count >= $kontenjan;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Başvurular</title>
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
            --success: #11a36f;
            --success-soft: #ddfff3;
            --warn: #b88914;
            --warn-soft: #fff4d8;
            --neutral: #6e8090;
            --neutral-soft: #ecf3f8;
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
        .table-link,
        .action-link {
            text-decoration: none;
            transition: transform 0.18s ease, box-shadow 0.18s ease, background 0.18s ease, opacity 0.18s ease;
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
        .overview-card,
        .panel {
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
        .footer-links,
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .hero-btn,
        .table-link,
        .action-link {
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
        .action-link.approve {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 16px 28px rgba(51, 184, 209, 0.22);
        }

        .hero-btn.secondary,
        .table-link {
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
                url("https://img.freepik.com/premium-photo/modern-desk-setup-spacious-office_1009902-110877.jpg") center / cover no-repeat;
        }

        .hero-media::after {
            content: "";
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.08), rgba(25, 171, 193, 0.16));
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

        .overview-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
        }

        .overview-card {
            padding: 18px;
        }

        .overview-card span {
            display: block;
            margin-bottom: 8px;
            color: #6e8795;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .overview-card strong {
            display: block;
            margin-bottom: 6px;
            color: #1f4659;
            font-size: 30px;
            line-height: 1;
        }

        .overview-card p {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.55;
        }

        .panel {
            padding: 28px;
        }

        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 18px;
        }

        .section-heading h3 {
            margin: 0 0 6px;
            font-size: 32px;
            font-weight: 600;
            color: #1e4255;
        }

        .section-heading p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .alert,
        .success {
            margin-bottom: 18px;
            padding: 14px 16px;
            border-radius: 18px;
            font-size: 14px;
            line-height: 1.6;
        }

        .alert {
            border: 1px solid #ffd3d7;
            color: #9e3344;
            background: #fff4f6;
        }

        .success {
            border: 1px solid #cdeee3;
            color: var(--success);
            background: #effcf7;
        }

        .table-wrap {
            overflow-x: auto;
            border: 1px solid var(--line);
            border-radius: 24px;
            background: #ffffff;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 880px;
        }

        thead th {
            padding: 16px 18px;
            color: #228fa3;
            background: #f0fbfd;
            font-size: 13px;
            font-weight: 700;
            text-align: left;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        tbody td {
            padding: 18px;
            border-top: 1px solid #edf5f7;
            font-size: 14px;
            vertical-align: top;
        }

        tbody tr:hover {
            background: #fbfeff;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .status-badge.pending {
            color: #7c6208;
            background: #fff5d6;
        }

        .status-badge.approved {
            color: #1d7a60;
            background: #e8fbf4;
        }

        .status-badge.rejected {
            color: #a13f4d;
            background: #fff0f3;
        }

        .status-badge.neutral {
            color: #61727a;
            background: #eff6f8;
        }

        .action-link {
            min-height: 36px;
            padding: 0 14px;
            font-size: 13px;
        }

        .action-link.complete {
            color: #ffffff;
            background: linear-gradient(135deg, #68c98a, #3faa68);
            box-shadow: 0 10px 18px rgba(63, 170, 104, 0.22);
        }

        .action-link.reject {
            color: #8b5f00;
            background: #fff3d0;
        }

        .action-link.delete {
            color: #ffffff;
            background: linear-gradient(135deg, #ff9198, var(--danger));
            box-shadow: 0 10px 20px rgba(239, 110, 118, 0.18);
        }

        .action-link.warn {
            color: #8b5f00;
            background: #fff3d0;
        }

        .action-link.is-static,
        .action-link.is-static:hover {
            cursor: default;
            transform: none;
            opacity: 0.9;
        }

        .empty-state {
            padding: 22px;
            border: 1px dashed var(--line);
            border-radius: 24px;
            color: var(--muted);
            background: #fbfeff;
            text-align: center;
        }

        @media (max-width: 1300px) {
            .overview-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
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

            .hero-card {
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
            .overview-card,
            .panel {
                padding: 18px;
                border-radius: 24px;
            }

            .hero-card h2,
            .section-heading h3 {
                font-size: 28px;
            }

            .hero-actions,
            .footer-links {
                flex-direction: column;
            }

            .hero-btn,
            .table-link,
            .logout-btn {
                width: 100%;
            }

            .hero-media {
                min-height: 300px;
            }

            .hero-stats,
            .overview-grid {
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
                    <h1>Aktif Kampüs</h1>
                    <p>YÖNETİCİ ALANI</p>
                </div>
            </div>

            <div class="session-card">
                <span>Aktif Oturum</span>
                <strong><?php echo temizle($yoneticiAdSoyad); ?></strong>
                <small><?php echo temizle($yoneticiEmail !== '' ? $yoneticiEmail : 'Kulüp etkinliklerini buradan yönetebilirsin.'); ?></small>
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

                <a class="menu-link active" href="participants.php?event_id=<?php echo $event_id; ?>">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                    </span>
                    <span>Başvurular</span>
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
                <h3>Başvuru İpucu</h3>
                <p>Bu alandan öğrenci başvurularını onaylayabilir, reddedebilir ve etkinlik kontenjanını dengeli şekilde yönetebilirsin.</p>
            </div>

            <a class="logout-btn" href="yonetici_logout.php">
                <span class="nav-icon">
                    <svg viewBox="0 0 24 24">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <polyline points="16 17 21 12 16 7"></polyline>
                        <line x1="21" y1="12" x2="9" y2="12"></line>
                    </svg>
                </span>
                <span>Çıkış Yap</span>
            </a>
        </aside>

        <main class="content">
            <section class="hero-card">
                <div class="hero-copy">
                    <span class="eyebrow">Başvuru Yönetimi</span>
                    <h2>Etkinliğe gelen tüm başvuruları tek bakışta incele ve yönet.</h2>
                    <p>Bu ekranda öğrenci başvurularını onaylayabilir, reddedebilir veya sistemden kaldırabilirsin. Kontenjan dolduğunda yeni onaylara otomatik sınır koyulur ve etkinlik kapasitesi korunur.</p>

                    <div class="hero-actions">
                        <a class="hero-btn secondary" href="edit_event.php?id=<?php echo $event_id; ?>">Etkinliği Düzenle</a>
                    </div>
                </div>

                <div class="hero-media">
                    <div class="hero-stats">
                        <article class="hero-stat">
                            <span>Etkinlik</span>
                            <strong><?php echo temizle($event['baslik']); ?></strong>
                        </article>

                        <article class="hero-stat">
                            <span>Doluluk</span>
                            <strong><?php echo $count; ?> / <?php echo $kontenjan; ?></strong>
                        </article>
                    </div>
                </div>
            </section>

            <section class="overview-grid">
                <article class="overview-card">
                    <span>Toplam Başvuru</span>
                    <strong><?php echo $toplamBasvuru; ?></strong>
                    <p>Bu etkinlik için sisteme düşen toplam başvuru sayısı.</p>
                </article>

                <article class="overview-card">
                    <span>Beklemede</span>
                    <strong><?php echo $beklemedeSayisi; ?></strong>
                    <p>Henüz işlem bekleyen öğrenci başvuruları.</p>
                </article>

                <article class="overview-card">
                    <span>Onaylı / Katıldı</span>
                    <strong><?php echo $count; ?></strong>
                    <p>Kontenjana dahil edilen toplam öğrenci sayısı.</p>
                </article>

                <article class="overview-card">
                    <span>Reddedilen</span>
                    <strong><?php echo $reddedildiSayisi; ?></strong>
                    <p>Olumsuz sonuçlanan başvuru kayıtları.</p>
                </article>
            </section>

            <section class="panel">
                <div class="section-heading">
                    <div>
                        <span class="eyebrow soft">Katılımcı Tablosu</span>
                        <h3>Başvuru Listesi</h3>
                        <p>Onay, ret, katıldı ve silme işlemlerini bu tablodan hızlıca yönetebilirsin.</p>
                    </div>
                </div>

                <?php if ($hata !== ''): ?>
                    <div class="alert"><?php echo temizle($hata); ?></div>
                <?php endif; ?>

                <?php if ($mesaj !== ''): ?>
                    <div class="success"><?php echo temizle($mesaj); ?></div>
                <?php endif; ?>

                <?php if (!empty($participants)): ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Ad Soyad</th>
                                    <th>Öğrenci No</th>
                                    <th>Bölüm</th>
                                    <th>Durum</th>
                                    <th>Puan</th>
                                    <th>İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($participants as $row): ?>
                                    <tr>
                                        <td><?php echo temizle($row['ad_soyad']); ?></td>
                                        <td><?php echo temizle($row['ogrenci_no']); ?></td>
                                        <td><?php echo temizle($row['bolum']); ?></td>
                                        <td>
                                            <span class="status-badge <?php echo temizle(durumSinifi($row['katilim_durumu'])); ?>">
                                                <?php echo temizle(durumEtiketi($row['katilim_durumu'])); ?>
                                            </span>
                                        </td>
                                        <td><?php echo (int) $row['puan']; ?></td>
                                        <td>
                                            <div class="actions">
                                                <?php if ($row['katilim_durumu'] === 'beklemede'): ?>
                                                    <?php if (!$kontenjanDoldu): ?>
                                                        <a class="action-link approve" href="participants.php?event_id=<?php echo $event_id; ?>&onayla=<?php echo (int) $row['id']; ?>">Onayla</a>
                                                    <?php else: ?>
                                                        <span class="action-link warn is-static">Kontenjan Dolu</span>
                                                    <?php endif; ?>
                                                    <a class="action-link reject" href="participants.php?event_id=<?php echo $event_id; ?>&reddet=<?php echo (int) $row['id']; ?>">Reddet</a>
                                                <?php elseif ($row['katilim_durumu'] === 'onaylandi'): ?>
                                                    <a class="action-link complete" href="participants.php?event_id=<?php echo $event_id; ?>&katildi=<?php echo (int) $row['id']; ?>">Katıldı</a>
                                                    <a class="action-link reject" href="participants.php?event_id=<?php echo $event_id; ?>&reddet=<?php echo (int) $row['id']; ?>">Reddet</a>
                                                <?php elseif ($row['katilim_durumu'] === 'katildi'): ?>
                                                    <span class="action-link complete is-static">Katıldı</span>
                                                <?php elseif ($row['katilim_durumu'] === 'reddedildi'): ?>
                                                    <span class="action-link reject is-static">Reddedildi</span>
                                                <?php endif; ?>

                                                <a class="action-link delete" href="participants.php?event_id=<?php echo $event_id; ?>&sil=<?php echo (int) $row['id']; ?>" onclick="return confirm('Silmek istediğine emin misin?')">Sil</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state">Bu etkinlik için henüz kayıtlı bir başvuru bulunmuyor.</div>
                <?php endif; ?>

                <div class="footer-links" style="margin-top: 20px;">
                    <a class="table-link" href="events.php">Etkinliklere Dön</a>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
