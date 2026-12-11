<?php
require_once __DIR__ . '/koneksi.php';

// Proses Tambah / Edit / Hapus Kategori
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah') {
        $nama = trim($_POST['nama_kategori'] ?? '');
        if ($nama === '') {
            setFlash('danger', 'Nama kategori wajib diisi.');
        } else {
            $stmt = $conn->prepare('INSERT INTO kategori (nama_kategori) VALUES (?)');
            $stmt->bind_param('s', $nama);
            $stmt->execute();
            setFlash('success', "Kategori \"{$nama}\" berhasil ditambahkan.");
        }
        redirectTo('kategori.php');
    }

    if ($aksi === 'edit') {
        $id = (int) ($_POST['id_kategori'] ?? 0);
        $nama = trim($_POST['nama_kategori'] ?? '');
        if ($id <= 0 || $nama === '') {
            setFlash('danger', 'Data kategori tidak valid.');
        } else {
            $stmt = $conn->prepare('UPDATE kategori SET nama_kategori = ? WHERE id_kategori = ?');
            $stmt->bind_param('si', $nama, $id);
            $stmt->execute();
            setFlash('success', "Kategori berhasil diperbarui menjadi \"{$nama}\".");
        }
        redirectTo('kategori.php');
    }

    if ($aksi === 'hapus') {
        $id = (int) ($_POST['id_kategori'] ?? 0);
        try {
            $stmt = $conn->prepare('DELETE FROM kategori WHERE id_kategori = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            setFlash('success', 'Kategori berhasil dihapus.');
        } catch (mysqli_sql_exception $e) {
            setFlash('danger', 'Kategori tidak dapat dihapus karena masih digunakan oleh data buku.');
        }
        redirectTo('kategori.php');
    }
}

// Pencarian & Penyaringan + Pengurutan
$q = trim($_GET['q'] ?? '');
$sortMap = [
    'id_kategori' => 'k.id_kategori',
    'nama_kategori' => 'k.nama_kategori',
    'jumlah_judul' => 'jumlah_judul',
    'total_stok' => 'total_stok',
];
$sort = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'id_kategori';
$dir = strtoupper($_GET['dir'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';

$sql = "
    SELECT k.id_kategori, k.nama_kategori,
           COUNT(b.id_buku) AS jumlah_judul,
           COALESCE(SUM(b.stok), 0) AS total_stok
    FROM kategori k
    LEFT JOIN buku b ON b.id_kategori = k.id_kategori
";
$params = [];
$types = '';
if ($q !== '') {
    $sql .= ' WHERE k.nama_kategori LIKE ?';
    $params[] = '%' . $q . '%';
    $types .= 's';
}
$sql .= ' GROUP BY k.id_kategori, k.nama_kategori';
$sql .= " ORDER BY {$sortMap[$sort]} {$dir}";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$daftarKategori = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Kategori Buku';
$pageSubtitle = 'Kelola klasifikasi kategori koleksi buku perpustakaan';
$activeMenu = 'kategori';
require_once __DIR__ . '/header.php';
?>

<div class="card">
  <div class="card-header bg-white py-3">
    <div class="row g-2 align-items-center justify-content-between">
      <div class="col-md-6">
        <form method="get" class="d-flex gap-2">
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
            <input type="text" name="q" class="form-control" placeholder="Cari nama kategori..." value="<?= esc($q) ?>">
          </div>
          <button type="submit" class="btn btn-outline-primary">Cari</button>
          <?php if ($q !== ''): ?>
            <a href="kategori.php" class="btn btn-outline-secondary">Reset</a>
          <?php endif; ?>
        </form>
      </div>
      <div class="col-md-auto">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahKategori">
          <i class="bi bi-plus-lg me-1"></i>Tambah Kategori
        </button>
      </div>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th style="width: 90px;">
            <a class="sort-link" href="<?= esc(buildSortUrl('kategori.php', ['q' => $q], 'id_kategori', $sort, $dir)) ?>">
              ID <?= sortIcon('id_kategori', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('kategori.php', ['q' => $q], 'nama_kategori', $sort, $dir)) ?>">
              Nama Kategori <?= sortIcon('nama_kategori', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-center">
            <a class="sort-link" href="<?= esc(buildSortUrl('kategori.php', ['q' => $q], 'jumlah_judul', $sort, $dir)) ?>">
              Jumlah Judul <?= sortIcon('jumlah_judul', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-center">
            <a class="sort-link" href="<?= esc(buildSortUrl('kategori.php', ['q' => $q], 'total_stok', $sort, $dir)) ?>">
              Total Stok <?= sortIcon('total_stok', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-end" style="width: 170px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$daftarKategori): ?>
          <tr>
            <td colspan="5" class="text-center text-muted py-4">Data kategori tidak ditemukan.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($daftarKategori as $row): ?>
            <tr>
              <td><span class="badge text-bg-light border">#<?= (int) $row['id_kategori'] ?></span></td>
              <td class="fw-semibold"><?= esc($row['nama_kategori']) ?></td>
              <td class="text-center">
                <a href="buku.php?kategori=<?= (int) $row['id_kategori'] ?>" class="badge text-bg-primary text-decoration-none">
                  <?= (int) $row['jumlah_judul'] ?> judul
                </a>
              </td>
              <td class="text-center"><?= (int) $row['total_stok'] ?> eks.</td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-warning me-1 btn-edit-kategori"
                        data-bs-toggle="modal" data-bs-target="#modalEditKategori"
                        data-id="<?= (int) $row['id_kategori'] ?>"
                        data-nama="<?= esc($row['nama_kategori']) ?>">
                  <i class="bi bi-pencil-square"></i> Edit
                </button>
                <form method="post" class="d-inline" data-confirm="Hapus kategori &quot;<?= esc($row['nama_kategori']) ?>&quot;?">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_kategori" value="<?= (int) $row['id_kategori'] ?>">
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

<!-- Modal Tambah Kategori -->
<div class="modal fade" id="modalTambahKategori" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header">
        <h5 class="modal-title">Tambah Kategori Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <label for="tambah_nama_kategori" class="form-label fw-semibold">Nama Kategori</label>
        <input type="text" class="form-control" id="tambah_nama_kategori" name="nama_kategori" maxlength="50" required placeholder="Contoh: Pemrograman">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Kategori -->
<div class="modal fade" id="modalEditKategori" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id_kategori" id="edit_id_kategori">
      <div class="modal-header">
        <h5 class="modal-title">Edit Kategori</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <label for="edit_nama_kategori" class="form-label fw-semibold">Nama Kategori</label>
        <input type="text" class="form-control" id="edit_nama_kategori" name="nama_kategori" maxlength="50" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-warning">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('modalEditKategori')?.addEventListener('show.bs.modal', (event) => {
  const btn = event.relatedTarget;
  document.getElementById('edit_id_kategori').value = btn.getAttribute('data-id');
  document.getElementById('edit_nama_kategori').value = btn.getAttribute('data-nama');
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
