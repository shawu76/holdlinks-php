<?php
require __DIR__ . '/_auth.php';
require_admin();

$fields = [
    'name'          => ['站点名称', '显示在标题、页脚与后台'],
    'short_domain'  => ['短链域名', '如 https://s.example.com，留空自动使用当前域名'],
    'icp'           => ['ICP 备案号', '留空则不显示'],
    'home_url'      => ['首页地址', '页脚「首页」链接'],
    'search_url'    => ['资源搜索地址', '页脚「资源搜索」链接'],
    'terms_url'     => ['用户协议地址', ''],
    'privacy_url'   => ['隐私政策地址', ''],
    'complaint_url' => ['侵权投诉地址', ''],
    'admin_alias'   => ['后台访问入口', '自定义别名，留空则使用 /admin/login.php'],
    'admin_path'    => ['后台目录名', '默认 admin'],
];

// 用户中心相关（数值型）
$userFields = [
    'default_quota' => ['注册赠送额度', '新用户注册时赠送的短链条数', 5],
    'ref_bonus'     => ['邀请奖励额度', '好友通过邀请链接注册后，双方各得多少条', 2],
];

// 开关（1 开 / 0 关）
$switchFields = [
    'allow_register'  => ['开放注册', '关闭后前台不能自助注册，只能由后台「用户管理」建号', 1],
    'show_ref'        => ['邀请按钮', '关闭后个人资料页隐藏「推荐有礼」卡片与「邀请获取」入口', 1],
    'mobile_redirect' => ['移动端自动跳转', '手机访问短链时直接 302 跳到网盘分享地址（电脑端仍显示扫码引导页）', 1],
    'auto_fetch_title' => ['自动获取资源名称', '创建短链时若识别不到名称，自动去网盘抓取（夸克/百度可抓，迅雷需人工填写）', 1],
];

// 极验 V4（文本型）
$captchaFields = [
    'geetest_on'  => ['启用极验验证', '填 1 启用，填 0 关闭（默认开，填好下面两项即生效）', '1'],
    'geetest_id'  => ['captcha_id', '极验后台 → 行为验证 4.0 → 应用信息里的 ID', ''],
    'geetest_key' => ['captcha_key', '同上页面的 Key，仅服务端使用，不会输出到前端', ''],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
    } else {
        $action = (string) ($_POST['action'] ?? 'site');

        if ($action === 'site') {
            // 后台别名：只允许字母数字下划线短横线，且不能和保留路径冲突
            $aliasRaw = trim((string) ($_POST['admin_alias'] ?? ''), '/ ');
            $aliasErr = '';
            if ($aliasRaw !== '') {
                if (!preg_match('/^[A-Za-z0-9_\-]{2,32}$/', $aliasRaw)) {
                    $aliasErr = '后台入口只能用 2~32 位字母、数字、下划线或短横线。';
                } elseif (in_array(strtolower($aliasRaw), ['admin', 'user', 'api', 'assets', 'install', 'search', 'terms', 'privacy', 'complaint', 'templates', 'lib'], true)) {
                    $aliasErr = '「' . $aliasRaw . '」是系统保留路径，请换一个。';
                }
            }
            $_POST['admin_alias'] = $aliasRaw;

            foreach ($fields as $key => $meta) {
                if ($key === 'admin_alias' && $aliasErr !== '') {
                    continue; // 非法别名不写入
                }
                set_setting($key, trim((string) ($_POST[$key] ?? '')));
            }
            foreach ($userFields as $key => $meta) {
                set_setting($key, (string) max(0, (int) ($_POST[$key] ?? 0)));
            }
            foreach ($switchFields as $key => $meta) {
                set_setting($key, (string) ((int) ($_POST[$key] ?? 0) === 1 ? 1 : 0));
            }
            foreach ($captchaFields as $key => $meta) {
                set_setting($key, trim((string) ($_POST[$key] ?? '')));
            }
            if (!empty($aliasErr)) {
                flash($aliasErr, 'err');
            } elseif ($aliasRaw !== '') {
                flash('已保存。新的后台地址：' . site_origin() . base_path() . '/' . $aliasRaw . '/（原 /admin/ 已隐藏）');
            } else {
                flash('已保存。后台地址恢复为默认的 /admin/login.php');
            }
        } elseif ($action === 'upgrade') {
            $r = run_migrations(db(), (string) config('db.driver'), true);
            if ($r['errors']) {
                flash('升级中断：' . implode('；', $r['errors']), 'err');
            } elseif ($r['applied']) {
                flash('数据库已升级到 v' . $r['to'] . '，本次执行 ' . count($r['applied']) . ' 项迁移。');
            } else {
                flash('数据库已是最新版本，无需升级。');
            }
        } elseif ($action === 'password') {
            $admin = current_admin();
            $old   = (string) ($_POST['old_password'] ?? '');
            $new   = (string) ($_POST['new_password'] ?? '');
            $again = (string) ($_POST['confirm_password'] ?? '');

            if (!$admin || !password_verify($old, $admin['password_hash'])) {
                flash('当前密码不正确。', 'err');
            } elseif (mb_strlen($new) < 8) {
                flash('新密码至少 8 位。', 'err');
            } elseif ($new !== $again) {
                flash('两次输入的新密码不一致。', 'err');
            } else {
                db_exec('UPDATE hl_admins SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), (int) $admin['id']]);
                flash('登录密码已更新。');
            }
        }
    }
    header('Location: ' . admin_url('settings.php'));
    exit;
}

