<?php
/**
 * 安装向导
 *
 * 只负责「首次安装」。安装完成后会写入 install/install.lock，
 * 此后本文件一律返回 403 —— 升级改到后台「系统升级」页面执行。
 *
 * 需要重装：手动删除 install/install.lock 后再访问本页。
 */
require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/config_writer.php';

/* ============================================================
 * 安装锁：有锁就拒绝访问
 * ========================================================== */
if (install_lock_exists()) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    $lockPath = str_replace(HL_ROOT, '', install_lock_file());
    $lock     = install_lock_read();
    echo '<!doctype html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>403 · 安装已完成</title><style>'
        . 'body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f4f6fb;'
        . 'font-family:-apple-system,BlinkMacSystemFont,"微软雅黑",sans-serif;color:#1f2430;padding:24px}'
        . '.box{max-width:560px;background:#fff;border:1px solid #e5e9f2;border-radius:18px;'
        . 'padding:32px 30px;box-shadow:0 12px 40px rgba(13,83,255,.08)}'
        . 'h1{font-size:20px;margin:0 0 12px;display:flex;align-items:center;gap:10px}'
        . 'h1 b{width:28px;height:28px;border-radius:8px;background:#e0322b;color:#fff;display:grid;'
        . 'place-items:center;font-size:15px;flex:0 0 28px}'
        . 'p{font-size:14px;line-height:1.9;color:#4d5561;margin:0 0 12px}'
        . 'code{background:#f5f7fb;border:1px solid #e5e9f2;border-radius:6px;padding:1px 6px;font-size:13px}'
        . '.meta{background:#fbfcfe;border:1px solid #eef1f7;border-radius:10px;padding:12px 14px;'
        . 'font-size:12.5px;color:#7b8492;line-height:1.9;margin:16px 0}'
        . 'a{color:#0d53ff}</style></head><body><div class="box">'
        . '<h1><b>!</b>安装程序已锁定</h1>'
        . '<p>本站已完成安装，安装向导不再对外开放。</p>'
        . '<div class="meta">锁文件：<code>' . e($lockPath) . '</code>'
        . (!empty($lock['locked_at']) ? '<br>安装时间：' . e((string) $lock['locked_at']) : '')
        . (!empty($lock['version']) ? '<br>安装版本：' . e((string) $lock['version']) : '')
        . '</div>'
        . '<p>需要升级？请登录后台，进入 <b>系统升级</b> 页面执行。</p>'
        . '<p style="color:#8a6516">确实需要重装：删除 <code>' . e($lockPath) . '</code> 后再刷新本页。'
        . '（删除锁文件不会影响站点运行，只是重新开放安装向导）</p>'
        . '</div></body></html>';
    exit;
}

/* ============================================================
 * 环境检查
 * ========================================================== */
$dbCfg  = config('db');
$driver = (string) $dbCfg['driver'];

$steps   = [];
$steps[] = ['PHP 版本 ≥ 7.4', version_compare(PHP_VERSION, '7.4.0', '>='), PHP_VERSION];
$steps[] = ['PDO 扩展', extension_loaded('pdo'), extension_loaded('pdo') ? '已启用' : '未启用'];
$steps[] = ['mbstring 扩展', extension_loaded('mbstring'), extension_loaded('mbstring') ? '已启用' : '未启用'];
$steps[] = ['openssl 扩展', extension_loaded('openssl'), extension_loaded('openssl') ? '已启用' : '未启用'];
$pdoExt  = $driver === 'mysql' ? 'pdo_mysql' : 'pdo_sqlite';
$steps[] = [$pdoExt . ' 扩展', extension_loaded($pdoExt), extension_loaded($pdoExt) ? '已启用' : '未启用'];
$cfgWritable = is_writable(HL_ROOT . '/config.php') || is_writable(HL_ROOT);
$steps[] = ['config.php 可写', $cfgWritable, $cfgWritable ? '可写' : '不可写（需目录可写以生成配置）'];

