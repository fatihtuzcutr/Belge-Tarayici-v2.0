<?php
/**
 * Odaya giriş yapıldığında odanın tüm yüklü dosyalarını temizler.
 * Sadece latest.json + uploads/{room}/ altındaki medya dosyaları silinir.
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

try {
    $room = isset($_REQUEST['room'])
        ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_REQUEST['room'])
        : 'default';
    if (empty($room)) $room = 'default';

    $uploadsDir = UPLOAD_PATH . "/{$room}/";
    $deleted    = 0;
    $errors     = [];

    if (!is_dir($uploadsDir)) {
        ResponseHelper::success(['deleted' => 0, 'message' => 'Klasör yok, temizlemeye gerek yok.']);
        exit;
    }

    // uploads/{room}/ altındaki her dosyayı sil (alt dizinlere girme)
    $files = glob($uploadsDir . '*');
    if (is_array($files)) {
        foreach ($files as $file) {
            if (is_file($file)) {
                if (@unlink($file)) {
                    $deleted++;
                } else {
                    $errors[] = basename($file);
                }
            }
        }
    }

    Logger::getInstance()->info("Room uploads cleared on join", [
        'room'    => $room,
        'deleted' => $deleted,
    ]);

    if (empty($errors)) {
        ResponseHelper::success(['deleted' => $deleted]);
    } else {
        ResponseHelper::error('Bazı dosyalar silinemedi', $errors);
    }
} catch (Exception $e) {
    Logger::getInstance()->error("clear-uploads error: " . $e->getMessage());
    ResponseHelper::serverError('Dosya temizleme sırasında hata oluştu');
}
