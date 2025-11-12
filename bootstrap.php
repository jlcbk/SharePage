<?php

$sharepage_config = require __DIR__ . '/config.php';

function sharepage_is_https(): bool
{
    $serverPort = isset($_SERVER['SERVER_PORT']) ? (int) $_SERVER['SERVER_PORT'] : 80;
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || $serverPort === 443;
}

function sharepage_session_options(): array
{
    return [
        'cookie_secure' => sharepage_is_https(),
        'cookie_httponly' => true,
        'use_strict_mode' => true,
    ];
}

function sharepage_start_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start(sharepage_session_options());
    }
}

function sharepage_reset_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
    session_start(sharepage_session_options());
}

function sharepage_touch_session(): void
{
    global $sharepage_config;
    $timeout = max(60, (int) ($sharepage_config['session_timeout'] ?? 1800));
    $now = time();
    if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > $timeout) {
        sharepage_reset_session();
    }
    $_SESSION['last_activity'] = $now;
}

function sharepage_get_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function sharepage_validate_csrf(?string $token): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    return !empty($sessionToken) && !empty($token) && hash_equals($sessionToken, $token);
}

function sharepage_log_debug(string $message): void
{
    global $sharepage_config;
    if (!empty($sharepage_config['debug_logging'])) {
        error_log('[SharePage] ' . $message);
    }
}

sharepage_start_session();
sharepage_touch_session();
