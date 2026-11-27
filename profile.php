<?php
// 设置页面编码
header('Content-Type: text/html; charset=utf-8');

/* ============================================================
 * 用户资料接口（同一个文件内处理，不新增页面）
 *   - get_profile        读取最新资料（用于同步 system_id 等）
 *   - update_avatar      更新头像
 *   - update_background  更新自定义背景图
 * ============================================================ */
define('ROOT_JSON',     __DIR__ . '/root.json');            // 数据文件（与本文件同目录）
define('PORTRAIT_DIR',  __DIR__ . '/portrait-img');         // 头像目录
define('PORTRAIT_URL',  'portrait-img');                    // 头像相对路径前缀
define('MAX_AVATAR',    5 * 1024 * 1024);                   // 头像最大 5MB

define('BG_DIR',        __DIR__ . '/img/profile_bkimg');    // 自定义背景目录
define('BG_URL',        'img/profile_bkimg');               // 背景相对路径前缀
define('MAX_BG',        5 * 1024 * 1024);                   // 背景图最大 5MB

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    header('Content-Type: application/json; charset=utf-8');

    $reply = function ($ok, $msg, $extra = array()) {
        echo json_encode(array_merge(array('ok' => $ok, 'msg' => $msg), $extra),
                         JSON_UNESCAPED_UNICODE);
        exit;
    };

    $action = (string)$_POST['action'];
    if (!in_array($action, array('get_profile', 'update_avatar', 'update_background'), true)) {
        $reply(false, '不支持的操作');
    }

    /* ---------- 1. 定位用户 ---------- */
    $uid = isset($_POST['id']) ? trim((string)$_POST['id']) : '';
    if ($uid === '') $reply(false, '缺少用户标识');

    if (!is_file(ROOT_JSON)) $reply(false, '数据文件不存在');

    $users = json_decode(file_get_contents(ROOT_JSON), true);
    if (!is_array($users)) $reply(false, '数据文件解析失败');

    $idx = -1;
    foreach ($users as $i => $u) {
        if (isset($u['id']) && (string)$u['id'] === $uid) { $idx = $i; break; }
    }
    if ($idx < 0) $reply(false, '用户不存在');

    /* 原子写回 */
    $saveUsers = function ($data) use ($reply) {
        if (!is_writable(ROOT_JSON)) $reply(false, '数据文件不可写，请检查权限');

        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) $reply(false, '数据序列化失败');

        $tmp = ROOT_JSON . '.tmp';
        if (@file_put_contents($tmp, $json, LOCK_EX) === false) $reply(false, '数据写入失败');
        if (!@rename($tmp, ROOT_JSON)) { @unlink($tmp); $reply(false, '数据保存失败'); }
    };

    $allow = array(
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    );

    /* ---------- 2. 读取最新资料 ---------- */
    if ($action === 'get_profile') {
        $u = $users[$idx];
        $reply(true, 'ok', array('user' => array(
            'id'         => isset($u['id'])         ? (string)$u['id']         : '',
            'system_id'  => isset($u['system_id'])  ? (string)$u['system_id']  : '',
            'pname'      => isset($u['pname'])      ? (string)$u['pname']      : '',
            'gender'     => isset($u['gender'])     ? (string)$u['gender']     : '',
            'portrait'   => isset($u['portrait'])   ? (string)$u['portrait']   : '',
            'background' => isset($u['background']) ? (string)$u['background'] : '',
        )));
    }

    /* ---------- 3. 更新头像 ---------- */
    if ($action === 'update_avatar') {

        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] === UPLOAD_ERR_NO_FILE) {
            $reply(false, '请先选择一张头像');
        }

        $f = $_FILES['avatar'];
        if ($f['error'] !== UPLOAD_ERR_OK) $reply(false, '头像上传失败（错误码 ' . $f['error'] . '）');
        if ($f['size'] > MAX_AVATAR)       $reply(false, '头像不能超过 5MB');

        $info = @getimagesize($f['tmp_name']);
        if (!$info || !isset($allow[$info[2]])) $reply(false, '仅支持 JPG / PNG / GIF / WEBP 图片');

        if (!is_dir(PORTRAIT_DIR) && !@mkdir(PORTRAIT_DIR, 0755, true)) $reply(false, '头像目录创建失败');
        if (!is_writable(PORTRAIT_DIR))                                 $reply(false, '头像目录不可写');

        $ext   = $allow[$info[2]];
        $fname = 'custom_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dest  = PORTRAIT_DIR . '/' . $fname;

        if (!@move_uploaded_file($f['tmp_name'], $dest)) $reply(false, '头像保存失败');

        $users[$idx]['portrait'] = PORTRAIT_URL . '/' . $fname;
        $saveUsers($users);

        $reply(true, '头像已更新', array('portrait' => $users[$idx]['portrait']));
    }

    /* ---------- 4. 更新自定义背景 ---------- */
    if ($action === 'update_background') {

        if (!isset($_FILES['background']) || $_FILES['background']['error'] === UPLOAD_ERR_NO_FILE) {
            $reply(false, '请先选择一张背景图');
        }

        $f = $_FILES['background'];
        if ($f['error'] !== UPLOAD_ERR_OK) $reply(false, '背景图上传失败（错误码 ' . $f['error'] . '）');
        if ($f['size'] > MAX_BG)           $reply(false, '背景图不能超过 5MB');

        $info = @getimagesize($f['tmp_name']);
        if (!$info || !isset($allow[$info[2]])) $reply(false, '仅支持 JPG / PNG / GIF / WEBP 图片');

        // img/profile_bkimg 不存在时自动创建
        if (!is_dir(BG_DIR) && !@mkdir(BG_DIR, 0755, true)) $reply(false, '背景图目录创建失败');
        if (!is_writable(BG_DIR))                           $reply(false, '背景图目录不可写');

        $ext   = $allow[$info[2]];
        $fname = 'bg_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $dest  = BG_DIR . '/' . $fname;

        if (!@move_uploaded_file($f['tmp_name'], $dest)) $reply(false, '背景图保存失败');

        $users[$idx]['background'] = BG_URL . '/' . $fname;
        $saveUsers($users);

        $reply(true, '背景已更新', array('background' => $users[$idx]['background']));
    }
}

