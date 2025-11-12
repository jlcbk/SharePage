<?php
require_once __DIR__ . '/functions.php';

// Initialize secure session
initialize_session();
$config = include __DIR__ . '/config.php';

// --- Configuration ---
$upload_dir = $config['upload_dir'];
$data_file = $config['data_file'];

// --- Request Validation ---

/**
 * Validate CSRF token for POST requests
 */
function validate_request_csrf() {
    if (!isset($_POST['csrf_token']) || !validate_csrf_token($_POST['csrf_token'])) {
        log_security_event('CSRF_TOKEN_INVALID', ['ip' => get_client_ip()]);
        redirect_with_message('安全验证失败，请重试');
    }
}

// --- Ensure directories and files exist ---
if (!is_dir($upload_dir)) {
    if (!mkdir($upload_dir, 0755, true)) {
        redirect_with_message('Error: Could not create upload directory.');
    }
}
if (!file_exists($data_file)) {
    if (file_put_contents($data_file, json_encode([])) === false) {
        redirect_with_message('Error: Could not create data storage file.');
    }
}
if (!is_writable($upload_dir) || !is_writable($data_file)) {
    redirect_with_message('Error: Upload directory or data file is not writable.');
}

// --- Request Handling ---
$action = $_GET['action'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token for all POST requests
    validate_request_csrf();

    if ($action === 'upload') {
        // --- Upload Logic ---

        // 1. Verify Admin Authentication
        if (!is_admin_authenticated()) {
            log_security_event('UNAUTHORIZED_UPLOAD_ATTEMPT', ['ip' => get_client_ip()]);
            redirect_with_message('管理员认证失败或已过期，请重新登录');
        }

        // Update last activity time
        $_SESSION['last_activity'] = time();

        // 2. Get Upload Data
        $download_password = $_POST['download_password'] ?? null;
        $text_content = $_POST['text_content'] ?? null;
        $file_info = $_FILES['file_content'] ?? null;
        $upload_type = ''; // Determine this based on input

        // Determine upload type: file has priority
        if ($file_info && $file_info['error'] === UPLOAD_ERR_OK) {
            if ($file_info['size'] > 0) {
                $upload_type = 'file';
            } else {
                redirect_with_message('上传的文件不能为空。');
            }
        } elseif (!empty(trim($text_content))) {
            $upload_type = 'text';
        } else {
            redirect_with_message('必须提供文本内容或上传一个文件。');
        }

        $share_id = generate_share_id();
        $hashed_password = !empty($download_password) ? password_hash($download_password, PASSWORD_DEFAULT) : null;
        $share_data = load_share_data();
        $new_share = [
            'type' => $upload_type,
            'password_hash' => $hashed_password, // Can be null
            'timestamp' => time(),
            'filename' => null, // Original filename
            'filepath' => null, // Path on server for files
            'text' => null,
            'client_ip' => get_client_ip() // Log upload IP
        ];

        // 3. Process Text or File
        if ($upload_type === 'text') {
            if (empty($text_content)) {
                redirect_with_message('Text content cannot be empty.');
            }
            $new_share['text'] = $text_content;
        } elseif ($upload_type === 'file') {
            // Enhanced file validation
            $validation_result = validate_file_upload($file_info);
            if (!$validation_result['valid']) {
                log_security_event('FILE_UPLOAD_FAILED', [
                    'ip' => get_client_ip(),
                    'error' => $validation_result['error'],
                    'filename' => $file_info['name']
                ]);
                redirect_with_message('文件上传失败: ' . $validation_result['error']);
            }

            $original_filename = basename($file_info['name']);
            $safe_filename = generate_secure_filename($original_filename, $share_id);
            $destination = $upload_dir . $safe_filename;

            if (move_uploaded_file($file_info['tmp_name'], $destination)) {
                $new_share['filename'] = $original_filename;
                $new_share['filepath'] = $destination;
                $new_share['file_size'] = $file_info['size'];
                $new_share['mime_type'] = mime_content_type($destination);

                log_security_event('FILE_UPLOADED', [
                    'share_id' => $share_id,
                    'ip' => get_client_ip(),
                    'filename' => $original_filename,
                    'size' => $file_info['size']
                ]);
            } else {
                log_security_event('FILE_MOVE_FAILED', [
                    'ip' => get_client_ip(),
                    'temp_file' => $file_info['tmp_name'],
                    'destination' => $destination
                ]);
                redirect_with_message('文件移动失败，请重试');
            }
        } else {
            redirect_with_message('Invalid upload type.');
        }

        // 4. Save Share Data
        $share_data[$share_id] = $new_share;

        if (save_share_data($share_data)) {
            log_security_event('SHARE_CREATED', [
                'share_id' => $share_id,
                'type' => $upload_type,
                'ip' => get_client_ip()
            ]);
            redirect_with_message('内容上传成功！分享 ID: ' . $share_id, 'success');
        } else {
            log_security_event('SHARE_SAVE_FAILED', [
                'share_id' => $share_id,
                'type' => $upload_type,
                'ip' => get_client_ip()
            ]);

            // Clean up uploaded file if saving data failed
            if ($upload_type === 'file' && isset($destination) && file_exists($destination)) {
                unlink($destination);
            }
            redirect_with_message('保存分享数据失败，请重试');
        }

    } elseif ($action === 'download') {
        // --- Download Logic ---

        $share_id = $_POST['share_id'] ?? null;
        $access_password = $_POST['access_password'] ?? null;

        if (empty($share_id)) {
            redirect_with_message('Share ID is required.');
        }

        $share_data = load_share_data();

        if (!isset($share_data[$share_id])) {
            redirect_with_message('Invalid Share ID.');
        }

        $share_info = $share_data[$share_id];

        // --- Password Verification Logic ---
        $is_password_protected = isset($share_info['password_hash']) && $share_info['password_hash'] !== '' && $share_info['password_hash'] !== null;

        if ($is_password_protected) {
            // Share is password protected, so a password is required
            if (empty($access_password)) {
                redirect_with_message('此分享受密码保护，请输入下载密码。');
            }
            // Verify the provided password
            if (!password_verify($access_password, $share_info['password_hash'])) {
                redirect_with_message('下载密码错误。');
            }
        }
        // If not password protected, or if the correct password was provided, proceed to download.

        // Password correct or no password, provide content
        if ($share_info['type'] === 'text') {
            // Log text access
            log_security_event('TEXT_DOWNLOADED', [
                'share_id' => $share_id,
                'ip' => get_client_ip(),
                'has_password' => $is_password_protected
            ]);

            // 将文本内容通过重定向参数返回到 share_page.php
            $text = urlencode($share_info['text']);
            header('Location: share_page.php?text_content=' . $text . '&status=success');
            exit;
        } elseif ($share_info['type'] === 'file') {
            $filepath = $share_info['filepath'];
            $filename = $share_info['filename'] ?? 'downloaded_file'; // Use original or default

            if (file_exists($filepath) && is_readable($filepath)) {
                // Log file download
                log_security_event('FILE_DOWNLOADED', [
                    'share_id' => $share_id,
                    'ip' => get_client_ip(),
                    'filename' => $filename,
                    'has_password' => $is_password_protected
                ]);

                header('Content-Description: File Transfer');
                header('Content-Type: application/octet-stream'); // Generic type
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Expires: 0');
                header('Cache-Control: must-revalidate');
                header('Pragma: public');
                header('Content-Length: ' . filesize($filepath));
                flush(); // Flush system output buffer
                readfile($filepath);
                exit;
            } else {
                log_security_event('FILE_NOT_FOUND', [
                    'share_id' => $share_id,
                    'ip' => get_client_ip(),
                    'filepath' => $filepath
                ]);
                redirect_with_message('错误：文件不存在或无法读取');
            }
        } else {
            log_security_event('UNKNOWN_SHARE_TYPE', [
                'share_id' => $share_id,
                'ip' => get_client_ip(),
                'type' => $share_info['type'] ?? 'unknown'
            ]);
            redirect_with_message('错误：未知的分享类型');
        }

    } else if ($action === 'delete') {
        // --- Delete Logic ---

        // Check admin authentication
        if (!is_admin_authenticated()) {
            log_security_event('UNAUTHORIZED_DELETE_ATTEMPT', ['ip' => get_client_ip()]);
            redirect_with_message('管理员认证失败或已过期，请重新登录');
        }

        $share_id = $_POST['share_id'] ?? null;
        if (empty($share_id)) {
            redirect_with_message('缺少任务ID，无法删除。');
        }

        $share_data = load_share_data();
        if (!isset($share_data[$share_id])) {
            redirect_with_message('任务不存在或已被删除。');
        }

        // Log deletion attempt
        log_security_event('SHARE_DELETED', [
            'share_id' => $share_id,
            'type' => $share_data[$share_id]['type'],
            'ip' => get_client_ip()
        ]);

        // If it's a file type, try to delete the file
        if (isset($share_data[$share_id]['type']) && $share_data[$share_id]['type'] === 'file') {
            $filepath = $share_data[$share_id]['filepath'] ?? null;
            if ($filepath && file_exists($filepath)) {
                @unlink($filepath);
            }
        }

        unset($share_data[$share_id]);
        if (save_share_data($share_data)) {
            redirect_with_message('任务已成功删除！', 'success');
        } else {
            redirect_with_message('删除失败，数据保存异常。');
        }
    } elseif ($action === 'get_text') {
        // --- Get Text Content Logic ---

        $share_id = $_POST['share_id'] ?? null;
        $access_password = $_POST['access_password'] ?? null;

        if (empty($share_id)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '缺少任务ID']);
            exit;
        }

        $share_data = load_share_data();
        if (!isset($share_data[$share_id])) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '任务不存在']);
            exit;
        }

        $share = $share_data[$share_id];

        // Check if this is a text share
        if ($share['type'] !== 'text') {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => '不是文本类型']);
            exit;
        }

        // Check password if required
        $hasPassword = isset($share['password_hash']) && $share['password_hash'] !== '' && $share['password_hash'] !== null;
        if ($hasPassword) {
            if (empty($access_password) || !password_verify($access_password, $share['password_hash'])) {
                log_security_event('TEXT_ACCESS_DENIED', [
                    'share_id' => $share_id,
                    'ip' => get_client_ip()
                ]);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => '密码错误']);
                exit;
            }
        }

        // Log successful access
        log_security_event('TEXT_ACCESSED', [
            'share_id' => $share_id,
            'ip' => get_client_ip(),
            'has_password' => $hasPassword
        ]);

        // Return the text content
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'content' => $share['text'] ?? '']);
        exit;
    } else {
        redirect_with_message('Invalid action specified.');
    }

} else {
    // Handle GET requests or invalid methods
    redirect_with_message('Invalid request method.');
}

?>