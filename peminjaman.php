<?php
require_once __DIR__ . '/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $idAnggota = (int) ($_POST['id_anggota'] ?? 0);
        $tanggalPinjam = $_POST['tanggal_pinjam'] ?? date('Y-m-d');
        $jatuhTempo = $_POST['jatuh_tempo'] ?? date('Y-m-d', strtotime('+7 days'));
        $bukuIds = array_values(array_filter(array_map('intval', $_POST['buku_ids'] ?? []), fn($id) => $id > 0));

        if ($idAnggota <= 0 || !$bukuIds) {
            setFlash('danger', 'Anggota dan minimal satu buku wajib dipilih.');
            redirectTo('peminjaman.php');
        }
        if ($jatuhTempo < $tanggalPinjam) {
            setFlash('danger', 'Tanggal jatuh tempo tidak boleh lebih awal dari tanggal pinjam.');
            redirectTo('peminjaman.php');
        }

        // Hitung jumlah masing-masing buku yang diminta
        $qtyPerBuku = array_count_values($bukuIds);

        $conn->begin_transaction();
        try {
            // Validasi stok dengan row lock
            $stmtCheck = $conn->prepare('SELECT judul, stok FROM buku WHERE id_buku = ? FOR UPDATE');
            foreach ($qtyPerBuku as $idBuku => $qty) {
                $stmtCheck->bind_param('i', $idBuku);
                $stmtCheck->execute();
                $buku = $stmtCheck->get_result()->fetch_assoc();
                if (!$buku) {
                    throw new RuntimeException('Buku yang dipilih tidak ditemukan.');
                }
                if ((int) $buku['stok'] < $qty) {
                    throw new RuntimeException("Stok buku \"{$buku['judul']}\" tidak mencukupi (tersedia: {$buku['stok']}, diminta: {$qty}).");
                }
            }

            // Simpan header peminjaman
            $stmtPinjam = $conn->prepare('INSERT INTO peminjaman (id_anggota, tanggal_pinjam, jatuh_tempo) VALUES (?, ?, ?)');
            $stmtPinjam->bind_param('iss', $idAnggota, $tanggalPinjam, $jatuhTempo);
            $stmtPinjam->execute();
            $idPeminjaman = (int) $conn->insert_id;

            // Simpan detail peminjaman dan kurangi stok buku
            $stmtDetail = $conn->prepare('INSERT INTO detail_peminjaman (id_peminjaman, id_buku) VALUES (?, ?)');
            $stmtStok = $conn->prepare('UPDATE buku SET stok = stok - 1 WHERE id_buku = ?');
            foreach ($bukuIds as $idBuku) {
                $stmtDetail->bind_param('ii', $idPeminjaman, $idBuku);
                $stmtDetail->execute();

                $stmtStok->bind_param('i', $idBuku);
                $stmtStok->execute();
            }

            $conn->commit();
            $jumlahBuku = count($bukuIds);
            setFlash('success', "Transaksi peminjaman #{$idPeminjaman} ({$jumlahBuku} buku) berhasil disimpan.");
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('danger', $e->getMessage());
        }
        redirectTo('peminjaman.php');
    }

    if ($aksi === 'edit') {
        $idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
        $idAnggota = (int) ($_POST['id_anggota'] ?? 0);
        $tanggalPinjam = $_POST['tanggal_pinjam'] ?? '';
        $jatuhTempo = $_POST['jatuh_tempo'] ?? '';

        if ($idPeminjaman <= 0 || $idAnggota <= 0 || $tanggalPinjam === '' || $jatuhTempo === '') {
            setFlash('danger', 'Data peminjaman tidak lengkap.');
            redirectTo('peminjaman.php');
        }
        if ($jatuhTempo < $tanggalPinjam) {
            setFlash('danger', 'Tanggal jatuh tempo tidak boleh lebih awal dari tanggal pinjam.');
            redirectTo('peminjaman.php');
        }

        $stmt = $conn->prepare('UPDATE peminjaman SET id_anggota = ?, tanggal_pinjam = ?, jatuh_tempo = ? WHERE id_peminjaman = ?');
        $stmt->bind_param('issi', $idAnggota, $tanggalPinjam, $jatuhTempo, $idPeminjaman);
        $stmt->execute();
        setFlash('success', "Transaksi peminjaman #{$idPeminjaman} berhasil diperbarui.");
        redirectTo('peminjaman.php');
    }

    if ($aksi === 'hapus') {
        $idPeminjaman = (int) ($_POST['id_peminjaman'] ?? 0);
        $conn->begin_transaction();
        try {
            // Kembalikan stok buku untuk item detail yang belum dikembalikan
            $stmtUnreturned = $conn->prepare("
                SELECT dp.id_buku
                FROM detail_peminjaman dp
                LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
                WHERE dp.id_peminjaman = ? AND pg.id_pengembalian IS NULL
            ");
            $stmtUnreturned->bind_param('i', $idPeminjaman);
            $stmtUnreturned->execute();
            $unreturned = $stmtUnreturned->get_result()->fetch_all(MYSQLI_ASSOC);

            $stmtRestore = $conn->prepare('UPDATE buku SET stok = stok + 1 WHERE id_buku = ?');
            foreach ($unreturned as $item) {
                $idBuku = (int) $item['id_buku'];
                $stmtRestore->bind_param('i', $idBuku);
                $stmtRestore->execute();
            }

            $stmtDel = $conn->prepare('DELETE FROM peminjaman WHERE id_peminjaman = ?');
            $stmtDel->bind_param('i', $idPeminjaman);
            $stmtDel->execute();

            $conn->commit();
            setFlash('success', "Transaksi peminjaman #{$idPeminjaman} berhasil dihapus.");
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('danger', 'Gagal menghapus transaksi peminjaman: ' . $e->getMessage());
        }
        redirectTo('peminjaman.php');
    }
}

