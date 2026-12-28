<?php
/**
 * 迅雷分享：无头浏览器检测（CDP 模式，不调用任何进程函数）
 *
 * 迅雷的分享接口强制要求人机验证令牌，服务端直接请求拿不到任何数据（分享页源码里也没有）。
 * 但官方分享页在浏览器里打开时不需要人工操作，就会显示文件列表，或者「当前分享不存在」这类提示。
 *
 * 本文件通过 Chrome DevTools Protocol 连接一个「已经在运行」的无头浏览器：
 *   - 服务器上用守护进程常驻启动一次浏览器（见下方启动命令），PHP 只发 HTTP / WebSocket 请求
 *   - 全程不调用 exec / proc_open / shell_exec 等函数，被 disable_functions 禁掉也能正常工作
 *
 * 启动命令示例（在服务器上以守护进程方式跑一次即可，宝塔可用「进程守护」或 systemd）：
 *   chromium --headless=new --remote-debugging-port=9222 --remote-allow-origins=* \
 *            --no-sandbox --disable-gpu --disable-dev-shm-usage \
 *            --user-data-dir=/tmp/hl-chrome about:blank
 *
 * 后台「站点设置 → 失效检测 → 迅雷检测」填调试地址（如 http://127.0.0.1:9222 或 9222，填 auto 自动探测）。
 * 读到的内容用于：
 *   - 文件名   → 创建短链时自动填资源名称（netdisk_fetch.php 的 fetch_title_xunlei）
 *   - 分享状态 → 链接失效检测（link_check_xunlei）
 *
 * 边界：
 *  - 只打开 pan.xunlei.com/s/… 这一种地址，别的地址一律不交给浏览器（防止被当成跳板去访问内网）
 *  - 只有官方页面上的失效文案才判「已失效」；人工验证、网络异常、审核中都记为「无法确认」
 *  - 同一时刻只跑一个渲染（文件锁），每条约 1~3 秒
 */

/* ---------------- 设置 ---------------- */

/** 保存前整理：去掉首尾引号与空白，反斜杠统一成正斜杠 */
function xl_chrome_clean_path(string $path): string
{
    $p = trim($path);
    if (strlen($p) > 1 && $p[0] === $p[strlen($p) - 1] && ($p[0] === '"' || $p[0] === "'")) {
        $p = substr($p, 1, -1);
    }
    return rtrim(str_replace('\\', '/', trim($p)), '/');
}

/** 后台填的原始值：'' = 关闭，'auto' = 自动探测，其它 = CDP 调试地址（或纯端口号） */
function xl_chrome_setting(): string
{
    return xl_chrome_clean_path((string) setting('xunlei_chrome', ''));
}

/** 自动探测时依次尝试的调试端口 */
function xl_chrome_ports(): array
{
    return [9222, 9223, 9224];
}

/**
 * 解析出 CDP 调试地址（如 http://127.0.0.1:9222）；未配置或探测不到返回 ''
 *
 * 支持写法：
 *   auto               → 依次探测本机 9222 / 9223 / 9224
 *   9222               → http://127.0.0.1:9222
 *   127.0.0.1:9222     → http://127.0.0.1:9222
 *   http://host:9222   → 原样使用
 */
function xl_cdp_base(): string
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $s = xl_chrome_setting();
    if ($s === '') {
        return $cache = '';
    }
    if (strcasecmp($s, 'auto') === 0) {
        foreach (xl_chrome_ports() as $port) {
            $base = 'http://127.0.0.1:' . $port;
            if (cdp_version($base, 1) !== null) {
                return $cache = $base;
            }
        }
        return $cache = '';
    }
    if (ctype_digit($s)) {
        $base = 'http://127.0.0.1:' . $s;
    } elseif (!preg_match('#^https?://#i', $s)) {
        $base = 'http://' . $s;
    } else {
        $base = $s;
    }
    return $cache = rtrim($base, '/');
}

/** 兼容旧函数名：返回调试地址（供设置页显示） */
function xl_chrome_path(): string
{
    return xl_cdp_base();
}

/** 是否启用：调试地址存在且端口可连 */
function xl_chrome_enabled(): bool
{
    $base = xl_cdp_base();
    return $base !== '' && cdp_version($base, 2) !== null;
}

/** 是否填的是旧版「浏览器可执行文件路径」写法（升级后需要改填调试地址） */
function xl_chrome_is_legacy_path(): bool
{
    $s = xl_chrome_setting();
    if ($s === '' || strcasecmp($s, 'auto') === 0 || ctype_digit($s) || preg_match('#^https?://#i', $s)) {
        return false;
    }
    // 带 :端口 视为地址，否则视为路径
    return !preg_match('#^[^/]+:\d+$#', $s);
}

