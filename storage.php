<?php

function sharepage_get_storage_paths(array $config): array
{
    $root = rtrim($config['storage_path'], DIRECTORY_SEPARATOR);
    return [
        'root' => $root,
        'upload_dir' => $root . DIRECTORY_SEPARATOR . 'uploads',
        'data_dir' => $root . DIRECTORY_SEPARATOR . 'data',
        'data_file' => $root . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'shares.json',
    ];
}

function sharepage_ensure_storage(array $paths): void
{
    foreach (['upload_dir', 'data_dir'] as $dirKey) {
        if (!is_dir($paths[$dirKey]) && !mkdir($paths[$dirKey], 0755, true) && !is_dir($paths[$dirKey])) {
            throw new RuntimeException('无法创建存储目录：' . $paths[$dirKey]);
        }
    }

    if (!file_exists($paths['data_file'])) {
        if (file_put_contents($paths['data_file'], json_encode([])) === false) {
            throw new RuntimeException('无法创建数据文件：' . $paths['data_file']);
        }
    }
}

function sharepage_load_share_data(string $data_file): array
{
    if (!file_exists($data_file)) {
        return [];
    }
    $handle = fopen($data_file, 'r');
    if (!$handle) {
        return [];
    }
    try {
        if (flock($handle, LOCK_SH)) {
            $contents = stream_get_contents($handle) ?: '';
            flock($handle, LOCK_UN);
        } else {
            $contents = '';
        }
    } finally {
        fclose($handle);
    }
    $data = json_decode($contents, true);
    return is_array($data) ? $data : [];
}

function sharepage_save_share_data(string $data_file, array $data): bool
{
    $handle = fopen($data_file, 'c+');
    if (!$handle) {
        return false;
    }
    $result = false;
    try {
        if (flock($handle, LOCK_EX)) {
            $json = json_encode($data, JSON_PRETTY_PRINT);
            if ($json !== false) {
                ftruncate($handle, 0);
                rewind($handle);
                $result = fwrite($handle, $json) !== false;
            }
            flock($handle, LOCK_UN);
        }
    } finally {
        fclose($handle);
    }
    return $result;
}

function sharepage_generate_share_id(array $share_data, int $bytes = 8): string
{
    do {
        $id = bin2hex(random_bytes($bytes)); // 默认 16 位十六进制
    } while (isset($share_data[$id]));
    return $id;
}