$envOk = true;
foreach ($steps as $s) {
    if (!$s[1]) { $envOk = false; }
}

/* ============================================================
 * 数据库连接检测
 * ========================================================== */
$dbOk   = false;
$dbMsg  = '';
$dbHint = '';
try {
    db();
    $dbOk  = true;
    $dbMsg = '连接成功';
} catch (Throwable $e) {
    $dbMsg = $e->getMessage();
    if (stripos($dbMsg, '1045') !== false || stripos($dbMsg, 'Access denied') !== false) {
        $dbHint = '账号或密码不正确 —— 请在下方填写主机面板「数据库」页面里的账号密码。';
    } elseif (stripos($dbMsg, '1049') !== false || stripos($dbMsg, 'Unknown database') !== false) {
        $dbHint = '数据库不存在 —— 请在主机面板新建同名数据库，或在下方直接填写后保存。';
    } elseif (stripos($dbMsg, '2002') !== false || stripos($dbMsg, 'Connection refused') !== false) {
        $dbHint = '连不上数据库服务 —— 主机地址一般填 localhost 或 127.0.0.1，端口 3306。';
    }
}

/* ============================================================
 * 状态判定
 * ========================================================== */
$isInstalled = false;
$adminCount  = 0;
$resCount    = 0;
$installedAt = '';
$dbVer       = 0;
$latest      = hl_latest_version();
$needUpgrade = false;
$canUpgrade  = false;

$locked   = install_lock_exists();
$lockInfo = install_lock_read();

if ($dbOk) {
    try {
        // 先只读版本，绝不自动迁移：
        // 已安装的站点必须由用户点「立即升级」才执行，否则强制升级永远不会触发。
        $dbVer = hl_db_version(db());
        $flag  = db_value("SELECT v FROM hl_settings WHERE k = 'installed'");
        $isInstalled = $flag !== null && $flag !== false && $flag !== '';

        if (!$isInstalled) {
            // 全新安装：建表
            run_migrations(db(), $driver);
            $dbVer = hl_db_version(db());
        }

        $adminCount  = (int) db_value('SELECT COUNT(*) FROM hl_admins', [], 0);
        $resCount    = (int) db_value('SELECT COUNT(*) FROM hl_resources', [], 0);
        $installedAt = (string) setting('installed_at', '');

        $codeVer     = hl_code_version(db());
        $needDb      = $dbVer < $latest;
        $needCode    = $isInstalled && $codeVer !== '' && $codeVer !== HL_VERSION;
        $needUpgrade = $isInstalled && ($needDb || $needCode);
        $canUpgrade  = $needUpgrade;
    } catch (Throwable $e) {
        $dbOk  = false;
        $dbMsg = $e->getMessage();
    }
}

/* ============================================================
 * 表单处理
 * ========================================================== */
$form = [
    'host'     => (string) ($dbCfg['host'] ?? '127.0.0.1'),
    'port'     => (int) ($dbCfg['port'] ?? 3306),
    'database' => (string) ($dbCfg['database'] ?? ''),
    'username' => (string) ($dbCfg['username'] ?? ''),
];
$notice     = '';
$noticeType = 'ok';
$snippet    = '';

