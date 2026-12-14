<?php
session_start();
require_once 'koneksi.php';

// ============================================================
// HELPER: AMBIL OPSI ENUM DARI KOLOM DATABASE SECARA DINAMIS
// ============================================================
function getEnumValues($conn, $table, $column, $fallback = []) {
    $res = mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE '$column'");
    if ($res && ($row = mysqli_fetch_assoc($res))) {
        if (preg_match("/^enum\((.*)\)$/", $row['Type'], $matches)) {
            $vals = [];
            foreach (explode(',', $matches[1]) as $v) {
                $vals[] = trim($v, " '\"");
            }
            if (!empty($vals)) return $vals;
        }
    }
    return $fallback;
}

$statusPesananOptions = getEnumValues($conn, 'pesanan', 'status_pesanan', [
    'Menunggu Pembayaran',
    'Dikonfirmasi / Masuk Dapur',
    'Diproses',
    'Dikirim',
    'Selesai',
    'Dibatalkan'
]);

$statusMenuOptions = getEnumValues($conn, 'menu', 'status_menu', ['Tersedia', 'Habis']);

// ============================================================
// 1. PROSES LOGIN & LOGOUT
// ============================================================
$loginError = '';

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_unset();
    session_destroy();
    header("Location: admin.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $user = trim($_POST['username'] ?? '');
    $pass = $_POST['password'] ?? '';

    $stmt = mysqli_prepare($conn, "SELECT id_admin, username, password FROM admin WHERE username = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, "s", $user);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $adminRow = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);

    if ($adminRow && (password_verify($pass, $adminRow['password']) || $pass === $adminRow['password'])) {
        $_SESSION['admin_id'] = $adminRow['id_admin'];
        $_SESSION['admin_username'] = $adminRow['username'];
        header("Location: admin.php");
        exit;
    } else {
        $loginError = "Username atau password salah!";
    }
}

$isLoggedIn = isset($_SESSION['admin_id']);

// ============================================================
// 2. ENDPOINT AJAX (UPDATE STATUS PESANAN & CRUD MENU)
// ============================================================
if ($isLoggedIn && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    $api = $_GET['api'];

    // A. Update Status Pesanan
    if ($api === 'update_order_status') {
        $payload = json_decode(file_get_contents('php://input'), true);
        $idPesanan = (int)($payload['id_pesanan'] ?? 0);
        $statusBaru = trim($payload['status_pesanan'] ?? '');

        if ($idPesanan <= 0 || !in_array($statusBaru, $statusPesananOptions, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Data status pesanan tidak valid.']);
            exit;
        }

        $stmt = mysqli_prepare($conn, "UPDATE pesanan SET status_pesanan = ? WHERE id_pesanan = ?");
        mysqli_stmt_bind_param($stmt, "si", $statusBaru, $idPesanan);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        echo json_encode(['success' => $ok]);
        exit;
    }

    // B. Hapus Pesanan
    if ($api === 'delete_order') {
        $payload = json_decode(file_get_contents('php://input'), true);
        $idPesanan = (int)($payload['id_pesanan'] ?? 0);

        if ($idPesanan <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'ID pesanan tidak valid.']);
            exit;
        }

        mysqli_begin_transaction($conn);
        try {
            $stmt1 = mysqli_prepare($conn, "DELETE FROM detail_pesanan WHERE id_pesanan = ?");
            mysqli_stmt_bind_param($stmt1, "i", $idPesanan);
            mysqli_stmt_execute($stmt1);
            mysqli_stmt_close($stmt1);

            $stmt2 = mysqli_prepare($conn, "DELETE FROM pesanan WHERE id_pesanan = ?");
            mysqli_stmt_bind_param($stmt2, "i", $idPesanan);
            mysqli_stmt_execute($stmt2);
            mysqli_stmt_close($stmt2);

            mysqli_commit($conn);
            echo json_encode(['success' => true]);
        } catch (Exception $e) {
            mysqli_rollback($conn);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Gagal menghapus pesanan.']);
        }
        exit;
    }

    // C. Tambah / Edit Menu (Multipart FormData + Upload Gambar)
    if ($api === 'save_menu') {
        $idMenu     = (int)($_POST['id_menu'] ?? 0);
        $namaMenu   = trim($_POST['nama_menu'] ?? '');
        $hari       = trim($_POST['hari'] ?? 'Setiap Hari');
        $deskripsi  = trim($_POST['deskripsi'] ?? '');
        $harga      = (int)($_POST['harga'] ?? 0);
        $statusMenu = in_array($_POST['status_menu'] ?? '', $statusMenuOptions, true) ? $_POST['status_menu'] : 'Tersedia';
        $gambarLama = trim($_POST['gambar_lama'] ?? 'logo-website.png');

        if ($namaMenu === '' || $deskripsi === '' || $harga <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Nama menu, deskripsi, dan harga wajib diisi dengan benar.']);
            exit;
        }

        $namaFileGambar = $gambarLama !== '' ? $gambarLama : 'logo-website.png';

        // Cek jika admin mengunggah file gambar baru
        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
            $allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
            if (!in_array($ext, $allowedExt, true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Format gambar harus JPG, PNG, atau WEBP.']);
                exit;
            }
            $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($namaMenu));
            $namaFileGambar = 'menu-' . trim($slug, '-') . '-' . time() . '.' . $ext;
            $tujuan = __DIR__ . DIRECTORY_SEPARATOR . $namaFileGambar;

            if (!move_uploaded_file($_FILES['foto']['tmp_name'], $tujuan)) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Gagal menyimpan file gambar ke folder server.']);
                exit;
            }
        }

        if ($idMenu > 0) {
            $stmt = mysqli_prepare($conn, "UPDATE menu SET hari = ?, nama_menu = ?, deskripsi = ?, harga = ?, gambar = ?, status_menu = ? WHERE id_menu = ?");
            mysqli_stmt_bind_param($stmt, "sssissi", $hari, $namaMenu, $deskripsi, $harga, $namaFileGambar, $statusMenu, $idMenu);
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO menu (hari, nama_menu, deskripsi, harga, gambar, status_menu) VALUES (?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, "sssiss", $hari, $namaMenu, $deskripsi, $harga, $namaFileGambar, $statusMenu);
        }

        if (mysqli_stmt_execute($stmt)) {
            mysqli_stmt_close($stmt);
            echo json_encode(['success' => true]);
        } else {
            $err = mysqli_error($conn);
            mysqli_stmt_close($stmt);
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan menu: ' . $err]);
        }
        exit;
    }

    // D. Hapus Menu
    if ($api === 'delete_menu') {
        $payload = json_decode(file_get_contents('php://input'), true);
        $idMenu = (int)($payload['id_menu'] ?? 0);

        if ($idMenu <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'ID menu tidak valid.']);
            exit;
        }

        // Cek apakah menu pernah dipesan di detail_pesanan agar tidak melanggar Foreign Key
        $cek = mysqli_prepare($conn, "SELECT COUNT(*) AS jml FROM detail_pesanan WHERE id_menu = ?");
        mysqli_stmt_bind_param($cek, "i", $idMenu);
        mysqli_stmt_execute($cek);
        $rCek = mysqli_fetch_assoc(mysqli_stmt_get_result($cek));
        mysqli_stmt_close($cek);

        if ((int)$rCek['jml'] > 0) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Menu ini sudah ada di riwayat pesanan pelanggan. Ubah statusnya menjadi "Habis" lewat tombol Edit agar tidak tampil di halaman pelanggan.'
            ]);
            exit;
        }

        $stmt = mysqli_prepare($conn, "DELETE FROM menu WHERE id_menu = ?");
        mysqli_stmt_bind_param($stmt, "i", $idMenu);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        echo json_encode(['success' => $ok]);
        exit;
    }
}

