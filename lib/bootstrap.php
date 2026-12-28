<?php
/**
 * 引导文件：配置、会话、数据库、公共函数、全局异常兜底
 */

if (defined('HL_BOOTSTRAPPED')) {
    return;
}
define('HL_BOOTSTRAPPED', true);
define('HL_ROOT', dirname(__DIR__));

/* 配置文件：不存在时自动从 config.sample.php 生成（升级包不含 config.php，避免覆盖你的数据库密码） */
$hlConfigFile = HL_ROOT . '/config.php';
if (!is_file($hlConfigFile)) {
    $hlSample = HL_ROOT . '/config.sample.php';
    if (is_file($hlSample) && @copy($hlSample, $hlConfigFile)) {
        @chmod($hlConfigFile, 0644);
    } else {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo '<meta charset="utf-8"><div style="font-family:sans-serif;max-width:560px;margin:80px auto;line-height:1.8">'
            . '<h2 style="color:#c22a24">缺少 config.php</h2>'
            . '<p>程序需要 <code>config.php</code> 保存数据库配置，但当前目录不可写，无法自动创建。</p>'
            . '<p>请把 <code>config.sample.php</code> 复制一份并重命名为 <code>config.php</code>，然后刷新本页。</p>'
            . '</div>';
        exit;
    }
}
$GLOBALS['hl_config'] = require $hlConfigFile;
$GLOBALS['hl_error_shown'] = false;

if (!empty($GLOBALS['hl_config']['debug'])) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
}

date_default_timezone_set('Asia/Shanghai');

require_once HL_ROOT . '/lib/db.php';
require_once HL_ROOT . '/lib/migrate.php';
require_once HL_ROOT . '/lib/schema.php';
require_once HL_ROOT . '/lib/helpers.php';
require_once HL_ROOT . '/lib/geetest.php';
require_once HL_ROOT . '/lib/netdisk_fetch.php';
require_once HL_ROOT . '/lib/link_check.php';
require_once HL_ROOT . '/lib/cdp.php';
require_once HL_ROOT . '/lib/xunlei_chrome.php';
require_once HL_ROOT . '/lib/backup.php';
require_once HL_ROOT . '/lib/changelog.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('HL_SID');
    @session_start();
}

// 必须在任何 HTML 输出之前生成 CSRF token，才能把兜底 cookie 写下去
if (session_status() === PHP_SESSION_ACTIVE) {
    csrf_token();
}

/**
 * 未安装时把访客引导到安装页
 * 只在数据库能连上、但 installed 标记缺失时触发，避免数据库故障时死循环。
 */
/**
 * 系统守卫：未安装 → 安装页；已安装但版本不一致 → 强制升级页
 *
 * 判断顺序与触发条件：
 *   1) 数据库连不上        → 放行，交给页面自身报错（避免死循环）
 *   2) 没有 installed 标记 → 跳 install.php
 *   3) installed 但 db_version < 代码要求 或 code_version ≠ HL_VERSION
 *                          → 跳后台升级页（/后台别名/upgrade 或 /admin/upgrade.php），必须升完才能用
 *
 * 边界：
 *   - install.php / 升级页 / 登录页自身不拦截，否则会无限跳转
 *   - 跳转目标就是当前地址时不再 302（hl_guard_redirect），杜绝「跳自己」的死循环
 *   - install.php 被删除时不再跳转，改为输出提示页（否则 404 死循环）
 *   - API 请求返回 JSON 503，而不是 302（避免接口拿到 HTML）
 */
function hl_guard_system(): void
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (strpos($script, '/install.php') !== false) {
        return;
    }

    $base = base_path();
    $isApi = (bool) preg_match('#/api(/|\.php|$)#', $script)
        || (bool) preg_match('#^/api/#', (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));

    // 1) 数据库不可用 → 不拦截
    try {
        $all = settings_all();
    } catch (Throwable $e) {
        return;
    }

    // 2) 未安装
    $installed = (string) ($all['installed'] ?? '');
    if ($installed === '') {
        if ($isApi) {
            hl_guard_json(503, '站点尚未安装');
        }
        hl_guard_redirect($base . '/install.php');
        return;
    }

    // 3) 版本不一致 → 强制升级
    $dbVer   = (int) ($all['db_version'] ?? 0);
    $codeVer = (string) ($all['code_version'] ?? '');
    $latest  = hl_latest_version();
    $cur     = defined('HL_VERSION') ? HL_VERSION : '';

    $needDb   = $dbVer < $latest;
    // code_version 为空 = 从旧版本升上来的库，必须走一次升级写入版本
    $needCode = ($cur !== '' && $codeVer !== $cur);

    if ($needDb || $needCode) {
        // 升级页与登录页必须放行，否则会「升级页跳自己」死循环。
        // 别名模式下地址是 /别名/upgrade（无 .php，由 index.php 在守卫之后才路由），
        // SCRIPT_NAME 是 /index.php，前两个判断罩不住 —— 必须再按 REQUEST_URI 判断一次，漏了就是 302 循环。
        // 路径先归一化（合并重复斜杠、去掉部署子目录前缀与首尾斜杠），别名不区分大小写。
        $reqPath = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
        $reqPath = trim((string) preg_replace('#/+#', '/', $reqPath), '/');
        $baseT   = trim((string) preg_replace('#/+#', '/', $base), '/');
        if ($baseT !== '' && strpos($reqPath, $baseT . '/') === 0) {
            $reqPath = trim(substr($reqPath, strlen($baseT) + 1), '/');
        } elseif ($baseT !== '' && $reqPath === $baseT) {
            $reqPath = '';
        }
        $aliasNow = trim((string) preg_replace('#/+#', '/', (string) ($all['admin_alias'] ?? '')), '/ ');
        $isUpgradePage = (defined('HL_ADMIN_PAGE') && in_array(HL_ADMIN_PAGE, ['upgrade.php', 'login.php'], true))
            || (bool) preg_match('#/(upgrade|login)\.php$#i', $script)
            || ($aliasNow !== '' && (bool) preg_match('#^' . preg_quote($aliasNow, '#') . '/(?:upgrade|login)(?:\.php)?$#i', $reqPath));
        if ($isUpgradePage) {
            return;
        }

        if ($isApi) {
            hl_guard_json(503, '系统正在升级，请稍后重试');
        }

        // 升级入口在后台，不在 install.php
        $alias = trim((string) preg_replace('#/+#', '/', (string) setting('admin_alias', '')), '/ ');
        $upgradeUrl = $alias !== ''
            ? $base . '/' . $alias . '/upgrade'
            : $base . '/admin/upgrade.php';

        if (!is_file(HL_ROOT . '/admin/upgrade.php')) {
            hl_guard_fatal('检测到版本升级，但后台升级页面缺失。请重新上传完整程序包后刷新本页。');
        }
        hl_guard_redirect($upgradeUrl);
        return;
    }
}

