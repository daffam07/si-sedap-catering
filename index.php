<?php
require_once 'koneksi.php';

// ============================================================
// 1. PROSES SIMPAN PESANAN KE DATABASE (AJAX POST)
// ============================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'order') {
    header('Content-Type: application/json; charset=utf-8');

    $payload = json_decode(file_get_contents('php://input'), true);
    if (!$payload) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Data pesanan tidak valid.']);
        exit;
    }

    $nama    = trim($payload['nama'] ?? '');
    $wa      = trim($payload['wa'] ?? '');
    $tgl     = trim($payload['tgl'] ?? '');
    $metode  = ($payload['metode'] ?? '') === 'Diantar' ? 'Diantar' : 'Ambil Sendiri';
    $alamat  = trim($payload['alamat'] ?? '');
    $alamatDb = ($metode === 'Diantar' && $alamat !== '') ? $alamat : null;
    $cart    = $payload['items'] ?? [];

    if ($nama === '' || $wa === '' || $tgl === '' || empty($cart)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Lengkapi data pemesan dan pilih minimal 1 menu.']);
        exit;
    }

    // Ambil harga & nama resmi dari database agar akurat dan aman
    $menuMap = [];
    $qMenu = mysqli_query($conn, "SELECT id_menu, nama_menu, harga FROM menu WHERE status_menu = 'Tersedia'");
    if ($qMenu) {
        while ($r = mysqli_fetch_assoc($qMenu)) {
            $menuMap[(int)$r['id_menu']] = $r;
        }
    }

    $detailRows = [];
    $ringkasanTeks = [];
    $totalBayar = 0;

    foreach ($cart as $item) {
        $idMenu = (int)($item['id_menu'] ?? 0);
        $qty    = (int)($item['qty'] ?? 0);
        if ($qty > 0 && isset($menuMap[$idMenu])) {
            $namaMenu    = $menuMap[$idMenu]['nama_menu'];
            $hargaSatuan = (int)$menuMap[$idMenu]['harga'];
            $subtotal    = $hargaSatuan * $qty;

            $totalBayar += $subtotal;
            $ringkasanTeks[] = "{$namaMenu} ({$qty}x)";
            $detailRows[] = [
                'id_menu'      => $idMenu,
                'nama_menu'    => $namaMenu,
                'jumlah_porsi' => $qty,
                'harga_satuan' => $hargaSatuan,
                'subtotal'     => $subtotal
            ];
        }
    }

    if (empty($detailRows)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Menu yang dipilih tidak tersedia.']);
        exit;
    }

    $menuPilihanStr = implode(', ', $ringkasanTeks);
    $kodeTransaksi  = 'TRX-' . date('dm') . '-' . rand(100, 999);

    mysqli_begin_transaction($conn);
    try {
        // Insert ke tabel `pesanan`
        $stmtPesanan = mysqli_prepare(
            $conn,
            "INSERT INTO pesanan (kode_transaksi, nama_pelanggan, nomor_whatsapp, metode_penerimaan, alamat_pengiriman, menu_pilihan, tanggal_pengiriman, total_bayar) VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        );
        mysqli_stmt_bind_param(
            $stmtPesanan,
            "sssssssi",
            $kodeTransaksi,
            $nama,
            $wa,
            $metode,
            $alamatDb,
            $menuPilihanStr,
            $tgl,
            $totalBayar
        );
        if (!mysqli_stmt_execute($stmtPesanan)) {
            throw new Exception("Gagal menyimpan data pesanan.");
        }
        $idPesanan = mysqli_insert_id($conn);
        mysqli_stmt_close($stmtPesanan);

        // Insert ke tabel `detail_pesanan`
        $stmtDetail = mysqli_prepare(
            $conn,
            "INSERT INTO detail_pesanan (id_pesanan, id_menu, jumlah_porsi, harga_satuan, subtotal) VALUES (?, ?, ?, ?, ?)"
        );
        foreach ($detailRows as $d) {
            mysqli_stmt_bind_param(
                $stmtDetail,
                "iiiii",
                $idPesanan,
                $d['id_menu'],
                $d['jumlah_porsi'],
                $d['harga_satuan'],
                $d['subtotal']
            );
            if (!mysqli_stmt_execute($stmtDetail)) {
                throw new Exception("Gagal menyimpan rincian menu pesanan.");
            }
        }
        mysqli_stmt_close($stmtDetail);

        mysqli_commit($conn);

        echo json_encode([
            'success'        => true,
            'kode_transaksi' => $kodeTransaksi,
            'total_bayar'    => $totalBayar,
            'items'          => $detailRows
        ]);
    } catch (Exception $e) {
        mysqli_rollback($conn);
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ============================================================
// 2. AMBIL KATALOG MENU TERSEDIA DARI DATABASE
// ============================================================
$daftarMenu = [];
$resultMenu = mysqli_query($conn, "SELECT id_menu, hari, nama_menu, deskripsi, harga, gambar FROM menu WHERE status_menu = 'Tersedia' ORDER BY id_menu ASC");
if ($resultMenu) {
    while ($row = mysqli_fetch_assoc($resultMenu)) {
        $row['id_menu'] = (int)$row['id_menu'];
        $row['harga']   = (int)$row['harga'];
        $daftarMenu[]   = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Si Sedap Catering</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
/* =========================================
   UI/UX REVAMP: TEMA KEMERDEKAAN (FULL-WIDTH VERSION)
   ========================================= */
:root {
  --red: #D32F2F; 
  --red-hover: #B71C1C;
  --red-faded: #EF9A9A; 
  --bg: #ffffff; 
  --fg: #111111; 
  --gray: #f0f0f0;
  box-sizing: border-box;
  padding-top: env(safe-area-inset-top, 0px);
  padding-bottom: env(safe-area-inset-bottom, 0px);
}

* { box-sizing: border-box; }
[hidden] { display: none !important; }
body { margin: 0; background: var(--bg); color: var(--fg); font-family: Poppins, system-ui, sans-serif; line-height: 1.5; }
.wrap { max-width: 1100px; margin: 0 auto; padding: 0 20px; }

/* =========================================
   HEADER & NAVBAR
   ========================================= */
header {
  background: #ffffff;
  position: sticky;
  top: 0;
  z-index: 100;
}
header .wrap { display: flex; align-items: center; gap: 14px; height: 70px; }
.logo-img { width: 45px; height: 45px; object-fit: contain; }
.brand { color: var(--red); font-weight: 800; font-size: 1.4rem; text-decoration: none; letter-spacing: -0.5px; }

.bar { background: var(--red); border-bottom: 4px solid #ffffff; box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
.bar .wrap { display: flex; align-items: center; justify-content: flex-end; gap: 24px; min-height: 54px; flex-wrap: wrap; }
.bar a { color: #ffffff; text-decoration: none; font-weight: 700; font-size: 0.95rem; transition: color 0.2s; }
.bar a:hover { color: #FFEB3B; }

/* =========================================
   1. SCREEN: BERANDA (HERO & ABOUT)
   ========================================= */
.hero { 
  background: var(--red); 
  border-radius: 0 0 40px 40px; 
  margin: 0; 
  padding: 60px 0;
  color: #ffffff;
}
.hero .wrap { display: flex; align-items: center; justify-content: space-between; gap: 40px; flex-wrap: wrap; }
.hero h1 { color: #ffffff; font-size: clamp(2rem, 5vw, 3.2rem); font-weight: 800; margin: 0 0 16px; line-height: 1.2; letter-spacing: -1px; }
.hero h1 span { color: #FFEB3B; }
.hero p { font-weight: 600; margin: 6px 0; color: #ffebee; font-size: 1.1rem; }
.hero small { display: block; margin: 20px 0; font-size: 0.9rem; font-weight: 600; max-width: 480px; color: var(--fg); background: #ffffff; padding: 12px 16px; border-radius: 8px; border-left: 6px solid #FFEB3B; }

.pill { display: inline-block; background: #ffffff; color: var(--red); border: 0; border-radius: 25px; padding: 12px 24px; font: 800 0.9rem Poppins, sans-serif; text-decoration: none; margin-right: 12px; cursor: pointer; transition: 0.2s; }
.pill:hover { background: #FFEB3B; color: #000; transform: translateY(-2px); }
.pill.outline { background: transparent; color: #ffffff; border: 2px solid #ffffff; }
.pill.outline:hover { background: #ffffff; color: var(--red); }

.photo { width: 320px; height: 320px; border-radius: 50%; background: var(--gray); overflow: hidden; display: grid; place-items: center; box-shadow: 0 12px 40px rgba(0,0,0,0.2); border: 8px solid #ffffff; }
.photo img { width: 100%; height: 100%; object-fit: cover; }

h2 { text-align: center; font-weight: 800; font-size: 2rem; color: var(--fg); margin-top: 50px; }

.why { display: flex; justify-content: center; gap: 40px; flex-wrap: wrap; text-align: center; margin: 40px 0 70px; }
.why div { font-size: 1.4rem; font-weight: 800; color: var(--fg); }
.why b { display: grid; place-items: center; width: 120px; height: 120px; border-radius: 50%; background: var(--red); color: #ffffff; font-size: 2.5rem; margin: 0 auto 16px; box-shadow: 0 8px 24px rgba(211, 47, 47, 0.3); }

.about-section { background: var(--red); border-radius: 0; padding: 60px 0; color: #ffffff; text-align: center; }
.about-section h2 { color: #ffffff; margin-top: 0; }
.about-section p { color: #ffebee; font-size: 1.1rem; font-weight: 500; margin: 10px 0; }
.about-section .jam-buka { font-size: 1.3rem; font-weight: 700; color: #FFEB3B; }

/* =========================================
   2. SCREEN: MENU KARTU
   ========================================= */
.tagline { text-align: center; font-weight: 600; font-size: clamp(1rem, 3vw, 1.2rem); max-width: 760px; margin: 40px auto 30px; color: var(--fg); }
.tabs { display: flex; justify-content: center; gap: 12px; flex-wrap: wrap; margin: 30px 0 40px; }
.tabs button { min-width: 110px; background: var(--red-faded); color: #ffffff; border: none; border-radius: 25px; padding: 12px 20px; font: 700 1rem Poppins, sans-serif; cursor: pointer; transition: 0.2s; }
.tabs button.on { background: var(--red); box-shadow: 0 4px 15px rgba(211, 47, 47, 0.4); }

.grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 24px; margin-bottom: 60px; }
.card { background: var(--red); color: #ffffff; border-radius: 16px; box-shadow: 0 6px 20px rgba(0,0,0,0.1); display: flex; flex-direction: column; overflow: hidden; transition: transform 0.2s; }
.card:hover { transform: translateY(-5px); box-shadow: 0 12px 30px rgba(211, 47, 47, 0.3); }
.card .img { width: 100%; height: 180px; background: var(--gray); overflow: hidden; position: relative; }
.card .img img { width: 100%; height: 100%; object-fit: cover; }
.badge-hari { position: absolute; top: 10px; left: 10px; background: rgba(0,0,0,0.65); color: #FFEB3B; font-size: 0.72rem; font-weight: 700; padding: 4px 10px; border-radius: 20px; }
.card-body { padding: 20px; display: flex; flex-direction: column; flex: 1; }
.card h3 { margin: 0 0 8px; font-size: 1.2rem; font-weight: 800; color: #ffffff; }
.card p { margin: 0 0 auto; font-size: 0.85rem; color: #ffebee; padding-bottom: 16px; }
.price { font-weight: 800; font-size: 1.3rem; color: #FFEB3B; margin-bottom: 16px; }

.qty { display: flex; align-items: center; gap: 8px; background: rgba(255,255,255,0.2); padding: 6px; border-radius: 8px; width: fit-content; margin-top: auto; align-self: flex-start; }
.qty button { width: 32px; height: 32px; border: 0; border-radius: 6px; background: #ffffff; color: var(--red); font: 700 1.2rem/1 Poppins, sans-serif; cursor: pointer; display: grid; place-items: center; }
.qty output { min-width: 30px; text-align: center; font-weight: 700; font-size: 1rem; color: #ffffff; }

/* =========================================
   3. SCREEN: FORM PEMESANAN
   ========================================= */
.order-section { padding: 60px 0; }
.order-card { background: var(--red); border-radius: 20px; padding: 40px; box-shadow: 0 10px 40px rgba(211,47,47,0.2); max-width: 800px; margin: 0 auto; color: #ffffff; }
.order-card h2 { text-align: left; font-size: 1.8rem; margin: 0 0 30px; color: #ffffff; }

form { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
label { font-size: 0.9rem; font-weight: 700; color: #ffffff; }
input { display: block; width: 100%; margin-top: 8px; padding: 14px 16px; border: 1px solid #ccc; border-radius: 8px; font: inherit; font-size: 0.95rem; background: #ffffff; color: #000000; transition: 0.2s; }
input:focus { outline: 3px solid #FFEB3B; border-color: #FFEB3B; }
.full { grid-column: 1 / -1; }

.radio { display: flex; gap: 20px; flex-wrap: wrap; margin-top: 8px; }
.radio label { background: #ffffff; padding: 14px 20px; border-radius: 8px; color: #000000; display: flex; align-items: center; gap: 10px; font-size: 0.9rem; cursor: pointer; flex: 1; border: 2px solid #ddd; font-weight: 600; }
.radio label:has(input:checked) { background: #ffebee; border-color: var(--red); color: var(--red); }
.radio input { width: auto; margin: 0; accent-color: var(--red); }

.info-badge { background: #FFF8E1; color: #333333; padding: 14px 18px; border-radius: 8px; border-left: 4px solid #FBC02D; font-size: 0.85rem; font-weight: 500; margin-top: 8px; display: flex; align-items: center; gap: 10px; line-height: 1.4; }
.info-badge span { font-size: 1.4rem; }
.info-badge b { color: var(--red); font-weight: 800; }

.sum { background: #ffffff; padding: 16px 20px; border-radius: 8px; font-weight: 800; font-size: 1rem; border: 1px solid #ccc; border-left: 6px solid var(--red); }
.submit { grid-column: 1 / -1; padding: 16px; border: 0; border-radius: 12px; font: 800 1.1rem Poppins, sans-serif; cursor: pointer; background: #ffffff; color: var(--red); transition: 0.2s; text-transform: uppercase; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
.submit:hover { background: #FFEB3B; color: #000000; transform: translateY(-2px); }
.submit:disabled { opacity: 0.7; cursor: wait; }

/* =========================================
   MODAL NOTA 
   ========================================= */
.modal-overlay { position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0, 0, 0, 0.7); backdrop-filter: blur(4px); display: grid; place-items: center; z-index: 9999; padding: 20px; color: #000; }
.modal-content { background: #fff; width: 100%; max-width: 600px; border-radius: 16px; padding: 30px; max-height: 95vh; overflow-y: auto; box-shadow: 0 20px 50px rgba(0,0,0,0.3); border-top: 6px solid var(--red); }
.modal-title { text-align: center; margin: 0 0 10px; font-size: 1.6rem; font-weight: 800; color: var(--red); }
.modal-header { display: flex; justify-content: space-between; font-weight: 700; font-size: 0.9rem; border-bottom: 2px dashed #ccc; padding-bottom: 15px; margin-bottom: 15px; color: #333; }
.modal-greeting { text-align: center; font-size: 1rem; font-weight: 500; margin-bottom: 20px; color: #222; }
.modal-box { border-radius: 8px; padding: 15px; font-size: 0.95rem; margin-bottom: 20px; background: #f8f9fa; border: 1px solid #ddd; }
.modal-rincian strong { font-size: 1rem; display: block; margin-bottom: 10px; }
.modal-rincian ul { list-style: none; padding: 0; margin: 0 0 20px; font-size: 0.95rem; }
.modal-rincian li { display: flex; justify-content: space-between; margin-bottom: 8px; border-bottom: 1px solid #eee; padding-bottom: 8px; font-weight: 500; }
.modal-total { display: flex; justify-content: space-between; font-size: 1.2rem; font-weight: 800; background: var(--red); color: #ffffff; border-radius: 8px; padding: 15px; margin-bottom: 25px; }
.modal-payment { display: flex; gap: 20px; align-items: center; margin-bottom: 25px; flex-wrap: wrap; }
.qris-img img { width: 160px; border-radius: 8px; border: 1px solid #ddd; }
.bank-info { flex: 1; min-width: 200px; }
.bank-box { border-radius: 8px; padding: 15px; margin-top: 10px; background: #f8f9fa; font-size: 1rem; border: 1px solid #ddd; }
.btn-wa { display: block; width: 100%; background: #25D366; color: #fff; font-weight: 800; font-size: 1.1rem; padding: 15px; border-radius: 8px; border: 0; cursor: pointer; text-align: center; transition: 0.2s; }
.btn-wa:hover { background: #1ebe57; transform: translateY(-2px); }
.btn-close { display: block; width: 100%; background: #e0e0e0; color: #000; font-weight: 700; padding: 12px; border-radius: 8px; border: 0; cursor: pointer; margin-top: 12px; transition: 0.2s; }
.btn-close:hover { background: #cccccc; }

@media(max-width:768px){
  .hero .wrap { justify-content: center; text-align: center; }
  .hero small { margin: 20px auto; }
  form { grid-template-columns: 1fr; }
  .order-card { padding: 24px; }
  .modal-payment { flex-direction: column; text-align: center; }
}
</style>
</head>
<body>
<header>
  <div class="wrap">
    <img src="logo-website.png" alt="Logo Si Sedap" class="logo-img" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0NSIgaGVpZ2h0PSI0NSI+PHJlY3Qgd2lkdGg9IjQ1IiBoZWlnaHQ9IjQ1IiBmaWxsPSIjZDMyZjJmIi8+PC9zdmc+'">
    <a class="brand" href="#beranda">SI SEDAP</a>
  </div>
</header>
<div class="bar"><div class="wrap">
  <a href="#beranda">Beranda</a><a href="#tentang">Tentang Kami</a><a href="#pesan">Menu &amp; Pesan</a>
</div></div>

<!-- =========================================
     1. SCREEN: BERANDA
     ========================================= -->
<main id="beranda">
  <section class="hero"><div class="wrap">
    <div>
      <h1>KATERING HARIAN<br><span>SI SEDAP</span></h1>
      <p>Repot, Tidak Sempat Masak?</p>
      <p>Bisa Masak Tapi Gak Yakin Enak?</p>
      <small>Serahkan ke ahlinya. Si SEDAP Catering siap kirim pagi, siang dan sore ke rumah Anda GRATIS..!</small>
      <button class="pill" onclick="document.getElementById('kenapa').scrollIntoView({behavior:'smooth'})">SELENGKAPNYA</button>
      <a class="pill outline" href="#pesan">PESAN SEKARANG</a>
    </div>
    <div class="photo">
      <img src="hero-ayam.png" alt="Katering Si Sedap" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIzMjAiIGhlaWdodD0iMzIwIj48cmVjdCB3aWR0aD0iMzIwIiBoZWlnaHQ9IjMyMCIgZmlsbD0iI2QzMmYyZiIvPjwvc3ZnPg=='">
    </div>
  </div></section>

  <section class="wrap" id="kenapa">
    <h2>KENAPA PILIH SI SEDAP?</h2>
    <div class="why"><div><b>01</b>SEDAP</div><div><b>02</b>CEPAT</div><div><b>03</b>SEHAT</div></div>
  </section>

  <section class="about-section" id="tentang">
    <div class="wrap">
      <h2>ABOUT US</h2>
      <p class="jam-buka">🕒 Buka tiap hari (06.00 - 20.00 WIB)</p>
      <p>📷 @cateringsisedap &nbsp; | &nbsp; ✉️ abcsysis0pskp@gmail.com &nbsp; | &nbsp; 📞 081266550063</p>
    </div>
  </section>
</main>

<!-- =========================================
     2. SCREEN: MENU & PESAN
     ========================================= -->
<main id="pesan" hidden>
  <section class="wrap">
    <p class="tagline">Tersedia Berbagai Macam Menu Pilihan Khas Nusantara Yang Cocok Dengan Selera Anda Setiap Minggunya!</p>
    <div class="tabs" id="tabs"></div>
    <div class="grid" id="grid"></div>
  </section>

  <!-- =========================================
       3. SCREEN: FORM DATA DIRI
       ========================================= -->
  <section class="order-section"><div class="wrap">
    <div class="order-card">
      <h2>Lengkapi Data Pengiriman</h2>
      <form id="f">
        <label>Nama Lengkap<input name="nama" placeholder="Cth: Budi Santoso" required></label>
        <label>No. WhatsApp Aktif<input name="wa" type="tel" placeholder="081234567890" required pattern="[0-9+ ]{9,16}"></label>
        
        <label class="full">Tanggal Pengiriman / Pengambilan<input name="tgl" type="date" required id="input-tgl"></label>
        
        <div class="full">
          <label>Waktu Pengiriman</label>
          <div class="info-badge">
            <span>⏰</span>
            <div><b>Jam Operasional: 06:00 – 17:00 WIB</b><br>Konfirmasi waktu pasti pengiriman/pengambilan disepakati via WhatsApp.</div>
          </div>
        </div>

        <div class="full">
          <label>Metode Pemesanan</label>
          <div class="radio">
            <label><input type="radio" name="metode" value="Diantar" checked> Diantar Kurir</label>
            <label><input type="radio" name="metode" value="Ambil Sendiri"> Ambil Sendiri</label>
          </div>
        </div>

        <label class="full">Alamat Lengkap (Jika Diantar)<input name="alamat" placeholder="Jl. Melati No. 12, Kos Putra Sejahtera Kamar B4"></label>
        
        <div class="full sum" id="sum"><span style="color: #000000;">Belum ada menu dipilih</span></div>
        <button class="submit" id="btn-submit">Kirim Pesanan</button>
      </form>
    </div>
  </div></section>
</main>

<!-- =========================================
     MODAL NOTA
     ========================================= -->
<div id="modal-nota" class="modal-overlay" hidden>
  <div class="modal-content">
    <h2 class="modal-title">KATERING SI SEDAP</h2>
    <div class="modal-header">
      <span>Nota Digital Pre-Order</span>
      <span id="nota-id">ID: TRX-XXXX</span>
    </div>

    <div class="modal-greeting">
      Terima kasih <b id="nota-nama-title"></b> telah memesan!<br>
      Pesanan Anda telah berhasil dicatat ke database sistem.<br><br>
      Silakan selesaikan pembayaran untuk rincian berikut:
    </div>

    <div class="modal-box">
      Pemesan: <strong id="nota-nama"></strong> (<span id="nota-wa"></span>)<br>
      Jadwal: <strong id="nota-waktu"></strong><br> 
      Metode: <strong id="nota-metode"></strong>
    </div>

    <div class="modal-rincian">
      <strong>Rincian Pesanan:</strong>
      <ul id="nota-items"></ul>
    </div>

    <div class="modal-total">
      <span>Total Pembayaran</span>
      <strong id="nota-total-harga"></strong>
    </div>

    <div class="modal-payment">
      <div class="qris-img">
        <img src="Qris.png" alt="Scan QRIS" onerror="this.style.display='none'">
      </div>
      <div class="bank-info">
        <strong>Transfer Bank:</strong>
        <div class="bank-box">
          <strong>Bank BTN: 123-456-7890</strong><br>
          a.n. KATERING MASAKAN SI SEDAP
        </div>
      </div>
    </div>

    <button type="button" id="btn-wa" class="btn-wa">Kirim Bukti &amp; Konfirmasi ke WhatsApp</button>
    <button type="button" id="btn-close" class="btn-close">Tutup &amp; Kembali</button>
  </div>
</div>

<script>
// Data menu langsung dari MySQL (tabel `menu`)
const DB_MENUS = <?= json_encode($daftarMenu, JSON_UNESCAPED_UNICODE); ?>;

// Penyesuaian nama gambar bawaan SQL agar cocok dengan aset lokal jika file belum di-upload
const IMG_FALLBACK = {
  "ayam_bakar.jpg": "nasi-ayam-bakar-madu.png",
  "rawon_daging.jpg": "nasi-rawon.png",
  "ikan_matah.jpg": "nasi-goreng.png"
};

function detectCategory(nama) {
  const lower = nama.toLowerCase();
  if (lower.includes("nasi")) return "Nasi";
  if (lower.includes("mie")) return "Mie";
  if (lower.includes("es ") || lower.includes("teh") || lower.includes("jeruk") || lower.includes("jus") || lower.includes("minum")) return "Minuman";
  return "Lainnya";
}

const rp = n => "Rp " + Number(n).toLocaleString("id-ID");
const $ = id => document.getElementById(id);
const qty = {}; // key: id_menu
let tab = "Semua";

// Set tanggal minimum hari ini
$("input-tgl").min = new Date().toISOString().split("T")[0];

function escapeHtml(str) {
  return String(str).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
}

function render() {
  const categories = ["Semua", "Nasi", "Mie", "Minuman", "Lainnya"];
  $("tabs").innerHTML = categories.map(t => `<button type="button" class="${t===tab?"on":""}" data-t="${t}">${t}</button>`).join("");

  const filtered = tab === "Semua"
    ? DB_MENUS
    : DB_MENUS.filter(m => detectCategory(m.nama_menu) === tab);

  if (filtered.length === 0) {
    $("grid").innerHTML = `<p style="grid-column:1/-1;text-align:center;color:#666;padding:30px 0;">Belum ada menu tersedia pada kategori <b>${escapeHtml(tab)}</b>.</p>`;
    return;
  }

  $("grid").innerHTML = filtered.map(m => {
    const fallbackSrc = IMG_FALLBACK[m.gambar] || "";
    return `
      <div class="card">
        <div class="img">
          <span class="badge-hari">${escapeHtml(m.hari || 'Setiap Hari')}</span>
          <img src="${escapeHtml(m.gambar)}" alt="${escapeHtml(m.nama_menu)}"
               onerror="if('${fallbackSrc}' && !this.dataset.tried){this.dataset.tried='1';this.src='${fallbackSrc}';}else{this.parentElement.style.background='#b71c1c';this.style.display='none';}">
        </div>
        <div class="card-body">
          <h3>${escapeHtml(m.nama_menu)}</h3>
          <p>${escapeHtml(m.deskripsi)}</p>
          <div class="price">${rp(m.harga)}</div>
          <div class="qty">
            <button type="button" data-id="${m.id_menu}" data-d="-1" aria-label="Kurangi">−</button>
            <output>${qty[m.id_menu] || 0}</output>
            <button type="button" data-id="${m.id_menu}" data-d="1" aria-label="Tambah">+</button>
          </div>
        </div>
      </div>`;
  }).join("");
}

function total() {
  const items = DB_MENUS.filter(m => (qty[m.id_menu] || 0) > 0);
  return {
    items,
    sum: items.reduce((s, m) => s + m.harga * qty[m.id_menu], 0)
  };
}

function updateSum() {
  const { items, sum } = total();
  if (items.length > 0) {
    const rincian = items.map(m => qty[m.id_menu] + "x " + m.nama_menu).join(", ");
    $("sum").innerHTML = `<span style="color: var(--red);">${escapeHtml(rincian)}</span> <span style="color: #000000;">| Total Pembayaran: ${rp(sum)}</span>`;
  } else {
    $("sum").innerHTML = `<span style="color: #000000;">Belum ada menu dipilih</span>`;
  }
}

document.addEventListener("click", e => {
  const b = e.target.closest("button");
  if (!b) return;
  if (b.dataset.t) { tab = b.dataset.t; render(); }
  if (b.dataset.id) {
    const id = Number(b.dataset.id);
    qty[id] = Math.max(0, (qty[id] || 0) + Number(b.dataset.d));
    b.parentElement.querySelector("output").textContent = qty[id];
    updateSum();
  }
});

let waTextDraft = "";

$("f").addEventListener("submit", async e => {
  e.preventDefault();
  const { items } = total();
  if (!items.length) return alert("Pilih menu makanan/minuman terlebih dahulu.");

  const f = new FormData(e.target);
  const btn = $("btn-submit");
  btn.disabled = true;
  btn.textContent = "Menyimpan Pesanan...";

  const payload = {
    nama: f.get("nama"),
    wa: f.get("wa"),
    tgl: f.get("tgl"),
    metode: f.get("metode"),
    alamat: f.get("alamat"),
    items: items.map(m => ({ id_menu: m.id_menu, qty: qty[m.id_menu] }))
  };

  try {
    const res = await fetch("index.php?action=order", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify(payload)
    });
    const data = await res.json();

    if (!res.ok || !data.success) {
      throw new Error(data.message || "Terjadi kesalahan saat menyimpan pesanan.");
    }

    const idNota = `ID: ${data.kode_transaksi}`;
    $("nota-id").textContent = idNota;
    $("nota-nama-title").textContent = payload.nama;
    $("nota-nama").textContent = payload.nama;
    $("nota-wa").textContent = payload.wa;

    const tglInput = new Date(payload.tgl + "T00:00:00");
    const tglFormat = tglInput.toLocaleDateString("id-ID", { day: "numeric", month: "short", year: "numeric" });

    $("nota-waktu").textContent = `${tglFormat} (Waktu konfirmasi via WA)`;
    $("nota-metode").textContent = payload.metode === "Diantar" ? "Diantar Kurir" : "Ambil Sendiri";

    $("nota-items").innerHTML = data.items.map(d =>
      `<li><span>&bull; ${escapeHtml(d.nama_menu)} (${d.jumlah_porsi}x)</span> <span>${rp(d.subtotal)}</span></li>`
    ).join("");
    $("nota-total-harga").textContent = rp(data.total_bayar);

    const metodeKet = payload.metode === "Diantar" ? "Diantarkan oleh kurir katering" : "Ambil sendiri di lokasi katering";
    waTextDraft = `Halo Admin Si Sedap, saya ingin mengkonfirmasi pesanan dan pembayaran dengan ${idNota}:\n\nRincian Pesanan:\n${data.items.map(d => `- ${d.jumlah_porsi}x ${d.nama_menu}`).join("\n")}\n*Total Biaya: ${rp(data.total_bayar)}*\n\nData Pemesan:\nNama: ${payload.nama}\nWA: ${payload.wa}\nTanggal Pengiriman: ${tglFormat}\nMetode: ${metodeKet}\nAlamat: ${payload.alamat || "-"}\n\n*Saya ingin mendiskusikan jam pasti pengiriman. Berikut saya lampirkan juga bukti pembayarannya.*`;

    // Reset keranjang setelah sukses masuk database
    Object.keys(qty).forEach(k => delete qty[k]);
    render();
    updateSum();
    e.target.reset();
    $("input-tgl").min = new Date().toISOString().split("T")[0];

    $("modal-nota").hidden = false;
  } catch (err) {
    alert("Gagal menyimpan pesanan: " + err.message);
  } finally {
    btn.disabled = false;
    btn.textContent = "Kirim Pesanan";
  }
});

$("btn-wa").addEventListener("click", () => {
  window.open("https://wa.me/6285879726371?text=" + encodeURIComponent(waTextDraft), "_blank");
});

$("btn-close").addEventListener("click", () => {
  $("modal-nota").hidden = true;
});

function route() {
  const pesan = location.hash === "#pesan";
  $("pesan").hidden = !pesan;
  $("beranda").hidden = pesan;
  if (location.hash === "#tentang") $("tentang").scrollIntoView();
  else scrollTo(0, 0);
}
addEventListener("hashchange", route);
render();
route();
</script>
</body>
</html>