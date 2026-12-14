<?php
require_once __DIR__ . '/../includes/bootstrap.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ResponseHelper::error('Geçersiz istek metodu');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!$input) $input = $_POST;

    $room = isset($input['room']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $input['room']) : 'default';
    if (empty($room)) $room = 'default';

    $link = isset($input['link']) ? trim($input['link']) : '';

    if (empty($link)) {
        ResponseHelper::error('Link boş olamaz');
    }

    if (!filter_var($link, FILTER_VALIDATE_URL)) {
        if (filter_var('https://' . $link, FILTER_VALIDATE_URL)) {
            $link = 'https://' . $link;
        } else {
            ResponseHelper::error('Geçersiz URL formatı');
        }
    }

    $targetDir = UPLOAD_PATH . "/{$room}/";

    if (!file_exists($targetDir)) {
        if (!mkdir($targetDir, 0755, true)) {
            ResponseHelper::serverError('Dizin oluşturulamadı');
        }
    }

    $statePayload = [
        'success' => true,
        'type' => 'link',
        'content' => $link,
        'timestamp' => time()
    ];

    if (file_put_contents($targetDir . "latest.json", json_encode($statePayload), LOCK_EX) === false) {
        ResponseHelper::serverError('Durum dosyası kaydedilemedi');
    }

    $drawFile = $targetDir . "drawings.txt";
    if (file_exists($drawFile)) {
        @file_put_contents($drawFile, "");
    }

    // SSE event gönder (hata olsa bile link gönderimini engelleme)
    try {
        EventStream::getInstance()->pushEvent($room, 'new_link', $statePayload);
    } catch (Exception $sseErr) {
        Logger::getInstance()->warning("SSE push failed: " . $sseErr->getMessage());
    }

    Logger::getInstance()->info("Link sent", ['room' => $room, 'link' => $link]);
    ResponseHelper::success($statePayload);

} catch (Exception $e) {
    Logger::getInstance()->error("Send link error: " . $e->getMessage());
    ResponseHelper::serverError('Link gönderimi sırasında hata oluştu');
}