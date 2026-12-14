<?php
/**
 * Merkezi Konfigürasyon Dosyası
 * Tüm ayarları buradan yönetiyoruz
 */

// Hata raporlama ayarları
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/php_errors.log');

// Uygulama ayarları
define('APP_NAME', 'Belge Tarayıcı');
define('APP_VERSION', '2.0.0');
define('APP_DEBUG', false);

// Dosya yolu ayarları
define('BASE_PATH', dirname(__DIR__));
define('UPLOAD_PATH', BASE_PATH . '/uploads');
define('CACHE_PATH', BASE_PATH . '/cache');
define('LOG_PATH', BASE_PATH . '/logs');

// Dosya ayarları
define('MAX_FILE_SIZE', 16 * 1024 * 1024); // 16MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
define('ALLOWED_MIME_TYPES', [
    'image/jpeg', 
    'image/png', 
    'image/webp', 
    'application/pdf'
]);

// Cache ayarları
define('CACHE_ENABLED', true);
define('CACHE_TTL', 3600); // 1 saat
define('STATIC_CACHE_TTL', 86400); // 24 saat

// Rate limiting ayarları
define('RATE_LIMIT_UPLOAD', 20);
define('RATE_LIMIT_DRAW', 120);
define('RATE_LIMIT_WINDOW', 60);

// Temizlik ayarları
define('MAX_FILES_PER_ROOM', 100);
define('FILE_RETENTION_HOURS', 168); // 7 gün

// API ayarları
define('GEMINI_API_KEY', $_ENV['GEMINI_API_KEY'] ?? '');
define('GEMINI_MODELS', [
    'gemini-2.5-flash',
    'gemini-flash-latest',
    'gemini-2.0-flash',
    'gemini-2.5-pro'
]);

// Admin ayarları
define('ADMIN_KEY', $_ENV['ADMIN_KEY'] ?? 'cleanup_2024');

// Veritabanı ayarları (gelecek için)
define('DB_HOST', $_ENV['DB_HOST'] ?? 'localhost');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'belge_tarayici');
define('DB_USER', $_ENV['DB_USER'] ?? 'root');
define('DB_PASS', $_ENV['DB_PASS'] ?? '');

// Gerekli dizinleri oluştur
$directories = [UPLOAD_PATH, CACHE_PATH, LOG_PATH];
foreach ($directories as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0755, true);
    }
}