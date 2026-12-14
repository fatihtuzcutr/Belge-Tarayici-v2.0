<?php
/**
 * Dosya yönetimi ve temizlik islemleri
 */
class FileManager {
    private static $instance = null;
    private $logger;
    private $cache;
    
    private function __construct() {
        $this->logger = Logger::getInstance();
        $this->cache = Cache::getInstance();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Oda için dosya listesi (cache'li)
     */
    public function getRoomFiles($room) {
        $cacheKey = "room_files:{$room}";
        $cached = $this->cache->get($cacheKey);
        
        if ($cached !== null) {
            return $cached;
        }
        
        $dir = UPLOAD_PATH . "/{$room}/";
        $files = [];
        
        if (!is_dir($dir)) {
            return $files;
        }
        
        $iterator = new DirectoryIterator($dir);
        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isDot() || !$fileInfo->isFile()) {
                continue;
            }
            
            $filename = $fileInfo->getFilename();
            $ext = strtolower($fileInfo->getExtension());
            
            // Sistem dosyalarini atla
            if (in_array($filename, ['latest.json', 'drawings.txt']) || 
                strpos($filename, 'drawings_page_') === 0) {
                continue;
            }
            
            if (in_array($ext, ALLOWED_EXTENSIONS)) {
                $files[] = [
                    'name' => $filename,
                    'size' => $fileInfo->getSize(),
                    'mtime' => $fileInfo->getMTime(),
                    'ext' => $ext,
                    'protected' => strpos($filename, '_protected') !== false
                ];
            }
        }
        
        // Tarihe göre sirala (yeni Önce)
        usort($files, function($a, $b) {
            return $b['mtime'] - $a['mtime'];
        });
        
        // Cache'e kaydet (5 dakika)
        $this->cache->set($cacheKey, $files, 300);
        
        return $files;
    }
    
    /**
     * Oda temizligi (performansli)
     */
    public function cleanupRoom($room) {
        $dir = UPLOAD_PATH . "/{$room}/";
        
        if (!is_dir($dir)) {
            return ['deleted' => 0, 'errors' => 0];
        }
        
        $files = $this->getRoomFiles($room);
        $deleted = 0;
        $errors = 0;
        $now = time();
        
        foreach ($files as $index => $file) {
            $shouldDelete = false;
            $filePath = $dir . $file['name'];
            
            // Korumali dosyalari atla
            if ($file['protected']) {
                continue;
            }
            
            // Yas kontrolü
            if ($now - $file['mtime'] > (FILE_RETENTION_HOURS * 3600)) {
                $shouldDelete = true;
            }
            // Sayi kontrolü (korumali olmayanlar için)
            elseif ($index >= MAX_FILES_PER_ROOM) {
                $shouldDelete = true;
            }
            
            if ($shouldDelete && file_exists($filePath)) {
                if (unlink($filePath)) {
                    $deleted++;
                } else {
                    $errors++;
                }
            }
        }
        
        // Cache'i temizle
        $this->cache->delete("room_files:{$room}");
        
        $this->logger->info("Room cleanup completed", [
            'room' => $room,
            'deleted' => $deleted,
            'errors' => $errors
        ]);
        
        return ['deleted' => $deleted, 'errors' => $errors];
    }
    
    /**
     * Tüm odalari temizle
     */
    public function cleanupAllRooms() {
        $uploadDir = UPLOAD_PATH;
        $totalDeleted = 0;
        $totalErrors = 0;
        
        if (!is_dir($uploadDir)) {
            return ['deleted' => 0, 'errors' => 0];
        }
        
        $iterator = new DirectoryIterator($uploadDir);
        foreach ($iterator as $dirInfo) {
            if ($dirInfo->isDot() || !$dirInfo->isDir()) {
                continue;
            }
            
            $roomName = $dirInfo->getFilename();
            if ($roomName === 'ratelimit') {
                continue;
            }
            
            $result = $this->cleanupRoom($roomName);
            $totalDeleted += $result['deleted'];
            $totalErrors += $result['errors'];
        }
        
        return ['deleted' => $totalDeleted, 'errors' => $totalErrors];
    }
    
    /**
     * Dosya boyutu formatla
     */
    public function formatFileSize($bytes) {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        
        $bytes /= pow(1024, $pow);
        
        return round($bytes, 2) . ' ' . $units[$pow];
    }
    
    /**
     * Disk kullanimi bilgisi
     */
    public function getDiskUsage() {
        $totalSize = 0;
        $fileCount = 0;
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(UPLOAD_PATH)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $totalSize += $file->getSize();
                $fileCount++;
            }
        }
        
        return [
            'total_size' => $totalSize,
            'total_size_formatted' => $this->formatFileSize($totalSize),
            'file_count' => $fileCount,
            'free_space' => disk_free_space(UPLOAD_PATH),
            'free_space_formatted' => $this->formatFileSize(disk_free_space(UPLOAD_PATH))
        ];
    }
}


