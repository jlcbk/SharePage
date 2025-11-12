<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/storage.php';

$paths = sharepage_get_storage_paths($sharepage_config);
$upload_dir = $paths['upload_dir'];
$data_file = $paths['data_file'];

try {
    sharepage_ensure_storage($paths);
} catch (RuntimeException $e) {
    redirect_with_message($e->getMessage());
}

if (!is_writable($upload_dir) || !is_writable($data_file)) {
    redirect_with_message('Error: Upload directory or data file is not writable.');
}

function redirect_with_message(string $message, string $status = 'error'): void
{
    header('Location: share_page.php?message=' . urlencode($message) . '&status=' . $status);
    exit;
}

function require_valid_csrf(): void
{
    if (!sharepage_validate_csrf($_POST['csrf_token'] ?? null)) {
        redirect_with_message('CSRF 验证失败，请刷新页面后重试。');
    }
}

$action = $_GET['action'] ?? null;
sharepage_log_debug('HANDLER - Method: ' . ($_SERVER['REQUEST_METHOD'] ?? 'UNKNOWN') . ', Action: ' . ($action ?? 'null'));

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect_with_message('Invalid request method.');
}

require_valid_csrf();

if ($action === 'upload') {
    if (empty($_SESSION['isAdminAuthenticated'])) {
        redirect_with_message('Admin authentication failed or expired.');
    }

    $download_password = $_POST['download_password'] ?? null;
    $text_content = $_POST['text_content'] ?? null;
    $file_info = $_FILES['file_content'] ?? null;
    $upload_type = '';

    if ($file_info && $file_info['error'] === UPLOAD_ERR_OK) {
        if ($file_info['size'] > 0) {
            $upload_type = 'file';
        } else {
            redirect_with_message('上传的文件不能为空。');
        }
    } elseif (!empty(trim((string) $text_content))) {
        $upload_type = 'text';
    } else {
        redirect_with_message('必须提供文本内容或上传一个文件。');
    }

    $share_data = sharepage_load_share_data($data_file);
    $share_id = sharepage_generate_share_id($share_data, 8);
    $hashed_password = !empty($download_password) ? password_hash($download_password, PASSWORD_DEFAULT) : null;
    $new_share = [
        'type' => $upload_type,
        'password_hash' => $hashed_password,
        'timestamp' => time(),
        'filename' => null,
        'filepath' => null,
        'text' => null,
    ];

    if ($upload_type === 'text') {
        if (empty($text_content)) {
            redirect_with_message('Text content cannot be empty.');
        }
        $new_share['text'] = $text_content;
    } elseif ($upload_type === 'file') {
        if ($file_info === null || $file_info['error'] !== UPLOAD_ERR_OK) {
            redirect_with_message('File upload error: ' . ($file_info['error'] ?? 'Unknown error'));
        }
        if ($file_info['size'] === 0) {
            redirect_with_message('Uploaded file is empty.');
        }

        $max_size = 100 * 1024 * 1024;
        if ($file_info['size'] > $max_size) {
            redirect_with_message('文件大小超过 100MB 限制。');
        }

        $original_filename = basename($file_info['name']);
        $file_extension = strtolower(pathinfo($original_filename, PATHINFO_EXTENSION));
        $dangerous_extensions = ['php', 'php3', 'php4', 'php5', 'phtml', 'asp', 'aspx', 'jsp', 'js', 'vbs', 'pl', 'py', 'rb', 'sh', 'bat', 'cmd', 'exe', 'com', 'scr'];

        if (in_array($file_extension, $dangerous_extensions, true)) {
            $safe_filename = $share_id . '_' . preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $original_filename) . '.txt';
        } else {
            $safe_filename = $share_id . '_' . preg_replace('/[^A-Za-z0-9_\-\.]/', '_', $original_filename);
        }

        $destination = $upload_dir . DIRECTORY_SEPARATOR . $safe_filename;
        if (move_uploaded_file($file_info['tmp_name'], $destination)) {
            $new_share['filename'] = $original_filename;
            $new_share['filepath'] = $destination;
        } else {
            redirect_with_message('Failed to move uploaded file.');
        }
    } else {
        redirect_with_message('Invalid upload type.');
    }

    $share_data[$share_id] = $new_share;
    if (sharepage_save_share_data($data_file, $share_data)) {
        redirect_with_message('Content uploaded successfully! Share ID: ' . $share_id, 'success');
    }

    if ($upload_type === 'file' && isset($destination) && file_exists($destination)) {
        unlink($destination);
    }
    redirect_with_message('Failed to save share data.');
} elseif ($action === 'download') {
    $share_id = $_POST['share_id'] ?? null;
    $access_password = $_POST['access_password'] ?? null;

    if (empty($share_id)) {
        redirect_with_message('Share ID is required.');
    }

    $share_data = sharepage_load_share_data($data_file);

    if (!isset($share_data[$share_id])) {
        redirect_with_message('Invalid Share ID.');
    }

    $share_info = $share_data[$share_id];
    $is_password_protected = isset($share_info['password_hash']) && $share_info['password_hash'];

    if ($is_password_protected) {
        if (empty($access_password)) {
            redirect_with_message('此分享受密码保护，请输入下载密码。');
        }
        if (!password_verify($access_password, $share_info['password_hash'])) {
            redirect_with_message('下载密码错误。');
        }
    }

    if ($share_info['type'] === 'text') {
        $text = urlencode($share_info['text']);
        header('Location: share_page.php?text_content=' . $text . '&status=success');
        exit;
    } elseif ($share_info['type'] === 'file') {
        $filepath = $share_info['filepath'];
        $filename = $share_info['filename'] ?? 'downloaded_file';

        if (file_exists($filepath) && is_readable($filepath)) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Expires: 0');
            header('Cache-Control: must-revalidate');
            header('Pragma: public');
            header('Content-Length: ' . filesize($filepath));
            flush();
            readfile($filepath);
            exit;
        }
        redirect_with_message('Error: File not found or not readable on server.');
    } else {
        redirect_with_message('Error: Unknown share type.');
    }
} elseif ($action === 'delete') {
    $share_id = $_POST['share_id'] ?? null;
    if (empty($share_id)) {
        redirect_with_message('缺少任务ID，无法删除。');
    }
    $share_data = sharepage_load_share_data($data_file);
    if (!isset($share_data[$share_id])) {
        redirect_with_message('任务不存在或已被删除。');
    }
    if (($share_data[$share_id]['type'] ?? null) === 'file') {
        $filepath = $share_data[$share_id]['filepath'] ?? null;
        if ($filepath && file_exists($filepath)) {
            @unlink($filepath);
        }
    }
    unset($share_data[$share_id]);
    if (sharepage_save_share_data($data_file, $share_data)) {
        redirect_with_message('任务已成功删除！', 'success');
    }
    redirect_with_message('删除失败，数据保存异常。');
} elseif ($action === 'get_text') {
    $share_id = $_POST['share_id'] ?? null;
    $access_password = $_POST['access_password'] ?? null;

    header('Content-Type: application/json');

    if (empty($share_id)) {
        echo json_encode(['success' => false, 'message' => '缺少任务ID']);
        exit;
    }

    $share_data = sharepage_load_share_data($data_file);
    if (!isset($share_data[$share_id])) {
        echo json_encode(['success' => false, 'message' => '任务不存在']);
        exit;
    }

    $share = $share_data[$share_id];
    if (($share['type'] ?? '') !== 'text') {
        echo json_encode(['success' => false, 'message' => '不是文本类型']);
        exit;
    }

    $hasPassword = isset($share['password_hash']) && $share['password_hash'];
    if ($hasPassword) {
        if (empty($access_password) || !password_verify($access_password, $share['password_hash'])) {
            echo json_encode(['success' => false, 'message' => '密码错误']);
            exit;
        }
    }

    echo json_encode(['success' => true, 'content' => $share['text'] ?? '']);
    exit;
} else {
    redirect_with_message('Invalid action specified.');
}
