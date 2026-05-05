<?php
session_start();

if (isset($_SESSION['ogrenci_id'])) {
    header('Location: panel.php');
    exit;
}

require_once 'db.php';

$hata = '';
$form = [
    'ad_soyad' => '',
    'ogrenci_no' => '',
    'email' => '',
    'bolum' => '',
    'sinif' => '',
];

$bolumSecenekleri = [
    'Bilgisayar Programcılığı',
    'Bilgisayar Mühendisliği',
    'Yazılım Mühendisliği',
    'Elektrik Elektronik Mühendisliği',
    'Elektronik Haberleşme Mühendisliği',
    'Makine Mühendisliği',
    'İnsaat Mühendisliği',
    'Endüstri Mühendisliği',
    'Mekatronik Mühendisliği',
    'Yönetim Bilişim Sistemleri',
    'Grafik Tasarım',
    'Görsel İletişim Tasarımı',
    'Muhasebe',
    'Psikoloji',
    'Sosyoloji',
    'İşletme',
    'İktisat',
    'Maliye',
    'Uluslararası İlişkiler',
    'Halkla İlişkiler ve Reklamcılık',
    'Radyo Televizyon ve Sinema',
    'Türk Dili ve Edebiyatı',
    'İngiliz Dili ve Edebiyatı',
    'Mimarlık',
    'İç Mimarlik',
    'Hukuk',
    'Hemşirelik',
    'Tıp',
    'Diş Hekimliği',
    'Eczacılık',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['ad_soyad'] = trim($_POST['ad_soyad'] ?? '');
    $form['ogrenci_no'] = trim($_POST['ogrenci_no'] ?? '');
    $form['email'] = trim($_POST['email'] ?? '');
    $form['bolum'] = trim($_POST['bolum'] ?? '');
    $form['sinif'] = trim($_POST['sinif'] ?? '');
    $sifre = $_POST['sifre'] ?? '';
    $sifre_tekrar = $_POST['sifre_tekrar'] ?? '';

    if (
        $form['ad_soyad'] === ''
        || $form['ogrenci_no'] === ''
        || $form['email'] === ''
        || $form['bolum'] === ''
        || $form['sinif'] === ''
        || $sifre === ''
        || $sifre_tekrar === ''
    ) {
        $hata = 'Tum alanlari doldurunuz.';
    } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $hata = 'Gecerli bir e-posta adresi giriniz.';
    } elseif (!ctype_digit($form['sinif']) || (int) $form['sinif'] < 1 || (int) $form['sinif'] > 6) {
        $hata = 'Sinif bilgisi 1 ile 6 arasinda olmalidir.';
    } elseif (strlen($sifre) < 6) {
        $hata = 'Sifre en az 6 karakter olmalidir.';
    } elseif ($sifre !== $sifre_tekrar) {
        $hata = 'Sifreler birbiriyle ayni degil.';
    } else {
        $kontrol = $db->prepare(
            'SELECT id
             FROM ogrenciler
             WHERE email = :email OR ogrenci_no = :ogrenci_no
             LIMIT 1'
        );
        $kontrol->execute([
            'email' => $form['email'],
            'ogrenci_no' => $form['ogrenci_no'],
        ]);

        if ($kontrol->fetch()) {
            $hata = 'Bu e-posta veya ogrenci numarasi zaten kayitli.';
        } else {
            $ekle = $db->prepare(
                'INSERT INTO ogrenciler (ad_soyad, ogrenci_no, email, sifre, bolum, sinif)
                 VALUES (:ad_soyad, :ogrenci_no, :email, :sifre, :bolum, :sinif)'
            );
            $ekle->execute([
                'ad_soyad' => $form['ad_soyad'],
                'ogrenci_no' => $form['ogrenci_no'],
                'email' => $form['email'],
                'sifre' => password_hash($sifre, PASSWORD_DEFAULT),
                'bolum' => $form['bolum'],
                'sinif' => (int) $form['sinif'],
            ]);

            header('Location: login.php?kayit=basarili');
            exit;
        }
    }
}

