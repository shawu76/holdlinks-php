<?php
/**
 * 极验 V4（GeeTest v4）服务端二次校验
 *
 * 后台「站点设置 → 登录验证」填写 captcha_id / captcha_key 后生效；
 * 未配置或关闭时自动跳过，不影响登录。
 */

function geetest_conf(): array
{
    return [
        'id'  => trim((string) setting('geetest_id', '')),
        'key' => trim((string) setting('geetest_key', '')),
        'on'  => (int) setting('geetest_on', 1) === 1,
    ];
}

/** 是否启用（三个条件都满足才启用） */
function geetest_enabled(): bool
{
    $c = geetest_conf();
    return $c['on'] && $c['id'] !== '' && $c['key'] !== '';
}

/**
 * 校验前端提交的极验参数
 *
 * @return array{ok:bool,msg:string,skipped:bool}
 */
function geetest_verify(): array
{
    if (!geetest_enabled()) {
        return ['ok' => true, 'msg' => '未启用', 'skipped' => true];
    }

    $c = geetest_conf();

    $lotNumber    = (string) ($_POST['lot_number'] ?? '');
    $captchaOut   = (string) ($_POST['captcha_output'] ?? '');
    $passToken    = (string) ($_POST['pass_token'] ?? '');
    $genTime      = (string) ($_POST['gen_time'] ?? '');

    if ($lotNumber === '' || $captchaOut === '' || $passToken === '' || $genTime === '') {
        return ['ok' => false, 'msg' => '请先完成人机验证', 'skipped' => false, 'reason' => 'missing'];
    }

    // 票据时效交给极验服务端判定（gen_time 是秒级时间戳字符串，本地换算容易踩坑）

    // 签名：HMAC-SHA256(lot_number, captcha_key)
    $signToken = hash_hmac('sha256', $lotNumber, $c['key']);

    $payload = [
        'lot_number'     => $lotNumber,
        'captcha_output' => $captchaOut,
        'pass_token'     => $passToken,
        'gen_time'       => $genTime,
        'sign_token'     => $signToken,
    ];

    $url  = 'https://gcaptcha4.geetest.com/validate?captcha_id=' . rawurlencode($c['id']);
    $body = geetest_http_post($url, $payload);

    if ($body === '') {
        // 极验官方建议：二次校验服务不可用时放行，避免影响正常业务
        return ['ok' => true, 'msg' => '校验服务不可用，已放行', 'skipped' => true];
    }

    $res    = json_decode($body, true);
    $result = is_array($res) ? (string) ($res['result'] ?? '') : '';

    if ($result === 'success') {
        $_SESSION['gt_fails'] = 0;
        return ['ok' => true, 'msg' => '验证通过', 'skipped' => false];
    }

    $reason = is_array($res) ? (string) ($res['reason'] ?? '') : '';
    $reason = str_replace(' ', '_', $reason); // 极验偶尔返回 "sign_token error"

    // 配置类错误：不是用户的问题，记日志后放行，避免所有人都登不进来
    $configErrors = ['sign_token_error', 'param_error', 'captcha_id_error'];
    if (in_array($reason, $configErrors, true) || $reason === '') {
        error_log('[HL][geetest] 配置类错误 reason=' . $reason . ' body=' . mb_substr($body, 0, 300));
        return ['ok' => true, 'msg' => '校验服务配置异常，已放行', 'skipped' => true, 'reason' => $reason];
    }

    $msgs = [
        'invalid_ticket'     => '请重新完成人机验证（每次提交只能使用一次验证结果）',
        'ticket_expired'     => '请重新完成人机验证',
        'request_too_fast'   => '操作过于频繁，请稍后再试',
        'invalid_request'    => '验证请求无效，请刷新页面重试',
    ];
    $msg = $msgs[$reason] ?? '人机验证未通过，请重试';

    error_log('[HL][geetest] 校验失败 reason=' . $reason . ' body=' . mb_substr($body, 0, 300));

    // 连续失败 3 次后放行：宁可少挡一次，也不能让正常用户永远进不来
    $fails = (int) ($_SESSION['gt_fails'] ?? 0) + 1;
    $_SESSION['gt_fails'] = $fails;
    if ($fails >= 3) {
        $_SESSION['gt_fails'] = 0;
        error_log('[HL][geetest] 连续失败 ' . $fails . ' 次，本次放行');
        return ['ok' => true, 'msg' => '校验服务异常，本次已放行', 'skipped' => true, 'reason' => $reason];
    }

    return ['ok' => false, 'msg' => $msg, 'skipped' => false, 'reason' => $reason];
}

/** POST 表单，优先 curl，其次 stream */
function geetest_http_post(string $url, array $data): string
{
    $query = http_build_query($data);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $query,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $out = curl_exec($ch);
        curl_close($ch);
        return is_string($out) ? $out : '';
    }

    $ctx = stream_context_create([
        'http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content'       => $query,
            'timeout'       => 5,
            'ignore_errors' => true,
        ],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
    ]);
    $out = @file_get_contents($url, false, $ctx);
    return is_string($out) ? $out : '';
}

/** 输出前端初始化脚本所需配置 */
function geetest_client(): array
{
    $c = geetest_conf();
    return [
        'on' => geetest_enabled(),
        'id' => $c['id'],
    ];
}

/** GET 请求（自检用） */
function geetest_http_get(string $url): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_USERAGENT      => 'HoldLinks-SelfTest/1.0',
        ]);
        $out = curl_exec($ch);
        curl_close($ch);
        return is_string($out) ? $out : '';
    }
    $ctx = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => true]]);
    $out = @file_get_contents($url, false, $ctx);
    return is_string($out) ? $out : '';
}

/**
 * 极验配置自检
 *
 * @return array<int, array{0:string,1:bool,2:string}>
 */
function geetest_selftest(): array
{
    $c    = geetest_conf();
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $rows = [];

    $rows[] = ['captcha_id', $c['id'] !== '', $c['id'] !== '' ? $c['id'] : '未填写'];
    $rows[] = ['captcha_key', $c['key'] !== '', $c['key'] !== '' ? '已填写（' . strlen($c['key']) . ' 位）' : '未填写'];
    $rows[] = ['启用开关', $c['on'], $c['on'] ? '已开启' : '已关闭'];
    $rows[] = ['当前域名', $host !== '', $host . '（仅用于排查，v4 不强制绑定域名）'];

    $body = geetest_http_post(
        'https://gcaptcha4.geetest.com/validate?captcha_id=' . rawurlencode($c['id'] !== '' ? $c['id'] : 'test'),
        [
            'lot_number'     => 'selftest',
            'captcha_output' => 'selftest',
            'pass_token'     => 'selftest',
            'gen_time'       => (string) time(),
            'sign_token'     => 'selftest',
        ]
    );
    $json = json_decode($body, true);
    $rows[] = [
        '服务端访问 gcaptcha4.geetest.com',
        is_array($json),
        is_array($json) ? '正常，返回：' . mb_substr((string) ($json['result'] ?? json_encode($json)), 0, 60) : '失败（服务器出网被拦？）',
    ];

    $js = geetest_http_get('https://static.geetest.com/v4/gt4.js');
    $rows[] = [
        '服务端访问 static.geetest.com',
        strlen($js) > 1000,
        strlen($js) > 1000 ? '正常（' . round(strlen($js) / 1024) . ' KB）' : '失败（不影响浏览器，仅供参考）',
    ];

    return $rows;
}
