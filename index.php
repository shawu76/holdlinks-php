<?php
/**
 * 入口 / 短码路由
 * 支持： /pMJoBP  （需 .htaccess 或 Nginx rewrite）
 *        index.php?c=pMJoBP  （无 rewrite 环境）
 */
require __DIR__ . '/lib/bootstrap.php';

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer-when-downgrade');

$code = isset($_GET['c']) ? trim((string) $_GET['c']) : '';

// 未走 rewrite 时，从 PATH_INFO / REQUEST_URI 里兜底解析
if ($code === '') {
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    $path = trim(rawurldecode($path), '/');
    $base = trim(base_path(), '/');
    if ($base !== '' && strpos($path, $base) === 0) {
        $path = trim(substr($path, strlen($base)), '/');
    }
    if ($path !== '' && strpos($path, '.') === false) {
        $code = $path;
    }
}

hl_guard_system();

/* ============================================================
 * 自定义后台入口：真路由（地址栏保持 /别名/xxx.php，不再跳 /admin）
 * ========================================================== */
(function () {
    $alias = trim((string) setting('admin_alias', ''), '/ ');
    if ($alias === '') {
        return; // 未设置别名，走默认的 /admin/
    }

    // 取当前请求相对站点根的路径（保留是否带尾斜杠的信息）
    // 合并重复斜杠、别名不区分大小写，与 hl_guard_system() 的判断口径保持一致
    $rawPath  = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
    $hasSlash = substr($rawPath, -1) === '/';
    $path     = trim((string) preg_replace('#/+#', '/', $rawPath), '/');
    $pathCmp  = strtolower($path);
    $aliasCmp = strtolower($alias);

    // 依次尝试：直接以别名开头 / 去掉子目录前缀后以别名开头
    $rest = null;
    if ($pathCmp === $aliasCmp) {
        $rest = '';
    } elseif (strpos($pathCmp, $aliasCmp . '/') === 0) {
        $rest = substr($path, strlen($alias) + 1);
    } else {
        $base = trim(base_path(), '/');
        if ($base !== '' && strpos($pathCmp, strtolower($base) . '/') === 0) {
            $trimmed    = substr($path, strlen($base) + 1);
            $trimmedCmp = strtolower($trimmed);
            if ($trimmedCmp === $aliasCmp) {
                $rest = '';
            } elseif (strpos($trimmedCmp, $aliasCmp . '/') === 0) {
                $rest = substr($trimmed, strlen($alias) + 1);
            }
        }
    }
    if ($rest === null) {
        return; // 不是后台入口
    }

    // /别名 → /别名/：保证页面里的相对链接（users.php 等）解析正确
    if ($rest === '' && !$hasSlash) {
        header('Location: ' . base_path() . '/' . $alias . '/', true, 302);
        exit;
    }

    $sub = trim($rest, '/');
    if ($sub === '') {
        $sub = 'login.php';
    }

    // 只允许 admin 目录下的文件，防目录穿越
    // 同时支持 /别名/users 与 /别名/users.php 两种写法
    if (!preg_match('/^[A-Za-z0-9_]+(\.php)?$/', $sub)) {
        http_response_code(404);
        require __DIR__ . '/templates/404.php';
        exit;
    }
    if (!preg_match('/\.php$/i', $sub)) {
        $sub .= '.php';
    }
    $file = __DIR__ . '/admin/' . $sub;
    if (!is_file($file)) {
        http_response_code(404);
        require __DIR__ . '/templates/404.php';
        exit;
    }

    define('HL_ADMIN_ROUTED', true);
    define('HL_ADMIN_PAGE', $sub);   // 供 hl_guard_system() 判断当前是否升级页/登录页
    require $file;
    exit;
})();

// 链接失效检测：有人访问前台时顺带检测一小批（响应发出后在后台执行，见 lib/link_check.php）
link_check_maybe_run();

$code = preg_replace('/[^A-Za-z0-9_\-]/', '', $code);

/* ---------- 首页 ---------- */
if ($code === '') {
    require __DIR__ . '/templates/home.php';
    exit;
}

/* ---------- 站内固定页面 ---------- */
if (in_array($code, ['search', 'terms', 'privacy', 'complaint'], true)) {
    if ($code === 'search') {
        require __DIR__ . '/templates/search.php';
    } else {
        $pageKey = $code;
        require __DIR__ . '/templates/page.php';
    }
    exit;
}

/* ---------- 查询资源 ---------- */
$res = db_row('SELECT * FROM hl_resources WHERE code = ? LIMIT 1', [$code]);

if (!$res || (int) $res['status'] !== 1) {
    // 用 200 输出站内提示页：404 状态码可能被 Nginx 的 error_page 404 / CDN 默认 404 页替换，
    // 变成只有一行 "404 Not Found"。页面本身带 noindex，不影响 SEO。
    header('X-Robots-Tag: noindex');
    require __DIR__ . '/templates/404.php';
    exit;
}

/* ---------- 访问统计（失败不影响页面） ---------- */
try {
    db_exec('UPDATE hl_resources SET views = views + 1 WHERE id = ?', [$res['id']]);
    db_exec(
        'INSERT INTO hl_visits (resource_id, ip, ua, referer, created_at) VALUES (?, ?, ?, ?, ?)',
        [
            (int) $res['id'],
            mb_substr(client_ip(), 0, 45),
            mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 250),
            mb_substr($_SERVER['HTTP_REFERER'] ?? '', 0, 250),
            date('Y-m-d H:i:s'),
        ]
    );
} catch (Throwable $e) {
    // 忽略统计异常
}

$theme = theme_of($res['netdisk']);
if (!empty($res['accent'])) {
    $theme['accent'] = $res['accent'];
}
if (!empty($res['page_bg'])) {
    $theme['bg'] = $res['page_bg'];
}

/* ---------- 链接已失效：显示提示页，电脑手机都不再跳网盘 ---------- */
if (link_is_dead($res) && link_block_dead()) {
    // 和「短链不存在」一样用 200 输出自定义的「资源已失效」页面：
    // 返回 404 状态会被 Nginx error_page 404 / CDN 默认 404 页替换成一行 "404 Not Found"；
    // 页面里有 noindex，并加 X-Robots-Tag，搜索引擎不会收录。
    header('X-Robots-Tag: noindex');
    require __DIR__ . '/templates/expired.php';
    exit;
}

/* ---------- 移动端直接跳转网盘 ---------- */
$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
if ((int) setting('mobile_redirect', 1) === 1
    && is_mobile_ua($ua)
    && trim((string) $res['share_url']) !== ''
) {
    header('Location: ' . $res['share_url'], true, 302);
    exit;
}

/* ---------- 渲染落地页 ---------- */
require __DIR__ . '/templates/landing.php';
