<?php
session_start();
require_once 'koneksi.php';

// Wajib login terlebih dahulu
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php?status=auth");
    exit();
}

$userId   = (int) $_SESSION['user_id'];
$username = $_SESSION['username'] ?? 'Pengguna';

function setFlash(string $type, string $text): void
{
    $_SESSION['flash'] = ['type' => $type, 'text' => $text];
}

// Proses Create, Update (Perpanjang / Kembalikan), dan Delete via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token  = $_POST['csrf_token'] ?? '';
    $action = $_POST['action'] ?? '';

    if (!hash_equals(csrfToken(), $token)) {
        setFlash('error', 'Sesi formulir tidak valid. Silakan muat ulang halaman.');
        header("Location: peminjaman.php");
        exit();
    }

    if ($action === 'tambah') {
        $namaBarang    = trim($_POST['nama_barang'] ?? '');
        $quantity      = (int) ($_POST['quantity'] ?? 0);
        $tanggalPinjam = $_POST['tanggal_pinjam'] ?? '';
        $tglPinjamObj  = DateTime::createFromFormat('!Y-m-d', $tanggalPinjam);

        if ($namaBarang === '' || strlen($namaBarang) > 120) {
            setFlash('error', 'Nama barang wajib diisi (maksimal 120 karakter).');
        } elseif ($quantity < 1 || $quantity > 9999) {
            setFlash('error', 'Quantity harus bernilai minimal 1 set.');
        } elseif (!$tglPinjamObj || $tglPinjamObj->format('Y-m-d') !== $tanggalPinjam) {
            setFlash('error', 'Format tanggal peminjaman tidak valid.');
        } else {
            // Hitung batas pengembalian otomatis (+5 hari)
            $tglKembaliObj  = clone $tglPinjamObj;
            $tglKembaliObj->modify('+5 days');
            $tanggalKembali = $tglKembaliObj->format('Y-m-d');
            $statusAwal     = 'Dipinjam';

            $stmt = $koneksi->prepare(
                "INSERT INTO peminjaman (user_id, nama_barang, quantity, tanggal_pinjam, tanggal_kembali, status, is_perpanjang)
                 VALUES (?, ?, ?, ?, ?, ?, 0)"
            );
            $stmt->bind_param("isisss", $userId, $namaBarang, $quantity, $tanggalPinjam, $tanggalKembali, $statusAwal);

            if ($stmt->execute()) {
                setFlash('success', "Peminjaman \"{$namaBarang}\" berhasil dicatat. Batas kembali: " . formatTanggalIndo($tanggalKembali) . ".");
            } else {
                setFlash('error', 'Gagal menyimpan data peminjaman. Silakan coba lagi.');
            }
            $stmt->close();
        }
    } elseif ($action === 'perpanjang') {
        $id = (int) ($_POST['id'] ?? 0);

        // Hanya bisa diperpanjang 1 kali selama status masih 'Dipinjam'
        $stmt = $koneksi->prepare(
            "UPDATE peminjaman
             SET tanggal_kembali = DATE_ADD(tanggal_kembali, INTERVAL 2 DAY),
                 is_perpanjang = 1
             WHERE id = ? AND user_id = ? AND status = 'Dipinjam' AND is_perpanjang = 0"
        );
        $stmt->bind_param("ii", $id, $userId);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            setFlash('success', 'Masa pinjam berhasil diperpanjang +2 hari dari batas sebelumnya.');
        } else {
            setFlash('warning', 'Perpanjangan tidak dapat dilakukan (sudah diperpanjang 1x atau sudah dikembalikan).');
        }
        $stmt->close();
    } elseif ($action === 'kembalikan') {
        $id = (int) ($_POST['id'] ?? 0);

        $stmt = $koneksi->prepare(
            "UPDATE peminjaman
             SET status = 'Dikembalikan'
             WHERE id = ? AND user_id = ? AND status = 'Dipinjam'"
        );
        $stmt->bind_param("ii", $id, $userId);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            setFlash('success', 'Board game berhasil ditandai Dikembalikan.');
        } else {
            setFlash('warning', 'Status peminjaman tidak berubah.');
        }
        $stmt->close();
    } elseif ($action === 'hapus') {
        $id = (int) ($_POST['id'] ?? 0);

        // Data berstatus 'Dipinjam' tidak dapat dihapus
        $stmt = $koneksi->prepare(
            "DELETE FROM peminjaman
             WHERE id = ? AND user_id = ? AND status = 'Dikembalikan'"
        );
        $stmt->bind_param("ii", $id, $userId);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            setFlash('success', 'Riwayat peminjaman berhasil dihapus.');
        } else {
            setFlash('error', 'Data yang masih berstatus Dipinjam tidak dapat dihapus.');
        }
        $stmt->close();
    }

    header("Location: peminjaman.php");
    exit();
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Ambil daftar peminjaman
$stmt = $koneksi->prepare(
    "SELECT id, nama_barang, quantity, tanggal_pinjam, tanggal_kembali, status, is_perpanjang
     FROM peminjaman
     WHERE user_id = ?
     ORDER BY id DESC"
);

