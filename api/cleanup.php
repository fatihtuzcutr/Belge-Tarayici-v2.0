<?php
/**
 * Sistem temizlik ve bakim araci
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Authentication — set ADMIN_KEY in environment or config
$adminKey = $_GET['key'] ?? '';
$validKey = $_ENV['ADMIN_KEY'] ?? (defined('ADMIN_KEY') ? ADMIN_KEY : '');
if (empty($validKey) || !hash_equals($validKey, $adminKey)) {
    ResponseHelper::forbidden('Geçersiz yetki');
}

$action = $_GET['action'] ?? 'status';
$fileManager = FileManager::getInstance();
$cache = Cache::getInstance();
$logger = Logger::getInstance();

switch ($action) {
    case 'status':
        $diskUsage = $fileManager->getDiskUsage();
        $cacheFiles = count(glob(CACHE_PATH . '/*.cache'));
        $logFiles = count(glob(LOG_PATH . '/*.log'));
        
        ResponseHelper::success([
            'disk_usage' => $diskUsage,
            'cache_files' => $cacheFiles,
            'log_files' => $logFiles,
            'timestamp' => time()
        ]);
        break;
        
    case 'cleanup_files':
        $result = $fileManager->cleanupAllRooms();
        $logger->info("Manual cleanup executed", $result);
        ResponseHelper::success($result, 'Dosya temizligi tamamlandi');
        break;
        
    case 'cleanup_cache':
        $cleaned = $cache->cleanup();
        $logger->info("Cache cleanup executed", ['cleaned' => $cleaned]);
        ResponseHelper::success(['cleaned' => $cleaned], 'Cache temizligi tamamlandi');
        break;
        
    case 'cleanup_logs':
        $logFiles = glob(LOG_PATH . '/*.log');
        $cleaned = 0;
        $cutoff = time() - (7 * 24 * 3600); // 7 gün
        
        foreach ($logFiles as $logFile) {
            if (filemtime($logFile) < $cutoff) {
                unlink($logFile);
                $cleaned++;
            }
        }
        
        $logger->info("Log cleanup executed", ['cleaned' => $cleaned]);
        ResponseHelper::success(['cleaned' => $cleaned], 'Log temizligi tamamlandi');
        break;
        
    case 'full_cleanup':
        $fileResult = $fileManager->cleanupAllRooms();
        $cacheResult = $cache->cleanup();
        
        $result = [
            'files_deleted' => $fileResult['deleted'],
            'cache_cleaned' => $cacheResult,
            'total_operations' => $fileResult['deleted'] + $cacheResult
        ];
        
        $logger->info("Full cleanup executed", $result);
        ResponseHelper::success($result, 'Tam temizlik tamamlandi');
        break;
        
    default:
        ResponseHelper::error('Geçersiz islem');
}

