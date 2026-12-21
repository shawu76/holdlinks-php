<?php
/**
 * 公共函数
 */

/** HTML 转义 */
function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 站点根路径（自动适配子目录部署） */
function base_path(): string
{
    static $b = null;
    if ($b !== null) {
        return $b;
    }
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    // 注意：Windows 下 dirname() 返回的是反斜杠，需先归一化
    $dir    = str_replace('\\', '/', dirname($script));
    $dir    = rtrim($dir, '/');
    // admin / user 是应用子目录，需退回到站点根
    if (preg_match('#/(admin|user)$#', $dir)) {
        $dir = rtrim(substr($dir, 0, (int) strrpos($dir, '/')), '/');
    }
    // 自定义后台别名同样是「虚拟子目录」，也要退回到站点根
    $alias = '';
    try {
        $alias = trim((string) setting('admin_alias', ''), '/ ');
    } catch (Throwable $e) {
        $alias = '';
    }
    if ($alias !== '' && preg_match('#/' . preg_quote($alias, '#') . '$#', $dir)) {
        $dir = rtrim(substr($dir, 0, -strlen('/' . $alias)), '/');
    }
    if ($dir === '.' || $dir === '/') {
        $dir = '';
    }
    $b = $dir;
    return $b;
}

/**
 * 后台页面地址
 *
 * 默认模式（未设别名）：返回相对文件名，保持原样。
 * 别名模式：返回 /别名/xxx（去掉 .php）——
 *   因为 Nginx 的 location ~ \.php$ 会直接接管带 .php 的 URI，
 *   去找 /别名/index.php 这个不存在的文件并返回 404，
 *   请求根本进不到路由。无扩展名路径才能被 index.php 正常处理。
 */
function admin_url(string $file = 'index.php'): string
{
    $file = ltrim($file, '/');
    $alias = '';
    try {
        $alias = trim((string) setting('admin_alias', ''), '/ ');
    } catch (Throwable $e) {
        $alias = '';
    }
    if ($alias === '') {
        return $file;
    }
    $clean = preg_replace('/\.php$/i', '', $file);
    return base_path() . '/' . $alias . '/' . $clean;
}

/** 静态资源地址 */
function asset(string $path): string
{
    return base_path() . '/assets/' . ltrim($path, '/');
}

/** 当前访问协议 + 域名 */
function site_origin(): string
{
    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

/* ---------------- 设置项 ---------------- */

function settings_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache !== null && !$reload) {
        return $cache;
    }
    $cache = [];
    try {
        foreach (db_all('SELECT k, v FROM hl_settings') as $row) {
            $cache[$row['k']] = $row['v'];
        }
    } catch (Throwable $e) {
        $cache = [];
    }
    return $cache;
}

function setting(string $key, $default = '')
{
    $all = settings_all();
    // 只要库里存了这个 key（哪怕是空字符串），就以库里的为准
    if (array_key_exists($key, $all)) {
        return $all[$key];
    }
    $cfg = config('site.' . $key, null);
    return $cfg !== null ? $cfg : $default;
}

function set_setting(string $key, $value): void
{
    $exists = db_value('SELECT COUNT(*) FROM hl_settings WHERE k = ?', [$key]);
    if ((int) $exists > 0) {
        db_exec('UPDATE hl_settings SET v = ? WHERE k = ?', [(string) $value, $key]);
    } else {
        db_exec('INSERT INTO hl_settings (k, v) VALUES (?, ?)', [$key, (string) $value]);
    }
    // 让同一次请求里后续的 setting() 读到新值
    settings_all(true);
}

/* ---------------- 短码 ---------------- */

function random_code(int $len = 6): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max   = strlen($chars) - 1;
    $out   = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, $max)];
    }
    return $out;
}

/** 生成不冲突的短码 */
function unique_code(int $len = 6): string
{
    for ($i = 0; $i < 20; $i++) {
        $code = random_code($len);
        if (!code_exists($code)) {
            return $code;
        }
    }
    return random_code(8);
}

function code_exists(string $code, int $exceptId = 0): bool
{
    $row = db_row('SELECT id FROM hl_resources WHERE code = ? LIMIT 1', [$code]);
    if (!$row) {
        return false;
    }
    return (int) $row['id'] !== $exceptId;
}

/** 保留字，避免与真实目录/文件冲突 */
function reserved_code(string $code): bool
{
    $bad = ['admin', 'assets', 'install', 'api', 'cron', 'cron.php', 'index', 'index.php', 'robots.txt', 'favicon.ico', 'data', 'lib', 'templates', 'search', 'terms', 'privacy', 'complaint'];
    return in_array(strtolower($code), $bad, true);
}

