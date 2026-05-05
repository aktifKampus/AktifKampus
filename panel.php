<?php
session_start();

if (!isset($_SESSION['ogrenci_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'db.php';

function temizle($deger)
{
    return htmlspecialchars((string) $deger, ENT_QUOTES, 'UTF-8');
}

function tarihYaz($tarih)
{
    return date('d.m.Y', strtotime($tarih));
}

function saatYaz($saat)
{
    return substr((string) $saat, 0, 5);
}

function ilgiAlaniAnahtari($deger)
{
    return mb_strtolower(trim((string) $deger), 'UTF-8');
}

function ilgiAlanlariniListele($deger)
{
    $alanlar = array_filter(array_map('trim', explode(',', (string) $deger)));
    $benzersizAlanlar = [];
    $gorulenAnahtarlar = [];

    foreach ($alanlar as $alan) {
        $anahtar = ilgiAlaniAnahtari($alan);

        if ($anahtar === '' || isset($gorulenAnahtarlar[$anahtar])) {
            continue;
        }

        $gorulenAnahtarlar[$anahtar] = true;
        $benzersizAlanlar[] = $alan;
    }

    return $benzersizAlanlar;
}

function varsayilanIlgiAlaniSecenekleri()
{
    return [
        'Eğlence',
        'Sanat',
        'Müzik',
        'Fotoğrafçılık',
        'Programlama',
        'Web Geliştirme',
        'Mühendislik',
        'Koşu',
        'Yüzme',
        'Futbol',
        'Yoga',
    ];
}

function ilgiAlaniSecenekleriniGetir($db)
{
    $sorgu = $db->query('SELECT DISTINCT kategori FROM etkinlikler WHERE durum = "aktif" AND kategori <> "" ORDER BY kategori ASC');

    $secenekler = [];
    $gorulenAnahtarlar = [];

    foreach (varsayilanIlgiAlaniSecenekleri() as $kategori) {
        $kategori = trim((string) $kategori);
        $anahtar = ilgiAlaniAnahtari($kategori);

        if ($anahtar === '' || isset($gorulenAnahtarlar[$anahtar])) {
            continue;
        }

        $gorulenAnahtarlar[$anahtar] = true;
        $secenekler[] = $kategori;
    }

    if ($sorgu) {
        foreach ($sorgu->fetchAll(PDO::FETCH_COLUMN) as $kategori) {
            $kategori = trim((string) $kategori);
            $anahtar = ilgiAlaniAnahtari($kategori);

            if ($anahtar === '' || isset($gorulenAnahtarlar[$anahtar])) {
                continue;
            }

            $gorulenAnahtarlar[$anahtar] = true;
            $secenekler[] = $kategori;
        }
    }

    return $secenekler;
}

function kampusSimdi()
{
    return new DateTimeImmutable('now', new DateTimeZone('Europe/Istanbul'));
}

function etkinlikTarihSaati($tarih, $saat)
{
    return new DateTimeImmutable(trim((string) $tarih) . ' ' . substr((string) $saat, 0, 8), new DateTimeZone('Europe/Istanbul'));
}

function etkinlikGecmisMi($tarih, $saat)
{
    return etkinlikTarihSaati($tarih, $saat) < kampusSimdi();
}

function etkinligeKalanGun($tarih, $saat)
{
    $simdi = kampusSimdi();
    $etkinlikZamani = etkinlikTarihSaati($tarih, $saat);

    if ($etkinlikZamani < $simdi) {
        return -1;
    }

    return (int) $simdi->diff($etkinlikZamani)->format('%a');
}

function etkinlikIlgiyeUygunMu($baslik, $kategori, array $ilgiAlanlari)
{
    if (empty($ilgiAlanlari)) {
        return false;
    }

    $kategori = ilgiAlaniAnahtari($kategori);

    foreach ($ilgiAlanlari as $ilgiAlani) {
        $ilgiAlani = ilgiAlaniAnahtari($ilgiAlani);

        if ($ilgiAlani === '') {
            continue;
        }

        if ($kategori === $ilgiAlani) {
            return true;
        }
    }

    return false;
}

function rozetBilgisi($katilimSayisi)
{
    if ($katilimSayisi >= 20) {
        return ['rozet' => 'Kulüp Elçisi', 'sonraki_hedef' => 20, 'kalan' => 0];
    }

    if ($katilimSayisi >= 10) {
        return ['rozet' => 'Aktif Öğrenci', 'sonraki_hedef' => 20, 'kalan' => 20 - $katilimSayisi];
    }

    if ($katilimSayisi >= 5) {
        return ['rozet' => 'Başlangıç Rozeti', 'sonraki_hedef' => 10, 'kalan' => 10 - $katilimSayisi];
    }

    return ['rozet' => 'Yeni Başlayan', 'sonraki_hedef' => 5, 'kalan' => 5 - $katilimSayisi];
}

function etkinlikTakipDurumu($etkinlik)
{
    if (($etkinlik['katilim_durumu'] ?? '') === 'iptal' || ($etkinlik['durum'] ?? '') === 'pasif') {
        return ['class' => 'neutral', 'label' => 'İptal Edildi'];
    }

    if (etkinlikGecmisMi($etkinlik['tarih'], $etkinlik['saat']) || ($etkinlik['durum'] ?? '') === 'tamamlandi') {
        return ['class' => 'approved', 'label' => 'Etkinlik süresi bitmiş'];
    }

    return ['class' => 'pending', 'label' => 'Yaklaşan'];
}

function katilimDurumuBilgisi($durum)
{
    switch ((string) $durum) {
        case 'beklemede':
            return ['class' => 'pending', 'label' => 'Başvuru Beklemede'];
        case 'onaylandi':
            return ['class' => 'approved', 'label' => 'Onaylandı'];
        case 'katildi':
            return ['class' => 'approved', 'label' => 'Katılım Tamamlandı'];
        case 'reddedildi':
            return ['class' => 'rejected', 'label' => 'Başvuru Reddedildi'];
        default:
            return ['class' => 'neutral', 'label' => 'Durum Bekleniyor'];
    }
}

function ogrenciPanelTablolariniHazirla($db)
{
    try {
        $db->exec(
            "ALTER TABLE ogrenciler
             ADD COLUMN ilgi_alanlari VARCHAR(255) NULL AFTER sinif"
        );
    } catch (PDOException $e) {
    }

    $db->exec(
        "CREATE TABLE IF NOT EXISTS announcements (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            content TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            club_id INT UNSIGNED NOT NULL DEFAULT 1,
            INDEX idx_announcements_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci"
    );

    $db->exec(
        "CREATE TABLE IF NOT EXISTS etkinlikler (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            kulup_adi VARCHAR(120) NOT NULL,
            baslik VARCHAR(150) NOT NULL,
            aciklama TEXT NOT NULL,
            kategori VARCHAR(80) NOT NULL,
            tarih DATE NOT NULL,
            saat TIME NOT NULL,
            yer VARCHAR(150) NOT NULL,
            kontenjan INT UNSIGNED NOT NULL DEFAULT 0,
            durum ENUM('aktif', 'pasif', 'tamamlandi') NOT NULL DEFAULT 'aktif',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_etkinlikler_tarih (tarih),
            INDEX idx_etkinlikler_kategori (kategori)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci"
    );

    $db->exec(
        "CREATE TABLE IF NOT EXISTS ogrenci_etkinlik_katilimlari (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            ogrenci_id INT UNSIGNED NOT NULL,
            etkinlik_id INT UNSIGNED NOT NULL,
            katilim_durumu ENUM('beklemede', 'onaylandi', 'reddedildi', 'katildi', 'iptal') NOT NULL DEFAULT 'beklemede',
            puan INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_ogrenci_etkinlik (ogrenci_id, etkinlik_id),
            INDEX idx_ogrenci_katilim_ogrenci (ogrenci_id),
            INDEX idx_ogrenci_katilim_etkinlik (etkinlik_id),
            CONSTRAINT fk_ogrenci_katilim_ogrenci
                FOREIGN KEY (ogrenci_id) REFERENCES ogrenciler(id)
                ON DELETE CASCADE,
            CONSTRAINT fk_ogrenci_katilim_etkinlik
                FOREIGN KEY (etkinlik_id) REFERENCES etkinlikler(id)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci"
    );

    try {
        $db->exec(
            "ALTER TABLE ogrenci_etkinlik_katilimlari
             MODIFY katilim_durumu ENUM('beklemede', 'onaylandi', 'reddedildi', 'katildi', 'iptal') NOT NULL DEFAULT 'beklemede',
             MODIFY puan INT UNSIGNED NOT NULL DEFAULT 0"
        );
    } catch (PDOException $e) {
    }

    $etkinlikSayisi = (int) $db->query('SELECT COUNT(*) FROM etkinlikler')->fetchColumn();

    if ($etkinlikSayisi === 0) {
        $ekle = $db->prepare(
            'INSERT INTO etkinlikler
                (kulup_adi, baslik, aciklama, kategori, tarih, saat, yer, kontenjan, durum)
             VALUES
                (:kulup_adi, :baslik, :aciklama, :kategori, :tarih, :saat, :yer, :kontenjan, :durum)'
        );

        $ornekEtkinlikler = [
            [
                'kulup_adi' => 'Yazılım Kulübü',
                'baslik' => 'Web Geliştirme Atölyesi',
                'aciklama' => 'HTML, CSS, JavaScript ve PHP ile temel web uygulaması geliştirme etkinliği.',
                'kategori' => 'Teknoloji',
                'tarih' => '2026-05-08',
                'saat' => '14:00:00',
                'yer' => 'Bilgisayar Laboratuvarı',
                'kontenjan' => 40,
                'durum' => 'aktif',
            ],
            [
                'kulup_adi' => 'Müzik Kulübü',
                'baslik' => 'Kampüs Akustik Gecesi',
                'aciklama' => 'Öğrencilerin sahne alacağı sosyal müzik buluşması.',
                'kategori' => 'Muzik',
                'tarih' => '2026-05-12',
                'saat' => '18:30:00',
                'yer' => 'Konferans Salonu',
                'kontenjan' => 120,
                'durum' => 'aktif',
            ],
            [
                'kulup_adi' => 'Kariyer Kulübü',
                'baslik' => 'CV Hazırlama ve Mülakat Semineri',
                'aciklama' => 'Kariyer planlama, CV hazırlama ve mülakat süreçlerine yönelik bilgilendirme.',
                'kategori' => 'Kariyer',
                'tarih' => '2026-05-18',
                'saat' => '13:00:00',
                'yer' => 'Amfi 2',
                'kontenjan' => 80,
                'durum' => 'aktif',
            ],
            [
                'kulup_adi' => 'Sosyal Sorumluluk Kulübü',
                'baslik' => 'Gönüllülük ve Toplum Hizmeti Buluşması',
                'aciklama' => 'Kampüs dışı sosyal sorumluluk projelerine katılım için tanıtım toplantısı.',
                'kategori' => 'Sosyal Sorumluluk',
                'tarih' => '2026-05-24',
                'saat' => '11:00:00',
                'yer' => 'Öğrenci Merkezi',
                'kontenjan' => 60,
                'durum' => 'aktif',
            ],
        ];

        foreach ($ornekEtkinlikler as $etkinlik) {
            $ekle->execute($etkinlik);
        }
    }
}

ogrenciPanelTablolariniHazirla($db);

$sorgu = $db->prepare(
    'SELECT id, ad_soyad, ogrenci_no, email, bolum, sinif, ilgi_alanlari, created_at
     FROM ogrenciler
     WHERE id = :id
     LIMIT 1'
);
$sorgu->execute(['id' => $_SESSION['ogrenci_id']]);
$ogrenci = $sorgu->fetch();

if (!$ogrenci) {
    session_destroy();
    header('Location: login.php');
    exit;
}

$mesaj = '';
$hata = '';
$ogrenciIlgiAlanlari = ilgiAlanlariniListele($ogrenci['ilgi_alanlari'] ?? '');
$sayfa = $_GET['sayfa'] ?? 'ana';
$izinliSayfalar = ['ana', 'etkinlikler', 'detay', 'onerilen', 'katildiklarim', 'puanlarim', 'profil', 'bildirimler'];

if (!in_array($sayfa, $izinliSayfalar, true)) {
    $sayfa = 'ana';
}

$etkinlikDetayId = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $islem = $_POST['islem'] ?? '';

    if (in_array($islem, ['etkinlige_katil', 'etkinlige_basvur', 'katilimdan_vazgec'], true)) {
        $etkinlikId = (int) ($_POST['etkinlik_id'] ?? 0);

        if ($etkinlikId <= 0) {
            $hata = 'Geçersiz etkinlik seçimi.';
        } else {
            $etkinlikKontrol = $db->prepare(
                'SELECT e.id, e.baslik, e.kategori, e.kontenjan, e.tarih, e.saat, e.yer, e.durum,
                        COALESCE(k.katilim_sayisi, 0) AS katilim_sayisi
                 FROM etkinlikler e
                 LEFT JOIN (
                    SELECT etkinlik_id, COUNT(*) AS katilim_sayisi
                    FROM ogrenci_etkinlik_katilimlari
                    WHERE katilim_durumu IN ("onaylandi", "katildi")
                    GROUP BY etkinlik_id
                 ) k ON k.etkinlik_id = e.id
                 WHERE e.id = :id
                 LIMIT 1'
            );
            $etkinlikKontrol->execute(['id' => $etkinlikId]);
            $etkinlik = $etkinlikKontrol->fetch();

            if (!$etkinlik || !in_array($etkinlik['durum'], ['aktif', 'tamamlandi'], true)) {
                $hata = 'Etkinlik bulunamadı.';
            } elseif ($islem !== 'katilimdan_vazgec' && etkinlikGecmisMi($etkinlik['tarih'], $etkinlik['saat'])) {
                $hata = 'Geçmiş etkinliğe katılamazsınız.';
            } else {
                $mevcutKayitSorgu = $db->prepare(
                    'SELECT id, katilim_durumu
                     FROM ogrenci_etkinlik_katilimlari
                     WHERE ogrenci_id = :ogrenci_id AND etkinlik_id = :etkinlik_id
                     LIMIT 1'
                );
                $mevcutKayitSorgu->execute([
                    'ogrenci_id' => $ogrenci['id'],
                    'etkinlik_id' => $etkinlikId,
                ]);
                $mevcutKayit = $mevcutKayitSorgu->fetch();

                if ($islem === 'katilimdan_vazgec') {
                    if (!$mevcutKayit || $mevcutKayit['katilim_durumu'] === 'iptal') {
                        $hata = 'Bu etkinlik için aktif bir katılımınız bulunmuyor.';
                    } elseif (etkinlikGecmisMi($etkinlik['tarih'], $etkinlik['saat'])) {
                        $hata = 'Tamamlanmış etkinlikten vazgeçilemez.';
                    } else {
                        $vazgec = $db->prepare(
                            'UPDATE ogrenci_etkinlik_katilimlari
                             SET katilim_durumu = "iptal"
                             WHERE id = :id'
                        );
                        $vazgec->execute(['id' => $mevcutKayit['id']]);
                        $mesaj = 'Etkinlik katılımınız iptal edildi.';
                    }
                } elseif ((int) $etkinlik['kontenjan'] > 0 && (int) $etkinlik['katilim_sayisi'] >= (int) $etkinlik['kontenjan']) {
                    $hata = 'Kontenjan dolmuştur.';
                } elseif ($mevcutKayit && $mevcutKayit['katilim_durumu'] !== 'iptal') {
                    $hata = 'Bu etkinliğe zaten katıldınız.';
                } elseif ($mevcutKayit && $mevcutKayit['katilim_durumu'] === 'iptal') {
                    $yenidenBasvur = $db->prepare(
                        'UPDATE ogrenci_etkinlik_katilimlari
                         SET katilim_durumu = "beklemede", puan = 0, created_at = CURRENT_TIMESTAMP
                         WHERE id = :id'
                    );
                    $yenidenBasvur->execute(['id' => $mevcutKayit['id']]);
                    $mesaj = 'Etkinliğe başarıyla katıldınız.';
                } else {
                    $katil = $db->prepare(
                        'INSERT INTO ogrenci_etkinlik_katilimlari (ogrenci_id, etkinlik_id, katilim_durumu, puan)
                         VALUES (:ogrenci_id, :etkinlik_id, "beklemede", 0)'
                    );
                    $katil->execute([
                        'ogrenci_id' => $ogrenci['id'],
                        'etkinlik_id' => $etkinlikId,
                    ]);

                    $mesaj = 'Etkinliğe başarıyla katıldınız.';
                }
            }
        }
    } elseif ($islem === 'profil_guncelle') {
        $adSoyad = trim($_POST['ad_soyad'] ?? '');
        $secilenIlgiAlanlari = [];
        $gecerliIlgiAlanlari = [];

        foreach (ilgiAlaniSecenekleriniGetir($db) as $kategoriSecenegi) {
            $anahtar = ilgiAlaniAnahtari($kategoriSecenegi);

            if ($anahtar !== '') {
                $gecerliIlgiAlanlari[$anahtar] = $kategoriSecenegi;
            }
        }

        foreach ((array) ($_POST['ilgi_alanlari'] ?? []) as $ilgiAlani) {
            $anahtar = ilgiAlaniAnahtari($ilgiAlani);

            if ($anahtar !== '' && isset($gecerliIlgiAlanlari[$anahtar])) {
                $secilenIlgiAlanlari[$anahtar] = $gecerliIlgiAlanlari[$anahtar];
            }
        }

        $secilenIlgiAlanlari = array_values($secilenIlgiAlanlari);
        $ilgiAlanlariHam = implode(', ', $secilenIlgiAlanlari);

        if ($adSoyad === '') {
            $hata = 'Ad soyad bos birakilamaz.';
        } else {
            $profilGuncelle = $db->prepare(
                'UPDATE ogrenciler
                 SET ad_soyad = :ad_soyad, ilgi_alanlari = :ilgi_alanlari
                 WHERE id = :id'
            );
            $profilGuncelle->execute([
                'ad_soyad' => $adSoyad,
                'ilgi_alanlari' => $ilgiAlanlariHam,
                'id' => $ogrenci['id'],
            ]);

            $ogrenci['ad_soyad'] = $adSoyad;
            $ogrenci['ilgi_alanlari'] = $ilgiAlanlariHam;
            $ogrenciIlgiAlanlari = ilgiAlanlariniListele($ilgiAlanlariHam);
            $mesaj = 'Profil bilgileriniz güncellendi.';
        }
    } elseif ($islem === 'sifre_guncelle') {
        $mevcutSifre = $_POST['mevcut_sifre'] ?? '';
        $yeniSifre = $_POST['yeni_sifre'] ?? '';
        $yeniSifreTekrar = $_POST['yeni_sifre_tekrar'] ?? '';

        $sifreSorgu = $db->prepare('SELECT sifre FROM ogrenciler WHERE id = :id LIMIT 1');
        $sifreSorgu->execute(['id' => $ogrenci['id']]);
        $sifreKaydi = $sifreSorgu->fetch();

        if ($mevcutSifre === '' || $yeniSifre === '' || $yeniSifreTekrar === '') {
            $hata = 'Şifre alanlarının tümünü doldurunuz.';
        } elseif (!$sifreKaydi || !password_verify($mevcutSifre, $sifreKaydi['sifre'])) {
            $hata = 'Mevcut şifreniz hatalı.';
        } elseif (strlen($yeniSifre) < 6) {
            $hata = 'Yeni şifre en az 6 karakter olmalıdır.';
        } elseif ($yeniSifre !== $yeniSifreTekrar) {
            $hata = 'Yeni şifreler birbiriyle aynı değil.';
        } else {
            $sifreGuncelle = $db->prepare(
                'UPDATE ogrenciler
                 SET sifre = :sifre
                 WHERE id = :id'
            );
            $sifreGuncelle->execute([
                'sifre' => password_hash($yeniSifre, PASSWORD_DEFAULT),
                'id' => $ogrenci['id'],
            ]);
            $mesaj = 'Şifreniz başarıyla değiştirildi.';
        }
    }
}

$basvuruDurumlariSorgu = $db->prepare(
    'SELECT etkinlik_id, katilim_durumu
     FROM ogrenci_etkinlik_katilimlari
     WHERE ogrenci_id = :ogrenci_id AND katilim_durumu <> "iptal"'
);
$basvuruDurumlariSorgu->execute(['ogrenci_id' => $ogrenci['id']]);
$basvuruDurumlari = [];

foreach ($basvuruDurumlariSorgu->fetchAll() as $basvuru) {
    $basvuruDurumlari[(int) $basvuru['etkinlik_id']] = (string) $basvuru['katilim_durumu'];
}

$tumEtkinlikler = $db->query(
    'SELECT e.*, COALESCE(k.katilim_sayisi, 0) AS katilim_sayisi
     FROM etkinlikler e
     LEFT JOIN (
        SELECT etkinlik_id, COUNT(*) AS katilim_sayisi
        FROM ogrenci_etkinlik_katilimlari
        WHERE katilim_durumu IN ("onaylandi", "katildi")
        GROUP BY etkinlik_id
     ) k ON k.etkinlik_id = e.id
     WHERE e.durum = "aktif"
     ORDER BY e.tarih ASC, e.saat ASC'
)->fetchAll();

$gecmisEtkinliklerTum = $db->query(
    'SELECT e.*, COALESCE(k.katilim_sayisi, 0) AS katilim_sayisi
     FROM etkinlikler e
     LEFT JOIN (
        SELECT etkinlik_id, COUNT(*) AS katilim_sayisi
        FROM ogrenci_etkinlik_katilimlari
        WHERE katilim_durumu IN ("onaylandi", "katildi")
        GROUP BY etkinlik_id
     ) k ON k.etkinlik_id = e.id
     WHERE e.durum = "tamamlandi"
     ORDER BY e.tarih DESC, e.saat DESC'
)->fetchAll();

$duyurular = $db->query(
    'SELECT id, title, content, created_at
     FROM announcements
     ORDER BY created_at DESC, id DESC
     LIMIT 3'
)->fetchAll();

$katildigimEtkinlikler = $db->prepare(
    'SELECT e.*, ok.created_at AS katilim_tarihi, ok.puan, ok.katilim_durumu,
            COALESCE(k.katilim_sayisi, 0) AS katilim_sayisi
     FROM ogrenci_etkinlik_katilimlari ok
     INNER JOIN etkinlikler e ON e.id = ok.etkinlik_id
     LEFT JOIN (
        SELECT etkinlik_id, COUNT(*) AS katilim_sayisi
        FROM ogrenci_etkinlik_katilimlari
        WHERE katilim_durumu IN ("onaylandi", "katildi")
        GROUP BY etkinlik_id
     ) k ON k.etkinlik_id = e.id
     WHERE ok.ogrenci_id = :ogrenci_id AND ok.katilim_durumu <> "iptal"
     ORDER BY ok.created_at DESC, e.tarih ASC, e.saat ASC'
);
$katildigimEtkinlikler->execute(['ogrenci_id' => $ogrenci['id']]);
$katildigimEtkinlikler = $katildigimEtkinlikler->fetchAll();

$kulupSecenekleri = [];
$kategoriSecenekleri = [];
$ilgiAlaniSecenekleri = ilgiAlaniSecenekleriniGetir($db);
$ilgiAlaniDonusumleri = [];

foreach ($ilgiAlaniSecenekleri as $kategoriSecenegi) {
    $ilgiAlaniDonusumleri[ilgiAlaniAnahtari($kategoriSecenegi)] = $kategoriSecenegi;
}

foreach (array_merge($tumEtkinlikler, $gecmisEtkinliklerTum) as $etkinlik) {
    $kulupAdi = trim((string) $etkinlik['kulup_adi']);
    $kategori = trim((string) $etkinlik['kategori']);
    $baslik = trim((string) $etkinlik['baslik']);

    if ($kulupAdi !== '') {
        $kulupSecenekleri[] = $kulupAdi;
    }

    if ($kategori !== '') {
        $kategoriSecenekleri[] = $kategori;
        $ilgiAlaniDonusumleri[ilgiAlaniAnahtari($kategori)] = $kategori;
    }

    if ($baslik !== '' && $kategori !== '') {
        $ilgiAlaniDonusumleri[ilgiAlaniAnahtari($baslik)] = $kategori;
    }
}

$kulupSecenekleri = array_values(array_unique($kulupSecenekleri));
sort($kulupSecenekleri);
$kategoriSecenekleri = array_values(array_unique($kategoriSecenekleri));
sort($kategoriSecenekleri);
$ilgiAlaniSecenekleri = array_values(array_unique($ilgiAlaniSecenekleri));
sort($ilgiAlaniSecenekleri);
$duzeltilmisIlgiAlanlari = [];

foreach ($ogrenciIlgiAlanlari as $ilgiAlani) {
    $anahtar = ilgiAlaniAnahtari($ilgiAlani);

    if ($anahtar !== '' && isset($ilgiAlaniDonusumleri[$anahtar])) {
        $duzeltilmisIlgiAlanlari[$anahtar] = $ilgiAlaniDonusumleri[$anahtar];
    }
}

$ogrenciIlgiAlanlari = array_values($duzeltilmisIlgiAlanlari);
$ogrenci['ilgi_alanlari'] = implode(', ', $ogrenciIlgiAlanlari);
$ogrenciIlgiAlaniAnahtarlari = array_values(array_unique(array_map('ilgiAlaniAnahtari', $ogrenciIlgiAlanlari)));

$filtreKulup = trim($_GET['kulup'] ?? '');
$filtreKategori = trim($_GET['kategori'] ?? '');
$filtreTarih = trim($_GET['tarih'] ?? '');
$filtreYaklasan = ($_GET['yaklasan'] ?? '') === '1';
$filtreIlgi = ($_GET['ilgi'] ?? '') === '1';

$etkinlikFiltreyeUyuyor = static function ($etkinlik) use ($filtreKulup, $filtreKategori, $filtreTarih, $filtreYaklasan, $filtreIlgi, $ogrenciIlgiAlanlari) {
    if ($filtreKulup !== '' && $etkinlik['kulup_adi'] !== $filtreKulup) {
        return false;
    }

    if ($filtreKategori !== '' && $etkinlik['kategori'] !== $filtreKategori) {
        return false;
    }

    if ($filtreTarih !== '' && $etkinlik['tarih'] !== $filtreTarih) {
        return false;
    }

    if ($filtreYaklasan && etkinlikGecmisMi($etkinlik['tarih'], $etkinlik['saat'])) {
        return false;
    }

    if ($filtreIlgi && !etkinlikIlgiyeUygunMu($etkinlik['baslik'], $etkinlik['kategori'], $ogrenciIlgiAlanlari)) {
        return false;
    }

    return true;
};

$etkinlikler = array_values(array_filter($tumEtkinlikler, $etkinlikFiltreyeUyuyor));
$gecmisEtkinlikler = $filtreYaklasan
    ? []
    : array_values(array_filter($gecmisEtkinliklerTum, $etkinlikFiltreyeUyuyor));

$onerilenEtkinlikler = array_values(array_filter($tumEtkinlikler, static function ($etkinlik) use ($ogrenciIlgiAlanlari) {
    return !etkinlikGecmisMi($etkinlik['tarih'], $etkinlik['saat']) && etkinlikIlgiyeUygunMu($etkinlik['baslik'], $etkinlik['kategori'], $ogrenciIlgiAlanlari);
}));
$onerilenEtkinlikler = array_slice($onerilenEtkinlikler, 0, 6);

$toplamEtkinlik = count($etkinlikler);
$toplamKatilim = 0;
$bekleyenBasvuru = 0;
$onaylananBasvuru = 0;
$tamamlananBasvuru = 0;
$ogrenciPuan = 0;

foreach ($katildigimEtkinlikler as $etkinlik) {
    if ($etkinlik['katilim_durumu'] === 'beklemede') {
        $bekleyenBasvuru++;
    }

    if ($etkinlik['katilim_durumu'] === 'onaylandi') {
        $onaylananBasvuru++;
    }

    if (
        $etkinlik['katilim_durumu'] === 'katildi'
        || (
            in_array($etkinlik['katilim_durumu'], ['onaylandi', 'katildi'], true)
            && (($etkinlik['durum'] ?? '') === 'tamamlandi' || etkinlikGecmisMi($etkinlik['tarih'], $etkinlik['saat']))
        )
    ) {
        $tamamlananBasvuru++;
    }

    if (in_array($etkinlik['katilim_durumu'], ['onaylandi', 'katildi'], true)) {
        $toplamKatilim++;
        $ogrenciPuan += (int) $etkinlik['puan'];
    }
}

$yaklasanEtkinlikler = array_values(array_filter($tumEtkinlikler, static function ($etkinlik) {
    return !etkinlikGecmisMi($etkinlik['tarih'], $etkinlik['saat']);
}));
$yaklasanEtkinlikSayisi = count($yaklasanEtkinlikler);
$yaklasanBantEtkinligi = $yaklasanEtkinlikler[0] ?? null;
$yaklasanBantBasligi = 'Yeni etkinlik bekleniyor';
$yaklasanBantMetni = 'Şu anda önümüzdeki 5 gün için duyurulmuş bir etkinlik bulunmuyor.';
$yaklasanBantVurgulu = false;

if ($yaklasanBantEtkinligi) {
    $kalanGun = etkinligeKalanGun($yaklasanBantEtkinligi['tarih'], $yaklasanBantEtkinligi['saat']);

    if ($kalanGun >= 0 && $kalanGun <= 5) {
        $yaklasanBantBasligi = 'Yaklaşan etkinlik var';
        $yaklasanBantVurgulu = true;
    } else {
        $yaklasanBantBasligi = 'Sıradaki etkinlik';
    }

    if ($kalanGun === 0) {
        $kalanSureMetni = 'Bugun';
    } elseif ($kalanGun === 1) {
        $kalanSureMetni = '1 gün kaldı';
    } else {
        $kalanSureMetni = $kalanGun . ' gün kaldı';
    }

    $yaklasanBantMetni = $yaklasanBantEtkinligi['baslik']
        . ' | '
        . tarihYaz($yaklasanBantEtkinligi['tarih'])
        . ' - '
        . saatYaz($yaklasanBantEtkinligi['saat'])
        . ' | '
        . trim((string) $yaklasanBantEtkinligi['yer'])
        . ' | '
        . $kalanSureMetni;
}

$yaklasanEtkinlikler = array_slice($yaklasanEtkinlikler, 0, 3);
$sonKatildigiEtkinlikler = array_slice($katildigimEtkinlikler, 0, 3);

if ($ogrenciPuan >= 60) {
    $ogrenciSeviye = 'Kampüs Elçisi';
    $seviyeBaslangic = 60;
    $sonrakiSeviye = 100;
} elseif ($ogrenciPuan >= 30) {
    $ogrenciSeviye = 'Etkinlik Kaşifi';
    $seviyeBaslangic = 30;
    $sonrakiSeviye = 60;
} else {
    $ogrenciSeviye = 'Yeni Başlayan';
    $seviyeBaslangic = 0;
    $sonrakiSeviye = 30;
}

$seviyeIlerleme = (int) round((($ogrenciPuan - $seviyeBaslangic) / max(1, $sonrakiSeviye - $seviyeBaslangic)) * 100);
$seviyeIlerleme = max(10, min(100, $seviyeIlerleme));
$sonrakiSeviyeKalan = max(0, $sonrakiSeviye - $ogrenciPuan);
$rozetBilgisi = rozetBilgisi($toplamKatilim);
$rozetAdi = $rozetBilgisi['rozet'];
$rozetKalan = $rozetBilgisi['kalan'];
$bildirimler = [];

if (!empty($yaklasanEtkinlikler)) {
    $ilkYaklasan = $yaklasanEtkinlikler[0];
    $bildirimler[] = 'Yakın etkinlik: "' . $ilkYaklasan['baslik'] . '" ' . tarihYaz($ilkYaklasan['tarih']) . ' tarihinde.';
}

foreach (array_slice($duyurular, 0, 2) as $duyuru) {
    $bildirimler[] = $duyuru['title'];
}

if ($rozetAdi !== 'Yeni Başlayan') {
    $bildirimler[] = 'Rozetiniz güncel: ' . $rozetAdi . '.';
} else {
    $bildirimler[] = 'Yeni rozet için ' . max(0, $rozetKalan) . ' etkinlik daha gerekiyor.';
}

$detayEtkinlik = null;
$detayBasvuruDurumu = '';

if ($sayfa === 'detay' && $etkinlikDetayId > 0) {
    $detaySorgu = $db->prepare(
        'SELECT e.*, COALESCE(k.katilim_sayisi, 0) AS katilim_sayisi
         FROM etkinlikler e
         LEFT JOIN (
            SELECT etkinlik_id, COUNT(*) AS katilim_sayisi
            FROM ogrenci_etkinlik_katilimlari
            WHERE katilim_durumu IN ("onaylandi", "katildi")
            GROUP BY etkinlik_id
         ) k ON k.etkinlik_id = e.id
         WHERE e.id = :id
         LIMIT 1'
    );
    $detaySorgu->execute(['id' => $etkinlikDetayId]);
    $detayEtkinlik = $detaySorgu->fetch();

    if (!$detayEtkinlik) {
        $sayfa = 'etkinlikler';
        $hata = 'Etkinlik detayı bulunamadı.';
    } else {
        $detayBasvuruDurumu = $basvuruDurumlari[(int) $detayEtkinlik['id']] ?? '';
    }
}
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Öğrenci Paneli</title>
    <style>
        * {
            box-sizing: border-box;
        }

        :root {
            --bg: #f6fff8;
            --panel: rgba(255, 255, 255, 0.95);
            --line: rgba(112, 179, 132, 0.18);
            --text: #244232;
            --muted: #607a68;
            --primary: #74c68a;
            --primary-dark: #57b06f;
            --accent: #dff5e5;
            --accent-strong: #bfe7c8;
            --soft: #eefaf1;
            --gold: #d9efb3;
            --olive: #9ccb8d;
            --danger: #df8b8b;
            --shadow: 0 24px 60px rgba(98, 157, 114, 0.14);
            --image-url: url("https://docs.gato.txst.edu/645421/w/1504/tnuKDzvcrnk8/Movie%20Night.jpg");
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Arial, Helvetica, sans-serif;
            color: var(--text);
            background: #ffffff !important;
            background-image: none !important;
        }

        body.student-page {
            overflow-x: hidden;
        }

        body.student-page::before {
            content: "Aktif Kampüs | Keşfet, katıl, rozet topla";
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 40;
            display: grid;
            place-items: center;
            min-height: 34px;
            color: #ffffff;
            background: linear-gradient(90deg, #6ebe82, #98d7a7, #cfecc8);
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.03em;
        }

        h1, h2, h3, p {
            margin-top: 0;
        }

        a {
            color: inherit;
        }

        button,
        .logout,
        .small-action,
        .secondary-button,
        .ghost-link,
        .detail-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 0 18px;
            border: 0;
            border-radius: 999px;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: transform 0.18s ease, box-shadow 0.18s ease, background 0.18s ease;
        }

        button:hover,
        .logout:hover,
        .small-action:hover,
        .secondary-button:hover,
        .ghost-link:hover,
        .detail-link:hover {
            transform: translateY(-2px);
        }

        .dashboard {
            width: min(1180px, calc(100% - 26px));
            margin: 0 auto;
            padding: 78px 0 40px;
        }

        .student-topbar {
            margin-bottom: 22px;
            padding: 24px 28px;
            border: 1px solid rgba(255, 255, 255, 0.86);
            border-radius: 28px;
            background: var(--panel);
            box-shadow: var(--shadow);
            backdrop-filter: blur(10px);
        }

        .student-topbar-content {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
        }

        .student-brand {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .student-brand-icon {
            display: grid;
            width: 58px;
            height: 58px;
            place-items: center;
            border-radius: 20px;
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), #b7e4c7);
            box-shadow: 0 16px 34px rgba(116, 198, 138, 0.24);
            font-size: 20px;
            font-weight: 700;
        }

        .student-topbar h1 {
            margin-bottom: 6px;
            color: var(--text);
            font-size: 42px;
            font-weight: 700;
        }

        .student-subtitle {
            max-width: 680px;
            margin-bottom: 0;
            color: var(--muted);
            line-height: 1.75;
        }

        .eyebrow {
            display: inline-flex;
            width: fit-content;
            margin-bottom: 8px;
            padding: 6px 12px;
            border-radius: 999px;
            color: #4c8c60;
            background: #edf9ef;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .student-top-actions {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .logout {
            color: #ffffff;
            background: linear-gradient(135deg, #8dce9d, #66b77d);
            box-shadow: 0 14px 26px rgba(102, 183, 125, 0.22);
        }

        .student-hero {
            display: grid;
            grid-template-columns: minmax(0, 1.18fr) minmax(280px, 0.82fr);
            overflow: hidden;
            margin-bottom: 22px;
            border-radius: 34px;
            background:
                radial-gradient(circle at top left, rgba(255, 255, 255, 0.42), transparent 28%),
                linear-gradient(135deg, #f4fff6 0%, #e3f7e8 42%, #cdeed6 74%, #b8e2c2 100%);
            box-shadow: 0 34px 80px rgba(109, 179, 129, 0.16);
        }

        .student-hero-content {
            padding: 48px 44px 44px;
            color: var(--text);
        }

        .hero-badge {
            display: inline-flex;
            margin-bottom: 18px;
            padding: 8px 14px;
            border-radius: 999px;
            color: #4b855e;
            background: rgba(255, 255, 255, 0.82);
            font-size: 12px;
            font-weight: 700;
        }

        .student-hero h2 {
            max-width: 640px;
            margin-bottom: 16px;
            color: var(--text);
            font-size: 48px;
            line-height: 1.06;
        }

        .student-hero p {
            max-width: 570px;
            margin-bottom: 24px;
            color: var(--muted);
            font-size: 17px;
            line-height: 1.8;
        }

        .hero-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .hero-actions a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 18px;
            border-radius: 999px;
            font-weight: 700;
            text-decoration: none;
        }

        .hero-actions a:first-child {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 14px 28px rgba(116, 198, 138, 0.24);
        }

        .hero-actions a:last-child {
            color: var(--text);
            background: rgba(255, 255, 255, 0.75);
            border: 1px solid rgba(255, 255, 255, 0.55);
        }

        .student-hero-art {
            position: relative;
            min-height: 100%;
        }

        .student-hero-art::before {
            content: "";
            position: absolute;
            inset: 30px 30px 30px 0;
            border-radius: 28px;
            background:
                linear-gradient(rgba(40, 62, 47, 0.14), rgba(40, 62, 47, 0.14)),
                var(--image-url) center / cover no-repeat;
            box-shadow: 0 24px 60px rgba(70, 110, 82, 0.18);
            animation: floatCard 4.5s ease-in-out infinite;
        }

        .student-hero-art span {
            position: absolute;
            display: block;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.24);
            animation: floatBadge 4s ease-in-out infinite;
        }

        .student-hero-art span:nth-child(1) {
            display: none;
            top: 42px;
            right: 36px;
            width: 74px;
            height: 74px;
        }

        .student-hero-art span:nth-child(2) {
            left: 12px;
            bottom: 58px;
            width: 54px;
            height: 54px;
            animation-delay: 0.5s;
        }

        .student-hero-art span:nth-child(3) {
            right: 70px;
            bottom: 46px;
            width: 100px;
            height: 34px;
            border-radius: 999px;
            animation-delay: 0.9s;
        }

        .student-nav {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
            padding: 14px;
            border: 1px solid rgba(255, 255, 255, 0.86);
            border-radius: 24px;
            background: rgba(255, 255, 255, 0.94);
            box-shadow: var(--shadow);
        }

        .student-nav a {
            display: inline-flex;
            align-items: center;
            min-height: 42px;
            padding: 0 16px;
            border-radius: 999px;
            color: #67816f;
            font-size: 14px;
            font-weight: 700;
            text-decoration: none;
        }

        .student-nav a.active,
        .student-nav a:hover {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), #95d7a4);
            box-shadow: 0 12px 26px rgba(116, 198, 138, 0.18);
        }

        .upcoming-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 22px;
            padding: 18px 22px;
            border: 1px solid rgba(255, 255, 255, 0.86);
            border-radius: 24px;
            background: rgba(255, 255, 255, 0.94);
            box-shadow: var(--shadow);
        }

        .upcoming-strip.is-near {
            border-color: rgba(255, 143, 163, 0.24);
            background: linear-gradient(135deg, rgba(255, 245, 248, 0.98), rgba(255, 249, 241, 0.98));
        }

        .upcoming-strip-copy {
            display: grid;
            gap: 8px;
        }

        .upcoming-strip-badge {
            display: inline-flex;
            width: fit-content;
            min-height: 32px;
            align-items: center;
            padding: 0 12px;
            border-radius: 999px;
            color: #ff7a55;
            background: #fff6ea;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-transform: uppercase;
        }

        .upcoming-strip.is-near .upcoming-strip-badge {
            color: #ffffff;
            background: linear-gradient(135deg, #ff8fa3, #ffbe87);
        }

        .upcoming-strip strong {
            color: #24324d;
            font-size: 26px;
            line-height: 1.2;
        }

        .upcoming-strip p {
            margin: 0;
            color: #6b7890;
            line-height: 1.7;
        }

        .upcoming-strip-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 18px;
            border-radius: 999px;
            color: #ffffff;
            background: linear-gradient(135deg, #ff8fa3, #ffbe87);
            box-shadow: 0 14px 24px rgba(255, 143, 163, 0.18);
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
        }

        .upcoming-strip-link:hover {
            transform: translateY(-2px);
        }

        .student-message {
            margin-bottom: 18px;
        }

        .alert,
        .success {
            padding: 14px 16px;
            border-radius: 20px;
            box-shadow: 0 12px 24px rgba(109, 179, 129, 0.08);
        }

        .alert {
            border: 1px solid #ffd7d3;
            color: #9c4138;
            background: #fff4f2;
        }

        .success {
            border: 1px solid #d7ebd8;
            color: #497057;
            background: #f4fcf5;
        }

        .student-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 26px;
        }

        .stat-card {
            position: relative;
            overflow: hidden;
            min-height: 210px;
            padding: 24px 22px;
            border-radius: 26px;
            color: var(--text);
            box-shadow: 0 20px 46px rgba(109, 179, 129, 0.16);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-6px) rotate(-0.4deg);
            box-shadow: 0 24px 60px rgba(109, 179, 129, 0.20);
        }

        .stat-card::before {
            content: attr(data-rank);
            position: absolute;
            top: 16px;
            right: 16px;
            padding: 7px 11px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.42);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .stat-card::after {
            content: "";
            position: absolute;
            width: 140px;
            height: 140px;
            right: -35px;
            bottom: -40px;
            border-radius: 30px;
            background: rgba(255, 255, 255, 0.25);
            transform: rotate(26deg);
        }

        .stat-card span,
        .stat-card strong,
        .stat-card p,
        .stat-card small {
            position: relative;
            z-index: 1;
            display: block;
        }

        .stat-card span {
            margin-bottom: 12px;
            font-size: 13px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #456454;
        }

        .stat-card strong {
            margin-bottom: 10px;
            font-size: 34px;
            line-height: 1.05;
            color: #214131;
        }

        .stat-card p {
            margin-bottom: 12px;
            color: #537062;
            line-height: 1.65;
            font-size: 14px;
        }

        .stat-card small {
            color: #617b69;
            font-size: 12px;
            line-height: 1.5;
            font-weight: 700;
        }

        .quest-card {
            background: linear-gradient(145deg, #dff5e5, #c9ecd3 42%, #b0deb9 100%);
        }

        .xp-card {
            background: linear-gradient(145deg, #eff8d5, #dff0b8 42%, #cde7a6 100%);
        }

        .badge-card {
            background: linear-gradient(145deg, #e4f6e5, #cde8cf 42%, #b5dcb7 100%);
        }

        .level-card {
            background: linear-gradient(145deg, #eaf8ec, #d4efda 42%, #bde5c7 100%);
        }

        .student-showcase {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 30px;
            align-items: start;
        }

        .showcase-side {
            display: grid;
            gap: 18px;
        }

        .showcase-card {
            position: relative;
            overflow: hidden;
            padding: 26px;
            border: 1px solid rgba(116, 198, 138, 0.16);
            border-radius: 28px;
            background: linear-gradient(180deg, #ffffff, #f7fff8);
            box-shadow: var(--shadow);
        }

        .showcase-card::before {
            content: "";
            position: absolute;
            inset: auto -30px -30px auto;
            width: 130px;
            height: 130px;
            border-radius: 30px;
            background: linear-gradient(135deg, rgba(116, 198, 138, 0.10), rgba(191, 231, 200, 0.16));
            transform: rotate(22deg);
        }

        .showcase-tag {
            position: relative;
            z-index: 1;
            display: inline-flex;
            margin-bottom: 14px;
            padding: 7px 12px;
            border-radius: 999px;
            color: #4f8b61;
            background: #edf9ef;
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .showcase-card h3 {
            position: relative;
            z-index: 1;
            margin-bottom: 12px;
            color: var(--text);
            font-size: 28px;
            line-height: 1.18;
        }

        .showcase-card p {
            position: relative;
            z-index: 1;
            margin-bottom: 18px;
            color: var(--muted);
            line-height: 1.75;
        }

        .showcase-primary {
            background: linear-gradient(145deg, #f1fff4 0%, #ddf6e3 50%, #c7eccf 100%);
        }

        .showcase-primary .showcase-tag {
            color: #3f7a52;
            background: rgba(255, 255, 255, 0.88);
        }

        .showcase-buttons {
            position: relative;
            z-index: 1;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 18px;
        }

        .showcase-buttons a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 0 16px;
            border-radius: 999px;
            font-weight: 700;
            text-decoration: none;
        }

        .showcase-buttons a:first-child {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
        }

        .showcase-buttons a:last-child {
            color: var(--text);
            background: rgba(255, 255, 255, 0.74);
            border: 1px solid rgba(116, 198, 138, 0.18);
        }

        .quick-points {
            position: relative;
            z-index: 1;
            display: grid;
            gap: 12px;
        }

        .quick-points article {
            padding: 15px 16px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.56);
            border: 1px solid rgba(116, 198, 138, 0.14);
        }

        .quick-points strong {
            display: block;
            margin-bottom: 6px;
            color: var(--text);
            font-size: 15px;
        }

        .quick-points span {
            color: #577061;
            font-size: 13px;
            line-height: 1.6;
        }

        .guide-list {
            position: relative;
            z-index: 1;
            display: grid;
            gap: 14px;
        }

        .guide-item {
            display: grid;
            grid-template-columns: 46px minmax(0, 1fr);
            gap: 12px;
            align-items: start;
            padding: 14px;
            border-radius: 18px;
            background: #f7fff8;
            border: 1px solid rgba(116, 198, 138, 0.14);
        }

        .guide-item strong {
            display: grid;
            width: 46px;
            height: 46px;
            place-items: center;
            border-radius: 14px;
            color: #ffffff;
            background: linear-gradient(135deg, #74c68a, #57b06f);
            font-size: 16px;
        }

        .guide-item span {
            color: #5a7564;
            font-size: 15px;
            font-weight: 600;
            line-height: 1.55;
        }

        .route-list {
            position: relative;
            z-index: 1;
            display: grid;
            gap: 12px;
        }

        .route-list article {
            padding: 16px;
            border-radius: 18px;
            background: linear-gradient(145deg, #fbfffb, #f2fbf3);
            border: 1px solid rgba(116, 198, 138, 0.14);
        }

        .route-list strong {
            display: block;
            margin-bottom: 6px;
            color: #4f8b61;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .route-list span {
            display: block;
            margin-bottom: 6px;
            color: var(--text);
            font-size: 17px;
            font-weight: 700;
            line-height: 1.45;
        }

        .route-list small {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .student-section {
            margin-bottom: 30px;
            padding: 28px;
            border: 1px solid rgba(255, 255, 255, 0.84);
            border-radius: 30px;
            background: rgba(255, 255, 255, 0.96);
            box-shadow: var(--shadow);
        }

        .section-heading {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            margin-bottom: 22px;
        }

        .section-heading h2 {
            margin-bottom: 0;
            color: var(--text);
            font-size: 32px;
        }

        .section-heading a {
            color: #4f8b61;
            font-weight: 700;
            text-decoration: none;
        }

        .events-subsection + .events-subsection {
            margin-top: 28px;
            padding-top: 28px;
            border-top: 1px solid rgba(116, 198, 138, 0.12);
        }

        .events-subsection-heading {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 18px;
        }

        .events-subsection-heading h3 {
            margin: 0;
            color: var(--text);
            font-size: 24px;
        }

        .events-subsection-heading p {
            margin: 6px 0 0;
            color: var(--muted);
            line-height: 1.7;
        }

        .events-subsection-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 48px;
            min-height: 36px;
            padding: 0 14px;
            border-radius: 999px;
            color: #4f8b61;
            background: #edf9ef;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }

        .event-grid,
        .recent-grid,
        .notifications-grid,
        .notice-list,
        .points-grid,
        .profile-layout {
            display: grid;
            gap: 18px;
        }

        .event-grid,
        .recent-grid,
        .notifications-grid,
        .notice-list {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .event-card {
            position: relative;
            display: grid;
            gap: 12px;
            overflow: hidden;
            min-height: 340px;
            padding: 170px 22px 22px;
            border: 1px solid rgba(116, 198, 138, 0.14);
            border-radius: 24px;
            background: #ffffff;
            box-shadow: 0 18px 42px rgba(98, 157, 114, 0.08);
            transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        }

        .event-card::before {
            content: "";
            position: absolute;
            inset: 0 0 auto 0;
            height: 150px;
            background:
                linear-gradient(135deg, rgba(116, 198, 138, 0.56), rgba(217, 239, 179, 0.32)),
                var(--image-url) center / cover no-repeat;
            transition: transform 0.25s ease, filter 0.25s ease;
        }

        .event-card::after {
            content: "Etkinlik";
            position: absolute;
            top: 16px;
            left: 16px;
            z-index: 1;
            padding: 7px 11px;
            border-radius: 999px;
            color: #ffffff;
            background: linear-gradient(90deg, var(--primary), var(--olive));
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .event-card:hover {
            transform: translateY(-6px);
            border-color: rgba(116, 198, 138, 0.22);
            box-shadow: 0 24px 52px rgba(98, 157, 114, 0.12);
        }

        .event-card:hover::before {
            transform: scale(1.04);
            filter: saturate(1.05);
        }

        .event-card.joined {
            background: linear-gradient(180deg, #ffffff, #fbfffc);
        }

        .event-card.past {
            background: linear-gradient(180deg, #ffffff, #fff8f2);
        }

        .event-card.past::after {
            content: "Geçmiş";
            background: linear-gradient(90deg, #97a9c1, #7d91a8);
        }

        .event-card h3 {
            position: relative;
            z-index: 1;
            margin: 0;
            color: var(--text);
            font-size: 21px;
            line-height: 1.28;
        }

        .event-card p {
            position: relative;
            z-index: 1;
            margin: 0;
            color: var(--muted);
            line-height: 1.65;
        }

        .event-card ul {
            position: relative;
            z-index: 1;
            display: grid;
            gap: 7px;
            margin: 0;
            padding-left: 0;
            list-style: none;
            color: #5b7261;
            font-size: 14px;
        }

        .category-badge {
            position: relative;
            z-index: 1;
            width: fit-content;
            color: #4f8b61;
            font-size: 13px;
            font-weight: 700;
        }

        .joined-badge,
        .status-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            width: fit-content;
            padding: 0 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }

        .joined-badge.pending,
        .status-badge.pending {
            color: #6c6a2d;
            background: #f3f8d8;
        }

        .joined-badge.approved,
        .status-badge.approved {
            color: #4e6b55;
            background: #edf8ef;
        }

        .joined-badge.rejected,
        .status-badge.rejected {
            color: #9d4038;
            background: #fff3f1;
        }

        .joined-badge.neutral,
        .status-badge.neutral {
            color: #6d786f;
            background: #eef4ef;
        }

        .small-action {
            color: #ffffff;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            box-shadow: 0 12px 24px rgba(116, 198, 138, 0.18);
        }

        .small-action.cancel {
            background: linear-gradient(135deg, #df9a9a, #d77777);
            box-shadow: 0 12px 24px rgba(215, 119, 119, 0.18);
        }

        .secondary-button,
        .ghost-link {
            color: var(--text);
            background: #ffffff;
            border: 1px solid rgba(116, 198, 138, 0.16);
        }

        .detail-link {
            color: #4f8b61;
            background: #ecfbef;
        }

        .card-actions,
        .status-row,
        .filters-actions,
        .profile-actions,
        .inline-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .card-actions {
            align-items: center;
            margin-top: auto;
        }

        .notification-card,
        .notice-list article,
        .empty-state,
        .card,
        .detail-panel,
        .info-panel,
        .points-card,
        .progress-card {
            padding: 22px;
            border: 1px solid rgba(116, 198, 138, 0.14);
            border-radius: 24px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(247, 255, 248, 0.98));
            box-shadow: 0 14px 30px rgba(98, 157, 114, 0.08);
        }

        .notification-card span {
            display: inline-flex;
            width: fit-content;
            min-height: 30px;
            padding: 0 12px;
            border-radius: 999px;
            color: #4f8b61;
            background: #edf9ef;
            font-size: 12px;
            font-weight: 700;
            margin-bottom: 12px;
        }

        .notification-card p,
        .notice-list article p,
        .card p,
        .detail-panel p,
        .info-panel p,
        .points-card p,
        .progress-card p,
        dd {
            color: var(--muted);
            line-height: 1.7;
        }

        .notice-list article h3,
        .card h2,
        .detail-panel h2,
        .info-panel h3,
        .points-card h3,
        .progress-card h3 {
            color: var(--text);
        }

        .notice-list article small {
            display: inline-flex;
            min-height: 30px;
            align-items: center;
            padding: 0 12px;
            border-radius: 999px;
            color: #4f8b61;
            background: #edf9ef;
            font-size: 12px;
            font-weight: 700;
        }

        .filters-bar {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 22px;
            padding: 18px;
            border: 1px solid rgba(116, 198, 138, 0.14);
            border-radius: 24px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.98), rgba(247, 255, 248, 0.98));
        }

        .filters-actions {
            grid-column: 1 / -1;
        }

        .field,
        .profile-form .field,
        .password-form .field {
            display: grid;
            gap: 8px;
        }

        .filters-bar label,
        .profile-form label,
        .password-form label {
            color: #52745d;
            font-size: 13px;
            font-weight: 700;
        }

        .filters-bar input,
        .filters-bar select,
        .profile-form input,
        .profile-form select,
        .password-form input {
            width: 100%;
            min-height: 46px;
            padding: 12px 14px;
            border: 1px solid rgba(116, 198, 138, 0.16);
            border-radius: 18px;
            background: #fdfffd;
            color: var(--text);
            font-size: 14px;
            font-family: inherit;
        }

        .profile-form select[multiple] {
            min-height: 220px;
            padding: 10px;
        }

        .filters-bar input:focus,
        .filters-bar select:focus,
        .profile-form input:focus,
        .profile-form select:focus,
        .password-form input:focus {
            border-color: var(--primary);
            outline: none;
            box-shadow: 0 0 0 4px rgba(116, 198, 138, 0.12);
        }

        .field-note {
            margin: 0;
            color: var(--muted);
            font-size: 13px;
            line-height: 1.6;
        }

        .profile-form,
        .password-form {
            display: grid;
            gap: 16px;
        }

        .profile-layout {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        dl {
            display: grid;
            gap: 12px;
            margin: 0;
        }

        dl div {
            display: grid;
            grid-template-columns: 130px minmax(0, 1fr);
            gap: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid #e7f2e9;
        }

        dt {
            color: #6d8774;
            font-weight: 700;
        }

        dd {
            margin: 0;
        }

        .chip-group {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 14px;
        }

        .chip-group.compact {
            margin-top: 0;
        }

        .chip-group span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 0 14px;
            border-radius: 999px;
            color: #4f8b61;
            background: #edf9ef;
            font-size: 12px;
            font-weight: 700;
        }

        .detail-layout {
            display: grid;
            grid-template-columns: minmax(0, 1.1fr) minmax(300px, 0.9fr);
            gap: 18px;
        }

        .detail-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
            margin: 20px 0;
        }

        .detail-meta article,
        .points-card article {
            padding: 16px;
            border: 1px solid rgba(116, 198, 138, 0.14);
            border-radius: 18px;
            background: #ffffff;
        }

        .detail-meta span,
        .points-card span {
            display: block;
            margin-bottom: 8px;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        .detail-meta strong,
        .points-card strong {
            color: var(--text);
            font-size: 18px;
            font-weight: 700;
        }

        .match-note {
            margin-bottom: 16px;
            padding: 14px 16px;
            border: 1px solid #d5ecd8;
            border-radius: 18px;
            color: #4f6f59;
            background: #f4fcf5;
            font-weight: 700;
        }

        .points-grid {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }

        .points-card strong {
            font-size: 34px;
            line-height: 1;
        }

        .progress-track {
            height: 16px;
            margin: 18px 0 12px;
            overflow: hidden;
            border-radius: 999px;
            background: #e8f4ea;
        }

        .progress-bar {
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(135deg, var(--primary), var(--olive));
        }

        .student-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 18px;
            padding: 22px 26px;
            border: 1px solid rgba(255, 255, 255, 0.84);
            border-radius: 24px;
            background: rgba(255, 255, 255, 0.95);
            box-shadow: var(--shadow);
        }

        .student-footer p {
            margin: 0;
            color: var(--muted);
            line-height: 1.6;
        }

        .launch-stack {
            position: relative;
            z-index: 1;
            display: grid;
            gap: 12px;
        }

        .launch-card {
            overflow: hidden;
            border: 1px solid rgba(255, 255, 255, 0.34);
            border-radius: 20px;
            background: rgba(255, 255, 255, 0.24);
            backdrop-filter: blur(8px);
            transition: background 0.2s ease, transform 0.2s ease;
        }

        .launch-card:hover {
            transform: translateY(-2px);
            background: rgba(255, 255, 255, 0.30);
        }

        .launch-card summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 16px 18px;
            cursor: pointer;
            list-style: none;
        }

        .launch-card summary::-webkit-details-marker {
            display: none;
        }

        .launch-title-wrap {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .launch-no {
            display: grid;
            place-items: center;
            width: 36px;
            height: 36px;
            flex-shrink: 0;
            border-radius: 12px;
            color: var(--primary-dark);
            background: rgba(255, 255, 255, 0.92);
            font-size: 12px;
            font-weight: 700;
        }

        .launch-title-text {
            color: var(--text);
            font-size: 16px;
            font-weight: 700;
        }

        .launch-arrow {
            display: grid;
            place-items: center;
            width: 34px;
            height: 34px;
            flex-shrink: 0;
            border-radius: 10px;
            color: var(--primary-dark);
            background: rgba(255, 255, 255, 0.70);
            font-size: 22px;
            line-height: 1;
            transition: transform 0.22s ease, background 0.22s ease;
        }

        .launch-card[open] .launch-arrow {
            transform: rotate(45deg);
            background: #ffffff;
        }

        .launch-body {
            padding: 0 18px 18px 66px;
            color: var(--muted);
            font-size: 14px;
            line-height: 1.75;
        }

        .launch-card[open] {
            background: rgba(255, 255, 255, 0.38);
        }

        @keyframes floatCard {
            0%, 100% {
                transform: translateY(0) rotate(0deg);
            }

            50% {
                transform: translateY(-10px) rotate(1deg);
            }
        }

        @keyframes floatBadge {
            0%, 100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-12px);
            }
        }

        @media (max-width: 1080px) {
            .student-stats,
            .points-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .student-showcase,
            .detail-layout,
            .profile-layout {
                grid-template-columns: 1fr;
            }

            .event-grid,
            .recent-grid,
            .notifications-grid,
            .notice-list {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 760px) {
            body.student-page::before {
                min-height: 36px;
                padding: 0 14px;
                text-align: center;
            }

            .dashboard {
                width: min(100% - 18px, 1180px);
                padding-top: 68px;
            }

            .student-topbar,
            .student-section,
            .showcase-card,
            .notification-card,
            .notice-list article,
            .card,
            .detail-panel,
            .info-panel,
            .points-card,
            .progress-card,
            .student-footer {
                padding: 20px;
                border-radius: 22px;
            }

            .student-topbar-content,
            .student-brand,
            .student-top-actions,
            .student-footer {
                flex-direction: column;
                align-items: stretch;
            }

            .student-topbar h1 {
                font-size: 32px;
            }

            .student-hero {
                grid-template-columns: 1fr;
            }

            .student-hero-content {
                padding: 34px 24px;
            }

            .student-hero h2 {
                font-size: 34px;
            }

            .student-hero-art {
                min-height: 340px;
            }

            .student-hero-art::before {
                inset: 0 24px 28px;
            }

            .student-stats,
            .event-grid,
            .recent-grid,
            .notifications-grid,
            .notice-list,
            .filters-bar,
            .profile-layout,
            .points-grid,
            .detail-layout {
                grid-template-columns: 1fr;
            }

            .student-nav {
                gap: 10px;
            }

            .student-nav a,
            .logout,
            .hero-actions a,
            .showcase-buttons a,
            .secondary-button,
            .ghost-link {
                width: 100%;
            }

            .upcoming-strip {
                flex-direction: column;
                align-items: stretch;
            }

            .upcoming-strip-link {
                width: 100%;
            }

            .detail-meta,
            dl div {
                grid-template-columns: 1fr;
                gap: 6px;
            }

            .launch-body {
                padding: 0 16px 16px 16px;
            }
        }

        .points-card {
            position: relative;
            overflow: hidden;
            color: #214131;
            border: 0;
            min-height: 220px;
        }

        .points-card::before {
            content: "";
            position: absolute;
            right: -28px;
            bottom: -28px;
            width: 120px;
            height: 120px;
            border-radius: 28px;
            background: rgba(255, 255, 255, 0.20);
            transform: rotate(20deg);
        }

        .points-card > * {
            position: relative;
            z-index: 1;
        }

        .points-card span {
            color: rgba(33, 65, 49, 0.78);
        }

        .points-card strong {
            font-size: 36px;
            color: #183222;
        }

        .application-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 18px;
        }

        .application-note {
            margin-top: 22px;
            padding: 18px 20px;
            border: 1px solid rgba(209, 190, 168, 0.30);
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.76);
            color: #6f685f;
            line-height: 1.7;
        }

        .application-results {
            margin-top: 22px;
        }

        .points-total {
            background: linear-gradient(145deg, #dff6e5, #c8edd3 45%, #b1e1bf 100%);
        }

        .points-badge {
            background: linear-gradient(145deg, #eef7cf, #dceca8 45%, #cadd82 100%);
        }

        .points-joined {
            background: linear-gradient(145deg, #e6f6ff, #ccecff 45%, #addcf6 100%);
        }

        .points-next {
            background: linear-gradient(145deg, #ffeccd, #ffdca8 45%, #f3c780 100%);
        }

        .application-pending {
            background: linear-gradient(145deg, #fff6d8, #ffecb0 48%, #ffe08a 100%);
        }

        .application-approved {
            background: linear-gradient(145deg, #e8f4ff, #d5e8ff 48%, #bbd7ff 100%);
        }

        .application-completed {
            background: linear-gradient(145deg, #e7fff3, #cff6e2 48%, #afeac9 100%);
        }

        .progress-card.colorful {
            border: 0;
            background: linear-gradient(145deg, #f2fff5 0%, #def5e5 48%, #c8ebd3 100%);
            box-shadow: 0 20px 40px rgba(98, 157, 114, 0.12);
        }

        .progress-card.colorful h3 {
            margin-bottom: 10px;
        }

        .progress-card.colorful p strong {
            color: #2f6c45;
        }

        .progress-track.colorful {
            height: 18px;
            background: rgba(255, 255, 255, 0.75);
            box-shadow: inset 0 0 0 1px rgba(116, 198, 138, 0.10);
        }

        .progress-bar.colorful {
            background: linear-gradient(90deg, #74c68a 0%, #9fd58b 50%, #d8e98d 100%);
            box-shadow: 0 8px 18px rgba(116, 198, 138, 0.22);
        }

        :root {
            --bg: #fffaf6;
            --panel: rgba(255, 255, 255, 0.92);
            --line: rgba(255, 255, 255, 0.78);
            --text: #24324d;
            --muted: #69778f;
            --primary: #ff6f91;
            --primary-dark: #ff4f78;
            --accent: #7edec9;
            --accent-strong: #59cdb6;
            --soft: #fff7ef;
            --gold: #ffd96f;
            --olive: #7fc9ff;
            --danger: #ff8a8a;
            --shadow: 0 20px 45px rgba(75, 92, 122, 0.10);
        }

        body {
            font-family: "Trebuchet MS", "Segoe UI", sans-serif;
            background: #ffffff;
        }

        body.student-page::before {
            content: "";
            color: transparent;
            background: #ffffff;
            box-shadow: none;
        }

        .student-topbar,
        .student-section,
        .showcase-card,
        .notification-card,
        .notice-list article,
        .card,
        .detail-panel,
        .info-panel,
        .points-card,
        .progress-card,
        .student-footer {
            background: rgba(255, 255, 255, 0.88);
            border: 1px solid rgba(255, 255, 255, 0.78);
            box-shadow: 0 20px 50px rgba(72, 98, 148, 0.08);
            backdrop-filter: blur(12px);
        }

        .student-topbar h1,
        .section-heading h2,
        .showcase-card h3,
        .student-hero h2,
        .notice-list article h3,
        .card h2,
        .info-panel h3,
        .progress-card h3 {
            color: #24324d;
        }

        .student-subtitle,
        .showcase-card p,
        .notification-card p,
        .notice-list article p,
        .event-card p,
        .field-note,
        .student-footer p,
        dd,
        .route-list small,
        .launch-body {
            color: #68778f;
        }

        .eyebrow,
        .showcase-tag,
        .notification-card span,
        .notice-list article small {
            background: #fff6ea;
            color: #ff7a55;
        }

        .student-brand-icon {
            background: linear-gradient(135deg, #ff6f91, #ffb86d);
            box-shadow: 0 16px 34px rgba(255, 111, 145, 0.25);
        }

        .logout,
        .small-action,
        .hero-actions a:first-child,
        .showcase-buttons a:first-child {
            background: linear-gradient(135deg, #ff6f91, #ff8a6b);
            box-shadow: 0 14px 28px rgba(255, 111, 145, 0.22);
            color: #ffffff;
        }

        .hero-actions a:last-child,
        .showcase-buttons a:last-child,
        .secondary-button,
        .ghost-link,
        .detail-link {
            background: rgba(255, 255, 255, 0.88);
            border: 1px solid rgba(255, 111, 145, 0.16);
            color: #24324d;
        }

        .student-nav {
            background: rgba(255, 255, 255, 0.88);
        }

        .student-nav a {
            color: #66738b;
        }

        .student-nav a.active,
        .student-nav a:hover {
            color: #ffffff;
            background: linear-gradient(135deg, #ff6f91, #ffb86d);
            box-shadow: 0 12px 24px rgba(255, 111, 145, 0.18);
        }

        .hero-badge {
            background: #ffffff;
            color: #ff7a55;
            box-shadow: 0 10px 22px rgba(255, 183, 109, 0.16);
        }

        .student-hero {
            background:
                radial-gradient(circle at top left, rgba(255, 255, 255, 0.58), transparent 24%),
                linear-gradient(135deg, #fff2eb 0%, #ffe8f3 30%, #eefcf8 66%, #edf7ff 100%);
            box-shadow: 0 34px 80px rgba(255, 111, 145, 0.10);
        }

        .student-hero-art::before {
            box-shadow: 0 24px 60px rgba(85, 109, 165, 0.16);
        }

        .quest-card {
            background: linear-gradient(145deg, #dffaf1, #bff0de 50%, #99e2c6 100%);
        }

        .xp-card {
            background: linear-gradient(145deg, #fff5cf, #ffe39c 50%, #ffd16d 100%);
        }

        .badge-card {
            background: linear-gradient(145deg, #e7f4ff, #cfe7ff 50%, #add6ff 100%);
        }

        .level-card {
            background: linear-gradient(145deg, #ffe7f0, #ffcddd 50%, #ffadc6 100%);
        }

        .stat-card span {
            color: #4f6880;
        }

        .stat-card p,
        .stat-card small {
            color: #54677c;
        }

        .student-showcase {
            grid-template-columns: 1.08fr 0.92fr;
        }

        .showcase-primary {
            background: linear-gradient(145deg, #fff0f5 0%, #ffe8dc 42%, #e7fbf5 100%);
        }

        .showcase-card::before {
            background: linear-gradient(135deg, rgba(255, 111, 145, 0.12), rgba(126, 222, 201, 0.18));
        }

        .launch-card,
        .route-list article,
        .guide-item {
            background: rgba(255, 255, 255, 0.72);
            border-color: rgba(255, 255, 255, 0.75);
        }

        .launch-card[open] {
            background: rgba(255, 255, 255, 0.84);
        }

        .launch-no,
        .guide-item strong {
            color: #ffffff;
            background: linear-gradient(135deg, #ff6f91, #ffb86d);
        }

        .launch-arrow {
            background: #ffffff;
            color: #ff6f91;
        }

        .route-list article:nth-child(1) {
            background: linear-gradient(145deg, #ecfff7, #ddfbef);
        }

        .route-list article:nth-child(2) {
            background: linear-gradient(145deg, #eef7ff, #ddebff);
        }

        .route-list article:nth-child(3) {
            background: linear-gradient(145deg, #fff8eb, #ffeccd);
        }

        .route-list strong {
            color: #ff7a55;
        }

        .route-list span {
            color: #24324d;
        }

        .chip-group span,
        .category-badge {
            background: #f5f1ff;
            color: #6d60d7;
            border-radius: 999px;
            padding: 6px 12px;
        }

        .event-card {
            border-color: rgba(126, 222, 201, 0.18);
            box-shadow: 0 18px 42px rgba(83, 113, 163, 0.08);
        }

        .event-card::before {
            background:
                linear-gradient(135deg, rgba(255, 111, 145, 0.48), rgba(255, 215, 111, 0.30), rgba(126, 222, 201, 0.30)),
                var(--image-url) center / cover no-repeat;
        }

        .event-card::after {
            background: linear-gradient(90deg, #ff6f91, #7edec9);
        }

        .event-card:hover {
            border-color: rgba(255, 111, 145, 0.18);
            box-shadow: 0 26px 56px rgba(255, 111, 145, 0.12);
        }

        .joined-badge.pending,
        .status-badge.pending {
            background: #fff3bf;
            color: #7a5f00;
        }

        .joined-badge.approved,
        .status-badge.approved {
            background: #dff9ef;
            color: #1f7a53;
        }

        .joined-badge.rejected,
        .status-badge.rejected {
            background: #ffe1e1;
            color: #b84d4d;
        }

        .joined-badge.neutral,
        .status-badge.neutral {
            background: #eef1ff;
            color: #5d6790;
        }

        .filters-bar {
            background: linear-gradient(145deg, #fffdfd, #f7fffb);
        }

        .filters-bar input:focus,
        .filters-bar select:focus,
        .profile-form input:focus,
        .profile-form select:focus,
        .password-form input:focus {
            border-color: #ff6f91;
            box-shadow: 0 0 0 4px rgba(255, 111, 145, 0.12);
        }

        .points-total {
            background: linear-gradient(145deg, #ffe8f0, #ffd4e2 48%, #ffbbcf 100%);
        }

        .points-badge {
            background: linear-gradient(145deg, #fff5cf, #ffe59f 48%, #ffd06d 100%);
        }

        .points-joined {
            background: linear-gradient(145deg, #e8f5ff, #cfe8ff 48%, #afd8ff 100%);
        }

        .points-next {
            background: linear-gradient(145deg, #eafff7, #ccf7e8 48%, #a3ead3 100%);
        }

        .progress-card.colorful {
            background: linear-gradient(145deg, #fff6fb 0%, #eefcf8 54%, #edf7ff 100%);
            box-shadow: 0 20px 40px rgba(255, 111, 145, 0.10);
        }

        .progress-card.colorful p strong {
            color: #ff5f87;
        }

        .progress-track.colorful {
            background: rgba(255, 255, 255, 0.82);
        }

        .progress-bar.colorful {
            background: linear-gradient(90deg, #ff6f91, #ffcb6b, #7edec9, #7fc9ff);
            box-shadow: 0 8px 18px rgba(255, 111, 145, 0.20);
        }

        .student-footer {
            background: linear-gradient(145deg, rgba(255, 255, 255, 0.92), rgba(245, 252, 255, 0.94));
        }

        .showcase-card {
            background: rgba(255, 252, 247, 0.82);
            border: 1px solid rgba(214, 197, 178, 0.34);
            box-shadow: 0 18px 40px rgba(93, 77, 60, 0.08);
            backdrop-filter: blur(12px);
        }

        .showcase-card::before {
            background: linear-gradient(
                135deg,
                rgba(234, 220, 204, 0.18),
                rgba(255, 255, 255, 0.10)
            );
        }

        .showcase-primary {
            background: rgba(250, 244, 236, 0.78);
            border: 1px solid rgba(209, 190, 168, 0.34);
            box-shadow: 0 20px 44px rgba(99, 82, 64, 0.10);
        }

        .showcase-primary .showcase-tag,
        .showcase-card .showcase-tag {
            color: #8a6448;
            background: rgba(255, 255, 255, 0.72);
            border: 1px solid rgba(208, 189, 168, 0.30);
        }

        .showcase-card h3,
        .showcase-primary h3 {
            color: #2f2d2a;
        }

        .showcase-card p,
        .showcase-primary p {
            color: #6f685f;
        }

        .launch-card {
            background: rgba(255, 255, 255, 0.42);
            border: 1px solid rgba(211, 194, 176, 0.30);
            backdrop-filter: blur(8px);
        }

        .launch-card:hover {
            background: rgba(255, 255, 255, 0.56);
        }

        .launch-card[open] {
            background: rgba(255, 255, 255, 0.68);
        }

        .launch-no {
            color: #8b664a;
            background: rgba(255, 250, 245, 0.92);
        }

        .launch-title-text {
            color: #2f2d2a;
        }

        .launch-arrow {
            color: #8b664a;
            background: rgba(255, 255, 255, 0.76);
        }

        .launch-body {
            color: #6f685f;
        }

        .route-list article {
            background: rgba(255, 255, 255, 0.48);
            border: 1px solid rgba(211, 194, 176, 0.28);
        }

        .route-list strong {
            color: #8b664a;
        }

        .route-list span {
            color: #2f2d2a;
        }

        .route-list small {
            color: #6f685f;
        }

        .showcase-primary {
            background: rgba(247, 240, 230, 0.82);
            border: 1px solid rgba(201, 186, 166, 0.34);
            box-shadow: 0 20px 44px rgba(99, 82, 64, 0.10);
        }

        .showcase-primary::before {
            background: linear-gradient(
                135deg,
                rgba(232, 220, 205, 0.20),
                rgba(255, 255, 255, 0.08)
            );
        }

        .showcase-primary .showcase-tag {
            color: #8a6648;
            background: rgba(255, 255, 255, 0.70);
            border: 1px solid rgba(205, 189, 169, 0.28);
        }

        .showcase-primary h3 {
            color: #2f2b27;
        }

        .showcase-primary p {
            color: #6f685f;
        }

        .launch-card {
            background: rgba(255, 255, 255, 0.42);
            border: 1px solid rgba(205, 189, 169, 0.26);
        }

        .launch-card:hover {
            background: rgba(255, 255, 255, 0.54);
        }

        .launch-card[open] {
            background: rgba(255, 255, 255, 0.66);
        }

        .launch-no {
            color: #866347;
            background: rgba(255, 251, 246, 0.92);
        }

        .launch-title-text {
            color: #2f2b27;
        }

        .launch-arrow {
            color: #866347;
            background: rgba(255, 255, 255, 0.74);
        }

        .launch-body {
            color: #6f685f;
        }

        .student-shell {
    display: flex;
    align-items: flex-start;
    gap: 28px;
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 78px 24px 40px 0;
}


        .dashboard {
            flex: 1;
            width: auto !important;
            margin: 0;
            padding: 0;
        }

        .student-sidebar {
            position: sticky;
            top: 48px;
            width: 290px;
            min-width: 290px;
        }

        .sidebar-card {
    display: flex;
    flex-direction: column;
    gap: 18px;
    min-height: calc(100vh - 128px);
    padding: 24px 18px 18px;
    border: 1px solid rgba(209, 190, 168, 0.32);
    border-radius: 28px;
    background: rgba(255, 252, 247, 0.96);
    box-shadow: 0 24px 60px rgba(99, 82, 64, 0.12);
    backdrop-filter: blur(12px);
}

.sidebar-toggle {
    display: grid;
    gap: 4px;
    width: 42px;
    height: 42px;
    min-height: 42px;
    padding: 10px;
    border: 1px solid rgba(209, 190, 168, 0.32);
    border-radius: 14px;
    background: rgba(255, 250, 245, 0.92);
    box-shadow: none;
    cursor: default;
}

.sidebar-toggle:hover {
    transform: none;
    box-shadow: none;
}

.sidebar-toggle span {
    display: block;
    width: 100%;
    height: 2px;
    border-radius: 999px;
    background: #8b664a;
}

.sidebar-brand-icon {
    display: grid;
    place-items: center;
    width: 48px;
    height: 48px;
    border-radius: 16px;
    color: #ffffff;
    background: linear-gradient(135deg, #ff8fa3, #ffbe87);
    box-shadow: 0 14px 24px rgba(255, 143, 163, 0.24);
    font-size: 16px;
    font-weight: 800;
}

.sidebar-brand-block strong {
    display: block;
    color: #2f2b27;
    font-size: 24px;
    line-height: 1;
}

.sidebar-brand-block small {
    display: block;
    margin-top: 4px;
    color: #8a7a6b;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.04em;
}

.sidebar-user-box {
    padding: 16px 18px;
    border: 1px solid rgba(209, 190, 168, 0.32);
    border-radius: 20px;
    background: linear-gradient(135deg, rgba(255, 247, 251, 0.96), rgba(255, 246, 235, 0.96));
}

.sidebar-user-box span {
    display: block;
    margin-bottom: 6px;
    color: #8a7a6b;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

.sidebar-user-box strong {
    display: block;
    color: #2f2b27;
    font-size: 18px;
    line-height: 1.3;
}

.sidebar-user-box small {
    display: block;
    margin-top: 6px;
    color: #6f685f;
    font-size: 13px;
    line-height: 1.5;
}

.sidebar-nav {
    display: grid;
    gap: 8px;
}

.sidebar-nav a,
.sidebar-logout-link {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 52px;
    padding: 0 16px;
    border-radius: 16px;
    color: #6f685f;
    font-size: 15px;
    font-weight: 700;
    text-decoration: none;
    transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease, box-shadow 0.18s ease;
}

.sidebar-nav a:hover,
.sidebar-logout-link:hover {
    background: #f9efe8;
    color: #2f2b27;
    transform: translateX(3px);
}

.sidebar-nav a.active {
    color: #ffffff;
    background: linear-gradient(135deg, #ff8fa3, #ffbe87);
    box-shadow: 0 16px 28px rgba(255, 143, 163, 0.22);
}

.sidebar-logout-link {
    margin-top: auto;
    border: 1px solid rgba(209, 190, 168, 0.32);
    background: rgba(255, 255, 255, 0.72);
}

.menu-icon svg {
    width: 20px;
    height: 20px;
    stroke: currentColor;
    fill: none;
    stroke-width: 1.9;
    stroke-linecap: round;
    stroke-linejoin: round;
}


        @media (max-width: 760px) {
            .student-shell {
                padding-top: 68px;
            }

            .dashboard {
                width: 100% !important;
                padding: 0;
            }

            .sidebar-card {
                padding: 18px 14px 14px;
                border-radius: 24px;
            }

            .sidebar-nav {
                grid-template-columns: 1fr;
            }

            .sidebar-nav a,
            .sidebar-logout-link {
                width: 100%;
            }
        }
    </style>
</head>
<body class="student-page">
    <div class="student-shell">
        <aside class="student-sidebar">
            <div class="sidebar-card">
                <div class="sidebar-brand-row">
                    <div class="sidebar-brand-block">
                        <span class="brand-icon">
                        <img src="assets/Ekran%20g%C3%B6r%C3%BCnt%C3%BCs%C3%BC%202026-04-26%20174824.png" alt="Kulüp Etkinlik Sistemi logosu">
                    </span>
                        
                    </div>
                </div>

                

                <nav class="sidebar-nav" aria-label="Yan menu">
                    <a class="<?php echo $sayfa === 'ana' ? 'active' : ''; ?>" href="panel.php">
                        <span class="menu-icon">
                            <svg viewBox="0 0 24 24">
                                <path d="M3.5 10.5L12 4l8.5 6.5"></path>
                                <path d="M5.5 9.5V20h13V9.5"></path>
                                <path d="M10 20v-5h4v5"></path>
                            </svg>
                        </span>
                        <span>Ana Sayfa</span>
                    </a>

                    <a class="<?php echo $sayfa === 'etkinlikler' ? 'active' : ''; ?>" href="panel.php?sayfa=etkinlikler">
                        <span class="menu-icon">
                            <svg viewBox="0 0 24 24">
                                <rect x="4" y="5" width="16" height="15" rx="2"></rect>
                                <path d="M8 3v4"></path>
                                <path d="M16 3v4"></path>
                                <path d="M4 10h16"></path>
                            </svg>
                        </span>
                        <span>Etkinlikler</span>
                    </a>

                    <a class="<?php echo $sayfa === 'onerilen' ? 'active' : ''; ?>" href="panel.php?sayfa=onerilen">
                        <span class="menu-icon">
                            <svg viewBox="0 0 24 24">
                                <path d="m12 4 2.4 4.9 5.4.8-3.9 3.8.9 5.5L12 16.4 7.2 19l.9-5.5-3.9-3.8 5.4-.8Z"></path>
                            </svg>
                        </span>
                        <span>Önerilenler</span>
                    </a>

                    <a class="<?php echo $sayfa === 'katildiklarim' ? 'active' : ''; ?>" href="panel.php?sayfa=katildiklarim">
                        <span class="menu-icon">
                            <svg viewBox="0 0 24 24">
                                <rect x="6" y="4" width="12" height="16" rx="2"></rect>
                                <path d="M9 4.5h6"></path>
                                <path d="M9 10h6"></path>
                                <path d="M9 14h6"></path>
                            </svg>
                        </span>
                        <span>Başvurularım</span>
                    </a>

                    <a class="<?php echo $sayfa === 'puanlarim' ? 'active' : ''; ?>" href="panel.php?sayfa=puanlarim">
                        <span class="menu-icon">
                            <svg viewBox="0 0 24 24">
                                <path d="M5 19V11"></path>
                                <path d="M12 19V6"></path>
                                <path d="M19 19v-9"></path>
                                <path d="M3 19h18"></path>
                            </svg>
                        </span>
                        <span>Puanlarım</span>
                    </a>

                    <a class="<?php echo $sayfa === 'profil' ? 'active' : ''; ?>" href="panel.php?sayfa=profil">
                        <span class="menu-icon">
                            <svg viewBox="0 0 24 24">
                                <circle cx="12" cy="8" r="3.5"></circle>
                                <path d="M5 20a7 7 0 0 1 14 0"></path>
                            </svg>
                        </span>
                        <span>Profilim</span>
                    </a>

                    <a class="<?php echo $sayfa === 'bildirimler' ? 'active' : ''; ?>" href="panel.php?sayfa=bildirimler">
                        <span class="menu-icon">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 4a4 4 0 0 1 4 4v2.5c0 .8.3 1.6.9 2.1l1.1 1.1H6l1.1-1.1c.6-.5.9-1.3.9-2.1V8a4 4 0 0 1 4-4Z"></path>
                                <path d="M10 18a2 2 0 0 0 4 0"></path>
                            </svg>
                        </span>
                        <span>Bildirimler</span>
                    </a>
                </nav>

                <a class="sidebar-logout-link" href="logout.php">
                    <span class="menu-icon">
                        <svg viewBox="0 0 24 24">
                            <path d="M14 8l4 4-4 4"></path>
                            <path d="M18 12H9"></path>
                            <path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4"></path>
                        </svg>
                    </span>
                    <span>Çıkış Yap</span>
                </a>
            </div>
        </aside>

        <main class="dashboard student-dashboard">
            <header class="student-topbar">
                <div class="student-topbar-content">
                    <div class="student-brand">
                        <div class="student-brand-icon">AK</div>
                        <div>
                            <p class="eyebrow">Kulüp Etkinlik Sistemi</p>
                            <h1>Öğrenci Paneli</h1>
                            <p class="student-subtitle">Hoş geldin, <?php echo temizle($ogrenci['ad_soyad']); ?>. Kampüsteki etkinlikleri daha keyifli bir şekilde keşfet, topluluklara katıl ve kendi yolculuğunu oluştur.</p>
                        </div>
                    </div>

                    <div class="student-top-actions">
                    </div>
                </div>
            </header>

            <section class="student-hero">
                <div class="student-hero-content">
                    <span class="hero-badge">Kampüs Keyfi</span>
                    <h2>Arkadaşlarını topla, yeni deneyimler keşfet ve kampüsün ritmine katıl.</h2>
                    <p>Bu sayfa öğrenciler için daha eğlenceli bir alan olsun diye yeniden tasarlandı. Etkinliklere ulaş, ilgi alanlarını seç, başvurularını takip et ve kampüs hayatını biraz daha renkli yaşa.</p>
                    <div class="hero-actions">
                        <a href="panel.php?sayfa=etkinlikler">Etkinlikleri Keşfet</a>
                        <a href="panel.php?sayfa=bildirimler">Bildirimlere Git</a>
                    </div>
                </div>
                <div class="student-hero-art">
                    <span></span>
                    <span></span>
                    <span></span>
                </div>
            </section>

            <section class="upcoming-strip<?php echo $yaklasanBantVurgulu ? ' is-near' : ''; ?>">
                <div class="upcoming-strip-copy">
                    <span class="upcoming-strip-badge"><?php echo temizle($yaklasanBantBasligi); ?></span>
                    <strong>
                        <?php if ($yaklasanBantEtkinligi): ?>
                            <?php echo temizle($yaklasanBantEtkinligi['baslik']); ?>
                        <?php else: ?>
                            Etkinlik takvimini kontrol et
                        <?php endif; ?>
                    </strong>
                    <p><?php echo temizle($yaklasanBantMetni); ?></p>
                </div>

                <?php if ($yaklasanBantEtkinligi): ?>
                    <a class="upcoming-strip-link" href="panel.php?sayfa=detay&id=<?php echo (int) $yaklasanBantEtkinligi['id']; ?>">Detayı Gör</a>
                <?php else: ?>
                    <a class="upcoming-strip-link" href="panel.php?sayfa=etkinlikler">Etkinlikleri Gor</a>
                <?php endif; ?>
            </section>

            <?php if ($mesaj !== ''): ?>
                <div class="success student-message"><?php echo temizle($mesaj); ?></div>
            <?php endif; ?>

            <?php if ($hata !== ''): ?>
                <div class="alert student-message"><?php echo temizle($hata); ?></div>
            <?php endif; ?>

            <?php if ($sayfa === 'ana'): ?>
                <section class="student-stats">
                    <article class="stat-card quest-card" data-rank="Kart 01">
                        <span>Toplam Katıldığım Etkinlik</span>
                        <strong><?php echo $toplamKatilim; ?></strong>
                        <p>Kampüsteki macerana eklenen etkinlik sayısı. Her katılım seni daha aktif bir öğrenci yapar.</p>
                        <small>Yeni deneyimler biriktirmeye devam et.</small>
                    </article>

                    <article class="stat-card xp-card" data-rank="Kart 02">
                        <span>Kazandığım Puan</span>
                        <strong><?php echo $ogrenciPuan; ?></strong>
                        <p>Onaylanan katılımlarından gelen puanlar burada birikir ve seviyeni yükseltir.</p>
                        <small><?php echo max(0, $sonrakiSeviyeKalan); ?> puan sonra yeni seviye.</small>
                    </article>

                    <article class="stat-card badge-card" data-rank="Kart 03">
                        <span>Rozet</span>
                        <strong><?php echo temizle($rozetAdi); ?></strong>
                        <p>Kulüp hayatındaki aktifliğinin simgesi. Daha çok katıl, yeni rozeti aç.</p>
                        <small><?php echo max(0, $rozetKalan); ?> etkinlik sonra sonraki rozet.</small>
                    </article>

                    <article class="stat-card level-card" data-rank="Kart 04">
                        <span>Seviye</span>
                        <strong><?php echo temizle($ogrenciSeviye); ?></strong>
                        <p>Paneldeki yolculuğunun şu anki seviyesi. Katıldıkça daha da yükseleceksin.</p>
                        <small>Hedefe adım adım yaklaşsın.</small>
                    </article>
                </section>

                <section class="student-showcase">
                    <article class="showcase-card showcase-primary">
                        <span class="showcase-tag">Hızlı Başlangıç</span>
                        <h3>Paneli rahat kullanman için kısa bir yol haritası.</h3>
                        <p>Burası sadece başlangıç alanın. Etkinlikleri incele, ilgi alanlarını seç, sana uygun etkinliklere başvur ve süreci Bildirimler ile Başvurularım ekranından kolayca takip et.</p>

                        <div class="showcase-buttons">
                            <a href="panel.php?sayfa=etkinlikler">Keşfe Başla</a>
                            <a href="panel.php?sayfa=profil">Profili Düzenle</a>
                        </div>

                        <div class="launch-stack">
                            <details class="launch-card" open>
                                <summary>
                                    <span class="launch-title-wrap">
                                        <span class="launch-no">01</span>
                                        <span class="launch-title-text">Keşfet</span>
                                    </span>
                                    <span class="launch-arrow">+</span>
                                </summary>
                                <div class="launch-body">
                                    Kategori ve tarih filtreleriyle etkinlikleri rahatça gez. Önce genel listeye bak, sonra tarih ve kategori ile sonucu daralt.
                                </div>
                            </details>

                            <details class="launch-card">
                                <summary>
                                    <span class="launch-title-wrap">
                                        <span class="launch-no">02</span>
                                        <span class="launch-title-text">Seç</span>
                                    </span>
                                    <span class="launch-arrow">+</span>
                                </summary>
                                <div class="launch-body">
                                    İlgine uyan etkinlikleri önerilenler alanında daha hızlı bul. Profilindeki ilgi alanları ne kadar netse öneri listesi o kadar daha iyi çalışır.
                                </div>
                            </details>

                            <details class="launch-card">
                                <summary>
                                    <span class="launch-title-wrap">
                                        <span class="launch-no">03</span>
                                        <span class="launch-title-text">Takip Et</span>
                                    </span>
                                    <span class="launch-arrow">+</span>
                                </summary>
                                <div class="launch-body">
                                    Başvurularının durumunu ve duyuruları kaçırmadan izle. Başvurularım ve Bildirimler bölümü süreci tek yerde görmen için var.
                                </div>
                            </details>
                        </div>
                    </article>

                    <article class="showcase-card">
                        <span class="showcase-tag">Nereden Başlamalı?</span>
                        <h3>Bugün için sana kısa rota.</h3>
                        <p>Paneli ilk kez kullanıyorsan nereden başlayacağını düşünmene gerek yok. Aşağıdaki üç alan seni doğru yere götürür; önce sana uygun etkinlikleri gör, sonra başvurularını takip et, en sonda da duyuruları kaçırma.</p>

                        <div class="route-list">
                            <article>
                                <strong>Önerilenler</strong>
                                <span>İlgi alanına uygun seçimler</span>
                                <small>Profilindeki seçimlere göre otomatik liste sunulur. Sana en uygun etkinlikleri tek yerde görüp daha hızlı karar verebilirsin.</small>
                            </article>

                            <article>
                                <strong>Başvurularım</strong>
                                <span>Süreci tek yerden takip et</span>
                                <small>Bekleyen ve onaylanan başvuruların burada görünür. Hangi etkinliğe başvurduğunu, durumunun ne olduğunu ve sonraki adımı kolayca takip edebilirsin.</small>
                            </article>

                            <article>
                                <strong>Bildirimler</strong>
                                <span>Duyuruları kaçırma</span>
                                <small>Profilim sekmesinin hemen yanından kolayca ulaşırsın. Yeni duyuruları, yaklaşan etkinlikleri ve paneldeki güncel gelişmeleri buradan görebilirsin.</small>
                            </article>
                        </div>
                    </article>
                </section>

            <?php endif; ?>

            <?php if ($sayfa === 'bildirimler'): ?>
                <section class="student-section">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">Bildirim Merkezi</p>
                            <h2>Senin İçin Güncel Bilgiler</h2>
                        </div>
                    </div>

                    <?php if (!empty($bildirimler)): ?>
                        <div class="notifications-grid">
                            <?php foreach ($bildirimler as $index => $bildirim): ?>
                                <article class="notification-card">
                                    <span>Bildirim <?php echo $index + 1; ?></span>
                                    <p><?php echo temizle($bildirim); ?></p>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <article class="empty-state">Şu anda görüntülenecek yeni bildirim bulunmuyor.</article>
                    <?php endif; ?>

                    <div class="notice-list" style="margin-top:18px;">
                        <?php if (!empty($duyurular)): ?>
                            <?php foreach ($duyurular as $duyuru): ?>
                                <article>
                                    <h3><?php echo temizle($duyuru['title']); ?></h3>
                                    <p><?php echo temizle($duyuru['content']); ?></p>
                                    <small><?php echo temizle(date('d.m.Y H:i', strtotime($duyuru['created_at']))); ?></small>
                                </article>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <article>Henüz paylaşılmış bir duyuru bulunmuyor.</article>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($sayfa === 'etkinlikler'): ?>
                <section class="student-section">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">Keşfet</p>
                            <h2>Tüm Etkinlikler</h2>
                        </div>
                    </div>

                    <form method="get" action="panel.php" class="filters-bar">
                        <input type="hidden" name="sayfa" value="etkinlikler">

                        <div class="field">
                            <label for="kulup">Kulüp</label>
                            <select id="kulup" name="kulup">
                                <option value="">Tum Kulüpler</option>
                                <?php foreach ($kulupSecenekleri as $kulup): ?>
                                    <option value="<?php echo temizle($kulup); ?>" <?php echo $filtreKulup === $kulup ? 'selected' : ''; ?>><?php echo temizle($kulup); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="kategori">Kategori</label>
                            <select id="kategori" name="kategori">
                                <option value="">Tum Kategoriler</option>
                                <?php foreach ($kategoriSecenekleri as $kategori): ?>
                                    <option value="<?php echo temizle($kategori); ?>" <?php echo $filtreKategori === $kategori ? 'selected' : ''; ?>><?php echo temizle($kategori); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="field">
                            <label for="tarih">Tarih</label>
                            <input type="date" id="tarih" name="tarih" value="<?php echo temizle($filtreTarih); ?>">
                        </div>

                        <div class="field">
                            <label for="yaklasan">Etkinlikler</label>
                            <select id="yaklasan" name="yaklasan">
                                <option value="">Tüm Etkinlikler</option>
                                <option value="1" <?php echo $filtreYaklasan ? 'selected' : ''; ?>>Sadece Yaklaşanlar</option>
                            </select>
                        </div>

                        <div class="field">
                            <label for="ilgi">İlgi Alanına Göre</label>
                            <select id="ilgi" name="ilgi">
                                <option value="">Tüm Sonuçlar</option>
                                <option value="1" <?php echo $filtreIlgi ? 'selected' : ''; ?>>Bana Uygun</option>
                            </select>
                        </div>

                        <div class="filters-actions">
                            <button type="submit" class="small-action">Filtrele</button>
                            <a class="secondary-button" href="panel.php?sayfa=etkinlikler">Temizle</a>
                        </div>
                    </form>

                    <?php if (empty($etkinlikler) && empty($gecmisEtkinlikler)): ?>
                        <article class="empty-state">Seçilen filtrelere uygun etkinlik bulunamadı.</article>
                    <?php else: ?>
                        <div class="events-subsection">
                            <div class="events-subsection-heading">
                                <div>
                                    <h3>Aktif ve Yaklaşan Etkinlikler</h3>
                                    <p>Başvuru yapabileceğin ve kampüste yaklaşan etkinlikleri bu bölümde görebilirsin.</p>
                                </div>
                                <span class="events-subsection-count"><?php echo count($etkinlikler); ?></span>
                            </div>

                            <?php if (empty($etkinlikler)): ?>
                                <article class="empty-state">Aktif veya yaklaşan etkinlik bulunamadı.</article>
                            <?php else: ?>
                                <div class="event-grid">
                                    <?php foreach ($etkinlikler as $etkinlik): ?>
                                        <?php
                                        $basvuruDurumu = $basvuruDurumlari[(int) $etkinlik['id']] ?? '';
                                        $durumBilgisi = katilimDurumuBilgisi($basvuruDurumu);
                                        ?>
                                        <article class="event-card">
                                            <span class="category-badge"><?php echo temizle($etkinlik['kategori']); ?></span>
                                            <h3><?php echo temizle($etkinlik['baslik']); ?></h3>
                                            <p><?php echo temizle($etkinlik['aciklama']); ?></p>
                                            <ul>
                                                <li><?php echo temizle($etkinlik['kulup_adi']); ?></li>
                                                <li><?php echo tarihYaz($etkinlik['tarih']); ?> - <?php echo saatYaz($etkinlik['saat']); ?></li>
                                                <li><?php echo temizle($etkinlik['yer']); ?></li>
                                                <li><?php echo (int) $etkinlik['katilim_sayisi']; ?> / <?php echo (int) $etkinlik['kontenjan']; ?> onaylı katılım</li>
                                            </ul>
                                            <div class="card-actions">
                                                <a class="detail-link" href="panel.php?sayfa=detay&id=<?php echo (int) $etkinlik['id']; ?>">Detay</a>
                                                <?php if ($basvuruDurumu !== ''): ?>
                                                    <span class="joined-badge <?php echo temizle($durumBilgisi['class']); ?>"><?php echo temizle($durumBilgisi['label']); ?></span>
                                                <?php else: ?>
                                                    <form method="post" action="panel.php?sayfa=etkinlikler">
                                                        <input type="hidden" name="islem" value="etkinlige_basvur">
                                                        <input type="hidden" name="etkinlik_id" value="<?php echo (int) $etkinlik['id']; ?>">
                                                        <button type="submit" class="small-action">Başvuru Yap</button>
                                                    </form>
                                                <?php endif; ?>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="events-subsection">
                            <div class="events-subsection-heading">
                                <div>
                                    <h3>Geçmiş Etkinlikler</h3>
                                    <p>Süresi bitmiş ve tamamlanmış etkinlikleri burada inceleyebilirsin.</p>
                                </div>
                                <span class="events-subsection-count"><?php echo count($gecmisEtkinlikler); ?></span>
                            </div>

                            <?php if ($filtreYaklasan): ?>
                                <article class="empty-state">Yaklaşan filtresi açık olduğu için geçmiş etkinlikler gizleniyor.</article>
                            <?php elseif (empty($gecmisEtkinlikler)): ?>
                                <article class="empty-state">Geçmiş etkinlik bulunamadı.</article>
                            <?php else: ?>
                                <div class="event-grid">
                                    <?php foreach ($gecmisEtkinlikler as $etkinlik): ?>
                                        <?php
                                        $basvuruDurumu = $basvuruDurumlari[(int) $etkinlik['id']] ?? '';
                                        $durumBilgisi = $basvuruDurumu !== '' ? katilimDurumuBilgisi($basvuruDurumu) : null;
                                        ?>
                                        <article class="event-card past">
                                            <span class="category-badge"><?php echo temizle($etkinlik['kategori']); ?></span>
                                            <h3><?php echo temizle($etkinlik['baslik']); ?></h3>
                                            <p><?php echo temizle($etkinlik['aciklama']); ?></p>
                                            <ul>
                                                <li><?php echo temizle($etkinlik['kulup_adi']); ?></li>
                                                <li><?php echo tarihYaz($etkinlik['tarih']); ?> - <?php echo saatYaz($etkinlik['saat']); ?></li>
                                                <li><?php echo temizle($etkinlik['yer']); ?></li>
                                                <li><?php echo (int) $etkinlik['katilim_sayisi']; ?> / <?php echo (int) $etkinlik['kontenjan']; ?> onaylı katılım</li>
                                            </ul>
                                            <div class="status-row">
                                                <span class="status-badge approved">Etkinlik süresi bitmiş</span>
                                                <?php if ($durumBilgisi): ?>
                                                    <span class="joined-badge <?php echo temizle($durumBilgisi['class']); ?>"><?php echo temizle($durumBilgisi['label']); ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="card-actions">
                                                <a class="detail-link" href="panel.php?sayfa=detay&id=<?php echo (int) $etkinlik['id']; ?>">Detay</a>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($sayfa === 'detay' && $detayEtkinlik): ?>
                <?php
                $detayDurumBilgisi = $detayBasvuruDurumu !== '' ? katilimDurumuBilgisi($detayBasvuruDurumu) : null;
                $uygunMu = etkinlikIlgiyeUygunMu($detayEtkinlik['baslik'], $detayEtkinlik['kategori'], $ogrenciIlgiAlanlari);
                ?>
                <section class="student-section">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">Etkinlik Detayı</p>
                            <h2><?php echo temizle($detayEtkinlik['baslik']); ?></h2>
                        </div>
                        <a href="panel.php?sayfa=etkinlikler">Etkinliklere Dön</a>
                    </div>

                    <div class="detail-layout">
                        <article class="detail-panel">
                            <?php if ($uygunMu): ?>
                                <div class="match-note">Bu etkinlik ilgi alanlarınıza uygun.</div>
                            <?php endif; ?>

                            <p><?php echo temizle($detayEtkinlik['aciklama']); ?></p>

                            <div class="detail-meta">
                                <article>
                                    <span>Kulüp</span>
                                    <strong><?php echo temizle($detayEtkinlik['kulup_adi']); ?></strong>
                                </article>
                                <article>
                                    <span>Tarih</span>
                                    <strong><?php echo tarihYaz($detayEtkinlik['tarih']); ?></strong>
                                </article>
                                <article>
                                    <span>Saat</span>
                                    <strong><?php echo saatYaz($detayEtkinlik['saat']); ?></strong>
                                </article>
                                <article>
                                    <span>Yer</span>
                                    <strong><?php echo temizle($detayEtkinlik['yer']); ?></strong>
                                </article>
                                <article>
                                    <span>Kontenjan</span>
                                    <strong><?php echo (int) $detayEtkinlik['kontenjan']; ?></strong>
                                </article>
                                <article>
                                    <span>Katılımcı Sayısı</span>
                                    <strong><?php echo (int) $detayEtkinlik['katilim_sayisi']; ?></strong>
                                </article>
                            </div>

                            <div class="inline-actions">
                                <?php if ($detayBasvuruDurumu !== '' && $detayDurumBilgisi): ?>
                                    <span class="joined-badge <?php echo temizle($detayDurumBilgisi['class']); ?>"><?php echo temizle($detayDurumBilgisi['label']); ?></span>
                                <?php endif; ?>

                                <?php if (etkinlikGecmisMi($detayEtkinlik['tarih'], $detayEtkinlik['saat']) || ($detayEtkinlik['durum'] ?? '') === 'tamamlandi'): ?>
                                    <span class="status-badge approved">Etkinlik süresi bitmiş</span>
                                <?php elseif ($detayBasvuruDurumu === '' || $detayBasvuruDurumu === 'iptal'): ?>
                                    <form method="post" action="panel.php?sayfa=detay&id=<?php echo (int) $detayEtkinlik['id']; ?>">
                                        <input type="hidden" name="islem" value="etkinlige_basvur">
                                        <input type="hidden" name="etkinlik_id" value="<?php echo (int) $detayEtkinlik['id']; ?>">
                                        <button type="submit" class="small-action">Katıl</button>
                                    </form>
                                <?php elseif (!etkinlikGecmisMi($detayEtkinlik['tarih'], $detayEtkinlik['saat'])): ?>
                                    <form method="post" action="panel.php?sayfa=detay&id=<?php echo (int) $detayEtkinlik['id']; ?>">
                                        <input type="hidden" name="islem" value="katilimdan_vazgec">
                                        <input type="hidden" name="etkinlik_id" value="<?php echo (int) $detayEtkinlik['id']; ?>">
                                        <button type="submit" class="small-action cancel">Katılmaktan Vazgeç</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </article>

                        <aside class="info-panel">
                            <h3>Etkinlik Özeti</h3>
                            <p>Bu sayfadan etkinlik hakkındaki tüm ayrıntıları inceleyebilir ve katılım durumunu yönetebilirsin.</p>
                            <div class="chip-group">
                                <span><?php echo temizle($detayEtkinlik['kategori']); ?></span>
                                <span><?php echo temizle($detayEtkinlik['kulup_adi']); ?></span>
                                <span><?php echo (int) $detayEtkinlik['katilim_sayisi']; ?> katilimci</span>
                            </div>
                        </aside>
                    </div>
                </section>
            <?php endif; ?>

            <?php if ($sayfa === 'katildiklarim'): ?>
                <section class="student-section">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">Takip</p>
                            <h2>Başvurularım</h2>
                        </div>
                    </div>

                    <div class="application-grid">
                        <article class="points-card application-pending">
                            <span>Onay Bekleyen</span>
                            <strong><?php echo $bekleyenBasvuru; ?></strong>
                            <p>Kulüp yöneticisinin kontrol etmesini bekleyen başvuruların burada görünür.</p>
                        </article>

                        <article class="points-card application-approved">
                            <span>Onaylanan</span>
                            <strong><?php echo $onaylananBasvuru; ?></strong>
                            <p>Onay alınmış ve etkinlik gününü bekleyen başvurularının toplamı.</p>
                        </article>

                        <article class="points-card application-completed">
                            <span>Tamamlanan</span>
                            <strong><?php echo $tamamlananBasvuru; ?></strong>
                            <p>Yönetici katılımı <b>katıldı</b> olarak işaretlediğinde bu alana eklenir.</p>
                        </article>
                    </div>

                    <?php if (count($katildigimEtkinlikler) === 0): ?>
                        <article class="application-note">Henüz bir etkinliğe başvuru yapmadın. Etkinlikler sayfasından ilk başvurunu gönderebilirsin.</article>
                    <?php else: ?>
                        <article class="application-note">Etkinliğin tarih ve saati geçtiğinde takip durumu otomatik olarak <strong>Etkinlik süresi bitmiş</strong> olur. Yönetici katılımı <strong>katıldı</strong> olarak işaretlerse puan süreci de tamamlanır.</article>
                    <?php endif; ?>

                    <?php if (count($katildigimEtkinlikler) === 0): ?>
                        <article class="empty-state application-results">Henüz bir etkinliğe başvuru yapmadınız. Etkinlikler sayfasından ilk başvurunu gönderebilirsin.</article>
                    <?php else: ?>
                        <div class="event-grid application-results">
                            <?php foreach ($katildigimEtkinlikler as $etkinlik): ?>
                                <?php
                                $durumBilgisi = katilimDurumuBilgisi($etkinlik['katilim_durumu']);
                                $takipBilgisi = etkinlikTakipDurumu($etkinlik);
                                ?>
                                <article class="event-card joined">
                                    <span class="category-badge"><?php echo temizle($etkinlik['kategori']); ?></span>
                                    <h3><?php echo temizle($etkinlik['baslik']); ?></h3>
                                    <p><?php echo temizle($etkinlik['aciklama']); ?></p>
                                    <ul>
                                        <li><?php echo temizle($etkinlik['kulup_adi']); ?></li>
                                        <li><?php echo tarihYaz($etkinlik['tarih']); ?> - <?php echo saatYaz($etkinlik['saat']); ?></li>
                                        <li><?php echo temizle($etkinlik['yer']); ?></li>
                                        <li>Katılım Durumu: <?php echo temizle($durumBilgisi['label']); ?></li>
                                        <li>Etkinlik Takibi: <?php echo temizle($takipBilgisi['label']); ?></li>
                                        <li>
                                            <?php if (in_array($etkinlik['katilim_durumu'], ['onaylandi', 'katildi'], true)): ?>
                                                Kazanılan puan: <?php echo (int) $etkinlik['puan']; ?>
                                            <?php else: ?>
                                                Puan, yönetici onayından sonra görünecek.
                                            <?php endif; ?>
                                        </li>
                                    </ul>
                                    <div class="status-row">
                                        <span class="joined-badge <?php echo temizle($durumBilgisi['class']); ?>"><?php echo temizle($durumBilgisi['label']); ?></span>
                                        <span class="status-badge <?php echo temizle($takipBilgisi['class']); ?>"><?php echo temizle($takipBilgisi['label']); ?></span>
                                    </div>
                                    <div class="card-actions">
                                        <a class="detail-link" href="panel.php?sayfa=detay&id=<?php echo (int) $etkinlik['id']; ?>">Detay</a>
                                        <?php if (!etkinlikGecmisMi($etkinlik['tarih'], $etkinlik['saat']) && $etkinlik['katilim_durumu'] !== 'iptal'): ?>
                                            <form method="post" action="panel.php?sayfa=katildiklarim">
                                                <input type="hidden" name="islem" value="katilimdan_vazgec">
                                                <input type="hidden" name="etkinlik_id" value="<?php echo (int) $etkinlik['id']; ?>">
                                                <button type="submit" class="small-action cancel">Vazgeç</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($sayfa === 'onerilen'): ?>
                <section class="student-section">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">Sana Özel</p>
                            <h2>İlgi Alanına Uygun Etkinlikler</h2>
                        </div>
                    </div>

                    <?php if (!empty($ogrenciIlgiAlanlari)): ?>
                        <div class="chip-group" style="margin-bottom:18px;">
                            <?php foreach ($ogrenciIlgiAlanlari as $ilgi): ?>
                                <span><?php echo temizle($ilgi); ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($onerilenEtkinlikler)): ?>
                        <article class="empty-state">İlgi alanına göre öneri bulunamadı. Profilinden ilgi alanlarını güncelleyebilirsin.</article>
                    <?php else: ?>
                        <div class="event-grid">
                            <?php foreach ($onerilenEtkinlikler as $etkinlik): ?>
                                <?php
                                $basvuruDurumu = $basvuruDurumlari[(int) $etkinlik['id']] ?? '';
                                $durumBilgisi = katilimDurumuBilgisi($basvuruDurumu);
                                ?>
                                <article class="event-card">
                                    <span class="category-badge"><?php echo temizle($etkinlik['kategori']); ?></span>
                                    <h3><?php echo temizle($etkinlik['baslik']); ?></h3>
                                    <p><?php echo temizle($etkinlik['aciklama']); ?></p>
                                    <ul>
                                        <li><?php echo temizle($etkinlik['kulup_adi']); ?></li>
                                        <li><?php echo tarihYaz($etkinlik['tarih']); ?> - <?php echo saatYaz($etkinlik['saat']); ?></li>
                                        <li><?php echo temizle($etkinlik['yer']); ?></li>
                                    </ul>
                                    <div class="card-actions">
                                        <a class="detail-link" href="panel.php?sayfa=detay&id=<?php echo (int) $etkinlik['id']; ?>">Detay</a>
                                        <?php if ($basvuruDurumu !== ''): ?>
                                            <span class="joined-badge <?php echo temizle($durumBilgisi['class']); ?>"><?php echo temizle($durumBilgisi['label']); ?></span>
                                        <?php else: ?>
                                            <form method="post" action="panel.php?sayfa=onerilen">
                                                <input type="hidden" name="islem" value="etkinlige_basvur">
                                                <input type="hidden" name="etkinlik_id" value="<?php echo (int) $etkinlik['id']; ?>">
                                                <button type="submit" class="small-action">Başvuru Yap</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($sayfa === 'puanlarim'): ?>
                <section class="student-section">
                    <div class="section-heading">
                        <div>
                            <p class="eyebrow">Puan ve Rozet</p>
                            <h2>Başarı Durumun</h2>
                        </div>
                    </div>

                    <div class="points-grid">
                        <article class="points-card points-total">
                            <span>Toplam Puan</span>
                            <strong><?php echo $ogrenciPuan; ?></strong>
                            <p>Onaylanan veya tamamlanan etkinliklerden kazanılan toplam puan.</p>
                        </article>

                        <article class="points-card points-badge">
                            <span>Kazanılan Rozet</span>
                            <strong><?php echo temizle($rozetAdi); ?></strong>
                            <p>Katılım sayısına göre otomatik hesaplanan mevcut rozetin.</p>
                        </article>

                        <article class="points-card points-joined">
                            <span>Katılım Sayısı</span>
                            <strong><?php echo $toplamKatilim; ?></strong>
                            <p>Başarıyla tamamladığın veya onaylanan etkinliklerin sayısı.</p>
                        </article>

                        <article class="points-card points-next">
                            <span>Sonraki Rozet</span>
                            <strong><?php echo max(0, $rozetKalan); ?></strong>
                            <p>Bir sonraki rozet için gereken etkinlik sayısı.</p>
                        </article>
                    </div>

                    <article class="progress-card colorful" style="margin-top:22px;">
                        <h3>Rozet ve Seviye İlerlemesi</h3>
                        <p>Şu anki rozetin <strong><?php echo temizle($rozetAdi); ?></strong>. Bir sonraki rozete <?php echo max(0, $rozetKalan); ?> etkinlik kaldı.</p>
                        <div class="progress-track colorful">
                            <div class="progress-bar colorful" style="width: <?php echo $seviyeIlerleme; ?>%;"></div>
                        </div>
                        <p>Puan seviyen <strong><?php echo temizle($ogrenciSeviye); ?></strong>. Bir sonraki puan seviyesine <?php echo max(0, $sonrakiSeviyeKalan); ?> puan uzaklıktasın.</p>
                    </article>
                </section>
            <?php endif; ?>

            <?php if ($sayfa === 'profil'): ?>
                <section class="profile-layout">
                    <article class="card">
                        <h2>Profil Bilgileri</h2>
                        <dl>
                            <div>
                                <dt>Ad Soyad</dt>
                                <dd><?php echo temizle($ogrenci['ad_soyad']); ?></dd>
                            </div>
                            <div>
                                <dt>Öğrenci No</dt>
                                <dd><?php echo temizle($ogrenci['ogrenci_no']); ?></dd>
                            </div>
                            <div>
                                <dt>E-posta</dt>
                                <dd><?php echo temizle($ogrenci['email']); ?></dd>
                            </div>
                            <div>
                                <dt>Bolum</dt>
                                <dd><?php echo temizle($ogrenci['bolum']); ?></dd>
                            </div>
                            <div>
                                <dt>Sınıf</dt>
                                <dd><?php echo temizle($ogrenci['sinif']); ?></dd>
                            </div>
                            <div>
                                <dt>İlgi Alanları</dt>
                                <dd>
                                    <?php if (!empty($ogrenciIlgiAlanlari)): ?>
                                        <div class="chip-group compact">
                                            <?php foreach ($ogrenciIlgiAlanlari as $ilgi): ?>
                                                <span><?php echo temizle($ilgi); ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        Henüz seçilmedi
                                    <?php endif; ?>
                                </dd>
                            </div>
                        </dl>
                    </article>

                    <article class="card">
                        <h2>Profili Güncelle</h2>
                        <form method="post" action="panel.php?sayfa=profil" class="profile-form">
                            <div class="field">
                                <label for="profil_ad_soyad">Ad Soyad</label>
                                <input type="text" id="profil_ad_soyad" name="ad_soyad" value="<?php echo temizle($ogrenci['ad_soyad']); ?>">
                            </div>
                            <div class="field">
                                <label for="profil_ilgi_alanlari">İlgi Alanları</label>
                                <select id="profil_ilgi_alanlari" name="ilgi_alanlari[]" multiple>
                                    <?php foreach ($ilgiAlaniSecenekleri as $ilgiSecenegi): ?>
                                        <option value="<?php echo temizle($ilgiSecenegi); ?>" <?php echo in_array(ilgiAlaniAnahtari($ilgiSecenegi), $ogrenciIlgiAlaniAnahtarlari, true) ? 'selected' : ''; ?>>
                                            <?php echo temizle($ilgiSecenegi); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="field-note">Yönetici tarafında eklenen etkinlik kategorilerinden bir veya birden fazla seçim yapabilirsin. Çoklu seçim için Ctrl veya Cmd tuşunu kullan.</p>
                            </div>
                            <div class="profile-actions">
                                <button type="submit" name="islem" value="profil_guncelle" class="small-action">Profili Güncelle</button>
                            </div>
                        </form>
                    </article>

                    <article class="card">
                        <h2>Şifre Değiştir</h2>
                        <form method="post" action="panel.php?sayfa=profil" class="password-form">
                            <div class="field">
                                <label for="mevcut_sifre">Mevcut Şifre</label>
                                <input type="password" id="mevcut_sifre" name="mevcut_sifre">
                            </div>
                            <div class="field">
                                <label for="yeni_sifre">Yeni Şifre</label>
                                <input type="password" id="yeni_sifre" name="yeni_sifre">
                            </div>
                            <div class="field">
                                <label for="yeni_sifre_tekrar">Yeni Şifre Tekrar</label>
                                <input type="password" id="yeni_sifre_tekrar" name="yeni_sifre_tekrar">
                            </div>
                            <div class="profile-actions">
                                <button type="submit" name="islem" value="sifre_guncelle" class="small-action">Şifreyi Güncelle</button>
                            </div>
                        </form>
                    </article>
                </section>
            <?php endif; ?>

            <footer class="student-footer">
                <p>Bugün katılacağın etkinlik, yarının fırsatı olabilir.</p>
                
            </footer>
        </main>
    </div>
</body>
</html>
