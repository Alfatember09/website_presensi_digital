<?php
// Pastikan session sudah dimulai jika diperlukan di file lain yang me-redirect ke sini
session_start();

// --- PENTING: Header untuk mencegah caching ---
// Ini memastikan browser selalu meminta file PDF yang baru,
// sehingga data yang diambil dari database adalah yang terbaru.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT'); // Tanggal di masa lalu

require '../config.php';
require '../vendor/autoload.php';

use Mpdf\Mpdf;

// Konfigurasi MPDF
$mpdf = new Mpdf([
    'mode' => 'utf-8',
    'format' => 'A4',
    'orientation' => 'P',
    'tempDir' => __DIR__ . '/../temp',
    'margin_top' => 15,
    'margin_bottom' => 60,
]);

$mpdf->allow_html_optional_endtags = true;
$mpdf->showImageErrors = true;
$mpdf->debug = true;

$ttd_base_path = __DIR__ . '/../ttd/';
$logo_path = __DIR__ . '/../gambar/logo.png';

// Validasi token
$token = $_GET['token'] ?? '';
if (empty($token)) {
    die("Token kegiatan tidak ditemukan.");
}

// Ambil data kegiatan
$stmt = $koneksi->prepare("SELECT * FROM kegiatan WHERE token = ?");
$stmt->bind_param("s", $token);
$stmt->execute();
$kegiatan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$kegiatan) {
    die("Kegiatan tidak ditemukan untuk token ini.");
}

$id_kegiatan = $kegiatan['id_kegiatan'];
$judul_kegiatan = $kegiatan['judul_kegiatan'];
$tanggal = date('d-m-Y', strtotime($kegiatan['tanggal']));
$jam = substr($kegiatan['jam'], 0, 5);

// Ambil data absensi
// Query ini akan selalu mengambil data terbaru dari database
$absenStmt = $koneksi->prepare("SELECT * FROM absensi WHERE id_kegiatan = ? ORDER BY waktu_absen");
$absenStmt->bind_param("i", $id_kegiatan);
$absenStmt->execute();
$absenResult = $absenStmt->get_result();
$absenStmt->close();

// Menggunakan Data URI untuk gambar logo agar lebih stabil
$logo_data_uri = '';
if (file_exists($logo_path)) {
    $logo_data = file_get_contents($logo_path);
    if ($logo_data !== false) {
        $logo_data_uri = 'data:image/png;base64,' . base64_encode($logo_data);
    }
}


// HTML Header
$headerHTML = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Daftar Hadir</title>
    <style>
        body {
            font-family: 'Arial', sans-serif;
            margin: 0;
            padding: 15px;
            font-size: 9pt;
        }
        .header {
            text-align: center;
            margin-bottom: 10px;
        }
        .header h1 {
            font-size: 12pt;
            margin: 3px 0;
            font-weight: bold;
        }
        .header p {
            font-size: 8pt;
            margin: 1px 0;
        }
        .header h2 {
            font-size: 10pt;
            margin-top: 10px;
            text-transform: uppercase;
            font-weight: bold;
        }
        .kegiatan-info {
            text-align: center;
            margin-bottom: 10px;
            font-size: 9pt;
        }
        .kegiatan-info strong {
            font-weight: bold;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 5px;
            border: 1px solid black;
        }
        th, td {
            border: 1px solid black;
            padding: 4px 3px;
            text-align: center;
            vertical-align: middle;
            font-size: 8pt;
            min-height: 25px;
            margin: 0;
            box-sizing: border-box;
        }
        th {
            background-color: #f0f0f0;
            color: black;
            font-weight: bold;
        }
        .ttd-container {
            position: relative;
            height: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 0;
            margin: 0;
            min-height: 40px;
        }
        .ttd-img {
            max-width: 60px;
            height: auto;
        }
        .ttd-number {
            position: absolute;
            top: 2px;
            left: 2px;
            font-size: 7px;
            color: #666;
            z-index: 10;
        }
        td:nth-child(2) {
            text-align: left;
        }
    </style>
</head>
<body>
    <div class="header">
        <img src="{$logo_data_uri}" alt="Logo Instansi" style="width:100px; height:auto;">
        <h1>KEPOLISIAN DAERAH JAWA TIMUR</h1>
        <h1>RS. BHAYANGKARA TK. II HASTA BRATA BATU</h1>
        <p>Jl. R.A. Kartini No. 1, Batu, Jawa Timur, Indonesia</p>
        <p>Telepon: (0341) 591067 | Email: hastabrata@gmail.com</p>
        <h2>DAFTAR HADIR</h2>
    </div>

    <div class="kegiatan-info">
        <p><strong>Kegiatan:</strong> {$judul_kegiatan}</p>
        <p><strong>Tanggal:</strong> {$tanggal} &nbsp;&nbsp; <strong>Jam:</strong> {$jam} &nbsp;&nbsp;
            <strong>Token:</strong> {$token}
        </p>
    </div>
HTML;

