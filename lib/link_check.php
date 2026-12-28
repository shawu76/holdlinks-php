<?php
/**
 * 链接失效检测
 *
 * 定期访问每条短链的目标地址，判断分享是否还在。已失效的：
 *   - 前台打开短链 → 显示「资源已失效」提示页（templates/expired.php），电脑手机都不再跳网盘
 *   - 用户中心 / 后台列表 → 标记「已失效」；搜索页卡片加角标
 *
 * 判定原则：只有拿到「确定失效」的信号才标记，并且当场再请求一次复核；
 * 超时、风控、验证码、5xx 一律记为「无法确认」—— 误判会让能用的链接打不开，宁可漏判。
 *   - 夸克：token 接口返回 code 41006「分享不存在」（实测 HTTP 404）
 *   - 百度：分享页里的「你所访问的页面不存在了」「来晚了」等固定文案
 *   - 迅雷：接口要人机验证，直接请求判断不了；后台配置了无头浏览器（Chrome / Chromium / Edge）时由它打开官方页面来读（见 xunlei_chrome.php），
 *           没配置 → 恒为「无法确认」
 *   - 其它链接：按 HTTP 状态码，404 / 410 判失效；只探测公网地址，内网地址一律跳过（防 SSRF）
 *
 * 触发方式（两种并存，任选或都配）：
 *   - cron.php?key=密钥   给宝塔「计划任务 → 访问 URL」或系统 cron 调用，建议每 10 分钟一次
 *   - 访客触发            有人打开前台页面时顺带检测一小批，响应发出后再执行，不拖慢访客
 */

/** 检测状态 */
const HL_LINK_NONE    = 0;   // 未检测
const HL_LINK_OK      = 1;   // 正常
const HL_LINK_DEAD    = 2;   // 已失效
const HL_LINK_UNKNOWN = 3;   // 无法确认

/* ---------------- 设置 ---------------- */

/** 总开关 */
function link_check_enabled(): bool
{
    return (int) setting('link_check', 1) === 1;
}

/** 失效后是否拦截访问（关掉则只标记、落地页照常显示） */
function link_block_dead(): bool
{
    return (int) setting('link_block_dead', 1) === 1;
}

/** 每条链接的检测间隔（小时） */
function link_check_interval(): int
{
    $h = (int) setting('link_check_hours', 24);
    return $h < 1 ? 1 : min($h, 24 * 30);
}

/** 每批最多检测多少条 */
function link_check_batch(): int
{
    $n = (int) setting('link_check_batch', 20);
    return $n < 1 ? 1 : min($n, 200);
}

/** 记录本次触发时间；同时充当「正在跑」的占位，避免并发请求重复打网盘 */
function link_check_touch(): void
{
    try {
        set_setting('link_check_last', date('Y-m-d H:i:s'));
    } catch (Throwable $e) {
        // 记不上不影响检测
    }
}

/** 当前环境能否把检测放到响应之后执行（PHP-FPM 可以；Apache 模块方式不行） */
function link_check_can_background(): bool
{
    return function_exists('fastcgi_finish_request');
}

/**
 * 定时任务密钥（后台「站点设置 → 失效检测」里显示）
 *
 * @param bool $create 不存在时是否自动生成
 */
function cron_key(bool $create = false): string
{
    $key = trim((string) setting('cron_key', ''));
    if ($key === '' && $create) {
        $key = random_token(24);
        set_setting('cron_key', $key);
    }
    return $key;
}

/* ---------------- 状态 ---------------- */

function link_state_label(int $state): string
{
    $labels = [
        HL_LINK_NONE    => '未检测',
        HL_LINK_OK      => '正常',
        HL_LINK_DEAD    => '已失效',
        HL_LINK_UNKNOWN => '无法确认',
    ];
    return $labels[$state] ?? '未检测';
}

/** API 里的写法 */
function link_state_api(int $state): string
{
    $map = ['unchecked', 'ok', 'invalid', 'unknown'];
    return $map[$state] ?? 'unchecked';
}

/** 这条短链是否已失效（前台据此显示提示页） */
function link_is_dead(array $row): bool
{
    return (int) ($row['check_state'] ?? 0) === HL_LINK_DEAD;
}

/**
 * 列表里的检测状态标记
 *
 * @param bool $verbose 后台显示全部状态；用户中心只显示「已失效」，免得「无法确认」引起误会
 */
