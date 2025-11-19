<?php
/**
 * ===============================================
 * Ultra PTSP System 100x - Fixed Configuration
 * PHP 5 Compatible | No Function Conflicts
 * Created: August 2025
 * ===============================================
 */

// Prevent direct access
if (!defined('PTSP_ACCESS')) {
    define('PTSP_ACCESS', true);
}

// Error reporting for development (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ===============================================
// SYSTEM CONSTANTS
// ===============================================

// Application Information
define('APP_NAME', 'PTSP Ultra System 100x');
define('APP_VERSION', '100.0.1');
define('APP_DESCRIPTION', 'Premium Document Management System');
define('APP_AUTHOR', 'Ultra Development Team');
define('APP_URL', 'http://localhost/surat/');

// System Paths
define('BASE_PATH', dirname(__FILE__) . '/');
define('UPLOAD_PATH', BASE_PATH . 'uploads/');
define('BACKUP_PATH', BASE_PATH . 'backups/');
define('LOG_PATH', BASE_PATH . 'logs/');
define('TEMP_PATH', BASE_PATH . 'temp/');

// System Configuration
define('TIMEZONE', 'Asia/Jakarta');
define('DEFAULT_LANGUAGE', 'id');
define('DEFAULT_THEME', 'dark-graphite');

// Security Settings
define('SESSION_TIMEOUT', 86400); // 24 hours in seconds
define('REMEMBER_TOKEN_LIFETIME', 30 * 24 * 60 * 60); // 30 days
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 minutes
define('CSRF_TOKEN_LIFETIME', 3600); // 1 hour

// File Upload Settings
define('MAX_FILE_SIZE', 10485760); // 10MB in bytes
define('ALLOWED_FILE_TYPES', 'pdf,doc,docx,jpg,jpeg,png,txt,xlsx,xls,ppt,pptx');
define('UPLOAD_DIRECTORY', 'uploads/');

// Pagination Settings
define('RECORDS_PER_PAGE', 20);
define('MAX_RECORDS_PER_PAGE', 100);

// ===============================================
// DATABASE CONFIGURATION - PHP 5 Compatible
// ===============================================

// Primary Database Configuration
$db_config = array(
    'host' => 'localhost',
    'username' => 'root',
    'password' => '',
    'database' => 'ptsp_ultra_db',
    'charset' => 'utf8',
    'port' => 3306
);

// ===============================================
// ENHANCED DATABASE CONNECTION - PHP 5 Compatible
// ===============================================

class DatabaseConnection {
    private static $instance = null;
    private $connection = null;
    private $config = array();
    
    private function __construct($config) {
        $this->config = $config;
        $this->connect();
    }
    
    public static function getInstance($config = null) {
        if (self::$instance === null) {
            global $db_config;
            $config = $config ? $config : $db_config;
            self::$instance = new self($config);
        }
        return self::$instance;
    }
    
    private function connect() {
        try {
            // Main connection - PHP 5 compatible
            $this->connection = mysqli_connect(
                $this->config['host'],
                $this->config['username'],
                $this->config['password'],
                $this->config['database'],
                $this->config['port']
            );
            
            if (!$this->connection) {
                throw new Exception('Database connection failed: ' . mysqli_connect_error());
            }
            
            // Set charset
            mysqli_set_charset($this->connection, $this->config['charset']);
            
            // Set timezone
            mysqli_query($this->connection, "SET time_zone = '" . date('P') . "'");
            
        } catch (Exception $e) {
            die('Database connection failed: ' . $e->getMessage());
        }
    }
    
    public function getConnection() {
        if (!$this->connection || mysqli_ping($this->connection) === false) {
            $this->connect();
        }
        return $this->connection;
    }
}

// ===============================================
// HELPER FUNCTIONS - PHP 5 Compatible (NO CONFLICTS)
// ===============================================

/**
 * Get database connection instance
 */
function getConnection() {
    global $db_config;
    return DatabaseConnection::getInstance($db_config)->getConnection();
}

/**
 * Sanitize input data - PHP 5 Compatible
 */
