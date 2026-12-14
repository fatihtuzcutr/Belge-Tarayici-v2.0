<?php
/**
 * Standart API response helper
 */
class ResponseHelper {
    
    public static function success($data = null, $message = null) {
        $response = ['success' => true];
        
        if ($message) {
            $response['message'] = $message;
        }
        
        if ($data !== null) {
            $response['data'] = $data;
        }
        
        self::sendJson($response);
    }
    
    public static function error($message, $code = 400, $details = null) {
        http_response_code($code);
        
        $response = [
            'success' => false,
            'error' => $message
        ];
        
        if ($details && APP_DEBUG) {
            $response['details'] = $details;
        }
        
        Logger::getInstance()->error("API Error: {$message}", [
            'code' => $code,
            'details' => $details,
            'request_uri' => $_SERVER['REQUEST_URI'] ?? '',
            'method' => $_SERVER['REQUEST_METHOD'] ?? ''
        ]);
        
        self::sendJson($response);
    }
    
    public static function notFound($message = 'Resource not found') {
        self::error($message, 404);
    }
    
    public static function forbidden($message = 'Access denied') {
        self::error($message, 403);
    }
    
    public static function tooManyRequests($message = 'Too many requests') {
        self::error($message, 429);
    }
    
    public static function serverError($message = 'Internal server error') {
        self::error($message, 500);
    }
    
    public static function json($data) {
        self::sendJson($data);
    }

    private static function sendJson($data) {
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    public static function setCorsHeaders() {
        header("Access-Control-Allow-Origin: *");
        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
        header("Access-Control-Allow-Headers: Content-Type, Authorization");
        
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;
        }
    }
}