/** 短链完整地址 */
function short_link(string $code): string
{
    $domain = trim((string) setting('short_domain', ''));
    if ($domain !== '') {
        return rtrim($domain, '/') . '/' . $code;
    }
    return site_origin() . base_path() . '/' . $code;
}

/* ---------------- 访客信息 ---------------- */

function client_ip(): string
{
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = trim(explode(',', $_SERVER[$k])[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '';
}

function is_mobile(): bool
{
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    return (bool) preg_match('/Mobile|Android|iPhone|iPad|iPod|HarmonyOS|MicroMessenger/i', $ua);
}

/* ---------------- 网盘主题 ---------------- */

function theme_of(string $netdisk): array
{
    $themes = config('theme', []);
    $key    = isset($themes[$netdisk]) ? $netdisk : 'quark';
    $t      = $themes[$key];
    $t['key'] = $key;
    return $t;
}

/** 根据分享链接自动识别网盘 */
function detect_netdisk(string $url): string
{    $u = strtolower($url);
    if (strpos($u, 'quark') !== false) {
        return 'quark';
    }
    if (strpos($u, 'baidu') !== false || strpos($u, 'bdys') !== false) {
        return 'baidu';
    }
    if (strpos($u, 'xunlei') !== false) {
        return 'xunlei';
    }
    return 'quark';
}

/* ---------------- CSRF ---------------- */

/**
 * CSRF Token
 *
 * 采用「session + 双提交 cookie」双保险：
 *  - 正常情况下比对 session 里的 token；
 *  - 若 session 丢失（GC 清理、多台 PHP 节点不共享 session、session 目录不可写），
 *    退化为比对同名的 cookie —— 攻击者跨站读不到这个 cookie，防护效果不受影响。
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        // 会话是新的：若浏览器已带来 HL_CSRF，就沿用它，保证表单 token 与 cookie 一致
        $incoming = $_COOKIE['HL_CSRF'] ?? '';
        $_SESSION['csrf'] = (is_string($incoming) && preg_match('/^[a-f0-9]{32}$/', $incoming))
            ? $incoming
            : bin2hex(random_bytes(16));
    }
    $token = (string) $_SESSION['csrf'];

    if (($_COOKIE['HL_CSRF'] ?? '') !== $token) {
        if (!headers_sent()) {
            setcookie('HL_CSRF', $token, [
                'expires'  => time() + 7200,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            ]);
        }
        $_COOKIE['HL_CSRF'] = $token;
    }

    return $token;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(): bool
{
    $token = $_POST['_token'] ?? '';
    if (!is_string($token) || $token === '') {
        csrf_debug('missing');
        return false;
    }

    if (!empty($_SESSION['csrf']) && hash_equals((string) $_SESSION['csrf'], $token)) {
        return true;
    }

    // 兜底：session 丢失时用双提交 cookie 校验
    $cookie = $_COOKIE['HL_CSRF'] ?? '';
    if (is_string($cookie) && $cookie !== '' && hash_equals($cookie, $token)) {
        return true;
    }

    csrf_debug('mismatch');
    return false;
}

/** 记录 CSRF 失败原因，便于排查（不影响业务） */
function csrf_debug(string $reason): void
{
    try {
        error_log(sprintf(
            '[HL][csrf] %s uri=%s has_session=%d has_cookie=%d token_len=%d sid=%s',
            $reason,
            (string) ($_SERVER['REQUEST_URI'] ?? ''),
            empty($_SESSION['csrf']) ? 0 : 1,
            empty($_COOKIE['HL_CSRF']) ? 0 : 1,
            strlen((string) ($_POST['_token'] ?? '')),
            substr(session_id(), 0, 8)
        ));
    } catch (Throwable $e) {
        // 忽略
    }
}

/**
 * 站点内链接：设置为空时回落到默认路径，相对路径自动补子目录前缀
 */
function site_url(string $key, string $fallback): string
{
    $v = trim((string) setting($key, ''));
    if ($v === '') {
        return base_path() . $fallback;
    }
    if (preg_match('#^https?://#i', $v)) {
        return $v;
    }
    return base_path() . '/' . ltrim($v, '/');
}

/* ---------------- 闪存消息 ---------------- */

function flash(string $msg = null, string $type = 'ok')
{
    if ($msg !== null) {
        $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
        return null;
    }
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

/* ---------------- 分享文本解析 ---------------- */

/** 随机令牌（API Token 等） */
function random_token(int $len = 32): string
{
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $max   = strlen($chars) - 1;
    $out   = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, $max)];
    }
    return $out;
}