// HTML Footer
$footerHTML = '
<div style="position: fixed; bottom: 60px; right: 60px; text-align: center; width: 200px;">
    <div style="margin-bottom: 5px;">Batu, ' . date('d F Y') . '</div>
    <br><br><br><br><br><br><br>
    <div style="border-bottom: 1px solid #000; width: 180px; margin: 0 auto 3px;"></div>
    <div style="font-weight: bold;">Dr. dr. Ananingati, Sp.OG (K)</div>
    <div style="margin-top: 2px;">Pimpinan</div>
</div>';

// Fungsi untuk generate tabel data
function generateTableHTML($pesertas, $start, $end, $ttd_base_path, $rows_per_page_actual)
{
    $html = '<table>
        <thead>
            <tr>
                <th style="width: 5%;">NO</th>
                <th style="width: 25%;">NAMA PESERTA</th>
                <th style="width: 20%;">PANGKAT/NRP/NIP</th>
                <th style="width: 15%;">UNIT</th>
                <th style="width: 17.5%;">TANDA TANGAN</th>
                <th style="width: 17.5%;">TANDA TANGAN</th>
            </tr>
        </thead>
        <tbody>';

    // Loop untuk menampilkan data peserta
    for ($i = $start; $i < $end; $i++) {
        // Pastikan indeks tidak melebihi jumlah total peserta
        if ($i >= count($pesertas)) {
            break; 
        }

        $row = $pesertas[$i];
        $no = $i + 1;
        $ttd_file = $ttd_base_path . htmlspecialchars($row['tanda_tangan']);
        
        $ttd_src = '';
        if (file_exists($ttd_file) && !empty($row['tanda_tangan'])) {
            $ttd_src = 'data:image/png;base64,' . base64_encode(file_get_contents($ttd_file));
        }

        $html .= '<tr>
            <td>' . $no . '</td>
            <td>' . htmlspecialchars($row['nama']) . '</td>
            <td>' . htmlspecialchars($row['pangkat']) . '</td>
            <td>' . htmlspecialchars($row['unit']) . '</td>';

        if ($no % 2 != 0) {
            $html .= '<td>';
            if (!empty($ttd_src)) {
                $html .= '<div class="ttd-container">
                    <span class="ttd-number">' . $no . '</span>
                    <img src="' . $ttd_src . '" class="ttd-img" alt="Tanda Tangan">
                </div>';
            }
            $html .= '</td><td></td>';
        } else {
            $html .= '<td></td><td>';
            if (!empty($ttd_src)) {
                $html .= '<div class="ttd-container">
                    <span class="ttd-number">' . $no . '</span>
                    <img src="' . $ttd_src . '" class="ttd-img" alt="Tanda Tangan">
                </div>';
            }
            $html .= '</td>';
        }

        $html .= '</tr>';
    }

    // Tambahkan baris kosong untuk mengisi sisa halaman hingga 20 baris
    $current_rows_on_page = $end - $start;
    // Hanya tambahkan baris kosong jika halaman ini adalah halaman terakhir DAN jumlah data di halaman ini kurang dari rows_per_page_actual
    if ($current_rows_on_page < $rows_per_page_actual && ($end == count($pesertas) || count($pesertas) == 0)) {
        for ($i = 0; $i < ($rows_per_page_actual - $current_rows_on_page); $i++) {
            $html .= '<tr>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
                <td></td>
            </tr>';
        }
    }


    $html .= '</tbody></table>';
    return $html;
}

// Proses data dan pembuatan PDF
$pesertas = $absenResult->fetch_all(MYSQLI_ASSOC);
$total_peserta = count($pesertas);
$rows_per_page = 20; // ★ Diatur ke 20 data per halaman sesuai permintaan Anda ★

if ($total_peserta > 0) {
    // Tentukan jumlah halaman
    $num_pages = ceil($total_peserta / $rows_per_page);
    
    // Proses halaman per halaman
    for ($page = 0; $page < $num_pages; $page++) {
        $start = $page * $rows_per_page;
        $end = min(($page + 1) * $rows_per_page, $total_peserta);
        
        // Tambahkan halaman baru jika bukan halaman pertama
        if ($page > 0) {
            $mpdf->AddPage();
        }

        // Tulis header dan tabel
        $mpdf->WriteHTML($headerHTML);
        // Lewatkan $rows_per_page ke fungsi generateTableHTML
        $tableHTML = generateTableHTML($pesertas, $start, $end, $ttd_base_path, $rows_per_page);
        $mpdf->WriteHTML($tableHTML);
    }
} else {
    // Jika tidak ada data, tampilkan satu halaman dengan pesan
    $mpdf->WriteHTML($headerHTML);
    $mpdf->WriteHTML('<table><tbody><tr><td colspan="6">Tidak ada data absensi untuk kegiatan ini.</td></tr></tbody></table>');
}

// Set footer hanya di halaman terakhir
$mpdf->SetHTMLFooter($footerHTML);

// Output PDF
$mpdf->Output("Daftar_Hadir_" . str_replace(' ', '_', $judul_kegiatan) . ".pdf", "I");
$koneksi->close();

?>