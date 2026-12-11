<?php
require_once __DIR__ . '/koneksi.php';

// Proses Tambah / Edit / Hapus Anggota
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah' || $aksi === 'edit') {
        $idAnggota = (int) ($_POST['id_anggota'] ?? 0);
        $nama = trim($_POST['nama'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');
        $noHp = trim($_POST['no_hp'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $emailVal = $email !== '' ? $email : null;

        if ($nama === '') {
            setFlash('danger', 'Nama anggota wajib diisi.');
            redirectTo('anggota.php');
        }

        if ($aksi === 'tambah') {
            $stmt = $conn->prepare('INSERT INTO anggota (nama, alamat, no_hp, email) VALUES (?, ?, ?, ?)');
            $stmt->bind_param('ssss', $nama, $alamat, $noHp, $emailVal);
            $stmt->execute();
            setFlash('success', "Anggota \"{$nama}\" berhasil ditambahkan.");
        } else {
            $stmt = $conn->prepare('UPDATE anggota SET nama = ?, alamat = ?, no_hp = ?, email = ? WHERE id_anggota = ?');
            $stmt->bind_param('ssssi', $nama, $alamat, $noHp, $emailVal, $idAnggota);
            $stmt->execute();
            setFlash('success', "Data anggota \"{$nama}\" berhasil diperbarui.");
        }
        redirectTo('anggota.php');
    }

    if ($aksi === 'hapus') {
        $idAnggota = (int) ($_POST['id_anggota'] ?? 0);
        try {
            $stmt = $conn->prepare('DELETE FROM anggota WHERE id_anggota = ?');
            $stmt->bind_param('i', $idAnggota);
            $stmt->execute();
            setFlash('success', 'Data anggota berhasil dihapus.');
        } catch (mysqli_sql_exception $e) {
            setFlash('danger', 'Anggota tidak dapat dihapus karena masih memiliki riwayat transaksi peminjaman.');
        }
        redirectTo('anggota.php');
    }
}

// Pencarian & Pengurutan
$q = trim($_GET['q'] ?? '');
$sortMap = [
    'id_anggota' => 'a.id_anggota',
    'nama' => 'a.nama',
    'alamat' => 'a.alamat',
    'total_pinjam' => 'total_pinjam',
];
$sort = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'id_anggota';
$dir = strtoupper($_GET['dir'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';

$sql = "
    SELECT a.id_anggota, a.nama, a.alamat, a.no_hp, a.email,
           COUNT(DISTINCT p.id_peminjaman) AS total_pinjam
    FROM anggota a
    LEFT JOIN peminjaman p ON p.id_anggota = a.id_anggota
";
$params = [];
$types = '';
if ($q !== '') {
    $sql .= ' WHERE a.nama LIKE ? OR a.alamat LIKE ? OR a.no_hp LIKE ? OR a.email LIKE ?';
    $like = '%' . $q . '%';
    $params = [$like, $like, $like, $like];
    $types = 'ssss';
}
$sql .= ' GROUP BY a.id_anggota, a.nama, a.alamat, a.no_hp, a.email';
$sql .= " ORDER BY {$sortMap[$sort]} {$dir}";

$stmt = $conn->prepare($sql);
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$daftarAnggota = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle = 'Data Anggota';
$pageSubtitle = 'Kelola data anggota perpustakaan beserta kontak dan email';
$activeMenu = 'anggota';
require_once __DIR__ . '/header.php';
?>

<div class="card">
  <div class="card-header bg-white py-3">
    <div class="row g-2 align-items-center justify-content-between">
      <div class="col-md-6">
        <form method="get" class="d-flex gap-2">
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
            <input type="text" name="q" class="form-control" placeholder="Cari nama, alamat, no. HP, atau email..." value="<?= esc($q) ?>">
          </div>
          <button type="submit" class="btn btn-outline-primary">Cari</button>
          <?php if ($q !== ''): ?>
            <a href="anggota.php" class="btn btn-outline-secondary">Reset</a>
          <?php endif; ?>
        </form>
      </div>
      <div class="col-md-auto">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalTambahAnggota">
          <i class="bi bi-person-plus me-1"></i>Tambah Anggota
        </button>
      </div>
    </div>
  </div>

  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('anggota.php', ['q' => $q], 'id_anggota', $sort, $dir)) ?>">
              ID <?= sortIcon('id_anggota', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('anggota.php', ['q' => $q], 'nama', $sort, $dir)) ?>">
              Nama Lengkap <?= sortIcon('nama', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('anggota.php', ['q' => $q], 'alamat', $sort, $dir)) ?>">
              Alamat <?= sortIcon('alamat', $sort, $dir) ?>
            </a>
          </th>
          <th>No. HP</th>
          <th>Email</th>
          <th class="text-center">
            <a class="sort-link" href="<?= esc(buildSortUrl('anggota.php', ['q' => $q], 'total_pinjam', $sort, $dir)) ?>">
              Transaksi <?= sortIcon('total_pinjam', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-end" style="width: 170px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$daftarAnggota): ?>
          <tr>
            <td colspan="7" class="text-center text-muted py-4">Data anggota tidak ditemukan.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($daftarAnggota as $row): ?>
            <tr>
              <td><span class="badge text-bg-light border">#<?= (int) $row['id_anggota'] ?></span></td>
              <td class="fw-semibold"><?= esc($row['nama']) ?></td>
              <td><?= esc($row['alamat'] ?: '-') ?></td>
              <td><?= esc($row['no_hp'] ?: '-') ?></td>
              <td><?= $row['email'] ? esc($row['email']) : '<span class="text-muted fst-italic">Belum diisi</span>' ?></td>
              <td class="text-center">
                <span class="badge text-bg-info"><?= (int) $row['total_pinjam'] ?> kali</span>
              </td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-warning me-1"
                        data-bs-toggle="modal" data-bs-target="#modalEditAnggota"
                        data-id="<?= (int) $row['id_anggota'] ?>"
                        data-nama="<?= esc($row['nama']) ?>"
                        data-alamat="<?= esc($row['alamat'] ?? '') ?>"
                        data-nohp="<?= esc($row['no_hp'] ?? '') ?>"
                        data-email="<?= esc($row['email'] ?? '') ?>">
                  <i class="bi bi-pencil-square"></i> Edit
                </button>
                <form method="post" class="d-inline" data-confirm="Hapus anggota &quot;<?= esc($row['nama']) ?>&quot;?">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_anggota" value="<?= (int) $row['id_anggota'] ?>">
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

<!-- Modal Tambah Anggota -->
<div class="modal fade" id="modalTambahAnggota" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="tambah">
      <div class="modal-header">
        <h5 class="modal-title">Tambah Anggota Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Nama Lengkap</label>
          <input type="text" name="nama" class="form-control" maxlength="100" required>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Alamat</label>
          <input type="text" name="alamat" class="form-control" maxlength="150">
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">No. HP</label>
          <input type="text" name="no_hp" class="form-control" maxlength="15" placeholder="0812xxxxxxxx">
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Email</label>
          <input type="email" name="email" class="form-control" maxlength="100" placeholder="nama@email.com">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Anggota -->
<div class="modal fade" id="modalEditAnggota" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id_anggota" id="edit_id_anggota">
      <div class="modal-header">
        <h5 class="modal-title">Edit Data Anggota</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-semibold">Nama Lengkap</label>
          <input type="text" name="nama" id="edit_nama" class="form-control" maxlength="100" required>
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Alamat</label>
          <input type="text" name="alamat" id="edit_alamat" class="form-control" maxlength="150">
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">No. HP</label>
          <input type="text" name="no_hp" id="edit_no_hp" class="form-control" maxlength="15">
        </div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Email</label>
          <input type="email" name="email" id="edit_email" class="form-control" maxlength="100">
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
document.getElementById('modalEditAnggota')?.addEventListener('show.bs.modal', (event) => {
  const btn = event.relatedTarget;
  document.getElementById('edit_id_anggota').value = btn.getAttribute('data-id');
  document.getElementById('edit_nama').value = btn.getAttribute('data-nama');
  document.getElementById('edit_alamat').value = btn.getAttribute('data-alamat');
  document.getElementById('edit_no_hp').value = btn.getAttribute('data-nohp');
  document.getElementById('edit_email').value = btn.getAttribute('data-email');
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
