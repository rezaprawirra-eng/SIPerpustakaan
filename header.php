<?php
$pageTitle = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? 'Sistem Informasi Perpustakaan';
$activeMenu = $activeMenu ?? 'dashboard';
$flash = getFlash();

// Hitung badge ringkas untuk sidebar & topbar
$badgeDipinjam = 0;
$badgeDendaBelum = 0;
if (isset($conn) && $conn instanceof mysqli) {
    $resPinjam = $conn->query("
        SELECT COUNT(*) AS cnt
        FROM detail_peminjaman dp
        LEFT JOIN pengembalian pg ON pg.id_detail = dp.id_detail
        WHERE pg.id_pengembalian IS NULL
    ");
    if ($resPinjam) {
        $badgeDipinjam = (int) ($resPinjam->fetch_assoc()['cnt'] ?? 0);
    }
    $resDenda = $conn->query("SELECT COUNT(*) AS cnt FROM denda WHERE status_bayar = 'Belum'");
    if ($resDenda) {
        $badgeDendaBelum = (int) ($resDenda->fetch_assoc()['cnt'] ?? 0);
    }
}

$navItems = [
    'Utama' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'index.php', 'icon' => 'bi-grid-1x2-fill', 'badge' => 0],
    ],
    'Master Data' => [
        ['key' => 'kategori', 'label' => 'Kategori Buku', 'href' => 'kategori.php', 'icon' => 'bi-tags', 'badge' => 0],
        ['key' => 'buku', 'label' => 'Data Buku', 'href' => 'buku.php', 'icon' => 'bi-book', 'badge' => 0],
        ['key' => 'anggota', 'label' => 'Data Anggota', 'href' => 'anggota.php', 'icon' => 'bi-people', 'badge' => 0],
    ],
    'Sirkulasi & Denda' => [
        ['key' => 'peminjaman', 'label' => 'Peminjaman', 'href' => 'peminjaman.php', 'icon' => 'bi-journal-arrow-up', 'badge' => $badgeDipinjam],
        ['key' => 'pengembalian', 'label' => 'Pengembalian', 'href' => 'pengembalian.php', 'icon' => 'bi-journal-check', 'badge' => 0],
        ['key' => 'denda', 'label' => 'Data Denda', 'href' => 'denda.php', 'icon' => 'bi-cash-coin', 'badge' => $badgeDendaBelum],
    ],
    'Analisis' => [
        ['key' => 'laporan', 'label' => 'Laporan & Rekap', 'href' => 'laporan.php', 'icon' => 'bi-bar-chart-line', 'badge' => 0],
    ],
];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= esc($pageTitle) ?> — SIPerpustakaan</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="style.css" rel="stylesheet">
</head>
<body>
<div class="app-wrapper">
  <!-- Sidebar Desktop -->
  <aside class="sidebar">
    <div class="sidebar-brand d-flex align-items-center gap-2">
      <span class="brand-icon"><i class="bi bi-book-half"></i></span>
      <div>
        <div class="fw-bold text-white lh-sm">SIPerpustakaan</div>
    
      </div>
    </div>

    <nav class="nav flex-column pb-3">
      <?php foreach ($navItems as $section => $links): ?>
        <div class="sidebar-section-label"><?= esc($section) ?></div>
        <?php foreach ($links as $item): ?>
          <a href="<?= esc($item['href']) ?>"
             class="nav-link <?= $activeMenu === $item['key'] ? 'active' : '' ?>">
            <span class="nav-link-inner">
              <i class="bi <?= esc($item['icon']) ?>"></i>
              <span><?= esc($item['label']) ?></span>
            </span>
            <?php if ($item['badge'] > 0): ?>
              <span class="sidebar-pill-count"><?= $item['badge'] ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
  </aside>

  <!-- Mobile Offcanvas Sidebar -->
   <div class="offcanvas offcanvas-start text-white" style="background: linear-gradient(180deg, #073652 0%, #031e30 100%);" tabindex="-1" id="mobileSidebar">
    <div class="offcanvas-header border-bottom border-light border-opacity-10">
      <h5 class="offcanvas-title"><i class="bi bi-book-half me-2"></i>SIPerpustakaan</h5>
      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
    </div>
    <div class="offcanvas-body p-2">
      <?php foreach ($navItems as $section => $links): ?>
        <div class="text-uppercase small fw-semibold px-3 pt-2 pb-1" style="color: rgba(255,255,255,0.55);"><?= esc($section) ?></div>
        <div class="nav flex-column mb-2">
          <?php foreach ($links as $item): ?>
            <a href="<?= esc($item['href']) ?>"
               class="nav-link text-light rounded-3 px-3 py-2 d-flex justify-content-between align-items-center <?= $activeMenu === $item['key'] ? 'bg-white bg-opacity-15 fw-semibold' : '' ?>">
              <span><i class="bi <?= esc($item['icon']) ?> me-2"></i><?= esc($item['label']) ?></span>
              <?php if ($item['badge'] > 0): ?>
                <span class="sidebar-pill-count"><?= $item['badge'] ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- Main Content -->
  <div class="main-content">
    <header class="topbar d-flex align-items-center justify-content-between gap-3">
      <div class="d-flex align-items-center gap-2">
        <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button"
                data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-label="Menu">
          <i class="bi bi-list fs-5"></i>
        </button>
        <div>
          <div class="text-uppercase fw-semibold" style="font-size: 0.68rem; letter-spacing: 0.08em; color: #64748b;">
           <?= esc($pageSubtitle) ?>
          </div>
          <h1 class="h5 mb-0 fw-bold"><?= esc($pageTitle) ?></h1>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2">
        <form action="buku.php" method="get" class="topbar-search">
          <i class="bi bi-search text-muted small"></i>
          <input type="text" name="q" placeholder="Cari judul atau penulis...">
        </form>
        <a href="denda.php?status=Belum" class="topbar-icon-btn" title="Tagihan Denda Belum Lunas">
          <i class="bi bi-bell"></i>
          <?php if ($badgeDendaBelum > 0): ?>
            <span class="topbar-dot-badge"><?= $badgeDendaBelum ?></span>
          <?php endif; ?>
        </a>
        <a href="peminjaman.php?action=new" class="btn btn-primary btn-sm rounded-pill px-3">
          <i class="bi bi-plus-lg me-1"></i>Pinjam Buku
        </a>
      </div>
    </header>

    <main class="content-body">
      <?php if ($flash): ?>
        <div class="alert alert-<?= esc($flash['type']) ?> alert-dismissible fade show shadow-sm rounded-4" role="alert">
          <?= esc($flash['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
      <?php endif; ?>