function link_state_badge(array $row, bool $verbose = false): string
{
    $state = (int) ($row['check_state'] ?? 0);
    $msg   = trim((string) ($row['check_msg'] ?? ''));
    $at    = (string) ($row['check_at'] ?? '');

    if ($state === HL_LINK_DEAD) {
        $style = 'background:#fff1f0;color:#d93026';
    } elseif ($verbose && $state === HL_LINK_UNKNOWN) {
        $style = 'background:#f2f3f5;color:#8a9099';
    } elseif ($verbose && $state === HL_LINK_OK) {
        $style = 'background:#f0fbf4;color:#0a8f4d';
    } else {
        return '';
    }

    $tip   = '检测于 ' . ($at !== '' ? $at : '—') . ($msg !== '' ? '，' . $msg : '');
    $base  = 'display:inline-block;margin-top:4px;padding:0 7px;border-radius:4px;font-size:12px;'
        . 'line-height:20px;white-space:nowrap;';
    return '<span title="' . e($tip) . '" style="' . $base . $style . '">' . e(link_state_label($state)) . '</span>';
}

/* ---------------- 判定规则 ---------------- */

/** 链接属于哪一类：quark / baidu / xunlei / http（按主机名判断，不依赖库里存的 netdisk） */
function link_check_kind(string $url): string
{
    $host = strtolower((string) parse_url(trim($url), PHP_URL_HOST));
    if (strpos($host, 'quark') !== false) {
        return 'quark';
    }
    if (strpos($host, 'baidu') !== false || strpos($host, 'bdys') !== false) {
        return 'baidu';
    }
    if (strpos($host, 'xunlei') !== false) {
        return 'xunlei';
    }
    return 'http';
}

/** 接口文案里是否带「确定失效」的字样 */
function link_msg_looks_dead(string $msg): bool
{
    return (bool) preg_match('/不存在|已失效|已(?:被)?取消|已过期|已被删除|已删除|违规|已?被屏蔽|被封/u', $msg);
}

/** 去掉 script / style 后的文本：页面脚本里常带着各种错误模板，直接匹配会误判 */
function link_visible_text(string $html): string
{
    $html = (string) preg_replace('/<script\b[^>]*>.*?<\/script>/is', ' ', $html);
    $html = (string) preg_replace('/<style\b[^>]*>.*?<\/style>/is', ' ', $html);
    return $html;
}

/**
 * 百度分享页里的失效文案：命中返回一句说明，没命中返回空
 *
 * 「页面不存在」实测过（不存在的 surl 返回 404）；其余几句取自百度分享页的固定提示。
 */
function link_baidu_dead_text(string $html): string
{
    $text  = link_visible_text($html);
    $rules = [
        '/你所访问的页面不存在了|<title>[^<]*页面不存在/u'                   => '页面不存在',
        '/分享的文件已经(?:被)?取消/u'                                      => '分享已被取消',
        '/分享的文件已经(?:被)?删除/u'                                      => '分享文件已被删除',
        '/来晚了[^<]{0,40}(?:过期|删除|取消)|(?:该)?分享(?:的)?文件已(?:经)?过期/u' => '分享已过期',
        '/因涉及[^<]{0,20}(?:违规|侵权)[^<]{0,30}(?:屏蔽|删除|取消)/u'       => '分享因违规被屏蔽',
    ];
    foreach ($rules as $re => $label) {
        if (preg_match($re, $text)) {
            return $label;
        }
    }
    return '';
}

/** 夸克：token 接口。分享不存在时返回 404 + code 41006（实测） */
function link_check_quark(string $url, int $timeout): array
{
    if (!preg_match('#/s/([A-Za-z0-9]+)#', $url, $m)) {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '无法识别夸克分享 ID'];
    }
    $r = hl_http('https://drive-pc.quark.cn/1/clouddrive/share/sharepage/token?pr=ucpro&fr=pc', [
        'method'  => 'POST',
        'headers' => ['Content-Type: application/json'],
        'body'    => json_encode(['pwd_id' => $m[1], 'passcode' => share_pwd($url)]),
        'timeout' => $timeout,
    ]);
    $j = json_decode($r['body'], true);
    if (!is_array($j)) {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '夸克接口无响应（HTTP ' . (int) $r['code'] . '）'];
    }

    $code = (int) ($j['code'] ?? 0);
    $msg  = trim((string) ($j['message'] ?? ''));

    if ($code === 41006 || ($msg !== '' && link_msg_looks_dead($msg))) {
        return ['state' => HL_LINK_DEAD, 'msg' => '夸克：' . ($msg !== '' ? $msg : '分享不存在')];
    }
    if (!empty($j['data']['stoken'])) {
        return ['state' => HL_LINK_OK, 'msg' => ''];
    }
    // 提取码错误、风控等其它返回，说明不了分享是否还在
    return ['state' => HL_LINK_UNKNOWN, 'msg' => '夸克：' . ($msg !== '' ? $msg : '接口返回 ' . $code)];
}

