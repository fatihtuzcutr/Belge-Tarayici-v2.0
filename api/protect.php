<?php
require_once __DIR__ . '/../includes/bootstrap.php';

try {
    $room = isset($_REQUEST['room']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_REQUEST['room']) : 'default';
    if (empty($room)) $room = 'default';
    $targetDir = UPLOAD_PATH . "/{$room}/";

    $input = json_decode(file_get_contents('php://input'), true);
    $files = isset($input['files']) ? $input['files'] : [];
    $action = isset($input['action']) ? $input['action'] : 'toggle';

    if (empty($files)) {
        ResponseHelper::error('Dosya seçilmedi');
    }

$results = [];
$successCount = 0;

foreach ($files as $filename) {
    // Basic security check: only filenames, no path traversal
    $filename = basename($filename);
    $filePath = $targetDir . $filename;

    if (!file_exists($filePath)) {
        continue;
    }

    $ext = pathinfo($filename, PATHINFO_EXTENSION);
    $base = pathinfo($filename, PATHINFO_FILENAME);

    $isProtected = (strpos($base, '_protected') !== false);
    $newFilename = $filename;

    if ($action === 'protect' || ($action === 'toggle' && !$isProtected)) {
        if (!$isProtected) {
            $newFilename = $base . '_protected.' . $ext;
        }
    } else if ($action === 'unprotect' || ($action === 'toggle' && $isProtected)) {
        if ($isProtected) {
            $newFilename = str_replace('_protected', '', $base) . '.' . $ext;
        }
    }

    if ($newFilename !== $filename) {
        if (file_exists($targetDir . $newFilename)) {
            $results[] = [
                'old' => $filename,
                'status' => 'error',
                'error' => 'Bu isme sahip bir dosya zaten mevcut.'
            ];
            continue;
        }

        if (@rename($filePath, $targetDir . $newFilename)) {
            $successCount++;
            $results[] = [
                'old' => $filename,
                'new' => $newFilename,
                'status' => 'success'
            ];

            // Check if it was the latest file and update latest.json if needed
            $latestJson = $targetDir . "latest.json";
            if (file_exists($latestJson)) {
                $latest = json_decode(file_get_contents($latestJson), true);
                if (isset($latest['url']) && basename($latest['url']) === $filename) {
                    $latest['url'] = 'uploads/' . $room . '/' . $newFilename;
                    file_put_contents($latestJson, json_encode($latest));
                }
            }
        } else {
            $results[] = [
                'old' => $filename,
                'status' => 'error',
                'error' => 'Dosya adi degistirilemedi (izin hatasi olabilir).'
            ];
        }
    } else {
        $results[] = [
            'old' => $filename,
            'status' => 'no_change'
        ];
    }
}

$newFilenames = [];
foreach ($results as $res) {
    if ($res['status'] === 'success') {
        $newFilenames[] = $res['new'];
    }
}

$response = [
    'success' => $successCount > 0,
    'count' => $successCount,
    'results' => $results,
    'new_filenames' => $newFilenames
];

if ($response['success']) {
    Logger::getInstance()->info("Protection toggled", ['room' => $room, 'count' => $successCount]);
}
ResponseHelper::json($response);

} catch (Exception $e) {
    Logger::getInstance()->error("Protect handler error: " . $e->getMessage());
    ResponseHelper::serverError('Koruma işlemi sırasında hata oluştu');
}