admin_head('站点设置', 'settings');
?>
<?php
$dbVer     = hl_db_version(db());
$latestVer = hl_latest_version();
$upToDate  = $dbVer >= $latestVer;
?>
<div class="page-head">
  <h1>站点设置</h1>
  <span class="sub">这些内容会同步到前台落地页的页脚与 SEO 信息</span>
</div>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">系统升级</h2>
  <table>
    <tr><th style="width:140px">代码版本</th><td>v<?= e(HL_VERSION) ?>（数据库结构 v<?= $latestVer ?>）· 构建 <?= e(HL_BUILD) ?></td></tr>
    <tr><th>数据库版本</th>
      <td>
        v<?= $dbVer ?>
        <?php if ($upToDate): ?>
          <span class="tag" style="margin-left:8px">已是最新</span>
        <?php else: ?>
          <span class="tag off" style="margin-left:8px;color:#c22a24;background:#fff5f5">需要升级</span>
        <?php endif; ?>
      </td>
    </tr>
  </table>

  <p class="hint" style="margin:12px 0 14px">
    上传新版本后，<b>刷新任意页面都会被强制跳转到升级页</b>，必须完成升级才能继续使用。
    这里也可以手动执行一次结构检查，重复执行是安全的。
  </p>

  <form method="get" action="<?= e(admin_url('upgrade.php')) ?>">
    <button class="btn <?= $upToDate ? '' : 'primary' ?>" type="submit">
      <?= $upToDate ? '打开系统升级页' : '去升级（必须完成）' ?>
    </button>
  </form>

  <details style="margin-top:14px">
    <summary style="cursor:pointer;color:#5b6472;font-size:13px">查看迁移记录</summary>
    <table style="margin-top:10px">
      <?php foreach (hl_migrations() as $v => $m): ?>
      <tr>
        <td style="width:56px">v<?= (int) $v ?></td>
        <td><?= e($m['title']) ?></td>
        <td style="width:80px;text-align:right">
          <?php if ((int) $v <= $dbVer): ?>
            <span style="color:#0a8f4d">已应用</span>
          <?php else: ?>
            <span style="color:#c22a24">待应用</span>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </details>
</div>