/**
 * 解析用户粘贴的网盘分享内容，自动提取链接 / 网盘类型 / 提取码 / 资源名称
 *
 * @return array{url:string,netdisk:string,pwd:string,title:string,ok:bool}
 */
function parse_share_text(string $text): array
{
    $out = ['url' => '', 'netdisk' => 'quark', 'pwd' => '', 'title' => '', 'ok' => false];
    $text = trim($text);
    if ($text === '') {
        return $out;
    }

    // 1) 抓出文本里所有链接
    preg_match_all('#https?://[^\s<>"\'\x{3000}-\x{303F}\x{FF00}-\x{FFEF}]+#iu', $text, $m);
    $urls = $m[0] ?? [];

    // 2) 优先取网盘域名
    $hosts = [
        'quark'  => '#^https?://(?:[\w.-]*\.)?(?:pan\.)?quark\.cn#i',
        'baidu'  => '#^https?://(?:[\w.-]*\.)?(?:pan|yun|eyun)\.baidu\.com#i',
        'xunlei' => '#^https?://(?:[\w.-]*\.)?pan\.xunlei\.com#i',
    ];
    foreach ($urls as $u) {
        foreach ($hosts as $key => $re) {
            if (preg_match($re, $u)) {
                $out['url']     = $u;
                $out['netdisk'] = $key;
                break 2;
            }
        }
    }
    if ($out['url'] === '' && $urls) {
        $out['url']     = $urls[0];
        $out['netdisk'] = detect_netdisk($urls[0]);
    }

    // 3) 提取码
    if (preg_match('/(?:提取码|提取密码|访问码|密码)\s*[:：]?\s*([0-9A-Za-z]{4})(?![0-9A-Za-z])/u', $text, $pm)) {
        $out['pwd'] = $pm[1];
    } elseif ($out['url'] !== '' && preg_match('/[?&]pwd=([0-9A-Za-z]{4})/i', $out['url'], $pm)) {
        $out['pwd'] = $pm[1];
    }

    // 4) 链接里没带 pwd 时补上（百度 / 夸克通用）
    if ($out['pwd'] !== '' && $out['url'] !== '' && !preg_match('/[?&]pwd=/i', $out['url'])
        && in_array($out['netdisk'], ['baidu', 'quark'], true)) {
        $out['url'] .= (strpos($out['url'], '?') === false ? '?' : '&') . 'pwd=' . $out['pwd'];
    }

    // 5) 资源名称
    $t = $text;
    if ($out['url'] !== '') {
        $t = str_replace($out['url'], ' ', $t);
    }
    $t = preg_replace('#https?://\S+#i', ' ', $t);
    // 先整句干掉「复制这段内容…打开「百度网盘APP 即可获取」」这类尾巴，避免里面的「」被误当标题
    $t = preg_replace('/复制(?:这段)?(?:内容|信息|链接)[^\n]*/u', ' ', $t);
    $t = preg_replace('/(?:提取码|提取密码|访问码|密码)\s*[:：]?\s*[0-9A-Za-z]{4}/u', ' ', $t);
    $t = preg_replace('/(?:打开|点击|下载)(?:手机)?(?:百度网盘|夸克网盘|夸克|迅雷云盘|迅雷|APP|App)[^\n]*/u', ' ', $t);

    $title = '';

    // 5.1 优先取「分享的文件：xxx」「资源名称：xxx」这种明确标注
    if (preg_match('/(?:通过百度网盘分享的文件|分享的文件|文件名称|资源名称|资源|名称|标题)\s*[:：]\s*([^\n\r]{1,120})/u', $t, $m)) {
        $title = trim($m[1]);
    }

    // 5.2 其次取「」/『』/【】里的内容（夸克分享文案的典型格式）
    if ($title === '' && preg_match('/[「『【]([^」』】]{2,60})[」』】]/u', $t, $m)) {
        $cand = trim($m[1]);
        if (!preg_match('/(?:网盘|APP|App|即可获取|打开|手机)/u', $cand)) {
            $title = $cand;
        }
    }

    // 5.3 兜底：逐行清洗
    if ($title === '') {
        foreach (preg_split('/[\r\n]+/u', $t) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $line = preg_replace('/^我?用?(?:百度网盘|夸克网盘|夸克|迅雷云盘|迅雷)(?:分享|分享了)?/u', '', $line);
            $line = preg_replace('/^(?:通过百度网盘分享的文件|分享的文件|链接|分享链接|分享|资源名称|资源|名称|标题)\s*[:：]?\s*/u', '', $line);
            $line = preg_replace('/\s*(?:的)?(?:分享)?链接\s*[:：]?\s*$/u', '', $line);
            $line = preg_replace('/\s*(?:提取码|密码|访问码)\s*[:：]?\s*$/u', '', $line);
            $line = trim(preg_replace('/\s+/u', ' ', $line), " \t\n\r\0\x0B-—–_|、,，。:：;；!！?？()（）[]【】「」『』\"'");

            if (mb_strlen($line) >= 2
                && !preg_match('/^(?:链接|分享|分享链接|复制|打开|点击|提取码|密码|访问码|资源|名称|文件)$/u', $line)) {
                $title = $line;
                break;
            }
        }
    }

    $title = trim(preg_replace('/\s+/u', ' ', $title));
    $out['title'] = $title !== '' ? mb_substr($title, 0, 120) : ('未命名资源 ' . date('m-d H:i'));
    $out['ok']    = $out['url'] !== '';
    return $out;
}