/** 附加启动参数（保留字段，仅用于提示与自检；本程序不再自己启动浏览器） */
function xl_chrome_args(): array
{
    $raw  = preg_split('/\s+/', trim((string) setting('xunlei_chrome_args', ''))) ?: [];
    $out  = [];
    foreach ($raw as $a) {
        if (preg_match('/^(--[A-Za-z0-9][A-Za-z0-9_.\-]*)(=[\w\-.:\/,@%\[\]+]*)?$/', $a)) {
            $out[] = $a;
        }
    }
    return $out;
}

/** 推荐的启动命令（给用户复制到服务器上执行） */
function xl_cdp_start_command(): string
{
    $bin  = DIRECTORY_SEPARATOR === '\\' ? 'chrome.exe' : 'chromium';
    $args = array_merge(
        [
            '--headless=new',
            '--remote-debugging-port=9222',
            '--remote-allow-origins=*',
            '--disable-gpu',
            '--disable-dev-shm-usage',
            '--no-sandbox',
            '--user-data-dir=' . (DIRECTORY_SEPARATOR === '\\' ? '%TEMP%\\hl-chrome' : '/tmp/hl-chrome'),
        ],
        xl_chrome_args()
    );
    return $bin . ' ' . implode(' ', array_unique($args)) . ' about:blank';
}

/** 地址是否是迅雷分享页。只有这种地址才会交给浏览器打开 */
function xl_chrome_url_ok(string $url): bool
{
    return (bool) preg_match('#^https?://pan\.xunlei\.com/s/[A-Za-z0-9_\-]{1,64}(?:\?pwd=[A-Za-z0-9]{1,10})?$#', trim($url));
}

/** 锁文件所在目录（不可写时返回空） */
function xl_chrome_data_dir(): string
{
    $dir = HL_ROOT . '/data/xunlei-chrome';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    return is_dir($dir) && is_writable($dir) ? $dir : '';
}

/** PHP 能不能直接检查系统目录里的文件（宝塔的「防跨站攻击」就是 open_basedir） */
function xl_open_basedir_on(): bool
{
    return (string) ini_get('open_basedir') !== '';
}

/* ---------------- 渲染 ---------------- */

/**
 * 用常驻无头浏览器打开一个迅雷分享页，返回渲染完成后的 HTML
 *
 * @return array{ok:bool,html:string,err:string,ms:int}
 */
function xl_chrome_render(string $url, int $timeout = 30): array
{
    $timeout = max(5, min(90, $timeout));
    $t       = microtime(true);
    $end     = function (bool $ok, string $html, string $err) use ($t): array {
        return ['ok' => $ok, 'html' => $html, 'err' => $err, 'ms' => (int) round((microtime(true) - $t) * 1000)];
    };

    $base = xl_cdp_base();
    if ($base === '') {
        return $end(false, '', strcasecmp(xl_chrome_setting(), 'auto') === 0
            ? '自动探测没找到可用的浏览器调试端口，请手动填写调试地址（如 http://127.0.0.1:9222）'
            : '未配置无头浏览器调试地址');
    }
    // 只放行分享页；首页是唯一例外，仅供后台自检验证「浏览器能不能连上迅雷」
    if (!xl_chrome_url_ok($url) && trim($url) !== 'https://pan.xunlei.com/') {
        return $end(false, '', '只支持 pan.xunlei.com/s/… 形式的分享链接');
    }
    if (cdp_version($base, 2) === null) {
        return $end(false, '', '连不上浏览器调试端口 ' . $base . '，请确认常驻浏览器已启动（见后台「迅雷检测」里的启动命令）');
    }

    $dir = xl_chrome_data_dir();
    if ($dir === '') {
        return $end(false, '', HL_ROOT . '/data 目录不可写');
    }

    // 同一时刻只跑一个渲染：拿不到锁就放弃，这条留到下一轮再检
    $lock = @fopen($dir . '/lock', 'c');
    if (!$lock) {
        return $end(false, '', '无法写入 ' . $dir);
    }
    $got = false;
    for ($i = 0; $i < 10 && !($got = flock($lock, LOCK_EX | LOCK_NB)); $i++) {
        usleep(300000);
    }
    if (!$got) {
        fclose($lock);
        return $end(false, '', '浏览器正忙，稍后再试');
    }

    if (function_exists('set_time_limit') && (string) ini_get('disable_functions') !== '' && !in_array('set_time_limit', array_map('trim', explode(',', (string) ini_get('disable_functions'))), true)) {
        @set_time_limit($timeout + 15);
    }
    try {
        $r = cdp_render($base, $url, $timeout);
    } finally {
        @flock($lock, LOCK_UN);
        fclose($lock);
    }

    if (!$r['ok']) {
        return $end(false, '', (string) $r['err']);
    }
    $html = (string) $r['html'];
    if (trim($html) === '') {
        return $end(false, '', '浏览器没有输出任何内容');
    }
    // 连不上网、代理不通时浏览器输出的是自己的错误页，里面有 ERR_XXX 这样的错误码
    if (preg_match('/\bERR_[A-Z_]{3,}\b/', link_visible_text($html), $m)) {
        return $end(false, '', '浏览器打不开迅雷页面（' . $m[0] . '），请检查服务器网络');
    }
    return $end(true, $html, '');
}

