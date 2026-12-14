-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1:3307
-- Waktu pembuatan: 14 Des 2026 pada 13.43
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_katering`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `admin`
--

CREATE TABLE `admin` (
  `id_admin` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama_admin` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `admin`
--

INSERT INTO `admin` (`id_admin`, `username`, `password`, `nama_admin`) VALUES
(1, 'admin', '$2y$10$YhKKTCKE4l4YSKpNqfxpXO4VB3eF8nQ0b3hl4QHPWVybFo3Te9oaq', 'Admin Dapur Katering');

-- --------------------------------------------------------

--
-- Struktur dari tabel `detail_pesanan`
--

CREATE TABLE `detail_pesanan` (
  `id_detail` int(11) NOT NULL,
  `id_pesanan` int(11) NOT NULL,
  `id_menu` int(11) NOT NULL,
  `jumlah_porsi` int(11) NOT NULL,
  `harga_satuan` int(11) NOT NULL,
  `subtotal` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `detail_pesanan`
--

INSERT INTO `detail_pesanan` (`id_detail`, `id_pesanan`, `id_menu`, `jumlah_porsi`, `harga_satuan`, `subtotal`) VALUES
(1, 1, 1, 2, 25000, 50000),
(2, 1, 2, 1, 28000, 28000),
(3, 2, 3, 4, 26000, 104000),
(7, 5, 1, 1, 25000, 25000),
(8, 5, 4, 1, 5000, 5000);

-- --------------------------------------------------------

--
-- Struktur dari tabel `menu`
--

CREATE TABLE `menu` (
  `id_menu` int(11) NOT NULL,
  `hari` varchar(30) DEFAULT 'Setiap Hari',
  `nama_menu` varchar(100) NOT NULL,
  `deskripsi` text NOT NULL,
  `harga` int(11) NOT NULL,
  `gambar` varchar(255) NOT NULL,
  `status_menu` enum('Tersedia','Habis') NOT NULL DEFAULT 'Tersedia'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `menu`
--

INSERT INTO `menu` (`id_menu`, `hari`, `nama_menu`, `deskripsi`, `harga`, `gambar`, `status_menu`) VALUES
(1, 'Setiap Hari', 'Nasi Ayam Bakar Madu', 'Nasi putih, ayam bakar madu, tahu, tempe, lalapan, dan sambal bajak.', 25000, 'ayam_bakar.jpg', 'Habis'),
(2, 'Setiap Hari', 'Nasi Rawon Daging', 'Nasi putih, rawon daging sapi, tauge pendek, telur asin, kerupuk, dan sambal.', 28000, 'rawon_daging.jpg', 'Tersedia'),
(3, 'Setiap Hari', 'Nasi Ikan Sambal Matah', 'Nasi putih, ikan goreng tepung, sambal matah, tumis kangkung, dan tempe.', 26000, 'ikan_matah.jpg', 'Tersedia'),
(4, 'Setiap Hari', 'Es Teh', 'Minuman segar dari alam yang menyegarkan hari', 5000, 'menu-es-teh-1796172781.jpeg', 'Tersedia'),
(5, 'Setiap Hari', 'Jeruk Hangat', 'Jeruk hangat', 5000, 'menu-jeruk-hangat-1796173200.jpg', 'Tersedia'),
(6, 'Setiap Hari', 'Sosis Bakar', 'Sosis Bakar', 10000, 'menu-sosis-bakar-1796173234.png', 'Tersedia'),
(7, 'Setiap Hari', 'Kerupuk', 'Kerupuk', 2500, 'menu-kerupuk-1796174351.jpg', 'Tersedia'),
(9, 'Setiap Hari', 'Mie Goreng', 'Mie', 15000, 'menu-mie-goreng-1796175823.png', 'Tersedia');

-- --------------------------------------------------------

--
-- Struktur dari tabel `pesanan`
--

CREATE TABLE `pesanan` (
  `id_pesanan` int(11) NOT NULL,
  `kode_transaksi` varchar(30) NOT NULL,
  `nama_pelanggan` varchar(100) NOT NULL,
  `nomor_whatsapp` varchar(20) NOT NULL,
  `metode_penerimaan` enum('Ambil Sendiri','Diantar') NOT NULL DEFAULT 'Ambil Sendiri',
  `alamat_pengiriman` text DEFAULT NULL,
  `menu_pilihan` text NOT NULL,
  `tanggal_pengiriman` date NOT NULL,
  `total_bayar` int(11) NOT NULL,
  `status_pesanan` enum('Menunggu Pembayaran','Dikonfirmasi / Masuk Dapur','Selesai','Dibatalkan') NOT NULL DEFAULT 'Menunggu Pembayaran',
  `waktu_pesan` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pesanan`
--

INSERT INTO `pesanan` (`id_pesanan`, `kode_transaksi`, `nama_pelanggan`, `nomor_whatsapp`, `metode_penerimaan`, `alamat_pengiriman`, `menu_pilihan`, `tanggal_pengiriman`, `total_bayar`, `status_pesanan`, `waktu_pesan`) VALUES
(1, 'TRX-2810-014', 'Budi Santoso', '081234567890', 'Diantar', 'Jl. Melati No. 12, Kamar B4', 'Nasi Ayam Bakar Madu (2x), Nasi Rawon Daging (1x)', '2026-10-28', 78000, 'Dikonfirmasi / Masuk Dapur', '2026-11-11 09:46:14'),
(2, 'TRX-2810-015', 'Siti Aminah', '081398765432', 'Ambil Sendiri', NULL, 'Nasi Ikan Sambal Matah (4x)', '2026-10-28', 104000, 'Menunggu Pembayaran', '2026-11-11 09:46:14'),
(5, 'TRX-0212-838', 'Daffa Mukti', '085279293178', 'Diantar', 'Jl. Unesa Ketintang', 'Nasi Ayam Bakar Madu (1x), Es Teh (1x)', '2026-12-03', 30000, 'Menunggu Pembayaran', '2026-12-02 08:41:24');

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id_admin`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indeks untuk tabel `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  ADD PRIMARY KEY (`id_detail`),
  ADD KEY `idx_detail_pesanan` (`id_pesanan`),
  ADD KEY `idx_detail_menu` (`id_menu`);

--
-- Indeks untuk tabel `menu`
--
ALTER TABLE `menu`
  ADD PRIMARY KEY (`id_menu`);

--
-- Indeks untuk tabel `pesanan`
--
ALTER TABLE `pesanan`
  ADD PRIMARY KEY (`id_pesanan`),
  ADD UNIQUE KEY `kode_transaksi` (`kode_transaksi`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `admin`
--
ALTER TABLE `admin`
  MODIFY `id_admin` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT untuk tabel `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  MODIFY `id_detail` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT untuk tabel `menu`
--
ALTER TABLE `menu`
  MODIFY `id_menu` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT untuk tabel `pesanan`
--
ALTER TABLE `pesanan`
  MODIFY `id_pesanan` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  ADD CONSTRAINT `detail_pesanan_ibfk_1` FOREIGN KEY (`id_pesanan`) REFERENCES `pesanan` (`id_pesanan`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `detail_pesanan_ibfk_2` FOREIGN KEY (`id_menu`) REFERENCES `menu` (`id_menu`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