/* ---------------- 卡密 / 会员 ---------------- */

/** 生成卡密（16 位，去除易混字符） */
function gen_card_code(int $len = 16): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max   = strlen($chars) - 1;
    $out   = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $chars[random_int(0, $max)];
    }
    return $out;
}

/** 卡密展示格式：XXXX-XXXX-XXXX-XXXX */
function card_display(string $code): string
{
    return implode('-', str_split($code, 4));
}

/**
 * 当前登录的前台用户（不依赖 user/_auth.php，模板里也能用）
 */
function current_user_via_session(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    if (empty($_SESSION['uid'])) {
        return $cache = null;
    }
    $u = db_row('SELECT * FROM hl_users WHERE id = ?', [(int) $_SESSION['uid']]);
    if (!$u || (int) $u['status'] !== 1) {
        unset($_SESSION['uid']);
        return $cache = null;
    }
    return $cache = $u;
}

/** 用户是否无限额度 */
function user_quota_unlimited(array $user): bool
{
    return (int) ($user['quota_unlimited'] ?? 0) === 1;
}

/** 额度展示文案：无限额度时显示「无限」 */
function quota_label(array $user): string
{
    return user_quota_unlimited($user) ? '无限' : (string) (int) $user['quota'];
}

/** 用户会员是否有效 */
function user_vip_active(array $user): bool
{
    $t = (string) ($user['vip_expire_at'] ?? '');
    return $t !== '' && $t !== null && strtotime($t) > time();
}

/** 会员文案 */
function user_vip_label(array $user): string
{
    if (!user_vip_active($user)) {
        return '体验会员';
    }
    $days = (int) ceil((strtotime((string) $user['vip_expire_at']) - time()) / 86400);
    return 'VIP 会员（剩余 ' . max(0, $days) . ' 天，至 ' . date('Y-m-d', strtotime((string) $user['vip_expire_at'])) . '）';
}

/**
 * 兑换卡密
 *
 * @return array{ok:bool,msg:string,type?:string,value?:int}
 */
function redeem_card(int $userId, string $rawCode): array
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $rawCode));
    if (strlen($code) < 8) {
        return ['ok' => false, 'msg' => '卡密格式不正确'];
    }

    $card = db_row('SELECT * FROM hl_cards WHERE code = ? LIMIT 1', [$code]);
    if (!$card) {
        return ['ok' => false, 'msg' => '卡密不存在，请核对后重试'];
    }
    if ((int) $card['status'] === 1) {
        return ['ok' => false, 'msg' => '该卡密已被使用'];
    }

    $now = date('Y-m-d H:i:s');
    db_exec(
        'UPDATE hl_cards SET status = 1, used_by = ?, used_at = ? WHERE id = ? AND status = 0',
        [$userId, $now, (int) $card['id']]
    );

    // 复查，避免并发重复兑换
    $check = db_row('SELECT status, used_by FROM hl_cards WHERE id = ?', [(int) $card['id']]);
    if (!$check || (int) $check['status'] !== 1 || (int) $check['used_by'] !== $userId) {
        return ['ok' => false, 'msg' => '该卡密已被使用'];
    }

    if ((string) $card['type'] === 'vip') {
        $days = max(1, (int) $card['value']);
        $u    = db_row('SELECT vip_expire_at FROM hl_users WHERE id = ?', [$userId]);
        $base = ($u && !empty($u['vip_expire_at']) && strtotime((string) $u['vip_expire_at']) > time())
            ? strtotime((string) $u['vip_expire_at'])
            : time();
        $newExpire = date('Y-m-d H:i:s', strtotime('+' . $days . ' day', $base));
        db_exec('UPDATE hl_users SET vip_expire_at = ? WHERE id = ?', [$newExpire, $userId]);
        return ['ok' => true, 'msg' => '兑换成功，会员 +' . $days . ' 天，有效期至 ' . date('Y-m-d', strtotime($newExpire)), 'type' => 'vip', 'value' => $days];
    }

    $n = max(1, (int) $card['value']);
    db_exec('UPDATE hl_users SET quota = quota + ? WHERE id = ?', [$n, $userId]);
    return ['ok' => true, 'msg' => '兑换成功，额度 +' . $n . ' 条', 'type' => 'quota', 'value' => $n];
}