/* ---------- 1) 保存数据库配置（仅未连接时） ---------- */
if (!$dbOk && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_db'])) {
    if (!csrf_verify()) {
        $notice     = '页面已过期，请重新提交。';
        $noticeType = 'err';
    } else {
        $form['host']     = trim((string) ($_POST['host'] ?? ''));
        $form['port']     = (int) ($_POST['port'] ?? 3306);
        $form['database'] = trim((string) ($_POST['database'] ?? ''));
        $form['username'] = trim((string) ($_POST['username'] ?? ''));
        $pwd              = (string) ($_POST['password'] ?? '');
        $pwdToUse         = $pwd !== '' ? $pwd : (string) ($dbCfg['password'] ?? '');

        if ($form['host'] === '' || $form['database'] === '' || $form['username'] === '') {
            $notice     = '数据库主机、数据库名、用户名不能为空。';
            $noticeType = 'err';
        } elseif ($form['port'] <= 0 || $form['port'] > 65535) {
            $notice     = '端口不合法。';
            $noticeType = 'err';
        } else {
            $test = hl_test_db($form + ['password' => $pwdToUse]);
            if (!$test['ok']) {
                $notice     = '连接失败：' . $test['msg'];
                $noticeType = 'err';
            } else {
                $save = hl_patch_db_config($form, $pwd !== '' ? $pwd : null);
                if ($save['ok']) {
                    header('Location: install.php?saved=1');
                    exit;
                }
                $notice     = $save['msg'];
                $noticeType = 'err';
                $snippet    = $save['snippet'] ?? '';
            }
        }
    }
}

/* ---------- 2) 执行安装（设置管理员账号） ---------- */
if ($dbOk && !$isInstalled && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_install'])) {
    if (!csrf_verify()) {
        $notice     = '页面已过期，请重新提交。';
        $noticeType = 'err';
    } else {
        $adminUser = trim((string) ($_POST['admin_user'] ?? ''));
        $adminPass = (string) ($_POST['admin_pass'] ?? '');
        $adminPass2 = (string) ($_POST['admin_pass2'] ?? '');
        $siteName  = trim((string) ($_POST['site_name'] ?? ''));
        $aliasIn   = trim((string) ($_POST['admin_alias'] ?? ''), '/ ');
        $withDemo  = (int) ($_POST['with_demo'] ?? 0) === 1;

        if (!preg_match('/^[A-Za-z0-9_.@-]{3,40}$/', $adminUser)) {
            $notice = '管理员账号需 3~40 位，仅限字母、数字及 _ . @ -';
            $noticeType = 'err';
        } elseif (mb_strlen($adminPass) < 8) {
            $notice = '管理员密码至少 8 位。';
            $noticeType = 'err';
        } elseif ($adminPass !== $adminPass2) {
            $notice = '两次输入的管理员密码不一致。';
            $noticeType = 'err';
        } elseif ($aliasIn !== '' && !preg_match('/^[A-Za-z0-9_\-]{2,32}$/', $aliasIn)) {
            $notice = '后台入口只能用 2~32 位字母、数字、下划线或短横线。';
            $noticeType = 'err';
        } elseif ($aliasIn !== '' && in_array(strtolower($aliasIn), ['admin', 'user', 'api', 'assets', 'install', 'search', 'terms', 'privacy', 'complaint', 'templates', 'lib'], true)) {
            $notice = '「' . $aliasIn . '」是系统保留路径，请换一个。';
            $noticeType = 'err';
        } else {
            try {
                // 清掉可能的默认 admin，写入用户指定的账号
                db_exec('DELETE FROM hl_admins', []);
                db_exec(
                    'INSERT INTO hl_admins (username, password_hash, last_login_at, last_login_ip, created_at) VALUES (?, ?, NULL, ?, ?)',
                    [$adminUser, password_hash($adminPass, PASSWORD_DEFAULT), '', date('Y-m-d H:i:s')]
                );

                if ($siteName !== '') {
                    set_setting('name', $siteName);
                }
                if ($aliasIn !== '') {
                    set_setting('admin_alias', $aliasIn);
                }
                if ($withDemo) {
                    seed_demo_resources(db());
                }

                set_setting('installed', '1');
                set_setting('installed_at', date('Y-m-d H:i:s'));
                hl_set_db_version(db(), $latest);
                hl_set_code_version(db(), HL_VERSION);

                $locked = install_lock_write(['admin' => $adminUser]);

                $notice     = '安装完成！请用刚设置的账号登录后台。'
                    . ($locked ? '（已生成 install/install.lock 锁文件，安装程序已锁定）' : '');
                $noticeType = 'ok';
                $isInstalled = true;
                $adminCount  = 1;
                $resCount    = (int) db_value('SELECT COUNT(*) FROM hl_resources', [], 0);
                $installedAt = date('Y-m-d H:i:s');
            } catch (Throwable $e) {
                $notice     = '安装失败：' . $e->getMessage();
                $noticeType = 'err';
            }
        }
    }
}

