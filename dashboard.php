<?php
session_start();

if (!isset($_SESSION['yonetici_id'])) {
    header("Location: yonetici_login.php");
    exit();
}

$yoneticiId = (int) ($_SESSION['yonetici_id'] ?? 0);

if ($yoneticiId <= 0) {
    die("Geçersiz yönetici oturumu");
}

$conn = new mysqli("sql212.infinityfree.com", "if0_41735815", "aktifkampus1234", "if0_41735815_aktif_kampus");
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    die("Veritabani baglanti hatasi");
}

function temizle($deger)
{
    return htmlspecialchars((string) $deger, ENT_QUOTES, 'UTF-8');
}

function durumEtiketi($durum)
{
    switch ((string) $durum) {
        case "aktif":
            return "Aktif";
        case "pasif":
            return "Pasif";
        case "tamamlandi":
            return "Tamamlandi";
        default:
            return (string) $durum;
    }
}

$yoneticiAdSoyad = trim((string) ($_SESSION['yonetici_ad_soyad'] ?? 'Kulüp Yöneticisi'));
$yoneticiEmail = trim((string) ($_SESSION['yonetici_email'] ?? ''));

$campusEventQuery = $conn->query("SELECT COUNT(*) as total FROM etkinlikler");
$campusEventCount = $campusEventQuery ? (int) $campusEventQuery->fetch_assoc()["total"] : 0;

$stmt = $conn->prepare("SELECT COUNT(*) as total FROM etkinlikler WHERE yonetici_id = ?");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$eventResult = $stmt->get_result();
$eventCount = $eventResult ? (int) $eventResult->fetch_assoc()["total"] : 0;
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) as total FROM etkinlikler WHERE yonetici_id = ? AND durum = 'aktif'");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$activeResult = $stmt->get_result();
$activeCount = $activeResult ? (int) $activeResult->fetch_assoc()["total"] : 0;
$stmt->close();

