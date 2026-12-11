<?php
require_once __DIR__ . '/koneksi.php';

/**
 * Sinkronkan record denda berdasarkan jatuh tempo dan tanggal kembali.
 */
function sinkronkanDenda(mysqli $conn, int $idPengembalian, string $jatuhTempo, string $tanggalKembali): int
{
    $hariTerlambat = hitungTerlambat($jatuhTempo, $tanggalKembali);
    $jumlahDenda = $hariTerlambat * TARIF_DENDA_PER_HARI;

    $stmtCek = $conn->prepare('SELECT id_denda FROM denda WHERE id_pengembalian = ?');
    $stmtCek->bind_param('i', $idPengembalian);
    $stmtCek->execute();
    $existing = $stmtCek->get_result()->fetch_assoc();

    if ($jumlahDenda > 0) {
        if ($existing) {
            $stmtUpd = $conn->prepare('UPDATE denda SET jumlah_denda = ? WHERE id_pengembalian = ?');
            $stmtUpd->bind_param('ii', $jumlahDenda, $idPengembalian);
            $stmtUpd->execute();
        } else {
            $stmtIns = $conn->prepare("INSERT INTO denda (id_pengembalian, jumlah_denda, status_bayar) VALUES (?, ?, 'Belum')");
            $stmtIns->bind_param('ii', $idPengembalian, $jumlahDenda);
            $stmtIns->execute();
        }
    } elseif ($existing) {
        $stmtDel = $conn->prepare('DELETE FROM denda WHERE id_pengembalian = ?');
        $stmtDel->bind_param('i', $idPengembalian);
        $stmtDel->execute();
    }

    return $jumlahDenda;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'kembalikan') {
        $idDetail = (int) ($_POST['id_detail'] ?? 0);
        $tanggalKembali = $_POST['tanggal_kembali'] ?? date('Y-m-d');

        $conn->begin_transaction();
        try {
            $stmtInfo = $conn->prepare("
                SELECT dp.id_detail, dp.id_buku, p.tanggal_pinjam, p.jatuh_tempo, pg.id_pengembalian
                FROM detail_peminjaman dp
                JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
                LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
                WHERE dp.id_detail = ?
                FOR UPDATE
            ");
            $stmtInfo->bind_param('i', $idDetail);
            $stmtInfo->execute();
            $info = $stmtInfo->get_result()->fetch_assoc();

            if (!$info) {
                throw new RuntimeException('Data peminjaman tidak ditemukan.');
            }
            if ($info['id_pengembalian'] !== null) {
                throw new RuntimeException('Buku ini sudah dikembalikan sebelumnya.');
            }
            if ($tanggalKembali < $info['tanggal_pinjam']) {
                throw new RuntimeException('Tanggal kembali tidak boleh lebih awal dari tanggal pinjam.');
            }

            $stmtIns = $conn->prepare('INSERT INTO pengembalian (id_detail, tanggal_kembali) VALUES (?, ?)');
            $stmtIns->bind_param('is', $idDetail, $tanggalKembali);
            $stmtIns->execute();
            $idPengembalian = (int) $conn->insert_id;

            $idBuku = (int) $info['id_buku'];
            $stmtStok = $conn->prepare('UPDATE buku SET stok = stok + 1 WHERE id_buku = ?');
            $stmtStok->bind_param('i', $idBuku);
            $stmtStok->execute();

            $denda = sinkronkanDenda($conn, $idPengembalian, $info['jatuh_tempo'], $tanggalKembali);

            $conn->commit();
            $pesan = 'Pengembalian buku berhasil dicatat dan stok bertambah 1.';
            if ($denda > 0) {
                $pesan .= ' Denda keterlambatan tercatat sebesar ' . formatRupiah($denda) . '.';
            }
            setFlash('success', $pesan);
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('danger', $e->getMessage());
        }
        redirectTo('pengembalian.php');
    }

    if ($aksi === 'edit') {
        $idPengembalian = (int) ($_POST['id_pengembalian'] ?? 0);
        $tanggalKembali = $_POST['tanggal_kembali'] ?? '';

        $conn->begin_transaction();
        try {
            $stmtInfo = $conn->prepare("
                SELECT pg.id_pengembalian, p.tanggal_pinjam, p.jatuh_tempo
                FROM pengembalian pg
                JOIN detail_peminjaman dp ON dp.id_detail = pg.id_detail
                JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
                WHERE pg.id_pengembalian = ?
            ");
            $stmtInfo->bind_param('i', $idPengembalian);
            $stmtInfo->execute();
            $info = $stmtInfo->get_result()->fetch_assoc();

            if (!$info) {
                throw new RuntimeException('Data pengembalian tidak ditemukan.');
            }
            if ($tanggalKembali < $info['tanggal_pinjam']) {
                throw new RuntimeException('Tanggal kembali tidak boleh lebih awal dari tanggal pinjam.');
            }

            $stmtUpd = $conn->prepare('UPDATE pengembalian SET tanggal_kembali = ? WHERE id_pengembalian = ?');
            $stmtUpd->bind_param('si', $tanggalKembali, $idPengembalian);
            $stmtUpd->execute();

            sinkronkanDenda($conn, $idPengembalian, $info['jatuh_tempo'], $tanggalKembali);

            $conn->commit();
            setFlash('success', 'Tanggal pengembalian berhasil diperbarui.');
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('danger', $e->getMessage());
        }
        redirectTo('pengembalian.php');
    }

    if ($aksi === 'hapus') {
        $idPengembalian = (int) ($_POST['id_pengembalian'] ?? 0);
        $conn->begin_transaction();
        try {
            $stmtInfo = $conn->prepare("
                SELECT dp.id_buku
                FROM pengembalian pg
                JOIN detail_peminjaman dp ON dp.id_detail = pg.id_detail
                WHERE pg.id_pengembalian = ?
            ");
            $stmtInfo->bind_param('i', $idPengembalian);
            $stmtInfo->execute();
            $info = $stmtInfo->get_result()->fetch_assoc();

            if (!$info) {
                throw new RuntimeException('Data pengembalian tidak ditemukan.');
            }

            $idBuku = (int) $info['id_buku'];
            $stmtStok = $conn->prepare('UPDATE buku SET stok = GREATEST(0, stok - 1) WHERE id_buku = ?');
            $stmtStok->bind_param('i', $idBuku);
            $stmtStok->execute();

            $stmtDel = $conn->prepare('DELETE FROM pengembalian WHERE id_pengembalian = ?');
            $stmtDel->bind_param('i', $idPengembalian);
            $stmtDel->execute();

            $conn->commit();
            setFlash('success', 'Data pengembalian dibatalkan; buku kembali berstatus sedang dipinjam.');
        } catch (Throwable $e) {
            $conn->rollback();
            setFlash('danger', $e->getMessage());
        }
        redirectTo('pengembalian.php');
    }
}

// 1. Daftar item yang belum dikembalikan
$belumKembali = $conn->query("
    SELECT dp.id_detail, p.id_peminjaman, p.tanggal_pinjam, p.jatuh_tempo,
           a.nama AS nama_anggota, a.no_hp,
           b.judul, b.penulis,
           GREATEST(0, DATEDIFF(CURDATE(), p.jatuh_tempo)) AS hari_terlambat
    FROM detail_peminjaman dp
    JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
    JOIN anggota a ON a.id_anggota = p.id_anggota
    JOIN buku b ON b.id_buku = dp.id_buku
    LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
    WHERE pg.id_pengembalian IS NULL
    ORDER BY p.jatuh_tempo ASC, dp.id_detail ASC
")->fetch_all(MYSQLI_ASSOC);

// 2. Riwayat pengembalian dengan pencarian, filter, dan sorting
$q = trim($_GET['q'] ?? '');
$filterDenda = $_GET['denda'] ?? 'semua';

$sortMap = [
    'id_pengembalian' => 'pg.id_pengembalian',
    'nama_anggota' => 'a.nama',
    'judul' => 'b.judul',
    'tanggal_kembali' => 'pg.tanggal_kembali',
    'jumlah_denda' => 'jumlah_denda',
];
$sort = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'id_pengembalian';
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
if ($filterDenda === 'ada') {
    $where[] = 'd.id_denda IS NOT NULL';
} elseif ($filterDenda === 'tidak') {
    $where[] = 'd.id_denda IS NULL';
}

$sql = "
    SELECT pg.id_pengembalian, pg.id_detail, pg.tanggal_kembali,
           p.id_peminjaman, p.tanggal_pinjam, p.jatuh_tempo,
           a.nama AS nama_anggota, b.judul,
           GREATEST(0, DATEDIFF(pg.tanggal_kembali, p.jatuh_tempo)) AS hari_terlambat,
           COALESCE(d.jumlah_denda, 0) AS jumlah_denda,
           d.status_bayar
    FROM pengembalian pg
    JOIN detail_peminjaman dp ON dp.id_detail = pg.id_detail
    JOIN peminjaman p ON p.id_peminjaman = dp.id_peminjaman
    JOIN anggota a ON a.id_anggota = p.id_anggota
    JOIN buku b ON b.id_buku = dp.id_buku
    LEFT JOIN denda d ON d.id_pengembalian = pg.id_pengembalian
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
$riwayatPengembalian = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$queryKeep = ['q' => $q, 'denda' => $filterDenda];

$pageTitle = 'Pengembalian Buku';
$pageSubtitle = 'Proses pengembalian buku, pembaruan stok, dan perhitungan denda otomatis';
$activeMenu = 'pengembalian';
require_once __DIR__ . '/header.php';
?>

<!-- Daftar Buku Siap Dikembalikan -->
<div class="card mb-4">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <div>
      <h2 class="h6 fw-bold mb-0">Buku Sedang Dipinjam (Belum Dikembalikan)</h2>
      <small class="text-muted">Klik tombol <strong>Kembalikan</strong> untuk mencatat pengembalian buku</small>
    </div>
    <span class="badge text-bg-warning"><?= count($belumKembali) ?> item aktif</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>ID Pinjam</th>
          <th>Anggota</th>
          <th>Judul Buku</th>
          <th>Tgl Pinjam</th>
          <th>Jatuh Tempo</th>
          <th>Estimasi Keterlambatan</th>
          <th class="text-end">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$belumKembali): ?>
          <tr>
            <td colspan="7" class="text-center text-muted py-4">Semua buku telah dikembalikan.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($belumKembali as $row): ?>
            <?php
              $hari = (int) $row['hari_terlambat'];
              $estimasiDenda = $hari * TARIF_DENDA_PER_HARI;
            ?>
            <tr>
              <td><span class="badge text-bg-light border">#<?= (int) $row['id_peminjaman'] ?></span></td>
              <td>
                <div class="fw-semibold"><?= esc($row['nama_anggota']) ?></div>
                <small class="text-muted"><?= esc($row['no_hp'] ?? '-') ?></small>
              </td>
              <td class="fw-semibold"><?= esc($row['judul']) ?></td>
              <td><?= formatTanggal($row['tanggal_pinjam']) ?></td>
              <td><?= formatTanggal($row['jatuh_tempo']) ?></td>
              <td>
                <?php if ($hari > 0): ?>
                  <span class="badge text-bg-danger"><?= $hari ?> hari (<?= formatRupiah($estimasiDenda) ?>)</span>
                <?php else: ?>
                  <span class="badge text-bg-success">Tepat waktu</span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-success"
                        data-bs-toggle="modal" data-bs-target="#modalKembalikan"
                        data-detail="<?= (int) $row['id_detail'] ?>"
                        data-anggota="<?= esc($row['nama_anggota']) ?>"
                        data-judul="<?= esc($row['judul']) ?>"
                        data-pinjam="<?= esc($row['tanggal_pinjam']) ?>"
                        data-tempo="<?= esc($row['jatuh_tempo']) ?>">
                  <i class="bi bi-check2-circle me-1"></i>Kembalikan
                </button>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Riwayat Pengembalian -->
<div class="card">
  <div class="card-header bg-white py-3">
    <form method="get" class="row g-2 align-items-center justify-content-between">
      <div class="col-md-auto">
        <h2 class="h6 fw-bold mb-0">Riwayat Pengembalian</h2>
      </div>
      <div class="col-md-4">
        <div class="input-group">
          <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
          <input type="text" name="q" class="form-control" placeholder="Cari anggota atau judul buku..." value="<?= esc($q) ?>">
        </div>
      </div>
      <div class="col-md-3">
        <select name="denda" class="form-select">
          <option value="semua" <?= $filterDenda === 'semua' ? 'selected' : '' ?>>Semua Status Denda</option>
          <option value="ada" <?= $filterDenda === 'ada' ? 'selected' : '' ?>>Terkena Denda</option>
          <option value="tidak" <?= $filterDenda === 'tidak' ? 'selected' : '' ?>>Tanpa Denda</option>
        </select>
      </div>
      <div class="col-md-auto d-flex gap-2">
        <button type="submit" class="btn btn-outline-primary">Filter</button>
        <?php if ($q !== '' || $filterDenda !== 'semua'): ?>
          <a href="pengembalian.php" class="btn btn-outline-secondary">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead>
        <tr>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('pengembalian.php', $queryKeep, 'id_pengembalian', $sort, $dir)) ?>">
              ID <?= sortIcon('id_pengembalian', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('pengembalian.php', $queryKeep, 'nama_anggota', $sort, $dir)) ?>">
              Anggota <?= sortIcon('nama_anggota', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('pengembalian.php', $queryKeep, 'judul', $sort, $dir)) ?>">
              Judul Buku <?= sortIcon('judul', $sort, $dir) ?>
            </a>
          </th>
          <th>Jatuh Tempo</th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('pengembalian.php', $queryKeep, 'tanggal_kembali', $sort, $dir)) ?>">
              Tgl Kembali <?= sortIcon('tanggal_kembali', $sort, $dir) ?>
            </a>
          </th>
          <th>
            <a class="sort-link" href="<?= esc(buildSortUrl('pengembalian.php', $queryKeep, 'jumlah_denda', $sort, $dir)) ?>">
              Denda <?= sortIcon('jumlah_denda', $sort, $dir) ?>
            </a>
          </th>
          <th class="text-end" style="width: 150px;">Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$riwayatPengembalian): ?>
          <tr>
            <td colspan="7" class="text-center text-muted py-4">Belum ada riwayat pengembalian yang sesuai.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($riwayatPengembalian as $row): ?>
            <tr>
              <td><span class="badge text-bg-light border">#<?= (int) $row['id_pengembalian'] ?></span></td>
              <td class="fw-semibold"><?= esc($row['nama_anggota']) ?></td>
              <td><?= esc($row['judul']) ?></td>
              <td><?= formatTanggal($row['jatuh_tempo']) ?></td>
              <td><?= formatTanggal($row['tanggal_kembali']) ?></td>
              <td>
                <?php if ((int) $row['jumlah_denda'] > 0): ?>
                  <span class="fw-semibold"><?= formatRupiah((int) $row['jumlah_denda']) ?></span>
                  <span class="badge <?= $row['status_bayar'] === 'Lunas' ? 'text-bg-success' : 'text-bg-danger' ?> ms-1">
                    <?= esc($row['status_bayar']) ?>
                  </span>
                <?php else: ?>
                  <span class="badge text-bg-light text-muted border">Tidak ada</span>
                <?php endif; ?>
              </td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-warning me-1"
                        data-bs-toggle="modal" data-bs-target="#modalEditPengembalian"
                        data-id="<?= (int) $row['id_pengembalian'] ?>"
                        data-pinjam="<?= esc($row['tanggal_pinjam']) ?>"
                        data-kembali="<?= esc($row['tanggal_kembali']) ?>">
                  <i class="bi bi-pencil-square"></i>
                </button>
                <form method="post" class="d-inline" data-confirm="Batalkan pengembalian #<?= (int) $row['id_pengembalian'] ?>?">
                  <input type="hidden" name="aksi" value="hapus">
                  <input type="hidden" name="id_pengembalian" value="<?= (int) $row['id_pengembalian'] ?>">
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

