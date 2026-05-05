<?php
session_start();

if (isset($_SESSION['yonetici_id'])) {
    header('Location: events.php');
    exit;
}

$conn = new mysqli("sql212.infinityfree.com", "if0_41735815", "aktifkampus1234", "if0_41735815_aktif_kampus");
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    die("Baglanti hatasi: " . $conn->connect_error);
}

$hata = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $sifre = $_POST['sifre'] ?? '';

    if ($email === '' || $sifre === '') {
        $hata = "E-posta ve sifre zorunludur.";
    } else {
        $stmt = $conn->prepare("SELECT * FROM yoneticiler WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $yonetici = $result->fetch_assoc();

        if ($yonetici && password_verify($sifre, $yonetici['sifre'])) {
            if ((int) ($yonetici['kulup_id'] ?? 0) <= 0) {
                $hata = "Bu yonetici hesabi icin henuz bir kulup tanimlanmamis.";
            } else {
                session_regenerate_id(true);

                $_SESSION['yonetici_id'] = $yonetici['id'];
                $_SESSION['yonetici_ad_soyad'] = $yonetici['ad_soyad'];
                $_SESSION['yonetici_email'] = $yonetici['email'];
                $_SESSION['yonetici_kulup_id'] = (int) $yonetici['kulup_id'];

                header("Location: events.php");
                exit;
            }
        } else {
            $hata = "E-posta veya şifre hatalı.";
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
    <title>Yönetici Girişi</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Arial, Helvetica, sans-serif;
            color: #17202a;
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

        .login-page .login-box {
            display: grid;
            grid-template-columns: minmax(0, 1.08fr) minmax(260px, 0.92fr);
            overflow: hidden;
            border-color: rgba(172, 226, 207, 0.92);
            background: rgba(255, 255, 255, 0.92);
            box-shadow:
                0 26px 70px rgba(47, 152, 120, 0.22),
                0 0 36px rgba(189, 142, 238, 0.22);
            backdrop-filter: blur(9px);
        }

        .login-form-side {
            display: grid;
            align-content: center;
            min-height: 430px;
            padding: 42px 46px;
        }

        .login-welcome {
            display: grid;
            align-content: center;
            justify-items: center;
            min-height: 430px;
            padding: 44px 38px;
            color: #ffffff;
            text-align: center;
            background:
                linear-gradient(155deg, rgba(10, 94, 90, 0.98), rgba(72, 196, 86, 0.96)),
                #48bf68;
        }

        .welcome-kicker {
            display: inline-flex;
            margin-bottom: 16px;
            padding: 7px 13px;
            border: 1px solid rgba(255, 255, 255, 0.34);
            border-radius: 999px;
            color: rgba(255, 255, 255, 0.92);
            background: rgba(255, 255, 255, 0.13);
            font-size: 13px;
            font-weight: 700;
        }

        .login-welcome h2 {
            margin-bottom: 16px;
            font-size: 42px;
            line-height: 1.05;
        }

        .login-welcome p {
            max-width: 330px;
            margin-bottom: 18px;
            color: rgba(255, 255, 255, 0.91);
            font-size: 17px;
            line-height: 1.6;
        }

        .login-welcome strong {
            display: block;
            max-width: 310px;
            color: #ffffff;
            font-size: 18px;
            line-height: 1.45;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 18px;
            margin-bottom: 28px;
        }

        .brand-icon {
            position: relative;
            display: grid;
            width: 96px;
            height: 96px;
            place-items: center;
            border-radius: 18px;
            background:
                linear-gradient(145deg, rgba(255, 255, 255, 0.94), rgba(227, 250, 237, 0.90));
            border: 1px solid rgba(189, 235, 210, 0.95);
            box-shadow: 0 12px 26px rgba(55, 169, 107, 0.20);
            overflow: hidden;
        }

        .brand-icon img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: contain;
            transform: scale(1.12);
        }

        .login-page .brand-icon {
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

        .login-page h1 {
            color: #184633;
        }

        .login-page .auth-link {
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

        input {
            width: 100%;
            min-height: 44px;
            padding: 11px 12px;
            border: 1px solid #b8e4d0;
            border-radius: 8px;
            background: rgba(255, 255, 255, 0.98);
            font-size: 15px;
        }

        input:focus {
            border-color: #37a96b;
            outline: 3px solid rgba(55, 169, 107, 0.18);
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
            background: linear-gradient(90deg, #37a96b, #52bd65);
            box-shadow: 0 12px 22px rgba(55, 169, 107, 0.22);
            font-size: 15px;
            font-weight: 700;
            cursor: pointer;
        }

        button:hover {
            background: linear-gradient(90deg, #2f995f, #44aa58);
        }

        .auth-link {
            margin: 16px 0 0;
            font-size: 14px;
            text-align: center;
        }

        .auth-link a {
            color: #2f995f;
            font-weight: 700;
            text-decoration: none;
        }

        .auth-link a:hover {
            text-decoration: underline;
        }

        @media (max-width: 720px) {
            .login-layout {
                padding: 24px;
            }

            body.auth-page::after {
                background: linear-gradient(180deg, rgba(224, 248, 238, 0.82), rgba(217, 246, 235, 0.78));
            }

            .login-page .login-box {
                grid-template-columns: 1fr;
            }

            .login-form-side {
                min-height: 0;
                padding: 32px 24px;
            }

            .login-welcome {
                min-height: 210px;
                padding: 30px 24px;
            }

            .login-welcome h2 {
                font-size: 34px;
            }

            .login-welcome p {
                font-size: 15px;
            }
        }
    </style>
</head>
<body class="auth-page login-page">
    <main class="page login-layout">
        <section class="login-box">
            <div class="login-form-side">
                <div class="brand">
                    <span class="brand-icon">
                        <img src="assets/Ekran%20g%C3%B6r%C3%BCnt%C3%BCs%C3%BC%202026-04-26%20174824.png" alt="Kulup Etkinlik Sistemi logosu">
                    </span>
                    <div>
                        <h1>Kulüp Etkinlik Sistemi</h1>
                    </div>
                </div>

                <?php if ($hata !== ''): ?>
                    <div class="alert"><?php echo temizle($hata); ?></div>
                <?php endif; ?>

                <form method="post" action="yonetici_login.php" class="form">
                    <label for="email">Yönetici E-posta</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        value="<?php echo temizle($email); ?>"
                        placeholder="yonetici@example.com"
                        required
                    >

                    <label for="sifre">Şifre</label>
                    <input
                        type="password"
                        id="sifre"
                        name="sifre"
                        placeholder="Şifrenizi girin"
                        required
                    >

                    <button type="submit">Giriş Yap</button>
                </form>

                <p class="auth-link">Öğrenci misiniz? <a href="login.php">Öğrenci Girişi</a></p>
            </div>

            <div class="login-welcome">
                <span class="welcome-kicker">Kulüp yönetimi burada başlar</span>
                <h2>Hoş geldin!</h2>
                <p>Etkinliklerini yönet, katılım başvurularını incele ve kulübünün kampusteki etkisini daha güçlü hale getir.</p>
                <strong>Doğru planlama, güçlü iletişim, aktif bir topluluk.</strong>
            </div>
        </section>
    </main>
</body>
</html>
