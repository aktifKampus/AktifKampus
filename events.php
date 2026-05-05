<?php
session_start();

if (!isset($_SESSION['yonetici_id'])) {
    header("Location: yonetici_login.php");
    exit();
}

$yoneticiId = (int) ($_SESSION['yonetici_id'] ?? 0);

if ($yoneticiId <= 0) {
    die("Gecersiz yonetici oturumu");
}

$conn = new mysqli("sql212.infinityfree.com", "if0_41735815", "aktifkampus1234", "if0_41735815_aktif_kampus");
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    die("Bağlantı hatası");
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
            return "Tamamlandı";
        default:
            return (string) $durum;
    }
}

$yoneticiAd = trim((string) ($_SESSION['yonetici_ad_soyad'] ?? $_SESSION['yonetici_adsoyad'] ?? $_SESSION['yonetici_adi'] ?? $_SESSION['yonetici_ad'] ?? $_SESSION['ad'] ?? 'Yönetici'));
$yoneticiMail = trim((string) ($_SESSION['yonetici_email'] ?? $_SESSION['eposta'] ?? $_SESSION['email'] ?? 'panel@aktifkampus.com'));

$sekme = (string) ($_GET["sekme"] ?? "tum");
$gecerliSekmeler = ["tum", "benim", "aktif", "tamamlandi", "pasif"];

if (!in_array($sekme, $gecerliSekmeler, true)) {
    $sekme = "tum";
}

if (isset($_GET["sil"])) {
    $id = (int) ($_GET["sil"] ?? 0);

    if ($id > 0) {
        $stmt = $conn->prepare("DELETE FROM etkinlikler WHERE id = ? AND yonetici_id = ?");
        $stmt->bind_param("ii", $id, $yoneticiId);
        $stmt->execute();
    }

    $yonlendirme = "events.php";
    if ($sekme !== "tum") {
        $yonlendirme .= "?sekme=" . urlencode($sekme);
    }

    header("Location: " . $yonlendirme);
    exit();
}

$stmt = $conn->prepare("
    SELECT *,
    CASE
        WHEN yonetici_id = ? THEN 'benim'
        ELSE 'diger'
    END AS sahiplik
    FROM etkinlikler
    ORDER BY
        CASE WHEN yonetici_id = ? THEN 0 ELSE 1 END,
        tarih ASC,
        saat ASC
");
$stmt->bind_param("ii", $yoneticiId, $yoneticiId);
$stmt->execute();
$result = $stmt->get_result();

$rows = [];
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
}

$toplamEtkinlik = count($rows);
$benimEtkinlik = 0;
$aktifEtkinlik = 0;
$tamamlananEtkinlik = 0;
$pasifEtkinlik = 0;
$toplamKontenjan = 0;

foreach ($rows as $row) {
    if ((int) ($row["yonetici_id"] ?? 0) === $yoneticiId) {
    $benimEtkinlik++;
}
    $durum = (string) ($row["durum"] ?? "");

    if ($durum === "aktif") {
        $aktifEtkinlik++;
    } elseif ($durum === "tamamlandi") {
        $tamamlananEtkinlik++;
    } elseif ($durum === "pasif") {
        $pasifEtkinlik++;
    }

    $toplamKontenjan += (int) ($row["kontenjan"] ?? 0);
}

$gorunenRows = array_values(array_filter($rows, function ($row) use ($sekme, $yoneticiId) {
    if ($sekme === "tum") {
        return true;
    }

    if ($sekme === "benim") {
        return (int) ($row["yonetici_id"] ?? 0) === $yoneticiId;
    }

    return (string) ($row["durum"] ?? "") === $sekme;
}));

