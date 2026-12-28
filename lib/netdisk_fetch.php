<?php
/**
 * 网盘分享链接 → 资源名称（best-effort）
 *
 * 说明：
 *  - 夸克：走网页自身的 token + detail 接口，无需提取码时可取到文件名；
 *  - 百度：先访问 /s/xxx 拿 surl，再 POST /share/verify 校验提取码，最后解析 HTML 里的 server_filename；
 *  - 迅雷：接口强制要求 captcha_token（人机验证），直接请求拿不到；后台配置了无头浏览器（Chrome / Chromium / Edge）时由它打开分享页读文件名，
 *          没配置就返回失败让用户手填。
 *
 * 任何失败都不抛异常，只返回 ['ok'=>false,'msg'=>...]，调用方回落到手动命名。
 */

/** 带 cookie 的请求（curl 优先，stream 兜底） */
function hl_http(string $url, array $opt = []): array
{
    $method   = strtoupper((string) ($opt['method'] ?? 'GET'));
    $body     = $opt['body'] ?? null;
    $headers  = $opt['headers'] ?? [];
    $jar      = $opt['jar'] ?? '';
    $timeout  = (int) ($opt['timeout'] ?? 5);
    $follow   = (bool) ($opt['follow'] ?? true);
    // encoding=false 时不接受压缩：百度 404 页带着 gzip 头但内容不是 gzip，libcurl 解压会报错并丢掉整个响应体
    $encoding = $opt['encoding'] ?? '';

    if (!function_exists('curl_init')) {
        $ctxOpt = [
            'method'        => $method,
            'header'        => implode("\r\n", $headers) . "\r\n" . ($encoding === false ? "Accept-Encoding: identity\r\n" : ''),
            'timeout'       => $timeout,
            'ignore_errors' => true,
            'follow_location' => $follow ? 1 : 0,
        ];
        if ($body !== null) {
            $ctxOpt['content'] = $body;
        }
        $ctx = stream_context_create([
            'http' => $ctxOpt,
            'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $out = @file_get_contents($url, false, $ctx);
        return ['ok' => $out !== false, 'body' => is_string($out) ? $out : '', 'code' => 0, 'url' => $url];
    }

    $ch = curl_init($url);
    $o  = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_FOLLOWLOCATION => $follow,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
    ];
    if ($encoding !== false) {
        $o[CURLOPT_ENCODING] = $encoding;
    }
    if ($method === 'POST') {
        $o[CURLOPT_POST] = true;
        if ($body !== null) {
            $o[CURLOPT_POSTFIELDS] = $body;
        }
    }
    if ($jar !== '') {
        $o[CURLOPT_COOKIEJAR]  = $jar;
        $o[CURLOPT_COOKIEFILE] = $jar;
    }
    curl_setopt_array($ch, $o);

    $out  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $final = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);

    return ['ok' => is_string($out), 'body' => is_string($out) ? $out : '', 'code' => $code, 'url' => $final];
}

/** 从分享链接里取 pwd / passcode 参数 */
function share_pwd(string $url): string
{
    if (preg_match('/[?&#](?:pwd|password|passcode|code)=([A-Za-z0-9]{2,10})/i', $url, $m)) {
        return $m[1];
    }
    return '';
}

/** 夸克：token → detail */
function fetch_title_quark(string $url, int $timeout): array
{
    if (!preg_match('#/s/([A-Za-z0-9]+)#', $url, $m)) {
        return ['ok' => false, 'msg' => '无法识别夸克分享 ID'];
    }
    $pwdId = $m[1];
    $pass  = share_pwd($url);

    $token = hl_http('https://drive-pc.quark.cn/1/clouddrive/share/sharepage/token?pr=ucpro&fr=pc', [
        'method'  => 'POST',
        'headers' => ['Content-Type: application/json'],
        'body'    => json_encode(['pwd_id' => $pwdId, 'passcode' => $pass]),
        'timeout' => $timeout,
    ]);
    $tj = json_decode($token['body'], true);
    $stoken = is_array($tj) ? (string) ($tj['data']['stoken'] ?? '') : '';
    if ($stoken === '') {
        $msg = is_array($tj) ? (string) ($tj['message'] ?? '') : '';
        return ['ok' => false, 'msg' => $msg !== '' ? ('夸克接口返回：' . $msg) : '夸克分享信息获取失败（可能需要提取码）'];
    }

    $detail = hl_http(
        'https://drive-pc.quark.cn/1/clouddrive/share/sharepage/detail?pr=ucpro&fr=pc'
        . '&pwd_id=' . rawurlencode($pwdId)
        . '&stoken=' . rawurlencode($stoken)
        . '&pdir_fid=0&force=0&_page=1&_size=50'
        . '&_fetch_banner=1&_fetch_share=1&_fetch_total=1&_sort=file_type:asc,updated_at:desc',
        ['timeout' => $timeout, 'headers' => ['Referer: https://pan.quark.cn/']]
    );
    $dj = json_decode($detail['body'], true);
    $list = is_array($dj) ? ($dj['data']['list'] ?? []) : [];
    foreach ($list as $f) {
        $name = trim((string) ($f['file_name'] ?? ''));
        if ($name !== '') {
            return ['ok' => true, 'title' => $name, 'msg' => 'ok'];
        }
    }
    return ['ok' => false, 'msg' => '夸克分享里没有找到文件名'];
}