/** 百度：直接打开分享页（不带提取码也能看出分享还在不在） */
function link_check_baidu(string $url, int $timeout): array
{
    if (!preg_match('#/s/([A-Za-z0-9_-]+)#', $url, $m)) {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '无法识别百度分享 ID'];
    }
    // 不接受压缩：百度的 404 页带 gzip 头但内容不是 gzip，libcurl 解压报错会把整个响应体丢掉
    $r    = hl_http('https://pan.baidu.com/s/' . rawurlencode($m[1]), ['timeout' => $timeout, 'encoding' => false]);
    $body = (string) $r['body'];
    $code = (int) $r['code'];

    if ($body !== '') {
        $dead = link_baidu_dead_text($body);
        if ($dead !== '') {
            return ['state' => HL_LINK_DEAD, 'msg' => '百度：' . $dead];
        }
        if (preg_match('/百度安全验证|安全验证|请完成验证/u', link_visible_text($body))) {
            return ['state' => HL_LINK_UNKNOWN, 'msg' => '百度要求安全验证，稍后重试'];
        }
    }
    if ($code === 404) {
        // 404 但没看到失效文案：可能是风控页，不下结论
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '百度返回 404，未能确认原因'];
    }
    if ($body === '') {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '百度分享页打不开（HTTP ' . $code . '）'];
    }
    // code 为 0 是没有 curl 时的流式请求，拿不到状态码；页面能打开就说明分享还在
    if ($code === 0 || ($code >= 200 && $code < 300)) {
        return ['state' => HL_LINK_OK, 'msg' => ''];
    }
    return ['state' => HL_LINK_UNKNOWN, 'msg' => '百度返回 HTTP ' . $code];
}

/* ---------------- 普通链接：只探测公网地址 ---------------- */

/** 是否落在内网 / 保留网段。只放行公网 IPv4，IPv6 与非法值一律不探测 */
function link_ip_blocked(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        return true;
    }
    static $cidrs = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15',
        '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
    ];
    $n = (int) ip2long($ip) & 0xFFFFFFFF;
    foreach ($cidrs as $cidr) {
        [$sub, $bits] = explode('/', $cidr);
        $mask = 0xFFFFFFFF << (32 - (int) $bits);
        if (($n & $mask) === (((int) ip2long($sub)) & $mask)) {
            return true;
        }
    }
    return false;
}

/**
 * 把主机名解析成一个可访问的公网 IPv4
 *
 * @return array{ip:string,reason:string}  reason 为空才能探测；
 *         nxdomain = 域名不存在；blocked = 内网 / 保留地址；ipv6 = 只有 IPv6，本检测不走；dnserr = 服务器 DNS 异常
 */
function link_resolve_public(string $host): array
{
    $host = strtolower(trim($host, '[]'));
    if ($host === '') {
        return ['ip' => '', 'reason' => 'nxdomain'];
    }
    // IPv6 字面量：只走 IPv4 的检测不碰它，也不判失效
    if (strpos($host, ':') !== false) {
        return ['ip' => '', 'reason' => 'ipv6'];
    }
    if (preg_match('/^\d{1,3}(\.\d{1,3}){3}$/', $host)) {
        return link_ip_blocked($host) ? ['ip' => '', 'reason' => 'blocked'] : ['ip' => $host, 'reason' => ''];
    }
    $ips = @gethostbynamel($host);
    if (!is_array($ips) || !$ips) {
        // 解析不出 IPv4：域名可能不存在，也可能是服务器 DNS 坏了、或这个域名只有 IPv6 地址 —— 后两种都不能判失效
        if (!link_dns_sane()) {
            return ['ip' => '', 'reason' => 'dnserr'];
        }
        return ['ip' => '', 'reason' => link_host_is_ipv6_only($host) ? 'ipv6' : 'nxdomain'];
    }
    foreach ($ips as $ip) {
        if (link_ip_blocked($ip)) {
            return ['ip' => '', 'reason' => 'blocked'];
        }
    }
    return ['ip' => (string) $ips[0], 'reason' => ''];
}