function sanitizeInput($data, $type = 'string') {
    if (is_array($data)) {
        $sanitized = array();
        foreach ($data as $key => $value) {
            $sanitized[sanitizeInput($key)] = sanitizeInput($value, $type);
        }
        return $sanitized;
    }
    
    // Remove whitespace
    $data = trim($data);
    
    // Remove backslashes
    $data = stripslashes($data);
    
    // Convert special characters to HTML entities
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    
    // Type-specific sanitization
    switch ($type) {
        case 'int':
            return (int) filter_var($data, FILTER_SANITIZE_NUMBER_INT);
        case 'float':
            return (float) filter_var($data, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
        case 'email':
            return filter_var($data, FILTER_SANITIZE_EMAIL);
        case 'url':
            return filter_var($data, FILTER_SANITIZE_URL);
        case 'string':
        default:
            return filter_var($data, FILTER_SANITIZE_STRING);
    }
}

/**
 * Generate secure random token - NO CONFLICT VERSION
 */
function generateToken($length = 32) {
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $token = '';
    for ($i = 0; $i < $length; $i++) {
        $token .= $characters[rand(0, strlen($characters) - 1)];
    }
    return $token;
}

/**
 * Format file size
 */
function formatFileSize($bytes, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    
    return round($bytes, $precision) . ' ' . $units[$i];
}

/**
 * Format date for display
 */
function formatDate($date, $format = 'd/m/Y H:i') {
    if (empty($date) || $date == '0000-00-00' || $date == '0000-00-00 00:00:00') {
        return '-';
    }
    return date($format, strtotime($date));
}

/**
 * Log system activity
 */
function logActivity($user_id, $action, $table_name = null, $record_id = null, $details = null) {
    try {
        $conn = getConnection();
        
        // Check if table exists first
        $table_check = mysqli_query($conn, "SHOW TABLES LIKE 'activity_log'");
        if ($table_check && mysqli_num_rows($table_check) > 0) {
            $ip_address = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
            $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
            $details_json = $details ? json_encode($details) : null;
            
            $sql = "INSERT INTO activity_log (user_id, action, table_name, record_id, details, ip_address, user_agent, created_at) 
                    VALUES (" . intval($user_id) . ", 
                            '" . mysqli_real_escape_string($conn, $action) . "', 
                            '" . mysqli_real_escape_string($conn, $table_name) . "', 
                            " . ($record_id ? intval($record_id) : 'NULL') . ", 
                            '" . mysqli_real_escape_string($conn, $details_json) . "', 
                            '" . mysqli_real_escape_string($conn, $ip_address) . "', 
                            '" . mysqli_real_escape_string($conn, $user_agent) . "', 
                            NOW())";
            
            mysqli_query($conn, $sql);
        }
    } catch (Exception $e) {
        error_log('Activity logging failed: ' . $e->getMessage());
    }
}

/**
 * Check if user has permission
 */
function hasPermission($required_level, $user_level = null) {
    if ($user_level === null) {
        $user_level = isset($_SESSION['level']) ? $_SESSION['level'] : 'guest';
    }
    
    $level_hierarchy = array('guest' => 0, 'staff' => 1, 'petugas' => 2, 'kepsek' => 3, 'admin' => 4);
    
    $required_numeric = isset($level_hierarchy[$required_level]) ? $level_hierarchy[$required_level] : 0;
    $user_numeric = isset($level_hierarchy[$user_level]) ? $level_hierarchy[$user_level] : 0;
    
    return $user_numeric >= $required_numeric;
}

/**
 * Redirect with message
 */
function redirectWithMessage($url, $message, $type = 'info') {
    $_SESSION['flash_message'] = array(
        'message' => $message,
        'type' => $type,
        'timestamp' => time()
    );
    header('Location: ' . $url);
    exit;
}

/**
 * Get and clear flash message
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = $_SESSION['flash_message'];
        unset($_SESSION['flash_message']);
        
        // Check if message is not too old (5 minutes max)
        if (time() - $message['timestamp'] < 300) {
            return $message;
        }
    }
    return null;
}

/**
 * Create upload directory if not exists
 */
function createUploadDirectory($path) {
    if (!file_exists($path)) {
        return mkdir($path, 0755, true);
    }
    return true;
}

// ===============================================
// SYSTEM INITIALIZATION
// ===============================================

// Set timezone
date_default_timezone_set(TIMEZONE);

// Start session if not already started
if (session_status() == PHP_SESSION_NONE) {
    // Secure session settings
    ini_set('session.cookie_httponly', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']) ? 1 : 0);
    ini_set('session.use_strict_mode', 1);
    
    session_start();
}

// Create necessary directories
$directories = array(UPLOAD_PATH, BACKUP_PATH, LOG_PATH, TEMP_PATH);
foreach ($directories as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0755, true);
    }
}

// Initialize database connection on first load
try {
    $db_instance = DatabaseConnection::getInstance($db_config);
    
    // Test connection
    $test_query = mysqli_query(getConnection(), "SELECT 1");
    if (!$test_query) {
        throw new Exception('Database query test failed');
    }
    
} catch (Exception $e) {
    die('System initialization failed: ' . $e->getMessage() . '<br>Please check your database configuration.');
}

?>