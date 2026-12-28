<?php
/**
 * 极简 Chrome DevTools Protocol 客户端
 *
 * 用途：连接一个「已经在运行」的无头浏览器调试端口，用 HTTP + WebSocket 控制它打开页面、
 * 等页面渲染完成、取回 DOM。整个过程只用 stream_socket_client / file_get_contents，
 * 不调用 exec、proc_open 等任何进程函数。
 *
 * 浏览器由服务器上的守护进程（systemd / 宝塔「进程守护」/ supervisor）常驻启动，例如：
 *   chromium --headless=new --remote-debugging-port=9222 --remote-allow-origins=* \
 *            --no-sandbox --disable-gpu --user-data-dir=/tmp/hl-chrome about:blank
 */

/**
 * 请求调试端口的 HTTP JSON 接口
 *
 * 不用 file_get_contents 的 http 流封装：它对 PUT 请求会一直等到超时（数据其实早已返回），
 * 这里直接用 socket 发 HTTP/1.1 + Connection: close，读到的就是完整响应。
 *
 * @return array|null 解析后的 JSON；失败返回 null
 */
function cdp_http(string $url, string $method = 'GET', int $timeout = 3): ?array
{
    $u    = parse_url($url);
    if (!is_array($u) || empty($u['host'])) {
        return null;
    }
    $host = (string) $u['host'];
    $port = (int) ($u['port'] ?? 80);
    $path = (string) ($u['path'] ?? '/');
    if (!empty($u['query'])) {
        $path .= '?' . $u['query'];
    }

    $fp = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, $timeout);
    if (!$fp) {
        return null;
    }
    stream_set_timeout($fp, 1);

    $req = $method . ' ' . $path . " HTTP/1.1\r\n"
        . 'Host: ' . $host . ':' . $port . "\r\n"
        . "Connection: close\r\n"
        . "Content-Length: 0\r\n"
        . "Accept: application/json\r\n\r\n";
    fwrite($fp, $req);

    $resp        = '';
    $headerEnd   = -1;
    $contentLen  = -1;
    $deadline    = microtime(true) + $timeout;

    // Chrome 的调试端口是长连接，响应完不会主动断开；
    // 必须按 Content-Length 判断读够了就停，否则 fread 会一直等到超时。
    while (microtime(true) < $deadline) {
        $chunk = fread($fp, 8192);
        if ($chunk === false) {
            break;
        }
        if ($chunk === '') {
            $meta = stream_get_meta_data($fp);
            if (!empty($meta['timed_out']) || feof($fp)) {
                break;
            }
            continue;
        }
        $resp .= $chunk;
        if ($headerEnd < 0) {
            $pos = strpos($resp, "\r\n\r\n");
            if ($pos !== false) {
                $headerEnd = $pos;
                $head = substr($resp, 0, $pos);
                if (preg_match('#Content-Length:\s*(\d+)#i', $head, $m)) {
                    $contentLen = (int) $m[1];
                }
            }
        }
        if ($headerEnd >= 0 && $contentLen >= 0 && strlen($resp) - $headerEnd - 4 >= $contentLen) {
            break;
        }
        if (strlen($resp) > 4 * 1024 * 1024) {
            break;
        }
    }
    fclose($fp);

    if ($headerEnd < 0) {
        return null;
    }
    $body = substr($resp, $headerEnd + 4);
    $j = json_decode($body, true);
    return is_array($j) ? $j : null;
}

/** 调试端口是否可用，返回浏览器版本信息或 null */
function cdp_version(string $base, int $timeout = 2): ?array
{
    return cdp_http(rtrim($base, '/') . '/json/version', 'GET', $timeout);
}

/**
 * 建立 WebSocket 连接（RFC 6455 握手）
 *
 * @return resource|false
 */
function cdp_ws_open(string $wsUrl, int $timeout, string &$err)
{
    $u    = parse_url($wsUrl);
    $host = (string) ($u['host'] ?? '127.0.0.1');
    $port = (int) ($u['port'] ?? 80);
    $path = (string) ($u['path'] ?? '/');
    if (!empty($u['query'])) {
        $path .= '?' . $u['query'];
    }

    $fp = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, $timeout);
    if (!$fp) {
        $err = '连接调试端口失败：' . $errstr;
        return false;
    }
    stream_set_timeout($fp, $timeout);

    $key = base64_encode(random_bytes(16));
    $req = "GET {$path} HTTP/1.1\r\n"
        . "Host: {$host}:{$port}\r\n"
        . "Upgrade: websocket\r\n"
        . "Connection: Upgrade\r\n"
        . "Sec-WebSocket-Key: {$key}\r\n"
        . "Sec-WebSocket-Version: 13\r\n\r\n";
    fwrite($fp, $req);

    // 读响应头直到空行
    $head = '';
    $t0   = microtime(true);
    while (!feof($fp) && microtime(true) - $t0 < $timeout) {
        $line = fgets($fp, 1024);
        if ($line === false) {
            break;
        }
        $head .= $line;
        if ($line === "\r\n" || $line === "\n") {
            break;
        }
    }
    if (strpos($head, ' 101 ') === false) {
        $first = strtok($head, "\r\n");
        $err   = 'WebSocket 握手失败：' . ($first !== false ? trim($first) : '无响应')
            . '（若提示 403，请给浏览器加 --remote-allow-origins=*）';
        fclose($fp);
        return false;
    }
    return $fp;
}