/** 服务器的 DNS 是否正常：拿一个一定存在的大站试一下（只在解析失败时才调用） */
function link_dns_sane(): bool
{
    return (bool) @gethostbynamel('www.baidu.com');
}

/** 域名是否只有 IPv6 地址（没有 dns 扩展时按「不是」处理） */
function link_host_is_ipv6_only(string $host): bool
{
    if (!function_exists('dns_get_record')) {
        return false;
    }
    $rr = @dns_get_record($host, DNS_AAAA);
    return is_array($rr) && count($rr) > 0;
}

/** 把跳转地址补成完整地址（Location 可能是相对路径） */
function link_absolute(string $base, string $ref): string
{
    if (preg_match('#^https?://#i', $ref)) {
        return $ref;
    }
    $p = parse_url($base);
    if ($ref === '' || !is_array($p) || empty($p['scheme']) || empty($p['host'])) {
        return '';
    }
    $origin = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    if ($ref[0] === '/') {
        return $origin . $ref;
    }
    $path = (string) ($p['path'] ?? '/');
    return $origin . substr($path, 0, strrpos($path, '/') + 1) . $ref;
}

/**
 * 探测一个公网地址的 HTTP 状态码（最多跟随 3 次跳转，每一跳都重新校验目标）
 *
 * @return array{code:int,err:string}  err 为空表示拿到了状态码
 */
function link_probe(string $url, int $timeout, int $hops = 3): array
{
    $p = parse_url($url);
    if (!is_array($p)) {
        return ['code' => 0, 'err' => '地址无效'];
    }
    $scheme = strtolower((string) ($p['scheme'] ?? ''));
    $host   = strtolower((string) ($p['host'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
        return ['code' => 0, 'err' => '地址无效'];
    }
    $res = link_resolve_public($host);
    $errs = ['blocked' => '不是公网地址，已跳过', 'ipv6' => '只有 IPv6 地址', 'dnserr' => '服务器 DNS 解析异常'];
    if (isset($errs[$res['reason']])) {
        return ['code' => 0, 'err' => $errs[$res['reason']]];
    }
    if ($res['reason'] !== '') {
        return ['code' => 0, 'err' => '域名无法解析'];
    }
    $ip = $res['ip'];

    $code  = 0;
    $err   = '';
    $next  = '';
    $ua    = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    if (function_exists('curl_init')) {
        $port = (int) ($p['port'] ?? ($scheme === 'https' ? 443 : 80));
        $seen = 0;
        $ch   = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => $ua,
            // 把解析出的 IP 固定给 curl：校验的和连的是同一个地址，防 DNS 重绑定绕过内网检查
            CURLOPT_RESOLVE        => [$host . ':' . $port . ':' . $ip],
            // 只取前几 KB：目标可能是个很大的下载文件，不能整个拉下来
            CURLOPT_RANGE          => '0-4095',
            CURLOPT_WRITEFUNCTION  => function ($c, $data) use (&$seen) {
                $seen += strlen($data);
                return $seen > 65536 ? 0 : strlen($data);
            },
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $next = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $eno  = (int) curl_errno($ch);
        curl_close($ch);

        // 读满 64KB 主动断开会报 CURLE_WRITE_ERROR(23)，状态码已经拿到了，不算错
        // 域名是否有效在 link_resolve_public() 里已经判过，这里出错一律按连接问题算，不下失效结论
        if ($code === 0 && $eno !== 0) {
            $err = $eno === 28 ? '连接超时' : '连接失败';
        }
    } else {
        // 没有 curl 时退回流式请求；拿不到状态码之外的细节，IP 也没法固定，只靠上面解析时校验
        $ctx = stream_context_create([
            'http' => [
                'method'           => 'GET',
                'timeout'          => $timeout,
                'ignore_errors'    => true,
                'follow_location'  => 0,
                'max_redirects'    => 0,
                'header'           => "Range: bytes=0-4095\r\nAccept-Encoding: identity\r\nUser-Agent: $ua\r\n",
            ],
            'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $fp = @fopen($url, 'rb', false, $ctx);
        if ($fp) {
            stream_set_timeout($fp, $timeout);
            @fread($fp, 8192);
            fclose($fp);
            foreach ((array) ($http_response_header ?? []) as $h) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                    $code = (int) $m[1];
                } elseif (stripos($h, 'location:') === 0) {
                    $next = trim(substr($h, 9));
                }
            }
        } else {
            $err = '连接失败';
        }
        $next = $next !== '' ? link_absolute($url, $next) : '';
    }

    // 手动跟随跳转：下一跳同样要过公网校验
    if ($next !== '' && $hops > 0 && in_array($code, [301, 302, 303, 307, 308], true)) {
        return link_probe($next, $timeout, $hops - 1);
    }
    return ['code' => $code, 'err' => $err];
}

/** 其它链接：只看状态码。404 / 410 与域名不存在判失效；超时、403、5xx 不下结论 */
function link_check_http(string $url, int $timeout): array
{
    $r    = link_probe($url, $timeout);
    $code = (int) $r['code'];

    if ($code === 404 || $code === 410) {
        return ['state' => HL_LINK_DEAD, 'msg' => '目标返回 HTTP ' . $code];
    }
    if ($r['err'] === '域名无法解析') {
        return ['state' => HL_LINK_DEAD, 'msg' => '域名无法解析'];
    }
    if ($code >= 200 && $code < 300) {
        return ['state' => HL_LINK_OK, 'msg' => ''];
    }
    if ($r['err'] === '不是公网地址，已跳过') {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '目标不是公网地址，出于安全考虑不检测'];
    }
    if ($r['err'] === '只有 IPv6 地址') {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '目标只有 IPv6 地址，暂不支持检测'];
    }
    $why = $r['err'] !== '' ? $r['err'] : ('返回 HTTP ' . $code);
    return ['state' => HL_LINK_UNKNOWN, 'msg' => '目标' . $why . '，未能确认'];
}

