<?php
require_once __DIR__ . '/koneksi.php';

// Proses Tambah / Edit / Hapus Buku
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah' || $aksi === 'edit') {
        $idBuku = (int) ($_POST['id_buku'] ?? 0);
        $idKategori = (int) ($_POST['id_kategori'] ?? 0);
        $judul = trim($_POST['judul'] ?? '');
        $penulis = trim($_POST['penulis'] ?? '');
        $tahunRaw = trim($_POST['tahun_terbit'] ?? '');
        $tahun = $tahunRaw !== '' ? (int) $tahunRaw : null;
        $stok = max(0, (int) ($_POST['stok'] ?? 0));

        if ($idKategori <= 0 || $judul === '' || $penulis === '') {
            setFlash('danger', 'Kategori, judul, dan penulis wajib diisi.');
            redirectTo('buku.php');
        }

        if ($aksi === 'tambah') {
            $stmt = $conn->prepare('INSERT INTO buku (id_kategori, judul, penulis, tahun_terbit, stok) VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('issii', $idKategori, $judul, $penulis, $tahun, $stok);
            $stmt->execute();
            setFlash('success', "Buku \"{$judul}\" berhasil ditambahkan.");
        } else {
            $stmt = $conn->prepare('UPDATE buku SET id_kategori = ?, judul = ?, penulis = ?, tahun_terbit = ?, stok = ? WHERE id_buku = ?');
            $stmt->bind_param('issiii', $idKategori, $judul, $penulis, $tahun, $stok, $idBuku);
            $stmt->execute();
            setFlash('success', "Data buku \"{$judul}\" berhasil diperbarui.");
        }
        redirectTo('buku.php');
    }

    if ($aksi === 'hapus') {
        $idBuku = (int) ($_POST['id_buku'] ?? 0);
        try {
            $stmt = $conn->prepare('DELETE FROM buku WHERE id_buku = ?');
            $stmt->bind_param('i', $idBuku);
            $stmt->execute();
            setFlash('success', 'Data buku berhasil dihapus.');
        } catch (mysqli_sql_exception $e) {
            setFlash('danger', 'Buku tidak dapat dihapus karena tercatat dalam riwayat peminjaman.');
        }
        redirectTo('buku.php');
    }
}

// Ambil daftar kategori untuk dropdown & filter
$kategoriList = $conn->query('SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC')->fetch_all(MYSQLI_ASSOC);

// Parameter pencarian, filter, dan sorting
$q = trim($_GET['q'] ?? '');
$filterKategori = (int) ($_GET['kategori'] ?? 0);
$filterStok = $_GET['stok_status'] ?? 'semua';

