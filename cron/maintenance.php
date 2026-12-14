#!/usr/bin/env php
<?php
/**
 * Otomatik bakim scripti
 * Cron job olarak çalıştırılmalı (ör. her 5 dakikada bir): *\/5 * * * * /usr/bin/php /path/to/maintenance.php
 */

require_once __DIR__ . '/../includes/bootstrap.php';

$logger = Logger::getInstance();
$fileManager = FileManager::getInstance();
$cache = Cache::getInstance();

$logger->info("Maintenance script started");

try {
    // 1. Dosya temizligi
    $fileResult = $fileManager->cleanupAllRooms();
    $logger->info("File cleanup completed", $fileResult);
    
    // 2. Cache temizligi
    $cacheResult = $cache->cleanup();
    $logger->info("Cache cleanup completed", ['cleaned' => $cacheResult]);
    
    // 3. Eski log dosyalarini temizle (7 günden eski)
    $logFiles = glob(LOG_PATH . '/*.log');
    $logsCleaned = 0;
    $cutoff = time() - (7 * 24 * 3600);
    
    foreach ($logFiles as $logFile) {
        if (filemtime($logFile) < $cutoff) {
            unlink($logFile);
            $logsCleaned++;
        }
    }
    
    // 4. Disk kullanimi kontrolü
    $diskUsage = $fileManager->getDiskUsage();
    $freeSpaceGB = $diskUsage['free_space'] / (1024 * 1024 * 1024);
    
    if ($freeSpaceGB < 1) { // 1GB'dan az bos alan
        $logger->warning("Low disk space", [
            'free_space_gb' => round($freeSpaceGB, 2),
            'total_files' => $diskUsage['file_count']
        ]);
    }
    
    $logger->info("Maintenance script completed", [
        'files_deleted' => $fileResult['deleted'],
        'cache_cleaned' => $cacheResult,
        'logs_cleaned' => $logsCleaned,
        'free_space_gb' => round($freeSpaceGB, 2)
    ]);
    
    echo "Maintenance completed successfully\n";
    
} catch (Exception $e) {
    $logger->error("Maintenance script failed: " . $e->getMessage());
    echo "Maintenance failed: " . $e->getMessage() . "\n";
    exit(1);
}


