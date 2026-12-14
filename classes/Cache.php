<?php
/**
 * Basit dosya tabanlı cache sistemi
 */
class Cache {
    private static $instance = null;
    private $cachePath;
    
    private function __construct() {
        $this->cachePath = CACHE_PATH;
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function get($key, $default = null) {
        if (!CACHE_ENABLED) {
            return $default;
        }
        
        $filename = $this->getCacheFilename($key);
        
        if (!file_exists($filename)) {
            return $default;
        }
        
        $data = json_decode(file_get_contents($filename), true);
        
        if (!$data || $data['expires'] < time()) {
            $this->delete($key);
            return $default;
        }
        
        return $data['value'];
    }
    
    public function set($key, $value, $ttl = null) {
        if (!CACHE_ENABLED) {
            return false;
        }
        
        $ttl = $ttl ?? CACHE_TTL;
        $filename = $this->getCacheFilename($key);
        
        $data = [
            'value' => $value,
            'expires' => time() + $ttl,
            'created' => time()
        ];
        
        return file_put_contents($filename, json_encode($data), LOCK_EX) !== false;
    }
    
    public function delete($key) {
        $filename = $this->getCacheFilename($key);
        if (file_exists($filename)) {
            return unlink($filename);
        }
        return true;
    }
    
    public function clear() {
        $files = glob($this->cachePath . '/*.cache');
        foreach ($files as $file) {
            unlink($file);
        }
        return true;
    }
    
    public function cleanup() {
        $files = glob($this->cachePath . '/*.cache');
        $cleaned = 0;
        
        foreach ($files as $file) {
            $data = json_decode(file_get_contents($file), true);
            if (!$data || $data['expires'] < time()) {
                unlink($file);
                $cleaned++;
            }
        }
        
        Logger::getInstance()->info("Cache cleanup: {$cleaned} files removed");
        return $cleaned;
    }
    
    private function getCacheFilename($key) {
        return $this->cachePath . '/' . md5($key) . '.cache';
    }
}