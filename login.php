<?php
session_start();
require_once 'koneksi.php';

if (isset($_SESSION['user_id'])) {
    header("Location: peminjaman.php");
    exit();
}

$error    = '';
$info     = '';
$infoType = 'success';
$username = '';

$statusGet = $_GET['status'] ?? '';
if ($statusGet === 'registered') {
    $info     = "Akun berhasil didaftarkan. Silakan login menggunakan akun barumu.";
    $infoType = 'success';
} elseif ($statusGet === 'logout') {
    $info     = "Kamu berhasil keluar. Sampai jumpa di sesi main berikutnya!";
    $infoType = 'info';
} elseif ($statusGet === 'auth') {
    $info     = "Silakan login terlebih dahulu untuk membuka halaman peminjaman.";
    $infoType = 'warning';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token    = $_POST['csrf_token'] ?? '';
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!hash_equals(csrfToken(), $token)) {
        $error = "Sesi formulir tidak valid. Silakan muat ulang halaman.";
    } elseif ($username === '' || $password === '') {
        $error = "Username dan password wajib diisi.";
    } else {
        $stmt = $koneksi->prepare("SELECT id, username, password FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $hasil = $stmt->get_result();
        $user  = $hasil->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id']  = (int) $user['id'];
            $_SESSION['username'] = $user['username'];

            header("Location: peminjaman.php");
            exit();
        } else {
            $error = "Peringatan: Username atau password salah. Silakan coba lagi.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — RakMain</title>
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
                    <span class="ticket-no">PASS #02</span>
                </div>

                <div class="brand-copy">
                    <span class="stamp-tag">Selamat Datang Kembali</span>
                    <h1>Cek isi rak, catat siapa yang bawa mainan.</h1>
                    <p>Masuk untuk mencatat peminjaman baru, perpanjang waktu main +2 hari, dan bereskan riwayat pengembalian.</p>
                </div>

                <div class="shelf-preview" aria-hidden="true">
                    <span class="mini-box tilt-b">Werewolf</span>
                    <span class="mini-box tilt-c">Codenames</span>
                    <span class="mini-box tilt-a">Azul</span>
                    <span class="mini-box tilt-e">Jenga</span>
                    <span class="mini-box tilt-d">Sushi Go!</span>
                </div>

                <div class="brand-meta">
                    <span>Less screen, more table😆</span>
                </div>
            </aside>

            <div class="auth-form-panel">
                <div class="form-heading">
                    <h2>Masuk ke RakMain</h2>
                    <p>Gunakan username dan password yang sudah kamu daftarkan sebelumnya.</p>
                </div>

                <?php if ($info !== '' && $error === ''): ?>
                    <div class="alert alert-<?= e($infoType); ?>" role="status"><?= e($info); ?></div>
                <?php endif; ?>

                <?php if ($error !== ''): ?>
                    <div class="alert alert-error" role="alert"><?= e($error); ?></div>
                <?php endif; ?>

                <form method="post" action="login.php" class="stack-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">

                    <div class="field">
                        <label for="username">Username</label>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            value="<?= e($username); ?>"
                            placeholder="Masukkan username"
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
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="toggle-pw" onclick="togglePassword('password', this)">Lihat</button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">Masuk</button>
                </form>

                <p class="auth-switch">
                    Belum punya akun? <a href="register.php">Registrasi</a>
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