<?php
/**
 * SharePage Common Functions
 *
 * Contains shared functions for security, validation, and utility purposes.
 */

require_once __DIR__ . '/config.php';

// Load configuration
$config = include __DIR__ . '/config.php';

/**
 * Initialize secure session
 */
function initialize_session() {
    global $config;

    // Check if HTTPS is available
    $is_https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $_SERVER['SERVER_PORT'] == 443;

    // Enforce HTTPS if required
    if ($config['require_https'] && !$is_https) {
        header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']);
        exit;
    }

    // Start secure session
    session_start([
        'cookie_secure' => $is_https,
        'cookie_httponly' => true,
        'use_strict_mode' => true,
        'cookie_samesite' => 'Strict'
    ]);

    // Regenerate session ID periodically
    if (!isset($_SESSION['last_regeneration']) || (time() - $_SESSION['last_regeneration']) > 300) {
        session_regenerate_id(true);
        $_SESSION['last_regeneration'] = time();
    }
}

/**
 * Generate CSRF token
 */
function generate_csrf_token() {
    global $config;

    if (!isset($_SESSION['csrf_token']) || empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes($config['csrf_token_length']));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token
 */
function validate_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Output CSRF token as HTML input field
 */
function csrf_field() {
    $token = generate_csrf_token();
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token) . '">';
}

/**
 * Redirect with message
 */
function redirect_with_message($message, $status = 'error') {
    $base_url = strtok($_SERVER['REQUEST_URI'], '?');
    header('Location: ' . $base_url . '?message=' . urlencode($message) . '&status=' . $status);
    exit;
}

/**
 * Check if admin is authenticated
 */
function is_admin_authenticated() {
    global $config;

    // Check session timeout
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $config['session_timeout']) {
        unset($_SESSION['isAdminAuthenticated']);
        return false;
    }

    return isset($_SESSION['isAdminAuthenticated']) && $_SESSION['isAdminAuthenticated'];
}

/**
 * Verify admin password
 */
function verify_admin_password($password) {
    global $config;
    return hash_equals($config['admin_password'], $password);
}

/**
 * Log security event
 */
function log_security_event($event, $details = []) {
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'event' => $event,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
        'details' => $details
    ];

    $log_file = __DIR__ . '/security.log';
    file_put_contents($log_file, json_encode($log_entry) . "\n", FILE_APPEND | LOCK_EX);
}

/**
 * Sanitize input
 */
function sanitize_input($input, $type = 'string') {
    if ($type === 'string') {
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    } elseif ($type === 'email') {
        return filter_var(trim($input), FILTER_SANITIZE_EMAIL);
    } elseif ($type === 'int') {
        return filter_var(trim($input), FILTER_SANITIZE_NUMBER_INT);
    }

    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate file upload
 */
function validate_file_upload($file_info) {
    global $config;

    // Check if file was uploaded
    if ($file_info['error'] !== UPLOAD_ERR_OK) {
        return ['valid' => false, 'error' => 'File upload error: ' . $file_info['error']];
    }

    // Check file size
    if ($file_info['size'] > $config['max_file_size']) {
        return ['valid' => false, 'error' => 'File size exceeds maximum limit'];
    }

    // Check file size is not zero
    if ($file_info['size'] === 0) {
        return ['valid' => false, 'error' => 'Uploaded file is empty'];
    }

    // Check MIME type using finfo for better security
    if (!extension_loaded('fileinfo')) {
        return ['valid' => false, 'error' => 'Fileinfo extension not available'];
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file_info['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mime_type, $config['allowed_mime_types'])) {
        return ['valid' => false, 'error' => 'File type not allowed: ' . $mime_type];
    }

    // Check file extension
    $extension = strtolower(pathinfo($file_info['name'], PATHINFO_EXTENSION));
    if (in_array($extension, $config['blocked_extensions'])) {
        return ['valid' => false, 'error' => 'File extension not allowed'];
    }

    return ['valid' => true];
}

/**
 * Generate secure filename
 */
function generate_secure_filename($original_filename, $share_id) {
    $extension = pathinfo($original_filename, PATHINFO_EXTENSION);
    $basename = preg_replace('/[^A-Za-z0-9_\-\.]/', '_', pathinfo($original_filename, PATHINFO_FILENAME));

    return $share_id . '_' . $basename . (empty($extension) ? '' : '.' . $extension);
}

/**
 * Load share data
 */
function load_share_data() {
    global $config;

    if (!file_exists($config['data_file'])) {
        return [];
    }

    $json_content = file_get_contents($config['data_file']);
    $data = json_decode($json_content, true);

    return is_array($data) ? $data : [];
}

/**
 * Save share data
 */
function save_share_data($data) {
    global $config;

    $json_content = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    // Atomic write using temporary file
    $temp_file = $config['data_file'] . '.tmp';
    if (file_put_contents($temp_file, $json_content, LOCK_EX) === false) {
        return false;
    }

    return rename($temp_file, $config['data_file']);
}

/**
 * Generate unique share ID
 */
function generate_share_id() {
    $share_data = load_share_data();

    do {
        $id = strval(random_int(1000, 9999));
    } while (isset($share_data[$id]));

    return $id;
}

/**
 * Check login attempts
 */
function check_login_attempts() {
    global $config;

    if (!isset($_SESSION['login_attempts'])) {
        $_SESSION['login_attempts'] = 0;
        $_SESSION['first_attempt_time'] = time();
        return true;
    }

    // Reset if lockout period has passed
    if (time() - $_SESSION['first_attempt_time'] > $config['login_lockout_time']) {
        $_SESSION['login_attempts'] = 0;
        $_SESSION['first_attempt_time'] = time();
        return true;
    }

    return $_SESSION['login_attempts'] < $config['max_login_attempts'];
}

/**
 * Record failed login attempt
 */
function record_failed_login() {
    $_SESSION['login_attempts'] = ($_SESSION['login_attempts'] ?? 0) + 1;
    if (!isset($_SESSION['first_attempt_time'])) {
        $_SESSION['first_attempt_time'] = time();
    }
}

/**
 * Reset login attempts
 */
function reset_login_attempts() {
    unset($_SESSION['login_attempts']);
    unset($_SESSION['first_attempt_time']);
}

/**
 * Get client IP address
 */
function get_client_ip() {
    $ip_keys = ['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];

    foreach ($ip_keys as $key) {
        if (!empty($_SERVER[$key])) {
            $ips = explode(',', $_SERVER[$key]);
            $ip = trim($ips[0]);

            // Validate IP
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return $ip;
            }
        }
    }

    return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
}