/* ---------------- 前台用户 ---------------- */

/** 默认赠送额度 */
function default_quota(): int
{
    return max(0, (int) setting('default_quota', 5));
}

/** 用户已创建的短链数 */
function user_link_count(int $userId): int
{
    return (int) db_value('SELECT COUNT(*) FROM hl_resources WHERE user_id = ?', [$userId], 0);
}

/**
 * 同步前台用户与后台管理员账号（只有 is_admin 的用户才有对应的 hl_admins 记录）
 *
 * 后台管理员账号的 username 就是用户邮箱。修改用户邮箱 / 密码时调用，
 * 避免两边不一致（改完邮箱后后台还能用旧邮箱登录、重置密码后后台登不上）。
 */
function user_sync_admin_account(string $oldEmail, string $newEmail = '', string $passwordHash = ''): void
{
    $oldEmail = trim($oldEmail);
    if ($oldEmail === '') {
        return;
    }
    $row = db_row('SELECT id FROM hl_admins WHERE username = ? LIMIT 1', [$oldEmail]);
    if (!$row) {
        return;
    }
    $id       = (int) $row['id'];
    $newEmail = trim($newEmail);
    if ($newEmail !== '' && $newEmail !== $oldEmail) {
        // 目标邮箱已被其它管理员账号占用时不改，避免唯一索引冲突
        if (!db_row('SELECT id FROM hl_admins WHERE username = ? AND id <> ? LIMIT 1', [$newEmail, $id])) {
            db_exec('UPDATE hl_admins SET username = ? WHERE id = ?', [$newEmail, $id]);
        }
    }
    if ($passwordHash !== '') {
        db_exec('UPDATE hl_admins SET password_hash = ? WHERE id = ?', [$passwordHash, $id]);
    }
}

/** 密码哈希信息（后台展示用；明文密码不存库，无法还原） */
function password_hash_info(string $hash): array
{
    $info  = password_get_info($hash);
    $algo  = (string) ($info['algoName'] ?? '');
    $names = ['bcrypt' => 'bcrypt', 'argon2i' => 'Argon2i', 'argon2id' => 'Argon2id'];
    return [
        'set'    => $hash !== '',
        'algo'   => $names[$algo] ?? ($algo !== '' && $algo !== 'unknown' ? $algo : '未知'),
        'masked' => $hash === '' ? '' : (substr($hash, 0, 7) . '…' . substr($hash, -6)),
    ];
}

/** 是否移动端（手机 / 平板 / 微信内置浏览器） */
function is_mobile_ua(string $ua): bool
{
    if ($ua === '') {
        return false;
    }
    return (bool) preg_match('/Mobile|Android|iPhone|iPod|iPad|HarmonyOS|MicroMessenger|Windows Phone|BlackBerry|Opera Mini/i', $ua);
}

/** UA → 设备类型 */
function device_label(string $ua): string
{
    if ($ua === '') {
        return '未知';
    }
    if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua)) {
        return '平板';
    }
    if (preg_match('/Mobile|Android|iPhone|iPod|HarmonyOS|MicroMessenger/i', $ua)) {
        return '手机';
    }
    return '电脑';
}

/** 来源地址 → 域名 */
function referer_host(string $ref): string
{
    if (trim($ref) === '') {
        return '直接访问';
    }
    $host = parse_url($ref, PHP_URL_HOST);
    return $host ?: '直接访问';
}