/**
 * 检测一条链接
 *
 * @return array{state:int,msg:string}
 */
function link_check_url(string $url, int $timeout = 8): array
{
    $url = trim($url);
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '链接格式不正确，未检测'];
    }
    try {
        switch (link_check_kind($url)) {
            case 'quark':
                return link_check_quark($url, $timeout);
            case 'baidu':
                return link_check_baidu($url, $timeout);
            case 'xunlei':
                return link_check_xunlei($url, $timeout);
            default:
                return link_check_http($url, $timeout);
        }
    } catch (Throwable $e) {
        return ['state' => HL_LINK_UNKNOWN, 'msg' => '检测异常：' . $e->getMessage()];
    }
}

/* ---------------- 写回数据库 ---------------- */

function link_save_state(int $id, int $state, string $msg): void
{
    db_exec(
        'UPDATE hl_resources SET check_state = ?, check_msg = ?, check_at = ? WHERE id = ?',
        [$state, mb_substr($msg, 0, 200), date('Y-m-d H:i:s'), $id]
    );
}

/** 改了目标地址后调用：清掉旧结果，这条会排在下一批的最前面 */
function link_reset_state(int $id): void
{
    db_exec('UPDATE hl_resources SET check_state = 0, check_msg = ?, check_at = NULL WHERE id = ?', ['', $id]);
}

/**
 * 检测一条资源并写回
 *
 * 判失效时会当场再请求一次复核，两次一致才标记，避免网络抖动造成误判。
 *
 * @return array{state:int,msg:string}
 */
function link_check_row(array $row, int $timeout = 8): array
{
    $url  = (string) ($row['share_url'] ?? '');
    $id   = (int) ($row['id'] ?? 0);
    $kind = link_check_kind($url);

    // 没配无头浏览器时迅雷发不发请求结果都一样，不必占时间
    if ($kind === 'xunlei' && !xl_chrome_enabled()) {
        $r = ['state' => HL_LINK_UNKNOWN, 'msg' => '迅雷分享需人机验证，未配置无头浏览器（Chrome / Chromium / Edge），暂不支持自动检测'];
        link_save_state($id, $r['state'], $r['msg']);
        return $r;
    }

    $r = link_check_url($url, $timeout);
    if ($r['state'] === HL_LINK_DEAD) {
        usleep(500000);
        $again = link_check_url($url, $timeout);
        if ($again['state'] !== HL_LINK_DEAD) {
            // 复核没通过：之前就标着失效的维持不动（失效的分享不会自己回来，别让一次接口抖动解除拦截）；
            // 其余情况不下结论，等下一轮再判
            if ((int) ($row['check_state'] ?? 0) === HL_LINK_DEAD) {
                $r = ['state' => HL_LINK_DEAD, 'msg' => $r['msg'] . '（复核时接口未确认，维持失效标记）'];
            } else {
                $r = ['state' => HL_LINK_UNKNOWN, 'msg' => '两次结果不一致（' . $r['msg'] . '），稍后复核'];
            }
        }
    }
    link_save_state($id, $r['state'], $r['msg']);
    return $r;
}

