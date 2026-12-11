<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';

set_time_limit(300);

// Tambahkan ?force=1 di URL jika sebelumnya sudah terisi template Cara 1 dan ingin ditimpa dengan API Google Books
$force = isset($_GET['force']) && $_GET['force'] === '1';

$sql = "SELECT b.id, b.judul, b.pengarang, b.tahun, k.nama AS kategori
        FROM buku b
        LEFT JOIN kategori k ON b.kategori_id = k.id";
if (!$force) {
    $sql .= " WHERE b.sinopsis IS NULL OR TRIM(b.sinopsis) = ''";
}

$books = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

function fetchGoogleBooksSynopsis(string $judul, string $pengarang): string
{
    $queries = [];
    if (trim($pengarang) !== '') {
        $queries[] = 'intitle:' . trim($judul) . '+inauthor:' . trim($pengarang);
    }
    $queries[] = trim($judul . ' ' . $pengarang);

    foreach ($queries as $q) {
        $url = 'https://www.googleapis.com/books/v1/volumes?q=' . urlencode($q) . '&maxResults=3';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'LibelloLibrary/1.0'
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        if ($resp === false) continue;
        $data = json_decode($resp, true);
        if (empty($data['items'])) continue;

        foreach ($data['items'] as $item) {
            $desc = $item['volumeInfo']['description'] ?? '';
            $clean = trim(html_entity_decode(strip_tags($desc), ENT_QUOTES, 'UTF-8'));
            if (mb_strlen($clean) >= 40) {
                return $clean;
            }
        }
    }

    return '';
}

$updatedApi = 0;
$updatedFallback = 0;
$updateStmt = $pdo->prepare("UPDATE buku SET sinopsis = ? WHERE id = ?");

foreach ($books as $book) {
    $sinopsis = fetchGoogleBooksSynopsis($book['judul'], $book['pengarang'] ?? '');

    if ($sinopsis !== '') {
        $updatedApi++;
    } else {
        $pengarang = !empty($book['pengarang']) ? $book['pengarang'] : 'penulis pilihan';
        $tahun = !empty($book['tahun']) ? " ({$book['tahun']})" : '';
        $kategori = $book['kategori'] ?? 'Umum';
        $sinopsis = "\"{$book['judul']}\" karya {$pengarang}{$tahun} merupakan salah satu koleksi unggulan pada rak {$kategori} di Libello Library. Buku ini menyajikan gagasan utama, alur yang terstruktur, serta wawasan berharga bagi pembaca.";
        $updatedFallback++;
    }

    $updateStmt->execute([$sinopsis, $book['id']]);
    usleep(150000); // jeda 0.15 detik agar tidak kena rate-limit Google Books
}
?>
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Fill Synopsis</title></head>
<body style="font-family:sans-serif;padding:30px;background:#f7f3e7;color:#3e1627;">
  <h2>Selesai Melengkapi Sinopsis Buku!</h2>
  <p>Total buku diproses: <strong><?= count($books) ?></strong></p>
  <ul>
    <li>Terisi sinopsis asli dari Google Books API: <strong><?= $updatedApi ?></strong> buku</li>
    <li>Terisi otomatis (fallback): <strong><?= $updatedFallback ?></strong> buku</li>
  </ul>
  <p style="color:#ad3651;font-weight:bold;">Jangan lupa hapus file <code>fill_sinopsis.php</code> setelah selesai!</p>
</body>
</html>