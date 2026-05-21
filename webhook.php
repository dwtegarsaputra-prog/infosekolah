<?php
require 'config.php';
require 'gemini.php';

function sendMessageTelegram($chat_id, $text) {
    $url = TELEGRAM_API . "sendMessage";
    $data = [
        'chat_id' => $chat_id,
        'text' => $text,
        'parse_mode' => 'HTML'
    ];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_exec($ch);
    curl_close($ch);
}

// Ambil update Telegram
$update = json_decode(file_get_contents('php://input'), true);
if (!isset($update['message'])) exit;

$chat_id = intval($update['message']['chat']['id']);
$text = strtolower(trim(substr($update['message']['text'], 0, 200)));

// Welcome /start
if ($text === '/start') {
    $welcome = "Halo! Saya asisten virtual sekolah.\n\n".
               "Ketik kata kunci seperti 'guru', 'alamat', 'jadwal', 'ulang tahun', dll.\n".
               "Saya akan menampilkan info dari database dan menambahkan ringkasan info relevan dari internet.";
    sendMessageTelegram($chat_id, $welcome);
    exit;
}

// Koneksi PDO
try {
    $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    sendMessageTelegram($chat_id, "Error koneksi database: " . $e->getMessage());
    exit;
}

// Query DB
$stmt = $pdo->prepare("SELECT kategori, judul, konten 
                       FROM informasi_sekolah 
                       WHERE judul LIKE :keyword OR kategori LIKE :keyword");
$stmt->execute(['keyword' => "%$text%"]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Hasil DB mentah
$hasil_db = "";
if ($rows) {
    foreach ($rows as $row) {
        $hasil_db .= "<b>" . htmlspecialchars(strtoupper($row['kategori'])) . "</b>: " 
                     . htmlspecialchars($row['judul']) . " - " 
                     . htmlspecialchars($row['konten']) . "\n";
    }
} else {
    $hasil_db = "Maaf, informasi dari database tidak ditemukan untuk kata kunci: '$text'.\n";
}

// Gemini untuk info tambahan (tanpa mengulang DB)
$hasil_gemini = "";
if (!empty($rows)) {
    $system_prompt = "Kamu adalah asisten virtual sekolah.\n".
                     "Tugasmu: mencari informasi tambahan yang relevan dengan pertanyaan user berikut: '$text'.\n".
                     "Jangan menyalin atau mengulang informasi yang sudah ada di database.\n".
                     "Buat ringkasan yang singkat, jelas, dan bermakna.";

    try {
        $hasil_gemini = proses_gemini($system_prompt, $pdo);
    } catch (Exception $e) {
        $hasil_gemini = "";
    }
}

// Gabungkan DB + Gemini
$jawaban = $hasil_db;
if (!empty($hasil_gemini)) {
    $jawaban .= "\n=== Ringkasan Info Tambahan ===\n" . $hasil_gemini;
}

// Kirim ke Telegram
sendMessageTelegram($chat_id, $jawaban);