<form method="post" class="card">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="site">

  <div class="grid2">
    <?php foreach ($fields as $key => $meta): ?>
    <?php if (in_array($key, ['admin_alias', 'admin_path'], true)) { continue; } ?>
    <div class="field">
      <label for="<?= e($key) ?>"><?= e($meta[0]) ?><?php if ($meta[1] !== ''): ?><span class="hint"><?= e($meta[1]) ?></span><?php endif; ?></label>
      <input class="input" id="<?= e($key) ?>" name="<?= e($key) ?>" type="text" value="<?= e(setting($key, '')) ?>">
    </div>
    <?php endforeach; ?>
  </div>

  <h2 style="font-size:15px;margin:20px 0 14px">后台入口</h2>
  <div class="grid2">
    <div class="field">
      <label for="admin_alias">后台访问入口 <span class="hint">自定义别名，如 mypanel</span></label>
      <input class="input" id="admin_alias" name="admin_alias" type="text" maxlength="32"
             value="<?= e((string) setting('admin_alias', '')) ?>"
             placeholder="留空则用默认地址">
    </div>
    <div class="field">
      <label for="admin_path">后台目录名 <span class="hint">一般不用改</span></label>
      <input class="input" id="admin_path" name="admin_path" type="text" maxlength="32"
             value="<?= e((string) setting('admin_path', 'admin')) ?>"
             placeholder="admin">
    </div>
  </div>
  <?php $aliasNow = trim((string) setting('admin_alias', ''), '/ '); ?>
  <div class="alert <?= $aliasNow !== '' ? 'ok' : 'warn' ?>" style="font-size:12.5px;line-height:1.7;margin-top:-4px">
    <b>当前后台地址：</b>
    <?php if ($aliasNow !== ''): ?>
      <code><?= e(site_origin() . base_path()) ?>/<?= e($aliasNow) ?>/</code>
      ← 后台所有页面都在这个路径下（地址栏不会再跳 /admin）。<br>
      <span style="color:#8a6516">
        <b>请用这个地址进入，结尾的 / 不能省，也不要再加 index.php</b>——
        Nginx 会把所有 <code>.php</code> 结尾的地址直接交给 PHP-FPM 执行，
        而 <code>/<?= e($aliasNow) ?>/index.php</code> 这个文件并不存在，所以会 404。
        进入后页面内的链接都会自动保持无扩展名形式。<br>
        真实的 <code>/admin/</code> 目录已对外返回 404。改别名前请先记下新地址；
        万一填错进不去，用 phpMyAdmin 执行 <code>UPDATE hl_settings SET v='' WHERE k='admin_alias';</code> 即可恢复默认。
      </span>
    <?php else: ?>
      <code><?= e(site_origin() . base_path()) ?>/admin/login.php</code>（未设置别名）<br>
      <span style="color:#8a6516">填写上面的「后台访问入口」后，后台会整体迁移到该路径，原 /admin 自动隐藏。</span>
    <?php endif; ?>
  </div>

  <h2 style="font-size:15px;margin:20px 0 14px">用户中心</h2>
  <div class="grid2">
    <?php foreach ($switchFields as $key => $meta): ?>
    <div class="field">
      <label for="<?= e($key) ?>"><?= e($meta[0]) ?><span class="hint"><?= e($meta[1]) ?></span></label>
      <select class="input" id="<?= e($key) ?>" name="<?= e($key) ?>">
        <option value="1" <?= (int) setting($key, $meta[2]) === 1 ? 'selected' : '' ?>>开启</option>
        <option value="0" <?= (int) setting($key, $meta[2]) === 0 ? 'selected' : '' ?>>关闭</option>
      </select>
    </div>
    <?php endforeach; ?>
    <?php foreach ($userFields as $key => $meta): ?>
    <div class="field">
      <label for="<?= e($key) ?>"><?= e($meta[0]) ?><span class="hint"><?= e($meta[1]) ?></span></label>
      <input class="input" id="<?= e($key) ?>" name="<?= e($key) ?>" type="number" min="0"
             value="<?= (int) setting($key, $meta[2]) ?>">
    </div>
    <?php endforeach; ?>
  </div>

  <h2 id="captcha" style="font-size:15px;margin:20px 0 14px">登录验证（极验 V4）</h2>
  <?php if (isset($_GET['check'])): ?>
    <?php $rows = geetest_selftest(); ?>
    <table style="margin-bottom:14px">
      <?php foreach ($rows as $r): ?>
      <tr>
        <td style="width:230px"><?= e($r[0]) ?></td>
        <td style="width:60px"><span style="color:<?= $r[1] ? '#0a8f4d' : '#c22a24' ?>"><?= $r[1] ? '正常' : '异常' ?></span></td>
        <td class="hint" style="word-break:break-all"><?= e($r[2]) ?></td>
      </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
  <div class="alert ok" style="font-size:12px">
    启用后，用户登录 / 注册需先通过极验行为验证。密钥在
    <a href="https://console.geetest.com/sensebot/" target="_blank" rel="noopener">极验控制台</a>
    → 行为验证 4.0 → 应用信息里获取。未填写 ID/Key 时自动跳过验证。<br>
    填好 <code>captcha_id</code> 后打开登录页即可看到「点击按钮开始验证」，v4 不要求绑定域名。
  </div>
  <div class="grid2">
    <?php foreach ($captchaFields as $key => $meta): ?>
    <div class="field">
      <label for="<?= e($key) ?>"><?= e($meta[0]) ?><span class="hint"><?= e($meta[1]) ?></span></label>
      <input class="input" id="<?= e($key) ?>" name="<?= e($key) ?>" type="text" value="<?= e(setting($key, $meta[2])) ?>">
    </div>
    <?php endforeach; ?>
  </div>
  <p class="hint" style="margin:-4px 0 8px">
    <a class="btn sm" href="<?= e(admin_url('settings.php')) ?>?check=1#captcha">运行配置自检</a>
    <span style="margin-left:8px">检测服务器到极验的连通性与配置完整性</span>
  </p>
  <p class="hint" style="margin:0 0 14px">
    当前状态：
    <?php if (geetest_enabled()): ?>
      <b style="color:#0a8f4d">已启用</b>，登录 / 注册页会弹出极验验证框
    <?php else: ?>
      <b style="color:#e0322b">未启用</b> ——
      <?php
        $g = geetest_conf();
        $miss = [];
        if ($g['id'] === '')  { $miss[] = 'captcha_id'; }
        if ($g['key'] === '') { $miss[] = 'captcha_key'; }
        if (!$g['on'])        { $miss[] = '启用极验验证 = 1'; }
        echo e(implode(' / ', $miss) . ' 未填写');
      ?>
    <?php endif; ?>
  </p>

  <button class="btn primary" type="submit">保存设置</button>