/* ---------------- 批量调度 ---------------- */

/** 到期待检的条件：启用中、有目标地址、从未检过或距上次检测已超过间隔 */
function link_due_where(): string
{
    return ' FROM hl_resources WHERE status = 1 AND share_url <> ? AND (check_at IS NULL OR check_at <= ?)';
}

function link_due_params(): array
{
    return ['', date('Y-m-d H:i:s', time() - link_check_interval() * 3600)];
}

/** 到期待检的条数 */
function link_check_pending(): int
{
    return (int) db_value('SELECT COUNT(*)' . link_due_where(), link_due_params(), 0);
}

/**
 * 检测一批到期的链接
 *
 * @param int $limit  最多检测多少条
 * @param int $budget 时间预算（秒），超过就停，剩下的留给下次
 * @return array{checked:int,ok:int,dead:int,unknown:int,left:int,elapsed:int}
 */
function link_check_run(int $limit, int $budget = 20): array
{
    $limit  = max(1, min(500, (int) $limit));
    $budget = max(1, (int) $budget);
    $start  = microtime(true);
    $stat   = ['checked' => 0, 'ok' => 0, 'dead' => 0, 'unknown' => 0, 'left' => 0, 'elapsed' => 0];

    try {
        // 从没检过的排最前，其余按「最久没检」优先
        $rows = db_all(
            'SELECT *' . link_due_where() . ' ORDER BY (check_at IS NULL) DESC, check_at ASC, id ASC LIMIT ' . $limit,
            link_due_params()
        );
        foreach ($rows as $row) {
            if (microtime(true) - $start > $budget) {
                break; // 时间到了就停，剩下的下次接着检
            }
            $kind = link_check_kind((string) $row['share_url']);
            $r    = link_check_row($row, 8);
            $stat['checked']++;
            if ($r['state'] === HL_LINK_OK) {
                $stat['ok']++;
            } elseif ($r['state'] === HL_LINK_DEAD) {
                $stat['dead']++;
            } else {
                $stat['unknown']++;
            }
            // 同一家网盘之间留点间隔，别触发风控（迅雷是逐个启动浏览器，本身就不快）
            usleep(['baidu' => 1000000, 'quark' => 300000, 'xunlei' => 300000, 'http' => 100000][$kind] ?? 0);
        }
        $stat['left'] = link_check_pending();
    } catch (Throwable $e) {
        error_log('[HL][link_check] ' . $e->getMessage());
    }
    $stat['elapsed'] = (int) round(microtime(true) - $start);
    return $stat;
}

/**
 * 访客触发：有人打开前台页面时顺带检测一小批
 *
 * 真正的检测在响应发出之后执行（需要 PHP-FPM），不拖慢访客；
 * 动手前先释放 session，否则同一位访客的下一个请求会被 session 锁卡住。
 * 两次触发之间至少间隔 5 分钟；没有到期的链接时不做任何事。
 */
function link_check_maybe_run(): void
{
    try {
        if (!link_check_enabled() || !link_check_can_background()) {
            return;
        }
        $last = (string) setting('link_check_last', '');
        if ($last !== '' && time() - ((int) strtotime($last)) < 300) {
            return;
        }
        if (db_value('SELECT 1' . link_due_where() . ' LIMIT 1', link_due_params()) === null) {
            return;
        }
        link_check_touch(); // 先占位，并发请求里只有一个会真正执行
    } catch (Throwable $e) {
        return; // 数据库异常（比如还没升级）时静默跳过
    }

    register_shutdown_function(function () {
        @ignore_user_abort(true);
        @set_time_limit(90);
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request(); // 先把页面发给访客
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_write_close();
        }
        link_check_run(link_check_batch(), 15);
    });
}
