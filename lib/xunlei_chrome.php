<?php
/**
 * 迅雷分享：无头浏览器检测（可选）
 *
 * 迅雷的分享接口强制要求人机验证令牌，服务端直接请求拿不到任何数据（分享页源码里也没有）。
 * 但官方分享页在浏览器里打开时不需要人工操作，就会显示文件列表，或者「当前分享不存在」这类提示。
 * 后台「站点设置 → 失效检测 → 迅雷检测」填入浏览器路径（Chrome / Chromium / Microsoft Edge /
 * Brave 等 Chromium 内核都可以，或填 auto 自动探测）后，这里用无头浏览器打开分享页、读取渲染出来的内容：
 *   - 文件名   → 创建短链时自动填资源名称（netdisk_fetch.php 的 fetch_title_xunlei）
 *   - 分享状态 → 链接失效检测（link_check_xunlei）
 *
 * 边界：
 *  - 只打开 pan.xunlei.com/s/… 这一种地址，别的地址一律不交给浏览器（防止被当成跳板去访问内网）
 *  - 只有官方页面上的失效文案才判「已失效」；人工验证、网络异常、审核中都记为「无法确认」
 *  - 同一时刻只跑一个浏览器（文件锁），每条约 1~3 秒；需要服务器装有 Chromium 内核浏览器且允许 proc_open / exec
 */

/* ---------------- 设置 ---------------- */

/** 保存前整理路径：去掉首尾引号与空白，反斜杠统一成正斜杠（从文件属性里复制出来的路径常带着一对引号） */
function xl_chrome_clean_path(string $path): string
{
    $p = trim($path);
    if (strlen($p) > 1 && $p[0] === $p[strlen($p) - 1] && ($p[0] === '"' || $p[0] === "'")) {
        $p = substr($p, 1, -1);
    }
    return rtrim(str_replace('\\', '/', trim($p)), '/');
}

/** 后台填的原始值：'' = 关闭，'auto' = 自动探测，其它 = 可执行文件路径 */
function xl_chrome_setting(): string
{
    return xl_chrome_clean_path((string) setting('xunlei_chrome', ''));
}

/**
 * 常见 Chromium 内核浏览器的默认安装路径（不再限定 Google Chrome）
 *
 * 无头模式用的是标准参数 --headless=new --dump-dom，Chromium / Microsoft Edge / Brave 都通用。
 */
function xl_chrome_candidates(): array
{
    $out = [];
    if (DIRECTORY_SEPARATOR === '\\') {
        $roots = array_filter(array_unique([
            getenv('ProgramFiles') ?: '',
            getenv('ProgramFiles(x86)') ?: '',
            getenv('LOCALAPPDATA') ?: '',
        ]));
        foreach ($roots as $root) {
            $root  = rtrim(str_replace('\\', '/', $root), '/');
            $out[] = $root . '/Google/Chrome/Application/chrome.exe';
            $out[] = $root . '/Microsoft/Edge/Application/msedge.exe';
            $out[] = $root . '/BraveSoftware/Brave-Browser/Application/brave.exe';
        }
    } elseif (PHP_OS_FAMILY === 'Darwin') {
        $out = [
            '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
            '/Applications/Chromium.app/Contents/MacOS/Chromium',
            '/Applications/Microsoft Edge.app/Contents/MacOS/Microsoft Edge',
            '/Applications/Brave Browser.app/Contents/MacOS/Brave Browser',
        ];
    } else {
        foreach (['/usr/local/bin', '/usr/bin', '/bin', '/snap/bin'] as $dir) {
            foreach (['google-chrome-stable', 'google-chrome', 'chromium', 'chromium-browser', 'microsoft-edge-stable', 'microsoft-edge', 'brave-browser'] as $name) {
                $out[] = $dir . '/' . $name;
            }
        }
        $out[] = '/opt/google/chrome/chrome';
        $out[] = '/usr/lib/chromium/chromium';
        $out[] = '/usr/lib/chromium-browser/chromium-browser';
    }
    return $out;
}

/** 自动探测：返回第一个真实存在的浏览器路径；找不到返回 '' */
function xl_chrome_auto_detect(): string
{
    foreach (xl_chrome_candidates() as $cand) {
        clearstatcache(true, $cand);
        if (@is_file($cand)) {
            return $cand;
        }
    }
    return '';
}

