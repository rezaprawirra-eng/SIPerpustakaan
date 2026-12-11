<?php
/**
 * Konfigurasi koneksi database MySQL/MariaDB dan helper global aplikasi.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'perpustakaan');
define('DB_PORT', 3306);

define('TARIF_DENDA_PER_HARI', 1000);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    $errMsg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Koneksi Database Gagal - SIPerpustakaan</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light d-flex align-items-center min-vh-100">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-md-7">
        <div class="card border-danger shadow-sm">
          <div class="card-header bg-danger text-white fw-semibold">
            Koneksi Database MySQL/MariaDB Gagal
          </div>
          <div class="card-body">
            <p class="mb-2">Aplikasi tidak dapat terhubung ke database <code>perpustakaan</code>.</p>
            <div class="alert alert-secondary small mb-3"><strong>Detail:</strong> {$errMsg}</div>
            <p class="fw-semibold mb-1">Langkah perbaikan:</p>
            <ol class="small mb-0">
              <li>Pastikan layanan <strong>MySQL / MariaDB</strong> di XAMPP atau MariaDB Server sudah berjalan.</li>
              <li>Pastikan database <code>perpustakaan</code> sudah dibuat / diimpor dari <code>database.sql</code>.</li>
              <li>Sesuaikan <code>DB_HOST</code>, <code>DB_USER</code>, <code>DB_PASS</code>, dan <code>DB_PORT</code> di file <code>koneksi.php</code> jika berbeda.</li>
            </ol>
          </div>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
HTML;
    exit;
}

/**
 * Escape HTML output secara aman.
 */
function esc(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Format angka ke mata uang Rupiah.
 */
function formatRupiah($angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

/**
 * Format tanggal YYYY-MM-DD ke format Indonesia singkat.
 */
function formatTanggal(?string $tanggal): string
{
    if (!$tanggal) {
        return '-';
    }
    $bulan = [
        '01' => 'Jan', '02' => 'Feb', '03' => 'Mar', '04' => 'Apr',
        '05' => 'Mei', '06' => 'Jun', '07' => 'Jul', '08' => 'Agu',
        '09' => 'Sep', '10' => 'Okt', '11' => 'Nov', '12' => 'Des',
    ];
    $parts = explode('-', substr($tanggal, 0, 10));
    if (count($parts) !== 3) {
        return esc($tanggal);
    }
    return $parts[2] . ' ' . ($bulan[$parts[1]] ?? $parts[1]) . ' ' . $parts[0];
}

/**
 * Hitung selisih hari keterlambatan (minimal 0).
 */
function hitungTerlambat(string $jatuhTempo, string $tanggalKembali): int
{
    $due = new DateTime($jatuhTempo);
    $ret = new DateTime($tanggalKembali);
    if ($ret <= $due) {
        return 0;
    }
    return (int) $due->diff($ret)->days;
}

/**
 * Simpan flash message ke session lalu redirect.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Ambil dan hapus flash message dari session.
 */
function getFlash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Redirect ke halaman tertentu dan hentikan eksekusi.
 */
function redirectTo(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/**
 * Bangun query string untuk link sorting kolom tabel.
 */
function buildSortUrl(string $baseFile, array $params, string $col, string $currentSort, string $currentDir): string
{
    $nextDir = ($currentSort === $col && $currentDir === 'ASC') ? 'DESC' : 'ASC';
    $params['sort'] = $col;
    $params['dir'] = $nextDir;
    return $baseFile . '?' . http_build_query($params);
}

/**
 * Ikon indikator urutan kolom.
 */
function sortIcon(string $col, string $currentSort, string $currentDir): string
{
    if ($currentSort !== $col) {
        return '<i class="bi bi-arrow-down-up text-muted ms-1 small"></i>';
    }
    return $currentDir === 'ASC'
        ? '<i class="bi bi-sort-up text-primary ms-1"></i>'
        : '<i class="bi bi-sort-down text-primary ms-1"></i>';
}
