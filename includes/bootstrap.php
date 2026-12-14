<?php
/**
 * Uygulama baslatma dosyasi
 * Tüm PHP dosyalarinda bu dosyayi include edin
 */

// Konfigürasyonu yükle
require_once __DIR__ . '/../config/config.php';

// Siniflari yükle
require_once __DIR__ . '/../classes/Logger.php';
require_once __DIR__ . '/../classes/Cache.php';
require_once __DIR__ . '/../classes/RateLimiter.php';
require_once __DIR__ . '/../classes/FileManager.php';
require_once __DIR__ . '/../classes/ResponseHelper.php';
require_once __DIR__ . '/../classes/EventStream.php';

// Global hata yakalayici
set_error_handler(function($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    
    Logger::getInstance()->error("PHP Error: {$message}", [
        'severity' => $severity,
        'file' => $file,
        'line' => $line
    ]);
    
    if (!APP_DEBUG) {
        return true; // Hatayi gizle
    }
    
    return false; // Varsayilan hata gösterimini kullan
});

// Fatal hata yakalayici
register_shutdown_function(function() {
    $error = error_get_last();
    if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        Logger::getInstance()->error("Fatal Error: {$error['message']}", [
            'file' => $error['file'],
            'line' => $error['line']
        ]);
        
        if (!headers_sent()) {
            ResponseHelper::serverError('A fatal error occurred');
        }
    }
});

// Exception yakalayici
set_exception_handler(function($exception) {
    Logger::getInstance()->error("Uncaught Exception: {$exception->getMessage()}", [
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString()
    ]);
    
    if (!headers_sent()) {
        ResponseHelper::serverError('An unexpected error occurred');
    }
});

// Cache temizligi (her 100 istekte bir)
if (rand(1, 100) === 1) {
    Cache::getInstance()->cleanup();
}

// CORS headers
ResponseHelper::setCorsHeaders();