if (isset($_GET['saved'])) {
    $notice     = '数据库配置已写入 config.php，以下是重新检测的结果。';
    $noticeType = 'ok';
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>安装向导 · 网盘短链助手</title>
<meta name="robots" content="noindex,nofollow">
<style>
*,*::before,*::after{box-sizing:border-box}
body{margin:0;background:#f4f6fb;color:#1f2430;font-size:14px;line-height:1.7;
  font-family:-apple-system,BlinkMacSystemFont,"微软雅黑","Segoe UI",Roboto,Arial,sans-serif}
.wrap{max-width:780px;margin:0 auto;padding:44px 20px 80px}
h1{font-size:22px;margin:0 0 6px;display:flex;align-items:center;gap:10px}
h1 i{width:32px;height:32px;border-radius:9px;background:#0d53ff;color:#fff;display:grid;
  place-items:center;font-style:normal;font-size:13px;font-weight:800}
.sub{color:#7b8492;margin:0 0 24px}
.card{background:#fff;border:1px solid #e5e9f2;border-radius:16px;padding:8px 22px;margin-bottom:16px}
.card.pad{padding:22px}
.row{display:flex;align-items:center;gap:12px;padding:12px 0;border-bottom:1px solid #eef1f7}
.row:last-child{border-bottom:0}
.row .name{flex:1}
.row .val{color:#7b8492;font-size:13px;max-width:58%;text-align:right;word-break:break-all}
.dot{width:8px;height:8px;border-radius:50%;flex:0 0 8px}
.dot.ok{background:#0a8f4d}.dot.no{background:#e0322b}
.box{border-radius:12px;padding:14px 16px;font-size:13px;margin-bottom:16px;border:1px solid}
.box.ok{background:#f0fbf4;border-color:#c6ecd6;color:#0a7a44}
.box.err{background:#fff5f5;border-color:#f6d0cd;color:#c22a24}
.box.warn{background:#fffaef;border-color:#f3e2bd;color:#8a6516}
.btn{display:inline-flex;align-items:center;height:38px;padding:0 18px;border-radius:9px;border:0;
  background:#0d53ff;color:#fff;text-decoration:none;font-size:14px;font-weight:600;margin-right:8px;
  font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:#39404d;border:1px solid #e5e9f2}
.btn.danger{background:#fff;color:#c22a24;border:1px solid #f6d0cd}
.btn:disabled{opacity:.5;cursor:not-allowed}
code{background:#f5f7fb;border:1px solid #e5e9f2;border-radius:6px;padding:1px 6px;font-size:13px}
pre{background:#fbfcfe;border:1px solid #eef1f7;border-radius:10px;padding:12px;font-size:12px;
  overflow:auto;color:#4d5561;white-space:pre-wrap;word-break:break-all}
h2{font-size:15px;margin:0 0 16px}
h2:not(:first-child){margin-top:24px}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}
.field{margin-bottom:14px}
.field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
.field .hint{color:#9aa2ae;font-size:12px;font-weight:400;margin-left:6px}
.field input{width:100%;border:1px solid #e5e9f2;border-radius:9px;padding:9px 12px;font-size:14px;
  font-family:inherit;color:#1f2430;outline:none;transition:.15s;background:#fff}
.field input:focus{border-color:#0d53ff;box-shadow:0 0 0 3px rgba(13,83,255,.08)}
.check{display:flex;align-items:flex-start;gap:8px;font-size:13px;margin:2px 0 16px}
.check input{margin-top:4px}
.step-tag{display:inline-block;font-size:11px;font-weight:700;padding:1px 8px;border-radius:999px;
  background:#eef3ff;color:#0d53ff;margin-left:8px;vertical-align:middle}
.ver-badge{display:inline-block;font-size:12px;font-weight:700;padding:2px 9px;border-radius:6px;
  background:#eef3ff;border:1px solid #d3e2ff;color:#0d53ff}
@media (max-width:640px){.grid{grid-template-columns:1fr}}
</style>
</head>
<body>
<div class="wrap">
  <h1><i>HL</i>安装向导</h1>
  <p class="sub">网盘短链助手 · PHP + <?= e(strtoupper($driver)) ?></p>

  <?php if ($notice !== ''): ?>
    <div class="box <?= $noticeType === 'err' ? 'err' : 'ok' ?>"><?= e($notice) ?></div>
  <?php endif; ?>

  <div class="card">
    <?php foreach ($steps as $s): ?>
    <div class="row">
      <span class="dot <?= $s[1] ? 'ok' : 'no' ?>"></span>
      <span class="name"><?= e($s[0]) ?></span>
      <span class="val"><?= e($s[2]) ?></span>
    </div>
    <?php endforeach; ?>
    <div class="row">
      <span class="dot <?= $dbOk ? 'ok' : 'no' ?>"></span>
      <span class="name">数据库连接（<?= e($driver) ?>）</span>
      <span class="val"><?= e($dbMsg) ?></span>
    </div>
  </div>

<?php if (!$dbOk): ?>
  <!-- ============ 状态 A：数据库连不上 ============ -->
  <form class="card pad" method="post" autocomplete="off">
    <h2>填写数据库信息</h2>
    <?php if ($dbHint !== ''): ?><div class="box err"><?= e($dbHint) ?></div><?php endif; ?>
    <div class="box warn">
      数据库信息在主机控制面板的「数据库」页面查看（宝塔：数据库 → 添加数据库）。
      多数虚拟主机的主机地址是 <code>localhost</code>，端口 <code>3306</code>；库名和用户名常带账号前缀，请完整复制。
    </div>
    <?= csrf_field() ?>
    <div class="grid">
      <div class="field"><label for="host">数据库主机</label>
        <input id="host" name="host" type="text" value="<?= e($form['host']) ?>" placeholder="localhost"></div>
      <div class="field"><label for="port">端口</label>
        <input id="port" name="port" type="number" value="<?= e($form['port']) ?>" placeholder="3306"></div>
      <div class="field"><label for="database">数据库名</label>
        <input id="database" name="database" type="text" value="<?= e($form['database']) ?>" placeholder="holdlinks"></div>
      <div class="field"><label for="username">用户名</label>
        <input id="username" name="username" type="text" value="<?= e($form['username']) ?>" placeholder="holdlinks"></div>
      <div class="field" style="grid-column:1/-1">
        <label for="password">密码 <span class="hint">留空表示不修改现有密码</span></label>
        <input id="password" name="password" type="password" value="" placeholder="留空则保持 config.php 中已有密码">
      </div>
    </div>
    <button class="btn" type="submit" name="save_db" value="1">测试连接并保存</button>
  </form>

  <?php if ($snippet !== ''): ?>
    <div class="card pad"><h2>请手动修改 config.php 的 db 段</h2><pre><?= e($snippet) ?></pre></div>
  <?php endif; ?>

<?php elseif (!$isInstalled && $locked): ?>
  <!-- ============ 状态 B0：锁存在但数据库未安装 ============ -->
  <div class="box err">
    <b>检测到安装锁，但数据库尚未安装。</b><br>
    锁文件：<code><?= e(str_replace(HL_ROOT, '', install_lock_file())) ?></code>
    <?php if (!empty($lockInfo['locked_at'])): ?>
      （生成于 <?= e((string) $lockInfo['locked_at']) ?>）
    <?php endif; ?>
    <br>这通常是因为数据库被清空或换了数据库。请先确认下面两点，再决定是否重装。
  </div>
  <div class="box warn">
    重装会重新建表并创建管理员账号，<b>数据库里已有的数据不会被自动迁移</b>。
    如果只是想找回数据，请先恢复数据库备份，而不是重装。
  </div>
  <form class="card pad" method="post">
    <?= csrf_field() ?>
    <h2 style="margin-top:0">解除锁定并重新安装</h2>
    <label class="check">
      <input type="checkbox" name="confirm_clear" value="yes">
      <span>我确认要删除锁文件并重新安装（数据库现有数据将保持不变）</span>
    </label>
    <button class="btn danger" type="submit" name="clear_lock" value="1">删除锁文件</button>
  </form>

<?php elseif (!$isInstalled): ?>
  <!-- ============ 状态 B：全新安装 ============ -->
  <div class="box warn">
    数据库已连接，但还没完成安装。设置管理员账号后即可开始使用。
  </div>

  <form class="card pad" method="post" autocomplete="off">
    <?= csrf_field() ?>
    <h2>第 1 步 · 站点信息</h2>
    <div class="field">
      <label for="site_name">站点名称</label>
      <input id="site_name" name="site_name" type="text" value="网盘短链助手" maxlength="40"
             placeholder="网盘短链助手">
    </div>

    <h2>第 2 步 · 后台入口（选填）</h2>
    <div class="box warn" style="margin-bottom:16px">
      留空则后台地址为 <code>/admin/login.php</code>；
      填写后（如 <code>mypanel</code>），后台会整体迁移到 <code>/mypanel/</code>，原 <code>/admin/</code> 自动隐藏。
    </div>
    <div class="field">
      <label for="admin_alias">后台访问入口 <span class="hint">2~32 位字母、数字、下划线或短横线</span></label>
      <input id="admin_alias" name="admin_alias" type="text" maxlength="32" value=""
             placeholder="留空使用默认 /admin/login.php">
    </div>

    <h2>第 3 步 · 管理员账号</h2>
    <div class="box warn" style="margin-bottom:16px">
      这是登录后台 <code>/admin/login.php</code> 的账号，请务必记牢。
    </div>
    <div class="grid">
      <div class="field" style="grid-column:1/-1">
        <label for="admin_user">管理员账号</label>
        <input id="admin_user" name="admin_user" type="text" required minlength="3" maxlength="40"
               value="admin" placeholder="3~40 位字母、数字或 _ . @ -">
      </div>
      <div class="field">
        <label for="admin_pass">登录密码 <span class="hint">至少 8 位</span></label>
        <input id="admin_pass" name="admin_pass" type="password" required minlength="8" autocomplete="new-password">
      </div>
      <div class="field">
        <label for="admin_pass2">确认密码</label>
        <input id="admin_pass2" name="admin_pass2" type="password" required minlength="8" autocomplete="new-password">
      </div>
    </div>

    <h2>第 4 步 · 示例数据（可选）</h2>
    <label class="check">
      <input type="checkbox" name="with_demo" value="1">
      <span>导入 2 条示例短链（便于先看效果，正式使用前可一键清理）</span>
    </label>

    <button class="btn" type="submit" name="do_install" value="1">开始安装</button>
  </form>

<?php else: ?>
  <!-- ============ 已安装（锁缺失的异常情况） ============ -->
  <div class="box err">
    <b>本站已完成安装，但安装锁文件不存在。</b><br>
    这通常是因为锁文件被手动删除，或从旧版本升级上来。
  </div>
  <div class="box warn">
    安装向导不会重复执行，避免误操作清空数据。<br>
    请登录后台进入「系统升级」页面，那里可以一键补写安装锁、执行结构升级。
  </div>
  <p>
    <a class="btn" href="<?= e(base_path()) ?>/admin/login.php">进入后台</a>
    <a class="btn ghost" href="<?= e(base_path()) ?>/">查看前台</a>
  </p>
<?php endif; ?>
</div>
</body>
</html>
