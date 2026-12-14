<?php
require_once __DIR__ . '/../includes/bootstrap.php';

try {
    $room = isset($_REQUEST['room']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_REQUEST['room']) : 'default';
    if (empty($room)) $room = 'default';

    $uploadsDir = UPLOAD_PATH . "/{$room}/";
    $errors = [];

    if (!file_exists($uploadsDir)) {
        ResponseHelper::success();
    }

    // 1. Clear latest.json
    $latestJson = $uploadsDir . "latest.json";
    if (file_exists($latestJson)) {
        if (!@unlink($latestJson)) {
            $errors[] = "latest.json silinemedi";
        }
    }

    // 2. Clear rate limit files
    $rateLimitDir = UPLOAD_PATH . "/ratelimit/";
    if (is_dir($rateLimitDir)) {
        $rlFiles = glob($rateLimitDir . "*.json");
        foreach ($rlFiles as $file) {
            @unlink($file);
        }
    }

    if (empty($errors)) {
        Logger::getInstance()->info("Cache cleared", ['room' => $room]);
        ResponseHelper::success();
    } else {
        ResponseHelper::error('Bazı dosyalar silinemedi', $errors);
    }
} catch (Exception $e) {
    Logger::getInstance()->error("Clear cache error: " . $e->getMessage());
    ResponseHelper::serverError('Önbellek temizleme sırasında hata oluştu');
}