/** 浏览器可执行文件路径（设置填 auto 时自动探测；关闭或找不到时返回 ''） */
function xl_chrome_path(): string
{
    $s = xl_chrome_setting();
    if (strcasecmp($s, 'auto') === 0) {
        return xl_chrome_auto_detect();
    }
    return $s;
}

/** 是否启用：有可用的浏览器路径才算开 */
function xl_chrome_enabled(): bool
{
    return xl_chrome_path() !== '';
}

/**
 * 附加启动参数：后台用空格分隔填写，写法不合规或与本功能冲突的会被丢掉
 *
 * 允许的写法：--no-sandbox、--disable-dev-shm-usage、--proxy-server=http://127.0.0.1:7890
 */
function xl_chrome_args(): array
{
    $raw  = preg_split('/\s+/', trim((string) setting('xunlei_chrome_args', ''))) ?: [];
    $skip = ['--user-data-dir', '--dump-dom', '--headless', '--virtual-time-budget', '--timeout'];
    $out  = [];
    foreach ($raw as $a) {
        if (!preg_match('/^(--[A-Za-z0-9][A-Za-z0-9_.\-]*)(=[\w\-.:\/,@%\[\]+]*)?$/', $a)) {
            continue;
        }
        if (in_array(strtolower((string) strtok($a, '=')), $skip, true)) {
            continue;
        }
        $out[] = $a;
    }
    return $out;
}

/* ---------------- 环境检查 ---------------- */

/** 函数是否可用：PHP 8 里被 disable_functions 禁用的函数 function_exists 就返回 false，7.4 还会返回 true */
function xl_fn_usable(string $fn): bool
{
    if (!function_exists($fn)) {
        return false;
    }
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    return !in_array($fn, $disabled, true);
}

/** 启动浏览器要用的函数里，哪些被 disable_functions 禁用了（没有则返回空数组） */
function xl_disabled_fns(): array
{
    $out = [];
    foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close', 'exec', 'escapeshellarg'] as $fn) {
        if (!xl_fn_usable($fn)) {
            $out[] = $fn;
        }
    }
    return $out;
}

/** 打开 / 查看状态 / 结束 / 回收，四个都要能用。宝塔这类面板的 PHP 默认把它们全列进了「禁用函数」 */
function xl_proc_usable(): bool
{
    foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close'] as $fn) {
        if (!xl_fn_usable($fn)) {
            return false;
        }
    }
    return true;
}

/** 没有 proc_open 时的退路：exec 配 escapeshellarg */
function xl_exec_usable(): bool
{
    return xl_fn_usable('exec') && xl_fn_usable('escapeshellarg');
}

/** 函数被禁用时的解决办法 */
function xl_disabled_hint(): string
{
    return '。宝塔面板：软件商店 → PHP-x.x → 设置 → 禁用函数，把它们删掉（保存后自动生效）；其它环境改 php.ini 的 disable_functions';
}

/** 地址是否是迅雷分享页。只有这种地址才会交给浏览器打开 */
function xl_chrome_url_ok(string $url): bool
{
    return (bool) preg_match('#^https?://pan\.xunlei\.com/s/[A-Za-z0-9_\-]{1,64}(?:\?pwd=[A-Za-z0-9]{1,10})?$#', trim($url));
}

/** 浏览器配置目录与锁文件所在的位置（不可写时返回空）。目录里放着浏览器 cookie，Apache 下顺手放一个禁止访问的规则 */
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

/**
 * 找到 Chrome 可执行文件的完整路径
 *
 * 填的是不带目录的名字（如 chromium）时到 PATH 里找。找不到返回空，由调用方报错。
 * 宝塔默认给每个站点开了 open_basedir，PHP 查不到系统目录里的文件（is_file 一律 false）——
 * 这种情况下不能据此说「文件不存在」，原样交给后面真去启动一次，以启动结果为准。
 */