$sortMap = [
    'id_buku' => 'b.id_buku',
    'judul' => 'b.judul',
    'penulis' => 'b.penulis',
    'nama_kategori' => 'k.nama_kategori',
    'tahun_terbit' => 'b.tahun_terbit',
    'stok' => 'b.stok',
];
$sort = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'id_buku';
$dir = strtoupper($_GET['dir'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';

$where = [];
$params = [];
$types = '';

if ($q !== '') {
    $where[] = '(b.judul LIKE ? OR b.penulis LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $types .= 'ss';
}
if ($filterKategori > 0) {
    $where[] = 'b.id_kategori = ?';
    $params[] = $filterKategori;
    $types .= 'i';
}
if ($filterStok === 'tersedia') {
    $where[] = 'b.stok > 0';
} elseif ($filterStok === 'habis') {
    $where[] = 'b.stok = 0';
}

$sql = "
    SELECT b.id_buku, b.id_kategori, b.judul, b.penulis, b.tahun_terbit, b.stok,
           k.nama_kategori,
           COUNT(dp.id_detail) AS kali_dipinjam
    FROM buku b
    JOIN kategori k ON k.id_kategori = b.id_kategori
    LEFT JOIN detail_peminjaman dp ON dp.id_buku = b.id_buku
";
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' GROUP BY b.id_buku, b.id_kategori, b.judul, b.penulis, b.tahun_terbit, b.stok, k.nama_kategori';
$sql .= " ORDER BY {$sortMap[$sort]} {$dir}";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$daftarBuku = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$queryKeep = ['q' => $q, 'kategori' => $filterKategori ?: '', 'stok_status' => $filterStok];

$pageTitle = 'Data Buku';
$pageSubtitle = 'Kelola katalog buku, kategori, tahun terbit, dan ketersediaan stok';
$activeMenu = 'buku';
require_once __DIR__ . '/header.php';
?>

<div class="card">
  <div class="card-header bg-white py-3">
    <form method="get" class="row g-2 align-items-center">
      <div class="col-md-4">
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
          <input type="text" name="q" class="form-control" placeholder="Cari judul atau penulis..." value="<?= esc($q) ?>">
        </div>
      </div>
      <div class="col-md-3">
        <select name="kategori" class="form-select">
          <option value="">Semua Kategori</option>
          <?php foreach ($kategoriList as $kat): ?>
            <option value="<?= (int) $kat['id_kategori'] ?>" <?= $filterKategori === (int) $kat['id_kategori'] ? 'selected' : '' ?>>
              <?= esc($kat['nama_kategori']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <select name="stok_status" class="form-select">
          <option value="semua" <?= $filterStok === 'semua' ? 'selected' : '' ?>>Semua Stok</option>
          <option value="tersedia" <?= $filterStok === 'tersedia' ? 'selected' : '' ?>>Stok Tersedia</option>
          <option value="habis" <?= $filterStok === 'habis' ? 'selected' : '' ?>>Stok Habis</option>
        </select>
      </div>
      <div class="col-md-auto d-flex gap-2">
        <button type="submit" class="btn btn-outline-primary">Filter</button>
        <?php if ($q !== '' || $filterKategori > 0 || $filterStok !== 'semua'): ?>
          <a href="buku.php" class="btn btn-outline-secondary">Reset</a>
        <?php endif; ?>
      </div>
      <div class="col-md ms-auto text-md-end">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahBuku">
          <i class="bi bi-plus-lg me-1"></i>Tambah Buku
        </button>
      </div>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('buku.php', $queryKeep, 'id_buku', $sort, $dir)) ?>">
              ID <?= sortIcon('id_buku', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('buku.php', $queryKeep, 'judul', $sort, $dir)) ?>">
              Judul Buku <?= sortIcon('judul', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('buku.php', $queryKeep, 'nama_kategori', $sort, $dir)) ?>">
              Kategori <?= sortIcon('nama_kategori', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('buku.php', $queryKeep, 'penulis', $sort, $dir)) ?>">
              Penulis <?= sortIcon('penulis', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-center">
            <a class="sort-link" href="<?= esc(buildSortUrl('buku.php', $queryKeep, 'tahun_terbit', $sort, $dir)) ?>">
              Tahun <?= sortIcon('tahun_terbit', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-center">
            <a class="sort-link" href="<?= esc(buildSortUrl('buku.php', $queryKeep, 'stok', $sort, $dir)) ?>">
              Stok <?= sortIcon('stok', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-center">Dipinjam</th>
          <th class="text-end" style="width: 170px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$daftarBuku): ?>
          <tr>
            <td colspan="8" class="text-center text-muted py-4">Tidak ada data buku yang sesuai filter.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($daftarBuku as $row): ?>
            <tr>
              <td><span class="badge text-bg-light border">#<?= (int) $row['id_buku'] ?></span></td>
              <td class="fw-semibold"><?= esc($row['judul']) ?></td>
              <td><span class="badge text-bg-secondary"><?= esc($row['nama_kategori']) ?></span></td>
              <td><?= esc($row['penulis']) ?></td>
              <td class="text-center"><?= $row['tahun_terbit'] ? esc((string) $row['tahun_terbit']) : '-' ?></td>
              <td class="text-center">
                <?php if ((int) $row['stok'] > 0): ?>
                  <span class="badge text-bg-success"><?= (int) $row['stok'] ?> eks.</span>
                <?php else: ?>
                  <span class="badge text-bg-danger">Habis</span>
                <?php endif; ?>
              </td>
              <td class="text-center text-muted small"><?= (int) $row['kali_dipinjam'] ?>x</td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-warning me-1"
                        data-bs-toggle="modal" data-bs-target="#modalEditBuku"
                        data-id="<?= (int) $row['id_buku'] ?>"
                        data-kategori="<?= (int) $row['id_kategori'] ?>"
                        data-judul="<?= esc($row['judul']) ?>"
                        data-penulis="<?= esc($row['penulis']) ?>"
                        data-tahun="<?= esc((string) ($row['tahun_terbit'] ?? '')) ?>"
                        data-stok="<?= (int) $row['stok'] ?>">
                  <i class="bi bi-pencil-square"></i> Edit
                </button>
                <form method="post" class="d-inline" data-confirm="Hapus buku &quot;<?= esc($row['judul']) ?>&quot;?">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_buku" value="<?= (int) $row['id_buku'] ?>">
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

<!-- Modal Tambah Buku -->
<div class="modal fade" id="modalTambahBuku" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header">
        <h5 class="modal-title">Tambah Buku Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Judul Buku</label>
          <input type="text" name="judul" class="form-control" maxlength="150" required>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Kategori</label>
          <select name="id_kategori" class="form-select" required>
            <option value="">-- Pilih Kategori --</option>
            <?php foreach ($kategoriList as $kat): ?>
              <option value="<?= (int) $kat['id_kategori'] ?>"><?= esc($kat['nama_kategori']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Penulis</label>
          <input type="text" name="penulis" class="form-control" maxlength="100" required>
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Tahun Terbit</label>
            <input type="number" name="tahun_terbit" class="form-control" min="1901" max="2099" value="<?= date('Y') ?>">
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Stok</label>
            <input type="number" name="stok" class="form-control" min="0" value="1" required>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Buku -->
<div class="modal fade" id="modalEditBuku" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id_buku" id="edit_id_buku">
      <div class="modal-header">
        <h5 class="modal-title">Edit Data Buku</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Judul Buku</label>
          <input type="text" name="judul" id="edit_judul" class="form-control" maxlength="150" required>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Kategori</label>
          <select name="id_kategori" id="edit_id_kategori" class="form-select" required>
            <?php foreach ($kategoriList as $kat): ?>
              <option value="<?= (int) $kat['id_kategori'] ?>"><?= esc($kat['nama_kategori']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Penulis</label>
          <input type="text" name="penulis" id="edit_penulis" class="form-control" maxlength="100" required>
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label fw-semibold">Tahun Terbit</label>
            <input type="number" name="tahun_terbit" id="edit_tahun_terbit" class="form-control" min="1901" max="2099">
          </div>
          <div class="col-6">
            <label class="form-label fw-semibold">Stok</label>
            <input type="number" name="stok" id="edit_stok" class="form-control" min="0" required>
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
document.getElementById('modalEditBuku')?.addEventListener('show.bs.modal', (event) => {
  const btn = event.relatedTarget;
  document.getElementById('edit_id_buku').value = btn.getAttribute('data-id');
  document.getElementById('edit_id_kategori').value = btn.getAttribute('data-kategori');
  document.getElementById('edit_judul').value = btn.getAttribute('data-judul');
  document.getElementById('edit_penulis').value = btn.getAttribute('data-penulis');
  document.getElementById('edit_tahun_terbit').value = btn.getAttribute('data-tahun');
  document.getElementById('edit_stok').value = btn.getAttribute('data-stok');
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