// Data master untuk modal
$anggotaList = $conn->query('SELECT id_anggota, nama FROM anggota ORDER BY nama ASC')->fetch_all(MYSQLI_ASSOC);
$bukuTersedia = $conn->query('SELECT id_buku, judul, penulis, stok FROM buku WHERE stok > 0 ORDER BY judul ASC')->fetch_all(MYSQLI_ASSOC);

// Detail modal/panel jika diminta via ?detail=ID
$detailTransaksi = null;
$detailItems = [];
$detailId = (int) ($_GET['detail'] ?? 0);
if ($detailId > 0) {
    $stmtHeader = $conn->prepare("
        SELECT p.*, a.nama, a.no_hp, a.alamat
        FROM peminjaman p
        JOIN anggota a ON a.id_anggota = p.id_anggota
        WHERE p.id_peminjaman = ?
    ");
    $stmtHeader->bind_param('i', $detailId);
    $stmtHeader->execute();
    $detailTransaksi = $stmtHeader->get_result()->fetch_assoc();

    if ($detailTransaksi) {
        $stmtItems = $conn->prepare("
            SELECT dp.id_detail, b.id_buku, b.judul, b.penulis, k.nama_kategori,
                   pg.id_pengembalian, pg.tanggal_kembali,
                   d.jumlah_denda, d.status_bayar
            FROM detail_peminjaman dp
            JOIN buku b ON b.id_buku = dp.id_buku
            JOIN kategori k ON k.id_kategori = b.id_kategori
            LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
            LEFT JOIN denda d ON d.id_pengembalian = pg.id_pengembalian
            WHERE dp.id_peminjaman = ?
            ORDER BY dp.id_detail ASC
        ");
        $stmtItems->bind_param('i', $detailId);
        $stmtItems->execute();
        $detailItems = $stmtItems->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

// Filter, pencarian, dan sorting daftar peminjaman
$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'semua';
$dari = trim($_GET['dari'] ?? '');
$sampai = trim($_GET['sampai'] ?? '');

$sortMap = [
    'id_peminjaman' => 'p.id_peminjaman',
    'nama_anggota' => 'a.nama',
    'tanggal_pinjam' => 'p.tanggal_pinjam',
    'jatuh_tempo' => 'p.jatuh_tempo',
    'jumlah_buku' => 'jumlah_buku',
];
$sort = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'id_peminjaman';
$dir = strtoupper($_GET['dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

$where = [];
$having = [];
$params = [];
$types = '';

if ($q !== '') {
    $where[] = "(a.nama LIKE ? OR EXISTS (
        SELECT 1 FROM detail_peminjaman dp2
        JOIN buku b2 ON b2.id_buku = dp2.id_buku
        WHERE dp2.id_peminjaman = p.id_peminjaman AND b2.judul LIKE ?
    ))";
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}
if ($dari !== '') {
    $where[] = 'p.tanggal_pinjam >= ?';
    $params[] = $dari;
    $types .= 's';
}
if ($sampai !== '') {
    $where[] = 'p.tanggal_pinjam <= ?';
    $params[] = $sampai;
    $types .= 's';
}

if ($status === 'berlangsung') {
    $having[] = 'belum_kembali > 0';
} elseif ($status === 'selesai') {
    $having[] = 'jumlah_buku > 0 AND belum_kembali = 0';
} elseif ($status === 'terlambat') {
    $having[] = 'belum_kembali > 0 AND p.jatuh_tempo < CURDATE()';
}

$sql = "
    SELECT p.id_peminjaman, p.id_anggota, p.tanggal_pinjam, p.jatuh_tempo,
           a.nama AS nama_anggota, a.no_hp,
           COUNT(dp.id_detail) AS jumlah_buku,
           SUM(CASE WHEN pg.id_pengembalian IS NULL THEN 1 ELSE 0 END) AS belum_kembali,
           GROUP_CONCAT(b.judul ORDER BY dp.id_detail SEPARATOR ' | ') AS daftar_judul
    FROM peminjaman p
    JOIN anggota a ON a.id_anggota = p.id_anggota
    LEFT JOIN detail_peminjaman dp ON dp.id_peminjaman = p.id_peminjaman
    LEFT JOIN buku b ON b.id_buku = dp.id_buku
    LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' GROUP BY p.id_peminjaman, p.id_anggota, p.tanggal_pinjam, p.jatuh_tempo, a.nama, a.no_hp';
if ($having) {
    $sql .= ' HAVING ' . implode(' AND ', $having);
}
$sql .= " ORDER BY {$sortMap[$sort]} {$dir}";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$daftarPeminjaman = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$queryKeep = ['q' => $q, 'status' => $status, 'dari' => $dari, 'sampai' => $sampai];

$pageTitle = 'Transaksi Peminjaman';
$pageSubtitle = 'Kelola pencatatan peminjaman buku (master-detail) dan status jatuh tempo';
$activeMenu = 'peminjaman';
require_once __DIR__ . '/header.php';
?>

<?php if ($detailTransaksi): ?>
  <div class="card border-primary mb-4">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
      <div>
        <strong>Detail Peminjaman #<?= (int) $detailTransaksi['id_peminjaman'] ?></strong>
        <span class="ms-2 opacity-75">&mdash; <?= esc($detailTransaksi['nama']) ?></span>
      </div>
      <a href="peminjaman.php" class="btn btn-sm btn-light">Tutup Detail</a>
    </div>
    <div class="card-body">
      <div class="row g-3 mb-3">
        <div class="col-md-4">
          <div class="small text-muted">Anggota</div>
          <div class="fw-semibold"><?= esc($detailTransaksi['nama']) ?></div>
          <small class="text-muted"><?= esc($detailTransaksi['no_hp'] ?? '-') ?> &middot; <?= esc($detailTransaksi['alamat'] ?? '-') ?></small>
        </div>
        <div class="col-md-4">
          <div class="small text-muted">Tanggal Pinjam</div>
          <div class="fw-semibold"><?= formatTanggal($detailTransaksi['tanggal_pinjam']) ?></div>
        </div>
        <div class="col-md-4">
          <div class="small text-muted">Jatuh Tempo</div>
          <div class="fw-semibold"><?= formatTanggal($detailTransaksi['jatuh_tempo']) ?></div>
        </div>
      </div>

      <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
          <thead>
            <tr>
              <th>ID Detail</th>
              <th>Judul Buku</th>
              <th>Kategori</th>
              <th>Penulis</th>
              <th>Status Pengembalian</th>
              <th>Denda</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($detailItems as $item): ?>
              <tr>
                <td>#<?= (int) $item['id_detail'] ?></td>
                <td class="fw-semibold"><?= esc($item['judul']) ?></td>
                <td><?= esc($item['nama_kategori']) ?></td>
                <td><?= esc($item['penulis']) ?></td>
                <td>
                  <?php if ($item['id_pengembalian']): ?>
                    <span class="badge text-bg-success">Kembali: <?= formatTanggal($item['tanggal_kembali']) ?></span>
                  <?php else: ?>
                    <span class="badge text-bg-warning">Belum Kembali</span>
                    <a href="pengembalian.php" class="btn btn-link btn-sm p-0 ms-2">Kembalikan</a>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($item['jumlah_denda']): ?>
                    <?= formatRupiah((int) $item['jumlah_denda']) ?>
                    <span class="badge <?= $item['status_bayar'] === 'Lunas' ? 'text-bg-success' : 'text-bg-danger' ?>">
                      <?= esc($item['status_bayar']) ?>
                    </span>
                  <?php else: ?>
                    <span class="text-muted">-</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-header bg-white py-3">
    <form method="get" class="row g-2 align-items-center">
      <div class="col-lg-3">
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
          <input type="text" name="q" class="form-control" placeholder="Cari anggota atau judul..." value="<?= esc($q) ?>">
        </div>
      </div>
      <div class="col-lg-2 col-md-4">
        <select name="status" class="form-select">
          <option value="semua" <?= $status === 'semua' ? 'selected' : '' ?>>Semua Status</option>
          <option value="berlangsung" <?= $status === 'berlangsung' ? 'selected' : '' ?>>Sedang Berlangsung</option>
          <option value="terlambat" <?= $status === 'terlambat' ? 'selected' : '' ?>>Terlambat</option>
          <option value="selesai" <?= $status === 'selesai' ? 'selected' : '' ?>>Sudah Kembali</option>
        </select>
      </div>
      <div class="col-lg-2 col-md-4">
        <input type="date" name="dari" class="form-control" value="<?= esc($dari) ?>" title="Dari tanggal pinjam">
      </div>
      <div class="col-lg-2 col-md-4">
        <input type="date" name="sampai" class="form-control" value="<?= esc($sampai) ?>" title="Sampai tanggal pinjam">
      </div>
      <div class="col-lg-auto d-flex gap-2">
        <button type="submit" class="btn btn-outline-primary">Filter</button>
        <?php if ($q !== '' || $status !== 'semua' || $dari !== '' || $sampai !== ''): ?>
          <a href="peminjaman.php" class="btn btn-outline-secondary">Reset</a>
        <?php endif; ?>
      </div>
      <div class="col-lg ms-auto text-lg-end">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahPeminjaman">
          <i class="bi bi-plus-lg me-1"></i>Tambah Peminjaman
        </button>
      </div>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('peminjaman.php', $queryKeep, 'id_peminjaman', $sort, $dir)) ?>">
              ID <?= sortIcon('id_peminjaman', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('peminjaman.php', $queryKeep, 'nama_anggota', $sort, $dir)) ?>">
              Anggota <?= sortIcon('nama_anggota', $sort, $dir) ?>
            </a>
          </th>
          <th>Buku Dipinjam</th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('peminjaman.php', $queryKeep, 'tanggal_pinjam', $sort, $dir)) ?>">
              Tgl Pinjam <?= sortIcon('tanggal_pinjam', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('peminjaman.php', $queryKeep, 'jatuh_tempo', $sort, $dir)) ?>">
              Jatuh Tempo <?= sortIcon('jatuh_tempo', $sort, $dir) ?>
            </a>
          </th>
          <th>Status</th>
          <th class="text-end" style="width: 220px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$daftarPeminjaman): ?>
          <tr>
            <td colspan="7" class="text-center text-muted py-4">Tidak ada transaksi peminjaman yang cocok.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($daftarPeminjaman as $row): ?>
            <?php
              $belum = (int) $row['belum_kembali'];
              $total = (int) $row['jumlah_buku'];
              $terlambat = $belum > 0 && $row['jatuh_tempo'] < date('Y-m-d');
            ?>
            <tr>
              <td><span class="badge text-bg-light border">#<?= (int) $row['id_peminjaman'] ?></span></td>
              <td>
                <div class="fw-semibold"><?= esc($row['nama_anggota']) ?></div>
                <small class="text-muted"><?= esc($row['no_hp'] ?? '-') ?></small>
              </td>
              <td style="max-width: 260px;">
                <span class="badge text-bg-secondary me-1"><?= $total ?> buku</span>
                <span class="small text-muted"><?= esc($row['daftar_judul'] ?? '-') ?></span>
              </td>
              <td><?= formatTanggal($row['tanggal_pinjam']) ?></td>
              <td><?= formatTanggal($row['jatuh_tempo']) ?></td>
              <td>
                <?php if ($total > 0 && $belum === 0): ?>
                  <span class="badge text-bg-success">Selesai</span>
                <?php elseif ($terlambat): ?>
                  <span class="badge text-bg-danger">Terlambat (<?= $belum ?> buku)</span>
                <?php else: ?>
                  <span class="badge text-bg-info">Dipinjam (<?= $belum ?> buku)</span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <a href="peminjaman.php?detail=<?= (int) $row['id_peminjaman'] ?>" class="btn btn-sm btn-outline-primary me-1" title="Lihat Detail">
                  <i class="bi bi-eye"></i>
                </a>
                <button type="button" class="btn btn-sm btn-outline-warning me-1"
                        data-bs-toggle="modal" data-bs-target="#modalEditPeminjaman"
                        data-id="<?= (int) $row['id_peminjaman'] ?>"
                        data-anggota="<?= (int) $row['id_anggota'] ?>"
                        data-pinjam="<?= esc($row['tanggal_pinjam']) ?>"
                        data-tempo="<?= esc($row['jatuh_tempo']) ?>">
                  <i class="bi bi-pencil-square"></i>
                </button>
                <form method="post" class="d-inline" data-confirm="Hapus transaksi #<?= (int) $row['id_peminjaman'] ?>? Stok buku yang belum kembali akan dipulihkan.">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_peminjaman" value="<?= (int) $row['id_peminjaman'] ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-trash"></i>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Modal Tambah Peminjaman -->
<div class="modal fade" id="modalTambahPeminjaman" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header">
        <h5 class="modal-title">Catat Peminjaman Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <label class="form-label fw-semibold">Anggota Peminjam</label>
            <select name="id_anggota" class="form-select" required>
              <option value="">-- Pilih Anggota --</option>
              <?php foreach ($anggotaList as $a): ?>
                <option value="<?= (int) $a['id_anggota'] ?>"><?= esc($a['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Tanggal Pinjam</label>
            <input type="date" name="tanggal_pinjam" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-md-3">
            <label class="form-label fw-semibold">Jatuh Tempo</label>
            <input type="date" name="jatuh_tempo" class="form-control" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mb-2">
          <label class="form-label fw-semibold mb-0">Daftar Buku yang Dipinjam</label>
          <button type="button" id="add-book-row-btn" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-plus-circle me-1"></i>Tambah Baris Buku
          </button>
        </div>

        <div id="book-rows-container" class="d-flex flex-column gap-2">
          <div class="book-select-row input-group">
            <select name="buku_ids[]" class="form-select" required>
              <option value="">-- Pilih Buku (Stok Tersedia) --</option>
              <?php foreach ($bukuTersedia as $b): ?>
                <option value="<?= (int) $b['id_buku'] ?>">
                  <?= esc($b['judul']) ?> — <?= esc($b['penulis']) ?> (Stok: <?= (int) $b['stok'] ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-outline-danger remove-book-row" disabled>
              <i class="bi bi-x-lg"></i>
            </button>
          </div>
        </div>

        <template id="book-row-template">
          <div class="book-select-row input-group">
            <select name="buku_ids[]" class="form-select" required>
              <option value="">-- Pilih Buku (Stok Tersedia) --</option>
              <?php foreach ($bukuTersedia as $b): ?>
                <option value="<?= (int) $b['id_buku'] ?>">
                  <?= esc($b['judul']) ?> — <?= esc($b['penulis']) ?> (Stok: <?= (int) $b['stok'] ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <button type="button" class="btn btn-outline-danger remove-book-row">
              <i class="bi bi-x-lg"></i>
            </button>
          </div>
        </template>

        <div class="form-text mt-2">
          Stok buku akan otomatis berkurang saat transaksi peminjaman disimpan.
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Peminjaman</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Peminjaman -->
<div class="modal fade" id="modalEditPeminjaman" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id_peminjaman" id="edit_id_peminjaman">
      <div class="modal-header">
        <h5 class="modal-title">Edit Data Peminjaman</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Anggota</label>
          <select name="id_anggota" id="edit_pinjam_anggota" class="form-select" required>
            <?php foreach ($anggotaList as $a): ?>
              <option value="<?= (int) $a['id_anggota'] ?>"><?= esc($a['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Tanggal Pinjam</label>
            <input type="date" name="tanggal_pinjam" id="edit_tanggal_pinjam" class="form-control" required>
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Jatuh Tempo</label>
            <input type="date" name="jatuh_tempo" id="edit_jatuh_tempo" class="form-control" required>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-warning">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('modalEditPeminjaman')?.addEventListener('show.bs.modal', (event) => {
  const btn = event.relatedTarget;
  document.getElementById('edit_id_peminjaman').value = btn.getAttribute('data-id');
  document.getElementById('edit_pinjam_anggota').value = btn.getAttribute('data-anggota');
  document.getElementById('edit_tanggal_pinjam').value = btn.getAttribute('data-pinjam');
  document.getElementById('edit_jatuh_tempo').value = btn.getAttribute('data-tempo');
});

<?php if (($_GET['action'] ?? '') === 'new'): ?>
document.addEventListener('DOMContentLoaded', () => {
  const modalEl = document.getElementById('modalTambahPeminjaman');
  if (modalEl && window.bootstrap) {
    new bootstrap.Modal(modalEl).show();
  }
});
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
