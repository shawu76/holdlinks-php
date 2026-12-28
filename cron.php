<?php
/**
 * 定时任务入口：检测到期的短链目标是否失效
 *
 * 两种用法（任选其一，建议每 10 分钟一次）：
 *   宝塔「计划任务 → 访问 URL」，或系统 crontab + curl：
 *     https://你的域名/cron.php?key=后台「站点设置 → 失效检测」里的密钥
 *   有服务器终端的话，宝塔「计划任务 → Shell 脚本」也可以直接跑（不需要密钥）：
 *     php /网站根目录/cron.php
 *
 * 密钥错误返回 403；站点未安装、或数据库结构没升级到最新时返回 503。
 * 正常返回 JSON，例如 {"success":true,"checked":20,"alive":18,"dead":1,"unknown":1,"left":0,"elapsed":12}
 */
require __DIR__ . '/lib/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function cron_out(int $http, array $data): void
{
    http_response_code($http);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/* ---------- 鉴权：命令行直接运行不需要密钥，走 URL 必须带 ---------- */
if (PHP_SAPI !== 'cli') {
    $key    = trim((string) ($_GET['key'] ?? ''));
    $stored = cron_key(false);
    if ($stored === '' || $key === '' || !hash_equals($stored, $key)) {
        cron_out(403, ['success' => false, 'message' => '密钥错误，请到后台「站点设置 → 失效检测」查看定时任务地址']);
    }
}

/* ---------- 状态检查（不走 hl_guard_system：定时任务要的是 JSON，不是跳转） ---------- */
try {
    $installed = (string) setting('installed', '');
    $dbVer     = hl_db_version(db());
} catch (Throwable $e) {
    cron_out(503, ['success' => false, 'message' => '数据库连接失败']);
}
if ($installed === '') {
    cron_out(503, ['success' => false, 'message' => '站点尚未安装']);
}
if ($dbVer < hl_latest_version()) {
    cron_out(503, ['success' => false, 'message' => '数据库结构需要升级（v' . $dbVer . ' → v' . hl_latest_version() . '），请先在后台完成升级']);
}

if (!link_check_enabled()) {
    cron_out(200, ['success' => true, 'skipped' => 'disabled', 'message' => '失效检测已在后台关闭']);
}

/* 计划任务配得太密时别重复请求网盘：两次触发至少间隔 30 秒 */
$last = (string) setting('link_check_last', '');
if (PHP_SAPI !== 'cli' && $last !== '' && time() - ((int) strtotime($last)) < 30) {
    cron_out(200, ['success' => true, 'skipped' => 'too_frequent', 'last_run' => $last]);
}

@ignore_user_abort(true);
@set_time_limit(300);
// bootstrap 开了 session，长时间跑之前先释放
if (session_status() === PHP_SESSION_ACTIVE) {
    @session_write_close();
}

// 定时任务一次多检一些：没配访客触发的站点也能在一天内把所有链接过一遍
$limit = (int) ($_GET['limit'] ?? 0);
if ($limit < 1) {
    $limit = link_check_batch() * 10;
}
link_check_touch();
$r = link_check_run($limit, 120);

cron_out(200, [
    'success' => true,
    'checked' => (int) $r['checked'],
    'alive'   => (int) $r['ok'],
    'dead'    => (int) $r['dead'],
    'unknown' => (int) $r['unknown'],
    'left'    => (int) $r['left'],
    'elapsed' => (int) $r['elapsed'],
]);