$sekmeBasliklari = [
    "tum" => "Tüm Etkinlikler",
    "benim" => "Sadece Bizim Kulüp",
    "aktif" => "Aktif Etkinlikler",
    "tamamlandi" => "Tamamlananlar",
    "pasif" => "Pasif Etkinlikler",
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Etkinliklerim</title>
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
            --success: #11a36f;
            --success-soft: #ddfff3;
            --warn: #b88914;
            --warn-soft: #fff4d8;
            --neutral: #6e8090;
            --neutral-soft: #ecf3f8;
            --danger: #ec6e79;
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
        .tab-link,
        .action-link {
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

        .logout-btn:hover,
        .hero-btn:hover,
        .tab-link:hover,
        .action-link:hover {
            transform: translateY(-2px);
        }

        .content {
            min-width: 0;
            display: grid;
            gap: 24px;
            padding-right: 6px;
        }

        .hero-card,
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
                linear-gradient(rgba(35, 175, 194, 0.10), rgba(35, 175, 194, 0.10)),
                url("https://img.freepik.com/premium-photo/modern-desk-setup-spacious-office_1009902-110877.jpg") center / cover no-repeat;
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
            font-size: 34px;
            line-height: 1;
            font-weight: 700;
        }

        .overview-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
        }

        .overview-card {
            padding: 18px;
            border: 1px solid var(--line);
            border-radius: 24px;
            background: linear-gradient(180deg, #ffffff 0%, #f3fbfd 100%);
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

        .panel h3 {
            margin: 0 0 8px;
            font-size: 32px;
            line-height: 1.08;
            color: #1e4255;
        }

        .panel-head p {
            margin: 0;
            color: var(--muted);
            font-size: 15px;
            line-height: 1.75;
        }

        .tab-row {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin: 22px 0 20px;
        }

        .tab-link {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            min-height: 44px;
            padding: 0 16px;
            border: 1px solid var(--line);
            border-radius: 999px;
            background: #f7fcfd;
            color: #577382;
            font-size: 14px;
            font-weight: 700;
        }

        .tab-link b {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 28px;
            height: 28px;
            padding: 0 8px;
            border-radius: 999px;
            background: #ffffff;
            color: #1d4559;
            font-size: 12px;
        }

        .tab-link.active {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            border-color: transparent;
            box-shadow: 0 16px 28px rgba(51, 184, 209, 0.22);
        }

        .tab-link.active b {
            background: rgba(255, 255, 255, 0.18);
            color: #ffffff;
        }

        .table-wrap {
            overflow-x: auto;
            border: 1px solid #d8ebf0;
            border-radius: 26px;
            background: #ffffff;
        }

        table {
            width: 100%;
            min-width: 980px;
            border-collapse: collapse;
        }

        thead th {
            padding: 18px 16px;
            color: #64808e;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            text-align: left;
            background: linear-gradient(180deg, #f8fcfd 0%, #f1f8fa 100%);
            border-bottom: 1px solid #dcecf0;
        }

        tbody td {
            padding: 18px 16px;
            border-bottom: 1px solid #edf4f6;
            vertical-align: middle;
        }

        tbody tr:last-child td {
            border-bottom: 0;
        }

        tbody tr:hover td {
            background: #fbfeff;
        }

        .chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            color: #1a697b;
            background: #e8f8fc;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }

        .event-title {
            min-width: 250px;
        }

        .event-title strong {
            display: block;
            color: #1d4559;
            font-size: 18px;
            line-height: 1.35;
        }

        .event-detail {
            margin-top: 8px;
        }

        .event-detail summary {
            width: fit-content;
            list-style: none;
            cursor: pointer;
            color: #1899b0;
            font-size: 13px;
            font-weight: 700;
        }

        .event-detail summary::-webkit-details-marker {
            display: none;
        }

        .event-detail summary::after {
            content: " +";
        }

        .event-detail[open] summary::after {
            content: " -";
        }

        .event-detail p {
            margin: 10px 0 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .date strong {
            color: #1d4559;
            font-size: 16px;
            font-weight: 700;
        }

        .location {
            color: #284656;
            font-weight: 700;
            line-height: 1.5;
        }

        .quota {
            color: #1d4559;
            font-size: 18px;
            font-weight: 700;
        }

        .status {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .status.aktif {
            color: var(--success);
            background: var(--success-soft);
        }

        .status.pasif {
            color: var(--warn);
            background: var(--warn-soft);
        }

        .status.tamamlandi {
            color: var(--neutral);
            background: var(--neutral-soft);
        }

        .action-stack {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .action-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 36px;
            padding: 0 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .action-link.edit {
            color: #0c839a;
            background: #e6f9fd;
        }

        .action-link.participants {
            color: #0d8e66;
            background: #e7fff5;
        }

        .action-link.delete {
            color: #ffffff;
            background: linear-gradient(135deg, #ff8f97, var(--danger));
            box-shadow: 0 12px 22px rgba(236, 110, 121, 0.18);
        }

        .empty {
            padding: 34px 20px;
            text-align: center;
            color: var(--muted);
            font-size: 15px;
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
            .panel {
                padding: 18px;
                border-radius: 24px;
            }

            .hero-card h2,
            .panel h3 {
                font-size: 28px;
            }

            .hero-actions,
            .tab-row {
                flex-direction: column;
            }

            .hero-btn,
            .tab-link,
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
                <strong><?php echo temizle($yoneticiAd); ?></strong>
                <small><?php echo temizle($yoneticiMail); ?></small>
            </div>

            <nav class="menu">
                <a class="menu-link <?php echo $sekme === 'tum' ? 'active' : ''; ?>" href="events.php">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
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
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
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
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                    </span>
                    <span>Yeni Etkinlik</span>
                </a>

                <a class="menu-link" href="announcements.php">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 11v3"></path>
                            <path d="M7 9.5v6"></path>
                            <path d="M11 8v9"></path>
                            <path d="M15 6.5v12"></path>
                            <path d="M19 5v14"></path>
                        </svg>
                    </span>
                    <span>Duyurular</span>
                </a>

                <a class="menu-link <?php echo $sekme === 'aktif' ? 'active' : ''; ?>" href="events.php?sekme=aktif">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                            <line x1="16" y1="2" x2="16" y2="6"></line>
                            <line x1="8" y1="2" x2="8" y2="6"></line>
                            <line x1="3" y1="10" x2="21" y2="10"></line>
                        </svg>
                    </span>
                    <span>Aktif Etkinlikler</span>
                </a>

                <a class="menu-link <?php echo $sekme === 'tamamlandi' ? 'active' : ''; ?>" href="events.php?sekme=tamamlandi">
                    <span class="nav-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"></polyline>
                        </svg>
                    </span>
                    <span>Tamamlananlar</span>
                </a>
            </nav>

            <div class="tip-card">
                <h3>Panel İpucu</h3>
                <p>Bu alandan etkinlik sayını, geçiş menülerini ve düzenleme alanını tek bakışta kontrol edebilirsin.</p>
            </div>

            <a class="logout-btn" href="yonetici_logout.php">
                <span class="nav-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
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
                    <p>Buradan toplam etkinlik sayını, aktif süreçlerini ve kontenjan yoğunluğunu görebilirsin. Aşağıdaki sekmeler değişse bile bu üst görsel alan sabit kalır.</p>

                    <div class="hero-actions">
                    </div>
                </div>

                <div class="hero-media">
                    <div class="hero-stats">
                        <article class="hero-stat">
                            <span>Toplam Etkinlik</span>
                            <strong><?php echo $toplamEtkinlik; ?></strong>
                        </article>

                        <article class="hero-stat">
                            <span>Aktif Etkinlik</span>
                            <strong><?php echo $aktifEtkinlik; ?></strong>
                        </article>
                    </div>
                </div>
            </section>

            <section class="overview-grid">
                <article class="overview-card">
                    <span>Toplam Etkinlik</span>
                    <strong><?php echo $toplamEtkinlik; ?></strong>
                    <p>Sistemde kayıtlı tüm etkinlikler.</p>
                </article>

                <article class="overview-card">
                    <span>Aktif Etkinlik</span>
                    <strong><?php echo $aktifEtkinlik; ?></strong>
                    <p>Şu anda açık olan etkinlikler.</p>
                </article>

                <article class="overview-card">
                    <span>Tamamlanan</span>
                    <strong><?php echo $tamamlananEtkinlik; ?></strong>
                    <p>Süreci kapanmış etkinlikler.</p>
                </article>

                <article class="overview-card">
                    <span>Toplam Kontenjan</span>
                    <strong><?php echo $toplamKontenjan; ?></strong>
                    <p>Tüm etkinliklerin toplam kapasitesi.</p>
                </article>
            </section>

            <section class="panel" id="duzenleme-alani">
                <div class="panel-head">
                    <span class="eyebrow soft">Etkinlik Tablosu</span>
                    <h3><?php echo temizle($sekmeBasliklari[$sekme]); ?></h3>
                    <p>İstediğin sekmeye geçerek ilgili etkinlikleri görebilir, alttaki işlem alanından düzenleme yapabilirsin.</p>
                </div>

                <div class="tab-row">
                    <a class="tab-link <?php echo $sekme === 'tum' ? 'active' : ''; ?>" href="events.php">
                        <span>Tüm Etkinlikler</span>
                        <b><?php echo $toplamEtkinlik; ?></b>
                    </a>

                    <a class="tab-link <?php echo $sekme === 'aktif' ? 'active' : ''; ?>" href="events.php?sekme=aktif">
                        <span>Aktif Etkinlikler</span>
                        <b><?php echo $aktifEtkinlik; ?></b>
                    </a>

                    <a class="tab-link <?php echo $sekme === 'tamamlandi' ? 'active' : ''; ?>" href="events.php?sekme=tamamlandi">
                        <span>Tamamlananlar</span>
                        <b><?php echo $tamamlananEtkinlik; ?></b>
                    </a>

                    <a class="tab-link <?php echo $sekme === 'pasif' ? 'active' : ''; ?>" href="events.php?sekme=pasif">
                        <span>Pasif Etkinlikler</span>
                        <b><?php echo $pasifEtkinlik; ?></b>
                    </a>
                    
                    <a class="tab-link <?php echo $sekme === 'benim' ? 'active' : ''; ?>" href="events.php?sekme=benim">
    <span>Sadece Bizim Kulüp</span>
    <b><?php echo $benimEtkinlik; ?></b>
</a>
                    
                </div>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Kulüp</th>
                                <th>Başlık</th>
                                <th>Tarih</th>
                                <th>Saat</th>
                                <th>Yer</th>
                                <th>Kontenjan</th>
                                <th>Durum</th>
                                <th>İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($gorunenRows)): ?>
                                <?php foreach ($gorunenRows as $row): ?>
                                    <?php
                                    $durumClass = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $row["durum"]);
                                    $aciklama = trim((string) ($row["aciklama"] ?? ""));
                                    $silLink = "events.php?sil=" . (int) $row["id"];
                                    if ($sekme !== "tum") {
                                        $silLink = "events.php?sekme=" . urlencode($sekme) . "&sil=" . (int) $row["id"];
                                    }
                                    ?>
                                    <tr>
                                        <td>
                                            <span class="chip"><?php echo temizle($row["kulup_adi"]); ?></span>
                                        </td>

                                        <td class="event-title">
                                            <strong><?php echo temizle($row["baslik"]); ?></strong>

                                            <?php if ($aciklama !== ""): ?>
                                                <details class="event-detail">
                                                    <summary>Detay Gör</summary>
                                                    <p><?php echo temizle($aciklama); ?></p>
                                                </details>
                                            <?php endif; ?>
                                        </td>

                                        <td class="date">
                                            <strong><?php echo temizle(date("d.m.Y", strtotime($row["tarih"]))); ?></strong>
                                        </td>

                                        <td>
                                            <span class="chip"><?php echo temizle(substr((string) $row["saat"], 0, 5)); ?></span>
                                        </td>

                                        <td class="location"><?php echo temizle($row["yer"]); ?></td>

                                        <td class="quota"><?php echo (int) $row["kontenjan"]; ?></td>

                                        <td>
                                            <span class="status <?php echo $durumClass; ?>">
                                                <?php echo temizle(durumEtiketi($row["durum"])); ?>
                                            </span>
                                        </td>

                                        <td>
                                            <div class="action-stack">
                                                <?php if (($row["sahiplik"] ?? "") === "benim"): ?>
                                                    <a class="action-link edit" href="edit_event.php?id=<?php echo (int) $row["id"]; ?>">Düzenle</a>
                                                    <a class="action-link participants" href="participants.php?event_id=<?php echo (int) $row["id"]; ?>">Başvurular</a>
                                                    <a class="action-link delete" href="<?php echo $silLink; ?>" onclick="return confirm('Silmek istediğine emin misin?')">Sil</a>
                                                <?php else: ?>
                                                    <span class="chip">Diğer Kulüp</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="empty">Bu sekmede görüntülenecek etkinlik bulunmuyor.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
