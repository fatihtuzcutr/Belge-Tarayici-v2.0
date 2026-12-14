<?php
/**
 * SSE Stream Endpoint
 * Real-time event akışı sağlar (polling yerine)
 * 
 * Kullanım: GET /api/stream.php?room=default&offset=0&imgMtime=0&drawMtime=0
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// OPTIONS preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$room = isset($_GET['room']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_GET['room']) : 'default';
if (empty($room)) $room = 'default';

try {
    $stream = EventStream::getInstance();
    $stream->startStream($room);
} catch (Exception $e) {
    Logger::getInstance()->error("SSE stream error: " . $e->getMessage());
    http_response_code(500);
    echo "event: error\ndata: {\"message\":\"Stream error\"}\n\n";
}