// ============================================================
// 3. AMBIL DATA UNTUK DASHBOARD & KELOLA MENU (JIKA SUDAH LOGIN)
// ============================================================
$menus = [];
$orders = [];
$kitchenSummary = [];
$totalPesananAktif = 0;
$totalOmzet = 0;

if ($isLoggedIn) {
    // Ambil semua menu
    $resMenu = mysqli_query($conn, "SELECT id_menu, hari, nama_menu, deskripsi, harga, gambar, status_menu FROM menu ORDER BY id_menu ASC");
    if ($resMenu) {
        while ($row = mysqli_fetch_assoc($resMenu)) {
            $row['id_menu'] = (int)$row['id_menu'];
            $row['harga']   = (int)$row['harga'];
            $menus[] = $row;
        }
    }

    // Ambil semua pesanan terbaru
    $resOrder = mysqli_query($conn, "SELECT * FROM pesanan ORDER BY id_pesanan DESC");
    if ($resOrder) {
        while ($row = mysqli_fetch_assoc($resOrder)) {
            $row['id_pesanan']  = (int)$row['id_pesanan'];
            $row['total_bayar'] = (int)$row['total_bayar'];
            $orders[] = $row;

            if ($row['status_pesanan'] !== 'Dibatalkan') {
                $totalPesananAktif++;
                $totalOmzet += $row['total_bayar'];
            }
        }
    }

    // Ambil rekap porsi dapur dari detail_pesanan (kecuali yang dibatalkan)
    $sqlKitchen = "
        SELECT m.nama_menu, SUM(dp.jumlah_porsi) AS total_porsi
        FROM detail_pesanan dp
        JOIN pesanan p ON dp.id_pesanan = p.id_pesanan
        JOIN menu m ON dp.id_menu = m.id_menu
        WHERE p.status_pesanan != 'Dibatalkan'
        GROUP BY dp.id_menu, m.nama_menu
        ORDER BY total_porsi DESC
    ";
    $resKitchen = mysqli_query($conn, $sqlKitchen);
    if ($resKitchen) {
        while ($row = mysqli_fetch_assoc($resKitchen)) {
            $kitchenSummary[] = [
                'nama_menu'   => $row['nama_menu'],
                'total_porsi' => (int)$row['total_porsi']
            ];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Si Sedap Katering</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        /* =========================================
           VARIABEL & GLOBAL STYLES (TEMA KEMERDEKAAN)
           ========================================= */
        :root {
            --red: #D32F2F; 
            --red-hover: #B71C1C;
            --yellow: #FFEB3B; 
            --bg: #ffffff; 
            --fg: #111111; 
            --gray: #f0f0f0;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Poppins', sans-serif; }
        body { background-color: var(--bg); color: var(--fg); line-height: 1.5; }
        .hidden { display: none !important; }
        button { cursor: pointer; font-family: 'Poppins', sans-serif; transition: 0.2s; }
        
        .container { max-width: 1100px; margin: 0 auto; padding: 0 20px; }

        /* =========================================
           HEADER GLOBAL
           ========================================= */
        header { background: #ffffff; position: sticky; top: 0; z-index: 100; border-bottom: 1px solid #eee; }
        header .container { display: flex; align-items: center; justify-content: space-between; height: 70px; }
        .header-left { display: flex; align-items: center; gap: 14px; }
        .logo-img { width: 45px; height: 45px; object-fit: contain; }
        .brand { color: var(--red); font-weight: 800; font-size: 1.4rem; text-decoration: none; letter-spacing: -0.5px; }
        .link-pelanggan { font-size: 0.85rem; font-weight: 700; color: var(--red); text-decoration: none; border: 2px solid var(--red); padding: 6px 14px; border-radius: 20px; }
        .link-pelanggan:hover { background: var(--red); color: #fff; }

        /* =========================================
           BAR NAVIGASI MERAH
           ========================================= */
        .red-bar { background: var(--red); border-bottom: 4px solid #ffffff; box-shadow: 0 4px 10px rgba(0,0,0,0.05); }
        .red-bar .container { display: flex; align-items: center; justify-content: space-between; min-height: 60px; flex-wrap: wrap; gap: 15px; padding-top: 10px; padding-bottom: 10px; }
        .red-bar h2 { color: #ffffff; font-size: 1.2rem; font-weight: 700; margin: 0; }
        
        .btn-bar { background: transparent; color: #ffffff; border: 2px solid #ffffff; border-radius: 25px; padding: 8px 20px; font-weight: 700; font-size: 0.9rem; text-decoration: none; display: inline-block; }
        .btn-bar:hover { background: #ffffff; color: var(--red); }
        .btn-bar.primary { background: var(--yellow); color: #000; border-color: var(--yellow); }
        .btn-bar.primary:hover { transform: translateY(-2px); box-shadow: 0 4px 10px rgba(0,0,0,0.2); }

        /* =========================================
           FORM INPUT STYLES
           ========================================= */
        label { display: block; font-size: 0.9rem; font-weight: 700; color: #ffffff; margin-top: 15px; }
        input, textarea, select.form-select { width: 100%; padding: 12px 16px; margin-top: 8px; border: 1px solid #ccc; border-radius: 8px; font-size: 0.95rem; background: #ffffff; color: #000000; outline: none; transition: 0.2s; font-family: 'Poppins', sans-serif; }
        input:focus, textarea:focus, select.form-select:focus { outline: 3px solid var(--yellow); border-color: var(--yellow); }

        /* =========================================
           1. SCREEN: LOGIN
           ========================================= */
        #login-screen { min-height: calc(100vh - 70px); display: flex; justify-content: center; align-items: center; padding: 20px; }
        .login-card { background: var(--red); padding: 40px; border-radius: 20px; width: 100%; max-width: 400px; text-align: center; color: #ffffff; box-shadow: 0 10px 40px rgba(211,47,47,0.2); }
        .login-card h2 { margin: 0 0 20px; font-size: 1.6rem; font-weight: 800; }
        .login-card div { text-align: left; }
        .login-error { background: #FFF8E1; color: #B71C1C; padding: 10px 14px; border-radius: 8px; font-size: 0.85rem; font-weight: 700; margin-bottom: 12px; border-left: 4px solid var(--yellow); }
        .btn-login { background: #ffffff; color: var(--red); padding: 14px; font-size: 1.1rem; font-weight: 800; margin-top: 30px; width: 100%; border: none; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .btn-login:hover { background: var(--yellow); color: #000000; transform: translateY(-2px); }

        /* =========================================
           2. SCREEN: DASHBOARD
           ========================================= */
        .dashboard-content { padding: 40px 0; }
        .section-card { background: var(--red); color: #ffffff; padding: 30px; border-radius: 20px; margin-bottom: 25px; box-shadow: 0 8px 25px rgba(211,47,47,0.15); }
        .section-card h2 { margin: 0 0 12px; font-size: 1.4rem; font-weight: 800; }
        .section-card p.sub { color: #ffebee; font-size: 0.95rem; margin: 0 0 16px; }
        
        .section-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; margin-bottom: 10px; }
        .section-header h2 { margin: 0; }
        .btn-edit-menu-dashboard { background: #ffffff; color: var(--red); padding: 10px 20px; font-size: 0.95rem; font-weight: 800; border: none; border-radius: 25px; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
        .btn-edit-menu-dashboard:hover { background: var(--yellow); color: #000000; transform: translateY(-2px); }

        /* Kitchen Summary Grid */
        .summary-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 18px; }
        .stat-box { background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.25); border-radius: 12px; padding: 14px 18px; }
        .stat-box span { display: block; font-size: 0.8rem; color: #ffebee; font-weight: 600; }
        .stat-box strong { font-size: 1.4rem; color: var(--yellow); font-weight: 800; }

        .kitchen-pills { display: flex; flex-wrap: wrap; gap: 10px; }
        .kitchen-pill { background: #ffffff; color: #111111; padding: 8px 16px; border-radius: 10px; font-size: 0.9rem; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .kitchen-pill b { background: var(--red); color: #ffffff; padding: 2px 9px; border-radius: 20px; font-size: 0.8rem; }

        /* Tabel Pesanan di Dashboard */
        .table-wrap { background: #ffffff; color: #111111; border-radius: 12px; overflow-x: auto; margin-top: 12px; }
        table.order-table { width: 100%; border-collapse: collapse; font-size: 0.86rem; min-width: 780px; }
        table.order-table th { background: #f8f8f8; color: var(--red); font-weight: 800; text-align: left; padding: 12px 14px; border-bottom: 2px solid #eee; }
        table.order-table td { padding: 12px 14px; border-bottom: 1px solid #eee; vertical-align: top; }
        table.order-table tr:last-child td { border-bottom: none; }
        .trx-code { font-weight: 800; color: var(--red); display: block; }
        .wa-link { color: #1ebe57; font-weight: 700; text-decoration: none; font-size: 0.8rem; }
        .wa-link:hover { text-decoration: underline; }
        .status-select { padding: 6px 10px; border-radius: 8px; border: 2px solid #ddd; font-weight: 700; font-size: 0.8rem; cursor: pointer; background: #fff; color: #111; }
        .status-select:focus { border-color: var(--red); outline: none; }
        .btn-del-order { background: #ffebee; color: var(--red); border: none; border-radius: 6px; padding: 6px 10px; font-size: 0.78rem; font-weight: 700; margin-top: 6px; display: inline-block; }
        .btn-del-order:hover { background: var(--red); color: #fff; }

        /* =========================================
           3. SCREEN: KELOLA MENU (DAFTAR)
           ========================================= */
        .menu-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 24px; padding: 40px 0; }
        .menu-item { background: var(--red); color: #ffffff; padding: 20px; border-radius: 16px; box-shadow: 0 6px 20px rgba(0,0,0,0.1); display: flex; flex-direction: column; position: relative; transition: 0.2s; }
        .menu-item:hover { transform: translateY(-5px); box-shadow: 0 12px 30px rgba(211, 47, 47, 0.3); }
        .menu-item img { width: 100%; height: 165px; object-fit: cover; border-radius: 10px; background: var(--gray); margin-bottom: 14px; }
        .menu-badges { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 8px; }
        .badge-tag { font-size: 0.72rem; font-weight: 700; padding: 3px 10px; border-radius: 20px; background: rgba(0,0,0,0.3); color: #fff; }
        .badge-status-ok { background: #E8F5E9; color: #1B5E20; }
        .badge-status-habis { background: #333333; color: #FFEB3B; }
        .menu-item h3 { font-size: 1.15rem; font-weight: 800; margin: 0 0 6px; }
        .menu-item p.desc { font-size: 0.85rem; color: #ffebee; margin: 0 0 15px; flex: 1; }
        .menu-item p.price { font-weight: 800; font-size: 1.25rem; color: var(--yellow); margin: 0; }
        
        .menu-actions { position: absolute; top: 28px; right: 28px; display: flex; gap: 8px; z-index: 2; }
        .menu-actions button { width: auto; min-width: 38px; height: 34px; padding: 0 10px; border: none; border-radius: 6px; background: #ffffff; color: var(--red); font-weight: 700; font-size: 0.82rem; cursor: pointer; display: grid; place-items: center; box-shadow: 0 4px 10px rgba(0,0,0,0.25); }
        .menu-actions button:hover { background: var(--yellow); color: #000000; }
        .btn-delete-small { color: #333333 !important; }

        /* =========================================
           4. SCREEN: FORM TAMBAH/EDIT MENU
           ========================================= */
        .form-wrapper { padding: 40px 0; }
        .form-container { max-width: 600px; margin: 0 auto; background: var(--red); padding: 40px; border-radius: 20px; box-shadow: 0 10px 40px rgba(211,47,47,0.2); color: #ffffff; }
        .img-placeholder { width: 170px; height: 170px; background: #ffffff; color: var(--red); margin: 0 auto 14px auto; display: flex; flex-direction: column; justify-content: center; align-items: center; border-radius: 12px; font-size: 0.85rem; font-weight: 700; text-align: center; border: 2px dashed #ccc; line-height: 1.4; overflow: hidden; cursor: pointer; }
        .img-placeholder img { width: 100%; height: 100%; object-fit: cover; }
        
        .form-actions { display: flex; justify-content: flex-end; gap: 15px; margin-top: 30px; }
        .btn-save { background: #ffffff; color: var(--red); padding: 14px 30px; border: none; border-radius: 12px; font-weight: 800; font-size: 1.05rem; text-transform: uppercase; box-shadow: 0 4px 12px rgba(0,0,0,0.1); }
        .btn-save:hover { background: var(--yellow); color: #000000; transform: translateY(-2px); }
        .btn-save:disabled { opacity: 0.7; cursor: wait; }
        .btn-delete-large { background: #333333; color: #ffffff; padding: 14px 26px; border: none; border-radius: 12px; font-weight: 700; font-size: 1rem; }
        .btn-delete-large:hover { background: #000000; }
    </style>
</head>
<body>

    <!-- HEADER GLOBAL -->
    <header>
        <div class="container">
            <div class="header-left">
                <img src="logo-website.png" alt="Logo Si Sedap" class="logo-img" onerror="this.src='data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSI0NSIgaGVpZ2h0PSI0NSI+PHJlY3Qgd2lkdGg9IjQ1IiBoZWlnaHQ9IjQ1IiBmaWxsPSIjZDMyZjJmIi8+PC9zdmc+'">
                <a class="brand" href="admin.php">ADMIN SI SEDAP</a>
            </div>
            <a href="index.php" target="_blank" class="link-pelanggan">Lihat Web Pelanggan &rarr;</a>
        </div>
    </header>

<?php if (!$isLoggedIn): ?>
    <!-- =========================================
         1. SCREEN: LOGIN
         ========================================= -->
    <main id="login-screen">
        <form method="POST" action="admin.php" class="login-card">
            <h2>Login Admin Katering</h2>
            <?php if ($loginError !== ''): ?>
                <div class="login-error"><?= htmlspecialchars($loginError) ?></div>
            <?php endif; ?>
            <div>
                <input type="hidden" name="action" value="login">
                <label>Username</label>
                <input type="text" name="username" placeholder="Masukkan username (admin)" required autofocus>
                
                <label>Password</label>
                <input type="password" name="password" placeholder="Masukkan password (admin123)" required>
            </div>
            <button type="submit" class="btn-login">LOGIN</button>
        </form>
    </main>

<?php else: ?>
    <!-- =========================================
         2. SCREEN: DASHBOARD
         ========================================= -->
    <main id="dashboard-screen">
        <div class="red-bar">
            <div class="container">
                <h2>Dashboard Admin Katering (Halo, <?= htmlspecialchars($_SESSION['admin_username']) ?>)</h2>
                <a class="btn-bar" href="admin.php?action=logout">Logout</a>
            </div>
        </div>

        <div class="container dashboard-content">
            <!-- CARD 1: KITCHEN SUMMARY -->
            <div class="section-card">
                <h2>Kitchen Summary (Ringkasan Dapur)</h2>
                <p class="sub">Rekap total porsi masakan dari seluruh pesanan aktif (tidak termasuk yang dibatalkan):</p>
                
                <div class="summary-stats">
                    <div class="stat-box">
                        <span>Total Pesanan Aktif</span>
                        <strong><?= $totalPesananAktif ?> Pesanan</strong>
                    </div>
                    <div class="stat-box">
                        <span>Total Estimasi Pemasukan</span>
                        <strong>Rp <?= number_format($totalOmzet, 0, ',', '.') ?></strong>
                    </div>
                </div>

                <?php if (empty($kitchenSummary)): ?>
                    <p style="color:#ffebee;font-size:0.9rem;">Belum ada porsi masakan yang perlu disiapkan.</p>
                <?php else: ?>
                    <div class="kitchen-pills">
                        <?php foreach ($kitchenSummary as $ks): ?>
                            <div class="kitchen-pill">
                                <span><?= htmlspecialchars($ks['nama_menu']) ?></span>
                                <b><?= $ks['total_porsi'] ?> Porsi</b>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- CARD 2: DAFTAR PESANAN MASUK -->
            <div class="section-card">
                <h2>Pesanan Masuk (<?= count($orders) ?>)</h2>
                <p class="sub">Ubah status pesanan di bawah ini sesuai perkembangan pembayaran dan proses dapur.</p>

                <div class="table-wrap">
                    <table class="order-table">
                        <thead>
                            <tr>
                                <th>Kode &amp; Waktu</th>
                                <th>Pelanggan</th>
                                <th>Menu Pilihan</th>
                                <th>Pengiriman</th>
                                <th>Total</th>
                                <th>Status &amp; Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($orders)): ?>
                                <tr>
                                    <td colspan="6" style="text-align:center;padding:24px;color:#666;">Belum ada data pesanan masuk.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($orders as $o): ?>
                                    <tr>
                                        <td>
                                            <span class="trx-code"><?= htmlspecialchars($o['kode_transaksi']) ?></span>
                                            <small style="color:#666;"><?= htmlspecialchars($o['waktu_pesan'] ?? '') ?></small>
                                        </td>
                                        <td>
                                            <strong><?= htmlspecialchars($o['nama_pelanggan']) ?></strong><br>
                                            <a class="wa-link" href="https://wa.me/<?= preg_replace('/[^0-9]/', '', preg_replace('/^0/', '62', $o['nomor_whatsapp'])) ?>" target="_blank">
                                                WA: <?= htmlspecialchars($o['nomor_whatsapp']) ?>
                                            </a>
                                        </td>
                                        <td><?= htmlspecialchars($o['menu_pilihan']) ?></td>
                                        <td>
                                            <strong><?= htmlspecialchars($o['tanggal_pengiriman']) ?></strong><br>
                                            <span style="font-size:0.8rem;color:#444;"><?= htmlspecialchars($o['metode_penerimaan']) ?></span>
                                            <?php if (!empty($o['alamat_pengiriman'])): ?>
                                                <br><small style="color:#666;"><?= htmlspecialchars($o['alamat_pengiriman']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><strong>Rp <?= number_format($o['total_bayar'], 0, ',', '.') ?></strong></td>
                                        <td>
                                            <select class="status-select" onchange="updateOrderStatus(<?= $o['id_pesanan'] ?>, this.value)">
                                                <?php foreach ($statusPesananOptions as $st): ?>
                                                    <option value="<?= htmlspecialchars($st) ?>" <?= $o['status_pesanan'] === $st ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($st) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                            <br>
                                            <button type="button" class="btn-del-order" onclick="deleteOrder(<?= $o['id_pesanan'] ?>, '<?= htmlspecialchars($o['kode_transaksi'], ENT_QUOTES) ?>')">Hapus</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- CARD 3: KELOLA KATALOG MENU -->
            <div class="section-card">
                <div class="section-header">
                    <h2>Edit Katalog Menu</h2>
                    <button class="btn-edit-menu-dashboard" id="btn-go-to-menu-list">+ Edit Menu</button>
                </div>
                <p class="sub" style="margin:0;">Kelola menu masakan yang tampil di halaman pemesanan pelanggan (saat ini ada <b><?= count($menus) ?> menu</b> di database).</p>
            </div>
        </div>
    </main>

    <!-- =========================================
         3. SCREEN: KELOLA MENU (DAFTAR)
         ========================================= -->
    <main id="menu-list-screen" class="hidden">
        <div class="red-bar">
            <div class="container">
                <button type="button" class="btn-bar" id="btn-back-to-dashboard">KEMBALI</button>
                <button type="button" class="btn-bar primary" id="btn-add-menu">+ TAMBAH MENU</button>
            </div>
        </div>

        <div class="container">
            <div class="menu-grid" id="menu-container"></div>
        </div>
    </main>

    <!-- =========================================
         4. SCREEN: FORM TAMBAH/EDIT MENU
         ========================================= -->
    <main id="menu-form-screen" class="hidden">
        <div class="red-bar">
            <div class="container">
                <button type="button" class="btn-bar" id="btn-back-to-list">KEMBALI</button>
            </div>
        </div>

        <div class="container form-wrapper">
            <form id="form-menu" class="form-container" enctype="multipart/form-data">
                <div class="img-placeholder" id="img-preview-box" onclick="document.getElementById('menu-foto').click()">
                    + Klik untuk Pilih Foto<br><small>(JPG / PNG)</small>
                </div>
                <input type="file" id="menu-foto" name="foto" accept="image/*" style="display:none;">
                
                <input type="hidden" id="menu-id" name="id_menu" value="0">
                <input type="hidden" id="menu-gambar-lama" name="gambar_lama" value="">

                <label>Nama Menu</label>
                <input type="text" id="menu-name" name="nama_menu" placeholder="Cth: Nasi Ayam Bakar Madu" required>

                <label>Jadwal / Hari Tersedia</label>
                <input type="text" id="menu-hari" name="hari" placeholder="Cth: Setiap Hari / Senin / Rabu" value="Setiap Hari" required>

                <label>Deskripsi &amp; Isian</label>
                <textarea id="menu-desc" name="deskripsi" rows="3" placeholder="Cth: Nasi putih, ayam bakar madu, tahu, tempe, sambal" required></textarea>

                <label>Harga (Rp)</label>
                <input type="number" id="menu-price" name="harga" placeholder="Cth: 25000" min="1000" required>

                <label>Status Ketersediaan</label>
                <select id="menu-status" name="status_menu" class="form-select">
                    <?php foreach ($statusMenuOptions as $sm): ?>
                        <option value="<?= htmlspecialchars($sm) ?>"><?= htmlspecialchars($sm) ?></option>
                    <?php endforeach; ?>
                </select>

                <div class="form-actions">
                    <button type="button" class="btn-delete-large hidden" id="btn-delete-form">Hapus</button>
                    <button type="submit" class="btn-save" id="btn-save-menu">SIMPAN</button>
                </div>
            </form>
        </div>
    </main>

    <script>
        // Data menu dari MySQL
        const DB_MENUS = <?= json_encode($menus, JSON_UNESCAPED_UNICODE); ?>;

        // Penyesuaian gambar bawaan SQL agar cocok dengan aset lokal
        const IMG_FALLBACK = {
            "ayam_bakar.jpg": "nasi-ayam-bakar-madu.png",
            "rawon_daging.jpg": "nasi-rawon.png",
            "ikan_matah.jpg": "nasi-goreng.png"
        };

        const screens = ["dashboard-screen", "menu-list-screen", "menu-form-screen"];
        function showScreen(screenId) {
            screens.forEach(id => {
                document.getElementById(id).classList.add("hidden");
            });
            document.getElementById(screenId).classList.remove("hidden");
            window.scrollTo(0, 0);
        }

        function escapeHtml(str) {
            return String(str).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
        }

        // --- NAVIGASI ---
        document.getElementById("btn-go-to-menu-list").addEventListener("click", () => {
            renderMenuList();
            showScreen("menu-list-screen");
        });
        document.getElementById("btn-back-to-dashboard").addEventListener("click", () => {
            showScreen("dashboard-screen");
        });
        document.getElementById("btn-back-to-list").addEventListener("click", () => {
            showScreen("menu-list-screen");
        });

        // --- UPDATE STATUS & HAPUS PESANAN ---
        async function updateOrderStatus(idPesanan, statusBaru) {
            try {
                const res = await fetch("admin.php?api=update_order_status", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ id_pesanan: idPesanan, status_pesanan: statusBaru })
                });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || "Gagal memperbarui status.");
                location.reload();
            } catch (err) {
                alert("Error: " + err.message);
            }
        }

        async function deleteOrder(idPesanan, kodeTrx) {
            if (!confirm(`Yakin ingin menghapus pesanan ${kodeTrx}?`)) return;
            try {
                const res = await fetch("admin.php?api=delete_order", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ id_pesanan: idPesanan })
                });
                const data = await res.json();
                if (!data.success) throw new Error(data.message || "Gagal menghapus pesanan.");
                location.reload();
            } catch (err) {
                alert("Error: " + err.message);
            }
        }

        // --- RENDER KATALOG MENU ---
        function renderMenuList() {
            const container = document.getElementById("menu-container");
            container.innerHTML = "";

            if (DB_MENUS.length === 0) {
                container.innerHTML = `<p style="grid-column:1/-1;text-align:center;color:#666;padding:40px 0;">Belum ada menu di database. Klik <b>+ TAMBAH MENU</b> di kanan atas.</p>`;
                return;
            }

            DB_MENUS.forEach(menu => {
                const fallbackSrc = IMG_FALLBACK[menu.gambar] || "";
                const statusClass = menu.status_menu === "Tersedia" ? "badge-status-ok" : "badge-status-habis";
                const card = document.createElement("div");
                card.className = "menu-item";
                card.innerHTML = `
                    <div class="menu-actions">
                        <button type="button" class="btn-edit" onclick="openEditForm(${menu.id_menu})" title="Edit Menu">Edit</button>
                        <button type="button" class="btn-delete-small" onclick="deleteMenu(${menu.id_menu})" title="Hapus Menu">Del</button>
                    </div>
                    <img src="${escapeHtml(menu.gambar)}" alt="${escapeHtml(menu.nama_menu)}"
                         onerror="if('${fallbackSrc}' && !this.dataset.tried){this.dataset.tried='1';this.src='${fallbackSrc}';}else{this.src='logo-website.png';}">
                    <div class="menu-badges">
                        <span class="badge-tag">${escapeHtml(menu.hari || 'Setiap Hari')}</span>
                        <span class="badge-tag ${statusClass}">${escapeHtml(menu.status_menu)}</span>
                    </div>
                    <h3>${escapeHtml(menu.nama_menu)}</h3>
                    <p class="desc">${escapeHtml(menu.deskripsi)}</p>
                    <p class="price">Rp ${Number(menu.harga).toLocaleString("id-ID")}</p>
                `;
                container.appendChild(card);
            });
        }

        // --- PREVIEW FOTO SAAT DIPILIH ---
        document.getElementById("menu-foto").addEventListener("change", function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = ev => {
                    document.getElementById("img-preview-box").innerHTML = `<img src="${ev.target.result}" alt="Preview">`;
                };
                reader.readAsDataURL(file);
            }
        });

        // --- FORM TAMBAH & EDIT MENU ---
        document.getElementById("btn-add-menu").addEventListener("click", () => {
            document.getElementById("menu-id").value = "0";
            document.getElementById("menu-gambar-lama").value = "logo-website.png";
            document.getElementById("menu-foto").value = "";
            document.getElementById("menu-name").value = "";
            document.getElementById("menu-hari").value = "Setiap Hari";
            document.getElementById("menu-desc").value = "";
            document.getElementById("menu-price").value = "";
            document.getElementById("menu-status").value = "Tersedia";
            document.getElementById("img-preview-box").innerHTML = `+ Klik untuk Pilih Foto<br><small>(JPG / PNG)</small>`;
            
            document.getElementById("btn-delete-form").classList.add("hidden");
            showScreen("menu-form-screen");
        });

        window.openEditForm = function(idMenu) {
            const target = DB_MENUS.find(m => m.id_menu === idMenu);
            if (!target) return;

            document.getElementById("menu-id").value = target.id_menu;
            document.getElementById("menu-gambar-lama").value = target.gambar;
            document.getElementById("menu-foto").value = "";
            document.getElementById("menu-name").value = target.nama_menu;
            document.getElementById("menu-hari").value = target.hari || "Setiap Hari";
            document.getElementById("menu-desc").value = target.deskripsi;
            document.getElementById("menu-price").value = target.harga;
            document.getElementById("menu-status").value = target.status_menu;

            const srcImg = IMG_FALLBACK[target.gambar] || target.gambar;
            document.getElementById("img-preview-box").innerHTML = `<img src="${escapeHtml(srcImg)}" alt="Preview" onerror="this.parentElement.innerHTML='+ Klik untuk Ganti Foto'">`;

            document.getElementById("btn-delete-form").classList.remove("hidden");
            showScreen("menu-form-screen");
        };

        document.getElementById("form-menu").addEventListener("submit", async function(e) {
            e.preventDefault();
            const btn = document.getElementById("btn-save-menu");
            btn.disabled = true;
            btn.textContent = "MENYIMPAN...";

            try {
                const formData = new FormData(this);
                const res = await fetch("admin.php?api=save_menu", {
                    method: "POST",
                    body: formData
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || "Gagal menyimpan data menu.");
                }
                // Reload dengan hash #menu agar langsung kembali ke daftar menu
                location.hash = "menu";
                location.reload();
            } catch (err) {
                alert("Gagal: " + err.message);
                btn.disabled = false;
                btn.textContent = "SIMPAN";
            }
        });

        document.getElementById("btn-delete-form").addEventListener("click", () => {
            const idMenu = Number(document.getElementById("menu-id").value);
            if (idMenu > 0) deleteMenu(idMenu);
        });

        window.deleteMenu = async function(idMenu) {
            if (!confirm("Apakah Anda yakin ingin menghapus menu ini dari database?")) return;
            try {
                const res = await fetch("admin.php?api=delete_menu", {
                    method: "POST",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ id_menu: idMenu })
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || "Gagal menghapus menu.");
                }
                location.hash = "menu";
                location.reload();
            } catch (err) {
                alert(err.message);
            }
        };

        // Jika reload setelah simpan/hapus menu, buka langsung layar kelola menu
        if (location.hash === "#menu") {
            renderMenuList();
            showScreen("menu-list-screen");
            history.replaceState(null, "", "admin.php");
        }
    </script>
<?php endif; ?>
</body>
</html>