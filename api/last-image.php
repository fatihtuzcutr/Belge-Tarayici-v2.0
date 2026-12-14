<?php
require_once __DIR__ . '/../includes/bootstrap.php';

$room = isset($_REQUEST['room']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_REQUEST['room']) : 'default';
if (empty($room)) $room = 'default';

$file = UPLOAD_PATH . "/{$room}/latest.json";

if (file_exists($file)) {
    $data = json_decode(file_get_contents($file), true);
    if ($data) {
        // Link type support
        if (isset($data['type']) && $data['type'] === 'link') {
            ResponseHelper::json($data);
        }

        if (isset($data['url'])) {
            $realPath = BASE_PATH . "/" . $data['url'];
            if (file_exists($realPath)) {
                ResponseHelper::json($data);
            }
        }
    }
}

ResponseHelper::json(['success' => false, 'error' => 'No image found']);