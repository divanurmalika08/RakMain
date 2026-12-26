<?php
session_start();
require_once 'koneksi.php';

if (isset($_SESSION['user_id'])) {
    header("Location: peminjaman.php");
    exit();
}

$error    = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token      = $_POST['csrf_token'] ?? '';
    $username   = trim($_POST['username'] ?? '');
    $password   = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi_password'] ?? '';

    if (!hash_equals(csrfToken(), $token)) {
        $error = "Sesi formulir tidak valid. Silakan muat ulang halaman.";
    } elseif ($username === '' || $password === '' || $konfirmasi === '') {
        $error = "Semua kolom wajib diisi.";
    } elseif (strlen($username) < 3 || strlen($username) > 50) {
        $error = "Username harus terdiri dari 3 sampai 50 karakter.";
    } elseif (!preg_match('/^[a-zA-Z0-9._\s-]+$/', $username)) {
        $error = "Username hanya boleh berisi huruf, angka, spasi, titik, garis bawah, atau strip.";
    } elseif ($password !== $konfirmasi) {
        $error = "Konfirmasi password tidak cocok dengan password.";
    } else {
        $cek = $koneksi->prepare("SELECT id FROM users WHERE username = ?");
        $cek->bind_param("s", $username);
        $cek->execute();
        $cek->store_result();

        if ($cek->num_rows > 0) {
            $error = "Username sudah terdaftar. Silakan pilih username lain.";
            $cek->close();
        } else {
            $cek->close();
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $koneksi->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
            $stmt->bind_param("ss", $username, $passwordHash);

            if ($stmt->execute()) {
                $stmt->close();
                header("Location: login.php?status=registered");
                exit();
            } else {
                $error = "Registrasi gagal disimpan. Silakan coba kembali.";
                $stmt->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun — RakMain</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700;12..96,800&family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="auth-body">
    <main class="auth-shell">
        <section class="auth-card">
            <aside class="auth-brand-panel">
                <div class="brand-top">
                    <a href="index.php" class="logo-btn logo-btn--light" title="Kembali ke beranda RakMain" aria-label="RakMain — kembali ke beranda">
                        Rak<span class="logo-chip">Main</span>
                    </a>
                    <span class="ticket-no">NO. RAK 01</span>
                </div>

                <div class="brand-copy">
                    <span class="stamp-tag">Rak Board Game &amp; Kartu</span>
                    <h1>Pinjam satu kotak, bawa pulang banyak serunya.</h1>
                    <p>Bikin akun dulu sebelum mencatat board game dan kartu yang keluar dari rak — lengkap dengan batas kembali otomatis.</p>
                </div>

                <div class="shelf-preview" aria-hidden="true">
                    <span class="mini-box tilt-a">Catan</span>
                    <span class="mini-box tilt-b">Splendor</span>
                    <span class="mini-box tilt-c">Uno Flip</span>
                    <span class="mini-box tilt-d">Coup</span>
                    <span class="mini-box tilt-e">Dixit</span>
                </div>

                <div class="brand-meta">
                    <span>Less screen, more table😆</span>
                </div>
            </aside>

            <div class="auth-form-panel">
                <div class="form-heading">
                    <h2>Buat kartu akun baru</h2>
                    <p>Daftarkan dirimu sekali untuk mulai mencatat board game yang kamu pinjam di RakMain.</p>
                </div>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-error" role="alert"><?= e($error); ?></div>
                <?php endif; ?>

                <form method="post" action="register.php" class="stack-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">

                    <div class="field">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            value="<?= e($username); ?>"
                            placeholder="Contoh: nama depan"
                            autocomplete="username"
                            required
                            autofocus
                        >
                    </div>

                    <div class="field">
                        <label for="password">Password</label>
                        <div class="password-wrap">
                            <input
                                type="password"
                                id="password"
                                name="password"
                                placeholder="Masukkan password"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="toggle-pw" onclick="togglePassword('password', this)">Lihat</button>
                        </div>
                    </div>

                    <div class="field">
                        <label for="konfirmasi_password">Konfirmasi Password</label>
                        <div class="password-wrap">
                            <input
                                type="password"
                                id="konfirmasi_password"
                                name="konfirmasi_password"
                                placeholder="Ulangi password"
                                autocomplete="new-password"
                                required
                            >
                            <button type="button" class="toggle-pw" onclick="togglePassword('konfirmasi_password', this)">Lihat</button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Daftar Akun</button>
                </form>

                <p class="auth-switch">
                    Sudah memiliki akun? <a href="login.php">Login</a>
                </p>
            </div>
        </section>
    </main>

    <script>
        function togglePassword(inputId, btn) {
            const input = document.getElementById(inputId);
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? 'Tutup' : 'Lihat';
        }
    </script>
</body>
</html>