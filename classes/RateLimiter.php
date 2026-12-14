<?php
/**
 * Gelişmiş rate limiting sistemi
 */
class RateLimiter {
    private static $instance = null;
    private $cache;
    private $logger;
    
    private function __construct() {
        $this->cache = Cache::getInstance();
        $this->logger = Logger::getInstance();
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function checkLimit($key, $limit = null, $window = null) {
        $limit = $limit ?? RATE_LIMIT_UPLOAD;
        $window = $window ?? RATE_LIMIT_WINDOW;
        
        $cacheKey = "rate_limit:" . md5($key);
        $data = $this->cache->get($cacheKey, ['count' => 0, 'start' => time()]);
        
        $now = time();
        
        // Pencere sıfırlandı mı?
        if ($now - $data['start'] >= $window) {
            $data = ['count' => 0, 'start' => $now];
        }
        
        $data['count']++;
        $this->cache->set($cacheKey, $data, $window);
        
        $allowed = $data['count'] <= $limit;
        
        if (!$allowed) {
            $this->logger->warning("Rate limit exceeded", [
                'key' => $key,
                'count' => $data['count'],
                'limit' => $limit
            ]);
        }
        
        return $allowed;
    }
    
    public function getRemainingRequests($key, $limit = null, $window = null) {
        $limit = $limit ?? RATE_LIMIT_UPLOAD;
        $window = $window ?? RATE_LIMIT_WINDOW;
        
        $cacheKey = "rate_limit:" . md5($key);
        $data = $this->cache->get($cacheKey, ['count' => 0, 'start' => time()]);
        
        $now = time();
        
        if ($now - $data['start'] >= $window) {
            return $limit;
        }
        
        return max(0, $limit - $data['count']);
    }
}