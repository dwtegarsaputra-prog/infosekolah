<?php
require 'config.php';
require 'gemini.php'; // kalau mau ringkasan tambahan

// --- Ambil input dari WA ---
$input = json_decode(file_get_contents("php://input"), true);
if (!$input || !isset($input['message'])) exit;

$id_pengirim = preg_replace('/[^0-9]/', '', $input["sender"] ?? "");
$teks_pesan  = strtolower(trim(strip_tags($input["message"] ?? "")));

// Fungsi kirim pesan WA
function kirimPesan($target, $pesan, $token) {
    $curl = curl_init("https://api.fonnte.com/send");
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST            => true,
        CURLOPT_HTTPHEADER     => ["Authorization: $token"],
        CURLOPT_POSTFIELDS     => [
            "target"  => $target,
            "message" => $pesan
        ]
    ]);
    curl_exec($curl);
    curl_close($curl);
}

// --- Welcome message untuk kata /start ---
if ($teks_pesan === '/start') {
    $welcome = "Halo! Saya asisten virtual sekolah.\n\n".
               "Ketik kata kunci untuk mencari info, contoh:\n".
               "- 'guru'\n- 'alamat'\n- 'jadwal'\n- kata kunci lain sesuai data sekolah";
    kirimPesan($id_pengirim, $welcome, $WA_TOKEN);
    exit;
}

// --- Koneksi database ---
try {
    $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    kirimPesan($id_pengirim, "Error koneksi database: ".$e->getMessage(), $WA_TOKEN);
    exit;
}

// --- Ambil info dari DB berdasarkan kata kunci ---
$stmt = $pdo->prepare("SELECT kategori, judul, konten 
                       FROM informasi_sekolah 
                       WHERE judul LIKE :keyword OR kategori LIKE :keyword");
$stmt->execute(['keyword' => "%$teks_pesan%"]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- Siapkan hasil mentah DB ---
$hasil_db = "";
if ($rows) {
    foreach ($rows as $row) {
        $hasil_db .= strtoupper($row['kategori']) . ": " . $row['judul'] . " - " . $row['konten'] . "\n";
    }
} else {
    $hasil_db = "Maaf, informasi tidak ditemukan di database.";
}

// --- Hasil Gemini untuk info tambahan/relevan (opsional) ---
$hasil_gemini = "";
try {
    // Gabungkan semua hasil DB untuk dijadikan konteks
    if ($rows) {
        $text_gemini = implode("\n", array_map(function($r){ return strtoupper($r['kategori']).": ".$r['judul']." - ".$r['konten']; }, $rows));
        $hasil_gemini = proses_gemini("Berikan ringkasan tambahan yang relevan dengan pertanyaan: '$teks_pesan'. Gunakan bahasa yang jelas.", $pdo);
    }
} catch (Exception $e) {
    $hasil_gemini = "Tidak ada info tambahan.";
}

// --- Kirim jawaban ke WA ---
$pesan = "=== Hasil Mentah (DB) ===\n" . $hasil_db . "\n\n" .
         "=== Ringkasan / Info Tambahan ===\n" . $hasil_gemini;

kirimPesan($id_pengirim, $pesan, WA_TOKEN);
exit;
?>