</form>

<form method="post" class="card" autocomplete="off">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="password">
  <h2 style="font-size:15px;margin:0 0 14px;">修改登录密码</h2>
  <div class="grid2">
    <div class="field">
      <label for="old_password">当前密码</label>
      <input class="input" id="old_password" name="old_password" type="password" required>
    </div>
    <div class="field">
      <label for="new_password">新密码 <span class="hint">至少 8 位</span></label>
      <input class="input" id="new_password" name="new_password" type="password" required minlength="8">
    </div>
    <div class="field">
      <label for="confirm_password">确认新密码</label>
      <input class="input" id="confirm_password" name="confirm_password" type="password" required minlength="8">
    </div>
  </div>
  <button class="btn primary" type="submit">更新密码</button>
</form>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 10px;">运行环境</h2>
  <table>
    <tr><th style="width:180px">PHP 版本</th><td><?= e(PHP_VERSION) ?></td></tr>
    <tr><th>数据库驱动</th><td><?= e(config('db.driver')) ?></td></tr>
    <tr><th>安装时间</th><td><?= e(setting('installed_at', '—')) ?></td></tr>
    <tr><th>落地页目录</th><td><?= e(base_path() === '' ? '/' : base_path()) ?></td></tr>
  </table>
</div>
<?php admin_end(); ?>
