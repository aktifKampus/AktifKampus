<?php
$host = 'sql212.infinityfree.com';
$dbname = 'if0_41735815_aktif_kampus';
$username = 'if0_41735815';
$password = 'aktifkampus1234';
$charset = 'utf8mb4';

try {
    $dsn = "mysql:host=$host;dbname=$dbname;charset=$charset";

    $db = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    die('Veritabani baglanti hatasi: ' . $e->getMessage());
}