$stmt = $conn->prepare("
    SELECT COUNT(k.id) as total
    FROM ogrenci_etkinlik_katilimlari k
    INNER JOIN etkinlikler e ON e.id = k.etkinlik_id
    WHERE e.yonetici_id = ?
");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$participantResult = $stmt->get_result();
$participantCount = $participantResult ? (int) $participantResult->fetch_assoc()["total"] : 0;
$stmt->close();
$stmt = $conn->prepare("
    SELECT COUNT(k.id) as total
    FROM ogrenci_etkinlik_katilimlari k
    INNER JOIN etkinlikler e ON e.id = k.etkinlik_id
    WHERE e.yonetici_id = ?
      AND k.katilim_durumu = 'bekliyor'
");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$pendingResult = $stmt->get_result();
$pendingCount = $pendingResult ? (int) $pendingResult->fetch_assoc()["total"] : 0;
$stmt->close();

$stmt = $conn->prepare("
    SELECT COUNT(*) as total
    FROM etkinlikler
    WHERE yonetici_id = ?
      AND durum = 'tamamlandi'
");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$completedResult = $stmt->get_result();
$completedCount = $completedResult ? (int) $completedResult->fetch_assoc()["total"] : 0;
$stmt->close();

$stmt = $conn->prepare("
    SELECT baslik, tarih, saat, yer
    FROM etkinlikler
    WHERE yonetici_id = ?
      AND tarih >= CURDATE()
    ORDER BY tarih ASC, saat ASC
    LIMIT 1
");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$nearestResult = $stmt->get_result();
$nearestEvent = $nearestResult ? $nearestResult->fetch_assoc() : null;
$stmt->close();

$stmt = $conn->prepare("
    SELECT 
        e.baslik,
        e.kontenjan,
        COUNT(k.id) as katilim
    FROM etkinlikler e
    LEFT JOIN ogrenci_etkinlik_katilimlari k
        ON e.id = k.etkinlik_id
        AND k.katilim_durumu IN ('onaylandi', 'katildi')
    WHERE e.yonetici_id = ?
    GROUP BY e.id, e.baslik, e.kontenjan
    ORDER BY 
        CASE WHEN e.kontenjan > 0 THEN COUNT(k.id) / e.kontenjan ELSE 0 END DESC,
        COUNT(k.id) DESC
    LIMIT 1
");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$occupancyResult = $stmt->get_result();
$occupancy = $occupancyResult ? $occupancyResult->fetch_assoc() : null;
$stmt->close();

$occupancyTitle = trim((string) ($occupancy["baslik"] ?? ""));
$occupancyCapacity = (int) ($occupancy["kontenjan"] ?? 0);
$occupancyJoin = (int) ($occupancy["katilim"] ?? 0);
$occupancyRate = $occupancyCapacity > 0 ? min(100, round(($occupancyJoin / $occupancyCapacity) * 100)) : 0;

$recentApplications = [];
$stmt = $conn->prepare("
    SELECT 
        e.baslik,
        k.katilim_durumu
    FROM ogrenci_etkinlik_katilimlari k
    INNER JOIN etkinlikler e ON e.id = k.etkinlik_id
    WHERE e.yonetici_id = ?
    ORDER BY k.id DESC
    LIMIT 4
");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$recentResult = $stmt->get_result();

if ($recentResult) {
    while ($row = $recentResult->fetch_assoc()) {
        $recentApplications[] = $row;
    }
}
$stmt->close();

$stmt = $conn->prepare("
    SELECT 
        e.baslik,
        COUNT(k.id) as katilim
    FROM etkinlikler e
    LEFT JOIN ogrenci_etkinlik_katilimlari k
        ON e.id = k.etkinlik_id
        AND k.katilim_durumu IN ('onaylandi', 'katildi')
    WHERE e.yonetici_id = ?
    GROUP BY e.id, e.baslik, e.tarih
    ORDER BY katilim DESC, e.tarih ASC
    LIMIT 1
");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$popularResult = $stmt->get_result();
$popular = $popularResult ? $popularResult->fetch_assoc() : null;
$stmt->close();

$popularBaslik = trim((string) ($popular["baslik"] ?? ""));
$popularCount = (int) ($popular["katilim"] ?? 0);

$upcomingEvents = [];
$stmt = $conn->prepare("
    SELECT baslik, tarih, saat, yer, durum
    FROM etkinlikler
    WHERE yonetici_id = ?
    ORDER BY tarih ASC, saat ASC
    LIMIT 4
");
$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$upcomingResult = $stmt->get_result();

if ($upcomingResult) {
    while ($row = $upcomingResult->fetch_assoc()) {
        $upcomingEvents[] = $row;
    }
}
$stmt->close();

$stmt = $conn->prepare("
    SELECT 
        SUM(e.kontenjan) as toplam_kontenjan,
        COUNT(k.id) as toplam_katilim
    FROM etkinlikler e
    LEFT JOIN ogrenci_etkinlik_katilimlari k 
        ON e.id = k.etkinlik_id
        AND k.katilim_durumu IN ('onaylandi', 'katildi')
    WHERE e.yonetici_id = ?
");

$stmt->bind_param("i", $yoneticiId);
$stmt->execute();
$result = $stmt->get_result();
$doluluk = $result->fetch_assoc();
$stmt->close();

$toplamKontenjan = (int) ($doluluk["toplam_kontenjan"] ?? 0);
$toplamKatilim = (int) ($doluluk["toplam_katilim"] ?? 0);

$dolulukOrani = 0;
if ($toplamKontenjan > 0) {
    $dolulukOrani = round(($toplamKatilim / $toplamKontenjan) * 100);
}

?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard</title>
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
        .quick-link {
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
        .overview-card,
        .panel,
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

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .hero-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 18px;
            border-radius: 999px;
            font-size: 14px;
            font-weight: 700;
        }

        .hero-btn.primary {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 16px 28px rgba(51, 184, 209, 0.22);
        }

        .hero-btn.secondary {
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
            font-size: 30px;
            line-height: 1;
            font-weight: 700;
        }

        .overview-grid {
            display: grid;
            grid-template-columns: 1.25fr repeat(3, minmax(0, 1fr));
            gap: 14px;
            align-items: stretch;
        }

        .overview-card {
            position: relative;
            padding: 16px 18px;
            overflow: hidden;
        }

        .overview-card.feature-card {
            grid-row: span 2;
            padding: 24px;
            background: linear-gradient(135deg, rgba(51, 184, 209, 0.96), rgba(26, 156, 184, 0.96));
            color: #ffffff;
        }

        .overview-card.feature-card span,
        .overview-card.feature-card p,
        .overview-card.feature-card strong {
            color: #ffffff;
        }

        .overview-card.feature-card strong {
            font-size: 54px;
        }

        .overview-card.mini-card {
            display: grid;
            grid-template-columns: 1fr auto;
            gap: 8px 14px;
            align-items: center;
            min-height: 118px;
        }

        .overview-card.mini-card p {
            grid-column: 1 / -1;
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

        .metric-icon {
            display: grid;
            width: 44px;
            height: 44px;
            place-items: center;
            border-radius: 16px;
            background: #e8f9fd;
            color: #1290a6;
            font-size: 20px;
            font-weight: 700;
        }

        .progress-track {
            grid-column: 1 / -1;
            height: 9px;
            overflow: hidden;
            border-radius: 999px;
            background: #e7f3f6;
        }

        .progress-fill {
            display: block;
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        }

        .dashboard-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.05fr) minmax(340px, 0.95fr);
            gap: 22px;
        }

        .panel,
        .side-panel {
            padding: 28px;
        }

        .panel-title {
            margin: 0 0 8px;
            font-size: 32px;
            line-height: 1.08;
            color: #1e4255;
        }

        .panel-subtitle {
            margin: 0 0 22px;
            color: var(--muted);
            font-size: 15px;
            line-height: 1.75;
        }

        .popular-card {
            padding: 22px;
            border: 1px solid var(--line);
            border-radius: 24px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.97), rgba(245, 252, 253, 0.97));
        }

        .popular-card span {
            display: block;
            margin-bottom: 10px;
            color: #1090a6;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .popular-card strong {
            display: block;
            margin-bottom: 10px;
            color: #17384a;
            font-size: 24px;
            line-height: 1.3;
            font-weight: 600;
        }

        .popular-card p {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .quick-links {
            display: grid;
            gap: 12px;
            margin-top: 18px;
        }

        .quick-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 46px;
            padding: 0 18px;
            border-radius: 18px;
            color: var(--text);
            background: #f7fcfd;
            border: 1px solid var(--line);
            font-size: 14px;
            font-weight: 700;
        }

        .quick-link:hover,
        .logout-btn:hover,
        .hero-btn:hover {
            transform: translateY(-2px);
        }

        .event-list {
            display: grid;
            gap: 14px;
        }

        .event-item {
            display: grid;
            gap: 10px;
            padding: 18px;
            border: 1px solid var(--line);
            border-radius: 22px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(245, 252, 253, 0.98));
        }

        .event-item-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .event-item strong {
            color: #17384a;
            font-size: 18px;
            line-height: 1.4;
            font-weight: 600;
        }

        .event-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .event-chip,
        .status-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .event-chip {
            color: #1b6876;
            background: #e8f9fc;
        }

        .status-chip.aktif {
            color: var(--success);
            background: var(--success-soft);
        }

        .status-chip.pasif {
            color: var(--warn);
            background: var(--warn-soft);
        }

        .status-chip.tamamlandi {
            color: var(--neutral);
            background: var(--neutral-soft);
        }

        .event-place {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.7;
        }

        .empty-state {
            padding: 22px;
            border: 1px dashed var(--line);
            border-radius: 22px;
            color: var(--muted);
            text-align: center;
            background: #fbfeff;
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

            .hero-card,
            .dashboard-grid {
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
            .panel,
            .side-panel {
                padding: 18px;
                border-radius: 24px;
            }

            .hero-card h2,
            .panel-title {
                font-size: 28px;
            }

            .hero-actions {
                flex-direction: column;
            }

            .hero-btn,
            .logout-btn,
            .quick-link {
                width: 100%;
            }

            .hero-media {
                min-height: 300px;
            }

            .hero-stats,
            .overview-grid {
                grid-template-columns: 1fr;
            }

            .overview-card.feature-card {
                grid-row: auto;
            }

            .event-item-head {
                flex-direction: column;
                align-items: flex-start;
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

                <a class="menu-link active" href="dashboard.php">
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
                <h3>Panel İpucu</h3>
                <p>Bu alandan etkinlik sayını, başvuru yoğunluğunu ve hızlı geçiş bağlantılarını tek bakışta takip edebilirsin.</p>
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
                    <span class="eyebrow">Yönetim Merkezi</span>
                    <h2>Kulübünün etkinliklerini ve katılımlarını tek bakışta yönet.</h2>
                    <p>Buradan kendi kulübünün etkinlik sayısını, başvuru yoğunluğunu ve en çok ilgi gören etkinliğini görebilirsin. Kampüs genelindeki toplam etkinlik sayısı da ayrı olarak gösterilir.</p>

                    <div class="hero-actions">
                        <a class="hero-btn primary" href="events.php">Etkinliklerim</a>
                        <a class="hero-btn secondary" href="announcements.php">Duyurular</a>
                    </div>
                </div>

                <div class="hero-media">
                    
                </div>
            </section>

            <section class="overview-grid">
                <article class="overview-card feature-card">
                    <span>Kulüp Özeti</span>
                    <strong><?php echo $eventCount; ?></strong>
                    <p>Kendi kulübünün oluşturduğu toplam etkinlik sayısı. Bu kart ana özet alanı olarak öne çıkar.</p>
                </article>

                <article class="overview-card mini-card">
                    <div>
                        <span>Aktif</span>
                        <strong><?php echo $activeCount; ?></strong>
                    </div>
                    <div class="metric-icon">✓</div>
                    <p>Şu anda yayında olan etkinlikler.</p>
                </article>

                <article class="overview-card mini-card">
                    <div>
                        <span>Başvurular</span>
                        <strong><?php echo $participantCount; ?></strong>
                    </div>
                    <div class="metric-icon">👥</div>
                    <p>Kulübünün etkinliklerine gelen toplam kayıt.</p>
                </article>

                <article class="overview-card mini-card">
                    <div>
                        <span>Bekleyen</span>
                        <strong><?php echo $pendingCount; ?></strong>
                    </div>
                    <div class="metric-icon">!</div>
                    <p>Onay bekleyen başvurular.</p>
                </article>

                <article class="overview-card mini-card">
                    <div>
                        <span>Tamamlanan</span>
                        <strong><?php echo $completedCount; ?></strong>
                    </div>
                    <div class="metric-icon">★</div>
                    <p>Kapanmış veya tamamlanmış etkinlikler.</p>
                </article>

                <article class="overview-card mini-card">
                    <div>
                        <span>Doluluk</span>
                        <strong>%<?php echo $dolulukOrani; ?></strong>
                        <p>
<?php echo $toplamKatilim; ?> / <?php echo $toplamKontenjan; ?> dolu
</p>
                    </div>
                    <div class="metric-icon">%</div>
                    <div class="progress-track"><span class="progress-fill" style="width: <?php echo $occupancyRate; ?>%;"></span></div>
                    <p>Tüm etkinliklerin toplam doluluk oranı.</p>
                </article>

                <article class="overview-card mini-card">
                    <div>
                        <span>Kampüs</span>
                        <strong><?php echo $campusEventCount; ?></strong>
                    </div>
                    <div class="metric-icon">AK</div>
                    <p>Tüm kulüplerin toplam etkinlik sayısı.</p>
                </article>
            </section>

            <section class="dashboard-grid">
                <section class="panel">
                    <span class="eyebrow soft">Öne Çıkan</span>
                    <h2 class="panel-title">En Popüler Etkinlik</h2>
                    <p class="panel-subtitle">Kendi kulübünde en fazla onaylı veya katıldı durumuna ulaşan etkinliği burada görebilirsin.</p>

                    <div class="popular-card">
                        <span>Öne Çıkan Etkinlik</span>
                        <strong><?php echo $popularBaslik !== '' ? temizle($popularBaslik) : "Henüz veri yok"; ?></strong>
                        <p><?php echo $popularBaslik !== '' ? $popularCount . " kişi ile kulübünün en çok ilgi gören etkinliği." : "Henüz katılım verisi oluşmadı."; ?></p>
                    </div>

                    <div class="popular-card" style="margin-top:14px;">
                        <span>En Yakın Etkinlik</span>
                        <strong><?php echo $nearestEvent ? temizle($nearestEvent["baslik"]) : "Yaklaşan etkinlik yok"; ?></strong>
                        <p>
                            <?php if ($nearestEvent): ?>
                                <?php echo temizle(date("d.m.Y", strtotime($nearestEvent["tarih"]))); ?> -
                                <?php echo temizle(substr((string) $nearestEvent["saat"], 0, 5)); ?> -
                                <?php echo temizle($nearestEvent["yer"]); ?>
                            <?php else: ?>
                                Henüz ileri tarihli etkinlik eklenmedi.
                            <?php endif; ?>
                        </p>
                    </div>

                    <div class="popular-card" style="margin-top:14px;">
                        <span>Son Başvurular</span>
                        <?php if (!empty($recentApplications)): ?>
                            <?php foreach ($recentApplications as $application): ?>
                                <p style="margin-bottom:8px;">
                                    <b><?php echo temizle($application["baslik"]); ?></b> —
                                    <?php echo temizle(durumEtiketi($application["katilim_durumu"])); ?>
                                </p>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <p>Henüz başvuru kaydı yok.</p>
                        <?php endif; ?>
                    </div>

                    <div class="quick-links">
                        <a class="quick-link" href="event_ekle.php">+ Yeni Etkinlik Oluştur</a>
                        <a class="quick-link" href="events.php">Tüm Etkinlikleri Yönet</a>
                        <a class="quick-link" href="announcements.php">Duyurulara Git</a>
                    </div>
                </section>

                <aside class="side-panel">
                    <span class="eyebrow soft">Takvim Akışı</span>
                    <h2 class="panel-title">Yaklaşan Etkinlikler</h2>
                    <p class="panel-subtitle">Kendi kulübünün sıradaki etkinliklerini tarih, saat ve durum bilgileriyle hızlıca inceleyebilirsin.</p>

                    <div class="event-list">
                        <?php if (!empty($upcomingEvents)): ?>
                            <?php foreach ($upcomingEvents as $event): ?>
                                <?php $durumClass = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $event["durum"]); ?>
                                <article class="event-item">
                                    <div class="event-item-head">
                                        <strong><?php echo temizle($event["baslik"]); ?></strong>
                                        <span class="status-chip <?php echo $durumClass; ?>"><?php echo temizle(durumEtiketi($event["durum"])); ?></span>
                                    </div>

                                    <div class="event-meta">
                                        <span class="event-chip"><?php echo temizle(date("d.m.Y", strtotime($event["tarih"]))); ?></span>
                                        <span class="event-chip"><?php echo temizle(substr((string) $event["saat"], 0, 5)); ?></span>
                                    </div>

                                    <div class="event-place"><?php echo temizle($event["yer"]); ?></div>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">Henüz listelenecek etkinlik yok.</div>
                        <?php endif; ?>
                    </div>
                </aside>
            </section>
        </main>
    </div>
</body>
</html>
