<?php
require_once __DIR__ . '/koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'lunasi') {
        $idDenda = (int) ($_POST['id_denda'] ?? 0);
        $stmt = $conn->prepare("UPDATE denda SET status_bayar = 'Lunas' WHERE id_denda = ?");
        $stmt->bind_param('i', $idDenda);
        $stmt->execute();
        setFlash('success', "Denda #{$idDenda} telah ditandai Lunas.");
        redirectTo('denda.php');
    }

    if ($aksi === 'edit') {
        $idDenda = (int) ($_POST['id_denda'] ?? 0);
        $jumlah = max(0, (int) ($_POST['jumlah_denda'] ?? 0));
        $statusBayar = ($_POST['status_bayar'] ?? 'Belum') === 'Lunas' ? 'Lunas' : 'Belum';

        $stmt = $conn->prepare('UPDATE denda SET jumlah_denda = ?, status_bayar = ? WHERE id_denda = ?');
        $stmt->bind_param('isi', $jumlah, $statusBayar, $idDenda);
        $stmt->execute();
        setFlash('success', "Data denda #{$idDenda} berhasil diperbarui.");
        redirectTo('denda.php');
    }

    if ($aksi === 'hapus') {
        $idDenda = (int) ($_POST['id_denda'] ?? 0);
        $stmt = $conn->prepare('DELETE FROM denda WHERE id_denda = ?');
        $stmt->bind_param('i', $idDenda);
        $stmt->execute();
        setFlash('success', "Data denda #{$idDenda} berhasil dihapus.");
        redirectTo('denda.php');
    }
}