// 获取当前文件名作为引用标识
$currentPage = basename(__FILE__, '.php');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="color-scheme" content="light dark">
    <title>我的 - 武校圈</title>
    <!-- Font Awesome 图标 -->
    <link rel="stylesheet" href="repository/awesome/css/all.min.css">
    <script>
        (function () {
            // 自动跟随系统深浅色模式
            function applyTheme(isDark) {
                document.documentElement.setAttribute('data-theme', isDark ? 'dark' : 'light');
            }
            var mq = window.matchMedia('(prefers-color-scheme: dark)');
            applyTheme(mq.matches);

            var onChange = function (e) { applyTheme(e.matches); };
            if (mq.addEventListener) mq.addEventListener('change', onChange);
            else if (mq.addListener) mq.addListener(onChange);

            // 尽早判定登录态，避免菜单闪现
            try {
                if (localStorage.getItem('userInfo')) {
                    document.documentElement.classList.add('has-login');
                }
            } catch (e) {}
        })();
    </script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        [hidden] { display: none !important; }

        /* ---------- 主题变量 ---------- */
        :root {
            color-scheme: light;
            --bg: #FFFBD6;
            --surface: #FFFFFF;
            --surface-hi: #FFFEF0;
            --text: #1F2937;
            --text-secondary: #6B7280;
            --text-faint: #9CA3AF;
            --separator: #ECE6C2;
            --accent: #4F46E5;
            --accent-hi: #4338CA;
            --accent-soft: rgba(79, 70, 229, .12);
            --danger-solid: #EF4444;
            --danger-solid-hi: #DC2626;
            --success: #10B981;
        }
        html[data-theme="dark"] {
            color-scheme: dark;
            --bg: #121212;
            --surface: #1E1E1E;
            --surface-hi: #2A2A2A;
            --text: #E8E8E8;
            --text-secondary: #A0A0A0;
            --text-faint: #707070;
            --separator: #2E2E2E;
            --accent: #818CF8;
            --accent-hi: #A5B4FC;
            --accent-soft: rgba(129, 140, 248, .18);
            --danger-solid: #EF4444;
            --danger-solid-hi: #F87171;
            --success: #34D399;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
            font-size: 16px;
            -webkit-font-smoothing: antialiased;
            transition: background-color .25s ease, color .25s ease;
        }

        /* ---------- 未登录时隐藏需要登录的入口 ---------- */
        html:not(.has-login) [data-login-only] { display: none !important; }

        /* ---------- App bar ---------- */
        .app-bar {
            position: sticky;
            top: 0;
            z-index: 50;
            display: flex;
            align-items: center;
            gap: 4px;
            height: 56px;
            padding: 0 8px;
            padding-top: env(safe-area-inset-top);
            background: var(--bg);
            border-bottom: 1px solid var(--separator);
            transition: background-color .25s ease, border-color .25s ease;
        }
        .app-bar-title {
            flex: 1;
            font-size: 17px;
            font-weight: 600;
            text-align: center;
            letter-spacing: .2px;
            color: var(--text);
        }
        .app-bar-spacer {
            flex: 0 0 auto;
            width: 40px;
            height: 40px;
            pointer-events: none;
            visibility: hidden;
        }

        /* ---------- Main ---------- */
        .app-main {
            max-width: 640px;
            margin: 0 auto;
            padding: 8px 16px calc(48px + env(safe-area-inset-bottom));
        }

        /* ---------- Profile hero ---------- */
        .profile-hero {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            border-radius: 20px;
            background: var(--surface);
            border: 1px solid var(--separator);
            padding: 40px 20px 28px;
            margin-top: 12px;
            text-align: center;
            transition: opacity .15s ease, border-color .25s ease, background-color .25s ease;
        }

        /* 背景图（支持用户自定义，缺省用 poster2.webp） */
        .profile-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image: var(--hero-bg, url('poster2.webp'));
            background-size: cover;          /* 裁剪保留中心位置，尽量保留原面积 */
            background-position: center;
            background-repeat: no-repeat;
            z-index: -2;
        }
        .profile-hero::after {
            content: '';
            position: absolute;
            inset: 0;
            z-index: -1;
            /* 浅色模式：偏白遮罩，让深色文字读得清 */
            background: linear-gradient(
                180deg,
                rgba(255, 255, 255, 0) 0%,
                rgba(0, 0, 0, 0.5) 100%
            );
            transition: background .25s ease;
        }
        html[data-theme="dark"] .profile-hero::after {
            /* 深色模式：偏黑遮罩，让浅色文字读得清 */
            background: linear-gradient(
                180deg,
                rgba(18, 18, 18, .55) 0%,
                rgba(18, 18, 18, .88) 100%
            );
        }

        /* 右上角「更换背景」按钮（仅登录后显示） */
        .hero-bg-btn {
            position: absolute;
            top: 12px;
            right: 12px;
            z-index: 3;
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            border: none;
            border-radius: 50%;
            background: rgba(255, 255, 255, .8);
            color: var(--accent);
            font-size: 15px;
            cursor: pointer;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .18);
            transition: transform .1s ease, background-color .15s ease;
        }
        html[data-theme="dark"] .hero-bg-btn {
            background: rgba(0, 0, 0, .55);
            color: var(--accent-hi);
        }
        .hero-bg-btn:hover { background: rgba(255, 255, 255, .95); }
        html[data-theme="dark"] .hero-bg-btn:hover { background: rgba(0, 0, 0, .7); }
        .hero-bg-btn:active { transform: scale(.9); }

        /* 头像（含可点击包裹层）——块级 + 自动居中，独占一行 */
        .avatar-wrap {
            position: relative;
            display: block;
            width: 88px;
            height: 88px;
            margin: 0 auto 16px;
            border-radius: 50%;
            transition: opacity .15s ease, transform .1s ease;
        }
        .avatar-wrap.editable { cursor: pointer; }
        .avatar-wrap.editable:active { transform: scale(.94); }

        .avatar {
            position: relative;
            display: block;
            width: 88px;
            height: 88px;
            border-radius: 50%;
            object-fit: cover;
            background: var(--surface);
            border: 3px solid rgba(255, 255, 255, .85);
            box-shadow: 0 6px 18px rgba(0, 0, 0, .18);
            transition: border-color .25s ease, background-color .25s ease;
        }
        html[data-theme="dark"] .avatar {
            border-color: rgba(255, 255, 255, .35);
            box-shadow: 0 6px 18px rgba(0, 0, 0, .5);
        }

        /* 头像右下角小相机徽标（仅登录后显示） */
        .avatar-edit-badge {
            display: none;
            position: absolute;
            right: -2px;
            bottom: -2px;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            background: var(--accent);
            color: #fff;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            border: 2px solid var(--surface);
            box-shadow: 0 2px 8px rgba(0, 0, 0, .25);
            pointer-events: none;
        }
        .avatar-wrap.editable .avatar-edit-badge { display: flex; }

        /* ---------- 用户名（渐变流光特效） ---------- */
        .profile-name {
            position: relative;
            font-size: 20px;
            font-weight: 700;
            letter-spacing: .3px;
            line-height: 1.3;
            margin-bottom: 6px;
            max-width: 100%;
            word-break: break-word;
            background-image: linear-gradient(
                90deg,
                #4F46E5 0%, #EC4899 25%, #F59E0B 50%, #EC4899 75%, #4F46E5 100%
            );
            background-size: 200% 100%;
            -webkit-background-clip: text;
            background-clip: text;
            -webkit-text-fill-color: transparent;
            color: transparent;
            animation: nameFlow 8s linear infinite;
            filter: drop-shadow(0 1px 2px rgba(255, 255, 255, .65));
            transition: filter .25s ease;
        }
        html[data-theme="dark"] .profile-name {
            background-image: linear-gradient(
                90deg,
                #A5B4FC 0%, #F9A8D4 25%, #FCD34D 50%, #F9A8D4 75%, #A5B4FC 100%
            );
            filter: drop-shadow(0 1px 3px rgba(0, 0, 0, .8));
        }
        @keyframes nameFlow {
            0%   { background-position: 0% 50%; }
            100% { background-position: -200% 50%; }
        }
        @media (prefers-reduced-motion: reduce) {
            .profile-name { animation: none; }
        }

        .profile-id {
            position: relative;
            font-size: 13px;
            color: var(--text-secondary);
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Courier New", monospace;
            letter-spacing: .5px;
            text-shadow: 0 1px 3px rgba(255, 255, 255, .45);
        }
        html[data-theme="dark"] .profile-id {
            text-shadow: 0 1px 3px rgba(0, 0, 0, .55);
        }

        /* ---------- Section title ---------- */
        .section-title {
            font-size: 12px;
            font-weight: 700;
            color: var(--text-secondary);
            letter-spacing: .8px;
            text-transform: uppercase;
            margin: 24px 4px 10px;
        }

        /* ---------- List ---------- */
        .list {
            background: var(--surface);
            border-radius: 14px;
            overflow: hidden;
            transition: background-color .25s ease;
        }

        /* 信息行（左标签 + 右值） */
        .info-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 16px;
            border-bottom: 1px solid var(--separator);
            transition: border-color .25s ease;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label {
            color: var(--text-secondary);
            font-size: 15px;
            flex: 0 0 auto;
        }
        .info-value {
            color: var(--text);
            font-size: 15px;
            font-weight: 500;
            text-align: right;
            word-break: break-all;
        }

        /* 链接行（图标 + 主副标题 + 箭头） */
        .link-row {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 16px;
            border-bottom: 1px solid var(--separator);
            text-decoration: none;
            color: var(--text);
            transition: background-color .15s ease, border-color .25s ease;
        }
        .link-row:last-child { border-bottom: none; }
        .link-row:hover,
        .link-row:active { background: var(--surface-hi); }

        .row-icon {
            flex: 0 0 auto;
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--accent-soft);
            color: var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            transition: background-color .25s ease, color .25s ease;
        }
        .row-main {
            flex: 1;
            min-width: 0;
        }
        .row-title {
            font-size: 15px;
            font-weight: 500;
            color: var(--text);
            line-height: 1.3;
            margin-bottom: 2px;
        }
        .row-desc {
            font-size: 12px;
            color: var(--text-secondary);
            line-height: 1.4;
        }
        .chevron {
            flex: 0 0 auto;
            color: var(--text-faint);
            font-size: 22px;
            line-height: 1;
            margin-left: 4px;
            font-weight: 300;
        }

        /* ---------- Logout button ---------- */
        .btn-logout {
            width: 100%;
            margin-top: 24px;
            padding: 15px;
            border: none;
            border-radius: 12px;
            background: var(--surface);
            color: var(--danger-solid);
            font-family: inherit;
            letter-spacing: .3px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: background-color .15s ease, transform .1s ease;
        }
        .btn-logout:hover { color: var(--danger-solid-hi); }
        .btn-logout:active { transform: scale(.98); }
        .btn-logout:focus-visible { outline: 2px solid var(--danger-solid); outline-offset: 3px; }

        /* ---------- 弹层 ---------- */
        .modal-mask {
            position: fixed;
            inset: 0;
            z-index: 200;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            padding-bottom: calc(20px + env(safe-area-inset-bottom));
            background: rgba(0, 0, 0, .45);
            -webkit-backdrop-filter: blur(3px);
            backdrop-filter: blur(3px);
            animation: maskIn .18s ease;
        }
        .modal-mask[hidden] { display: none; }
        @keyframes maskIn { from { opacity: 0; } to { opacity: 1; } }

        .modal-card {
            width: 100%;
            max-width: 340px;
            background: var(--surface);
            color: var(--text);
            border: 1px solid var(--separator);
            border-radius: 20px;
            padding: 20px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, .35);
            animation: cardIn .2s cubic-bezier(.2, .8, .3, 1);
        }
        @keyframes cardIn {
            from { opacity: 0; transform: scale(.94) translateY(8px); }
            to   { opacity: 1; transform: scale(1) translateY(0); }
        }

        .modal-title {
            font-size: 17px;
            font-weight: 700;
            text-align: center;
            margin-bottom: 10px;
        }
        .modal-hint {
            text-align: center;
            font-size: 12px;
            color: var(--text-secondary);
            line-height: 1.5;
            margin-bottom: 14px;
        }

        .edit-avatar {
            position: relative;
            width: 120px;
            height: 120px;
            margin: 0 auto;
            border-radius: 50%;
            overflow: hidden;
            cursor: pointer;
            background: var(--surface-hi);
            border: 2px dashed var(--separator);
            transition: border-color .15s ease, transform .1s ease;
        }
        .edit-avatar:hover { border-color: var(--accent); }
        .edit-avatar:active { transform: scale(.96); }
        .edit-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        /* 背景预览框（16:9，居中裁剪，所见即所得） */
        .edit-bg {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 9;
            border-radius: 14px;
            overflow: hidden;
            cursor: pointer;
            background: var(--surface-hi);
            border: 2px dashed var(--separator);
            transition: border-color .15s ease, transform .1s ease;
        }
        .edit-bg:hover { border-color: var(--accent); }
        .edit-bg:active { transform: scale(.98); }
        .edit-bg img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            display: block;
        }

        .edit-avatar-tip {
            position: absolute;
            left: 0; right: 0; bottom: 0;
            padding: 5px 2px;
            background: rgba(0, 0, 0, .55);
            color: #fff;
            font-size: 12px;
            line-height: 1.2;
            text-align: center;
        }

        .modal-actions {
            display: flex;
            gap: 10px;
            margin-top: 20px;
        }
        .btn-cancel,
        .btn-save {
            flex: 1;
            padding: 12px;
            border-radius: 12px;
            font-size: 15px;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            border: none;
            transition: background-color .15s ease, opacity .15s ease, transform .1s ease;
        }
        .btn-cancel {
            background: var(--surface-hi);
            color: var(--text);
            border: 1px solid var(--separator);
        }
        .btn-cancel:active { transform: scale(.98); }
        .btn-save {
            background: var(--accent);
            color: #fff;
        }
        .btn-save:hover { background: var(--accent-hi); }
        .btn-save:active { transform: scale(.98); }
        .btn-save:disabled { opacity: .6; cursor: not-allowed; }

        .modal-msg {
            margin-top: 10px;
            min-height: 18px;
            font-size: 13px;
            text-align: center;
            color: var(--danger-solid);
        }
        .modal-msg.ok { color: var(--success); }
         /* ============ 页面背景（读取 localStorage.coreBkImg，与首页共享） ============ */
        body.has-user-bg {
            background-image: var(--user-bg-img) !important;
            background-size: cover !important;
            background-position: center !important;
            background-repeat: no-repeat !important;
            background-attachment: fixed !important;
        }
        body.has-user-bg::before {
            content: '';
            position: fixed;
            inset: 0;
            z-index: -1;
            pointer-events: none;
            background: linear-gradient(180deg,
                rgba(255, 251, 214, 0) 0%,
                rgba(255, 251, 214, 0) 100%);
            transition: background 0.3s ease;
        }
        html[data-theme="dark"] body.has-user-bg::before {
            background: linear-gradient(180deg,
                rgba(18, 18, 18, 0.55) 0%,
                rgba(18, 18, 18, 0.78) 100%);
        }

        /* 有背景图时，让列表卡片 / 退出按钮半透明，才能透出背景 */
        body.has-user-bg .list,
        body.has-user-bg .btn-logout {
            background: rgba(255, 255, 255, 0.75);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
        }
        html[data-theme="dark"] body.has-user-bg .list,
        html[data-theme="dark"] body.has-user-bg .btn-logout {
            background: rgba(30, 30, 30, 0.75);
        }
    </style>
