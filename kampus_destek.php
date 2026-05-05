<?php

function kampusMetinTemizle($deger)
{
    $deger = trim((string) $deger);
    $duzenlenmis = preg_replace('/\s+/u', ' ', $deger);

    return $duzenlenmis === null ? $deger : $duzenlenmis;
}

function kampusMetinAnahtari($deger)
{
    return mb_strtolower(kampusMetinTemizle($deger), 'UTF-8');
}

function kampusSimdi(?DateTimeImmutable $simdi = null)
{
    return $simdi ?? new DateTimeImmutable('now', new DateTimeZone('Europe/Istanbul'));
}

function kampusKolonVarMi(PDO $db, $tablo, $kolon)
{
    $tablo = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $tablo);
    $kolon = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $kolon);

    if ($tablo === '' || $kolon === '') {
        return false;
    }

    try {
        $sorgu = $db->prepare("SHOW COLUMNS FROM `{$tablo}` LIKE :kolon");
        $sorgu->execute([
            'kolon' => $kolon,
        ]);

        return (bool) $sorgu->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        return false;
    }
}

function kampusTablolariHazirla(PDO $db)
{
    if (!kampusKolonVarMi($db, 'ogrenciler', 'ilgi_alanlari')) {
        $db->exec(
            "ALTER TABLE ogrenciler
             ADD COLUMN ilgi_alanlari VARCHAR(255) NULL AFTER sinif"
        );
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
}

function etkinlikKategorileriniGetir(PDO $db, $durum = null)
{
    $sql = 'SELECT DISTINCT kategori FROM etkinlikler WHERE kategori <> ""';
    $parametreler = [];

    if ($durum !== null && $durum !== '') {
        $sql .= ' AND durum = :durum';
        $parametreler['durum'] = $durum;
    }

    $sql .= ' ORDER BY kategori ASC';

    $sorgu = $db->prepare($sql);
    $sorgu->execute($parametreler);

    $kategoriler = [];

    foreach ($sorgu->fetchAll(PDO::FETCH_COLUMN) as $kategori) {
        $kategori = kampusMetinTemizle($kategori);
        $anahtar = kampusMetinAnahtari($kategori);

        if ($anahtar === '' || isset($kategoriler[$anahtar])) {
            continue;
        }

        $kategoriler[$anahtar] = $kategori;
    }

    return array_values($kategoriler);
}

function kampusGecmisEtkinlikleriTamamla(PDO $db, ?DateTimeImmutable $simdi = null)
{
    $simdi = kampusSimdi($simdi);

    try {
        $sorgu = $db->prepare(
            "UPDATE etkinlikler
             SET durum = 'tamamlandi'
             WHERE durum <> 'tamamlandi'
               AND TIMESTAMP(tarih, saat) <= :simdi"
        );

        $sorgu->execute([
            'simdi' => $simdi->format('Y-m-d H:i:s'),
        ]);

        return $sorgu->rowCount();
    } catch (Throwable $e) {
        return 0;
    }
}

function kampusGecmisEtkinlikleriTamamlaMysqli(mysqli $conn, ?DateTimeImmutable $simdi = null)
{
    $simdi = kampusSimdi($simdi);
    $zaman = $simdi->format('Y-m-d H:i:s');

    $sorgu = $conn->prepare(
        "UPDATE etkinlikler
         SET durum = 'tamamlandi'
         WHERE durum <> 'tamamlandi'
           AND TIMESTAMP(tarih, saat) <= ?"
    );

    if (!$sorgu) {
        return 0;
    }

    $sorgu->bind_param('s', $zaman);

    if (!$sorgu->execute()) {
        $sorgu->close();
        return 0;
    }

    $etkilenenSatir = max(0, (int) $sorgu->affected_rows);
    $sorgu->close();

    return $etkilenenSatir;
}