/**
 * 从渲染后的分享页里读出状态和文件名
 *
 * @return array{state:string,label:string,names:string[],msg:string}
 *   state：ok = 能看到文件列表；dead = 页面显示的是失效提示；unknown = 需要提取码、人工验证、网络异常等
 */
function xl_chrome_parse(string $html): array
{
    $text  = trim((string) preg_replace('/\s+/u', ' ', link_visible_text($html)));
    $names = [];
    // 文件列表的一行：<li data-file-id="…">…<a title="文件名">
    if (preg_match_all('/<li\b[^>]*\bdata-file-id="[^"]*"[^>]*>(.*?)<\/li>/s', $html, $rows)) {
        foreach ($rows[1] as $row) {
            if (preg_match('/<a\b[^>]*\btitle="([^"]*)"/', $row, $m)) {
                $name = trim((string) html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if ($name !== '' && !in_array($name, $names, true)) {
                    $names[] = $name;
                }
            }
        }
    }

    // 能看到文件就说明分享还在
    if ($names) {
        $msg = '';
        if (preg_match('/(\d+)天有效期/u', $text, $m)) {
            $msg = '还有 ' . $m[1] . ' 天过期';
        }
        return ['state' => 'ok', 'label' => '正常', 'names' => $names, 'msg' => $msg];
    }

    // 官方页面上的失效提示（取自迅雷网页端的 share_status 文案表）
    $dead = [
        '来晚了，该文件已超出分享次数' => '分享已超出分享次数',
        '来晚了，该文件已过期'         => '分享已过期',
        '抱歉，该分享已被作者删除'     => '分享已被删除',
        '当前分享不存在，请检查链接'   => '分享不存在',
    ];
    foreach ($dead as $s => $label) {
        if (strpos($text, $s) !== false) {
            return ['state' => 'dead', 'label' => $label, 'names' => [], 'msg' => $label];
        }
    }
    // 「该分享内容可能因为涉及侵权、色情、反动、低俗等信息，无法访问！」
    if (preg_match('/(?:涉及|因为)[^。！]{0,60}无法访问/u', $text)) {
        return ['state' => 'dead', 'label' => '分享因违规无法访问', 'names' => [], 'msg' => '分享因违规无法访问'];
    }

    // 下面这些都不能说明分享还在不在：不判失效
    $unknown = [
        '/安全验证|滑动验证|拖动滑块|请完成验证|人机验证/u' => '迅雷要求人工验证',
        '/该链接异常，不可查看/u'                          => '迅雷限制了对该分享的访问（风控）',
        '/正在审核中/u'                                   => '分享审核中，稍后再试',
        '/提取码错误/u'                                   => '提取码错误',
        '/提取码/u'                                       => '需要提取码',
        '/网络异常/u'                                     => '迅雷页面提示网络异常',
        '/正在加载/u'                                     => '页面没有加载完',
    ];
    foreach ($unknown as $re => $msg) {
        if (preg_match($re, $text)) {
            return ['state' => 'unknown', 'label' => '无法确认', 'names' => [], 'msg' => $msg];
        }
    }
    return ['state' => 'unknown', 'label' => '无法确认', 'names' => [], 'msg' => '页面没有显示分享内容'];
}

/**
 * 检测一条迅雷分享链接（与 link_check_url() 同一格式）
 *
 * @return array{state:int,msg:string}
 */
function link_check_xunlei(string $url, int $timeout): array
{
    if (!xl_chrome_enabled()) {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '迅雷分享需人机验证，未配置无头浏览器调试端口，暂不支持自动检测'];
    }
    $r = xl_chrome_render($url, 30);
    if (!$r['ok']) {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '迅雷：' . $r['err']];
    }
    $p = xl_chrome_parse($r['html']);
    if ($p['state'] === 'ok') {
        return ['state' => HL_LINK_OK, 'msg' => $p['msg'] !== '' ? '迅雷：' . $p['msg'] : ''];
    }
    return ['state' => $p['state'] === 'dead' ? HL_LINK_DEAD : HL_LINK_UNKNOWN, 'msg' => '迅雷：' . $p['msg']];
}
/**
 * 环境自检：逐项检查，供后台显示
 *
 * @param string $url 可选，填一条迅雷分享链接时顺便验证解析结果
 * @return array<int, array{0:string,1:string,2:string}> [项目, ok / bad / warn / info, 说明]
 */