/** 发送一帧文本消息（客户端必须加掩码） */
function cdp_ws_send($fp, string $payload): void
{
    $len  = strlen($payload);
    $head = "\x81"; // FIN + text
    if ($len < 126) {
        $head .= chr(0x80 | $len);
    } elseif ($len < 65536) {
        $head .= chr(0x80 | 126) . pack('n', $len);
    } else {
        $head .= chr(0x80 | 127) . pack('J', $len);
    }
    $mask = random_bytes(4);
    $masked = '';
    for ($i = 0; $i < $len; $i++) {
        $masked .= $payload[$i] ^ $mask[$i % 4];
    }
    fwrite($fp, $head . $mask . $masked);
}

/**
 * 读取一帧（自动合并分片），超时返回 null
 *
 * @return array{opcode:int,payload:string}|null
 */
function cdp_ws_read($fp, float $deadline): ?array
{
    $full = '';
    $opcode = 0;

    while (true) {
        // 用 stream_select 控制读超时，避免 fread 永久阻塞
        $left = $deadline - microtime(true);
        if ($left <= 0) {
            return null;
        }
        $r = [$fp];
        $w = null;
        $e = null;
        $n = @stream_select($r, $w, $e, (int) $left, (int) (($left - (int) $left) * 1e6));
        if ($n === false || $n === 0) {
            return null;
        }

        $b1 = fread($fp, 1);
        if ($b1 === '' || $b1 === false) {
            return null;
        }
        $b2 = fread($fp, 1);
        if ($b2 === '' || $b2 === false) {
            return null;
        }
        $o  = ord($b1);
        $p  = ord($b2);
        $fin = ($o & 0x80) !== 0;
        $op  = $o & 0x0f;
        $len = $p & 0x7f;

        if ($len === 126) {
            $ext = fread($fp, 2);
            if ($ext === false || strlen($ext) < 2) {
                return null;
            }
            $len = unpack('n', $ext)[1];
        } elseif ($len === 127) {
            $ext = fread($fp, 8);
            if ($ext === false || strlen($ext) < 8) {
                return null;
            }
            $len = unpack('J', $ext)[1];
        }

        $masked = ($p & 0x80) !== 0;
        $mask   = '';
        if ($masked) {
            $mask = fread($fp, 4);
            if ($mask === false || strlen($mask) < 4) {
                return null;
            }
        }

        $data = '';
        while (strlen($data) < $len) {
            $chunk = fread($fp, min(8192, $len - strlen($data)));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($fp);
                if (!empty($meta['timed_out']) || feof($fp)) {
                    return null;
                }
                continue;
            }
            $data .= $chunk;
        }
        if ($masked) {
            $u = '';
            for ($i = 0; $i < $len; $i++) {
                $u .= $data[$i] ^ $mask[$i % 4];
            }
            $data = $u;
        }

        if ($op === 0x8) { // close
            return ['opcode' => 8, 'payload' => $data];
        }
        if ($op === 0x9 || $op === 0xA) { // ping / pong：回 pong 后继续等
            if ($op === 0x9) {
                $head = "\x8A" . chr(0x80 | strlen($data)) . random_bytes(4);
                fwrite($fp, $head);
            }
            continue;
        }

        if ($op !== 0x0) {
            $opcode = $op;
        }
        $full .= $data;
        if ($fin) {
            return ['opcode' => $opcode, 'payload' => $full];
        }
    }
}

/**
 * 发送一条 CDP 命令并等待对应 id 的响应
 *
 * @return array|null 响应 JSON；超时/断开返回 null
 */
