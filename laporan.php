<?php
require_once __DIR__ . '/koneksi.php';

$dari = trim($_GET['dari'] ?? '');
$sampai = trim($_GET['sampai'] ?? '');

$dateWhere = [];
$dateParams = [];
$dateTypes = '';
if ($dari !== '') {
    $dateWhere[] = 'p.tanggal_pinjam >= ?';
    $dateParams[] = $dari;
    $dateTypes .= 's';
}
if ($sampai !== '') {
    $dateWhere[] = 'p.tanggal_pinjam <= ?';
    $dateParams[] = $sampai;
    $dateTypes .= 's';
}
$dateSqlCondition = $dateWhere ? (' AND ' . implode(' AND ', $dateWhere)) : '';

// 1. Statistik Agregat Koleksi Buku (COUNT, SUM, AVG, MIN, MAX)
$agregatBuku = $conn->query("
    SELECT COUNT(*) AS jumlah_judul,
           COALESCE(SUM(stok), 0) AS total_stok,
           COALESCE(AVG(stok), 0) AS rata_stok,
           MIN(stok) AS min_stok,
           MAX(stok) AS max_stok,
           MIN(tahun_terbit) AS tahun_tertua,
           MAX(tahun_terbit) AS tahun_terbaru
    FROM buku
")->fetch_assoc();

// 2. Statistik Agregat Sirkulasi & Denda dalam periode (COUNT, SUM, AVG, MIN, MAX)
$sqlSirkulasi = "
    SELECT COUNT(DISTINCT p.id_peminjaman) AS total_transaksi,
           COUNT(dp.id_detail) AS total_eksemplar_pinjam,
           COUNT(pg.id_pengembalian) AS total_dikembalikan,
           COALESCE(SUM(d.jumlah_denda), 0) AS total_denda,
           COALESCE(AVG(d.jumlah_denda), 0) AS rata_denda,
           COALESCE(MIN(d.jumlah_denda), 0) AS min_denda,
           COALESCE(MAX(d.jumlah_denda), 0) AS max_denda
    FROM peminjaman p
    LEFT JOIN detail_peminjaman dp ON dp.id_peminjaman = p.id_peminjaman
    LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
    LEFT JOIN denda d ON d.id_pengembalian = pg.id_pengembalian
    WHERE 1=1 {$dateSqlCondition}
";
$stmtSirkulasi = $conn->prepare($sqlSirkulasi);
if ($dateParams) {
    $stmtSirkulasi->bind_param($dateTypes, ...$dateParams);
}
$stmtSirkulasi->execute();
$agregatSirkulasi = $stmtSirkulasi->get_result()->fetch_assoc();

// 3. Rekapitulasi Buku per Kategori (JOIN + GROUP BY + COUNT + SUM + AVG + ORDER BY)
$rekapKategori = $conn->query("
    SELECT k.nama_kategori,
           COUNT(b.id_buku) AS jumlah_judul,
           COALESCE(SUM(b.stok), 0) AS total_stok,
           COALESCE(ROUND(AVG(b.stok), 1), 0) AS rata_stok,
           COUNT(dp.id_detail) AS total_dipinjam
    FROM kategori k
    LEFT JOIN buku b ON b.id_kategori = k.id_kategori
    LEFT JOIN detail_peminjaman dp ON dp.id_buku = b.id_buku
    GROUP BY k.id_kategori, k.nama_kategori
    ORDER BY total_dipinjam DESC, jumlah_judul DESC, k.nama_kategori ASC
")->fetch_all(MYSQLI_ASSOC);

// 4. Buku Paling Sering Dipinjam dalam periode (JOIN + GROUP BY + COUNT + ORDER BY)
$sqlPopuler = "
    SELECT b.judul, b.penulis, k.nama_kategori, b.stok,
           COUNT(dp.id_detail) AS frekuensi_pinjam
    FROM detail_peminjaman dp
    JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
    JOIN buku b ON b.id_buku = dp.id_buku
    JOIN kategori k ON k.id_kategori = b.id_kategori
    WHERE 1=1 {$dateSqlCondition}
    GROUP BY b.id_buku, b.judul, b.penulis, k.nama_kategori, b.stok
    ORDER BY frekuensi_pinjam DESC, b.judul ASC
    LIMIT 10
";
$stmtPopuler = $conn->prepare($sqlPopuler);
if ($dateParams) {
    $stmtPopuler->bind_param($dateTypes, ...$dateParams);
}
$stmtPopuler->execute();
$bukuPopuler = $stmtPopuler->get_result()->fetch_all(MYSQLI_ASSOC);

// 5. Rekapitulasi Aktivitas & Denda per Anggota (LEFT JOIN + GROUP BY + COUNT + SUM + ORDER BY)
$sqlAnggota = "
    SELECT a.nama, a.alamat, a.no_hp,
           COUNT(DISTINCT p.id_peminjaman) AS jumlah_transaksi,
           COUNT(dp.id_detail) AS jumlah_buku_dipinjam,
           COALESCE(SUM(d.jumlah_denda), 0) AS total_denda,
           COALESCE(SUM(CASE WHEN d.status_bayar = 'Belum' THEN d.jumlah_denda ELSE 0 END), 0) AS denda_belum_lunas
    FROM anggota a
    LEFT JOIN peminjaman p ON p.id_anggota = a.id_anggota {$dateSqlCondition}
    LEFT JOIN detail_peminjaman dp ON dp.id_peminjaman = p.id_peminjaman
    LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
    LEFT JOIN denda d ON d.id_pengembalian = pg.id_pengembalian
    GROUP BY a.id_anggota, a.nama, a.alamat, a.no_hp
    ORDER BY jumlah_buku_dipinjam DESC, total_denda DESC, a.nama ASC
";
$stmtAnggota = $conn->prepare($sqlAnggota);
if ($dateParams) {
    $stmtAnggota->bind_param($dateTypes, ...$dateParams);
}
$stmtAnggota->execute();
$rekapAnggota = $stmtAnggota->get_result()->fetch_all(MYSQLI_ASSOC);

// 6. Peminjaman yang Masih Berlangsung (WHERE pg.id_pengembalian IS NULL)
$sedangDipinjam = $conn->query("
    SELECT p.id_peminjaman, p.tanggal_pinjam, p.jatuh_tempo,
           a.nama AS nama_anggota, b.judul,
           GREATEST(0, DATEDIFF(CURDATE(), p.jatuh_tempo)) AS hari_terlambat
    FROM detail_peminjaman dp
    JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
    JOIN anggota a ON a.id_anggota = p.id_anggota
    JOIN buku b ON b.id_buku = dp.id_buku
    LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
    WHERE pg.id_pengembalian IS NULL
    ORDER BY p.jatuh_tempo ASC
")->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Laporan & Rekapitulasi';
$pageSubtitle = 'Analisis data perpustakaan dengan fungsi agregat SQL, JOIN, dan GROUP BY';
$activeMenu = 'laporan';
require_once __DIR__ . '/header.php';
?>

<!-- Filter Periode & Tombol Cetak -->
<div class="card mb-4 no-print">
  <div class="card-body">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small fw-semibold mb-1">Dari Tanggal Pinjam</label>
        <input type="date" name="dari" class="form-control" value="<?= esc($dari) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label small fw-semibold mb-1">Sampai Tanggal Pinjam</label>
        <input type="date" name="sampai" class="form-control" value="<?= esc($sampai) ?>">
      </div>
      <div class="col-md-auto d-flex gap-2">
        <button type="submit" class="btn btn-primary">Terapkan Periode</button>
        <?php if ($dari !== '' || $sampai !== ''): ?>
          <a href="laporan.php" class="btn btn-outline-secondary">Reset</a>
        <?php endif; ?>
      </div>
      <div class="col-md ms-auto text-md-end">
        <button type="button" onclick="window.print()" class="btn btn-outline-dark">
          <i class="bi bi-printer me-1"></i>Cetak Laporan
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Header Print -->
<div class="d-none d-print-block mb-4 border-bottom pb-2">
  <h2 class="h4 fw-bold mb-1">Laporan Rekapitulasi Sistem Informasi Perpustakaan</h2>
  <div class="small text-muted">
    Periode: <?= $dari ? formatTanggal($dari) : 'Awal' ?> s/d <?= $sampai ? formatTanggal($sampai) : 'Sekarang' ?>
    &middot; Dicetak pada <?= formatTanggal(date('Y-m-d')) ?>
  </div>
</div>

<!-- Ringkasan Fungsi Agregat (COUNT, SUM, AVG, MIN, MAX) -->
<div class="row g-3 mb-4">
  <div class="col-md-6">
    <div class="card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h6 fw-bold mb-0">Ringkasan Agregat Koleksi Buku</h2>
      </div>
      <div class="card-body">
        <div class="row g-3 text-center">
          <div class="col-4">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">COUNT Judul</div>
              <div class="fs-5 fw-bold text-primary"><?= (int) $agregatBuku['jumlah_judul'] ?></div>
            </div>
          </div>
          <div class="col-4">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">SUM Total Stok</div>
              <div class="fs-5 fw-bold text-success"><?= (int) $agregatBuku['total_stok'] ?></div>
            </div>
          </div>
          <div class="col-4">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">AVG Stok/Judul</div>
              <div class="fs-5 fw-bold"><?= number_format((float) $agregatBuku['rata_stok'], 1, ',', '.') ?></div>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">MIN / MAX Stok</div>
              <div class="fw-bold"><?= (int) $agregatBuku['min_stok'] ?> / <?= (int) $agregatBuku['max_stok'] ?> eks.</div>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">Tahun Terbit (MIN - MAX)</div>
              <div class="fw-bold"><?= esc((string) ($agregatBuku['tahun_tertua'] ?? '-')) ?> &ndash; <?= esc((string) ($agregatBuku['tahun_terbaru'] ?? '-')) ?></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="col-md-6">
    <div class="card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h6 fw-bold mb-0">Ringkasan Agregat Sirkulasi &amp; Denda</h2>
      </div>
      <div class="card-body">
        <div class="row g-3 text-center">
          <div class="col-4">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">Transaksi</div>
              <div class="fs-5 fw-bold text-primary"><?= (int) $agregatSirkulasi['total_transaksi'] ?></div>
            </div>
          </div>
          <div class="col-4">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">Buku Dipinjam</div>
              <div class="fs-5 fw-bold"><?= (int) $agregatSirkulasi['total_eksemplar_pinjam'] ?></div>
            </div>
          </div>
          <div class="col-4">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">Dikembalikan</div>
              <div class="fs-5 fw-bold text-success"><?= (int) $agregatSirkulasi['total_dikembalikan'] ?></div>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">SUM / AVG Denda</div>
              <div class="fw-bold text-danger">
                <?= formatRupiah((int) $agregatSirkulasi['total_denda']) ?>
                <span class="text-muted fw-normal small">/ <?= formatRupiah((int) round((float) $agregatSirkulasi['rata_denda'])) ?></span>
              </div>
            </div>
          </div>
          <div class="col-6">
            <div class="p-2 bg-light rounded">
              <div class="small text-muted">MIN / MAX Denda</div>
              <div class="fw-bold">
                <?= formatRupiah((int) $agregatSirkulasi['min_denda']) ?> &ndash; <?= formatRupiah((int) $agregatSirkulasi['max_denda']) ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-4">
  <!-- Rekapitulasi Kategori -->
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h6 fw-bold mb-0">Rekapitulasi Koleksi per Kategori</h2>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead>
            <tr>
              <th>Kategori</th>
              <th class="text-center">Judul</th>
              <th class="text-center">Total Stok</th>
              <th class="text-center">Rata Stok</th>
              <th class="text-center">Total Dipinjam</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rekapKategori as $row): ?>
              <tr>
                <td class="fw-semibold"><?= esc($row['nama_kategori']) ?></td>
                <td class="text-center"><?= (int) $row['jumlah_judul'] ?></td>
                <td class="text-center"><?= (int) $row['total_stok'] ?></td>
                <td class="text-center"><?= esc((string) $row['rata_stok']) ?></td>
                <td class="text-center"><span class="badge text-bg-primary"><?= (int) $row['total_dipinjam'] ?>x</span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Buku Paling Sering Dipinjam -->
  <div class="col-lg-6">
    <div class="card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h6 fw-bold mb-0">Buku Paling Sering Dipinjam</h2>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead>
            <tr>
              <th>#</th>
              <th>Judul Buku</th>
              <th>Kategori</th>
              <th class="text-center">Sisa Stok</th>
              <th class="text-center">Dipinjam</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$bukuPopuler): ?>
              <tr><td colspan="5" class="text-center text-muted py-3">Tidak ada data pada periode ini.</td></tr>
            <?php else: ?>
              <?php foreach ($bukuPopuler as $i => $row): ?>
                <tr>
                  <td><?= $i + 1 ?></td>
                  <td>
                    <div class="fw-semibold"><?= esc($row['judul']) ?></div>
                    <small class="text-muted"><?= esc($row['penulis']) ?></small>
                  </td>
                  <td><?= esc($row['nama_kategori']) ?></td>
                  <td class="text-center"><?= (int) $row['stok'] ?></td>
                  <td class="text-center"><span class="badge text-bg-success"><?= (int) $row['frekuensi_pinjam'] ?>x</span></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Peminjaman yang Masih Berlangsung -->
  <div class="col-12">
    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h6 fw-bold mb-0">Daftar Peminjaman Sedang Berlangsung (Belum Dikembalikan)</h2>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead>
            <tr>
              <th>ID Pinjam</th>
              <th>Anggota</th>
              <th>Judul Buku</th>
              <th>Tanggal Pinjam</th>
              <th>Jatuh Tempo</th>
              <th>Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$sedangDipinjam): ?>
              <tr><td colspan="6" class="text-center text-muted py-3">Tidak ada buku yang sedang dipinjam saat ini.</td></tr>
            <?php else: ?>
              <?php foreach ($sedangDipinjam as $row): ?>
                <tr>
                  <td>#<?= (int) $row['id_peminjaman'] ?></td>
                  <td class="fw-semibold"><?= esc($row['nama_anggota']) ?></td>
                  <td><?= esc($row['judul']) ?></td>
                  <td><?= formatTanggal($row['tanggal_pinjam']) ?></td>
                  <td><?= formatTanggal($row['jatuh_tempo']) ?></td>
                  <td>
                    <?php if ((int) $row['hari_terlambat'] > 0): ?>
                      <span class="badge text-bg-danger">Terlambat <?= (int) $row['hari_terlambat'] ?> hari</span>
                    <?php else: ?>
                      <span class="badge text-bg-info">Dalam masa pinjam</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Rekapitulasi per Anggota -->
  <div class="col-12">
    <div class="card">
      <div class="card-header bg-white py-3">
        <h2 class="h6 fw-bold mb-0">Rekapitulasi Peminjaman &amp; Denda per Anggota</h2>
      </div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead>
            <tr>
              <th>Nama Anggota</th>
              <th>Alamat</th>
              <th>No. HP</th>
              <th class="text-center">Transaksi</th>
              <th class="text-center">Total Buku</th>
              <th class="text-end">Total Denda</th>
              <th class="text-end">Belum Lunas</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rekapAnggota as $row): ?>
              <tr>
                <td class="fw-semibold"><?= esc($row['nama']) ?></td>
                <td><?= esc($row['alamat'] ?: '-') ?></td>
                <td><?= esc($row['no_hp'] ?: '-') ?></td>
                <td class="text-center"><?= (int) $row['jumlah_transaksi'] ?></td>
                <td class="text-center"><?= (int) $row['jumlah_buku_dipinjam'] ?></td>
                <td class="text-end"><?= formatRupiah((int) $row['total_denda']) ?></td>
                <td class="text-end <?= (int) $row['denda_belum_lunas'] > 0 ? 'text-danger fw-bold' : 'text-muted' ?>">
                  <?= formatRupiah((int) $row['denda_belum_lunas']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>