if (!$stmt) {
    die("Error SQL: " . $koneksi->error);
}
$stmt->bind_param("i", $userId);
$stmt->execute();
$hasil = $stmt->get_result();

$daftar            = [];
$totalDipinjam     = 0;
$totalDikembalikan = 0;

while ($row = $hasil->fetch_assoc()) {
    $daftar[] = $row;
    if ($row['status'] === 'Dipinjam') {
        $totalDipinjam++;
    } else {
        $totalDikembalikan++;
    }
}
$stmt->close();

$totalSemua = count($daftar);
$hariIni    = date('Y-m-d');
$todayObj   = DateTime::createFromFormat('!Y-m-d', $hariIni);
$inisial    = strtoupper(substr($username, 0, 1));

$quickGames = [
    'Catan',
    'Splendor',
    'Uno Flip',
    'Codenames',
    'Werewolf',
    'Exploding Kittens',
    'Azul',
    'Coup',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pinjaman — RakMain</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,700;12..96,800&family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="app-body">
    <header class="topbar">
        <div class="container topbar-inner">
            <div class="topbar-brand">
                <a href="peminjaman.php" class="logo-btn" title="Kembali ke beranda RakMain" aria-label="RakMain — kembali ke beranda">
                    Rak<span class="logo-chip">Main</span>
                </a>
                <span class="brand-tag">Peminjaman Board Game &amp; Kartu</span>
            </div>

            <div class="topbar-user">
                <div class="user-pill">
                    <span class="avatar-dot"><?= e($inisial); ?></span>
                    <span class="user-name">Halo, <strong><?= e($username); ?></strong></span>
                </div>
                <a href="logout.php" class="btn btn-outline-sm">Keluar</a>
            </div>
        </div>
    </header>

    <main class="container main-content">
        <section class="page-hero">
            <div class="hero-copy">
                <span class="stamp-tag">Lembar Catat Pinjaman</span>
                <h1>Catatan Pinjaman Saya</h1>
                <p>Batas kembali otomatis <strong>5 hari</strong> dari tanggal pinjam. Kurang puas main? Bisa diperpanjang <strong>1&times; (+2 hari)</strong>.</p>
            </div>

            <div class="stats-grid">
                <div class="stat-card">
                    <span class="stat-label">Total Catatan</span>
                    <strong class="stat-value"><?= $totalSemua; ?></strong>
                </div>
                <div class="stat-card stat-yellow">
                    <span class="stat-label">Sedang Dipinjam</span>
                    <strong class="stat-value"><?= $totalDipinjam; ?></strong>
                </div>
                <div class="stat-card stat-sage">
                    <span class="stat-label">Dikembalikan</span>
                    <strong class="stat-value"><?= $totalDikembalikan; ?></strong>
                </div>
            </div>
        </section>

        <?php if ($flash): ?>
            <div class="alert alert-<?= e($flash['type']); ?>" role="status">
                <?= e($flash['text']); ?>
            </div>
        <?php endif; ?>

        <!-- Panel Tambah Peminjaman -->
        <section class="panel form-panel">
            <div class="panel-head">
                <h2>Catat Pinjaman Baru</h2>
                <span class="sticky-note" id="preview-kembali">Batas kembali: —</span>
            </div>

            <form method="post" action="peminjaman.php" class="create-grid">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                <input type="hidden" name="action" value="tambah">

                <div class="field">
                    <label for="nama_barang">Nama Barang / Judul Game</label>
                    <input
                        type="text"
                        id="nama_barang"
                        name="nama_barang"
                        list="saran-barang"
                        maxlength="120"
                        placeholder="Contoh: Catan, Splendor, Uno Flip..."
                        required
                    >
                    <datalist id="saran-barang">
                        <!-- Party & Cepat -->
                        <option value="Kartu Uno">
                        <option value="Uno Flip">
                        <option value="Uno Stacko">
                        <option value="Monopoly Deal">
                        <option value="Exploding Kittens">
                        <option value="Codenames">
                        <option value="Dobble (Spot It!)">
                        <option value="Halli Galli">
                        <option value="Taco Cat Goat Cheese Pizza">
                        <option value="Telestrations">
                        <option value="Wavelength">
                        <option value="Sushi Go!">
                        <!-- Bluffing & Deduksi -->
                        <option value="Werewolf">
                        <option value="One Night Ultimate Werewolf">
                        <option value="Coup">
                        <option value="The Resistance: Avalon">
                        <option value="Saboteur">
                        <option value="Love Letter">
                        <option value="Cluedo">
                        <!-- Strategi & Kooperatif -->
                        <option value="Splendor">
                        <option value="Catan">
                        <option value="Ticket to Ride">
                        <option value="Azul">
                        <option value="Carcassonne">
                        <option value="Santorini">
                        <option value="Patchwork">
                        <option value="Rummikub">
                        <option value="Dixit">
                        <option value="Pandemic">
                        <option value="Forbidden Island">
                        <!-- Klasik -->
                        <option value="Catur">
                        <option value="Monopoli">
                        <option value="Scrabble">
                        <option value="Jenga">
                        <option value="Ludo">
                        <option value="Ular Tangga">
                        <option value="Kartu Remi">
                        <option value="Othello">
                        <option value="Puzzle 1000 pcs">
                    </datalist>
                </div>

                <div class="field">
                    <label for="quantity">Quantity (set)</label>
                    <input
                        type="number"
                        id="quantity"
                        name="quantity"
                        min="1"
                        max="9999"
                        value="1"
                        required
                    >
                </div>

                <div class="field">
                    <label for="tanggal_pinjam">Tanggal Peminjaman</label>
                    <input
                        type="date"
                        id="tanggal_pinjam"
                        name="tanggal_pinjam"
                        value="<?= e($hariIni); ?>"
                        required
                    >
                </div>

                <button type="submit" class="btn btn-primary btn-submit">+ Pinjam Game</button>
            </form>

            <div class="quick-pick">
                <span class="quick-label">Pilih cepat:</span>
                <?php foreach ($quickGames as $game): ?>
                    <button type="button" class="quick-chip" data-game="<?= e($game); ?>"><?= e($game); ?></button>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Panel Tabel Peminjaman -->
        <section class="panel table-panel">
            <div class="panel-head table-head">
                <div class="head-left">
                    <h2>Riwayat Peminjaman</h2>
                    <span class="record-count" id="visible-count"><?= $totalSemua; ?> data</span>
                </div>

                <?php if ($totalSemua > 0): ?>
                    <div class="table-tools">
                        <div class="filter-tabs" role="tablist" aria-label="Filter status peminjaman">
                            <button type="button" class="filter-tab is-active" data-filter="all">Semua</button>
                            <button type="button" class="filter-tab" data-filter="Dipinjam">Dipinjam</button>
                            <button type="button" class="filter-tab" data-filter="Dikembalikan">Dikembalikan</button>
                        </div>
                        <input
                            type="search"
                            id="cari-barang"
                            class="search-input"
                            placeholder="Cari judul game..."
                            aria-label="Cari judul board game"
                        >
                    </div>
                <?php endif; ?>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Nama Barang</th>
                            <th>Quantity</th>
                            <th>Tanggal Peminjaman</th>
                            <th>Batas Pengembalian</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="tabel-body">
                        <?php if (empty($daftar)): ?>
                            <tr data-empty-db="true">
                                <td colspan="7" class="empty-cell">
                                    <strong>Rak catatan masih kosong</strong>
                                    <span>Ketik nama game atau klik salah satu tombol pilih cepat di atas untuk mulai mencatat.</span>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php $no = 1; ?>
                            <?php foreach ($daftar as $row): ?>
                                <?php
                                $dueNoteClass = '';
                                $dueNoteText  = '';
                                if ($row['status'] === 'Dipinjam') {
                                    $dueObj = DateTime::createFromFormat('!Y-m-d', $row['tanggal_kembali']);
                                    if ($dueObj && $todayObj) {
                                        $selisih = (int) $todayObj->diff($dueObj)->format('%r%a');
                                        if ($selisih < 0) {
                                            $dueNoteClass = 'due-late';
                                            $dueNoteText  = 'Telat ' . abs($selisih) . ' hari';
                                        } elseif ($selisih === 0) {
                                            $dueNoteClass = 'due-today';
                                            $dueNoteText  = 'Batas hari ini';
                                        } elseif ($selisih === 1) {
                                            $dueNoteClass = 'due-soon';
                                            $dueNoteText  = 'Besok batasnya';
                                        } else {
                                            $dueNoteClass = 'due-ok';
                                            $dueNoteText  = 'Sisa ' . $selisih . ' hari';
                                        }
                                    }
                                }
                                ?>
                                <tr
                                    class="data-row"
                                    data-status="<?= e($row['status']); ?>"
                                    data-name="<?= e(strtolower($row['nama_barang'])); ?>"
                                >
                                    <td class="col-no"><?= $no++; ?></td>
                                    <td class="col-item">
                                        <strong><?= e($row['nama_barang']); ?></strong>
                                    </td>
                                    <td class="col-qty">
                                        <span class="qty-pill"><?= (int) $row['quantity']; ?> set</span>
                                    </td>
                                    <td class="col-date"><?= e(formatTanggalIndo($row['tanggal_pinjam'])); ?></td>
                                    <td class="col-date">
                                        <span class="due-date"><?= e(formatTanggalIndo($row['tanggal_kembali'])); ?></span>
                                        <div class="due-tags">
                                            <?php if ($dueNoteText !== ''): ?>
                                                <small class="due-chip <?= e($dueNoteClass); ?>"><?= e($dueNoteText); ?></small>
                                            <?php endif; ?>
                                            <?php if ((int) $row['is_perpanjang'] === 1): ?>
                                                <small class="ext-note">+2 hari dipakai</small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($row['status'] === 'Dipinjam'): ?>
                                            <span class="badge badge-borrowed">Dipinjam</span>
                                        <?php else: ?>
                                            <span class="badge badge-returned">Dikembalikan</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="action-group">
                                            <?php if ($row['status'] === 'Dipinjam'): ?>
                                                <?php if ((int) $row['is_perpanjang'] === 0): ?>
                                                    <form method="post" action="peminjaman.php" class="inline-form">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                                        <input type="hidden" name="action" value="perpanjang">
                                                        <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                                        <button type="submit" class="btn-act btn-extend" title="Tambah +2 hari dari batas pengembalian">Perpanjang</button>
                                                    </form>
                                                <?php else: ?>
                                                    <button type="button" class="btn-act btn-extend is-used" disabled title="Perpanjangan hanya berlaku 1 kali">Sudah +2h</button>
                                                <?php endif; ?>

                                                <form method="post" action="peminjaman.php" class="inline-form">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                                    <input type="hidden" name="action" value="kembalikan">
                                                    <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                                    <button type="submit" class="btn-act btn-return">Kembalikan</button>
                                                </form>
                                            <?php else: ?>
                                                <form method="post" action="peminjaman.php" class="inline-form" onsubmit="return confirm('Yakin ingin menghapus riwayat peminjaman ini?');">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()); ?>">
                                                    <input type="hidden" name="action" value="hapus">
                                                    <input type="hidden" name="id" value="<?= (int) $row['id']; ?>">
                                                    <button type="submit" class="btn-act btn-delete">Hapus</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <tr id="filter-empty-row" hidden>
                                <td colspan="7" class="empty-cell">
                                    <strong>Tidak ada game yang cocok</strong>
                                    <span>Coba ganti kata kunci pencarian atau pindah tab status di atas.</span>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <footer class="footer container">
        <span><strong>RakMain</strong> &middot; Praktikum Pemrograman Web</span>
    </footer>

    <script>
        // Pratinjau tanggal batas kembali (+5 hari)
        const tglInput = document.getElementById('tanggal_pinjam');
        const previewEl = document.getElementById('preview-kembali');
        const bulanIndo = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

        function updatePreview() {
            if (!tglInput.value) {
                previewEl.textContent = 'Batas kembali: —';
                return;
            }
            const dt = new Date(tglInput.value + 'T00:00:00');
            dt.setDate(dt.getDate() + 5);
            const teks = `${dt.getDate()} ${bulanIndo[dt.getMonth()]} ${dt.getFullYear()}`;
            previewEl.textContent = `Otomatis +5 hari → ${teks}`;
        }

        tglInput.addEventListener('change', updatePreview);
        updatePreview();

        // Tombol pilih cepat board game
        const namaInput = document.getElementById('nama_barang');
        document.querySelectorAll('.quick-chip').forEach((chip) => {
            chip.addEventListener('click', () => {
                namaInput.value = chip.dataset.game;
                namaInput.focus();
                namaInput.classList.remove('pulse-fill');
                void namaInput.offsetWidth;
                namaInput.classList.add('pulse-fill');
            });
        });

        // Filter status & pencarian instan
        const rows = Array.from(document.querySelectorAll('tr.data-row'));
        const filterTabs = document.querySelectorAll('.filter-tab');
        const searchInput = document.getElementById('cari-barang');
        const countEl = document.getElementById('visible-count');
        const filterEmptyRow = document.getElementById('filter-empty-row');
        let activeFilter = 'all';

        function applyFilters() {
            if (!rows.length) return;
            const keyword = (searchInput ? searchInput.value : '').trim().toLowerCase();
            let visible = 0;

            rows.forEach((row) => {
                const matchStatus = activeFilter === 'all' || row.dataset.status === activeFilter;
                const matchText = keyword === '' || row.dataset.name.includes(keyword);
                const show = matchStatus && matchText;
                row.hidden = !show;
                if (show) {
                    visible++;
                    row.querySelector('.col-no').textContent = visible;
                }
            });

            if (countEl) {
                countEl.textContent = `${visible} data`;
            }
            if (filterEmptyRow) {
                filterEmptyRow.hidden = visible !== 0;
            }
        }

        filterTabs.forEach((tab) => {
            tab.addEventListener('click', () => {
                filterTabs.forEach((t) => t.classList.remove('is-active'));
                tab.classList.add('is-active');
                activeFilter = tab.dataset.filter;
                applyFilters();
            });
        });

        if (searchInput) {
            searchInput.addEventListener('input', applyFilters);
        }
    </script>
</body>
</html>