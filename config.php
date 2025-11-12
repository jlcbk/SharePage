<?php
return [
    /*
     |----------------------------------------------------------------------------
     | 管理员登录
     |----------------------------------------------------------------------------
     | 默认值仅用于演示。部署时请设置 SHAREPAGE_ADMIN_HASH 环境变量，
     | 或者修改此处的哈希，并使用 password_hash 生成新值。
     */
    'admin_password_hash' => getenv('SHAREPAGE_ADMIN_HASH') ?: '$2b$12$iphDLaN5Mwxa8IdfziY.WOktVXv7TDfFnfWNqtzaSQ821y6ooDvj2',

    // 会话闲置超时时间（秒）
    'session_timeout' => getenv('SHAREPAGE_SESSION_TIMEOUT') ? (int) getenv('SHAREPAGE_SESSION_TIMEOUT') : 1800,

    // 存储根目录（默认位于项目内的 storage 目录）
    'storage_path' => getenv('SHAREPAGE_STORAGE_PATH') ?: __DIR__ . '/storage',

    // 是否输出调试日志
    'debug_logging' => filter_var(getenv('SHAREPAGE_DEBUG'), FILTER_VALIDATE_BOOLEAN)
];
