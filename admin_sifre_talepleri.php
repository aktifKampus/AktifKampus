<?php
session_start();

if (!isset($_SESSION['admin_id'])) {
    header('Location: admin_login.php');
    exit;
}

require_once 'db.php';

if (!isset($db)) {
    die("Hata: db.php içerisindeki \$db değişkenine ulaşılamadı.");
}

function temizle($d)
{
    return htmlspecialchars((string)$d, ENT_QUOTES, 'UTF-8');
}

$mesaj = '';
$hata = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksiyon = $_POST['aksiyon'] ?? '';
    $talepId = (int)($_POST['talep_id'] ?? 0);

    if ($aksiyon === 'onayla' && $talepId > 0) {
        try {
            $token = bin2hex(random_bytes(16));
            $sure = date("Y-m-d H:i:s", strtotime("+1 hour"));

            $stmt = $db->prepare("
                UPDATE sifre_sifirlama_talepleri
                SET durum = 'onaylandi',
                    token = ?,
                    approved_at = NOW(),
                    expires_at = ?
                WHERE id = ?
                  AND durum = 'beklemede'
            ");
            $stmt->execute([$token, $sure, $talepId]);

            if ($stmt->rowCount() > 0) {
                $ogrenciStmt = $db->prepare("
                    UPDATE ogrenciler o
                    JOIN sifre_sifirlama_talepleri t
                        ON TRIM(o.email) COLLATE utf8mb4_general_ci = TRIM(t.email) COLLATE utf8mb4_general_ci
                    SET o.reset_status = 'onaylandi',
                        o.reset_token = t.token,
                        o.reset_expires = t.expires_at,
                        o.reset_approved_at = NOW()
                    WHERE t.id = ?
                ");
                $ogrenciStmt->execute([$talepId]);

                $mesaj = "Talep onaylandı. Link: sifre_yonetimi.php?token=" . $token;
            } else {
                $hata = "Talep bulunamadı veya daha önce işlem yapılmış.";
            }
        } catch (PDOException $e) {
            $hata = "Hata: " . $e->getMessage();
        }
    }

    if ($aksiyon === 'reddet' && $talepId > 0) {
        try {
            $stmt = $db->prepare("
                UPDATE sifre_sifirlama_talepleri
                SET durum = 'reddedildi'
                WHERE id = ?
                  AND durum = 'beklemede'
            ");
            $stmt->execute([$talepId]);

            $mesaj = "Talep reddedildi.";
        } catch (PDOException $e) {
            $hata = "Hata: " . $e->getMessage();
        }
    }
}

try {
    $stmt = $db->prepare("
        SELECT
            t.id AS talep_id,
            t.email,
            t.token,
            t.durum,
            t.requested_at,
            t.approved_at,
            t.expires_at,
            COALESCE(o.ad_soyad, y.ad_soyad, a.ad, 'Kullanıcı bulunamadı') AS ad_soyad,
            o.ogrenci_no,
            CASE
                WHEN o.id IS NOT NULL THEN 'Öğrenci'
                WHEN y.id IS NOT NULL THEN 'Yönetici'
                WHEN a.id IS NOT NULL THEN 'Admin'
                ELSE 'Bilinmiyor'
            END AS kullanici_tipi
        FROM sifre_sifirlama_talepleri t
        LEFT JOIN ogrenciler o
            ON TRIM(o.email) COLLATE utf8mb4_general_ci = TRIM(t.email) COLLATE utf8mb4_general_ci
        LEFT JOIN yoneticiler y
            ON TRIM(y.email) COLLATE utf8mb4_general_ci = TRIM(t.email) COLLATE utf8mb4_general_ci
        LEFT JOIN adminler a
            ON TRIM(a.email) COLLATE utf8mb4_general_ci = TRIM(t.email) COLLATE utf8mb4_general_ci
        ORDER BY
            CASE
                WHEN t.durum = 'beklemede' THEN 1
                WHEN t.durum = 'onaylandi' THEN 2
                ELSE 3
            END,
            t.requested_at DESC
    ");
    $stmt->execute();
    $talepler = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $talepler = [];
    $hata = "Talepler alınamadı: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Şifre Talepleri - Admin</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:#0d0d0d;color:#f0f0f0;padding:30px}
.container{max-width:1200px;margin:0 auto}
.header{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px;gap:16px}
h1{margin:0;font-size:24px}
p{color:#a0a0a0}
.card{background:#141414;border:1px solid #2a2a2a;border-radius:12px;overflow:hidden}
table{width:100%;border-collapse:collapse}
th,td{padding:13px 14px;border-bottom:1px solid #2a2a2a;text-align:left;font-size:14px;vertical-align:top}
th{color:#a0a0a0;font-size:12px;text-transform:uppercase}
td{color:#ddd}
.badge{display:inline-block;padding:4px 9px;border-radius:99px;font-size:12px;font-weight:bold}
.beklemede{background:rgba(245,158,11,.12);color:#fbbf24;border:1px solid rgba(245,158,11,.25)}
.onaylandi{background:rgba(16,185,129,.12);color:#6ee7b7;border:1px solid rgba(16,185,129,.25)}
.reddedildi{background:rgba(239,68,68,.12);color:#fca5a5;border:1px solid rgba(239,68,68,.25)}
.kullanildi{background:rgba(59,130,246,.12);color:#93c5fd;border:1px solid rgba(59,130,246,.25)}
.tip-ogrenci{background:rgba(59,130,246,.12);color:#93c5fd;border:1px solid rgba(59,130,246,.25)}
.tip-yonetici{background:rgba(168,85,247,.12);color:#d8b4fe;border:1px solid rgba(168,85,247,.25)}
.tip-admin{background:rgba(244,63,94,.12);color:#fda4af;border:1px solid rgba(244,63,94,.25)}
.tip-bilinmiyor{background:rgba(255,255,255,.08);color:#ddd;border:1px solid rgba(255,255,255,.16)}
.btn{border:none;border-radius:7px;padding:8px 12px;cursor:pointer;font-weight:bold}
.btn-onay{background:#f0f0f0;color:#0d0d0d}
.btn-red{background:rgba(239,68,68,.14);color:#fca5a5;border:1px solid rgba(239,68,68,.25)}
.btn-link{display:inline-block;color:#f0f0f0;text-decoration:none;border:1px solid #333;padding:9px 13px;border-radius:8px;white-space:nowrap}
.actions{display:flex;gap:8px;flex-wrap:wrap}
.mesaj{background:rgba(16,185,129,.08);border:1px solid rgba(16,185,129,.2);color:#6ee7b7;padding:12px 16px;border-radius:8px;margin-bottom:16px;word-break:break-word}
.hata{background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);color:#fca5a5;padding:12px 16px;border-radius:8px;margin-bottom:16px}
.link-text{word-break:break-all;color:#93c5fd;font-size:13px}
.small{color:#a0a0a0;font-size:12px;margin-top:4px}
.email-wrap{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
@media(max-width:800px){body{padding:16px}.header{align-items:flex-start;flex-direction:column}.card{overflow-x:auto}table{min-width:950px}}
</style>
</head>
<body>

<div class="container">
    <div class="header">
        <div>
            <h1>Şifre Sıfırlama Talepleri</h1>
            <p>Öğrenci, yönetici ve admin şifre yenileme istekleri.</p>
        </div>

        <a href="admin_panel.php" class="btn-link">Admin Paneline Dön</a>
    </div>

    <?php if ($mesaj): ?>
        <div class="mesaj"><?= temizle($mesaj) ?></div>
    <?php endif; ?>

    <?php if ($hata): ?>
        <div class="hata"><?= temizle($hata) ?></div>
    <?php endif; ?>

    <div class="card">
        <table>
            <thead>
                <tr>
                    <th>Talep #</th>
                    <th>Kullanıcı</th>
                    <th>Öğrenci No</th>
                    <th>E-posta</th>
                    <th>Durum</th>
                    <th>Talep Tarihi</th>
                    <th>Link / İşlem</th>
                </tr>
            </thead>

            <tbody>
            <?php if (empty($talepler)): ?>
                <tr>
                    <td colspan="7" style="text-align:center;color:#a0a0a0;padding:30px;">
                        Henüz şifre sıfırlama talebi yok.
                    </td>
                </tr>
            <?php endif; ?>

            <?php foreach ($talepler as $t): ?>
                <?php
                    $tipClass = 'tip-bilinmiyor';

                    if ($t['kullanici_tipi'] === 'Öğrenci') {
                        $tipClass = 'tip-ogrenci';
                    } elseif ($t['kullanici_tipi'] === 'Yönetici') {
                        $tipClass = 'tip-yonetici';
                    } elseif ($t['kullanici_tipi'] === 'Admin') {
                        $tipClass = 'tip-admin';
                    }
                ?>
                <tr>
                    <td><?= (int)$t['talep_id'] ?></td>
                    <td><?= temizle($t['ad_soyad']) ?></td>
                    <td><?= $t['kullanici_tipi'] === 'Öğrenci' ? temizle($t['ogrenci_no'] ?? '-') : '-' ?></td>
                    <td>
                        <div class="email-wrap">
                            <span><?= temizle($t['email']) ?></span>
                            <span class="badge <?= $tipClass ?>"><?= temizle($t['kullanici_tipi']) ?></span>
                        </div>
                    </td>
                    <td>
                        <?php if ($t['durum'] === 'beklemede'): ?>
                            <span class="badge beklemede">Beklemede</span>
                        <?php elseif ($t['durum'] === 'onaylandi'): ?>
                            <span class="badge onaylandi">Onaylandı</span>
                        <?php elseif ($t['durum'] === 'kullanildi'): ?>
                            <span class="badge kullanildi">Kullanıldı</span>
                        <?php else: ?>
                            <span class="badge reddedildi"><?= temizle($t['durum']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= temizle($t['requested_at'] ?? '-') ?></td>
                    <td>
                        <?php if ($t['durum'] === 'beklemede'): ?>
                            <div class="actions">
                                <form method="POST">
                                    <input type="hidden" name="aksiyon" value="onayla">
                                    <input type="hidden" name="talep_id" value="<?= (int)$t['talep_id'] ?>">
                                    <button type="submit" class="btn btn-onay">Onayla</button>
                                </form>

                                <form method="POST" onsubmit="return confirm('Bu talebi reddetmek istediğinize emin misiniz?')">
                                    <input type="hidden" name="aksiyon" value="reddet">
                                    <input type="hidden" name="talep_id" value="<?= (int)$t['talep_id'] ?>">
                                    <button type="submit" class="btn btn-red">Reddet</button>
                                </form>
                            </div>
                        <?php elseif ($t['durum'] === 'onaylandi'): ?>
                            <div class="link-text">
                                sifre_yonetimi.php?token=<?= temizle($t['token']) ?>
                            </div>
                            <div class="small">
                                Onay: <?= temizle($t['approved_at'] ?? '-') ?><br>
                                Son geçerlilik: <?= temizle($t['expires_at'] ?? '-') ?>
                            </div>
                        <?php else: ?>
                            <span class="small">İşlem kapandı.</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>