function xl_chrome_find(string $path): string
{
    $path      = xl_chrome_clean_path($path);
    $restricted = (string) ini_get('open_basedir') !== '';
    if ($path === '') {
        return '';
    }
    $names = [$path];
    if (DIRECTORY_SEPARATOR === '\\' && !preg_match('/\.[A-Za-z0-9]{2,4}$/', $path)) {
        $names[] = $path . '.exe';
    }
    if (strpos($path, '/') !== false) {
        foreach ($names as $n) {
            clearstatcache(true, $n);
            if (@is_file($n)) {
                return $n;
            }
        }
        return $restricted ? $path : '';
    }
    foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
        $dir = rtrim(trim($dir), '/');
        foreach ($names as $n) {
            if ($dir !== '' && @is_file($dir . '/' . $n)) {
                return $dir . '/' . $n;
            }
        }
    }
    // PATH 里也没找到：有 open_basedir 时查不了，交给系统自己解析
    return $restricted ? $path : '';
}

/** PHP 能不能直接检查系统目录里的文件（宝塔的「防跨站攻击」就是 open_basedir） */
function xl_open_basedir_on(): bool
{
    return (string) ini_get('open_basedir') !== '';
}

/** 文件是否真的存在（在 open_basedir 允许的范围内查得到才算） */
function xl_file_exists(string $path): bool
{
    clearstatcache(true, $path);
    return @is_file($path);
}

/* ---------------- 启动浏览器 ---------------- */

/** 固定的启动参数：无界面、不带扩展、用独立配置目录、等页面脚本把数据取回来再输出 HTML */
function xl_chrome_base_args(string $profile, int $timeout): array
{
    return [
        '--headless=new',
        '--disable-gpu',
        '--no-first-run',
        '--no-default-browser-check',
        '--disable-extensions',
        '--disable-sync',
        '--user-data-dir=' . $profile,
        '--window-size=1280,900',
        // 小内存 VPS / 容器里 /dev/shm 常常只有 64MB，Chrome 会因此崩溃；改用普通临时目录
        '--disable-dev-shm-usage',
        // 分享数据是页面脚本异步去取的：给 10 秒「虚拟时间」让它跑完，数据一回来就能输出，不用真的等 10 秒
        '--virtual-time-budget=10000',
        // 页面上个别请求卡住时（偶发）要等满这个真实时间才输出；取得比 PHP 侧的超时略短，卡住时也能在 PHP 动手前拿到页面
        '--timeout=' . (max(8, $timeout - 3) * 1000),
    ];
}

/**
 * 启动浏览器并等它结束；超过时限就结束进程
 *
 * 输出不走管道而是写进 $work 目录下的临时文件：Windows 上 PHP 读管道拿不到数据时会一直阻塞到进程退出，
 * 「到时限就结束」根本轮不到执行；只轮询进程状态在两个平台上都可靠。
 *
/**
 * @param string $home 浏览器配置目录，用作子进程的 HOME（php-fpm 默认会清空环境变量，没有 HOME 时 Chrome 可能起不来）
 * @return array{html:string,err:string,code:int,killed:bool}  err 只在失败时有内容
 */
function xl_chrome_run_proc(array $cmd, int $timeout, string $work, string $home = ''): array
{
    $out  = $work . '/out.html';   // 同一时刻只跑一个浏览器，固定文件名就够，每次覆盖
    $errF = $work . '/out.err';
    @unlink($out);
    @unlink($errF);
    $env = getenv();
    if (!is_array($env)) {
        $env = [];
    }
    if ($home !== '' && trim((string) ($env['HOME'] ?? '')) === '') {
        $env['HOME'] = $home;
    }
    $proc = @proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $errF, 'w']], $pipes, null, $env);
    if (!is_resource($proc)) {
        return ['html' => '', 'err' => '无法启动浏览器，请检查路径和执行权限', 'code' => -1, 'killed' => false];
    }
    fclose($pipes[0]);

    $code   = -1;
    $killed = false;
    $t0     = microtime(true);
    while (true) {
        $st = proc_get_status($proc);
        if (!$st['running']) {
            $code = (int) $st['exitcode'];
            break;
        }
        if (microtime(true) - $t0 > $timeout) {
            @proc_terminate($proc, 9);
            $killed = true;
            break;
        }
        usleep(50000);
    }
    proc_close($proc);

    $html = $killed ? '' : (string) @file_get_contents($out, false, null, 0, 8388608);
    // Linux 上 Chrome 正常运行时也会往 stderr 打一堆警告（字体、dbus、GPU），不能拿它当失败；只看退出码和有没有输出
    $why  = $killed ? '' : mb_substr(trim((string) preg_replace('/\s+/', ' ', strip_tags((string) @file_get_contents($errF, false, null, 0, 65536)))), 0, 200);
    @unlink($out);
    @unlink($errF);

    if ($killed) {
        return ['html' => '', 'err' => '打开页面超时（' . $timeout . ' 秒）', 'code' => -1, 'killed' => true];
    }
    if ($code !== 0 && trim($html) === '') {
        return ['html' => '', 'err' => '浏览器异常退出（退出码 ' . $code . '）' . ($why !== '' ? '：' . $why : ''), 'code' => $code, 'killed' => false];
    }
    return ['html' => $html, 'err' => '', 'code' => $code, 'killed' => false];
}