function xl_chrome_selftest(string $url = ''): array
{
    $rows = [];
    $add  = function (string $label, string $level, string $detail) use (&$rows): void {
        $rows[] = [$label, $level, $detail];
    };

    $setting = xl_chrome_setting();
    $isAuto  = strcasecmp($setting, 'auto') === 0;

    if (xl_chrome_is_legacy_path()) {
        $add('配置方式', 'bad', '填的是浏览器路径（' . $setting . '）。新版不再由 PHP 启动浏览器，请改填调试地址，如 http://127.0.0.1:9222 或 auto');
        return $rows;
    }
    if ($setting === '') {
        $add('调试地址', 'bad', '还没有填写（留空即关闭迅雷检测）');
        return $rows;
    }

    $base = xl_cdp_base();
    if ($base === '') {
        $add('调试地址', 'bad', $isAuto
            ? '自动探测没找到可用端口（9222 / 9223 / 9224），请手动填写调试地址'
            : '无法解析调试地址：' . $setting);
        return $rows;
    }
    $add('调试地址', 'ok', $isAuto ? '自动探测：' . $base : $base);

    $ver = cdp_version($base, 3);
    if ($ver === null) {
        $add('连接浏览器', 'bad', '连不上 ' . $base . '。请在服务器上常驻启动无头浏览器：' . xl_cdp_start_command());
        return $rows;
    }
    $add('连接浏览器', 'ok', '已连接 ' . (string) ($ver['Browser'] ?? 'Chromium')
        . (isset($ver['Protocol-Version']) ? '（CDP ' . $ver['Protocol-Version'] . '）' : ''));

    $dir = xl_chrome_data_dir();
    $add('数据目录', $dir !== '' ? 'ok' : 'bad', HL_ROOT . '/data/xunlei-chrome' . ($dir !== '' ? '（可写）' : '（无法创建或不可写）'));
    if ($dir === '') {
        return $rows;
    }

    $url = trim($url);
    if ($url !== '' && !xl_chrome_url_ok($url)) {
        $add('测试链接', 'bad', '只支持 https://pan.xunlei.com/s/… 形式的分享链接');
        return $rows;
    }
    $r = xl_chrome_render($url !== '' ? $url : 'https://pan.xunlei.com/', 30);
    if (!$r['ok']) {
        $add('打开页面', 'bad', $r['err'] . '（' . round($r['ms'] / 1000, 1) . ' 秒）');
        return $rows;
    }
    if (stripos($r['html'], '迅雷') === false && stripos($r['html'], 'xunlei') === false) {
        $add('打开页面', 'bad', '浏览器返回的不是迅雷的页面，请确认调试地址指向的是 Chromium 内核浏览器');
        return $rows;
    }
    $add('打开页面', 'ok', '已加载 ' . round(strlen($r['html']) / 1024) . ' KB，用时 ' . round($r['ms'] / 1000, 1) . ' 秒');

    if ($url === '') {
        $add('分享解析', 'info', '未填测试链接，这里只验证了浏览器能连上迅雷。在下面填一条自己的迅雷分享，可以顺便验证取文件名和失效判断');
        return $rows;
    }
    $p = xl_chrome_parse($r['html']);
    if ($p['state'] === 'ok') {
        $more = count($p['names']) > 1 ? '（共 ' . count($p['names']) . ' 个，名称取第一个）' : '';
        $add('分享解析', 'ok', '正常 · ' . $p['names'][0] . $more . ($p['msg'] !== '' ? ' · ' . $p['msg'] : ''));
    } elseif ($p['state'] === 'dead') {
        $add('分享解析', 'ok', '判定为已失效：' . $p['label']);
    } else {
        $add('分享解析', 'warn', '无法确认：' . $p['msg']);
    }
    return $rows;
}
