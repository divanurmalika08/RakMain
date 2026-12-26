<?php // koneksi.php: koneksi ke database MySQL memakai MySQLi
mysqli_report(MYSQLI_REPORT_OFF);

$host     = "localhost";              
$username = "root";                   
$password = "";                       
$database = "peminjaman_inventaris";

$koneksi = new mysqli($host, $username, $password, $database);

// Kalau koneksi gagal, hentikan program dan tampilkan pesan
if ($koneksi->connect_error) {
    die("Koneksi database gagal: " . $koneksi->connect_error);
}

$koneksi->set_charset("utf8mb4");

// Zona waktu supaya tanggal "hari ini" sesuai WIB
date_default_timezone_set("Asia/Jakarta");

// Sesi dipakai untuk menyimpan status login
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Menampilkan teks di HTML
function e($teks) {
    return htmlspecialchars((string) $teks, ENT_QUOTES, "UTF-8");
}

// Membuat token keamanan formulir (CSRF) untuk login, register, & CRUD
function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_token'];
}

// Mengubah format tanggal YYYY-MM-DD ke format Indonesia (mis. 26 Des 2026)
function formatTanggalIndo($tanggal) {
    $bulan = [
        1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
        'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'
    ];
    $dt = DateTime::createFromFormat('!Y-m-d', $tanggal);
    if (!$dt) {
        return $tanggal;
    }
    return $dt->format('j') . ' ' . $bulan[(int) $dt->format('n')] . ' ' . $dt->format('Y');
}