/** 没有 proc_open 时退回 exec：拿不到实时输出，也停不掉卡住的浏览器，只能靠浏览器自己的超时 */
function xl_chrome_run_exec(array $cmd): array
{
    $out  = [];
    $code = -1;
    if (xl_fn_usable('set_time_limit')) {
        @set_time_limit(0);
    }
    @exec(implode(' ', array_map('escapeshellarg', $cmd)) . ' 2>&1', $out, $code);
    $text = implode("\n", $out);
    // 出错时输出里不会有 HTML，只有一段报错
    if ($code !== 0 && stripos($text, '<html') === false) {
        $msg = mb_substr(trim((string) preg_replace('/\s+/', ' ', strip_tags($text))), 0, 200);
        return ['html' => '', 'err' => $msg !== '' ? $msg : ('浏览器异常退出（退出码 ' . $code . '）'), 'code' => $code, 'killed' => false];
    }
    return ['html' => $text, 'err' => '', 'code' => $code, 'killed' => false];
}

/**
 * 用无头浏览器（Chrome / Chromium / Edge 等 Chromium 内核）打开一个迅雷分享页，返回渲染完成后的 HTML
 *
 * @return array{ok:bool,html:string,err:string,ms:int}
 */
function xl_chrome_render(string $url, int $timeout = 30): array
{
    $timeout = max(5, min(90, (int) $timeout));
    $t       = microtime(true);
    $end     = function (bool $ok, string $html, string $err) use ($t): array {
        return ['ok' => $ok, 'html' => $html, 'err' => $err, 'ms' => (int) round((microtime(true) - $t) * 1000)];
    };
    $path = xl_chrome_path();

    if ($path === '') {
        return $end(false, '', strcasecmp(xl_chrome_setting(), 'auto') === 0
            ? '自动探测没找到可用的 Chrome / Chromium / Edge，请手动填写浏览器路径'
            : '未配置无头浏览器路径（Chrome / Chromium / Edge 均可）');
    }
    // 只放行分享页；首页是唯一例外，仅供后台自检验证「浏览器能不能启动、连不连得上迅雷」
    if (!xl_chrome_url_ok($url) && trim($url) !== 'https://pan.xunlei.com/') {
        return $end(false, '', '只支持 pan.xunlei.com/s/… 形式的分享链接');
    }
    $dir = xl_chrome_data_dir();
    if ($dir === '') {
        return $end(false, '', HL_ROOT . '/data 目录不可写');
    }
    // proc_open 这一套要齐；缺了就退回 exec；两个都没有就只能是面板的「禁用函数」没放开
    $canProc = xl_proc_usable();
    if (!$canProc && !xl_exec_usable()) {
        return $end(false, '', 'PHP 禁用了 ' . implode('、', xl_disabled_fns()) . '，无法启动浏览器' . xl_disabled_hint());
    }
    $chrome = xl_chrome_find($path);
    if ($chrome === '') {
        return $end(false, '', '找不到浏览器：' . $path);
    }

    // 同一时刻只跑一个浏览器：拿不到锁就放弃，这条留到下一轮再检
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

    // 等浏览器的时间不计入 PHP 的执行时限（Windows 上计的是实际时间，更要有这一句）
    if (xl_fn_usable('set_time_limit')) {
        @set_time_limit($timeout + 15);
    }
    try {
        $cmd = array_merge([$chrome], xl_chrome_base_args($dir . '/profile', $timeout), xl_chrome_args(), ['--dump-dom', $url]);
        $r   = $canProc ? xl_chrome_run_proc($cmd, $timeout, $dir, $dir . '/profile') : xl_chrome_run_exec($cmd);
    } finally {
        @flock($lock, LOCK_UN);
        fclose($lock);
    }

    if ($r['err'] !== '') {
        return $end(false, '', $r['err']);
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

/* ---------------- 读取结果 ---------------- */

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
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '迅雷分享需人机验证，未配置无头浏览器（Chrome / Chromium / Edge），暂不支持自动检测'];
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
    $path    = xl_chrome_path();
    $found   = $path === '' ? '' : xl_chrome_find($path);
    if ($path !== '') {
        $add('浏览器路径', 'ok', $isAuto ? '自动探测：' . $path : $path);
    } elseif ($isAuto) {
        $add('浏览器路径', 'bad', '自动探测：没找到 Chrome / Chromium / Edge，请手动填写路径（如 /usr/bin/chromium）'
            . (xl_open_basedir_on() ? '；站点开了 open_basedir，自动探测可能查不到系统目录' : ''));
    } else {
        $add('浏览器路径', 'bad', '还没有填写');
    }
    if ($path === '' || $found === '') {
        $add('可执行文件', 'bad', $path !== '' ? '文件不存在：' . $path : '—');
    } elseif (xl_file_exists($found)) {
        $add('可执行文件', 'ok', $found);
    } else {
        $add('可执行文件', 'ok', $found . '（站点开了 open_basedir，PHP 查不到系统目录里的文件；有没有这个文件，以下面「打开页面」的结果为准）');
    }

    $canProc  = xl_proc_usable();
    $canExec  = $canProc || xl_exec_usable();
    $disabled = xl_disabled_fns();
    if ($canProc) {
        $add('启动进程', 'ok', 'proc_open 可用');
    } elseif ($canExec) {
        $miss = array_filter($disabled, function ($f) {
            return strpos($f, 'proc_') === 0;
        });
        $add('启动进程', 'warn', '只有 exec 可用（' . implode('、', $miss) . ' 被禁用）：卡住的浏览器停不掉，只能靠它自己的超时' . xl_disabled_hint());
    } else {
        $add('启动进程', 'bad', '被禁用：' . implode('、', $disabled) . xl_disabled_hint());
    }

    $dir = xl_chrome_data_dir();
    $add('数据目录', $dir !== '' ? 'ok' : 'bad', HL_ROOT . '/data/xunlei-chrome' . ($dir !== '' ? '（可写）' : '（无法创建或不可写）'));

    $args = xl_chrome_args();
    $raw  = trim((string) setting('xunlei_chrome_args', ''));
    if ($raw !== '' && count(preg_split('/\s+/', $raw)) > count($args)) {
        $add('附加参数', 'warn', '有 ' . (count(preg_split('/\s+/', $raw)) - count($args)) . ' 个写法不合规或与本功能冲突，已忽略；生效的：' . ($args ? implode(' ', $args) : '无'));
    }
    // 沙箱要求进程不是 root；有些镜像的 php-fpm 恰好以 root 运行
    if (function_exists('posix_getuid') && @posix_getuid() === 0 && !in_array('--no-sandbox', $args, true)) {
        $add('运行身份', 'warn', 'PHP 以 root 运行时 Chrome 会拒绝启动：请在附加参数里加 --no-sandbox');
    }

    if ($path === '' || $found === '' || !$canExec || $dir === '') {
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
        // root 身份、容器 / OpenVZ 这类环境里 Chrome 的沙箱起不来，是最常见的一种失败
        if (preg_match('/sandbox|running as root|namespace/i', $r['err']) && !in_array('--no-sandbox', xl_chrome_args(), true)) {
            $add('解决办法', 'info', '在「附加启动参数」里填 --no-sandbox 后保存，再自检一次');
        }
        return $rows;
    }
    if (stripos($r['html'], '迅雷') === false && stripos($r['html'], 'xunlei') === false) {
        $add('打开页面', 'bad', '浏览器返回的不是迅雷的页面，请确认路径填的是 Chrome / Chromium / Edge');
        return $rows;
    }
    $add('打开页面', 'ok', '已加载 ' . round(strlen($r['html']) / 1024) . ' KB，用时 ' . round($r['ms'] / 1000, 1) . ' 秒');

    if ($url === '') {
        $add('分享解析', 'info', '未填测试链接，这里只验证了浏览器能启动并连上迅雷。在下面填一条自己的迅雷分享，可以顺便验证取文件名和失效判断');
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