function temizle($deger)
{
    return htmlspecialchars((string) $deger, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hesap Oluştur</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Arial, Helvetica, sans-serif;
            color: #17202a;
            background:
                linear-gradient(135deg, rgba(24, 93, 130, 0.12), rgba(242, 183, 5, 0.12)),
                #f4f7fb;
        }

        body.auth-page {
            position: relative;
            overflow-x: hidden;
            background: #ecfbf4;
        }

        body.auth-page::before,
        body.auth-page::after {
            content: "";
            position: fixed;
            inset: 0;
            pointer-events: none;
        }

        body.auth-page::before {
            z-index: -2;
            background:
                linear-gradient(rgba(236, 251, 244, 0.04), rgba(236, 251, 244, 0.04)),
                url("assets/login-bg.jpg") center / cover no-repeat;
            opacity: 0.82;
        }

        body.auth-page::after {
            z-index: -1;
            background:
                linear-gradient(rgba(224, 248, 238, 0.34), rgba(217, 246, 235, 0.30)),
                linear-gradient(135deg, rgba(160, 231, 213, 0.18), rgba(107, 203, 155, 0.14));
        }

        .page {
            display: grid;
            min-height: 100vh;
            place-items: center;
            padding: 24px;
        }

        .login-layout {
            width: min(1120px, 100%);
            margin: 0 auto;
            place-items: center;
            padding: 36px 32px;
        }

        .login-box {
            width: 100%;
            max-width: 760px;
            padding: 0;
            border: 1px solid #dbe4ee;
            border-radius: 8px;
            background: #ffffff;
            box-shadow: 0 18px 50px rgba(24, 45, 66, 0.12);
        }

        .register-box {
            max-width: 640px;
            padding: 34px 42px;
        }

        .register-page .register-box {
            border: 1px solid rgba(255, 255, 255, 0.56);
            border-radius: 14px;
            background: rgba(255, 255, 255, 0.74);
            box-shadow:
                0 26px 70px rgba(47, 152, 120, 0.20),
                0 0 34px rgba(255, 255, 255, 0.18);
            backdrop-filter: blur(12px);
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 24px;
        }

        .brand-icon {
            position: relative;
            display: grid;
            width: 58px;
            height: 58px;
            place-items: center;
            border-radius: 8px;
            color: #ffffff;
            background:
                linear-gradient(145deg, rgba(255, 255, 255, 0.94), rgba(227, 250, 237, 0.90));
            border: 1px solid rgba(189, 235, 210, 0.95);
            box-shadow: 0 12px 26px rgba(55, 169, 107, 0.20);
            font-weight: 700;
            overflow: hidden;
        }

        .brand-icon::before {
            content: none;
        }

        .brand-icon::after {
            content: none;
        }

        .brand-icon img {
            width: 50px;
            height: 50px;
            display: block;
            object-fit: cover;
            border-radius: 6px;
            mix-blend-mode: multiply;
            filter: saturate(0.82) hue-rotate(14deg) contrast(1.05);
        }

        .register-page .brand-icon {
            box-shadow: 0 12px 26px rgba(55, 169, 107, 0.24);
        }

        h1,
        h2,
        p {
            margin-top: 0;
        }

        h1 {
            margin-bottom: 4px;
            font-size: 25px;
        }

        h2 {
            margin-bottom: 18px;
            font-size: 20px;
        }

        .brand p {
            color: #66788a;
        }

        .register-page h1 {
            color: #184633;
        }

        .register-page .brand p,
        .register-page .auth-link {
            color: #4e6658;
        }

        .alert,
        .success {
            margin-bottom: 18px;
            padding: 12px 14px;
            border-radius: 8px;
        }

        .alert {
            border: 1px solid #efb7b7;
            color: #8f1d1d;
            background: #fff0f0;
        }

        .success {
            border: 1px solid #9bd6b5;
            color: #1f6b3b;
            background: #effaf3;
        }

        .form {
            display: grid;
            gap: 10px;
        }

        label {
            font-size: 14px;
            font-weight: 700;
        }

        input,
        select {
            width: 100%;
            min-height: 44px;
            padding: 11px 12px;
            border: 1px solid #cdd8e3;
            border-radius: 8px;
            background: #ffffff;
            font-size: 15px;
        }

        input:focus,
        select:focus {
            border-color: #185d82;
            outline: 3px solid rgba(24, 93, 130, 0.16);
        }

        .register-page input,
        .register-page select {
            border-color: #b8e4d0;
            background: rgba(255, 255, 255, 0.98);
        }

        .register-page input:focus,
        .register-page select:focus {
            border-color: #37a96b;
            outline-color: rgba(55, 169, 107, 0.18);
        }

        .field-note {
            margin: -4px 0 2px;
            color: #4e6658;
            font-size: 13px;
            line-height: 1.6;
        }

        button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            margin-top: 10px;
            padding: 0 18px;
            border: 0;
            border-radius: 8px;
            color: #ffffff;
            background: #185d82;
            font-size: 15px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
        }

        .register-page button {
            background: linear-gradient(90deg, #37a96b, #52bd65);
            box-shadow: 0 12px 22px rgba(55, 169, 107, 0.22);
        }

        .register-page button:hover {
            background: linear-gradient(90deg, #2f995f, #44aa58);
        }

        .auth-link {
            margin: 16px 0 0;
            color: #66788a;
            font-size: 14px;
            text-align: center;
        }

        .auth-link a {
            color: #185d82;
            font-weight: 700;
            text-decoration: none;
        }

        .register-page .auth-link a {
            color: #2f995f;
        }

        .auth-link a:hover {
            text-decoration: underline;
        }

        @media (max-width: 720px) {
            .login-layout {
                place-items: center;
                padding: 24px;
            }

            body.auth-page::after {
                background: linear-gradient(180deg, rgba(224, 248, 238, 0.82), rgba(217, 246, 235, 0.78));
            }
        }
        
        
    </style>
</head>
<body class="auth-page register-page">
    <main class="page login-layout">
        <section class="login-box register-box">
            <div class="brand">
                <span class="brand-icon">
                    <img src="assets/site-logo.jpg" alt="Kulup Etkinlik Sistemi logosu">
                </span>
                <div>
                    <h1>Hesap Oluştur</h1>
                    <p>Sisteme erişim için bilgilerini gir</p>
                </div>
            </div>

            <?php if ($hata !== ''): ?>
                <div class="alert"><?php echo temizle($hata); ?></div>
            <?php endif; ?>

            <form method="post" action="register.php" class="form">
                <label for="ad_soyad">Ad Soyad</label>
                <input
                    type="text"
                    id="ad_soyad"
                    name="ad_soyad"
                    value="<?php echo temizle($form['ad_soyad']); ?>"
                    required
                >

                <label for="ogrenci_no">Öğrenci No</label>
                <input
                    type="text"
                    id="ogrenci_no"
                    name="ogrenci_no"
                    value="<?php echo temizle($form['ogrenci_no']); ?>"
                    required
                >

                <label for="email">E-posta</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?php echo temizle($form['email']); ?>"
                    required
                >

                <label for="bolum">Bölüm</label>
                <input
                    type="text"
                    id="bolum"
                    name="bolum"
                    list="bolum_listesi"
                    value="<?php echo temizle($form['bolum']); ?>"
                    placeholder="Bölüm yazınız veya listeden seçiniz"
                    autocomplete="off"
                    required
                >
                <datalist id="bolum_listesi">
                    <?php foreach ($bolumSecenekleri as $bolumSecenegi): ?>
                        <option value="<?php echo temizle($bolumSecenegi); ?>">
                    <?php endforeach; ?>
                </datalist>
                

                <label for="sinif">Sınıf</label>
                <select id="sinif" name="sinif" required>
                    <option value="">Seçiniz</option>
                    <?php for ($i = 1; $i <= 6; $i++): ?>
                        <option value="<?php echo $i; ?>" <?php echo $form['sinif'] === (string) $i ? 'selected' : ''; ?>>
                            <?php echo $i; ?>. sınıf
                        </option>
                    <?php endfor; ?>
                </select>

                <label for="sifre">Şifre</label>
                <input
                    type="password"
                    id="sifre"
                    name="sifre"
                    required
                >

                <label for="sifre_tekrar">Şifre Tekrar</label>
                <input
                    type="password"
                    id="sifre_tekrar"
                    name="sifre_tekrar"
                    required
                >

                <button type="submit">Kayıt Ol</button>
            </form>

            <p class="auth-link">Hesabın var mı? <a href="login.php">Giriş yap</a></p>
        </section>
    </main>
</body>
</html>