<!-- Modal Proses Pengembalian -->
<div class="modal fade" id="modalKembalikan" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="kembalikan">
      <input type="hidden" name="id_detail" id="kembali_id_detail">
      <div class="modal-header">
        <h5 class="modal-title">Konfirmasi Pengembalian Buku</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-2"><small class="text-muted">Anggota:</small> <strong id="kembali_anggota"></strong></div>
        <div class="mb-2"><small class="text-muted">Judul Buku:</small> <strong id="kembali_judul"></strong></div>
        <div class="mb-3"><small class="text-muted">Jatuh Tempo:</small> <strong id="kembali_tempo_label"></strong></div>
        <div class="mb-3">
          <label class="form-label fw-semibold">Tanggal Dikembalikan</label>
          <input type="date" name="tanggal_kembali" id="kembali_tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div id="kembali_preview_denda" class="alert alert-info small mb-0"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success">Proses Pengembalian</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Pengembalian -->
<div class="modal fade" id="modalEditPengembalian" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <input type="hidden" name="aksi" value="edit">
      <input type="hidden" name="id_pengembalian" id="edit_id_pengembalian">
      <div class="modal-header">
        <h5 class="modal-title">Edit Tanggal Pengembalian</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <label class="form-label fw-semibold">Tanggal Kembali</label>
        <input type="date" name="tanggal_kembali" id="edit_tanggal_kembali" class="form-control" required>
        <div class="form-text">Jika tanggal berubah, nominal denda akan disesuaikan otomatis.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-warning">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<script>
