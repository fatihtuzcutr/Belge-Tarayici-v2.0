<?php
/**
 * Gelistirilmis dosya yükleme sistemi
 * Performans ve maintenance sorunlari çözüldü
 */

require_once __DIR__ . '/../includes/bootstrap.php';

try {
    // Sadece POST isteklerini kabul et
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ResponseHelper::error('Geçersiz istek metodu');
    }

    // Room parametresi
    $room = $_POST['room'] ?? $_GET['room'] ?? 'default';
    $room = preg_replace('/[^a-zA-Z0-9_\-]/', '', $room);
    if (empty($room)) $room = 'default';

    $targetDir = UPLOAD_PATH . "/{$room}/";
    
    // Dizin olustur
    if (!file_exists($targetDir)) {
        if (!mkdir($targetDir, 0755, true)) {
            ResponseHelper::serverError('Upload dizini olusturulamadi');
        }
    }

    // Rate limiting kontrolü
    $ip = $_SERVER['REMOTE_ADDR'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? 'unknown';
    $rateLimiter = RateLimiter::getInstance();
    
    if (!$rateLimiter->checkLimit("upload-{$ip}", RATE_LIMIT_UPLOAD, RATE_LIMIT_WINDOW)) {
        ResponseHelper::tooManyRequests('Çok sik istek gönderdiniz. Lütfen biraz bekleyin.');
    }

    // Dosya kontrolü
    if (!isset($_FILES['image'])) {
        ResponseHelper::error('Dosya bulunamadi');
    }

    $file = $_FILES['image'];

    // Upload hatasi kontrolü
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errorMessages = [
            UPLOAD_ERR_INI_SIZE => 'Dosya Çok büyük (PHP ayarlari)',
            UPLOAD_ERR_FORM_SIZE => 'Dosya Çok büyük (form ayarlari)',
            UPLOAD_ERR_PARTIAL => 'Dosya kismen yüklendi',
            UPLOAD_ERR_NO_FILE => 'Hiç dosya yüklenmedi',
            UPLOAD_ERR_NO_TMP_DIR => 'Geçici klasör eksik',
            UPLOAD_ERR_CANT_WRITE => 'Diske yazma basarisiz',
            UPLOAD_ERR_EXTENSION => 'PHP uzantisi dosya yüklemeyi durdurdu'
        ];
        
        $errorMsg = $errorMessages[$file['error']] ?? 'Bilinmeyen yükleme hatasi: ' . $file['error'];
        ResponseHelper::error($errorMsg);
    }

    // Boyut kontrolü
    if ($file['size'] > MAX_FILE_SIZE) {
        ResponseHelper::error('Dosya Çok büyük (maks ' . FileManager::getInstance()->formatFileSize(MAX_FILE_SIZE) . ')');
    }

    // MIME ve uzanti kontrolü
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        ResponseHelper::error('Sadece ' . implode(', ', ALLOWED_EXTENSIONS) . ' dosyalari yüklenebilir');
    }

    // MIME type kontrolü (eger fileinfo extension varsa)
    if (extension_loaded('fileinfo')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            if (!in_array($mime, ALLOWED_MIME_TYPES)) {
                ResponseHelper::error('Geçersiz dosya türü');
            }
        }
    }

    // Otomatik temizlik (her 10 yüklemede bir)
    if (mt_rand(1, 10) === 1) {
        FileManager::getInstance()->cleanupRoom($room);
    }

    // Dosya adi olustur
    try {
        $randomPart = bin2hex(random_bytes(4));
    } catch (Exception $e) {
        $randomPart = substr(md5(uniqid(mt_rand(), true)), 0, 8);
    }

    $filename = 'scan_' . time() . '_' . $randomPart . '.' . $ext;
    $targetPath = $targetDir . $filename;

    // Dosya yükleme
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        ResponseHelper::serverError('Dosya yüklenemedi');
    }

    // Çizim dosyasini temizle
    $drawFile = $targetDir . "drawings.txt";
    if (file_exists($drawFile)) {
        file_put_contents($drawFile, "");
    }

    // State dosyasini güncelle
    $statePayload = [
        'success' => true,
        'url' => 'uploads/' . $room . '/' . $filename,
        'timestamp' => time()
    ];

    if (!file_put_contents($targetDir . "latest.json", json_encode($statePayload), LOCK_EX)) {
        ResponseHelper::serverError('State dosyasi kaydedilemedi');
    }

    // Cache'i temizle
    Cache::getInstance()->delete("room_files:{$room}");

    // SSE event gönder (hata olsa bile upload'ı engelleme)
    try {
        EventStream::getInstance()->pushEvent($room, 'new_image', $statePayload);
    } catch (Exception $sseErr) {
        Logger::getInstance()->warning("SSE push failed: " . $sseErr->getMessage());
    }

    // Log
    Logger::getInstance()->info("File uploaded successfully", [
        'room' => $room,
        'filename' => $filename,
        'size' => $file['size'],
        'ip' => $ip
    ]);

    ResponseHelper::success($statePayload);

} catch (Exception $e) {
    Logger::getInstance()->error("Upload error: " . $e->getMessage(), [
        'room' => $room ?? 'unknown',
        'file' => $file['name'] ?? 'unknown'
    ]);
    ResponseHelper::serverError('Yükleme sirasinda hata olustu');
}
?>