// Ringkasan agregat denda (COUNT, SUM, AVG, MAX)
$ringkasan = $conn->query("
    SELECT COUNT(*) AS total_kasus,
           COALESCE(SUM(jumlah_denda), 0) AS total_denda,
           COALESCE(SUM(CASE WHEN status_bayar = 'Belum' THEN jumlah_denda ELSE 0 END), 0) AS total_belum,
           COALESCE(SUM(CASE WHEN status_bayar = 'Lunas' THEN jumlah_denda ELSE 0 END), 0) AS total_lunas,
           COALESCE(AVG(jumlah_denda), 0) AS rata_denda,
           COALESCE(MAX(jumlah_denda), 0) AS denda_maks
    FROM denda
")->fetch_assoc();

// Filter, pencarian, dan pengurutan
$q = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'semua';

$sortMap = [
    'id_denda' => 'd.id_denda',
    'nama_anggota' => 'a.nama',
    'judul' => 'b.judul',
    'tanggal_kembali' => 'pg.tanggal_kembali',
    'jumlah_denda' => 'd.jumlah_denda',
    'status_bayar' => 'd.status_bayar',
];
$sort = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'id_denda';
$dir = strtoupper($_GET['dir'] ?? 'DESC') === 'ASC' ? 'ASC' : 'DESC';

$where = [];
$params = [];
$types = '';

if ($q !== '') {
    $where[] = '(a.nama LIKE ? OR b.judul LIKE ?)';
    $like = '%' . $q . '%';
    $params = [$like, $like];
    $types = 'ss';
}
if ($status === 'Belum' || $status === 'Lunas') {
    $where[] = 'd.status_bayar = ?';
    $params[] = $status;
    $types .= 's';
}

$sql = "
    SELECT d.id_denda, d.id_pengembalian, d.jumlah_denda, d.status_bayar,
           pg.tanggal_kembali, p.jatuh_tempo,
           DATEDIFF(pg.tanggal_kembali, p.jatuh_tempo) AS hari_terlambat,
           a.nama AS nama_anggota, a.no_hp, b.judul
    FROM denda d
    JOIN pengembalian pg ON pg.id_pengembalian = d.id_pengembalian
    JOIN detail_peminjaman dp ON dp.id_detail = pg.id_detail
    JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
    JOIN anggota a ON a.id_anggota = p.id_anggota
    JOIN buku b ON b.id_buku = dp.id_buku
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " ORDER BY {$sortMap[$sort]} {$dir}";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$daftarDenda = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$queryKeep = ['q' => $q, 'status' => $status];

$pageTitle = 'Data Denda';
$pageSubtitle = 'Kelola tagihan denda keterlambatan pengembalian dan status pembayaran';
$activeMenu = 'denda';
require_once __DIR__ . '/header.php';
?>

<!-- Ringkasan Denda -->
<div class="row g-3 mb-4">
  <div class="col-sm-6 col-xl-3">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="text-muted small">Total Denda Tercatat</div>
        <div class="fs-4 fw-bold mt-1"><?= formatRupiah((int) $ringkasan['total_denda']) ?></div>
        <small class="text-secondary"><?= (int) $ringkasan['total_kasus'] ?> transaksi denda</small>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="text-muted small">Belum Lunas</div>
        <div class="fs-4 fw-bold text-danger mt-1"><?= formatRupiah((int) $ringkasan['total_belum']) ?></div>
        <small class="text-secondary">Menunggu pembayaran</small>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="text-muted small">Sudah Lunas</div>
        <div class="fs-4 fw-bold text-success mt-1"><?= formatRupiah((int) $ringkasan['total_lunas']) ?></div>
        <small class="text-secondary">Denda terbayar</small>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-xl-3">
    <div class="card stat-card h-100">
      <div class="card-body">
        <div class="text-muted small">Rata-rata / Maksimal</div>
        <div class="fs-4 fw-bold text-primary mt-1"><?= formatRupiah((int) round((float) $ringkasan['rata_denda'])) ?></div>
        <small class="text-secondary">Maksimal: <?= formatRupiah((int) $ringkasan['denda_maks']) ?></small>
      </div>
    </div>
  </div>
</div>

<!-- Tabel Denda -->
<div class="card">
  <div class="card-header bg-white py-3">
    <form method="get" class="row g-2 align-items-center">
      <div class="col-md-5">
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
          <input type="text" name="q" class="form-control" placeholder="Cari nama anggota atau judul buku..." value="<?= esc($q) ?>">
        </div>
      </div>
      <div class="col-md-3">
        <select name="status" class="form-select">
          <option value="semua" <?= $status === 'semua' ? 'selected' : '' ?>>Semua Status Bayar</option>
          <option value="Belum" <?= $status === 'Belum' ? 'selected' : '' ?>>Belum Lunas</option>
          <option value="Lunas" <?= $status === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
        </select>
      </div>
      <div class="col-md-auto d-flex gap-2">
        <button type="submit" class="btn btn-outline-primary">Filter</button>
        <?php if ($q !== '' || $status !== 'semua'): ?>
          <a href="denda.php" class="btn btn-outline-secondary">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('denda.php', $queryKeep, 'id_denda', $sort, $dir)) ?>">
              ID <?= sortIcon('id_denda', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('denda.php', $queryKeep, 'nama_anggota', $sort, $dir)) ?>">
              Anggota <?= sortIcon('nama_anggota', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('denda.php', $queryKeep, 'judul', $sort, $dir)) ?>">
              Judul Buku <?= sortIcon('judul', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('denda.php', $queryKeep, 'tanggal_kembali', $sort, $dir)) ?>">
              Tgl Kembali <?= sortIcon('tanggal_kembali', $sort, $dir) ?>
            </a>
          </th>
          <th>Terlambat</th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('denda.php', $queryKeep, 'jumlah_denda', $sort, $dir)) ?>">
              Nominal <?= sortIcon('jumlah_denda', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('denda.php', $queryKeep, 'status_bayar', $sort, $dir)) ?>">
              Status <?= sortIcon('status_bayar', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-end" style="width: 210px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$daftarDenda): ?>
          <tr>
            <td colspan="8" class="text-center text-muted py-4">Tidak ada data denda yang ditemukan.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($daftarDenda as $row): ?>
            <tr>
              <td><span class="badge text-bg-light border">#<?= (int) $row['id_denda'] ?></span></td>
              <td>
                <div class="fw-semibold"><?= esc($row['nama_anggota']) ?></div>
                <small class="text-muted"><?= esc($row['no_hp'] ?? '-') ?></small>
              </td>
              <td><?= esc($row['judul']) ?></td>
              <td><?= formatTanggal($row['tanggal_kembali']) ?></td>
              <td><?= max(0, (int) $row['hari_terlambat']) ?> hari</td>
              <td class="fw-bold"><?= formatRupiah((int) $row['jumlah_denda']) ?></td>
              <td>
                <span class="badge <?= $row['status_bayar'] === 'Lunas' ? 'text-bg-success' : 'text-bg-danger' ?>">
                  <?= esc($row['status_bayar']) ?>
                </span>
              </td>
              <td class="text-end">
                <?php if ($row['status_bayar'] === 'Belum'): ?>
                  <form method="post" class="d-inline">
                    <input type="hidden" name="aksi" value="lunasi">
                    <input type="hidden" name="id_denda" value="<?= (int) $row['id_denda'] ?>">
                    <button type="submit" class="btn btn-sm btn-success me-1" title="Tandai Lunas">
                      <i class="bi bi-check2"></i> Lunasi
                    </button>
                  </form>
                <?php endif; ?>
                <button type="button" class="btn btn-sm btn-outline-warning me-1"
                        data-bs-toggle="modal" data-bs-target="#modalEditDenda"
                        data-id="<?= (int) $row['id_denda'] ?>"
                        data-jumlah="<?= (int) $row['jumlah_denda'] ?>"
                        data-status="<?= esc($row['status_bayar']) ?>">
                  <i class="bi bi-pencil-square"></i>
                </button>
                <form method="post" class="d-inline" data-confirm="Hapus data denda #<?= (int) $row['id_denda'] ?>?">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_denda" value="<?= (int) $row['id_denda'] ?>">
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

<!-- Modal Edit Denda -->
<div class="modal fade" id="modalEditDenda" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id_denda" id="edit_id_denda">
      <div class="modal-header">
        <h5 class="modal-title">Edit Data Denda</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Nominal Denda (Rp)</label>
          <input type="number" name="jumlah_denda" id="edit_jumlah_denda" class="form-control" min="0" step="500" required>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Status Pembayaran</label>
          <select name="status_bayar" id="edit_status_bayar" class="form-select">
            <option value="Belum">Belum</option>
            <option value="Lunas">Lunas</option>
          </select>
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
document.getElementById('modalEditDenda')?.addEventListener('show.bs.modal', (event) => {
  const btn = event.relatedTarget;
  document.getElementById('edit_id_denda').value = btn.getAttribute('data-id');
  document.getElementById('edit_jumlah_denda').value = btn.getAttribute('data-jumlah');
  document.getElementById('edit_status_bayar').value = btn.getAttribute('data-status');
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
