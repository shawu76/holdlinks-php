<?php
/**
 * 开放 API
 *
 * 接口（均可通过 /api/xxx 或 /api.php?action=xxx 访问）：
 *   GET  check       检查密钥
 *   POST create      创建短链
 *   GET  query       查询短链
 *   POST update      修改短链
 *   GET  statistics  查询统计
 *
 * 统一返回：{"code":0,"message":"ok","data":{...}}
 * 错误码：1000 请求方式错误 / 1001 密钥无效 / 1002 额度不足 /
 *        1003 参数错误 / 1004 请求过于频繁 / 1500 服务异常
 */
require __DIR__ . '/lib/bootstrap.php';

hl_guard_system();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function api_out(int $code, string $message, array $data = []): void
{
    echo json_encode(
        ['code' => $code, 'message' => $message, 'data' => $data],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
    exit;
}

/* ---------------- 参数收集 ---------------- */
$in  = $_POST;
$raw = file_get_contents('php://input');
if ($raw !== '' && stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'json') !== false) {
    $json = json_decode($raw, true);
    if (is_array($json)) {
        $in = array_merge($in, $json);
    }
}
$in = array_merge($_GET, $in);

/* ---------------- 动作解析 ---------------- */
$action = strtolower(trim((string) ($in['action'] ?? '')));
if ($action === '') {
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (preg_match('#/api/([a-z]+)/?$#i', $path, $m)) {
        $action = strtolower($m[1]);
    } elseif (!empty($_SERVER['PATH_INFO']) && preg_match('#^/([a-z]+)/?$#i', (string) $_SERVER['PATH_INFO'], $m)) {
        $action = strtolower($m[1]);
    }
}
if ($action === '') {
    // 兼容旧用法：直接带 url/text 视为 create
    $action = (isset($in['url']) || isset($in['text'])) ? 'create' : 'check';
}

/* ---------------- 密钥校验 ---------------- */
$key = trim((string) ($in['key'] ?? ($in['token'] ?? '')));
if ($key === '') {
    api_out(1001, '缺少 key 参数');
}

$user = db_row('SELECT * FROM hl_users WHERE api_token = ? LIMIT 1', [$key]);
if (!$user || (string) $user['api_token'] === '') {
    api_out(1001, '密钥无效');
}
if ((int) $user['status'] !== 1) {
    api_out(1001, '账号已停用');
}

$uid = (int) $user['id'];