/** 百度：init → verify → 解析页面 */
function fetch_title_baidu(string $url, int $timeout): array
{
    if (!preg_match('#/s/([A-Za-z0-9_-]+)#', $url, $m)) {
        return ['ok' => false, 'msg' => '无法识别百度分享 ID'];
    }
    $surl = $m[1];
    $pwd  = share_pwd($url);
    if ($pwd === '') {
        return ['ok' => false, 'msg' => '百度分享需要提取码，请粘贴带 pwd 的链接'];
    }

    $jar = sys_get_temp_dir() . '/hl_cookie_' . md5($url . microtime(true)) . '.txt';
    try {
        $init = hl_http('https://pan.baidu.com/s/' . rawurlencode($surl) . '?pwd=' . rawurlencode($pwd), [
            'jar' => $jar, 'timeout' => $timeout,
        ]);
        if (!$init['ok']) {
            return ['ok' => false, 'msg' => '百度分享页打不开'];
        }

        $ts = time();
        $verify = hl_http(
            'https://pan.baidu.com/share/verify?surl=' . rawurlencode($surl) . '&t=' . $ts
            . '&channel=chunlei&web=1&app_id=250528&clienttype=0',
            [
                'method'  => 'POST',
                'jar'     => $jar,
                'timeout' => $timeout,
                'headers' => [
                    'Content-Type: application/x-www-form-urlencoded',
                    'Referer: https://pan.baidu.com/share/init?surl=' . $surl,
                ],
                'body'    => 'pwd=' . rawurlencode($pwd) . '&vcode=&vcode_str=',
            ]
        );
        $vj = json_decode($verify['body'], true);
        $errno = is_array($vj) ? (int) ($vj['errno'] ?? -1) : -1;
        if ($errno !== 0) {
            $hint = in_array($errno, [-9, 105, 2, -62], true)
                ? '百度触发了人机验证或提取码错误，请手动填写名称'
                : '百度提取码校验未通过（错误码 ' . $errno . '）';
            return ['ok' => false, 'msg' => $hint];
        }

        $page = hl_http('https://pan.baidu.com/s/' . rawurlencode($surl) . '?pwd=' . rawurlencode($pwd), [
            'jar' => $jar, 'timeout' => $timeout,
        ]);
        if ($page['ok'] && preg_match('/server_filename":"([^"]{1,200})"/u', $page['body'], $fm)) {
            $name = trim(stripcslashes($fm[1]));
            if ($name !== '') {
                return ['ok' => true, 'title' => $name, 'msg' => 'ok'];
            }
        }
        return ['ok' => false, 'msg' => '百度分享页里没有找到文件名'];
    } finally {
        @unlink($jar);
    }
}

/**
 * 迅雷：配置了无头浏览器就打开分享页读文件名；没配置时接口要人机验证，只能手填
 *
 * 分享已失效时直接说明原因，免得把一个失效的分享建成了短链
 */
function fetch_title_xunlei(string $url, int $timeout): array
{
    if (!xl_chrome_enabled()) {
        return ['ok' => false, 'msg' => '迅雷分享需要人机验证，暂不支持自动获取，请手动填写名称'];
    }
    $r = xl_chrome_render($url, 20);
    if (!$r['ok']) {
        return ['ok' => false, 'msg' => '迅雷页面没能打开（' . $r['err'] . '），请手动填写名称'];
    }
    $p = xl_chrome_parse($r['html']);
    if ($p['state'] === 'dead') {
        return ['ok' => false, 'msg' => '这条迅雷分享已失效（' . $p['label'] . '），请检查链接'];
    }
    if ($p['names']) {
        return ['ok' => true, 'title' => $p['names'][0], 'msg' => 'ok'];
    }
    return ['ok' => false, 'msg' => '迅雷：' . $p['msg'] . '，请手动填写名称'];
}

/**
 * 统一入口
 *
 * @return array{ok:bool,title:string,msg:string}
 */
function fetch_share_title(string $url, string $netdisk = '', int $timeout = 6): array
{
    $url = trim($url);
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        return ['ok' => false, 'title' => '', 'msg' => '链接格式不正确'];
    }
    if ($netdisk === '') {
        $netdisk = detect_netdisk($url);
    }

    try {
        switch ($netdisk) {
            case 'quark':
                $r = fetch_title_quark($url, $timeout);
                break;
            case 'baidu':
                $r = fetch_title_baidu($url, $timeout);
                break;
            case 'xunlei':
                $r = fetch_title_xunlei($url, $timeout);
                break;
            default:
                $r = ['ok' => false, 'msg' => '暂不支持该网盘的自动获取'];
        }
    } catch (Throwable $e) {
        $r = ['ok' => false, 'msg' => '获取异常：' . $e->getMessage()];
    }

    return [
        'ok'    => (bool) ($r['ok'] ?? false),
        'title' => trim((string) ($r['title'] ?? '')),
        'msg'   => (string) ($r['msg'] ?? ''),
    ];
}