</head>
<body>

    <header class="app-bar">
        <span class="app-bar-spacer" aria-hidden="true"></span>
        <div class="app-bar-title">我的</div>
        <span class="app-bar-spacer" aria-hidden="true"></span>
    </header>

    <main class="app-main">

        <!-- 用户信息 -->
        <section class="profile-hero" id="profileHero">
            <button type="button" class="hero-bg-btn" id="bgEditBtn" title="更换背景图" aria-label="更换背景图" hidden>
                <i class="fa-solid fa-image"></i>
            </button>

            <div class="avatar-wrap" id="avatarWrap">
                <img id="avatar" src="default-avatar.jpg" alt="头像" class="avatar"
                     loading="lazy" draggable="false"
                     onerror="this.src='default-avatar.jpg'">
                <span class="avatar-edit-badge" aria-hidden="true">
                    <i class="fa-solid fa-camera"></i>
                </span>
            </div>
            <div id="username" class="profile-name">游客</div>
            <div id="user-id" class="profile-id">未登录</div>
        </section>

        <!-- 账号信息 -->
        <div class="section-title">账号信息</div>
        <div class="list">
            <div class="info-row">
                <span class="info-label">系统 ID</span>
                <span class="info-value" id="system_id">-</span>
            </div>
            <div class="info-row">
                <span class="info-label">QQ 号码</span>
                <span class="info-value" id="qq-number">请登录</span>
            </div>
            <div class="info-row">
                <span class="info-label">性别</span>
                <span class="info-value" id="gender">未知</span>
            </div>
        </div>

        <!-- 服务 -->
        <div class="section-title">服务</div>
        <div class="list">

            <a href="./notebook.html" class="link-row">
                <div class="row-icon"><i class="fas fa-sticky-note"></i></div>
                <div class="row-main">
                    <div class="row-title">笔记本</div>
                    <div class="row-desc">本地存储，安全便捷</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="wugang.apk" class="link-row">
                <div class="row-icon"><i class="fa-solid fa-download"></i></div>
                <div class="row-main">
                    <div class="row-title">下载武校圈 APP</div>
                    <div class="row-desc">更加快捷的访问（仅安卓）</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="login-data.php" class="link-row" data-login-only>
                <div class="row-icon"><i class="fa fa-calendar"></i></div>
                <div class="row-main">
                    <div class="row-title">账号登录记录</div>
                    <div class="row-desc">查看你的登录历史</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="posts_history.php" class="link-row" data-login-only>
                <div class="row-icon"><i class="fa fa-history"></i></div>
                <div class="row-main">
                    <div class="row-title">历史动态</div>
                    <div class="row-desc">查看和删除你的历史动态</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="service/problem/problem.php" class="link-row">
                <div class="row-icon"><i class="fas fa-question-circle"></i></div>
                <div class="row-main">
                    <div class="row-title">反馈问题</div>
                    <div class="row-desc">向开发者报告问题</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="find.php" class="link-row" data-login-only>
                <div class="row-icon"><i class="fas fa-lock"></i></div>
                <div class="row-main">
                    <div class="row-title">忘记密码</div>
                    <div class="row-desc">找回你的账户密码</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="change_password.php" class="link-row" data-login-only>
                <div class="row-icon"><i class="fas fa-key"></i></div>
                <div class="row-main">
                    <div class="row-title">修改密码</div>
                    <div class="row-desc">更改你的账号密码</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="wenjuan.php" class="link-row" data-login-only>
                <div class="row-icon"><i class="fas fa-crown"></i></div>
                <div class="row-main">
                    <div class="row-title">成为管理员</div>
                    <div class="row-desc">申请成为管理员</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="about.html" class="link-row">
                <div class="row-icon"><i class="fa-solid fa-circle-info"></i></div>
                <div class="row-main">
                    <div class="row-title">关于</div>
                    <div class="row-desc">段游孤独一生</div>
                </div>
                <span class="chevron">›</span>
            </a>

            <a href="update-data.html" class="link-row">
                <div class="row-icon"><i class="fa-solid fa-file-lines"></i></div>
                <div class="row-main">
                    <div class="row-title">更新日志</div>
                    <div class="row-desc">项目的更新历史</div>
                </div>
                <span class="chevron">›</span>
            </a>

        </div>

        <!-- 危险操作 -->
        <div class="section-title" data-login-only>危险操作</div>
        <div class="list" data-login-only>
            <a href="javascript:void(0);" onclick="applyForDeletion()" class="link-row">
                <div class="row-icon" style="background: rgba(239, 68, 68, .12); color: #EF4444;">
                    <i class="fas fa-trash-alt"></i>
                </div>
                <div class="row-main">
                    <div class="row-title">申请注销</div>
                    <div class="row-desc">申请注销你的账户（不可恢复）</div>
                </div>
                <span class="chevron">›</span>
            </a>
        </div>

        <!-- 退出登录 -->
        <button type="button" onclick="logout()" class="btn-logout" data-login-only>
            退出登录
        </button>

    </main>

    <!-- ================= 更换头像弹层 ================= -->
    <div class="modal-mask" id="editModal" hidden>
        <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="editTitle">
            <div class="modal-title" id="editTitle">更换头像</div>
            <p class="modal-hint">注意：已发表的帖子头像保持原样，保留记忆感</p>

            <div class="edit-avatar" id="editAvatarBox" title="点击选择图片">
                <img id="editAvatarPreview" src="default-avatar.jpg" alt="头像预览">
                <div class="edit-avatar-tip"><i class="fa-solid fa-camera"></i> 点击更换</div>
            </div>
            <input type="file" id="avatarFile" accept="image/*" hidden>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" id="editCancel">取消</button>
                <button type="button" class="btn-save" id="editSave">保存</button>
            </div>
            <div class="modal-msg" id="editMsg"></div>
        </div>
    </div>

    <!-- ================= 更换背景弹层 ================= -->
    <div class="modal-mask" id="bgModal" hidden>
        <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="bgTitle">
            <div class="modal-title" id="bgTitle">更换背景图</div>
            <p class="modal-hint">自动居中裁剪显示，建议使用横向图片，不超过 5MB</p>

            <div class="edit-bg" id="editBgBox" title="点击选择图片">
                <img id="editBgPreview" src="poster2.webp" alt="背景预览">
                <div class="edit-avatar-tip"><i class="fa-solid fa-camera"></i> 点击更换</div>
            </div>
            <input type="file" id="bgFile" accept="image/*" hidden>

            <div class="modal-actions">
                <button type="button" class="btn-cancel" id="bgCancel">取消</button>
                <button type="button" class="btn-save" id="bgSave">保存</button>
            </div>
            <div class="modal-msg" id="bgMsg"></div>
        </div>
    </div>

    <script>
        // ---------- 通用引用 ----------
        var API_URL = window.location.pathname;   // 提交到当前页面（同一文件处理）

        var elAvatarWrap   = document.getElementById('avatarWrap');
        var elAvatar       = document.getElementById('avatar');
        var elUsername     = document.getElementById('username');
        var elUserId       = document.getElementById('user-id');
        var elSystemId     = document.getElementById('system_id');
        var elQqNumber     = document.getElementById('qq-number');
        var elGender       = document.getElementById('gender');
        var elHero         = document.getElementById('profileHero');
        var elBgEditBtn    = document.getElementById('bgEditBtn');

        var elModal        = document.getElementById('editModal');
        var elModalMsg     = document.getElementById('editMsg');
        var elAvatarBox    = document.getElementById('editAvatarBox');
        var elAvatarPrev   = document.getElementById('editAvatarPreview');
        var elAvatarFile   = document.getElementById('avatarFile');
        var elBtnCancel    = document.getElementById('editCancel');
        var elBtnSave      = document.getElementById('editSave');

        var elBgModal      = document.getElementById('bgModal');
        var elBgMsg        = document.getElementById('bgMsg');
        var elBgBox        = document.getElementById('editBgBox');
        var elBgPrev       = document.getElementById('editBgPreview');
        var elBgFile       = document.getElementById('bgFile');
        var elBgCancel     = document.getElementById('bgCancel');
        var elBgSave       = document.getElementById('bgSave');

        var MAX_SIZE = 5 * 1024 * 1024;

        var pendingAvatarFile = null;   // 待上传的新头像文件
        var pendingPreviewUrl = null;   // 预览用的 objectURL

        var pendingBgFile = null;       // 待上传的新背景文件
        var pendingBgUrl  = null;       // 背景预览 objectURL

        // ---------- 读取本地用户 ----------
        function getStoredUser() {
            try { return JSON.parse(localStorage.getItem('userInfo')); } catch (e) { return null; }
        }

        // ---------- 登录态控制需登录的入口 ----------
        function setLoginOnlyVisible(show) {
            var root = document.documentElement;
            if (show) root.classList.add('has-login');
            else      root.classList.remove('has-login');
        }

        // ---------- 背景图 ----------
        function applyHeroBackground(bg) {
            if (bg) {
                var safe = String(bg)
                    .replace(/\\/g, '\\\\')
                    .replace(/"/g, '\\"')
                    .replace(/[\r\n]/g, '');
                elHero.style.setProperty('--hero-bg', 'url("' + safe + '")');
            } else {
                elHero.style.removeProperty('--hero-bg');
            }
        }

        // ---------- 加载用户信息 ----------
        document.addEventListener('DOMContentLoaded', function () {
            var user = getStoredUser();
            if (user && user.id) {
                renderUser(user);
                syncProfile(user.id);   // 从服务器拉取最新资料（修复 system_id 不显示）
            } else {
                renderGuest();
            }
        });

        function renderUser(userInfo) {
            elAvatar.src = userInfo.portrait || 'default-avatar.jpg';
            elUsername.textContent = userInfo.pname || '匿名用户';
            elUserId.textContent = 'ID: ' + (userInfo.id || '-');

            // 系统 ID：兼容 system_id / systemId 两种字段，且保留前导 0
            var sid = (userInfo.system_id !== undefined && userInfo.system_id !== null)
                ? userInfo.system_id
                : userInfo.systemId;
            sid = (sid === undefined || sid === null) ? '' : String(sid).trim();
            elSystemId.textContent = sid ? ('SYS-' + sid) : '未分配';

            elQqNumber.textContent = userInfo.id || '-';

            var g = userInfo.gender;
            elGender.textContent = (g === '男' || g === '女' || g === '保密') ? g : '未知';

            applyHeroBackground(userInfo.background);

            setLoginOnlyVisible(true);
            elBgEditBtn.hidden = false;

            elAvatarWrap.classList.add('editable');
            elAvatarWrap.onclick = function (e) {
                e.stopPropagation();
                openEditor();
            };
        }

        function renderGuest() {
            elAvatar.src = 'default-avatar.jpg';
            elUsername.textContent = '游客';
            elUserId.textContent = '未登录';
            elSystemId.textContent = '-';
            elQqNumber.textContent = '请登录';
            elGender.textContent = '未知';

            applyHeroBackground('');

            setLoginOnlyVisible(false);
            elBgEditBtn.hidden = true;

            elAvatarWrap.classList.remove('editable');
            elAvatarWrap.onclick = null;
        }

        /* 从服务器同步最新用户资料 */
        function syncProfile(id) {
            var fd = new FormData();
            fd.append('action', 'get_profile');
            fd.append('id', id);

            fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (!data || !data.ok || !data.user) return;

                    var stored = getStoredUser() || {};
                    var merged = {
                        id:         data.user.id         || stored.id         || '',
                        system_id:  data.user.system_id  || '',
                        pname:      data.user.pname      || stored.pname      || '',
                        gender:     data.user.gender     || stored.gender     || '',
                        portrait:   data.user.portrait   || stored.portrait   || '',
                        background: data.user.background || ''
                    };

                    try { localStorage.setItem('userInfo', JSON.stringify(merged)); } catch (e) {}
                    renderUser(merged);
                })
                .catch(function () { /* 网络异常时保留本地缓存显示 */ });
        }

        // ---------- 弹层通用 ----------
        function setMsg(el, text, ok) {
            el.textContent = text || '';
            el.className = 'modal-msg' + (ok ? ' ok' : '');
        }

        /* ============ 头像弹层 ============ */
        function openEditor() {
            var user = getStoredUser();
            if (!user || !user.id) return;

            pendingAvatarFile = null;
            if (pendingPreviewUrl) {
                URL.revokeObjectURL(pendingPreviewUrl);
                pendingPreviewUrl = null;
            }
            elAvatarFile.value = '';

            elAvatarPrev.src = user.portrait || 'default-avatar.jpg';
            setMsg(elModalMsg, '');

            elModal.hidden = false;
            document.body.style.overflow = 'hidden';
        }

        function closeEditor() {
            elModal.hidden = true;
            document.body.style.overflow = '';

            if (pendingPreviewUrl) {
                URL.revokeObjectURL(pendingPreviewUrl);
                pendingPreviewUrl = null;
            }
            pendingAvatarFile = null;
            elAvatarFile.value = '';
            setMsg(elModalMsg, '');
        }

        elBtnCancel.addEventListener('click', closeEditor);

        elModal.addEventListener('click', function (e) {
            if (e.target === elModal) closeEditor();
        });

        elAvatarBox.addEventListener('click', function () {
            elAvatarFile.click();
        });

        elAvatarFile.addEventListener('change', function (e) {
            var file = e.target.files && e.target.files[0];
            if (!file) return;

            if (!/^image\//.test(file.type)) {
                setMsg(elModalMsg, '请选择图片文件');
                elAvatarFile.value = '';
                return;
            }
            if (file.size > MAX_SIZE) {
                setMsg(elModalMsg, '图片不能超过 5MB');
                elAvatarFile.value = '';
                return;
            }

            if (pendingPreviewUrl) URL.revokeObjectURL(pendingPreviewUrl);
            pendingPreviewUrl = URL.createObjectURL(file);
            elAvatarPrev.src = pendingPreviewUrl;
            pendingAvatarFile = file;
            setMsg(elModalMsg, '');
        });

        elBtnSave.addEventListener('click', function () {
            var user = getStoredUser();
            if (!user || !user.id) return;

            if (!pendingAvatarFile) {
                setMsg(elModalMsg, '请先点击圆形区域选择一张图片');
                return;
            }

            var fd = new FormData();
            fd.append('action', 'update_avatar');
            fd.append('id', user.id);
            fd.append('avatar', pendingAvatarFile);

            elBtnSave.disabled = true;
            elBtnSave.textContent = '保存中…';
            setMsg(elModalMsg, '');

            fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (res) {
                    return res.text().then(function (text) {
                        var data;
                        try { data = JSON.parse(text); }
                        catch (err) { throw new Error('服务器返回异常'); }
                        if (!res.ok && !data.msg) throw new Error('请求失败（' + res.status + '）');
                        return data;
                    });
                })
                .then(function (data) {
                    if (!data || !data.ok) throw new Error((data && data.msg) || '保存失败');

                    if (data.portrait) user.portrait = data.portrait;
                    try { localStorage.setItem('userInfo', JSON.stringify(user)); } catch (e) {}

                    renderUser(user);

                    elBtnSave.disabled = false;
                    elBtnSave.textContent = '保存';
                    setMsg(elModalMsg, data.msg || '头像已更新', true);
                    setTimeout(closeEditor, 600);
                })
                .catch(function (err) {
                    elBtnSave.disabled = false;
                    elBtnSave.textContent = '保存';
                    setMsg(elModalMsg, err && err.message ? err.message : '网络错误，请稍后重试');
                });
        });

        /* ============ 背景弹层 ============ */
        elBgEditBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            openBgEditor();
        });

        function openBgEditor() {
            var user = getStoredUser();
            if (!user || !user.id) return;

            pendingBgFile = null;
            if (pendingBgUrl) {
                URL.revokeObjectURL(pendingBgUrl);
                pendingBgUrl = null;
            }
            elBgFile.value = '';

            elBgPrev.src = user.background || 'poster2.webp';
            setMsg(elBgMsg, '');

            elBgModal.hidden = false;
            document.body.style.overflow = 'hidden';
        }

        function closeBgEditor() {
            elBgModal.hidden = true;
            document.body.style.overflow = '';

            if (pendingBgUrl) {
                URL.revokeObjectURL(pendingBgUrl);
                pendingBgUrl = null;
            }
            pendingBgFile = null;
            elBgFile.value = '';
            setMsg(elBgMsg, '');
        }

        elBgCancel.addEventListener('click', closeBgEditor);

        elBgModal.addEventListener('click', function (e) {
            if (e.target === elBgModal) closeBgEditor();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            if (!elModal.hidden) closeEditor();
            if (!elBgModal.hidden) closeBgEditor();
        });

        elBgBox.addEventListener('click', function () {
            elBgFile.click();
        });

        elBgFile.addEventListener('change', function (e) {
            var file = e.target.files && e.target.files[0];
            if (!file) return;

            if (!/^image\//.test(file.type)) {
                setMsg(elBgMsg, '请选择图片文件');
                elBgFile.value = '';
                return;
            }
            if (file.size > MAX_SIZE) {
                setMsg(elBgMsg, '图片不能超过 5MB');
                elBgFile.value = '';
                return;
            }

            if (pendingBgUrl) URL.revokeObjectURL(pendingBgUrl);
            pendingBgUrl = URL.createObjectURL(file);
            elBgPrev.src = pendingBgUrl;
            pendingBgFile = file;
            setMsg(elBgMsg, '');
        });

        elBgSave.addEventListener('click', function () {
            var user = getStoredUser();
            if (!user || !user.id) return;

            if (!pendingBgFile) {
                setMsg(elBgMsg, '请先点击上方区域选择一张图片');
                return;
            }

            var fd = new FormData();
            fd.append('action', 'update_background');
            fd.append('id', user.id);
            fd.append('background', pendingBgFile);

            elBgSave.disabled = true;
            elBgSave.textContent = '保存中…';
            setMsg(elBgMsg, '');

            fetch(API_URL, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (res) {
                    return res.text().then(function (text) {
                        var data;
                        try { data = JSON.parse(text); }
                        catch (err) { throw new Error('服务器返回异常'); }
                        if (!res.ok && !data.msg) throw new Error('请求失败（' + res.status + '）');
                        return data;
                    });
                })
                .then(function (data) {
                    if (!data || !data.ok) throw new Error((data && data.msg) || '保存失败');

                    if (data.background) {
                        user.background = data.background;
                        try { localStorage.setItem('userInfo', JSON.stringify(user)); } catch (e) {}
                        applyHeroBackground(data.background);
                    }

                    elBgSave.disabled = false;
                    elBgSave.textContent = '保存';
                    setMsg(elBgMsg, data.msg || '背景已更新', true);
                    setTimeout(closeBgEditor, 600);
                })
                .catch(function (err) {
                    elBgSave.disabled = false;
                    elBgSave.textContent = '保存';
                    setMsg(elBgMsg, err && err.message ? err.message : '网络错误，请稍后重试');
                });
        });

        // ---------- 退出登录 ----------
        function logout() {
            if (!confirm('确定要退出登录吗？')) return;
            try {
                localStorage.removeItem('userInfo');
                localStorage.removeItem('lastLoginId');
                localStorage.removeItem('likedPosts');
                localStorage.removeItem('likedComments');
            } catch (e) {}
            alert('已退出登录');
            // 留在当前页面，刷新后自动回到游客状态
            window.location.reload();
        }

        // ---------- 申请注销 ----------
        function applyForDeletion() {
            var userInfo = null;
            try { userInfo = JSON.parse(localStorage.getItem('userInfo')); } catch (e) {}
            if (!userInfo) {
                alert('请先登录');
                return;
            }
            if (confirm('确定要注销账户 [' + userInfo.pname + '] 吗？此操作不可恢复！')) {
                window.location.href = 'cancel.php?uid=' + encodeURIComponent(userInfo.id);
            }
        }
        // ---------- 应用首页共享的背景图（读 userInfo.core_bkimg） ----------
        (function () {
            var user = null;
            try { user = JSON.parse(localStorage.getItem('userInfo') || 'null'); } catch (e) {}
            if (!user || !user.id || !user.core_bkimg) return;

            var safe = String(user.core_bkimg).replace(/"/g, '\\"').replace(/[\r\n]/g, '');
            document.documentElement.style.setProperty('--user-bg-img', 'url("' + safe + '")');
            document.body.classList.add('has-user-bg');
        })();
    </script>
</body>
</html>