/* ---------------- 频率限制：每 60 秒 30 次 ---------------- */
$windowStart = date('Y-m-d H:i:s', time() - 60);
$hits = (int) db_value('SELECT COUNT(*) FROM hl_api_logs WHERE user_id = ? AND created_at >= ?', [$uid, $windowStart], 0);
if ($hits >= 30) {
    api_out(1004, '请求过于频繁，请稍后再试');
}
try {
    db_exec(
        'INSERT INTO hl_api_logs (user_id, action, ip, created_at) VALUES (?, ?, ?, ?)',
        [$uid, $action, mb_substr(client_ip(), 0, 45), date('Y-m-d H:i:s')]
    );
    if (random_int(1, 50) === 1) {
        db_exec('DELETE FROM hl_api_logs WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
    }
} catch (Throwable $e) {
    // 日志失败不影响主流程
}

/* ---------------- 业务分发 ---------------- */
switch ($action) {
    /* ---------- 检查密钥 ---------- */
    case 'check':
        api_out(0, 'ok', [
            'email'      => (string) $user['email'],
            'quota'      => user_quota_unlimited($user) ? -1 : (int) $user['quota'],
            'links'      => user_link_count($uid),
            'status'     => (int) $user['status'] === 1 ? 'normal' : 'disabled',
        ]);
        break;

    /* ---------- 创建短链 ---------- */
    case 'create':
        if (!user_quota_unlimited($user) && (int) $user['quota'] <= 0) {
            api_out(1002, '剩余额度不足');
        }

        $text  = trim((string) ($in['text'] ?? ''));
        $url   = trim((string) ($in['url'] ?? ''));
        $name  = trim((string) ($in['name'] ?? ''));
        $pwd   = trim((string) ($in['pwd'] ?? ''));
        $remark = trim((string) ($in['remark'] ?? ''));

        if ($text !== '') {
            $parsed = parse_share_text($text);
        } elseif ($url !== '') {
            if (!preg_match('#^https?://#i', $url)) {
                api_out(1003, 'url 格式不正确');
            }
            if ($pwd !== '' && !preg_match('/[?&]pwd=/i', $url)) {
                $url .= (strpos($url, '?') === false ? '?' : '&') . 'pwd=' . rawurlencode($pwd);
            }
            $parsed = [
                'url'     => $url,
                'netdisk' => detect_netdisk($url),
                'title'   => $name !== '' ? $name : '未命名资源',
                'ok'      => true,
            ];
        } else {
            api_out(1003, '缺少 url 或 text 参数');
        }

        if (!$parsed['ok']) {
            api_out(1003, '没有识别到有效的分享链接');
        }
        if ($name !== '') {
            $parsed['title'] = $name;
        }

        $now  = date('Y-m-d H:i:s');
        $code = unique_code();
        try {
            db_exec(
                'INSERT INTO hl_resources (code, title, netdisk, share_url, description, accent, page_bg, status, views, user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, ?, ?, ?)',
                [$code, mb_substr($parsed['title'], 0, 120), $parsed['netdisk'], $parsed['url'], mb_substr($remark, 0, 200), '', '', $uid, $now, $now]
            );
            if (!user_quota_unlimited($user)) {
                db_exec('UPDATE hl_users SET quota = quota - 1 WHERE id = ?', [$uid]);
            }
        } catch (Throwable $e) {
            api_out(1500, '创建失败，请稍后重试');
        }

        api_out(0, 'ok', [
            'short_url'  => short_link($code),
            'short_code' => $code,
            'title'      => $parsed['title'],
            'netdisk'    => $parsed['netdisk'],
            'quota_left' => user_quota_unlimited($user) ? -1 : (int) $user['quota'] - 1,
        ]);
        break;

    /* ---------- 查询短链 ---------- */
    case 'query':
        $code = trim((string) ($in['code'] ?? ''));
        if ($code === '') {
            api_out(1003, '缺少 code 参数');
        }
        $row = db_row('SELECT * FROM hl_resources WHERE code = ? AND user_id = ? LIMIT 1', [$code, $uid]);
        if (!$row) {
            api_out(1003, '短链不存在');
        }
        api_out(0, 'ok', [
            'short_url'  => short_link((string) $row['code']),
            'short_code' => (string) $row['code'],
            'title'      => (string) $row['title'],
            'netdisk'    => (string) $row['netdisk'],
            'target'     => (string) $row['share_url'],
            'remark'     => (string) $row['description'],
            'status'     => (int) $row['status'] === 1 ? 'enabled' : 'disabled',
            // 链接检测结果：ok 正常 / invalid 已失效 / unknown 无法确认 / unchecked 未检测
            'link_state' => link_state_api((int) ($row['check_state'] ?? 0)),
            'link_checked_at' => (string) ($row['check_at'] ?? ''),
            'views'      => (int) $row['views'],
            'created_at' => (string) $row['created_at'],
        ]);
        break;

    /* ---------- 修改短链 ---------- */
    case 'update':
        $code = trim((string) ($in['code'] ?? ''));
        if ($code === '') {
            api_out(1003, '缺少 code 参数');
        }
        $row = db_row('SELECT * FROM hl_resources WHERE code = ? AND user_id = ? LIMIT 1', [$code, $uid]);
        if (!$row) {
            api_out(1003, '短链不存在');
        }

        $sets   = [];
        $params = [];

        if (isset($in['url']) && trim((string) $in['url']) !== '') {
            $newUrl = trim((string) $in['url']);
            if (!preg_match('#^https?://#i', $newUrl)) {
                api_out(1003, 'url 格式不正确');
            }
            $sets[]   = 'share_url = ?';
            $params[] = $newUrl;
            $sets[]   = 'netdisk = ?';
            $params[] = detect_netdisk($newUrl);
        }
        if (isset($in['name']) && trim((string) $in['name']) !== '') {
            $sets[]   = 'title = ?';
            $params[] = mb_substr(trim((string) $in['name']), 0, 120);
        }
        if (isset($in['remark'])) {
            $sets[]   = 'description = ?';
            $params[] = mb_substr(trim((string) $in['remark']), 0, 200);
        }
        if (isset($in['status'])) {
            $sets[]   = 'status = ?';
            $params[] = ((string) $in['status'] === '0' || (string) $in['status'] === 'disabled') ? 0 : 1;
        }

        if (!$sets) {
            api_out(1003, '没有需要修改的字段');
        }

        $sets[]   = 'updated_at = ?';
        $params[] = date('Y-m-d H:i:s');
        $params[] = (int) $row['id'];
        db_exec('UPDATE hl_resources SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
        // 换了目标地址：清掉旧的失效标记，等下一批检测重新确认
        if (isset($newUrl) && trim((string) $row['share_url']) !== $newUrl) {
            link_reset_state((int) $row['id']);
        }

        api_out(0, 'ok', [
            'short_url'  => short_link($code),
            'short_code' => $code,
        ]);
        break;

    /* ---------- 查询统计 ---------- */
    case 'statistics':
        $totalViews = (int) db_value('SELECT COALESCE(SUM(views),0) FROM hl_resources WHERE user_id = ?', [$uid], 0);
        $todayViews = (int) db_value(
            'SELECT COUNT(*) FROM hl_visits v JOIN hl_resources r ON r.id = v.resource_id WHERE r.user_id = ? AND SUBSTR(v.created_at,1,10) = ?',
            [$uid, date('Y-m-d')],
            0
        );
        $days = [];
        foreach (db_all(
            'SELECT SUBSTR(v.created_at,1,10) AS d, COUNT(*) AS c FROM hl_visits v JOIN hl_resources r ON r.id = v.resource_id
              WHERE r.user_id = ? AND v.created_at >= ? GROUP BY SUBSTR(v.created_at,1,10) ORDER BY d DESC',
            [$uid, date('Y-m-d 00:00:00', strtotime('-6 day'))]
        ) as $row) {
            $days[] = ['date' => $row['d'], 'views' => (int) $row['c']];
        }

        api_out(0, 'ok', [
            'links'       => user_link_count($uid),
            'total_views' => $totalViews,
            'today_views' => $todayViews,
            'quota'       => user_quota_unlimited($user) ? -1 : (int) $user['quota'],
            'daily'       => $days,
        ]);
        break;

    default:
        api_out(1003, '未知接口：' . $action);
}
