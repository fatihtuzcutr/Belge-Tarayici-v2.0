<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$roomsFile = UPLOAD_PATH . '/rooms.json';
$targetDir = UPLOAD_PATH . '/';

function respond(array $payload, int $status = 200): void {
    http_response_code($status);
    ResponseHelper::json($payload);
}

function sanitizeRoom(string $name): string {
    $clean = preg_replace('/[^a-zA-Z0-9_\- ]/', '', $name) ?? '';
    $clean = preg_replace('/\s+/', ' ', $clean) ?? '';
    return trim($clean);
}

function roomToDir(string $room): string {
    return preg_replace('/[^a-zA-Z0-9_\-]/', '', $room) ?? '';
}

if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
    respond(['success' => false, 'error' => 'Upload dizini oluşturulamadı'], 500);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'POST') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput ?: '{}', true);

    if (!is_array($input)) {
        respond(['success' => false, 'error' => 'Geçersiz JSON'], 400);
    }

    $action = $input['action'] ?? 'add';
    $rooms = [];

    if (file_exists($roomsFile)) {
        $loaded = json_decode((string) file_get_contents($roomsFile), true);
        if (is_array($loaded)) {
            $rooms = $loaded;
        }
    }

    if ($action === 'rename') {
        $oldRoom = sanitizeRoom((string) ($input['oldRoom'] ?? ''));
        $newRoom = sanitizeRoom((string) ($input['newRoom'] ?? ''));

        if ($oldRoom === '' || $newRoom === '' || $oldRoom === $newRoom) {
            respond(['success' => false, 'error' => 'Geçersiz oda adı'], 400);
        }

        $found = false;
        foreach ($rooms as $key => $room) {
            if (trim((string) $room) === $oldRoom) {
                $rooms[$key] = $newRoom;
                $found = true;
                break;
            }
        }

        if (!$found) {
            respond(['success' => false, 'error' => 'Oda bulunamadı'], 404);
        }

        if (file_put_contents($roomsFile, json_encode(array_values($rooms), JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            respond(['success' => false, 'error' => 'Oda listesi kaydedilemedi'], 500);
        }

        $oldDir = $targetDir . roomToDir($oldRoom) . '/';
        $newDir = $targetDir . roomToDir($newRoom) . '/';
        if (is_dir($oldDir) && !is_dir($newDir) && !rename($oldDir, $newDir)) {
            respond(['success' => false, 'error' => 'Oda dizini taşınamadı'], 500);
        }

        respond(['success' => true, 'newRoom' => $newRoom]);
    }

    if ($action === 'delete') {
        $roomToDelete = sanitizeRoom((string) ($input['room'] ?? ''));

        if ($roomToDelete === '' || strtolower($roomToDelete) === 'default') {
            respond(['success' => false, 'error' => 'Geçersiz oda'], 400);
        }

        $rooms = array_values(array_filter($rooms, static function ($room) use ($roomToDelete) {
            return trim((string) $room) !== $roomToDelete;
        }));

        if (file_put_contents($roomsFile, json_encode($rooms, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            respond(['success' => false, 'error' => 'Oda listesi kaydedilemedi'], 500);
        }

        $roomDir = $targetDir . roomToDir($roomToDelete) . '/';
        if (is_dir($roomDir)) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($roomDir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($files as $fileinfo) {
                $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
                @$todo($fileinfo->getRealPath());
            }
            @rmdir($roomDir);
        }

        respond(['success' => true]);
    }

    $newRoom = sanitizeRoom((string) ($input['room'] ?? ''));

    if ($newRoom === '') {
        respond(['success' => false, 'error' => 'Oda adı gerekli'], 400);
    }

    $normalizedNew = strtolower(str_replace(' ', '', $newRoom));
    $rooms = array_values(array_filter($rooms, static function ($room) use ($newRoom, $normalizedNew) {
        $current = trim(strtolower((string) $room));
        return $current !== strtolower($newRoom) && str_replace(' ', '', $current) !== $normalizedNew;
    }));

    array_unshift($rooms, $newRoom);

    if (file_put_contents($roomsFile, json_encode($rooms, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
        respond(['success' => false, 'error' => 'Oda listesi kaydedilemedi'], 500);
    }

    $roomDir = $targetDir . roomToDir($newRoom) . '/';
    if (!is_dir($roomDir) && !mkdir($roomDir, 0755, true) && !is_dir($roomDir)) {
        respond(['success' => false, 'error' => 'Oda dizini oluşturulamadı'], 500);
    }

    respond(['success' => true]);
}

$rooms = [];
if (file_exists($roomsFile)) {
    $loaded = json_decode((string) file_get_contents($roomsFile), true);
    if (is_array($loaded)) {
        $rooms = $loaded;
    }
}

$existingSanitized = array_map(static function ($room) {
    return roomToDir((string) $room);
}, $rooms);

$physicalDirs = glob($targetDir . '*', GLOB_ONLYDIR);
if (is_array($physicalDirs)) {
    foreach ($physicalDirs as $dirPath) {
        $folderName = basename($dirPath);
        if (in_array($folderName, ['default', 'ratelimit', '.', '..'], true)) {
            continue;
        }
        if (!in_array($folderName, $existingSanitized, true)) {
            $rooms[] = $folderName;
        }
    }
}

$defaultVariants = ['default', 'varsayilan', 'varsayılan', 'varsaylan'];
$rooms = array_values(array_filter($rooms, static function ($room) use ($defaultVariants) {
    $trimmed = trim((string) $room);
    $lower = function_exists('mb_strtolower') ? mb_strtolower($trimmed, 'UTF-8') : strtolower($trimmed);
    $norm = str_replace(' ', '', $lower);
    return !in_array($lower, $defaultVariants, true) && !in_array($norm, $defaultVariants, true);
}));

$rooms = array_values(array_unique($rooms));
$rooms[] = 'default';

respond([
    'success' => true,
    'rooms' => $rooms,
]);
