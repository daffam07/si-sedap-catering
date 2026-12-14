<?php
$host     = "127.0.0.1";
$user     = "root";
$password = "";
$database = "db_katering";

// Coba konek ke port standar 3306 dulu, kalau gagal otomatis pakai port 3307
mysqli_report(MYSQLI_REPORT_OFF);
$conn = @mysqli_connect($host, $user, $password, $database, 3306);

if (!$conn) {
    $conn = @mysqli_connect($host, $user, $password, $database, 3307);
}

if (!$conn) {
    die("Koneksi database gagal: " . mysqli_connect_error());
}
?>