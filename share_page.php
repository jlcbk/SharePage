<?php
require __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/storage.php';

$paths = sharepage_get_storage_paths($sharepage_config);
$data_file = $paths['data_file'];
$storage_error = null;

try {
    sharepage_ensure_storage($paths);
} catch (RuntimeException $e) {
    $storage_error = $e->getMessage();
}

$isAdminAuthenticated = !empty($_SESSION['isAdminAuthenticated']);
$login_error = null;

if (isset($_POST['admin_password'])) {
    if (!sharepage_validate_csrf($_POST['csrf_token'] ?? null)) {
        $login_error = 'CSRF 验证失败，请刷新页面后重试。';
    } elseif (password_verify($_POST['admin_password'], $sharepage_config['admin_password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['isAdminAuthenticated'] = true;
        sharepage_touch_session();
        header('Location: share_page.php?login=success');
        exit;
    } else {
        $login_error = '管理员密码错误。';
    }
    $isAdminAuthenticated = !empty($_SESSION['isAdminAuthenticated']);
}

$csrf_token = sharepage_get_csrf_token();
$shares = $storage_error === null ? sharepage_load_share_data($data_file) : [];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
    <title>文件/文本分享</title>
    <style>
        body { font-family: sans-serif; margin: 20px; background-color: #f4f4f4; }
        .container { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); max-width: 600px; margin: auto; }
        h1, h2 { color: #333; text-align: center; }
        label { display: block; margin-bottom: 8px; font-weight: bold; color: #555; }
        input[type="text"], input[type="password"], textarea, input[type="file"] {
            width: 100%;
            padding: 10px;
            margin-bottom: 15px;
            border: 1px solid #ccc;
            border-radius: 4px;
            box-sizing: border-box;
        }
        textarea { min-height: 100px; resize: vertical; }
        button { 
            background-color: #0073aa; /* WordPress blue */
            color: white; 
            padding: 12px 20px; 
            border: none; 
            border-radius: 4px; 
            cursor: pointer; 
            font-size: 16px; 
            transition: background-color 0.3s ease; 
            display: block;
            width: 100%;
            margin-top: 10px;
        }
        button:hover { background-color: #005a87; }
        .section { margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px solid #eee; }
        .section:last-child { border-bottom: none; }
        .message { padding: 15px; margin-bottom: 20px; border-radius: 4px; }
        .message.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .message.error { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .form-group { margin-bottom: 15px; }
        /* 新增：任务列表小按钮样式 */
        .task-list-btn {
            background: none;
            border: none;
            color: #0073aa;
            padding: 0;
            font-size: 13px;
            cursor: pointer;
            text-decoration: underline;
            display: inline-block;
            margin-left: 4px;
            margin-right: 0;
            line-height: 1.5;
            vertical-align: baseline;
            box-shadow: none;
            width: auto;
        }
        .task-list-btn:hover {
            color: #005a87;
            text-decoration: underline;
            background: none;
        }
        .task-list-inline {
            display: inline-block;
            white-space: nowrap;
            line-height: 1.5;
            vertical-align: baseline;
        }
        .task-list-inline strong,
        .task-list-inline span {
            margin-right: 4px;
        }
        .task-list-inline form {
            display: inline;
            margin: 0;
        }
        .task-list-inline li,
        .task-list-inline div {
            background: none !important;
            box-shadow: none !important;
        }
        /* 确保任务列表项垂直排列 */
        #task-list-section ul {
            list-style-type: none;
            padding: 0;
        }
        #task-list-section ul li {
            display: block;
            margin-bottom: 10px;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background-color: #f9f9f9;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>安全分享</h1>

        <!-- Display messages from handler -->
        <?php 
        if ($storage_error) {
            echo "<div class='message error'>" . htmlspecialchars($storage_error) . "</div>";
        }
        if (isset($_GET['message'])) {
            $message = htmlspecialchars($_GET['message']);
            $status = isset($_GET['status']) ? $_GET['status'] : 'info';
            echo "<div class='message {$status}'>{$message}</div>";
        }
        if (isset($_GET['text_content'])) {
            $text_content = htmlspecialchars(urldecode($_GET['text_content']));
            echo "<div class='message success'><strong>分享文本内容：</strong><br><pre style='white-space:pre-wrap;word-break:break-all;'>" . $text_content . "</pre></div>";
        }
        ?>

        <?php if (!$isAdminAuthenticated): ?>
        <div class="section" id="admin-login">
            <h2>管理员上传认证</h2>
            <form action="share_page.php" method="post">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="form-group">
                    <label for="admin_password">管理员密码:</label>
                    <input type="password" id="admin_password" name="admin_password" required>
                </div>
                <button type="submit">认证</button>
            </form>
             <?php if ($login_error): ?>
                <p class="message error"><?php echo htmlspecialchars($login_error); ?></p>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($isAdminAuthenticated): ?>
        <div class="section" id="upload-section">
            <h2>上传内容</h2>
            <p style="font-size: 14px; color: #666;">您可以直接粘贴文本或选择文件进行上传。如果两者都提供，将优先上传文件。</p>
            <form action="share_handler.php?action=upload" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="form-group" id="text_content_group">
                    <label for="text_content">文本内容:</label>
                    <textarea id="text_content" name="text_content" placeholder="在此处粘贴文本..."></textarea>
                </div>
                <div class="form-group" id="file_content_group">
                    <label for="file_content">选择文件:</label>
                    <input type="file" id="file_content" name="file_content">
                </div>
                <div class="form-group">
                    <label for="download_password">设置下载密码 (可选):</label>
                    <input type="password" id="download_password" name="download_password" placeholder="留空则无需密码">
                </div>
                <button type="submit">上传</button>
            </form>
        </div>
        <!-- 新增：显示所有已上传任务 -->
        <div class="section" id="task-list-section">
            <h2>已上传任务列表</h2>
            <ul>
            <?php
            if (is_array($shares) && count($shares) > 0) {
                foreach (array_reverse($shares, true) as $share_id => $share) {
                    $desc = '';
                    if (($share['type'] ?? '') === 'file') {
                        $original_filename = $share['filename'] ?? '未知文件';
                        $desc = mb_strlen($original_filename, 'UTF-8') > 25 ? mb_substr($original_filename, 0, 25, 'UTF-8') . '...' : $original_filename;
                    } elseif (($share['type'] ?? '') === 'text') {
                        $desc = isset($share['text']) ? mb_substr($share['text'], 0, 20, 'UTF-8') . '...' : '无内容';
                    } else {
                        $desc = '未知类型';
                    }

                    $safe_id = htmlspecialchars($share_id, ENT_QUOTES, 'UTF-8');
                    echo '<li><div class="task-list-inline"><strong>任务号:</strong> ' . $safe_id . ' &nbsp; <strong>内容:</strong> ' . htmlspecialchars($desc);

                    $hasPassword = isset($share['password_hash']) && $share['password_hash'];
                    if (($share['type'] ?? '') === 'file') {
                        echo '<button type="button" class="task-list-btn download-btn"
                                data-share-id="' . $safe_id . '"
                                data-has-password="' . ($hasPassword ? 'true' : 'false') . '">下载</button>';
                    } else {
                        $copyValue = $hasPassword ? '' : ($share['text'] ?? '');
                        echo '<button type="button" class="copy-btn task-list-btn"
                                data-copy="' . htmlspecialchars($copyValue, ENT_QUOTES, 'UTF-8') . '"
                                data-share-id="' . $safe_id . '"
                                data-has-password="' . ($hasPassword ? 'true' : 'false') . '">复制</button>';
                    }

                    echo '<form action="share_handler.php?action=delete" method="post" class="task-list-inline-form">
                        <input type="hidden" name="csrf_token" value="' . htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') . '">
                        <input type="hidden" name="share_id" value="' . $safe_id . '">
                        <button type="submit" class="task-list-btn" onclick="return confirm(\'确定要删除该任务吗？\');">删除</button>';
                    echo '</form></div></li>';
                }
            } else {
                echo "<li>暂无任务</li>";
            }
            ?>
            </ul>
        </div>
<?php endif; ?>

        <div class="section" id="download-section">
            <h2>通过ID下载</h2>
            <form action="share_handler.php?action=download" method="post">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8'); ?>">
                <div class="form-group">
                    <label for="share_id">分享ID:</label>
                    <input type="text" id="share_id" name="share_id" required>
                </div>
                <div class="form-group">
                    <label for="access_password">下载密码 (如果需要):</label>
                    <input type="password" id="access_password" name="access_password">
                </div>
                <button type="submit">获取内容</button>
            </form>
        </div>
    </div>

    <script>
        const csrfTokenMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfTokenMeta ? csrfTokenMeta.getAttribute('content') : '';

        // 复制按钮功能
        document.addEventListener('DOMContentLoaded', function() {
            // 处理复制按钮
            document.querySelectorAll('.copy-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const hasPassword = btn.getAttribute('data-has-password') === 'true';
                    const shareId = btn.getAttribute('data-share-id');

                    if (hasPassword) {
                        const password = prompt('请输入访问密码:');
                        if (password === null) return; // 用户取消

                        // 验证密码并获取内容
                        const body = new URLSearchParams();
                        body.append('csrf_token', csrfToken);
                        body.append('share_id', shareId);
                        body.append('access_password', password);

                        fetch('share_handler.php?action=get_text', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded',
                            },
                            body: body.toString()
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                copyToClipboard(data.content, btn);
                            } else {
                                alert('密码错误或获取失败');
                            }
                        })
                        .catch(error => {
                            alert('操作失败');
                        });
                    } else {
                        const val = btn.getAttribute('data-copy');
                        copyToClipboard(val, btn);
                    }
                });
            });

            // 处理下载按钮
            document.querySelectorAll('.download-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const hasPassword = btn.getAttribute('data-has-password') === 'true';
                    const shareId = btn.getAttribute('data-share-id');

                    if (hasPassword) {
                        const password = prompt('请输入访问密码:');
                        if (password === null) return; // 用户取消

                        // 创建隐藏表单提交下载请求
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = 'share_handler.php?action=download';

                        const csrfInput = document.createElement('input');
                        csrfInput.type = 'hidden';
                        csrfInput.name = 'csrf_token';
                        csrfInput.value = csrfToken;

                        const shareIdInput = document.createElement('input');
                        shareIdInput.type = 'hidden';
                        shareIdInput.name = 'share_id';
                        shareIdInput.value = shareId;

                        const passwordInput = document.createElement('input');
                        passwordInput.type = 'hidden';
                        passwordInput.name = 'access_password';
                        passwordInput.value = password;

                        form.appendChild(csrfInput);
                        form.appendChild(shareIdInput);
                        form.appendChild(passwordInput);
                        document.body.appendChild(form);
                        form.submit();
                        document.body.removeChild(form);
                    } else {
                        // 无密码直接下载
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = 'share_handler.php?action=download';

                        const csrfInput = document.createElement('input');
                        csrfInput.type = 'hidden';
                        csrfInput.name = 'csrf_token';
                        csrfInput.value = csrfToken;

                        const shareIdInput = document.createElement('input');
                        shareIdInput.type = 'hidden';
                        shareIdInput.name = 'share_id';
                        shareIdInput.value = shareId;

                        form.appendChild(csrfInput);
                        form.appendChild(shareIdInput);
                        document.body.appendChild(form);
                        form.submit();
                        document.body.removeChild(form);
                    }
                });
            });
        });

        // 复制到剪贴板的辅助函数
        function copyToClipboard(text, btn) {
            if (navigator.clipboard) {
                navigator.clipboard.writeText(text).then(function() {
                    btn.textContent = '已复制';
                    setTimeout(function(){ btn.textContent = '复制'; }, 1000);
                });
            } else {
                // 兼容旧浏览器
                const textarea = document.createElement('textarea');
                textarea.value = text;
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
                btn.textContent = '已复制';
                setTimeout(function(){ btn.textContent = '复制'; }, 1000);
            }
        }
    </script>

</body>
</html>
