<?php
session_start();

if (isset($_SESSION['admin_id'])) {
    header('Location: admin_panel.php');
    exit;
}

require_once __DIR__ . '/db.php';

$hata = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $sifre = $_POST['sifre'] ?? '';

    try {
        $stmt = $db->prepare('SELECT id, ad, sifre FROM adminler WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        $girisBasarili = false;

        if ($admin) {
            if (password_verify($sifre, $admin['sifre'])) {
                $girisBasarili = true;
            } elseif ($sifre === $admin['sifre']) {
                $girisBasarili = true;
            }
        }

        if ($girisBasarili) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_ad'] = $admin['ad'];

            header('Location: admin_panel.php');
            exit;
        }

        $hata = 'E-posta veya sifre hatali.';
    } catch (PDOException $e) {
        $hata = 'Veritabani baglanti hatasi: ' . $e->getMessage();
    }
}

function temizle($d)
{
    return htmlspecialchars((string) $d, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Girisi - Aktif Kampus</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{min-height:100vh;font-family:'Segoe UI',Arial,sans-serif;background:#0d0d0d;display:flex;align-items:center;justify-content:center}
.card{background:#141414;border:1px solid #2a2a2a;border-radius:16px;padding:40px;width:100%;max-width:400px}
.logo{margin-bottom:28px}
.logo-icon{font-size:2rem;margin-bottom:10px}
.logo h1{color:#f0f0f0;font-size:1.25rem;font-weight:700;letter-spacing:-.3px}
.logo p{color:#a0a0a0;font-size:.8rem;margin-top:3px}
.divider{border:none;border-top:1px solid #2a2a2a;margin:20px 0}
.form-group{display:flex;flex-direction:column;gap:6px;margin-bottom:14px}
.form-group label{font-size:.72rem;font-weight:700;color:#a0a0a0;letter-spacing:.4px;text-transform:uppercase}
.form-group input{background:#0d0d0d;border:1px solid #333;border-radius:8px;padding:11px 14px;color:#f0f0f0;font-size:.9rem;outline:none;transition:.15s}
.form-group input:focus{border-color:#f0f0f0}
.form-group input::placeholder{color:#555}
.btn{width:100%;padding:12px;border-radius:8px;border:1px solid #f0f0f0;background:#f0f0f0;color:#0d0d0d;font-size:.9rem;font-weight:700;cursor:pointer;transition:.15s;margin-top:6px}
.btn:hover{background:#fff;border-color:#fff}
.hata{background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);color:#fca5a5;padding:10px 14px;border-radius:8px;margin-bottom:16px;font-size:.83rem}
.back{margin-top:20px}
.back a{color:#a0a0a0;font-size:.8rem;text-decoration:none}
.back a:hover{color:#f0f0f0}
</style>
</head>
<body>
<div class="card">
    <div class="logo">
        <div class="logo-icon">:3</div>
        <h1>Aktif Kampus</h1>
        <p>Yonetim Paneli</p>
    </div>

    <?php if ($hata): ?>
    <div class="hata">Uyari: <?= temizle($hata) ?></div>
    <?php endif; ?>

    <form id="login-form" method="POST" action="">
        <div class="form-group">
            <label>E-Posta</label>
            <input
                type="email"
                name="email"
                required
                autofocus
                placeholder="admin@kampus.com"
                value="<?= temizle($_POST['email'] ?? '') ?>"
            >
        </div>

        <div class="form-group">
            <label>Sifre</label>
            <input
                type="password"
                name="sifre"
                required
                placeholder="********"
            >
        </div>

        <button type="submit" class="btn">Giris Yap</button>
    </form>

    <hr class="divider">
    <div class="back"><a href="login.php">Ogrenci girisine don</a></div>
</div>
</body>
</html>