/**
 * 守卫跳转：目标就是当前地址时直接返回，绝不再 302 自跳。
 * 自跳会形成 302 死循环，几秒内就能把请求数刷过 WAF 的 CC 阈值，导致整站 IP 被封。
 */
function hl_guard_redirect(string $url): void
{
    $norm = static function (string $p): string {
        $p = rawurldecode($p);
        return '/' . trim((string) preg_replace('#/+#', '/', $p), '/');
    };
    $cur = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (strcasecmp($norm($cur), $norm($url)) === 0) {
        return;
    }
    header('Location: ' . $url, true, 302);
    exit;
}

/** 守卫的 JSON 响应 */
function hl_guard_json(int $code, string $msg): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['code' => 1005, 'message' => $msg, 'data' => null], JSON_UNESCAPED_UNICODE);
    exit;
}

/** 守卫的兜底提示页 */
function hl_guard_fatal(string $msg): void
{
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>需要升级</title>'
        . '<div style="font-family:system-ui;max-width:560px;margin:120px auto;padding:28px;'
        . 'border:1px solid #f3e2bd;background:#fffaef;border-radius:14px;color:#8a6516;line-height:1.8">'
        . '<h1 style="font-size:18px;margin:0 0 10px">需要升级</h1><p style="margin:0">' . e($msg) . '</p></div>';
    exit;
}

/** 兼容旧调用名 */
function hl_require_installed(): void
{
    hl_guard_system();
}

/* ------------------------------------------------------------
 * 兜底：任何未捕获异常 / 致命错误都不再白屏，而是给出可操作的提示
 * ---------------------------------------------------------- */
function hl_fatal_page(string $message, bool $isDb = false): void
{
    if ($GLOBALS['hl_error_shown']) {
        return;
    }
    $GLOBALS['hl_error_shown'] = true;

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
    }

    $debug = !empty($GLOBALS['hl_config']['debug']);
    $title = $isDb ? '数据库连接失败' : '站点暂时无法访问';
    $hint  = $isDb
        ? '请检查 <code>config.php</code> 中 <code>db</code> 段的 host / database / username / password，或访问 <a href="install.php">install.php</a> 重新填写数据库信息。'
        : '请稍后重试。如果刚部署完成，可先访问 <a href="install.php">install.php</a> 检查运行环境。';

    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex">'
        . '<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title><style>'
        . 'body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f4f6fb;color:#1f2430;'
        . 'font-family:-apple-system,BlinkMacSystemFont,"微软雅黑","Segoe UI",Roboto,Arial,sans-serif;padding:24px}'
        . '.box{max-width:560px;background:#fff;border:1px solid #e5e9f2;border-radius:18px;padding:30px 28px;'
        . 'box-shadow:0 12px 40px rgba(13,83,255,.08)}'
        . 'h1{font-size:19px;margin:0 0 10px;display:flex;align-items:center;gap:10px}'
        . 'h1 b{width:26px;height:26px;border-radius:8px;background:#e0322b;color:#fff;display:grid;place-items:center;'
        . 'font-size:15px;flex:0 0 26px}'
        . 'p{font-size:14px;line-height:1.8;color:#4d5561;margin:0 0 12px}'
        . 'code{background:#f5f7fb;border:1px solid #e5e9f2;border-radius:6px;padding:1px 6px;font-size:13px}'
        . 'a{color:#0d53ff}'
        . 'pre{background:#fbfcfe;border:1px solid #eef1f7;border-radius:10px;padding:12px;font-size:12px;'
        . 'overflow:auto;color:#8a9099;white-space:pre-wrap;word-break:break-all}'
        . '</style></head><body><div class="box"><h1><b>!</b>'
        . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h1><p>' . $hint . '</p>';

    if ($debug) {
        echo '<pre>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</pre>';
    }

    echo '</div></body></html>';
    exit;
}

set_exception_handler(function (Throwable $e) {
    error_log('[HL] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    $isDb = $e instanceof PDOException
        || stripos($e->getMessage(), 'SQLSTATE') !== false
        || stripos($e->getMessage(), 'Access denied for user') !== false;
    hl_fatal_page($e->getMessage(), $isDb);
});

register_shutdown_function(function () {
    if ($GLOBALS['hl_error_shown']) {
        return;
    }
    $err = error_get_last();
    if (!$err || !in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        return;
    }
    error_log('[HL] Fatal: ' . $err['message'] . ' @ ' . $err['file'] . ':' . $err['line']);
    hl_fatal_page($err['message'] . ' @ ' . $err['file'] . ':' . $err['line']);
});
