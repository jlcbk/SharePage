<?php
/**
 * SharePage Configuration File
 *
 * This file contains configuration settings for SharePage application.
 * For security, sensitive settings can be moved to environment variables.
 */

return [
    // Security settings
    'admin_password' => $_ENV['ADMIN_PASSWORD'] ?? '00000000', // Change this in production!
    'session_timeout' => 1800, // 30 minutes
    'csrf_token_length' => 32,

    // File upload settings
    'upload_dir' => __DIR__ . '/uploads/',
    'data_file' => __DIR__ . '/shares.json',
    'max_file_size' => 100 * 1024 * 1024, // 100MB
    'allowed_mime_types' => [
        // Documents
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'text/plain',
        'text/csv',

        // Images
        'image/jpeg',
        'image/png',
        'image/gif',
        'image/webp',
        'image/svg+xml',

        // Archives
        'application/zip',
        'application/x-rar-compressed',
        'application/x-7z-compressed',
        'application/gzip',

        // Other common formats
        'application/json',
        'application/xml',
        'text/xml',
    ],

    // Dangerous file extensions that should be blocked
    'blocked_extensions' => [
        'php', 'php3', 'php4', 'php5', 'phtml', 'phps',
        'asp', 'aspx', 'asa', 'asax',
        'jsp', 'jspx', 'jsw',
        'js', 'vbs', 'vbscript',
        'pl', 'py', 'pyc', 'pyo',
        'rb', 'sh', 'bash', 'bat', 'cmd', 'com', 'exe',
        'scr', 'pif', 'msi', 'dll', 'ocx',
        'cpl', 'scr', 'sct', 'wsf', 'wsc', 'ws',
        'ps1', 'ps2', 'ps1xml', 'ps2xml', 'psc1', 'psc2',
        'msh', 'msh1', 'msh2', 'mshxml', 'msh1xml', 'msh2xml',
    ],

    // Security settings
    'require_https' => false, // Set to true in production if using HTTPS
    'enable_debug' => false, // Set to false in production
    'max_login_attempts' => 5,
    'login_lockout_time' => 900, // 15 minutes

    // UI settings
    'app_name' => 'SharePage',
    'app_description' => '安全文件/文本分享工具',
    'items_per_page' => 50,
];