let currentTempo = '';
const tarifDenda = <?= (int) TARIF_DENDA_PER_HARI ?>;

function updatePreviewDenda() {
  const tglEl = document.getElementById('kembali_tanggal');
  const box = document.getElementById('kembali_preview_denda');
  if (!tglEl || !box || !currentTempo) return;

  const due = new Date(currentTempo + 'T00:00:00');
  const ret = new Date(tglEl.value + 'T00:00:00');
  const diffDays = Math.max(0, Math.round((ret - due) / (1000 * 60 * 60 * 24)));

  if (diffDays > 0) {
    const denda = (diffDays * tarifDenda).toLocaleString('id-ID');
    box.className = 'alert alert-warning small mb-0';
    box.innerHTML = `Terlambat <strong>${diffDays} hari</strong>. Denda otomatis sebesar <strong>Rp ${denda}</strong>.`;
  } else {
    box.className = 'alert alert-success small mb-0';
    box.innerHTML = 'Dikembalikan tepat waktu (tidak dikenakan denda).';
  }
}

document.getElementById('modalKembalikan')?.addEventListener('show.bs.modal', (event) => {
  const btn = event.relatedTarget;
  currentTempo = btn.getAttribute('data-tempo');
  document.getElementById('kembali_id_detail').value = btn.getAttribute('data-detail');
  document.getElementById('kembali_anggota').textContent = btn.getAttribute('data-anggota');
  document.getElementById('kembali_judul').textContent = btn.getAttribute('data-judul');
  document.getElementById('kembali_tempo_label').textContent = currentTempo;
  const tglInput = document.getElementById('kembali_tanggal');
  tglInput.min = btn.getAttribute('data-pinjam');
  tglInput.value = '<?= date('Y-m-d') ?>';
  updatePreviewDenda();
});

document.getElementById('kembali_tanggal')?.addEventListener('change', updatePreviewDenda);

document.getElementById('modalEditPengembalian')?.addEventListener('show.bs.modal', (event) => {
  const btn = event.relatedTarget;
  document.getElementById('edit_id_pengembalian').value = btn.getAttribute('data-id');
  const input = document.getElementById('edit_tanggal_kembali');
  input.min = btn.getAttribute('data-pinjam');
  input.value = btn.getAttribute('data-kembali');
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>