function cdp_call($fp, int $id, string $method, array $params, float $deadline): ?array
{
    cdp_ws_send($fp, json_encode(['id' => $id, 'method' => $method, 'params' => $params], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    while (microtime(true) < $deadline) {
        $frame = cdp_ws_read($fp, $deadline);
        if ($frame === null) {
            return null;
        }
        if ($frame['opcode'] === 8) {
            return null;
        }
        $msg = json_decode($frame['payload'], true);
        if (is_array($msg) && isset($msg['id']) && (int) $msg['id'] === $id) {
            return $msg;
        }
        // 其他事件（Page.loadEventFired 等）忽略，继续等
    }
    return null;
}

/**
 * 在页面里执行一段 JS 并取回结果（按值返回）
 *
 * @return mixed|null
 */
function cdp_eval($fp, int &$id, string $expr, float $deadline)
{
    $id++;
    $res = cdp_call($fp, $id, 'Runtime.evaluate', [
        'expression'    => $expr,
        'returnByValue' => true,
        'awaitPromise'  => true,
    ], $deadline);
    if (!is_array($res) || isset($res['error'])) {
        return null;
    }
    return $res['result']['result']['value'] ?? null;
}

/**
 * 用常驻浏览器打开一个页面，等渲染完成后取回 HTML
 *
 * @param string $base    调试端口地址，如 http://127.0.0.1:9222
 * @param string $url     要打开的地址
 * @param int    $timeout 总超时（秒）
 * @return array{ok:bool,html:string,err:string}
 */
function cdp_render(string $base, string $url, int $timeout = 30): array
{
    $base    = rtrim($base, '/');
    $timeout = max(5, min(90, $timeout));
    $deadline = microtime(true) + $timeout;

    // 1) 新建标签页（Chrome 111+ 要求 PUT；旧版用 GET）
    $tab = cdp_http($base . '/json/new?about:blank', 'PUT', 5);
    if (!$tab || empty($tab['webSocketDebuggerUrl'])) {
        $tab = cdp_http($base . '/json/new', 'PUT', 5);
    }
    if (!$tab || empty($tab['webSocketDebuggerUrl'])) {
        $tab = cdp_http($base . '/json/new?about:blank', 'GET', 5);
    }
    if (!$tab || empty($tab['webSocketDebuggerUrl'])) {
        return ['ok' => false, 'html' => '', 'err' => '无法创建浏览器标签页（调试端口未就绪或已满）'];
    }
    $tabId = (string) ($tab['id'] ?? '');

    $closeTab = function () use ($base, $tabId): void {
        if ($tabId !== '') {
            cdp_http($base . '/json/close/' . rawurlencode($tabId), 'GET', 2);
        }
    };

    $err = '';
    $fp  = cdp_ws_open((string) $tab['webSocketDebuggerUrl'], 5, $err);
    if (!$fp) {
        $closeTab();
        return ['ok' => false, 'html' => '', 'err' => $err];
    }

    $id = 0;
    $id++;
    cdp_call($fp, $id, 'Page.enable', [], $deadline);
    $id++;
    cdp_call($fp, $id, 'Page.navigate', ['url' => $url], $deadline);

    // 2) 轮询页面状态：等 readyState=complete 且内容稳定，或出现明确结果
    $lastText = null;
    $stable   = 0;
    $readyAt  = 0.0;
    $probe = <<<'JS'
(function () {
  var b = document.body;
  var n = 0;
  try { n = document.querySelectorAll('li[data-file-id]').length; } catch (e) {}
  var t = b ? (b.innerText || '') : '';
  return JSON.stringify({ r: document.readyState, n: n, t: t.slice(0, 400) });
})()
JS;

    while (microtime(true) < $deadline) {
        usleep(400000);
        $raw = cdp_eval($fp, $id, $probe, $deadline);
        if (!is_string($raw)) {
            continue;
        }
        $st = json_decode($raw, true);
        if (!is_array($st)) {
            continue;
        }
        $ready = (string) ($st['r'] ?? '');
        $count = (int) ($st['n'] ?? 0);
        $text  = (string) ($st['t'] ?? '');

        // 已经看到文件列表，或者看到官方失效文案 → 可以取结果了
        if ($count > 0) {
            break;
        }
        if (preg_match('/来晚了|已过期|超出分享次数|分享不存在|提取码|请输入提取码|验证/u', $text)) {
            break;
        }
        if ($ready === 'complete') {
            if ($readyAt === 0.0) {
                $readyAt = microtime(true);
            }
            if ($text === $lastText) {
                $stable++;
            } else {
                $stable = 0;
            }
            // 内容稳定 3 次（约 1.2 秒）或加载完成后已等 2 秒 → 取结果
            if ($stable >= 3 || microtime(true) - $readyAt > 2.0) {
                break;
            }
        }
        $lastText = $text;
    }

    // 3) 取回完整 HTML
    $html = cdp_eval($fp, $id, 'document.documentElement ? document.documentElement.outerHTML : ""', $deadline);

    // 4) 关闭标签页
    @fclose($fp);
    $closeTab();

    if (!is_string($html) || trim($html) === '') {
        return ['ok' => false, 'html' => '', 'err' => '浏览器没有返回页面内容（可能加载超时）'];
    }
    return ['ok' => true, 'html' => $html, 'err' => ''];
}
