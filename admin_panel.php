<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit;
}

// ─── DB Bağlantısı ────────────────────────────────────────────────────────────
$host     = 'sql212.infinityfree.com';
$dbname   = 'if0_41735815_aktif_kampus';
$username = 'if0_41735815';
$password = 'aktifkampus1234';
$charset  = 'utf8mb4';
try {
    $db = new PDO("mysql:host=$host;dbname=$dbname;charset=$charset", $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('Veritabanı bağlantı hatası: ' . $e->getMessage());
}

// ─── Yardımcı fonksiyon ───────────────────────────────────────────────────────
function temizle($d) { return htmlspecialchars((string)$d, ENT_QUOTES, 'UTF-8'); }

function dbSay($db, $sorgu, $params = []) {
    $s = $db->prepare($sorgu);
    $s->execute($params);
    return (int)$s->fetchColumn();
}

// ─── Tabloları hazırla ────────────────────────────────────────────────────────
try {
    $db->exec("
        CREATE TABLE IF NOT EXISTS adminler (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            ad VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL UNIQUE,
            sifre VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $varMi = (int)$db->query("SELECT COUNT(*) FROM adminler")->fetchColumn();
    if ($varMi === 0) {
        $db->prepare("INSERT INTO adminler (ad, email, sifre) VALUES (?, ?, ?)")
           ->execute(['Sistem Admini', 'admin@kampus.com', password_hash('admin123', PASSWORD_DEFAULT)]);
    }
} catch (PDOException $e) {}

// ─── Sayfa & Aksiyon ──────────────────────────────────────────────────────────
$sayfa  = $_GET['sayfa'] ?? 'ana';
$mesaj  = '';
$hata   = '';

// ═══════════════════════════════════════════════════════════════════════════════
// POST AKSIYONLARI
// ═══════════════════════════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksiyon = $_POST['aksiyon'] ?? '';

    if ($aksiyon === 'ogrenci_ekle') {
        $ad     = trim($_POST['ad_soyad'] ?? '');
        $no     = trim($_POST['ogrenci_no'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $bolum  = trim($_POST['bolum'] ?? '');
        $sinif  = (int)($_POST['sinif'] ?? 1);
        $sifre  = $_POST['sifre'] ?? '123456';

        if ($ad && $no && $email) {
            try {
                $s = $db->prepare("INSERT INTO ogrenciler (ad_soyad,ogrenci_no,email,sifre,bolum,sinif) VALUES (?,?,?,?,?,?)");
                $s->execute([$ad, $no, $email, password_hash($sifre, PASSWORD_DEFAULT), $bolum, $sinif]);
                $mesaj = "✅ Öğrenci başarıyla eklendi.";
            } catch (PDOException $e) { $hata = "Hata: " . $e->getMessage(); }
        } else { $hata = "Ad, öğrenci no ve e-posta zorunludur."; }
        $sayfa = 'kullanici_yonetimi';
    }

    if ($aksiyon === 'yonetici_ekle') {
        $ad    = trim($_POST['ad_soyad'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $sifre = $_POST['sifre'] ?? '123456';
        $kid   = (int)($_POST['kulup_id'] ?? 0);

        if ($ad && $email && $kid > 0) {
            try {
                $s = $db->prepare("INSERT INTO yoneticiler (ad_soyad,email,sifre,kulup_id) VALUES (?,?,?,?)");
                $s->execute([$ad, $email, password_hash($sifre, PASSWORD_DEFAULT), $kid]);
                $mesaj = "✅ Kulüp yöneticisi eklendi.";
            } catch (PDOException $e) {
                $hata = "Hata: " . $e->getMessage();
            }
        } else {
            $hata = "Ad, e-posta ve kulüp seçimi zorunludur.";
        }
        $sayfa = 'kullanici_yonetimi';
    }

    if ($aksiyon === 'kullanici_sil') {
        $id   = (int)($_POST['id'] ?? 0);
        $tip  = $_POST['tip'] ?? '';
        if ($id > 0) {
            try {
                $tablo = ($tip === 'yonetici') ? 'yoneticiler' : 'ogrenciler';
                $db->prepare("DELETE FROM $tablo WHERE id = ?")->execute([$id]);
                $mesaj = "✅ Kullanıcı silindi.";
            } catch (PDOException $e) { $hata = "Hata: " . $e->getMessage(); }
        }
        $sayfa = 'kullanici_yonetimi';
    }

    if ($aksiyon === 'kullanici_guncelle') {
        $id    = (int)($_POST['id'] ?? 0);
        $tip   = $_POST['tip'] ?? 'ogrenci';
        $ad    = trim($_POST['ad_soyad'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($id > 0 && $ad && $email) {
            try {
                if ($tip === 'yonetici') {
                    $kulupId = (int)($_POST['kulup_id'] ?? 0);

                    if ($kulupId <= 0) {
                        $hata = "Yönetici için kulüp seçimi zorunludur.";
                    } else {
                        $db->prepare("UPDATE yoneticiler SET ad_soyad=?, email=?, kulup_id=? WHERE id=?")
                           ->execute([$ad, $email, $kulupId, $id]);
                        $mesaj = "✅ Yönetici bilgileri güncellendi.";
                    }
                } else {
                    $db->prepare("UPDATE ogrenciler SET ad_soyad=?, email=? WHERE id=?")
                       ->execute([$ad, $email, $id]);
                    $mesaj = "✅ Öğrenci bilgileri güncellendi.";
                }
            } catch (PDOException $e) {
                $hata = "Hata: " . $e->getMessage();
            }
        } else {
            $hata = "Ad ve e-posta zorunludur.";
        }

        $sayfa = 'kullanici_yonetimi';
    }

    if ($aksiyon === 'kulup_ekle') {
        $ad    = trim($_POST['kulup_adi'] ?? '');
        $acik  = trim($_POST['aciklama'] ?? '');
        $kat   = trim($_POST['kategori'] ?? '');
        if ($ad) {
            try {
                $db->prepare("INSERT INTO kuluplar (ad,aciklama,kategori) VALUES (?,?,?)")->execute([$ad,$acik,$kat]);
                $mesaj = "✅ Kulüp eklendi.";
            } catch (PDOException $e) { $hata = "Hata: " . $e->getMessage(); }
        } else { $hata = "Kulüp adı zorunludur."; }
        $sayfa = 'kulup_yonetimi';
    }

    if ($aksiyon === 'kulup_sil') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $db->prepare("DELETE FROM kuluplar WHERE id=?")->execute([$id]);
                $mesaj = "✅ Kulüp silindi.";
            } catch (PDOException $e) { $hata = "Hata: " . $e->getMessage(); }
        }
        $sayfa = 'kulup_yonetimi';
    }

    if ($aksiyon === 'etkinlik_sil') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $db->prepare("DELETE FROM etkinlikler WHERE id=?")->execute([$id]);
                $mesaj = "✅ Etkinlik silindi.";
            } catch (PDOException $e) { $hata = "Hata: " . $e->getMessage(); }
        }
        $sayfa = 'etkinlik_denetimi';
    }

    if ($aksiyon === 'etkinlik_durum') {
        $id    = (int)($_POST['id'] ?? 0);
        $durum = $_POST['durum'] ?? 'aktif';
        if ($id > 0 && in_array($durum, ['aktif','pasif','tamamlandi'])) {
            try {
                $db->prepare("UPDATE etkinlikler SET durum=? WHERE id=?")->execute([$durum,$id]);
                $mesaj = "✅ Etkinlik durumu güncellendi.";
            } catch (PDOException $e) { $hata = "Hata: " . $e->getMessage(); }
        }
        $sayfa = 'etkinlik_denetimi';
    }

    if ($aksiyon === 'admin_ekle') {
        $ad    = trim($_POST['ad'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $sifre = $_POST['sifre'] ?? '';
        if ($ad && $email && strlen($sifre) >= 6) {
            try {
                $db->prepare("INSERT INTO adminler (ad, email, sifre) VALUES (?, ?, ?)")
                   ->execute([$ad, $email, password_hash($sifre, PASSWORD_DEFAULT)]);
                $mesaj = "✅ Admin başarıyla eklendi.";
            } catch (PDOException $e) {
                $hata = "Hata: " . $e->getMessage();
            }
        } else {
            $hata = "Tüm alanlar zorunludur; şifre en az 6 karakter olmalıdır.";
        }
        $sayfa = 'admin_yonetimi';
    }

    if ($aksiyon === 'admin_sil') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && $id != (int)$_SESSION['admin_id']) {
            try {
                $kalanSayi = (int)$db->query("SELECT COUNT(*) FROM adminler")->fetchColumn();
                if ($kalanSayi <= 1) {
                    $hata = "Sistemde en az bir admin bulunması zorunludur.";
                } else {
                    $db->prepare("DELETE FROM adminler WHERE id=?")->execute([$id]);
                    $mesaj = "✅ Admin silindi.";
                }
            } catch (PDOException $e) { $hata = "Hata: " . $e->getMessage(); }
        } else {
            $hata = "Kendi hesabınızı silemezsiniz.";
        }
        $sayfa = 'admin_yonetimi';
    }
}

if (isset($_GET['aksiyon'])) {
    $aksiyon = $_GET['aksiyon'];
    if ($aksiyon === 'kulup_sil_get' && isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        try { $db->prepare("DELETE FROM kuluplar WHERE id=?")->execute([$id]); $mesaj="✅ Kulüp silindi."; }
        catch (PDOException $e) { $hata="Hata: ".$e->getMessage(); }
        $sayfa = 'kulup_yonetimi';
    }
}

// ═══════════════════════════════════════════════════════════════════════════════
// VERİ ÇEKME
// ═══════════════════════════════════════════════════════════════════════════════

function safeSay($db, $sorgu) {
    try { return (int)$db->query($sorgu)->fetchColumn(); }
    catch (PDOException $e) { return 0; }
}

function safeFetchAll($db, $sorgu, $params = []) {
    try {
        $s = $db->prepare($sorgu);
        $s->execute($params);
        return $s->fetchAll();
    } catch (PDOException $e) { return []; }
}

$toplamOgrenci     = safeSay($db, "SELECT COUNT(*) FROM ogrenciler");
$toplamYonetici    = safeSay($db, "SELECT COUNT(*) FROM yoneticiler");
$toplamKulup       = safeSay($db, "SELECT COUNT(*) FROM kuluplar");
$toplamEtkinlik    = safeSay($db, "SELECT COUNT(*) FROM etkinlikler");
$toplamKatilim     = safeSay($db, "SELECT COUNT(*) FROM ogrenci_etkinlik_katilimlari WHERE katilim_durumu IN ('onaylandi','katildi')");

$enAktif = safeFetchAll($db, "
    SELECT o.ad_soyad, COUNT(k.id) AS sayi
    FROM ogrenciler o
    JOIN ogrenci_etkinlik_katilimlari k ON k.ogrenci_id=o.id
    WHERE k.katilim_durumu IN ('onaylandi','katildi')
    GROUP BY o.id ORDER BY sayi DESC LIMIT 1
");
$enAktifOgrenci = $enAktif[0] ?? null;

$enPop = safeFetchAll($db, "
    SELECT e.baslik, COUNT(k.id) AS sayi
    FROM etkinlikler e
    JOIN ogrenci_etkinlik_katilimlari k ON k.etkinlik_id=e.id
    WHERE k.katilim_durumu IN ('onaylandi','katildi')
    GROUP BY e.id ORDER BY sayi DESC LIMIT 1
");
$enPopEtkinlik = $enPop[0] ?? null;

$ogrenciler  = safeFetchAll($db, "SELECT id,'ogrenci' as tip,ad_soyad,email,bolum,sinif,ogrenci_no FROM ogrenciler ORDER BY ad_soyad");
$yoneticiler = safeFetchAll($db, "
    SELECT
        y.id,
        'yonetici' as tip,
        y.ad_soyad,
        y.email,
        y.kulup_id,
        k.ad AS kulup_adi
    FROM yoneticiler y
    LEFT JOIN kuluplar k ON k.id = y.kulup_id
    ORDER BY y.ad_soyad
");

$kuluplar = safeFetchAll($db, "SELECT id, ad, aciklama, kategori, created_at, 0 as etkinlik_sayisi FROM kuluplar ORDER BY ad");
try {
    $db->query("SELECT 1 FROM etkinlikler LIMIT 1");
    foreach ($kuluplar as &$k) {
        $s = $db->prepare("SELECT COUNT(*) FROM etkinlikler WHERE kulup_adi = ?");
        $s->execute([$k['ad']]);
        $k['etkinlik_sayisi'] = (int)$s->fetchColumn();
    }
    unset($k);
} catch (PDOException $e) {}

$etkinlikler = safeFetchAll($db, "
    SELECT e.*,
           (SELECT COUNT(*) FROM ogrenci_etkinlik_katilimlari k WHERE k.etkinlik_id=e.id AND k.katilim_durumu IN ('onaylandi','katildi')) as katilimci_sayisi
    FROM etkinlikler e ORDER BY e.tarih DESC
");

$adminListesi = safeFetchAll($db, "SELECT id, ad, email, created_at FROM adminler ORDER BY id");

$enAktifler = safeFetchAll($db, "
    SELECT o.ad_soyad, o.bolum, COUNT(k.id) as katilim_sayisi, SUM(k.puan) as toplam_puan
    FROM ogrenciler o LEFT JOIN ogrenci_etkinlik_katilimlari k ON k.ogrenci_id=o.id AND k.katilim_durumu IN ('onaylandi','katildi')
    GROUP BY o.id ORDER BY katilim_sayisi DESC LIMIT 10
");

$enCokKatilim = safeFetchAll($db, "
    SELECT e.baslik, e.kategori, e.kulup_adi, COUNT(k.id) as katilimci
    FROM etkinlikler e LEFT JOIN ogrenci_etkinlik_katilimlari k ON k.etkinlik_id=e.id AND k.katilim_durumu IN ('onaylandi','katildi')
    GROUP BY e.id ORDER BY katilimci DESC LIMIT 10
");

$kategoriDagilim = safeFetchAll($db, "
    SELECT kategori, COUNT(*) as sayi FROM etkinlikler WHERE kategori <> '' GROUP BY kategori ORDER BY sayi DESC
");

$enPopKuluplar = safeFetchAll($db, "
    SELECT kulup_adi, COUNT(DISTINCT e.id) as etkinlik_sayisi,
           COUNT(k.id) as toplam_katilim
    FROM etkinlikler e
    LEFT JOIN ogrenci_etkinlik_katilimlari k ON k.etkinlik_id=e.id AND k.katilim_durumu IN ('onaylandi','katildi')
    GROUP BY kulup_adi ORDER BY toplam_katilim DESC LIMIT 10
");

$katilimOranlari = safeFetchAll($db, "
    SELECT o.ad_soyad,
           COUNT(k.id) as toplam_basvuru,
           SUM(CASE WHEN k.katilim_durumu IN ('onaylandi','katildi') THEN 1 ELSE 0 END) as onaylanan,
           ROUND(SUM(CASE WHEN k.katilim_durumu IN ('onaylandi','katildi') THEN 1 ELSE 0 END)*100/NULLIF(COUNT(k.id),0),1) as oran
    FROM ogrenciler o
    JOIN ogrenci_etkinlik_katilimlari k ON k.ogrenci_id=o.id
    GROUP BY o.id HAVING toplam_basvuru > 0 ORDER BY oran DESC LIMIT 15
");

?>
<!DOCTYPE html>
<html lang="tr" data-tema="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Paneli — Aktif Kampüs</title>
<style>
:root{--bg:#0d0d0d;--bg2:#141414;--border:#2a2a2a;--border2:#333;--text:#f0f0f0;--text2:#a0a0a0;--text3:#cccccc;--accent-bg:rgba(255,255,255,.06);--accent-border:rgba(255,255,255,.12);--hover-bg:rgba(255,255,255,.04);--input-bg:#0d0d0d;--modal-bg:#141414;--shadow:rgba(0,0,0,.5);--row-hover:rgba(255,255,255,.02);--bar-bg:#1a1a1a}
[data-tema="light"]{--bg:#f4f4f5;--bg2:#ffffff;--border:#e4e4e7;--border2:#d4d4d8;--text:#18181b;--text2:#71717a;--text3:#3f3f46;--accent-bg:rgba(0,0,0,.04);--accent-border:rgba(0,0,0,.08);--hover-bg:rgba(0,0,0,.03);--input-bg:#ffffff;--modal-bg:#ffffff;--shadow:rgba(0,0,0,.08);--row-hover:rgba(0,0,0,.02);--bar-bg:#e4e4e7}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Segoe UI',Arial,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;display:flex;transition:background .25s,color .25s}
.tema-btn{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:9px;border-radius:8px;border:1px solid var(--border2);background:var(--accent-bg);color:var(--text2);cursor:pointer;font-size:.82rem;font-weight:600;transition:.15s;margin-top:8px}
.tema-btn:hover{background:var(--hover-bg);color:var(--text)}
.sidebar{width:260px;min-height:100vh;background:var(--bg2);border-right:1px solid var(--border);display:flex;flex-direction:column;position:fixed;top:0;left:0;z-index:100;transition:background .25s,border-color .25s}
.sidebar-logo{padding:24px 20px 20px;border-bottom:1px solid var(--border)}
.sidebar-logo .icon{font-size:28px;margin-bottom:8px}
.sidebar-logo h2{font-size:1rem;font-weight:700;color:var(--text);letter-spacing:-.3px}
.sidebar-logo p{font-size:.72rem;color:var(--text2);margin-top:2px}
.badge-admin{display:inline-flex;align-items:center;gap:5px;background:var(--accent-bg);border:1px solid var(--accent-border);color:var(--text2);font-size:.65rem;font-weight:700;padding:3px 8px;border-radius:100px;margin-top:8px;letter-spacing:.4px}
.badge-admin::before{content:'';width:5px;height:5px;background:var(--text2);border-radius:50%;animation:pulse 1.5s infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
nav{padding:12px;flex:1;overflow-y:auto}
nav .nav-group{font-size:.65rem;font-weight:700;color:var(--text2);letter-spacing:.8px;padding:12px 8px 6px;text-transform:uppercase}
nav a{display:flex;align-items:center;gap:10px;padding:9px 10px;border-radius:8px;color:var(--text2);text-decoration:none;font-size:.85rem;font-weight:500;transition:.15s;margin-bottom:2px}
nav a:hover{background:var(--hover-bg);color:var(--text)}
nav a.aktif{background:var(--accent-bg);color:var(--text);border:1px solid var(--accent-border);font-weight:600}
nav a .nav-icon{font-size:1rem;width:20px;text-align:center}
.sidebar-footer{padding:16px;border-top:1px solid var(--border)}
.sidebar-footer a{display:flex;align-items:center;gap:8px;color:var(--text2);font-size:.8rem;text-decoration:none}
.sidebar-footer a:hover{color:#ef4444}
.admin-info{padding:12px 16px;background:var(--bg);border-radius:8px;margin-bottom:10px;border:1px solid var(--border)}
.admin-info strong{color:var(--text);font-size:.82rem;display:block}
.admin-info span{color:var(--text2);font-size:.72rem}
.main{margin-left:260px;flex:1;padding:28px;min-height:100vh}
.topbar{display:flex;align-items:center;justify-content:space-between;margin-bottom:28px;padding-bottom:20px;border-bottom:1px solid var(--border)}
.topbar h1{font-size:1.4rem;font-weight:700;color:var(--text)}
.topbar p{color:var(--text2);font-size:.82rem;margin-top:3px}
.topbar-right{display:flex;gap:10px;align-items:center}
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:28px}
.stat-card{background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:20px;position:relative;overflow:hidden;transition:.2s}
.stat-card:hover{border-color:var(--border2);transform:translateY(-2px)}
.stat-card::before{content:'';position:absolute;top:0;left:0;right:0;height:2px;background:var(--border2)}
.stat-num{font-size:2rem;font-weight:800;color:var(--text);line-height:1}
.stat-label{color:var(--text2);font-size:.75rem;margin-top:6px}
.stat-icon{position:absolute;right:16px;top:16px;font-size:1.8rem;opacity:.15}
.mesaj{background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.2);color:#059669;padding:12px 16px;border-radius:8px;margin-bottom:20px;font-size:.85rem}
[data-tema="dark"] .mesaj{color:#6ee7b7}
.hata{background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);color:#dc2626;padding:12px 16px;border-radius:8px;margin-bottom:20px;font-size:.85rem}
[data-tema="dark"] .hata{color:#fca5a5}
.panel{background:var(--bg2);border:1px solid var(--border);border-radius:12px;margin-bottom:24px}
.panel-header{padding:18px 20px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
.panel-header h3{font-size:.95rem;font-weight:700;color:var(--text)}
.panel-body{padding:20px}
.tbl{width:100%;border-collapse:collapse;font-size:.82rem}
.tbl th{padding:10px 12px;text-align:left;color:var(--text2);font-size:.72rem;font-weight:700;letter-spacing:.4px;text-transform:uppercase;border-bottom:1px solid var(--border)}
.tbl td{padding:10px 12px;border-bottom:1px solid var(--border);color:var(--text3);vertical-align:middle}
.tbl tr:hover td{background:var(--row-hover)}
.tbl tr:last-child td{border-bottom:none}
.tag{display:inline-flex;align-items:center;padding:3px 8px;border-radius:100px;font-size:.68rem;font-weight:700;letter-spacing:.3px}
.tag-green{background:rgba(16,185,129,.1);color:#059669;border:1px solid rgba(16,185,129,.2)}
.tag-red{background:rgba(239,68,68,.1);color:#dc2626;border:1px solid rgba(239,68,68,.2)}
.tag-yellow{background:rgba(180,135,0,.1);color:#92700a;border:1px solid rgba(180,135,0,.2)}
.tag-blue{background:rgba(59,130,246,.1);color:#2563eb;border:1px solid rgba(59,130,246,.2)}
.tag-purple{background:rgba(139,92,246,.1);color:#7c3aed;border:1px solid rgba(139,92,246,.2)}
[data-tema="dark"] .tag-green{color:#6ee7b7}
[data-tema="dark"] .tag-red{color:#fca5a5}
[data-tema="dark"] .tag-yellow{color:#fcd34d}
[data-tema="dark"] .tag-blue{color:#93c5fd}
[data-tema="dark"] .tag-purple{color:#c4b5fd}
.form-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.form-group{display:flex;flex-direction:column;gap:5px}
.form-group label{font-size:.75rem;font-weight:600;color:var(--text2);letter-spacing:.3px}
.form-group input,.form-group select,.form-group textarea{background:var(--input-bg);border:1px solid var(--border2);border-radius:8px;padding:9px 12px;color:var(--text);font-size:.85rem;outline:none;transition:.15s;font-family:inherit}
.form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--text)}
.form-group select option{background:var(--bg2)}
.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:8px;font-size:.82rem;font-weight:600;cursor:pointer;border:none;transition:.15s;text-decoration:none}
.btn-primary{background:var(--text);color:var(--bg)}
.btn-primary:hover{opacity:.85}
.btn-danger{background:rgba(239,68,68,.1);color:#dc2626;border:1px solid rgba(239,68,68,.2)}
.btn-danger:hover{background:rgba(239,68,68,.18)}
[data-tema="dark"] .btn-danger{color:#fca5a5}
.btn-ghost{background:var(--accent-bg);color:var(--text2);border:1px solid var(--border2)}
.btn-ghost:hover{background:var(--hover-bg);color:var(--text)}
.btn-sm{padding:5px 12px;font-size:.75rem}
.bar-wrap{background:var(--bar-bg);border-radius:100px;height:6px;overflow:hidden;flex:1}
.bar{height:100%;border-radius:100px;background:var(--text)}
.tabs{display:flex;gap:6px;margin-bottom:20px;border-bottom:1px solid var(--border);padding-bottom:0}
.tab-btn{padding:8px 16px;font-size:.82rem;font-weight:600;color:var(--text2);cursor:pointer;border:none;background:none;border-bottom:2px solid transparent;margin-bottom:-1px;transition:.15s}
.tab-btn.aktif,.tab-btn:hover{color:var(--text);border-bottom-color:var(--text)}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:999;align-items:center;justify-content:center}
.modal-overlay.open{display:flex}
.modal{background:var(--modal-bg);border:1px solid var(--border2);border-radius:16px;padding:28px;width:100%;max-width:500px;position:relative;box-shadow:0 20px 60px var(--shadow)}
.modal h3{font-size:1rem;font-weight:700;color:var(--text);margin-bottom:20px}
.modal-close{position:absolute;top:16px;right:16px;background:none;border:none;color:var(--text2);font-size:1.2rem;cursor:pointer}
.modal-close:hover{color:#ef4444}
.section-intro{background:var(--accent-bg);border:1px solid var(--accent-border);border-radius:12px;padding:20px;margin-bottom:24px;display:flex;align-items:center;gap:16px}
.section-intro-icon{font-size:2rem}
.section-intro h2{font-size:1.1rem;font-weight:700;color:var(--text)}
.section-intro p{color:var(--text2);font-size:.82rem;margin-top:3px}
@media(max-width:900px){.sidebar{width:200px}.main{margin-left:200px}}
@media(max-width:650px){.sidebar{display:none}.main{margin-left:0}}
</style>
</head>
<body>

<aside class="sidebar">
    <div class="sidebar-logo">
        <div style="display:flex;align-items:center;justify-content:space-between">
            <div class="icon">:3</div>
            <button class="tema-btn" onclick="temaDegistir()" title="Temayı değiştir" style="width:32px;height:32px;padding:0;flex-shrink:0">
                <span id="tema-icon">☀️</span>
            </button>
        </div>
        <h2>Aktif Kampüs</h2>
        <p>Yönetim Paneli</p>
        <span class="badge-admin">SİSTEM ADMİNİ</span>
    </div>
    <nav>
        <div class="nav-group">Genel</div>
        <a href="?sayfa=ana" class="<?= $sayfa==='ana'?'aktif':'' ?>">
            <span class="nav-icon">㋟</span> Ana Sayfa
        </a>
        <a href="admin_sifre_talepleri.php">
    <span class="nav-icon">🔑</span> Şifre Talepleri
</a>

        <div class="nav-group">Yönetim</div>
        <a href="?sayfa=kullanici_yonetimi" class="<?= $sayfa==='kullanici_yonetimi'?'aktif':'' ?>">
            <span class="nav-icon">▲</span> Kullanıcı Yönetimi
        </a>
        <a href="?sayfa=kulup_yonetimi" class="<?= $sayfa==='kulup_yonetimi'?'aktif':'' ?>">
            <span class="nav-icon">▲</span> Kulüp Yönetimi
        </a>
        <a href="?sayfa=etkinlik_denetimi" class="<?= $sayfa==='etkinlik_denetimi'?'aktif':'' ?>">
            <span class="nav-icon">▲</span> Etkinlik Denetimi
        </a>
        <a href="?sayfa=raporlar" class="<?= $sayfa==='raporlar'?'aktif':'' ?>">
            <span class="nav-icon">▲</span> Raporlama
        </a>
        <a href="?sayfa=admin_yonetimi" class="<?= $sayfa==='admin_yonetimi'?'aktif':'' ?>">
            <span class="nav-icon">▲</span> Admin Yönetimi
        </a>

        <div class="nav-group">Hızlı Erişim</div>
        <a href="events.php" target="_blank">
            <span class="nav-icon">▷</span> Etkinlik Paneli
        </a>
        <a href="panel.php" target="_blank">
            <span class="nav-icon">▷</span> Öğrenci Paneli
        </a>
    </nav>
    <div class="sidebar-footer">
        <div class="admin-info">
            <strong>☣ <?= temizle($_SESSION['admin_ad'] ?? 'Admin') ?></strong>
            <span>Sistem Yöneticisi</span>
        </div>
        <a href="admin_logout.php">← Çıkış Yap</a>
    </div>
</aside>

<main class="main">

<?php if ($mesaj): ?>
<div class="mesaj"><?= temizle($mesaj) ?></div>
<?php endif; ?>
<?php if ($hata): ?>
<div class="hata"><?= temizle($hata) ?></div>
<?php endif; ?>

<?php if ($sayfa === 'ana'): ?>

<div class="topbar">
    <div>
        <h1>(˶˃ᆺ˂˶) Genel Bakış</h1>
        <p>Sistemdeki tüm verilerin özeti</p>
    </div>
    <div class="topbar-right"></div>
</div>

<div class="stats-grid">
    <div class="stat-card c1">
        <span class="stat-icon">✰</span>
        <div class="stat-num"><?= $toplamOgrenci ?></div>
        <div class="stat-label">Toplam Öğrenci</div>
    </div>
    <div class="stat-card c2">
        <span class="stat-icon">✰</span>
        <div class="stat-num"><?= $toplamYonetici ?></div>
        <div class="stat-label">Kulüp Yöneticisi</div>
    </div>
    <div class="stat-card c3">
        <span class="stat-icon">✰</span>
        <div class="stat-num"><?= $toplamKulup ?></div>
        <div class="stat-label">Toplam Kulüp</div>
    </div>
    <div class="stat-card c4">
        <span class="stat-icon">✰</span>
        <div class="stat-num"><?= $toplamEtkinlik ?></div>
        <div class="stat-label">Toplam Etkinlik</div>
    </div>
    <div class="stat-card c5">
        <span class="stat-icon">✰</span>
        <div class="stat-num"><?= $toplamKatilim ?></div>
        <div class="stat-label">Toplam Katılım</div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
    <div class="panel">
        <div class="panel-header"><h3>☺ En Aktif Öğrenci</h3></div>
        <div class="panel-body">
            <?php if ($enAktifOgrenci): ?>
            <div style="display:flex;align-items:center;gap:12px">
                <div style="width:48px;height:48px;background:linear-gradient(135deg,#f59e0b,#ef4444);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.4rem">🥇</div>
                <div>
                    <div style="font-size:1rem;font-weight:700;color:var(--text)"><?= temizle($enAktifOgrenci['ad_soyad']) ?></div>
                    <div style="color:var(--text2);font-size:.8rem"><?= $enAktifOgrenci['sayi'] ?> etkinliğe katıldı</div>
                </div>
            </div>
            <?php else: ?>
            <p style="color:var(--text2);font-size:.85rem">Henüz katılım verisi yok.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header"><h3> ⋆˚꩜｡ En Popüler Etkinlik</h3></div>
        <div class="panel-body">
            <?php if ($enPopEtkinlik): ?>
            <div style="display:flex;align-items:center;gap:12px">
                <div style="width:48px;height:48px;background:linear-gradient(135deg,#3b82f6,#8b5cf6);border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.4rem">🔥</div>
                <div>
                    <div style="font-size:1rem;font-weight:700;color:var(--text)"><?= temizle($enPopEtkinlik['baslik']) ?></div>
                    <div style="color:var(--text2);font-size:.8rem"><?= $enPopEtkinlik['sayi'] ?> katılımcı</div>
                </div>
            </div>
            <?php else: ?>
            <p style="color:var(--text2);font-size:.85rem">Henüz katılım verisi yok.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="panel" style="margin-top:20px">
    <div class="panel-header">
        <h3>🔎︎ Son Etkinlikler</h3>
        <a href="?sayfa=etkinlik_denetimi" class="btn btn-ghost btn-sm">Tümünü gör →</a>
    </div>
    <div class="panel-body" style="padding:0">
        <table class="tbl">
            <thead>
                <tr><th>Etkinlik</th><th>Kulüp</th><th>Tarih</th><th>Kategori</th><th>Durum</th><th>Katılım</th></tr>
            </thead>
            <tbody>
            <?php foreach(array_slice($etkinlikler,0,6) as $e): ?>
            <tr>
                <td style="font-weight:600;color:var(--text)"><?= temizle($e['baslik']) ?></td>
                <td><?= temizle($e['kulup_adi']) ?></td>
                <td><?= temizle($e['tarih'] ?? '') ?></td>
                <td><span class="tag tag-blue"><?= temizle($e['kategori']) ?></span></td>
                <td>
                    <?php
                    $d = $e['durum'];
                    $cls = $d==='aktif'?'tag-green':($d==='pasif'?'tag-red':'tag-yellow');
                    echo "<span class='tag $cls'>".temizle($d)."</span>";
                    ?>
                </td>
                <td><?= (int)$e['katilimci_sayisi'] ?> / <?= (int)$e['kontenjan'] ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($sayfa === 'kullanici_yonetimi'): ?>

<div class="topbar">
    <div><h1> 🗣 Kullanıcı Yönetimi</h1><p>Öğrenciler ve kulüp yöneticileri</p></div>
    <div class="topbar-right">
        <button class="btn btn-primary" onclick="document.getElementById('modal-ogrenci').classList.add('open')">+ Öğrenci Ekle</button>
        <button class="btn btn-ghost" onclick="document.getElementById('modal-yonetici').classList.add('open')">+ Yönetici Ekle</button>
    </div>
</div>

<div class="panel">
    <div class="panel-header">
        <h3>𐦂𖨆𐀪𖠋  Öğrenciler <span class="tag tag-blue" style="margin-left:8px"><?= count($ogrenciler) ?></span></h3>
    </div>
    <div class="panel-body" style="padding:0">
        <table class="tbl">
            <thead><tr><th>#</th><th>Ad Soyad</th><th>Öğrenci No</th><th>E-posta</th><th>Bölüm</th><th>Sınıf</th><th>İşlem</th></tr></thead>
            <tbody>
            <?php if (empty($ogrenciler)): ?>
            <tr><td colspan="7" style="text-align:center;color:var(--text2);padding:24px">Kayıtlı öğrenci bulunamadı.</td></tr>
            <?php endif; ?>
            <?php foreach($ogrenciler as $o): ?>
            <tr>
                <td style="color:var(--text2)"><?= $o['id'] ?></td>
                <td style="font-weight:600;color:var(--text)"><?= temizle($o['ad_soyad']) ?></td>
                <td><?= temizle($o['ogrenci_no'] ?? '-') ?></td>
                <td><?= temizle($o['email']) ?></td>
                <td><?= temizle($o['bolum'] ?? '-') ?></td>
                <td><?= temizle($o['sinif'] ?? '-') ?></td>
                <td>
                    <div style="display:flex;gap:6px">
                        <button class="btn btn-ghost btn-sm" onclick="duzenleMod('<?= $o['id'] ?>','<?= addslashes($o['ad_soyad']) ?>','<?= addslashes($o['email']) ?>','ogrenci','0')">✏️</button>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Silmek istediğinize emin misiniz?')">
                            <input type="hidden" name="aksiyon" value="kullanici_sil">
                            <input type="hidden" name="id" value="<?= $o['id'] ?>">
                            <input type="hidden" name="tip" value="ogrenci">
                            <button type="submit" class="btn btn-danger btn-sm">🗑️</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <div class="panel-header">
        <h3>☻ Kulüp Yöneticileri <span class="tag tag-purple" style="margin-left:8px"><?= count($yoneticiler) ?></span></h3>
    </div>
    <div class="panel-body" style="padding:0">
        <table class="tbl">
            <thead><tr><th>#</th><th>Ad Soyad</th><th>E-posta</th><th>Kulüp</th><th>İşlem</th></tr></thead>
            <tbody>
            <?php if (empty($yoneticiler)): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--text2);padding:24px">Kayıtlı yönetici bulunamadı.</td></tr>
            <?php endif; ?>
            <?php foreach($yoneticiler as $y): ?>
            <tr>
                <td style="color:var(--text2)"><?= $y['id'] ?></td>
                <td style="font-weight:600;color:var(--text)"><?= temizle($y['ad_soyad']) ?></td>
                <td><?= temizle($y['email']) ?></td>
                <td><span class="tag tag-blue"><?= temizle($y['kulup_adi'] ?? 'Kulüp atanmadı') ?></span></td>
                <td>
                    <div style="display:flex;gap:6px">
                        <button class="btn btn-ghost btn-sm" onclick="duzenleMod('<?= $y['id'] ?>','<?= addslashes($y['ad_soyad']) ?>','<?= addslashes($y['email']) ?>','yonetici','<?= (int)($y['kulup_id'] ?? 0) ?>')">✏️</button>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Silmek istediğinize emin misiniz?')">
                            <input type="hidden" name="aksiyon" value="kullanici_sil">
                            <input type="hidden" name="id" value="<?= $y['id'] ?>">
                            <input type="hidden" name="tip" value="yonetici">
                            <button type="submit" class="btn btn-danger btn-sm">🗑️</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-overlay" id="modal-ogrenci">
    <div class="modal">
        <button class="modal-close" onclick="this.closest('.modal-overlay').classList.remove('open')">✕</button>
        <h3>𐦂𖨆𐀪𖠋  Yeni Öğrenci Ekle</h3>
        <form method="POST">
            <input type="hidden" name="aksiyon" value="ogrenci_ekle">
            <div class="form-grid">
                <div class="form-group"><label>AD SOYAD</label><input type="text" name="ad_soyad" required placeholder="Ahmet Yılmaz"></div>
                <div class="form-group"><label>ÖĞRENCİ NO</label><input type="text" name="ogrenci_no" required placeholder="2021001234"></div>
                <div class="form-group"><label>E-POSTA</label><input type="email" name="email" required placeholder="ogrenci@mail.com"></div>
                <div class="form-group"><label>BÖLÜM</label><input type="text" name="bolum" placeholder="Bilgisayar Müh."></div>
                <div class="form-group"><label>SINIF</label><select name="sinif"><?php for($i=1;$i<=6;$i++) echo "<option value='$i'>$i. Sınıf"; ?></select></div>
                <div class="form-group"><label>ŞİFRE</label><input type="text" name="sifre" value="123456"></div>
            </div>
            <div style="margin-top:20px;display:flex;gap:10px;justify-content:flex-end">
                <button type="button" class="btn btn-ghost" onclick="this.closest('.modal-overlay').classList.remove('open')">İptal</button>
                <button type="submit" class="btn btn-primary">Öğrenci Ekle</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="modal-yonetici">
    <div class="modal">
        <button class="modal-close" onclick="this.closest('.modal-overlay').classList.remove('open')">✕</button>
        <h3>☻ Yeni Kulüp Yöneticisi Ekle</h3>
        <form method="POST">
            <input type="hidden" name="aksiyon" value="yonetici_ekle">
            <div class="form-grid">
                <div class="form-group"><label>AD SOYAD</label><input type="text" name="ad_soyad" required placeholder="Mehmet Demir"></div>
                <div class="form-group"><label>E-POSTA</label><input type="email" name="email" required placeholder="yonetici@mail.com"></div>
                <div class="form-group"><label>ŞİFRE</label><input type="text" name="sifre" value="123456"></div>
                <div class="form-group">
                    <label>KULÜP</label>
                    <select name="kulup_id" required>
                        <option value="">Kulüp seç</option>
                        <?php foreach($kuluplar as $k): ?>
                        <option value="<?= $k['id'] ?>"><?= temizle($k['ad']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div style="margin-top:20px;display:flex;gap:10px;justify-content:flex-end">
                <button type="button" class="btn btn-ghost" onclick="this.closest('.modal-overlay').classList.remove('open')">İptal</button>
                <button type="submit" class="btn btn-primary">Yönetici Ekle</button>
            </div>
        </form>
    </div>
</div>

<div class="modal-overlay" id="modal-guncelle">
    <div class="modal">
        <button class="modal-close" onclick="this.closest('.modal-overlay').classList.remove('open')">✕</button>
        <h3>🖊 Kullanıcı Güncelle</h3>
        <form method="POST">
            <input type="hidden" name="aksiyon" value="kullanici_guncelle">
            <input type="hidden" name="id" id="g-id">
            <input type="hidden" name="tip" id="g-tip">
            <div class="form-grid">
                <div class="form-group">
                    <label>AD SOYAD</label>
                    <input type="text" name="ad_soyad" id="g-ad" required>
                </div>
                <div class="form-group">
                    <label>E-POSTA</label>
                    <input type="email" name="email" id="g-email" required>
                </div>
                <div class="form-group" id="g-kulup-wrap" style="display:none">
                    <label>KULÜP</label>
                    <select name="kulup_id" id="g-kulup-id">
                        <option value="">Kulüp seç</option>
                        <?php foreach($kuluplar as $k): ?>
                        <option value="<?= $k['id'] ?>"><?= temizle($k['ad']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div style="margin-top:20px;display:flex;gap:10px;justify-content:flex-end">
                <button type="button" class="btn btn-ghost" onclick="this.closest('.modal-overlay').classList.remove('open')">İptal</button>
                <button type="submit" class="btn btn-primary">Güncelle</button>
            </div>
        </form>
    </div>
</div>

<script>
function duzenleMod(id, ad, email, tip, kulupId) {
    document.getElementById('g-id').value = id;
    document.getElementById('g-ad').value = ad;
    document.getElementById('g-email').value = email;
    document.getElementById('g-tip').value = tip;

    var kulupWrap = document.getElementById('g-kulup-wrap');
    var kulupSelect = document.getElementById('g-kulup-id');

    if (tip === 'yonetici') {
        kulupWrap.style.display = 'flex';
        kulupSelect.required = true;
        kulupSelect.value = kulupId || '';
    } else {
        kulupWrap.style.display = 'none';
        kulupSelect.required = false;
        kulupSelect.value = '';
    }

    document.getElementById('modal-guncelle').classList.add('open');
}
</script>

<?php elseif ($sayfa === 'kulup_yonetimi'): ?>

<div class="topbar">
    <div><h1>📎. Kulüp Yönetimi</h1><p>Tüm kulüpleri görüntüle ve yönet</p></div>
    <div class="topbar-right">
        <button class="btn btn-primary" onclick="document.getElementById('modal-kulup').classList.add('open')">+ Kulüp Ekle</button>
    </div>
</div>

<div class="panel">
    <div class="panel-header">
        <h3>📎. Kulüp Listesi <span class="tag tag-blue" style="margin-left:8px"><?= count($kuluplar) ?></span></h3>
    </div>
    <div class="panel-body" style="padding:0">
        <table class="tbl">
            <thead><tr><th>#</th><th>Kulüp Adı</th><th>Kategori</th><th>Etkinlik Sayısı</th><th>İşlem</th></tr></thead>
            <tbody>
            <?php if (empty($kuluplar)): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--text2);padding:24px">Kayıtlı kulüp bulunamadı.</td></tr>
            <?php endif; ?>
            <?php foreach($kuluplar as $k): ?>
            <tr>
                <td style="color:var(--text2)"><?= $k['id'] ?></td>
                <td style="font-weight:600;color:var(--text)"><?= temizle($k['ad']) ?></td>
                <td><span class="tag tag-purple"><?= temizle($k['kategori'] ?? '-') ?></span></td>
                <td><span class="tag tag-green"><?= (int)$k['etkinlik_sayisi'] ?> etkinlik</span></td>
                <td>
                    <form method="POST" style="display:inline" onsubmit="return confirm('Kulübü silmek istediğinize emin misiniz?')">
                        <input type="hidden" name="aksiyon" value="kulup_sil">
                        <input type="hidden" name="id" value="<?= $k['id'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm">🗑️ Sil</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-overlay" id="modal-kulup">
    <div class="modal">
        <button class="modal-close" onclick="this.closest('.modal-overlay').classList.remove('open')">✕</button>
        <h3>📎. Yeni Kulüp Ekle</h3>
        <form method="POST">
            <input type="hidden" name="aksiyon" value="kulup_ekle">
            <div class="form-grid">
                <div class="form-group"><label>KULÜP ADI</label><input type="text" name="kulup_adi" required placeholder="Yazılım Kulübü"></div>
                <div class="form-group">
                    <label>KATEGORİ</label>
                    <select name="kategori">
                        <option value="Teknoloji">Teknoloji</option>
                        <option value="Sanat">Sanat</option>
                        <option value="Spor">Spor</option>
                        <option value="Bilim">Bilim</option>
                        <option value="Sosyal">Sosyal</option>
                        <option value="Müzik">Müzik</option>
                        <option value="Diğer">Diğer</option>
                    </select>
                </div>
                <div class="form-group" style="grid-column:1/-1"><label>AÇIKLAMA</label><textarea name="aciklama" rows="3" placeholder="Kulüp hakkında kısa açıklama..." style="resize:vertical"></textarea></div>
            </div>
            <div style="margin-top:20px;display:flex;gap:10px;justify-content:flex-end">
                <button type="button" class="btn btn-ghost" onclick="this.closest('.modal-overlay').classList.remove('open')">İptal</button>
                <button type="submit" class="btn btn-primary">Kulüp Ekle</button>
            </div>
        </form>
    </div>
</div>

<?php elseif ($sayfa === 'etkinlik_denetimi'): ?>

<div class="topbar">
    <div><h1>⋆✴︎˚｡⋆ Etkinlik Denetimi</h1><p>Sistemdeki tüm etkinlikleri yönet</p></div>
    <div class="topbar-right">
        <?php
        $aktifSayisi = count(array_filter($etkinlikler, fn($e)=>$e['durum']==='aktif'));
        $pasifSayisi = count(array_filter($etkinlikler, fn($e)=>$e['durum']==='pasif'));
        $tamSayisi   = count(array_filter($etkinlikler, fn($e)=>$e['durum']==='tamamlandi'));
        ?>
        <span class="tag tag-green">Aktif: <?= $aktifSayisi ?></span>
        <span class="tag tag-red">Pasif: <?= $pasifSayisi ?></span>
        <span class="tag tag-yellow">Tamamlandı: <?= $tamSayisi ?></span>
    </div>
</div>

<?php
$filtreCat = $_GET['kategori'] ?? '';
$gorunenEtkinlikler = $filtreCat ? array_filter($etkinlikler, fn($e)=>$e['kategori']===$filtreCat) : $etkinlikler;
$tumKategoriler = array_unique(array_column($etkinlikler, 'kategori'));
sort($tumKategoriler);
?>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px">
    <a href="?sayfa=etkinlik_denetimi" class="btn <?= !$filtreCat?'btn-primary':'btn-ghost' ?> btn-sm">Tümü (<?= count($etkinlikler) ?>)</a>
    <?php foreach($tumKategoriler as $kat): if(!$kat) continue; ?>
    <a href="?sayfa=etkinlik_denetimi&kategori=<?= urlencode($kat) ?>" class="btn <?= $filtreCat===$kat?'btn-primary':'btn-ghost' ?> btn-sm"><?= temizle($kat) ?></a>
    <?php endforeach; ?>
</div>

<div class="panel">
    <div class="panel-header"><h3>⋆✴︎˚｡⋆ Etkinlik Listesi</h3></div>
    <div class="panel-body" style="padding:0">
        <table class="tbl">
            <thead><tr><th>#</th><th>Etkinlik</th><th>Kulüp</th><th>Tarih / Saat</th><th>Kategori</th><th>Kontenjan</th><th>Katılım</th><th>Durum</th><th>İşlem</th></tr></thead>
            <tbody>
            <?php if (empty($etkinlikler)): ?>
            <tr><td colspan="9" style="text-align:center;color:var(--text2);padding:24px">Etkinlik bulunamadı.</td></tr>
            <?php endif; ?>
            <?php foreach($gorunenEtkinlikler as $e): ?>
            <tr>
                <td style="color:var(--text2)"><?= $e['id'] ?></td>
                <td style="font-weight:600;color:var(--text);max-width:160px"><?= temizle($e['baslik']) ?></td>
                <td style="color:var(--text2)"><?= temizle($e['kulup_adi']) ?></td>
                <td style="font-size:.78rem"><?= temizle($e['tarih'] ?? '') ?><br><span style="color:var(--text2)"><?= substr($e['saat']??'',0,5) ?></span></td>
                <td><span class="tag tag-blue"><?= temizle($e['kategori']) ?></span></td>
                <td><?= (int)$e['kontenjan'] ?></td>
                <td>
                    <?php $oran = $e['kontenjan']>0 ? round($e['katilimci_sayisi']/$e['kontenjan']*100) : 0; ?>
                    <div style="display:flex;align-items:center;gap:8px">
                        <span style="color:var(--text);font-size:.8rem"><?= (int)$e['katilimci_sayisi'] ?></span>
                        <div class="bar-wrap" style="width:60px"><div class="bar" style="width:<?= min(100,$oran) ?>%"></div></div>
                    </div>
                </td>
                <td>
                    <?php
                    $d=$e['durum'];
                    $cls=$d==='aktif'?'tag-green':($d==='pasif'?'tag-red':'tag-yellow');
                    echo "<span class='tag $cls'>".temizle($d)."</span>";
                    ?>
                </td>
                <td>
                    <div style="display:flex;gap:5px">
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="aksiyon" value="etkinlik_durum">
                            <input type="hidden" name="id" value="<?= $e['id'] ?>">
                            <select name="durum" onchange="this.form.submit()" style="background:var(--bg);border:1px solid #30363d;color:var(--text3);padding:4px 6px;border-radius:6px;font-size:.72rem;cursor:pointer">
                                <option value="aktif" <?= $e['durum']==='aktif'?'selected':'' ?>>Aktif</option>
                                <option value="pasif" <?= $e['durum']==='pasif'?'selected':'' ?>>Pasif</option>
                                <option value="tamamlandi" <?= $e['durum']==='tamamlandi'?'selected':'' ?>>Tamamlandı</option>
                            </select>
                        </form>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Bu etkinliği silmek istediğinize emin misiniz?')">
                            <input type="hidden" name="aksiyon" value="etkinlik_sil">
                            <input type="hidden" name="id" value="<?= $e['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">🗑️</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($sayfa === 'raporlar'): ?>

<div class="topbar">
    <div><h1>⌨ Raporlama</h1><p>Sistem analizi ve istatistikler</p></div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px">
    <div class="panel">
        <div class="panel-header"><h3>\( ﾟヮﾟ)/🏆 En Aktif Öğrenciler (Top 10)</h3></div>
        <div class="panel-body" style="padding:0">
            <table class="tbl">
                <thead><tr><th>Sıra</th><th>Öğrenci</th><th>Bölüm</th><th>Katılım</th><th>Puan</th></tr></thead>
                <tbody>
                <?php if (empty($enAktifler)): ?>
                <tr><td colspan="5" style="text-align:center;color:var(--text2);padding:20px">Veri bulunamadı.</td></tr>
                <?php endif; ?>
                <?php foreach($enAktifler as $i=>$o): ?>
                <tr>
                    <td><?php if($i===0) echo '🎖'; elseif($i===1) echo '🥈'; elseif($i===2) echo '🥉'; else echo '#'.($i+1); ?></td>
                    <td style="font-weight:600;color:var(--text)"><?= temizle($o['ad_soyad']) ?></td>
                    <td style="font-size:.78rem;color:var(--text2)"><?= temizle($o['bolum']??'-') ?></td>
                    <td><span class="tag tag-green"><?= (int)$o['katilim_sayisi'] ?></span></td>
                    <td><span class="tag tag-yellow">★ <?= (int)$o['toplam_puan'] ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header"><h3>,; (ง 🔥 ﾛ 🔥 )ง ;, En Popüler Etkinlikler</h3></div>
        <div class="panel-body" style="padding:0">
            <table class="tbl">
                <thead><tr><th>Sıra</th><th>Etkinlik</th><th>Kategori</th><th>Katılım</th></tr></thead>
                <tbody>
                <?php if (empty($enCokKatilim)): ?>
                <tr><td colspan="4" style="text-align:center;color:var(--text2);padding:20px">Veri bulunamadı.</td></tr>
                <?php endif; ?>
                <?php foreach($enCokKatilim as $i=>$e): ?>
                <tr>
                    <td><?= $i===0?'🥇':($i===1?'🥈':($i===2?'🥉':'#'.($i+1))) ?></td>
                    <td style="font-weight:600;color:var(--text);font-size:.82rem"><?= temizle($e['baslik']) ?></td>
                    <td><span class="tag tag-blue"><?= temizle($e['kategori']) ?></span></td>
                    <td><span class="tag tag-green"><?= (int)$e['katilimci'] ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:24px">
    <div class="panel">
        <div class="panel-header"><h3>📎 En Popüler Kulüpler</h3></div>
        <div class="panel-body" style="padding:0">
            <table class="tbl">
                <thead><tr><th>Kulüp</th><th>Etkinlik</th><th>Katılım</th></tr></thead>
                <tbody>
                <?php if (empty($enPopKuluplar)): ?>
                <tr><td colspan="3" style="text-align:center;color:var(--text2);padding:20px">Veri bulunamadı.</td></tr>
                <?php endif; ?>
                <?php foreach($enPopKuluplar as $k): ?>
                <tr>
                    <td style="font-weight:600;color:var(--text)"><?= temizle($k['kulup_adi']) ?></td>
                    <td><span class="tag tag-blue"><?= (int)$k['etkinlik_sayisi'] ?></span></td>
                    <td><span class="tag tag-green"><?= (int)$k['toplam_katilim'] ?></span></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header"><h3>*ੈ✩‧₊˚ Kategori Bazlı Etkinlikler</h3></div>
        <div class="panel-body">
            <?php if (empty($kategoriDagilim)): ?>
            <p style="color:var(--text2);font-size:.85rem">Veri bulunamadı.</p>
            <?php endif; ?>
            <?php
            $maxSayi = !empty($kategoriDagilim) ? max(array_column($kategoriDagilim,'sayi')) : 1;
            $renkler = ['tag-blue','tag-green','tag-yellow','tag-purple','tag-red'];
            foreach($kategoriDagilim as $i=>$k):
            $pct = round($k['sayi']/$maxSayi*100);
            ?>
            <div style="margin-bottom:14px">
                <div style="display:flex;justify-content:space-between;margin-bottom:5px">
                    <span style="color:var(--text3);font-size:.82rem;font-weight:600"><?= temizle($k['kategori']) ?></span>
                    <span class="tag <?= $renkler[$i%count($renkler)] ?>"><?= $k['sayi'] ?> etkinlik</span>
                </div>
                <div class="bar-wrap"><div class="bar" style="width:<?= $pct ?>%"></div></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h3>જ⁀➴Öğrenci Katılım Oranları</h3></div>
    <div class="panel-body" style="padding:0">
        <table class="tbl">
            <thead><tr><th>Öğrenci</th><th>Toplam Başvuru</th><th>Onaylanan</th><th>Katılım Oranı</th></tr></thead>
            <tbody>
            <?php if (empty($katilimOranlari)): ?>
            <tr><td colspan="4" style="text-align:center;color:var(--text2);padding:24px">Veri bulunamadı.</td></tr>
            <?php endif; ?>
            <?php foreach($katilimOranlari as $o): ?>
            <tr>
                <td style="font-weight:600;color:var(--text)"><?= temizle($o['ad_soyad']) ?></td>
                <td><?= (int)$o['toplam_basvuru'] ?></td>
                <td><?= (int)$o['onaylanan'] ?></td>
                <td>
                    <div style="display:flex;align-items:center;gap:10px">
                        <div class="bar-wrap" style="width:80px"><div class="bar" style="width:<?= min(100,(float)$o['oran']) ?>%"></div></div>
                        <span style="color:var(--text);font-size:.8rem;min-width:36px"><?= $o['oran'] ?>%</span>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php elseif ($sayfa === 'admin_yonetimi'): ?>

<div class="topbar">
    <div><h1>🔒︎ Admin Yönetimi</h1><p>Sistem adminlerini ekle, görüntüle ve sil</p></div>
    <div class="topbar-right">
        <button class="btn btn-primary" onclick="document.getElementById('modal-admin').classList.add('open')">+ Admin Ekle</button>
    </div>
</div>

<div class="section-intro">
    <div class="section-intro-icon">☠︎︎</div>
    <div>
        <h2>Dikkat: Yüksek Yetkili Alan</h2>
        <p>Bu sayfadaki adminler sisteme tam erişime sahiptir. Güvenilir kişiler dışında admin eklemeyin. Kendi hesabınızı silemezsiniz; sistemde en az bir admin bulunması zorunludur.</p>
    </div>
</div>

<div class="panel">
    <div class="panel-header">
        <h3>🔒︎ Admin Listesi <span class="tag tag-yellow" style="margin-left:8px"><?= count($adminListesi) ?></span></h3>
    </div>
    <div class="panel-body" style="padding:0">
        <table class="tbl">
            <thead>
                <tr><th>#</th><th>Ad Soyad</th><th>E-posta</th><th>Eklenme Tarihi</th><th>İşlem</th></tr>
            </thead>
            <tbody>
            <?php if (empty($adminListesi)): ?>
            <tr><td colspan="5" style="text-align:center;color:var(--text2);padding:24px">Admin bulunamadı.</td></tr>
            <?php endif; ?>
            <?php foreach($adminListesi as $a): ?>
            <tr>
                <td style="color:var(--text2)"><?= $a['id'] ?></td>
                <td style="font-weight:600;color:var(--text)"><?= temizle($a['ad']) ?></td>
                <td><?= temizle($a['email']) ?></td>
                <td style="color:var(--text2);font-size:.78rem"><?= temizle($a['created_at']) ?></td>
                <td>
                    <?php if ((int)$a['id'] === (int)$_SESSION['admin_id']): ?>
                        <span class="tag tag-green">✓ Aktif Oturum (Siz)</span>
                    <?php else: ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Bu admini silmek istediğinize emin misiniz?')">
                            <input type="hidden" name="aksiyon" value="admin_sil">
                            <input type="hidden" name="id" value="<?= $a['id'] ?>">
                            <button type="submit" class="btn btn-danger btn-sm">🗑️ Sil</button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal-overlay" id="modal-admin">
    <div class="modal">
        <button class="modal-close" onclick="this.closest('.modal-overlay').classList.remove('open')">✕</button>
        <h3>🔒︎ Yeni Admin Ekle</h3>
        <form method="POST">
            <input type="hidden" name="aksiyon" value="admin_ekle">
            <div class="form-grid">
                <div class="form-group"><label>AD SOYAD</label><input type="text" name="ad" required placeholder="Ali Veli"></div>
                <div class="form-group"><label>E-POSTA</label><input type="email" name="email" required placeholder="ali@kampus.com"></div>
                <div class="form-group" style="grid-column:1/-1"><label>ŞİFRE (en az 6 karakter)</label><input type="password" name="sifre" required placeholder="••••••••" minlength="6"></div>
            </div>
            <div style="margin-top:20px;display:flex;gap:10px;justify-content:flex-end">
                <button type="button" class="btn btn-ghost" onclick="this.closest('.modal-overlay').classList.remove('open')">İptal</button>
                <button type="submit" class="btn btn-primary">Admin Ekle</button>
            </div>
        </form>
    </div>
</div>

<?php endif; ?>

</main>

<script>
document.querySelectorAll('.modal-overlay').forEach(function(overlay) {
    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) overlay.classList.remove('open');
    });
});

function temaDegistir() {
    var html = document.documentElement;
    var current = html.getAttribute('data-tema') || 'dark';
    var yeni = current === 'dark' ? 'light' : 'dark';
    html.setAttribute('data-tema', yeni);
    localStorage.setItem('admin-tema', yeni);
    document.getElementById('tema-icon').textContent = yeni === 'dark' ? '✴︎' : '⏾';
}

(function() {
    var kayitli = localStorage.getItem('admin-tema') || 'dark';
    document.documentElement.setAttribute('data-tema', kayitli);
    var icon = document.getElementById('tema-icon');
    if (icon) icon.textContent = kayitli === 'dark' ? '✴︎' : '⏾';
})();
</script>

</body>
</html>
