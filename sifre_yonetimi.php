<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'db.php';

if (!isset($db)) {
    die("Hata: db.php içerisindeki \$db değişkenine ulaşılamadı.");
}

function temizle($deger)
{
    return htmlspecialchars((string)$deger, ENT_QUOTES, 'UTF-8');
}

$mesaj = "";
$hata = "";
$emailDegeri = "";
$onayliToken = "";

if (isset($_POST['iste_gonder'])) {
    $email = trim($_POST['email'] ?? '');
    $emailDegeri = $email;

    if ($email === '') {
        $hata = "Lütfen e-posta adresinizi girin.";
    } else {
        $stmt = $db->prepare("
            SELECT id, email, 'ogrenci' AS tip
            FROM ogrenciler
            WHERE LOWER(TRIM(email)) = LOWER(TRIM(?))
            LIMIT 1
        ");
        $stmt->execute([$email]);
        $kullanici = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$kullanici) {
            $stmt = $db->prepare("
                SELECT id, email, 'yonetici' AS tip
                FROM yoneticiler
                WHERE LOWER(TRIM(email)) = LOWER(TRIM(?))
                LIMIT 1
            ");
            $stmt->execute([$email]);
            $kullanici = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!$kullanici) {
            $stmt = $db->prepare("
                SELECT id, email, 'admin' AS tip
                FROM adminler
                WHERE LOWER(TRIM(email)) = LOWER(TRIM(?))
                LIMIT 1
            ");
            $stmt->execute([$email]);
            $kullanici = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!$kullanici) {
            $hata = "Bu e-posta adresi sistemde kayıtlı değil.";
        } else {
            $suAn = date("Y-m-d H:i:s");
            $kayitliEmail = $kullanici['email'];

            $stmt = $db->prepare("
                SELECT id, token, durum, expires_at
                FROM sifre_sifirlama_talepleri
                WHERE LOWER(TRIM(email)) = LOWER(TRIM(?))
                ORDER BY requested_at DESC, id DESC
                LIMIT 1
            ");
            $stmt->execute([$kayitliEmail]);
            $sonTalep = $stmt->fetch(PDO::FETCH_ASSOC);

if ($sonTalep && $sonTalep['durum'] === 'beklemede') {
    $mesaj = "Talebiniz alındı. Admin onayı bekleniyor.";
} elseif ($sonTalep && $sonTalep['durum'] === 'reddedildi') {
    $hata = "Şifre sıfırlama isteğiniz reddedildi. İsterseniz biraz sonra tekrar deneyebilirsiniz.";
} elseif (
    $sonTalep
    && $sonTalep['durum'] === 'onaylandi'
    && !empty($sonTalep['token'])
    && !empty($sonTalep['expires_at'])
    && $sonTalep['expires_at'] > $suAn
) {
    $onayliToken = $sonTalep['token'];
    $mesaj = "Talebiniz onaylandı. Yeni şifrenizi belirleyebilirsiniz.";
} else {

                if (
                    $sonTalep
                    && $sonTalep['durum'] === 'onaylandi'
                    && !empty($sonTalep['expires_at'])
                    && $sonTalep['expires_at'] <= $suAn
                ) {
                    $stmt = $db->prepare("
                        UPDATE sifre_sifirlama_talepleri
                        SET durum = 'suresi_doldu'
                        WHERE id = ?
                    ");
                    $stmt->execute([$sonTalep['id']]);
                }

                $stmt = $db->prepare("
                    INSERT INTO sifre_sifirlama_talepleri (ogrenci_id, email, durum, requested_at)
                    VALUES (?, ?, 'beklemede', NOW())
                ");
                $stmt->execute([$kullanici['id'], $kayitliEmail]);

                if ($kullanici['tip'] === 'ogrenci') {
                    $stmt = $db->prepare("
                        UPDATE ogrenciler
                        SET reset_status = 'beklemede',
                            reset_token = NULL,
                            reset_expires = NULL,
                            reset_requested_at = NOW(),
                            reset_approved_at = NULL
                        WHERE id = ?
                    ");
                    $stmt->execute([$kullanici['id']]);
                }

                $mesaj = "Talebiniz alındı. Admin onayı bekleniyor.";
            }
        }
    }
}

if (isset($_POST['sifre_guncelle'])) {
    $token = $_POST['token'] ?? '';
    $yeniSifre = $_POST['yeni_sifre'] ?? '';
    $yeniSifreTekrar = $_POST['yeni_sifre_tekrar'] ?? '';

    if (strlen($yeniSifre) < 6) {
        $hata = "Şifre en az 6 karakter olmalıdır.";
        $onayliToken = $token;
    } elseif ($yeniSifre !== $yeniSifreTekrar) {
        $hata = "Şifreler birbiriyle aynı değil.";
        $onayliToken = $token;
    } else {
        $suAn = date("Y-m-d H:i:s");

        $stmt = $db->prepare("
            SELECT id, email
            FROM sifre_sifirlama_talepleri
            WHERE token = ?
              AND durum = 'onaylandi'
              AND expires_at > ?
            LIMIT 1
        ");
        $stmt->execute([$token, $suAn]);
        $talep = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($talep) {
            $hashliSifre = password_hash($yeniSifre, PASSWORD_DEFAULT);

            $stmt = $db->prepare("
                SELECT id
                FROM ogrenciler
                WHERE LOWER(TRIM(email)) = LOWER(TRIM(?))
                LIMIT 1
            ");
            $stmt->execute([$talep['email']]);
            $ogrenciMi = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($ogrenciMi) {
                $stmt = $db->prepare("
                    UPDATE ogrenciler
                    SET sifre = ?,
                        reset_status = NULL,
                        reset_token = NULL,
                        reset_expires = NULL,
                        reset_requested_at = NULL,
                        reset_approved_at = NULL
                    WHERE id = ?
                ");
                $stmt->execute([$hashliSifre, $ogrenciMi['id']]);
            } else {
                $stmt = $db->prepare("
                    SELECT id
                    FROM yoneticiler
                    WHERE LOWER(TRIM(email)) = LOWER(TRIM(?))
                    LIMIT 1
                ");
                $stmt->execute([$talep['email']]);
                $yoneticiMi = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($yoneticiMi) {
                    $stmt = $db->prepare("
                        UPDATE yoneticiler
                        SET sifre = ?
                        WHERE id = ?
                    ");
                    $stmt->execute([$hashliSifre, $yoneticiMi['id']]);
                } else {
                    $stmt = $db->prepare("
                        SELECT id
                        FROM adminler
                        WHERE LOWER(TRIM(email)) = LOWER(TRIM(?))
                        LIMIT 1
                    ");
                    $stmt->execute([$talep['email']]);
                    $adminMi = $stmt->fetch(PDO::FETCH_ASSOC);

                    if ($adminMi) {
                        $stmt = $db->prepare("
                            UPDATE adminler
                            SET sifre = ?
                            WHERE id = ?
                        ");
                        $stmt->execute([$hashliSifre, $adminMi['id']]);
                    } else {
                        $hata = "Bu e-posta için kullanıcı bulunamadı.";
                        $onayliToken = $token;
                    }
                }
            }

            if (!$hata) {
                $stmt = $db->prepare("
                    UPDATE sifre_sifirlama_talepleri
                    SET durum = 'kullanildi'
                    WHERE id = ?
                ");
                $stmt->execute([$talep['id']]);

                header("Location: login.php?sifre_guncellendi=1");
                exit;
            }
        } else {
            $hata = "Geçersiz, onaylanmamış veya süresi dolmuş işlem.";
        }
    }
}

if (isset($_GET['token']) && !isset($_POST['sifre_guncelle'])) {
    $token = $_GET['token'];

    $stmt = $db->prepare("
        SELECT id
        FROM sifre_sifirlama_talepleri
        WHERE token = ?
          AND durum = 'onaylandi'
          AND expires_at > ?
        LIMIT 1
    ");
    $stmt->execute([$token, date("Y-m-d H:i:s")]);

    if ($stmt->fetch(PDO::FETCH_ASSOC)) {
        $onayliToken = $token;
        $mesaj = "Talebiniz onaylandı. Yeni şifrenizi belirleyebilirsiniz.";
    } else {
        $hata = "Geçersiz, onaylanmamış veya süresi dolmuş link.";
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Şifre Yönetimi</title>
<style>
*{box-sizing:border-box}
body{font-family:Arial,sans-serif;background:linear-gradient(135deg,#ecfdf5,#f7fee7);display:flex;justify-content:center;align-items:center;min-height:100vh;margin:0}
.form-konteynir{background:#fff;max-width:430px;width:90%;padding:34px 30px;border-radius:14px;box-shadow:0 16px 40px rgba(22,101,52,.12);border:1px solid #dcfce7}
h2{text-align:center;color:#14532d;margin:0 0 18px;font-size:24px}
p{color:#3f4f46;font-size:14px;line-height:1.5;margin:0 0 14px;text-align:center}
input{width:100%;padding:13px 14px;margin:8px 0;border:1px solid #bbf7d0;border-radius:9px;outline:none;font-size:14px;background:#fbfffd}
input:focus{border-color:#22c55e;box-shadow:0 0 0 3px rgba(34,197,94,.14)}
button{width:100%;padding:13px;border:0;border-radius:9px;background:#16a34a;color:#fff;font-size:15px;font-weight:700;cursor:pointer;margin-top:8px}
button:hover{background:#15803d}
.mesaj,.hata{padding:13px 14px;margin-bottom:16px;border-radius:10px;word-wrap:break-word;font-size:14px;text-align:center}
.mesaj{background:#ecfdf5;color:#166534;border:1px solid #bbf7d0}
.hata{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}
.link-don{display:block;text-align:center;margin-top:16px;color:#15803d;text-decoration:none;font-size:14px;font-weight:600}
.link-don:hover{color:#166534}
.alt-aciklama{font-size:12px;color:#6b7280;text-align:center;margin-top:12px}
</style>
</head>
<body>

<div class="form-konteynir">
    <h2>Şifre Yönetimi</h2>

    <?php if ($mesaj): ?>
        <div class="mesaj"><?= temizle($mesaj) ?></div>
    <?php endif; ?>

    <?php if ($hata): ?>
        <div class="hata"><?= temizle($hata) ?></div>
    <?php endif; ?>

    <?php if (!empty($onayliToken)): ?>
        <form method="POST">
            <input type="hidden" name="token" value="<?= temizle($onayliToken) ?>">
            <p>Yeni şifrenizi belirleyin.</p>
            <input type="password" name="yeni_sifre" placeholder="Yeni Şifre" required minlength="6">
            <input type="password" name="yeni_sifre_tekrar" placeholder="Yeni Şifre Tekrar" required minlength="6">
            <button type="submit" name="sifre_guncelle">Şifreyi Güncelle</button>
        </form>
    <?php else: ?>
        <form method="POST">
            <p>Şifre sıfırlama talebi için kayıtlı e-posta adresinizi girin.</p>
            <input type="email" name="email" placeholder="E-posta Adresiniz" value="<?= temizle($emailDegeri) ?>" required>
            <button type="submit" name="iste_gonder">Talep Gönder</button>
            <div class="alt-aciklama">Onaylandıktan sonra bu sayfadan yeni şifre belirleyebilirsiniz.</div>
        </form>
    <?php endif; ?>

    <a href="login.php" class="link-don">Giriş Ekranına Dön</a>
</div>

</body>
</html>
