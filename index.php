<?php
require_once __DIR__ . '/koneksi.php';

$pageTitle = 'Dashboard';
$pageSubtitle = 'Ringkasan data perpustakaan, sirkulasi, dan status denda';
$activeMenu = 'dashboard';

// 1. Statistik Ringkas (COUNT, SUM, WHERE)
$statBuku = $conn->query("
    SELECT COUNT(*) AS total_judul, COALESCE(SUM(stok), 0) AS total_stok
    FROM buku
")->fetch_assoc();

$statAnggota = $conn->query("SELECT COUNT(*) AS total_anggota FROM anggota")->fetch_assoc();

$statDipinjam = $conn->query("
    SELECT COUNT(*) AS sedang_dipinjam,
           SUM(CASE WHEN p.jatuh_tempo < CURDATE() THEN 1 ELSE 0 END) AS terlambat
    FROM detail_peminjaman dp
    JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
    LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
    WHERE pg.id_pengembalian IS NULL
")->fetch_assoc();

$statDenda = $conn->query("
    SELECT COUNT(*) AS kasus_belum,
           COALESCE(SUM(jumlah_denda), 0) AS total_belum
    FROM denda
    WHERE status_bayar = 'Belum'
")->fetch_assoc();

$statDendaAll = $conn->query("
    SELECT COUNT(*) AS total_kembali,
           SUM(CASE WHEN d.id_denda IS NULL THEN 1 ELSE 0 END) AS tepat_waktu,
           SUM(CASE WHEN d.id_denda IS NOT NULL THEN 1 ELSE 0 END) AS kena_denda,
           COALESCE(SUM(CASE WHEN d.status_bayar = 'Lunas' THEN d.jumlah_denda ELSE 0 END), 0) AS total_lunas
    FROM pengembalian pg
    LEFT JOIN denda d ON d.id_pengembalian = pg.id_pengembalian
")->fetch_assoc();

// 2. Peminjaman yang masih berlangsung (JOIN + LEFT JOIN + WHERE + ORDER BY)
$peminjamanAktif = $conn->query("
    SELECT p.id_peminjaman, p.tanggal_pinjam, p.jatuh_tempo,
           a.nama AS nama_anggota, a.no_hp,
           b.judul, dp.id_detail,
           DATEDIFF(CURDATE(), p.jatuh_tempo) AS selisih_hari
    FROM detail_peminjaman dp
    JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
    JOIN anggota a ON a.id_anggota = p.id_anggota
    JOIN buku b ON b.id_buku = dp.id_buku
    LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
    WHERE pg.id_pengembalian IS NULL
    ORDER BY p.jatuh_tempo ASC, p.id_peminjaman DESC
    LIMIT 6
")->fetch_all(MYSQLI_ASSOC);

// 3. Rekap buku per kategori (LEFT JOIN + GROUP BY + COUNT + SUM + ORDER BY)
$rekapKategori = $conn->query("
    SELECT k.nama_kategori,
           COUNT(b.id_buku) AS jumlah_judul,
           COALESCE(SUM(b.stok), 0) AS total_stok
    FROM kategori k
    LEFT JOIN buku b ON b.id_kategori = k.id_kategori
    GROUP BY k.id_kategori, k.nama_kategori
    ORDER BY total_stok DESC, jumlah_judul DESC, k.nama_kategori ASC
")->fetch_all(MYSQLI_ASSOC);

// 4. Buku paling sering dipinjam (JOIN + GROUP BY + COUNT + ORDER BY)
$bukuPopuler = $conn->query("
    SELECT b.judul, b.penulis, k.nama_kategori, COUNT(dp.id_detail) AS total_dipinjam
    FROM detail_peminjaman dp
    JOIN buku b ON b.id_buku = dp.id_buku
    JOIN kategori k ON k.id_kategori = b.id_kategori
    GROUP BY b.id_buku, b.judul, b.penulis, k.nama_kategori
    ORDER BY total_dipinjam DESC, b.judul ASC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

// Hitung metrik visual ringkas
$totalStok = (int) $statBuku['total_stok'];
$sedangDipinjam = (int) $statDipinjam['sedang_dipinjam'];
$terlambatCount = (int) ($statDipinjam['terlambat'] ?? 0);
$totalKembali = (int) ($statDendaAll['total_kembali'] ?? 0);
$tepatWaktu = (int) ($statDendaAll['tepat_waktu'] ?? 0);
$kenaDenda = (int) ($statDendaAll['kena_denda'] ?? 0);
$persenTepatWaktu = $totalKembali > 0 ? (int) round(($tepatWaktu / $totalKembali) * 100) : 100;

$totalSirkulasi = $totalStok + $sedangDipinjam;
$persenTersedia = $totalSirkulasi > 0 ? (int) round(($totalStok / $totalSirkulasi) * 100) : 100;

$maxStokKat = 1;
foreach ($rekapKategori as $kat) {
    if ((int) $kat['total_stok'] > $maxStokKat) {
        $maxStokKat = (int) $kat['total_stok'];
    }
}

require_once __DIR__ . '/header.php';
?>

<!-- Hero Briefing Banner -->
<div class="hero-briefing mb-4">
  <div class="hero-eyebrow mb-1">
    <i class="bi bi-stars me-1"></i>Ringkasan Perpustakaan &middot; Hari Ini
  </div>
  <h2 class="h4 fw-bold mb-3">
    <?= $totalStok ?> total stok tersedia. <?= $sedangDipinjam ?> buku sedang dipinjam<?= $terlambatCount > 0 ? ", {$terlambatCount} melewati jatuh tempo." : '.' ?>
  </h2>
  <div class="row g-2">
    <div class="col-md-4">
      <a href="buku.php" class="hero-pill-card">
        <span class="hero-pill-icon"><i class="bi bi-book"></i></span>
        <div class="min-w-0 flex-grow-1">
          <div class="fw-semibold small text-truncate">Koleksi: <?= (int) $statBuku['total_judul'] ?> Judul Buku</div>
          <div class="opacity-75 text-truncate" style="font-size: 0.76rem;">Total stok: <?= $totalStok ?> eksemplar</div>
        </div>
        <i class="bi bi-chevron-right opacity-75"></i>
      </a>
    </div>
    <div class="col-md-4">
      <a href="anggota.php" class="hero-pill-card">
        <span class="hero-pill-icon"><i class="bi bi-people"></i></span>
        <div class="min-w-0 flex-grow-1">
          <div class="fw-semibold small text-truncate"><?= (int) $statAnggota['total_anggota'] ?> Anggota Terdaftar</div>
          <div class="opacity-75 text-truncate" style="font-size: 0.76rem;">Aktif di perpustakaan</div>
        </div>
        <i class="bi bi-chevron-right opacity-75"></i>
      </a>
    </div>
    <div class="col-md-4">
      <a href="denda.php" class="hero-pill-card">
        <span class="hero-pill-icon"><i class="bi bi-cash-coin"></i></span>
        <div class="min-w-0 flex-grow-1">
          <div class="fw-semibold small text-truncate">Denda Belum Lunas: <?= formatRupiah((int) $statDenda['total_belum']) ?></div>
          <div class="opacity-75 text-truncate" style="font-size: 0.76rem;"><?= (int) $statDenda['kasus_belum'] ?> tagihan aktif</div>
        </div>
        <i class="bi bi-chevron-right opacity-75"></i>
      </a>
    </div>
  </div>
</div>

<!-- Bento Grid Utama -->
<div class="row g-4">
  <!-- Kolom Kiri (Utama) -->
  <div class="col-lg-8 d-flex flex-column gap-4">
    <!-- Peminjaman Sedang Berlangsung -->
    <div class="card">
      <div class="card-header bg-white d-flex justify-content-between align-items-center py-3 px-4">
        <div>
          <div class="d-flex align-items-center gap-2">
            <h2 class="h6 fw-bold mb-0">Peminjaman Sedang Berlangsung</h2>
            <span class="badge rounded-pill badge-soft-indigo"><?= $sedangDipinjam ?></span>
          </div>
          <small class="text-muted">Daftar buku yang belum dikembalikan, diurutkan dari jatuh tempo terdekat</small>
        </div>
        <a href="pengembalian.php" class="text-decoration-none fw-semibold small" style="color: #0284c7;">
          Proses semua <i class="bi bi-chevron-right"></i>
        </a>
      </div>

      <div>
        <?php if (!$peminjamanAktif): ?>
          <div class="p-4 text-center text-muted">Tidak ada peminjaman yang sedang berlangsung.</div>
        <?php else: ?>
          <?php foreach ($peminjamanAktif as $row): ?>
            <?php $terlambat = (int) $row['selisih_hari']; ?>
            <div class="bento-row d-flex flex-wrap align-items-center justify-content-between gap-3">
              <div class="d-flex align-items-center gap-3 min-w-0">
                <span class="bento-avatar">
                  <i class="bi bi-journal-bookmark-fill"></i>
                </span>
                <div class="min-w-0">
                  <div class="fw-semibold text-truncate"><?= esc($row['judul']) ?></div>
                  <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
                    <span><?= esc($row['nama_anggota']) ?> &middot; <?= esc($row['no_hp'] ?? '-') ?></span>
                    <?php if ($terlambat > 0): ?>
                      <span class="badge rounded-pill badge-soft-danger">&bull; Terlambat <?= $terlambat ?> hari</span>
                    <?php else: ?>
                      <span class="badge rounded-pill badge-soft-success">&bull; Dipinjam</span>
                    <?php endif; ?>
                  </div>
                </div>
              </div>

              <div class="d-flex align-items-center gap-2 ms-auto">
                <span class="small text-muted me-1 d-none d-sm-inline">
                  Tempo <?= formatTanggal($row['jatuh_tempo']) ?>
                </span>
                <a href="peminjaman.php?detail=<?= (int) $row['id_peminjaman'] ?>" class="btn btn-sm btn-outline-secondary rounded-pill px-3">
                  Detail
                </a>
                <a href="pengembalian.php" class="btn btn-sm btn-primary rounded-pill px-3">
                  Kembalikan
                </a>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Analitik Bawah: Distribusi Kategori + Ketepatan Pengembalian -->
    <div class="card">
      <div class="card-body p-4">
        <div class="row g-4 align-items-center">
          <!-- Bar Chart Kategori -->
          <div class="col-md-7 border-end-md">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <div>
                <div class="text-muted small">Distribusi Koleksi per Kategori</div>
                <div class="d-flex align-items-baseline gap-2">
                  <span class="fs-4 fw-bold"><?= $totalStok ?></span>
                  <span class="small text-muted">stok</span>
                  <span class="badge rounded-pill badge-soft-indigo"><?= count($rekapKategori) ?> kategori</span>
                </div>
              </div>
              <a href="buku.php" class="text-decoration-none small fw-semibold" style="color: #0284c7;">Kelola</a>
            </div>

            <div class="cat-bars-wrap">
              <?php foreach (array_slice($rekapKategori, 0, 8) as $idx => $kat): ?>
                <?php
                  $stokKat = (int) $kat['total_stok'];
                  $heightPct = max(16, (int) round(($stokKat / $maxStokKat) * 100));
                ?>
                <div class="cat-bar-col <?= $idx === 0 ? 'is-top' : '' ?>" title="<?= esc($kat['nama_kategori']) ?>: <?= (int) $kat['jumlah_judul'] ?> judul, <?= $stokKat ?> stok">
                  <small class="fw-semibold" style="font-size: 0.68rem; color: #0284c7;"><?= $stokKat ?></small>
                  <div class="cat-bar-track">
                    <div class="cat-bar-fill" style="height: <?= $heightPct ?>%;"></div>
                  </div>
                  <div class="cat-bar-label"><?= esc(substr($kat['nama_kategori'], 0, 6)) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>

          <!-- Donut Ring Ketepatan Pengembalian -->
          <div class="col-md-5">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <div class="text-muted small">Ketepatan Pengembalian</div>
              <span class="small text-muted">Riwayat</span>
            </div>
            <div class="d-flex align-items-center gap-3">
              <div class="donut-ring" style="background: conic-gradient(#0284c7 0% <?= $persenTepatWaktu ?>%, #bae6fd <?= $persenTepatWaktu ?>% 100%);">
                <div class="donut-ring-inner">
                  <span class="fw-bold fs-6"><?= $persenTepatWaktu ?>%</span>
                  <small class="text-muted" style="font-size: 0.66rem;">tepat waktu</small>
                </div>
              </div>
              <div class="flex-grow-1 small">
                <div class="d-flex justify-content-between mb-2">
                  <span><span class="legend-dot me-1" style="background: #0284c7;"></span> Tepat waktu</span>
                  <strong><?= $tepatWaktu ?></strong>
                </div>
                <div class="d-flex justify-content-between mb-2">
                  <span><span class="legend-dot me-1" style="background: #f97316;"></span> Terkena denda</span>
                  <strong><?= $kenaDenda ?></strong>
                </div>
                <div class="d-flex justify-content-between">
                  <span><span class="legend-dot me-1" style="background: #ef4444;"></span> Terlambat aktif</span>
                  <strong><?= $terlambatCount ?></strong>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Kolom Kanan -->
  <div class="col-lg-4 d-flex flex-column gap-4">
    <!-- Buku Terpopuler -->
    <div class="card">
      <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center">
        <div>
          <h2 class="h6 fw-bold mb-0">Buku Terpopuler</h2>
          <small class="text-muted">Berdasarkan frekuensi peminjaman</small>
        </div>
        <a href="laporan.php" class="text-decoration-none small fw-semibold" style="color: #0284c7;">Laporan</a>
      </div>
      <div>
        <?php if (!$bukuPopuler): ?>
          <div class="p-4 text-center text-muted">Belum ada transaksi peminjaman.</div>
        <?php else: ?>
          <?php foreach ($bukuPopuler as $idx => $b): ?>
            <div class="bento-row d-flex align-items-center justify-content-between gap-2">
              <div class="d-flex align-items-center gap-2 min-w-0">
                <span class="badge rounded-pill badge-soft-indigo" style="min-width: 30px;">#<?= $idx + 1 ?></span>
                <div class="min-w-0">
                  <div class="fw-semibold small text-truncate"><?= esc($b['judul']) ?></div>
                  <div class="text-muted text-truncate" style="font-size: 0.76rem;">
                    <?= esc($b['penulis']) ?> &middot; <?= esc($b['nama_kategori']) ?>
                  </div>
                </div>
              </div>
              <span class="badge rounded-pill bg-primary"><?= (int) $b['total_dipinjam'] ?>x</span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Ringkasan Stok & Denda -->
    <div class="card flex-grow-1">
      <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0">Ringkasan Stok &amp; Denda</h2>
        <span class="small text-muted">Live DB</span>
      </div>
      <div class="card-body p-4 d-flex flex-column justify-content-between gap-4">
        <div class="d-flex align-items-center gap-3">
          <div class="donut-ring" style="background: conic-gradient(#0284c7 0% <?= $persenTersedia ?>%, #f97316 <?= $persenTersedia ?>% 100%);">
            <div class="donut-ring-inner">
              <span class="fw-bold fs-6"><?= $persenTersedia ?>%</span>
              <small class="text-muted" style="font-size: 0.66rem;">tersedia</small>
            </div>
          </div>
          <div class="flex-grow-1 small">
            <div class="text-muted mb-2">Total sirkulasi: <strong><?= $totalSirkulasi ?> eks.</strong></div>
            <div class="d-flex justify-content-between mb-1">
              <span><span class="legend-dot me-1" style="background: #0284c7;"></span> Di rak</span>
              <strong><?= $totalStok ?></strong>
            </div>
            <div class="d-flex justify-content-between">
              <span><span class="legend-dot me-1" style="background: #f97316;"></span> Dipinjam</span>
              <strong><?= $sedangDipinjam ?></strong>
            </div>
          </div>
        </div>

        <div class="pt-3 border-top">
          <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="small text-muted">Denda Lunas</span>
            <span class="badge rounded-pill badge-soft-success"><?= formatRupiah((int) ($statDendaAll['total_lunas'] ?? 0)) ?></span>
          </div>
          <div class="d-flex justify-content-between align-items-center mb-3">
            <span class="small text-muted">Denda Belum Lunas</span>
            <span class="badge rounded-pill badge-soft-danger"><?= formatRupiah((int) $statDenda['total_belum']) ?></span>
          </div>
          <a href="laporan.php" class="btn btn-outline-primary btn-sm w-100 rounded-pill">
            Lihat Laporan Lengkap <i class="bi bi-arrow-right ms-1"></i>
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>