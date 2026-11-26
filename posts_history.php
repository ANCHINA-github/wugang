<?php
// ========== 图片路径安全校验 ==========
function isSafeImagePath($path) {
    if (empty($path) || !is_string($path)) return false;
    if ($path[0] === '/' || $path[0] === '\\') return false;
    if (preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) return false;
    if (strpos($path, '..') !== false) return false;

    $absPath = __DIR__ . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    $real = realpath($absPath);
    if ($real === false) return false;

    $allowedDirs = [
        realpath(__DIR__ . '/img'),
        realpath(__DIR__ . '/portrait-img'),
        realpath(__DIR__ . '/uploads'),
    ];
    foreach ($allowedDirs as $dir) {
        if ($dir && strpos($real, $dir . DIRECTORY_SEPARATOR) === 0) {
            return true;
        }
    }
    return false;
}

function safeUnlinkImage($path) {
    if (!isSafeImagePath($path)) {
        error_log('[posts_history] 拒绝删除不安全的路径: ' . $path);
        return false;
    }
    $absPath = __DIR__ . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
    if (!file_exists($absPath)) return false;
    if (@unlink($absPath)) return true;
    error_log('[posts_history] 删除文件失败: ' . $absPath);
    return false;
}

// ========== 处理删除评论请求 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_comment') {
    header('Content-Type: application/json');
    $pid   = trim($_POST['pid'] ?? '');
    $pname = trim($_POST['pname'] ?? '');
    $cid   = trim($_POST['cid'] ?? '');
    if ($pid === '' || $pname === '' || $cid === '') {
        echo json_encode(['status' => 'error', 'msg' => '参数错误']);
        exit;
    }
    $postsFile = __DIR__ . '/posts.json';
    if (!file_exists($postsFile)) {
        echo json_encode(['status' => 'error', 'msg' => '数据文件不存在']);
        exit;
    }
    $postsData = json_decode(file_get_contents($postsFile), true);
    if (!is_array($postsData)) {
        echo json_encode(['status' => 'error', 'msg' => '数据读取失败']);
        exit;
    }
    $postIndex = -1;
    foreach ($postsData as $index => $post) {
        if (isset($post['pid']) && $post['pid'] === $pid) {
            $postIndex = $index;
            break;
        }
    }
    if ($postIndex === -1) {
        echo json_encode(['status' => 'error', 'msg' => '未找到该帖子']);
        exit;
    }
    if (!isset($postsData[$postIndex]['pname']) || $postsData[$postIndex]['pname'] !== $pname) {
        echo json_encode(['status' => 'error', 'msg' => '您没有权限删除此帖的评论']);
        exit;
    }
    $comments = $postsData[$postIndex]['comments'] ?? [];
    if (!is_array($comments)) $comments = [];
    $comIndex = -1;
    foreach ($comments as $index => $comment) {
        if (isset($comment['com_cid']) && $comment['com_cid'] === $cid) {
            $comIndex = $index;
            break;
        }
    }
    if ($comIndex === -1) {
        echo json_encode(['status' => 'error', 'msg' => '未找到该评论']);
        exit;
    }
    $imagesToDelete = $comments[$comIndex]['com_images'] ?? [];
    if (!is_array($imagesToDelete)) $imagesToDelete = [];

    array_splice($comments, $comIndex, 1);
    $postsData[$postIndex]['comments'] = array_values($comments);

    $result = file_put_contents(
        $postsFile,
        json_encode($postsData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
    if ($result === false) {
        echo json_encode(['status' => 'error', 'msg' => '删除失败，请重试']);
        exit;
    }
    foreach ($imagesToDelete as $imagePath) {
        safeUnlinkImage($imagePath);
    }
    $postsCachePath = __DIR__ . '/cache/posts_cache.json';
    if (file_exists($postsCachePath)) @unlink($postsCachePath);

    echo json_encode([
        'status'       => 'success',
        'msg'          => '评论已删除',
        'comments_num' => count($postsData[$postIndex]['comments'])
    ]);
    exit;
}

// ========== 处理删除帖子请求 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_post') {
    header('Content-Type: application/json');
    $pid = trim($_POST['pid'] ?? '');
    $pname = trim($_POST['pname'] ?? '');
    if (empty($pid) || empty($pname)) {
        echo json_encode(['status' => 'error', 'msg' => '参数错误']);
        exit;
    }
    $postsFile = __DIR__ . '/posts.json';
    if (!file_exists($postsFile)) {
        echo json_encode(['status' => 'error', 'msg' => '数据文件不存在']);
        exit;
    }
    $postsData = json_decode(file_get_contents($postsFile), true);
    if (!is_array($postsData)) {
        echo json_encode(['status' => 'error', 'msg' => '数据读取失败']);
        exit;
    }
    $foundIndex = -1;
    $postToDelete = null;
    foreach ($postsData as $index => $post) {
        if (isset($post['pid']) && $post['pid'] === $pid) {
            if (isset($post['pname']) && $post['pname'] === $pname) {
                $foundIndex = $index;
                $postToDelete = $post;
                break;
            } else {
                echo json_encode(['status' => 'error', 'msg' => '您没有权限删除此帖子']);
                exit;
            }
        }
    }
    if ($foundIndex === -1) {
        echo json_encode(['status' => 'error', 'msg' => '未找到该帖子']);
        exit;
    }
    $imagesToDelete = $postToDelete['images'] ?? [];
    if (!is_array($imagesToDelete)) $imagesToDelete = [];
    foreach ($postToDelete['comments'] ?? [] as $comment) {
        if (isset($comment['com_images']) && is_array($comment['com_images'])) {
            $imagesToDelete = array_merge($imagesToDelete, $comment['com_images']);
        }
    }
    array_splice($postsData, $foundIndex, 1);
    $result = file_put_contents($postsFile, json_encode($postsData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
    if ($result === false) {
        echo json_encode(['status' => 'error', 'msg' => '删除失败，请重试']);
        exit;
    }
    foreach ($imagesToDelete as $imagePath) {
        safeUnlinkImage($imagePath);
    }
    $postsCachePath = __DIR__ . '/cache/posts_cache.json';
    if (file_exists($postsCachePath)) @unlink($postsCachePath);
    echo json_encode(['status' => 'success', 'msg' => '帖子已永久删除']);
    exit;
}

// ========== 获取历史动态 ==========
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'get_my_posts' && isset($_POST['pname'])) {
    header('Content-Type: application/json');
    $pname = trim($_POST['pname']);
    if (empty($pname)) {
        echo json_encode(['status' => 'error', 'msg' => '用户名不能为空']);
        exit;
    }
    $postsFile = __DIR__ . '/posts.json';
    $myPosts = [];
    if (file_exists($postsFile)) {
        $content = file_get_contents($postsFile);
        $allPosts = json_decode($content, true) ?? [];
        $filtered = array_filter($allPosts, function($post) use ($pname) {
            return isset($post['pname']) && $post['pname'] === $pname;
        });
        usort($filtered, function($a, $b) {
            return strtotime($b['pdate']) - strtotime($a['pdate']);
        });
        $myPosts = array_values($filtered);
    }
    echo json_encode(['status' => 'success', 'data' => $myPosts]);
    exit;
}
$staticVer = time();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=no">
    <title>我的历史动态</title>
    <link rel="stylesheet" href="/repository/main.css?v=<?php echo $staticVer; ?>">
    <link rel="stylesheet" href="/repository/awesome/css/all.min.css">
    <style>
        body {
            scroll-behavior: smooth;
            padding: 16px;
        }
        .history-container {
            max-width: 800px;
            margin: 0 auto;
            margin-bottom: 85px;
        }
        .history-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
        }
        .back-btn {
            background: var(--glass-bg);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            border-radius: var(--border-radius-sm);
            padding: 8px 12px;
            cursor: pointer;
            color: var(--text-primary);
            font-size: 16px;
            transition: background 0.2s;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .back-btn:hover { background: var(--hover-bg); }
        .history-title {
            font-size: 20px;
            font-weight: bold;
            color: var(--text-primary);
        }
        .posts-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .post-card {
            background: var(--card-bg);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: var(--border-radius);
            padding: 14px;
            box-shadow: var(--glass-shadow);
            transition: opacity 0.3s ease, transform 0.3s ease;
            position: relative;
        }
        .post-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }
        .post-header-left {
            display: flex;
            align-items: center;
            gap: 10px;
            flex: 1;
        }
        .post-header-right {
            flex-shrink: 0;
            margin-left: auto;
        }
        .post-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            padding: 2px;
            background: conic-gradient(from 0deg, #ff6b6b, #feca57, #48dbfb, #ff6b6b);
        }
        .post-user-info { flex: 1; }
        .post-username {
            font-size: 14px;
            font-weight: 500;
        }
        .post-date {
            font-size: 12px;
            color: var(--text-tertiary);
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .post-device {
            font-size: 11px;
            color: var(--text-secondary);
            background: var(--input-bg);
            padding: 2px 8px;
            border-radius: 10px;
            border: 1px solid var(--glass-border);
        }
        .post-content {
            font-size: 15px;
            color: var(--text-primary);
            line-height: 1.7;
            margin-bottom: 12px;
            padding: 0 2px;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        .post-images-container {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            gap: 6px;
            margin-bottom: 12px;
        }
        .post-image-item.single {
            width: 100%;
            max-width: 100%;
            max-height: min(420px, 60vh);
            overflow: hidden;
            border-radius: var(--border-radius-sm);
            cursor: zoom-in;
            background: var(--input-bg);
            position: relative;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }
        .post-image-item.single .post-image {
            max-width: 100%;
            width: auto;
            height: auto;
            display: block;
            object-fit: contain;
            user-select: none;
            -webkit-user-drag: none;
        }
        .post-image-item.multi {
            flex: 0 0 calc((100% - 12px) / 3);
            aspect-ratio: 1 / 1;
            overflow: hidden;
            border-radius: var(--border-radius-sm);
            cursor: zoom-in;
            position: relative;
            background: var(--input-bg);
        }
        .post-image-item.multi.m-2 { flex: 0 0 calc((100% - 6px) / 2); }
        .post-image-item.multi.m-4 { flex: 0 0 calc((100% - 6px) / 2); }
        .post-image-item.multi .post-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            user-select: none;
            -webkit-user-drag: none;
        }
        .image-long-hint {
            position: absolute;
            right: 6px;
            bottom: 6px;
            background: rgba(0,0,0,0.55);
            color: #fff;
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 10px;
            pointer-events: none;
            display: flex;
            align-items: center;
            gap: 4px;
            backdrop-filter: blur(4px);
            -webkit-backdrop-filter: blur(4px);
        }
        .post-stats {
            display: flex;
            gap: 16px;
            font-size: 14px;
            color: var(--text-secondary);
            margin-bottom: 10px;
        }
        .post-stats i { margin-right: 4px; }
        .comments-container {
            margin-top: 10px;
            border-top: 1px solid var(--glass-border);
            padding-top: 10px;
        }
        .comments-title {
            font-size: 13px;
            font-weight: bold;
            color: var(--text-secondary);
            margin-bottom: 8px;
        }
        .comment-item {
            display: flex;
            gap: 8px;
            margin-bottom: 10px;
            padding: 6px 0;
            border-bottom: 1px solid var(--glass-border);
            transition: opacity 0.25s ease, transform 0.25s ease;
        }
        .comment-item:last-child { border-bottom: none; }
        .comment-avatar {
            width: 30px;
            height: 30px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
            padding: 1px;
            background: conic-gradient(from 0deg, #ff6b6b, #feca57, #48dbfb, #ff6b6b);
        }
        .comment-content-wrap {
            flex: 1;
            min-width: 0;
        }
        .comment-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 6px;
            margin-bottom: 2px;
        }
        .comment-header-right {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            flex-shrink: 0;
        }
        .comment-username {
            font-size: 13px;
            font-weight: 500;
        }
        .comment-date {
            font-size: 11px;
            color: var(--text-tertiary);
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .comment-body {
            font-size: 14px;
            color: var(--text-primary);
            line-height: 1.5;
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        .comment-images-container {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            margin-top: 6px;
        }
        .comment-image-item {
            width: 56px;
            height: 56px;
            overflow: hidden;
            border-radius: var(--border-radius-sm);
            cursor: zoom-in;
            position: relative;
            background: var(--input-bg);
        }
        .comment-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            user-select: none;
            -webkit-user-drag: none;
        }
        .comment-device {
            font-size: 10px;
            color: var(--text-secondary);
            background: var(--input-bg);
            padding: 1px 6px;
            border-radius: 8px;
            border: 1px solid var(--glass-border);
        }
        .comment-delete-btn {
            background: none;
            border: none;
            color: var(--accent-red);
            font-size: 12px;
            line-height: 1;
            cursor: pointer;
            padding: 2px 4px;
            border-radius: 4px;
            transition: background 0.2s, color 0.2s;
            display: inline-flex;
            align-items: center;
            opacity: 0.85;
        }
        .comment-delete-btn:hover {
            background: rgba(255, 68, 68, 0.15);
            opacity: 1;
        }
        .comment-delete-btn:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }
        .post-delete-btn {
            background: none;
            border: 1px solid var(--accent-red);
            color: var(--accent-red);
            font-size: 13px;
            cursor: pointer;
            padding: 6px 12px;
            border-radius: var(--border-radius-sm);
            transition: background 0.2s, color 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            opacity: 0.9;
        }
        .post-delete-btn:hover {
            background: rgba(255, 68, 68, 0.15);
            opacity: 1;
        }
        .post-delete-btn:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-tertiary);
            font-size: 16px;
        }
        .loading-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-secondary);
        }

        .tips-notice {
            background: var(--glass-bg);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            border-radius: var(--border-radius);
            padding: 12px 14px;
            margin-bottom: 16px;
            display: flex;
            gap:10px;
            align-items: flex-start;
        }
        .tips-notice i.fas.fa-info-circle {
            color: var(--text-secondary);
            margin-top:2px;
            flex-shrink:0;
        }
        .tips-text { flex:1; }
        .tips-text strong {
            color: var(--text-primary);
            font-size:14px;
        }
        .tips-text p {
            margin:4px 0 0;
            font-size:13px;
            color: var(--text-secondary);
            line-height:1.5;
        }
        .tips-close {
            background:none;
            border:none;
            color: var(--text-tertiary);
            cursor:pointer;
            padding:4px;
            border-radius:6px;
            flex-shrink:0;
        }
        .tips-close:hover { background: var(--hover-bg); }

        /* ===== 图片查看模态框 ===== */
        .image-modal {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.92);
            z-index: 99999;
            display: none;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.2s ease;
            padding: 20px;
            box-sizing: border-box;
            overflow: hidden;
        }
        .image-modal.active {
            display: flex;
            opacity: 1;
        }
        .image-modal-img {
            max-width: 95vw;
            max-height: 90vh;
            object-fit: contain;
            border-radius: 8px;
            user-select: none;
            -webkit-user-drag: none;
            background: transparent;
            box-shadow: 0 8px 32px rgba(0,0,0,0.5);
        }
        .image-modal-close {
            position: fixed;
            top: 14px;
            right: 14px;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: rgba(255,255,255,0.15);
            border: none;
            color: #fff;
            font-size: 20px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 100000;
            transition: background 0.2s;
        }
        .image-modal-close:hover { background: rgba(255,255,255,0.3); }
        .image-modal-nav {
            position: fixed;
            top: 50%;
            transform: translateY(-50%);
            width: 48px;
            height: 48px;
            border-radius: 50%;
            background: rgba(255,255,255,0.15);
            border: none;
            color: #fff;
            font-size: 20px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 100000;
            transition: background 0.2s;
        }
        .image-modal-nav:hover { background: rgba(255,255,255,0.3); }
        .image-modal-nav.prev { left: 14px; }
        .image-modal-nav.next { right: 14px; }
        .image-modal-counter {
            position: fixed;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0,0,0,0.6);
            color: #fff;
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 13px;
            z-index: 100000;
            backdrop-filter: blur(6px);
            -webkit-backdrop-filter: blur(6px);
            pointer-events: none;
        }

        /* ===== 自定义确认对话框 ===== */
        .confirm-overlay {
            position: fixed;
            inset: 0;
            z-index: 100001;
            background: rgba(0, 0, 0, 0.45);
            -webkit-backdrop-filter: blur(8px);
            backdrop-filter: blur(8px);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 24px;
            opacity: 0;
            transition: opacity 0.22s ease;
        }
        .confirm-overlay.active {
            display: flex;
            opacity: 1;
        }
        .confirm-dialog {
            background: var(--card-bg, rgba(255,255,255,.88));
            -webkit-backdrop-filter: blur(30px) saturate(180%);
            backdrop-filter: blur(30px) saturate(180%);
            border: 1px solid var(--glass-border, rgba(255,255,255,.5));
            border-radius: 22px;
            width: 100%;
            max-width: 340px;
            padding: 26px 22px 18px;
            box-shadow: 0 20px 60px rgba(0,0,0,.32), 0 0 0 1px rgba(255,255,255,.06) inset;
            transform: scale(0.9) translateY(12px);
            transition: transform 0.3s cubic-bezier(.2,.8,.3,1.2);
            text-align: center;
        }
        .confirm-overlay.active .confirm-dialog {
            transform: scale(1) translateY(0);
        }
        .confirm-icon {
            width: 60px;
            height: 60px;
            margin: 0 auto 16px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            background: rgba(255, 68, 68, 0.13);
            color: var(--accent-red, #ff4444);
        }
        .confirm-icon.warning {
            background: rgba(245, 158, 11, 0.13);
            color: #f59e0b;
        }
        .confirm-icon.info {
            background: rgba(79, 70, 229, 0.13);
            color: #4f46e5;
        }
        .confirm-title {
            font-size: 17px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 8px;
        }
        .confirm-desc {
            font-size: 14px;
            color: var(--text-secondary);
            line-height: 1.6;
            margin-bottom: 22px;
            white-space: pre-wrap;
            word-break: break-word;
        }
        .confirm-actions {
            display: flex;
            gap: 10px;
        }
        .confirm-actions button {
            flex: 1;
            padding: 12px;
            border-radius: 14px;
            font-size: 15px;
            font-weight: 600;
            font-family: inherit;
            border: none;
            cursor: pointer;
            transition: background 0.2s, transform 0.1s, opacity 0.2s;
        }
        .confirm-cancel {
            background: var(--input-bg, rgba(255,255,255,.6));
            color: var(--text-primary);
            border: 1px solid var(--glass-border, rgba(0,0,0,.08)) !important;
        }
        .confirm-cancel:hover { background: var(--hover-bg, rgba(0,0,0,.06)); }
        .confirm-ok {
            background: var(--accent-red, #ff4444);
            color: #fff;
            box-shadow: 0 4px 14px rgba(255, 68, 68, 0.3);
        }
        .confirm-ok:hover {
            opacity: 0.92;
            box-shadow: 0 6px 18px rgba(255, 68, 68, 0.4);
        }
        .confirm-ok:active,
        .confirm-cancel:active {
            transform: scale(0.97);
        }

        /* ===== Toast ===== */
        .toast-stack {
            position: fixed;
            left: 50%;
            bottom: calc(40px + env(safe-area-inset-bottom));
            transform: translateX(-50%);
            z-index: 200000;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            pointer-events: none;
            width: 100%;
            max-width: 400px;
            padding: 0 20px;
        }
        .toast-item {
            background: rgba(0, 0, 0, 0.85);
            -webkit-backdrop-filter: blur(16px);
            backdrop-filter: blur(16px);
            color: #fff;
            padding: 12px 20px;
            border-radius: 24px;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            box-shadow: 0 8px 30px rgba(0,0,0,.4);
            opacity: 0;
            transform: translateY(12px) scale(0.96);
            transition: opacity 0.25s ease, transform 0.25s ease;
            max-width: 100%;
            word-break: break-word;
            box-sizing: border-box;
        }
        .toast-item.show {
            opacity: 1;
            transform: translateY(0) scale(1);
        }
        .toast-item i {
            font-size: 15px;
            flex-shrink: 0;
        }
        .toast-item.success i { color: #4ade80; }
        .toast-item.error i { color: #f87171; }
        .toast-item.info i { color: #93c5fd; }

        @media (max-width: 600px) {
            body { padding: 12px; }
            .post-card { padding: 12px; }
            .post-avatar { width: 36px; height: 36px; }
            .post-content { font-size: 14px; }
            .post-image-item.single { max-height: min(320px, 55vh); }
            .post-image-item.multi { flex: 0 0 calc((100% - 8px) / 3); }
            .post-image-item.multi.m-2,
            .post-image-item.multi.m-4 { flex: 0 0 calc((100% - 4px) / 2); }
            .comment-avatar { width: 26px; height: 26px; }
            .history-title { font-size: 18px; }
            .back-btn { font-size: 14px; padding: 6px 10px; }
            .post-delete-btn { font-size: 12px; padding: 5px 8px; }
            .comment-delete-btn { font-size: 11px; padding: 2px 3px; }
            .tips-notice { padding:10px 12px; }
            .tips-text p { font-size:12px; }
            .image-modal-nav {
                width: 40px;
                height: 40px;
                font-size: 16px;
            }
            .image-modal-img {
                max-width: 100vw;
                max-height: 85vh;
                border-radius: 0;
            }
        }

        .back-to-top-btn {
            position: fixed;
            bottom: 135px;
            right: 20px;
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: var(--glass-bg);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid var(--glass-border);
            box-shadow: var(--glass-shadow);
            color: var(--text-primary);
            font-size: 18px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            visibility: hidden;
            transform: translateY(10px);
            transition: opacity 0.3s ease, visibility 0.3s ease, transform 0.3s ease, background 0.2s;
            z-index: 9999;
            padding: 0;
        }
        .back-to-top-btn.visible {
            opacity: 1;
            visibility: visible;
            transform: translateY(0);
        }
        .back-to-top-btn:hover { background: var(--hover-bg); }
        .back-to-top-btn:active { transform: scale(0.95); }
    </style>
</head>
<body>
    <div class="history-container">
        <div class="history-header">
            <button class="back-btn" onclick="history.back()">
                <i class="fas fa-arrow-left"></i> 返回
            </button>
            <div class="history-title">我的历史动态</div>
        </div>

        <div class="tips-notice">
            <i class="fas fa-info-circle"></i>
            <div class="tips-text">
                <strong>动态发布后不支持编辑</strong>
                <p>动态一旦发布就成为那一刻的记录。若允许修改，点赞、评论会和修改后的内容产生歧义，造成误会。如需修改内容，请删除这条动态后重新发布。</p>
            </div>
            <button class="tips-close" onclick="this.parentElement.style.display='none'">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <div id="postsList" class="posts-list">
            <div class="loading-state">加载中...</div>
        </div>
    </div>

    <!-- 图片查看模态框 -->
    <div class="image-modal" id="imageModal" aria-hidden="true">
        <button class="image-modal-close" onclick="closeImageModal()" aria-label="关闭">
            <i class="fas fa-times"></i>
        </button>
        <button class="image-modal-nav prev" id="modalPrevBtn" onclick="navImageModal(-1)" aria-label="上一张">
            <i class="fas fa-chevron-left"></i>
        </button>
        <button class="image-modal-nav next" id="modalNextBtn" onclick="navImageModal(1)" aria-label="下一张">
            <i class="fas fa-chevron-right"></i>
        </button>
        <img class="image-modal-img" id="modalImage" src="" alt="图片预览">
        <div class="image-modal-counter" id="modalCounter"></div>
    </div>

    <!-- 自定义确认对话框 -->
    <div class="confirm-overlay" id="confirmModal" aria-hidden="true">
        <div class="confirm-dialog" role="dialog" aria-modal="true" aria-labelledby="confirmTitle" aria-describedby="confirmDesc">
            <div class="confirm-icon" id="confirmIcon">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <h3 class="confirm-title" id="confirmTitle">确认操作</h3>
            <p class="confirm-desc" id="confirmDesc"></p>
            <div class="confirm-actions">
                <button type="button" class="confirm-cancel" id="confirmCancel">取消</button>
                <button type="button" class="confirm-ok" id="confirmOk">确定</button>
            </div>
        </div>
    </div>

    <!-- Toast 容器 -->
    <div class="toast-stack" id="toastStack" aria-live="polite"></div>

    <script>
        // ================= 自定义弹窗工具 =================
        // 确认框：返回 Promise<boolean>，兼容 async/await
        function showConfirm(opts) {
            opts = opts || {};
            return new Promise(function(resolve) {
                var overlay = document.getElementById('confirmModal');
                var iconEl  = document.getElementById('confirmIcon');
                var titleEl = document.getElementById('confirmTitle');
                var descEl  = document.getElementById('confirmDesc');
                var okBtn   = document.getElementById('confirmOk');
                var cancelBtn = document.getElementById('confirmCancel');

                var type = opts.type || 'danger';
                var icons = {
                    danger:  'fa-exclamation-triangle',
                    warning: 'fa-exclamation-circle',
                    info:    'fa-info-circle'
                };
                iconEl.className = 'confirm-icon ' + type;
                iconEl.innerHTML = '<i class="fas ' + (icons[type] || icons.danger) + '"></i>';

                titleEl.textContent = opts.title || '确认操作';
                descEl.textContent  = opts.message || '';
                okBtn.textContent   = opts.okText || '确定';
                cancelBtn.textContent = opts.cancelText || '取消';

                // 按类型调整确认按钮颜色
                if (type === 'info') {
                    okBtn.style.background = '#4f46e5';
                    okBtn.style.boxShadow = '0 4px 14px rgba(79,70,229,.3)';
                } else if (type === 'warning') {
                    okBtn.style.background = '#f59e0b';
                    okBtn.style.boxShadow = '0 4px 14px rgba(245,158,11,.3)';
                } else {
                    okBtn.style.background = '';
                    okBtn.style.boxShadow = '';
                }

                var done = false;
                function finish(result) {
                    if (done) return;
                    done = true;
                    overlay.classList.remove('active');
                    overlay.setAttribute('aria-hidden', 'true');
                    document.removeEventListener('keydown', onKey);
                    okBtn.onclick = null;
                    cancelBtn.onclick = null;
                    overlay.onclick = null;
                    resolve(result);
                }

                function onKey(e) {
                    if (e.key === 'Escape') { e.preventDefault(); finish(false); }
                    else if (e.key === 'Enter') { e.preventDefault(); finish(true); }
                }

                okBtn.onclick = function() { finish(true); };
                cancelBtn.onclick = function() { finish(false); };
                overlay.onclick = function(e) { if (e.target === overlay) finish(false); };
                document.addEventListener('keydown', onKey);

                overlay.classList.add('active');
                overlay.setAttribute('aria-hidden', 'false');

                // 让确认按钮自动获得焦点（键盘用户友好）
                setTimeout(function() { try { okBtn.focus(); } catch(e) {} }, 50);
            });
        }

        // Toast 提示
        function showToast(msg, type) {
            var stack = document.getElementById('toastStack');
            if (!stack) return;
            var item = document.createElement('div');
            item.className = 'toast-item ' + (type || 'info');
            var icons = {
                success: 'fa-check-circle',
                error:   'fa-times-circle',
                info:    'fa-info-circle'
            };
            item.innerHTML = '<i class="fas ' + (icons[type] || icons.info) + '"></i><span></span>';
            item.querySelector('span').textContent = msg;
            stack.appendChild(item);
            void item.offsetWidth;
            item.classList.add('show');
            setTimeout(function() {
                item.classList.remove('show');
                setTimeout(function() { item.remove(); }, 300);
            }, 2400);
        }

        // 统一入口（优先用全局提示，否则用 Toast）
        function showMessage(msg, type) {
            if (typeof showGlobalTip === 'function') {
                showGlobalTip(msg, type);
            } else {
                showToast(msg, type);
            }
        }
        // ================= 弹窗工具结束 =================


        document.addEventListener('DOMContentLoaded', function() {
            const userInfo = JSON.parse(localStorage.getItem('userInfo'));
            if (!userInfo || !userInfo.pname) {
                document.getElementById('postsList').innerHTML =
                    '<div class="empty-state">请先登录查看动态</div>';
                return;
            }
            const listContainer = document.getElementById('postsList');
            listContainer.innerHTML = '<div class="loading-state">加载中...</div>';
            fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=get_my_posts&pname=${encodeURIComponent(userInfo.pname)}`
            })
            .then(response => response.json())
            .then(result => {
                if (result.status === 'success') {
                    const posts = result.data || [];
                    if (posts.length === 0) {
                        listContainer.innerHTML = '<div class="empty-state">暂无历史动态</div>';
                        return;
                    }
                    let html = '';
                    posts.forEach(post => { html += renderPostCard(post); });
                    listContainer.innerHTML = html;
                    markLongImages();
                } else {
                    listContainer.innerHTML = `<div class="empty-state">加载失败：${escapeHtml(result.msg || '未知错误')}</div>`;
                }
            })
            .catch(error => {
                listContainer.innerHTML = '<div class="empty-state">网络错误，请重试</div>';
                console.error('请求失败:', error);
            });
        });

        function safeId(v) {
            return String(v == null ? '' : v).replace(/[^0-9A-Za-z_\-]/g, '');
        }

        function renderPostCard(post) {
            const pname = escapeHtml(post.pname || '未知');
            const portrait = post.portrait || 'default-avatar.png';
            const pdate = escapeHtml(post.pdate || '');
            const device = post.device ? escapeHtml(post.device) : '';
            const content = escapeHtml(post.content || '').replace(/\n/g, '<br>');
            const likes = post.plikes || 0;
            const pid = safeId(post.pid || '');
            const images = post.images || [];
            const comments = post.comments || [];

            let imagesHtml = '';
            if (images.length > 0) {
                imagesHtml = '<div class="post-images-container">';
                if (images.length === 1) {
                    const src = images[0];
                    imagesHtml += `
                        <div class="post-image-item single" data-src="${escapeHtml(src)}" onclick="openImageModal(this)">
                            <img src="${escapeHtml(src)}" alt="图片" class="post-image" loading="lazy" onerror="this.src='a.svg'">
                        </div>
                    `;
                } else {
                    const multiClass = 'm-' + Math.min(images.length, 9);
                    images.forEach(src => {
                        imagesHtml += `
                            <div class="post-image-item multi ${multiClass}" data-src="${escapeHtml(src)}" onclick="openImageModal(this)">
                                <img src="${escapeHtml(src)}" alt="图片" class="post-image" loading="lazy" onerror="this.src='a.svg'">
                            </div>
                        `;
                    });
                }
                imagesHtml += '</div>';
            }

            let commentsHtml = '';
            if (comments.length > 0) {
                commentsHtml = `<div class="comments-container"><div class="comments-title">评论 (<span class="js-comment-count">${comments.length}</span>)</div>`;
                comments.forEach(comment => {
                    const comPname = escapeHtml(comment.com_pname || '未知');
                    const comPortrait = comment.com_portrait || 'default-avatar.png';
                    const comDate = escapeHtml(comment.com_date || '');
                    const comContent = escapeHtml(comment.com_content || '').replace(/\n/g, '<br>');
                    const comDevice = comment.com_device ? escapeHtml(comment.com_device) : '';
                    const comImages = comment.com_images || [];
                    const comCid = safeId(comment.com_cid || '');
                    let comImagesHtml = '';
                    if (comImages.length > 0) {
                        comImagesHtml = '<div class="comment-images-container">';
                        comImages.forEach(src => {
                            comImagesHtml += `
                                <div class="comment-image-item" data-src="${escapeHtml(src)}" onclick="openImageModal(this)">
                                    <img src="${escapeHtml(src)}" alt="评论图片" class="comment-image" loading="lazy" onerror="this.src='a.svg'">
                                </div>
                            `;
                        });
                        comImagesHtml += '</div>';
                    }
                    const delBtnHtml = comCid
                        ? `<button class="comment-delete-btn" onclick="deleteComment('${pid}','${comCid}')" title="删除此评论">删除此评论</button>`
                        : '';
                    commentsHtml += `
                        <div class="comment-item" data-cid="${comCid}">
                            <img src="${comPortrait}" alt="头像" class="comment-avatar" onerror="this.src='default-avatar.jpg'">
                            <div class="comment-content-wrap">
                                <div class="comment-header">
                                    <span class="comment-username">${comPname}</span>
                                    <span class="comment-header-right">
                                        <span class="comment-date">
                                            ${comDate}
                                            ${comDevice ? `<span class="comment-device">${comDevice}</span>` : ''}
                                        </span>
                                        ${delBtnHtml}
                                    </span>
                                </div>
                                <div class="comment-body">${comContent}</div>
                                ${comImagesHtml}
                            </div>
                        </div>
                    `;
                });
                commentsHtml += '</div>';
            }

            return `
                <div class="post-card" data-pid="${pid}">
                    <div class="post-header">
                        <div class="post-header-left">
                            <img src="${portrait}" alt="头像" class="post-avatar" onerror="this.src='default-avatar.jpg'">
                            <div class="post-user-info">
                                <div class="post-username">${pname}</div>
                                <div class="post-date">
                                    ${pdate}
                                    ${device ? `<span class="post-device">${device}</span>` : ''}
                                </div>
                            </div>
                        </div>
                        <div class="post-header-right">
                            <button class="post-delete-btn" onclick="deletePost('${pid}')" title="永久删除此帖">删除此帖子</button>
                        </div>
                    </div>
                    <div class="post-content">${content}</div>
                    ${imagesHtml}
                    <div class="post-stats">
                        <span><i class="fas fa-heart" style="color: var(--accent-red);"></i> ${likes}</span>
                        <span><i class="fas fa-comment"></i> <span class="js-comment-count">${comments.length}</span></span>
                    </div>
                    ${commentsHtml}
                </div>
            `;
        }

        function markLongImages() {
            document.querySelectorAll('.post-image-item.single').forEach(item => {
                const img = item.querySelector('img');
                if (!img) return;
                const check = () => {
                    if (!img.naturalWidth || !img.naturalHeight) return;
                    const ratio = img.naturalHeight / img.naturalWidth;
                    if (ratio > 1.3) {
                        const containerH = item.clientHeight;
                        const naturalH = item.clientWidth * ratio;
                        if (naturalH > containerH + 4 && !item.querySelector('.image-long-hint')) {
                            const hint = document.createElement('span');
                            hint.className = 'image-long-hint';
                            hint.innerHTML = '<i class="fas fa-search-plus"></i> 点击查看完整长图';
                            item.appendChild(hint);
                        }
                    }
                };
                if (img.complete && img.naturalWidth > 0) check();
                else img.addEventListener('load', check, { once: true });
            });
        }

        // ---------- 图片查看 ----------
        let modalImages = [];
        let modalIndex = 0;

        function openImageModal(el) {
            const container = el.closest('.post-images-container, .comment-images-container');
            if (!container) return;
            const items = Array.from(container.querySelectorAll('[data-src]'));
            if (items.length === 0) return;
            modalImages = items.map(i => i.dataset.src);
            const idx = items.indexOf(el);
            modalIndex = idx < 0 ? 0 : idx;
            updateModalImage();
            const modal = document.getElementById('imageModal');
            modal.classList.add('active');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
        }

        function closeImageModal() {
            const modal = document.getElementById('imageModal');
            if (!modal.classList.contains('active')) return;
            modal.classList.remove('active');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            modalImages = [];
            modalIndex = 0;
        }

        function updateModalImage() {
            const img = document.getElementById('modalImage');
            const counter = document.getElementById('modalCounter');
            const prevBtn = document.getElementById('modalPrevBtn');
            const nextBtn = document.getElementById('modalNextBtn');
            if (!img || !counter) return;
            if (modalImages.length === 0) return;
            img.src = modalImages[modalIndex];
            const multi = modalImages.length > 1;
            counter.style.display = multi ? '' : 'none';
            prevBtn.style.display = multi ? '' : 'none';
            nextBtn.style.display = multi ? '' : 'none';
            counter.textContent = `${modalIndex + 1} / ${modalImages.length}`;
        }

        function navImageModal(dir) {
            if (modalImages.length <= 1) return;
            modalIndex = (modalIndex + dir + modalImages.length) % modalImages.length;
            updateModalImage();
        }

        document.getElementById('imageModal').addEventListener('click', function(e) {
            if (e.target === this) closeImageModal();
        });

        document.addEventListener('keydown', function(e) {
            const modal = document.getElementById('imageModal');
            if (!modal.classList.contains('active')) return;
            if (e.key === 'Escape') closeImageModal();
            else if (e.key === 'ArrowLeft') navImageModal(-1);
            else if (e.key === 'ArrowRight') navImageModal(1);
        });

        // ---------- 删除评论（自定义确认框） ----------
        async function deleteComment(pid, cid) {
            if (!pid || !cid) {
                showMessage('评论ID无效', 'error');
                return;
            }
            const userInfo = JSON.parse(localStorage.getItem('userInfo'));
            if (!userInfo || !userInfo.pname) {
                showMessage('请先登录', 'error');
                return;
            }
            const ok = await showConfirm({
                type: 'danger',
                title: '删除这条评论？',
                message: '删除后不可恢复，评论图片也会一并删除。',
                okText: '删除',
                cancelText: '取消'
            });
            if (!ok) return;

            const item = document.querySelector(`.comment-item[data-cid="${cid}"]`);
            const btn = item ? item.querySelector('.comment-delete-btn') : null;
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            }
            fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=delete_comment&pid=${encodeURIComponent(pid)}&pname=${encodeURIComponent(userInfo.pname)}&cid=${encodeURIComponent(cid)}`
            })
            .then(response => response.json())
            .then(result => {
                if (result.status === 'success') {
                    showMessage('评论已删除', 'success');
                    const card = document.querySelector(`.post-card[data-pid="${pid}"]`);
                    if (item) {
                        item.style.opacity = '0';
                        item.style.transform = 'translateX(-12px)';
                        setTimeout(() => {
                            item.remove();
                            updateCommentCount(card, -1);
                        }, 250);
                    } else {
                        updateCommentCount(card, -1);
                    }
                } else {
                    showMessage(result.msg, 'error');
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '删除此评论';
                    }
                }
            })
            .catch(() => {
                showMessage('网络错误，请重试', 'error');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '删除此评论';
                }
            });
        }

        function updateCommentCount(card, delta) {
            if (!card) return;
            const countEls = card.querySelectorAll('.js-comment-count');
            if (countEls.length === 0) return;
            let newCount = 0;
            countEls.forEach(el => {
                const cur = parseInt(el.textContent, 10) || 0;
                newCount = Math.max(0, cur + delta);
                el.textContent = newCount;
            });
            if (newCount === 0) {
                const container = card.querySelector('.comments-container');
                if (container) {
                    container.style.transition = 'opacity 0.2s ease';
                    container.style.opacity = '0';
                    setTimeout(() => container.remove(), 200);
                }
            }
        }

        // ---------- 删除帖子（自定义确认框） ----------
        async function deletePost(pid) {
            if (!pid) {
                showMessage('帖子ID无效', 'error');
                return;
            }
            const userInfo = JSON.parse(localStorage.getItem('userInfo'));
            if (!userInfo || !userInfo.pname) {
                showMessage('请先登录', 'error');
                return;
            }
            const ok = await showConfirm({
                type: 'danger',
                title: '永久删除此帖？',
                message: '删除后不可恢复，包括所有评论和图片。',
                okText: '永久删除',
                cancelText: '取消'
            });
            if (!ok) return;

            const btn = document.querySelector(`.post-delete-btn[onclick*="deletePost('${pid}')"]`);
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
            }
            fetch(window.location.href, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `action=delete_post&pid=${encodeURIComponent(pid)}&pname=${encodeURIComponent(userInfo.pname)}`
            })
            .then(response => response.json())
            .then(result => {
                if (result.status === 'success') {
                    showMessage('帖子已永久删除', 'success');
                    const card = document.querySelector(`.post-card[data-pid="${pid}"]`);
                    if (card) {
                        card.style.opacity = '0';
                        card.style.transform = 'scale(0.8)';
                        setTimeout(() => {
                            card.remove();
                            const list = document.getElementById('postsList');
                            if (list && list.children.length === 0) {
                                list.innerHTML = '<div class="empty-state">暂无历史动态</div>';
                            }
                        }, 300);
                    }
                } else {
                    showMessage(result.msg, 'error');
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = '删除此帖子';
                    }
                }
            })
            .catch(() => {
                showMessage('网络错误，请重试', 'error');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '删除此帖子';
                }
            });
        }

        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    </script>

    <button class="back-to-top-btn" id="backToTopBtn" title="回到顶部">
        <i class="fas fa-arrow-up"></i>
    </button>
    <script>
        (function() {
            var btn = document.getElementById('backToTopBtn');
            if (!btn) return;
            window.addEventListener('scroll', function() {
                if (window.scrollY > 300) btn.classList.add('visible');
                else btn.classList.remove('visible');
            }, { passive: true });
            btn.addEventListener('click', function() {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            });
        })();
    </script>
</body>
</html>