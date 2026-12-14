<?php
/**
 * PDF Proxy — PDF dosyalarını doğru Content-Type ve sıkıştırmasız servis eder.
 * pdf.js'in range-request / gzip sorunlarını bypass eder.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

$file = $_GET['file'] ?? '';

// Güvenlik: sadece uploads/ altındaki .pdf dosyalarına izin ver
if (empty($file) || !preg_match('#^uploads/[a-zA-Z0-9_\-]+/[a-zA-Z0-9_\-]+\.pdf$#i', $file)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Geçersiz dosya yolu']);
    exit;
}

$fullPath = BASE_PATH . '/' . $file;

if (!file_exists($fullPath) || !is_file($fullPath)) {
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Dosya bulunamadı']);
    exit;
}

// Gzip çıkışını kapat (pdf.js bozuk veri almasın)
if (function_exists('apache_setenv')) {
    apache_setenv('no-gzip', '1');
}
ini_set('zlib.output_compression', 'Off');

// Tüm output buffer'ları temizle
while (ob_get_level()) {
    ob_end_clean();
}

$fileSize = filesize($fullPath);

// Doğru headerlar
header('Content-Type: application/pdf');
header('Content-Length: ' . $fileSize);
header('Content-Disposition: inline');
header('Accept-Ranges: none');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

// CORS
header('Access-Control-Allow-Origin: *');

// Dosyayı oku ve gönder
readfile($fullPath);
exit;
