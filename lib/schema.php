<?php
/**
 * 安装与初始化
 *
 * 表结构定义全部在 lib/migrate.php（版本化迁移），这里只负责：
 *  1) 首次安装时把库跑起来；
 *  2) 每次请求检查数据库版本，落后于代码就自动升级；
 *  3) 首次运行写入默认管理员与示例资源。
 */

/**
 * 建表 + 自动升级 + 首次运行写入默认数据
 */
function ensure_schema(PDO $pdo, string $driver): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    // 只在「未安装」时建表。
    // 已安装的站点绝不在这里自动迁移 —— 否则数据库一被访问就悄悄升完级，
    // 「换包后必须手动完成升级」的强制机制会被绕过。
    try {
        $flag = $pdo->query("SELECT v FROM hl_settings WHERE k = 'installed'")->fetchColumn();
    } catch (Throwable $e) {
        $flag = false; // 表还不存在
    }
    if ($flag !== false && (string) $flag !== '') {
        return;
    }

    run_migrations($pdo, $driver);

    // 2) 不自动标记「已安装」：由 install.php 显式写入 installed
}

/* ============================================================
 * 安装锁文件
 *
 * 安装完成后在 install/install.lock 写入指纹，
 * 用于阻止其他人再次进入安装向导（以及误触重装清空数据）。
 * 目录不可写时退回站点根目录的 install.lock。
 * ========================================================== */

function install_lock_file(): string
{
    $preferred = HL_ROOT . '/install/install.lock';
    $fallback  = HL_ROOT . '/install.lock';

    if (is_file($preferred)) {
        return $preferred;
    }
    if (is_file($fallback)) {
        return $fallback;
    }
    // 都不存在：优先写 install 目录
    if (is_dir(HL_ROOT . '/install') && is_writable(HL_ROOT . '/install')) {
        return $preferred;
    }
    return $fallback;
}

function install_lock_exists(): bool
{
    return is_file(install_lock_file());
}

/** 写入锁文件，返回是否成功 */
function install_lock_write(array $extra = []): bool
{
    $file = install_lock_file();
    $payload = array_merge([
        'locked_at'  => date('Y-m-d H:i:s'),
        'version'    => defined('HL_VERSION') ? HL_VERSION : '',
        'build'      => defined('HL_BUILD') ? HL_BUILD : '',
        'db_version' => hl_latest_version(),
        'host'       => (string) ($_SERVER['HTTP_HOST'] ?? ''),
    ], $extra);

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $ok = @file_put_contents($file, $json . "\n", LOCK_EX) !== false;
    if ($ok) {
        @chmod($file, 0644);
    }
    return $ok;
}

function install_lock_clear(): bool
{
    $file = install_lock_file();
    return is_file($file) ? @unlink($file) : true;
}

/** 读取锁文件内容（损坏时返回空数组） */
function install_lock_read(): array
{
    $file = install_lock_file();
    if (!is_file($file)) {
        return [];
    }
    $raw = (string) @file_get_contents($file);
    $arr = json_decode($raw, true);
    return is_array($arr) ? $arr : [];
}

/**
 * 写入示例资源（仅在安装时勾选「导入示例数据」才调用）
 */
function seed_demo_resources(PDO $pdo): int
{
    $now  = date('Y-m-d H:i:s');
    $demo = [
        ['demo01', '示例资源 · 4K 风景壁纸合集 (2026)', 'quark', 'https://pan.quark.cn/s/000000000000', '把这条示例改成你的真实资源即可，短码可自定义，修改分享链接后原短链依然有效。'],
        ['demo02', '示例资源 · 公开课视频课程合集', 'baidu', 'https://pan.baidu.com/s/1xxxxxxxxxx', '支持夸克网盘、百度网盘、迅雷云盘三种落地页皮肤。'],
    ];
    $st = $pdo->prepare('INSERT INTO hl_resources (code, title, netdisk, share_url, description, accent, page_bg, status, views, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, ?, ?)');
    $n = 0;
    foreach ($demo as $d) {
        if (db_value('SELECT id FROM hl_resources WHERE code = ?', [$d[0]])) {
            continue;
        }
        $st->execute([$d[0], $d[1], $d[2], $d[3], $d[4], '', '', $now, $now]);
        $n++;
    }
    return $n;
}

/**
 * 清理示例数据
 */
function purge_demo_resources(PDO $pdo): int
{
    $codes = ['demo01', 'demo02'];
    $n = 0;
    foreach ($codes as $c) {
        $row = db_row('SELECT id FROM hl_resources WHERE code = ?', [$c]);
        if (!$row) {
            continue;
        }
        db_exec('DELETE FROM hl_visits WHERE resource_id = ?', [(int) $row['id']]);
        db_exec('DELETE FROM hl_resources WHERE id = ?', [(int) $row['id']]);
        $n++;
    }
    return $n;
}

/**
 * 写入默认管理员
 */
function bootstrap_defaults(PDO $pdo): void
{
    $now = date('Y-m-d H:i:s');

    // 只在没有任何管理员时建一个默认账号；正式安装时由安装页写入用户指定的账号
    $hasAdmin = (int) $pdo->query('SELECT COUNT(*) FROM hl_admins')->fetchColumn();
    if ($hasAdmin === 0) {
        $user = (string) config('admin.username', 'admin');
        $pass = (string) config('admin.password', 'admin888');
        $st = $pdo->prepare('INSERT INTO hl_admins (username, password_hash, last_login_at, last_login_ip, created_at) VALUES (?, ?, ?, ?, ?)');
        $st->execute([$user, password_hash($pass, PASSWORD_DEFAULT), null, '', $now]);
    }

    // 不再自动写入示例资源，避免正式站点出现 demo 数据
}
