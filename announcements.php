<?php
session_start();

if (!isset($_SESSION['yonetici_id'])) {
    header("Location: yonetici_login.php");
    exit();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function temizle($deger)
{
    return htmlspecialchars((string) $deger, ENT_QUOTES, 'UTF-8');
}

function tarihFormatla($deger, $format = "d.m.Y H:i")
{
    if (!$deger) {
        return "-";
    }

    $zaman = strtotime((string) $deger);

    if ($zaman === false) {
        return (string) $deger;
    }

    return date($format, $zaman);
}

function saatFormatla($deger)
{
    return substr((string) $deger, 0, 5);
}

function durumYazisi($durum)
{
    if ($durum === 'aktif') {
        return 'Aktif';
    }

    if ($durum === 'pasif') {
        return 'Pasif';
    }

    if ($durum === 'tamamlandi') {
        return 'Tamamlandi';
    }

    return 'Bilinmiyor';
}

function tabloKolonuVar(mysqli $conn, $tablo, $kolon)
{
    $tablo = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $tablo);
    $kolon = $conn->real_escape_string((string) $kolon);

    if ($tablo === '') {
        return false;
    }

    try {
        $result = $conn->query("SHOW COLUMNS FROM `{$tablo}` LIKE '{$kolon}'");
        return $result && $result->num_rows > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function announcementsTablosunuHazirla(mysqli $conn)
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS announcements (
            id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            content TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            club_id INT(11) DEFAULT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    if (!tabloKolonuVar($conn, 'announcements', 'event_id')) {
        try {
            $conn->query("ALTER TABLE announcements ADD COLUMN event_id INT(10) UNSIGNED NULL DEFAULT NULL AFTER club_id");
        } catch (Throwable $e) {
        }
    }

    try {
        $conn->query("ALTER TABLE announcements ADD INDEX idx_announcements_event_id (event_id)");
    } catch (Throwable $e) {
    }

    return tabloKolonuVar($conn, 'announcements', 'event_id');
}

function varsayilanClubId(mysqli $conn)
{
    try {
        $result = $conn->query("SELECT id FROM kuluplar ORDER BY id ASC LIMIT 1");

        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            return (int) $row['id'];
        }
    } catch (Throwable $e) {
    }

    return 1;
}

$error = '';
$success = '';
$schemaWarning = '';
$form = [
    'title' => '',
    'content' => '',
    'event_id' => '',
];

try {
    $conn = new mysqli("sql212.infinityfree.com", "if0_41735815", "aktifkampus1234", "if0_41735815_aktif_kampus");
    $conn->set_charset("utf8mb4");
} catch (Throwable $e) {
    die("Bağlantı hatası: " . $e->getMessage());
}

$eventIdColumnReady = announcementsTablosunuHazirla($conn);

if (!$eventIdColumnReady) {
    $schemaWarning = "event_id alanı otomatik oluşturulamadı. Hosting panelinden announcements tablosuna event_id sütunu eklemen gerekebilir.";
}

$yoneticiAdSoyad = trim((string) ($_SESSION['yonetici_ad_soyad'] ?? 'Kulüp Yöneticisi'));
$yoneticiEmail = trim((string) ($_SESSION['yonetici_email'] ?? ''));

if (($_GET['durum'] ?? '') === 'kaydedildi') {
    $success = 'Duyuru başarıyla paylaşıldı.';
}

$events = [];

try {
    $eventResult = $conn->query("
        SELECT id, baslik, kulup_adi, tarih, saat, durum
        FROM etkinlikler
        ORDER BY
            CASE
                WHEN durum = 'aktif' THEN 0
                WHEN durum = 'pasif' THEN 1
                ELSE 2
            END,
            tarih ASC,
            saat ASC,
            id DESC
    ");

    while ($row = $eventResult->fetch_assoc()) {
        $events[] = $row;
    }
} catch (Throwable $e) {
    $error = "Etkinlikler okunamadı: " . $e->getMessage();
}

$hasEvents = count($events) > 0;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $form['title'] = trim($_POST["title"] ?? "");
    $form['content'] = trim($_POST["content"] ?? "");
    $form['event_id'] = trim($_POST["event_id"] ?? "");

    $selectedEventId = ctype_digit($form['event_id']) ? (int) $form['event_id'] : 0;

    if ($form['title'] === '' || $form['content'] === '') {
        $error = "Başlık ve içerik boş bırakılamaz.";
    } elseif (!$hasEvents) {
        $error = "Önce bir etkinlik eklemelisin.";
    } elseif ($selectedEventId <= 0) {
        $error = "Lütfen bir etkinlik seç.";
    } elseif (!$eventIdColumnReady) {
        $error = "Veritabanındaki event_id alanı hazır olmadığı için duyuru kaydedilemedi.";
    } else {
        try {
            $eventCheck = $conn->prepare("SELECT id FROM etkinlikler WHERE id = ? LIMIT 1");
            $eventCheck->bind_param("i", $selectedEventId);
            $eventCheck->execute();
            $eventResult = $eventCheck->get_result();

            if ($eventResult->num_rows === 0) {
                $error = "Seçilen etkinlik bulunamadı.";
            } else {
               $stmt = $conn->prepare("
    INSERT INTO announcements (title, content, created_at, event_id)
    VALUES (?, ?, NOW(), ?)
");
$stmt->bind_param("ssi", $form['title'], $form['content'], $selectedEventId);
$stmt->execute();


                header("Location: announcements.php?durum=kaydedildi");
                exit();
            }
        } catch (Throwable $e) {
            $error = "Duyuru eklenemedi: " . $e->getMessage();
        }
    }
}

$announcements = [];

try {
    if ($eventIdColumnReady) {
        $announcementResult = $conn->query("
            SELECT
                a.id,
                a.title,
                a.content,
                a.created_at,
                a.club_id,
                a.event_id,
                e.baslik AS event_title,
                e.kulup_adi AS event_club,
                e.tarih AS event_date,
                e.saat AS event_time,
                e.durum AS event_status
            FROM announcements a
            LEFT JOIN etkinlikler e ON e.id = a.event_id
            ORDER BY a.id DESC
        ");
    } else {
        $announcementResult = $conn->query("
            SELECT
                id,
                title,
                content,
                created_at,
                club_id,
                NULL AS event_id,
                NULL AS event_title,
                NULL AS event_club,
                NULL AS event_date,
                NULL AS event_time,
                NULL AS event_status
            FROM announcements
            ORDER BY id DESC
        ");
    }

    while ($row = $announcementResult->fetch_assoc()) {
        $announcements[] = $row;
    }
} catch (Throwable $e) {
    if ($error === '') {
        $error = "Duyurular okunamadı: " . $e->getMessage();
    }
}

$totalAnnouncements = count($announcements);
$latestDate = $totalAnnouncements > 0 ? $announcements[0]["created_at"] : null;

$eventCount = 0;
$activeEventCount = 0;

try {
    $eventCountQuery = $conn->query("SELECT COUNT(*) AS total FROM etkinlikler");
    if ($eventCountQuery) {
        $eventCount = (int) $eventCountQuery->fetch_assoc()["total"];
    }

    $activeEventQuery = $conn->query("SELECT COUNT(*) AS total FROM etkinlikler WHERE durum = 'aktif'");
    if ($activeEventQuery) {
        $activeEventCount = (int) $activeEventQuery->fetch_assoc()["total"];
    }
} catch (Throwable $e) {
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Duyurular</title>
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
            --success: #198754;
            --warning: #9a6700;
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

        .form-button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
            box-shadow: none;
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
            font-size: 24px;
            line-height: 1.2;
            font-weight: 700;
        }

        .overview-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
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

        .layout {
            display: grid;
            grid-template-columns: minmax(0, 0.92fr) minmax(0, 1.08fr);
            gap: 22px;
        }

        .panel {
            padding: 28px;
        }

        .panel-title {
            margin: 0 0 8px;
            font-size: 32px;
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
        .success-box,
        .warning-box {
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

        .success-box {
            border: 1px solid #bde7cd;
            color: var(--success);
            background: #eefaf2;
        }

        .warning-box {
            border: 1px solid #f2d49a;
            color: var(--warning);
            background: #fff8e9;
        }

        .field {
            display: grid;
            gap: 8px;
            margin-bottom: 16px;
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
            min-height: 180px;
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

        .helper-text {
            margin-top: 2px;
            color: var(--muted);
            font-size: 12px;
            line-height: 1.6;
        }

        .announcement-list {
            display: grid;
            gap: 16px;
        }

        .announcement-card {
            position: relative;
            overflow: hidden;
            padding: 22px;
            border: 1px solid var(--line);
            border-radius: 24px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(244, 252, 253, 0.98));
            box-shadow: 0 12px 28px rgba(30, 105, 122, 0.08);
        }

        .announcement-card::before {
            content: "";
            position: absolute;
            top: -40px;
            right: -30px;
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(57, 199, 220, 0.18), transparent 70%);
        }

        .announcement-card h3 {
            position: relative;
            margin: 0 0 10px;
            color: #17384a;
            font-size: 22px;
            line-height: 1.3;
            font-weight: 600;
        }

        .announcement-card p {
            position: relative;
            margin: 0 0 16px;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.8;
            white-space: pre-line;
        }

        .announcement-badges {
            position: relative;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .announcement-meta {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            color: #1b6876;
            background: #e8f9fc;
            font-size: 12px;
            font-weight: 700;
        }

        .announcement-meta.secondary {
            color: #5d7280;
            background: #f2f7f9;
        }

        .empty-state {
            padding: 28px;
            border: 1px dashed var(--line);
            border-radius: 22px;
            background: #fbfeff;
            color: var(--muted);
            text-align: center;
        }

        @media (max-width: 1300px) {
            .overview-grid {
                grid-template-columns: 1fr;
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
            .layout {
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

                <a class="menu-link active" href="announcements.php">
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
                <h3>Duyuru İpucu</h3>
                <p>Artık duyuruyu eklerken hangi etkinlik için olduğunu da seçebilirsin.</p>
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
                    <span class="eyebrow">Duyuru Yönetimi</span>
                    <h2>Kulübünün duyurularını seçili etkinliğe bağlayarak paylaş.</h2>
                    <p>Duyuru paylaşma hatası düzeltildi. Artık duyuru eklerken hangi etkinlik için olduğunu seçebileceğin bir kutucuk da var.</p>

                    <div class="hero-actions">
                        <a class="hero-btn primary" href="#duyuru-formu">+ Yeni Duyuru</a>
                    </div>
                </div>

                <div class="hero-media">
                    <div class="hero-stats">
                        <article class="hero-stat">
                            <span>Toplam Duyuru</span>
                            <strong><?php echo $totalAnnouncements; ?></strong>
                        </article>

                        <article class="hero-stat">
                            <span>Son Paylaşım</span>
                            <strong><?php echo $latestDate ? temizle(tarihFormatla($latestDate, "d.m.Y")) : "Henüz yok"; ?></strong>
                        </article>
                    </div>
                </div>
            </section>

            <section class="overview-grid">
                <article class="overview-card">
                    <span>Toplam Duyuru</span>
                    <strong><?php echo $totalAnnouncements; ?></strong>
                    <p>Sistemde kayıtlı duyuruların toplam sayısı.</p>
                </article>

                <article class="overview-card">
                    <span>Aktif Etkinlik</span>
                    <strong><?php echo $activeEventCount; ?></strong>
                    <p>Şu an açık olan etkinlikler.</p>
                </article>

                <article class="overview-card">
                    <span>Toplam Etkinlik</span>
                    <strong><?php echo $eventCount; ?></strong>
                    <p>Duyuru bağlayabileceğin tüm etkinikler.</p>
                </article>
            </section>

            <section class="layout">
                <section class="panel" id="duyuru-formu">
                    <span class="eyebrow soft">Yeni Paylaşım</span>
                    <h2 class="panel-title">Duyuru Ekle</h2>
                    <p class="panel-subtitle">Başlık, içerik ve etkinlik seçimini yaparak yeni duyuru paylaş.</p>

                    <?php if ($success !== ''): ?>
                        <div class="success-box"><?php echo temizle($success); ?></div>
                    <?php endif; ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert"><?php echo temizle($error); ?></div>
                    <?php endif; ?>

                    <?php if ($schemaWarning !== ''): ?>
                        <div class="warning-box"><?php echo temizle($schemaWarning); ?></div>
                    <?php endif; ?>

                    <form method="POST" action="announcements.php">
                        <div class="field">
                            <label for="title">Başlık</label>
                            <input type="text" id="title" name="title" placeholder="Başlık" value="<?php echo temizle($form['title']); ?>">
                        </div>

                        <div class="field">
                            <label for="event_id">Hangi etkinlik için?</label>
                            <select id="event_id" name="event_id">
                                <option value="">Etkinlik seç</option>
                                <?php foreach ($events as $event): ?>
                                    <option value="<?php echo (int) $event['id']; ?>" <?php echo $form['event_id'] === (string) $event['id'] ? 'selected' : ''; ?>>
                                        <?php echo temizle($event['baslik'] . ' - ' . $event['kulup_adi'] . ' (' . tarihFormatla($event['tarih'], 'd.m.Y') . ' ' . saatFormatla($event['saat']) . ')'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="helper-text">
                                <?php if ($hasEvents): ?>
                                    Duyurunun bağlı olacağı etkinliği seç.
                                <?php else: ?>
                                    Önce etkinlik eklemen gerekiyor.
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="field">
                            <label for="content">İçerik</label>
                            <textarea id="content" name="content" placeholder="Duyuru içeriği"><?php echo temizle($form['content']); ?></textarea>
                        </div>

                        <div class="form-actions">
                            <button class="form-button" type="submit" <?php echo !$hasEvents ? 'disabled' : ''; ?>>Duyuruyu Paylaş</button>
                            <a class="back-link" href="dashboard.php">Geri Dön</a>
                        </div>
                    </form>
                </section>

                <section class="panel">
                    <span class="eyebrow soft">Duyuru Arşivi</span>
                    <h2 class="panel-title">Paylaşılan Duyurular</h2>
                    <p class="panel-subtitle">Eklenen tüm duyuruları seçilen etkinlik bilgisiyle birlikte görebilirsin.</p>

                    <div class="announcement-list">
                        <?php if (!empty($announcements)): ?>
                            <?php foreach ($announcements as $row): ?>
                                <article class="announcement-card">
                                    <h3><?php echo temizle($row["title"]); ?></h3>
                                    <p><?php echo temizle($row["content"]); ?></p>

                                    <div class="announcement-badges">
                                        <span class="announcement-meta">
                                            <?php echo temizle(tarihFormatla($row["created_at"], "d.m.Y H:i")); ?>
                                        </span>

                                        <?php if (!empty($row["event_title"])): ?>
                                            <span class="announcement-meta secondary">
                                                <?php echo temizle('Etkinlik: ' . $row["event_title"]); ?>
                                            </span>
                                            <span class="announcement-meta secondary">
                                                <?php echo temizle(
                                                    ($row["event_club"] ?? '') .
                                                    ' - ' .
                                                    tarihFormatla($row["event_date"], "d.m.Y") .
                                                    ' ' .
                                                    saatFormatla($row["event_time"]) .
                                                    ' - ' .
                                                    durumYazisi($row["event_status"])
                                                ); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="announcement-meta secondary">Etkinlik bilgisi yok</span>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="empty-state">Henüz hiç duyuru eklenmemiş.</div>
                        <?php endif; ?>
                    </div>
                </section>
            </section>
        </main>
    </div>
</body>
</html>
