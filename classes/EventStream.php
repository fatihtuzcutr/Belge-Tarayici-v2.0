<?php
/**
 * SSE (Server-Sent Events) Yardımcı Sınıfı
 * Dosya tabanlı event kuyruğu ile real-time iletişim
 */
class EventStream {
    private static $instance = null;
    
    private function __construct() {}
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Bir odaya event yaz (upload, drawing, link vb. tarafından çağrılır)
     */
    public function pushEvent(string $room, string $type, array $data = []): bool {
        $eventsDir = UPLOAD_PATH . "/{$room}";
        if (!is_dir($eventsDir)) {
            mkdir($eventsDir, 0755, true);
        }
        
        $eventFile = $eventsDir . '/events.jsonl';
        $event = [
            'type'      => $type,
            'data'      => $data,
            'timestamp' => microtime(true),
            'id'        => bin2hex(random_bytes(8))
        ];
        
        $line = json_encode($event, JSON_UNESCAPED_UNICODE) . "\n";
        return file_put_contents($eventFile, $line, FILE_APPEND | LOCK_EX) !== false;
    }
    
    /**
     * Belirli bir offset'ten sonraki eventleri oku
     */
    public function readEvents(string $room, int $afterLine = 0): array {
        $eventFile = UPLOAD_PATH . "/{$room}/events.jsonl";
        
        if (!file_exists($eventFile)) {
            return ['events' => [], 'offset' => 0];
        }
        
        $events = [];
        $lineNum = 0;
        $handle = fopen($eventFile, 'r');
        
        if (!$handle) {
            return ['events' => [], 'offset' => $afterLine];
        }
        
        while (($line = fgets($handle)) !== false) {
            $lineNum++;
            if ($lineNum <= $afterLine) continue;
            
            $line = trim($line);
            if (empty($line)) continue;
            
            $event = json_decode($line, true);
            if ($event) {
                $events[] = $event;
            }
        }
        
        fclose($handle);
        return ['events' => $events, 'offset' => $lineNum];
    }
    
    /**
     * Event dosyasını temizle (çok büyürse)
     */
    public function truncateEvents(string $room, int $keepLastN = 100): void {
        $eventFile = UPLOAD_PATH . "/{$room}/events.jsonl";
        if (!file_exists($eventFile)) return;
        
        $lines = file($eventFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (count($lines) <= $keepLastN) return;
        
        $lines = array_slice($lines, -$keepLastN);
        file_put_contents($eventFile, implode("\n", $lines) . "\n", LOCK_EX);
    }
    
    /**
     * SSE bağlantısı başlat (stream.php tarafından çağrılır)
     */
    public function startStream(string $room): void {
        // SSE Headers
        header('Content-Type: text/event-stream');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no'); // nginx buffering'i kapat
        header('Access-Control-Allow-Origin: *');
        
        // PHP output buffering'i kapat
        while (ob_get_level()) ob_end_clean();
        
        // Timeout'u uzat (5 dakika)
        set_time_limit(300);
        ini_set('max_execution_time', '300');
        
        $offset = intval($_GET['offset'] ?? 0);
        $lastImageMtime = intval($_GET['imgMtime'] ?? 0);
        
        $latestFile = UPLOAD_PATH . "/{$room}/latest.json";
        
        // İlk bağlantıda mevcut durumu gönder
        $this->sendSSE('connected', ['room' => $room, 'time' => time()]);
        
        $heartbeatInterval = 15; // saniye
        $lastHeartbeat = time();
        $maxDuration = 120; // 2 dakika sonra yeniden bağlansın
        $startTime = time();
        
        while (true) {
            if (connection_aborted()) break;
            if ((time() - $startTime) >= $maxDuration) {
                $this->sendSSE('reconnect', ['reason' => 'timeout']);
                break;
            }
            
            $changed = false;
            
            // 1. Image/Link değişikliği kontrol
            clearstatcache(true, $latestFile);
            if (file_exists($latestFile)) {
                $mtime = filemtime($latestFile);
                if ($mtime > $lastImageMtime) {
                    $lastImageMtime = $mtime;
                    $data = json_decode(file_get_contents($latestFile), true);
                    if ($data) {
                        $this->sendSSE('projection', $data);
                        $changed = true;
                    }
                }
            }
            
            // 2. Event kuyruğu kontrol
            $result = $this->readEvents($room, $offset);
            if (!empty($result['events'])) {
                foreach ($result['events'] as $event) {
                    $this->sendSSE($event['type'], $event['data']);
                }
                $offset = $result['offset'];
                $changed = true;
            }
            
            // 3. Heartbeat
            if ((time() - $lastHeartbeat) >= $heartbeatInterval) {
                $this->sendSSE('heartbeat', ['time' => time()]);
                $lastHeartbeat = time();
            }
            
            // Değişiklik yoksa bekle, varsa hemen tekrar kontrol et
            if (!$changed) {
                usleep(500000); // 500ms
            } else {
                usleep(100000); // 100ms
            }
        }
    }
    
    /**
     * SSE formatında event gönder
     */
    private function sendSSE(string $event, array $data): void {
        echo "event: {$event}\n";
        echo "data: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n\n";
        
        if (ob_get_level()) ob_flush();
        flush();
    }
}
