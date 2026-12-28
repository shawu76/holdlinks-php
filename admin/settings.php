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

// 开关（1 开 / 0 关）—— 按页签分组保存
$siteSwitchFields = [
    'mobile_redirect'  => ['移动端自动跳转', '手机访问短链时直接 302 跳到网盘分享地址（电脑端仍显示扫码引导页）', 1],
    'auto_fetch_title' => ['自动获取资源名称', '创建短链时若识别不到名称，自动去网盘抓取（夸克/百度可直接抓；迅雷要在失效检测里配置无头浏览器）', 1],
];
$userSwitchFields = [
    'allow_register' => ['开放注册', '关闭后前台不能自助注册，只能由后台「用户管理」建号', 1],
    'show_ref'       => ['邀请按钮', '关闭后个人资料页隐藏「推荐有礼」卡片与「邀请获取」入口', 1],
];
$linkSwitchFields = [
    'link_check'      => ['失效检测', '定期检测短链目标是否失效；失效的在列表标记「已失效」，前台显示失效提示页', 1],
    'link_block_dead' => ['失效后拦截访问', '关闭后已失效的短链照常显示落地页、照常跳转网盘，只在列表里标记', 1],
];

// 极验 V4（文本型）
$captchaFields = [
    'geetest_on'  => ['启用极验验证', '填 1 启用，填 0 关闭（默认开，填好下面两项即生效）', '1'],
    'geetest_id'  => ['captcha_id', '极验后台 → 行为验证 4.0 → 应用信息里的 ID', ''],
    'geetest_key' => ['captcha_key', '同上页面的 Key，仅服务端使用，不会输出到前端', ''],
];

// 页签定义：key => 名称
$tabs = [
    'basic'     => '基本设置',
    'user'      => '用户与额度',
    'captcha'   => '登录验证',
    'linkcheck' => '失效检测',
    'admin'     => '后台入口与安全',
    'system'    => '系统升级',
];
$tabField = function (string $tab): string {
    return '<input type="hidden" name="_tab" value="' . e($tab) . '">';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedTab = (string) ($_POST['_tab'] ?? '');
    $backTab   = isset($tabs[$postedTab]) ? $postedTab : 'basic';

    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
    } else {
        $action = (string) ($_POST['action'] ?? 'site_basic');

        if ($action === 'site_basic') {
            foreach ($fields as $key => $meta) {
                if (in_array($key, ['admin_alias', 'admin_path'], true)) {
                    continue;
                }
                set_setting($key, trim((string) ($_POST[$key] ?? '')));
            }
            foreach ($siteSwitchFields as $key => $meta) {
                set_setting($key, (string) ((int) ($_POST[$key] ?? 0) === 1 ? 1 : 0));
            }
            flash('基本设置已保存。');
            $backTab = 'basic';
        } elseif ($action === 'site_user') {
            foreach ($userSwitchFields as $key => $meta) {
                set_setting($key, (string) ((int) ($_POST[$key] ?? 0) === 1 ? 1 : 0));
            }
            foreach ($userFields as $key => $meta) {
                set_setting($key, (string) max(0, (int) ($_POST[$key] ?? 0)));
            }
            flash('用户与额度设置已保存。');
            $backTab = 'user';
        } elseif ($action === 'site_captcha') {
            foreach ($captchaFields as $key => $meta) {
                set_setting($key, trim((string) ($_POST[$key] ?? '')));
            }
            flash('登录验证设置已保存。');
            $backTab = 'captcha';
        } elseif ($action === 'site_admin') {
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
            $adminPath = trim((string) ($_POST['admin_path'] ?? ''));
            set_setting('admin_path', $adminPath !== '' ? $adminPath : 'admin');

            if ($aliasErr !== '') {
                flash($aliasErr, 'err');
            } else {
                set_setting('admin_alias', $aliasRaw);
                if ($aliasRaw !== '') {
                    flash('已保存。新的后台地址：' . site_origin() . base_path() . '/' . $aliasRaw . '/（原 /admin/ 已隐藏）');
                } else {
                    flash('已保存。后台地址恢复为默认的 /admin/login.php');
                }
            }
            $backTab = 'admin';
        } elseif ($action === 'upgrade') {
            $r = run_migrations(db(), (string) config('db.driver'), true);
            if ($r['errors']) {
                flash('升级中断：' . implode('；', $r['errors']), 'err');
            } elseif ($r['applied']) {
                flash('数据库已升级到 v' . $r['to'] . '，本次执行 ' . count($r['applied']) . ' 项迁移。');
            } else {
                flash('数据库已是最新版本，无需升级。');
            }
            $backTab = 'system';
        } elseif ($action === 'linkcheck') {
            set_setting('link_check_hours', (string) max(1, min(720, (int) ($_POST['link_check_hours'] ?? 24))));
            set_setting('link_check_batch', (string) max(1, min(200, (int) ($_POST['link_check_batch'] ?? 20))));
            foreach ($linkSwitchFields as $key => $meta) {
                set_setting($key, (string) ((int) ($_POST[$key] ?? 0) === 1 ? 1 : 0));
            }
            flash('失效检测设置已保存。');
            $backTab = 'linkcheck';
        } elseif ($action === 'xlchrome') {
            set_setting('xunlei_chrome', xl_chrome_clean_path((string) ($_POST['xunlei_chrome'] ?? '')));
            set_setting('xunlei_chrome_args', trim((string) ($_POST['xunlei_chrome_args'] ?? '')));
            if (xl_chrome_is_legacy_path()) {
                flash('已保存。注意：现在填写的应是调试地址（如 http://127.0.0.1:9222 或 auto），不再是浏览器路径。', 'err');
            } elseif (xl_chrome_enabled()) {
                flash('迅雷检测设置已保存（' . xl_chrome_path() . '），点「运行配置自检」确认浏览器能正常渲染。');
            } elseif (strcasecmp(xl_chrome_setting(), 'auto') === 0) {
                flash('已保存，但自动探测没找到可用的浏览器调试端口，请手动填写调试地址。', 'err');
            } else {
                flash('已保存，迅雷的无头浏览器检测已关闭。');
            }
            $backTab = 'linkcheck';
        } elseif ($action === 'reset_cron_key') {
            set_setting('cron_key', random_token(24));
            flash('密钥已重新生成。旧的定时任务地址已失效，请复制新地址更新到宝塔计划任务里。');
            $backTab = 'linkcheck';
        } elseif ($action === 'run_check') {
            $r = link_check_run(link_check_batch(), 30);
            flash('已检测 ' . $r['checked'] . ' 条：正常 ' . $r['ok'] . '、已失效 ' . $r['dead'] . '、无法确认 ' . $r['unknown']
                . ($r['left'] > 0 ? '；还有 ' . $r['left'] . ' 条待检，再点一次会继续' : '') . '。');
            $backTab = 'linkcheck';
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
                $hash = password_hash($new, PASSWORD_DEFAULT);
                db_exec('UPDATE hl_admins SET password_hash = ? WHERE id = ?', [$hash, (int) $admin['id']]);
                // 该管理员同时是前台用户（邮箱同名）时，同步用户密码，保持两边一致
                db_exec('UPDATE hl_users SET password_hash = ? WHERE email = ? AND is_admin = 1', [$hash, (string) $admin['username']]);
                flash('登录密码已更新。');
            }
            $backTab = 'admin';
        }
    }
    header('Location: ' . admin_url('settings.php') . '?tab=' . rawurlencode($backTab));
    exit;
}

$activeTab = (string) ($_GET['tab'] ?? '');
if (isset($_GET['check'])) {
    $activeTab = 'captcha';
}
if (isset($_GET['xlcheck'])) {
    $activeTab = 'linkcheck';
}
if (!isset($tabs[$activeTab])) {
    $activeTab = 'basic';
}

$dbVer     = hl_db_version(db());
$latestVer = hl_latest_version();
$upToDate  = $dbVer >= $latestVer;

admin_head('站点设置', 'settings');
?>
<div class="page-head">
  <h1>站点设置</h1>
  <span class="sub">按分类切换，保存只影响当前分组</span>
</div>

<nav class="set-tabs" id="setTabs" data-active="<?= e($activeTab) ?>">
  <?php foreach ($tabs as $tk => $tlabel): ?>
    <?php
    $tdot = '';
    if ($tk === 'captcha') {
        $tdot = geetest_enabled() ? 'on' : 'off';
    } elseif ($tk === 'linkcheck') {
        $tdot = link_check_enabled() ? 'on' : 'off';
    }
    ?>
    <a class="set-tab<?= $activeTab === $tk ? ' on' : '' ?>" data-pane="<?= e($tk) ?>" href="<?= e(admin_url('settings.php')) ?>?tab=<?= e($tk) ?>">
      <?= e($tlabel) ?><?php if ($tdot !== ''): ?><i class="<?= e($tdot) ?>" title="<?= $tdot === 'on' ? '已启用' : '未启用' ?>"></i><?php endif; ?>
    </a>
  <?php endforeach; ?>
</nav>

<!-- 基本设置 -->
<section class="set-pane<?= $activeTab === 'basic' ? ' on' : '' ?>" data-pane="basic">
  <form method="post" class="card" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="site_basic">
    <?= $tabField('basic') ?>
    <h2 class="sec"><b></b>站点信息</h2>
    <p class="sec-desc">这些内容会同步到前台落地页的页脚与 SEO 信息。</p>
    <div class="grid2">
      <?php foreach ($fields as $key => $meta): ?>
      <?php if (in_array($key, ['admin_alias', 'admin_path'], true)) { continue; } ?>
      <div class="field">
        <label for="<?= e($key) ?>"><?= e($meta[0]) ?><?php if ($meta[1] !== ''): ?><span class="hint"><?= e($meta[1]) ?></span><?php endif; ?></label>
        <input class="input" id="<?= e($key) ?>" name="<?= e($key) ?>" type="text" value="<?= e(setting($key, '')) ?>">
      </div>
      <?php endforeach; ?>
    </div>

    <h2 class="sec" style="margin-top:8px"><b></b>短链行为</h2>
    <div class="grid2">
      <?php foreach ($siteSwitchFields as $key => $meta): ?>
      <div class="field">
        <label for="<?= e($key) ?>"><?= e($meta[0]) ?><span class="hint"><?= e($meta[1]) ?></span></label>
        <select class="input" id="<?= e($key) ?>" name="<?= e($key) ?>">
          <option value="1" <?= (int) setting($key, $meta[2]) === 1 ? 'selected' : '' ?>>开启</option>
          <option value="0" <?= (int) setting($key, $meta[2]) === 0 ? 'selected' : '' ?>>关闭</option>
        </select>
      </div>
      <?php endforeach; ?>
    </div>
    <button class="btn primary" type="submit">保存基本设置</button>
  </form>
</section>

<!-- 用户与额度 -->
<section class="set-pane<?= $activeTab === 'user' ? ' on' : '' ?>" data-pane="user">
  <form method="post" class="card" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="site_user">
    <?= $tabField('user') ?>
    <h2 class="sec"><b></b>注册与邀请</h2>
    <p class="sec-desc">前台用户注册开关、邀请入口与额度规则。</p>
    <div class="grid2">
      <?php foreach ($userSwitchFields as $key => $meta): ?>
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
    <button class="btn primary" type="submit">保存用户设置</button>
  </form>
</section>

<!-- 登录验证 -->
<section class="set-pane<?= $activeTab === 'captcha' ? ' on' : '' ?>" data-pane="captcha" id="captcha">
  <form method="post" class="card" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="site_captcha">
    <?= $tabField('captcha') ?>
    <h2 class="sec"><b></b>登录验证（极验 V4）
      <?php if (geetest_enabled()): ?><span class="tag" style="margin-left:4px">已启用</span><?php else: ?><span class="tag off" style="margin-left:4px">未启用</span><?php endif; ?>
    </h2>
    <div class="alert ok" style="font-size:12px">
      启用后，用户登录 / 注册需先通过极验行为验证。密钥在
      <a href="https://console.geetest.com/sensebot/" target="_blank" rel="noopener">极验控制台</a>
      → 行为验证 4.0 → 应用信息里获取。未填写 ID/Key 时自动跳过验证。<br>
      填好 <code>captcha_id</code> 后打开登录页即可看到「点击按钮开始验证」，v4 不要求绑定域名。
    </div>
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
    <div class="grid2">
      <?php foreach ($captchaFields as $key => $meta): ?>
      <div class="field">
        <label for="<?= e($key) ?>"><?= e($meta[0]) ?><span class="hint"><?= e($meta[1]) ?></span></label>
        <?php if ($key === 'geetest_on'): ?>
          <select class="input" id="<?= e($key) ?>" name="<?= e($key) ?>">
            <option value="1" <?= (int) setting($key, $meta[2]) === 1 ? 'selected' : '' ?>>开启</option>
            <option value="0" <?= (int) setting($key, $meta[2]) === 0 ? 'selected' : '' ?>>关闭</option>
          </select>
        <?php else: ?>
          <input class="input" id="<?= e($key) ?>" name="<?= e($key) ?>" type="text" value="<?= e(setting($key, $meta[2])) ?>">
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="hint" style="margin:-4px 0 8px">
      <a class="btn sm" href="<?= e(admin_url('settings.php')) ?>?tab=captcha&check=1#captcha">运行配置自检</a>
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
    <button class="btn primary" type="submit">保存登录验证设置</button>
  </form>
</section>

<!-- 失效检测 -->
<section class="set-pane<?= $activeTab === 'linkcheck' ? ' on' : '' ?>" data-pane="linkcheck" id="linkcheck">
  <?php
  $ckLast    = (string) setting('link_check_last', '');
  $ckPending = link_check_pending();
  $ckKey     = cron_key(true);   // 第一次打开时自动生成
  $ckCronUrl = site_origin() . base_path() . '/cron.php?key=' . $ckKey;
  $ckCanBg   = link_check_can_background();
  $ckOn      = link_check_enabled();
  ?>
  <form method="post" class="card" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="linkcheck">
    <?= $tabField('linkcheck') ?>
    <h2 class="sec"><b></b>失效检测
      <?php if ($ckOn): ?><span class="tag" style="margin-left:4px">已开启</span><?php else: ?><span class="tag off" style="margin-left:4px">已关闭</span><?php endif; ?>
    </h2>
    <div class="alert <?= $ckOn ? 'ok' : 'err' ?>" style="font-size:12px">
      <?php if ($ckOn): ?>
        定期访问短链的目标地址，确认分享还在不在。只有拿到「确定失效」的信号才标记（并当场复核），
        超时、风控一律记为「无法确认」。支持夸克、百度网盘与普通链接；
        <?php if (xl_chrome_enabled()): ?>
          迅雷已启用无头浏览器检测（见下方）。
        <?php else: ?>
          迅雷要人机验证，配置下方的无头浏览器（Chrome / Chromium / Edge）后才能检测。
        <?php endif; ?>
      <?php else: ?>
        失效检测当前是<b>关闭</b>状态：不会自动检测，已标记的资源也不会再更新。把上方「失效检测」改为开启并保存即可开启。
      <?php endif; ?>
    </div>
    <div class="grid2">
      <?php foreach ($linkSwitchFields as $key => $meta): ?>
      <div class="field">
        <label for="<?= e($key) ?>"><?= e($meta[0]) ?><span class="hint"><?= e($meta[1]) ?></span></label>
        <select class="input" id="<?= e($key) ?>" name="<?= e($key) ?>">
          <option value="1" <?= (int) setting($key, $meta[2]) === 1 ? 'selected' : '' ?>>开启</option>
          <option value="0" <?= (int) setting($key, $meta[2]) === 0 ? 'selected' : '' ?>>关闭</option>
        </select>
      </div>
      <?php endforeach; ?>
      <div class="field">
        <label for="link_check_hours">检测间隔（小时）<span class="hint">每条链接多久检测一次，建议 24</span></label>
        <input class="input" id="link_check_hours" name="link_check_hours" type="number" min="1" max="720" value="<?= (int) setting('link_check_hours', 24) ?>">
      </div>
      <div class="field">
        <label for="link_check_batch">每批检测条数<span class="hint">每次最多检测多少条，建议 20；链接很多可调大</span></label>
        <input class="input" id="link_check_batch" name="link_check_batch" type="number" min="1" max="200" value="<?= (int) setting('link_check_batch', 20) ?>">
      </div>
    </div>
    <button class="btn primary" type="submit">保存检测设置</button>
  </form>

  <div class="card">
    <h2 class="sec"><b></b>触发与运行</h2>
    <table>
      <tr><th style="width:180px">上次检测</th><td><?= $ckLast !== '' ? e($ckLast) : '还没有运行过' ?></td></tr>
      <tr><th>待检测</th>
        <td>
          <?= $ckPending ?> 条
          <?php if ($ckPending > 0): ?><span class="hint">下次触发时检测其中 <?= min($ckPending, link_check_batch()) ?> 条，分批进行，避免请求网盘太频繁</span><?php endif; ?>
        </td>
      </tr>
      <tr><th>访客触发</th>
        <td>
          <?php if ($ckCanBg): ?>
            <span style="color:#0a8f4d">可用</span> —— 有人访问前台时后台自动检测一小批（两次之间间隔 5 分钟，不拖慢访客）
          <?php else: ?>
            <span style="color:#c22a24">当前环境不支持</span>（非 PHP-FPM 运行）—— 请务必配置下面的定时任务
          <?php endif; ?>
        </td>
      </tr>
    </table>

    <p class="hint" style="margin:14px 0 8px">
      <b>推荐配置定时任务</b>：宝塔 → 计划任务 → 添加任务 → 任务类型「访问 URL」，填下面的地址，建议每 10 分钟执行一次。
    </p>
    <p style="margin:0 0 6px;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
      <span class="code" style="word-break:break-all;min-width:0;max-width:100%"><?= e($ckCronUrl) ?></span>
      <button class="btn sm" type="button" data-copy="<?= e($ckCronUrl) ?>">复制</button>
      <form method="post" style="display:inline" onsubmit="return confirm('重新生成后，旧的定时任务地址会立即失效，需要重新复制新地址到宝塔计划任务里。继续？');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reset_cron_key">
        <?= $tabField('linkcheck') ?>
        <button class="btn sm" type="submit">重新生成密钥</button>
      </form>
    </p>
    <p style="margin:0" class="hint">有服务器终端的话也可以用「Shell 脚本」类型的任务，不需要密钥：<span class="code" style="word-break:break-all">php <?= e(HL_ROOT) ?>/cron.php</span></p>

    <div style="margin-top:14px">
      <form method="post" style="display:inline">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="run_check">
        <?= $tabField('linkcheck') ?>
        <button class="btn sm primary" type="submit">立即检测一批</button>
      </form>
      <span class="hint" style="margin-left:8px">不想等定时任务时手动跑一批（最多 <?= link_check_batch() ?> 条）</span>
    </div>
    <p class="hint" style="margin:10px 0 0">
      密钥泄露时：点上面的 <b>「重新生成密钥」</b> 即可，旧地址立即失效；记得把新地址复制回宝塔计划任务。
      用 Shell 脚本方式运行 <code>cron.php</code> 的不受密钥影响。
    </p>
  </div>

  <div class="card" id="xlchrome">
    <h2 class="sec"><b></b>迅雷检测（无头浏览器）
      <?php if (xl_chrome_enabled()): ?><span class="tag" style="margin-left:4px">已启用</span><?php else: ?><span class="tag off" style="margin-left:4px">未启用</span><?php endif; ?>
      <button type="button" class="btn sm" id="xlHelpOpen" style="margin-left:auto">如何配置？</button>
    </h2>
    <div class="alert <?= xl_chrome_enabled() ? 'ok' : 'warn' ?>" style="font-size:12px">
      迅雷分享的接口要过人机验证，直接请求拿不到数据。本功能通过 <b>Chrome DevTools Protocol</b>
      连接一个「已经在运行」的无头浏览器（<b>不依赖 proc_open / exec</b>，禁用函数全开也能用），
      读出<b>文件名</b>（创建短链时自动填名称）和<b>分享状态</b>（失效检测）。<br>
      <b>还没配置？</b>点右上角 <b>「如何配置？」</b> 查看完整步骤（Linux 安装命令、宝塔进程守护、systemd，都可一键复制）。<br>
      配好浏览器后在下面填调试地址：<code>http://127.0.0.1:9222</code> 或直接填 <code>9222</code>，
      填 <code>auto</code> 自动探测 9222~9224，<b>留空即关闭</b>。<br>
      同一时刻只跑一个渲染，每条约 0.5~3 秒；遇到人工验证或网络异常只记「无法确认」，不会误标失效。
      <?php if (!xl_chrome_enabled()): ?><br><b>当前未启用</b>：迅雷链接记为「无法确认」，名称需手动填写。<?php endif; ?>
    </div>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="xlchrome">
      <?= $tabField('linkcheck') ?>
      <div class="grid2">
        <div class="field">
          <label for="xunlei_chrome">浏览器调试地址<span class="hint">如 http://127.0.0.1:9222 或 9222；填 auto 自动探测，留空即关闭</span></label>
          <input class="input" id="xunlei_chrome" name="xunlei_chrome" type="text" value="<?= e((string) setting('xunlei_chrome', '')) ?>" placeholder="http://127.0.0.1:9222 或 auto">
        </div>
        <div class="field">
          <label for="xunlei_chrome_args">附加启动参数<span class="hint">可选；仅用于上面的启动命令示例（如 --no-sandbox），本程序不再自己启动浏览器</span></label>
          <input class="input" id="xunlei_chrome_args" name="xunlei_chrome_args" type="text" value="<?= e((string) setting('xunlei_chrome_args', '')) ?>" placeholder="--no-sandbox">
        </div>
      </div>
      <button class="btn primary" type="submit">保存迅雷检测设置</button>
    </form>
    <?php if (strcasecmp(xl_chrome_setting(), 'auto') === 0): ?>
      <p class="hint" style="margin:10px 0 0">
        自动探测：<?= xl_chrome_path() !== ''
          ? '已找到调试端口 <code>' . e(xl_chrome_path()) . '</code>'
          : '没找到可用的调试端口（9222 / 9223 / 9224），请手动填写调试地址' ?>
      </p>
    <?php endif; ?>
    <form method="get" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:12px">
      <input class="input" style="flex:1 1 420px;width:auto;max-width:640px" name="xl_url" value="<?= e((string) ($_GET['xl_url'] ?? '')) ?>" placeholder="可选：填一条迅雷分享链接，顺便验证取文件名和失效判断">
      <input type="hidden" name="tab" value="linkcheck">
      <input type="hidden" name="xlcheck" value="1">
      <button class="btn sm" type="submit">运行配置自检</button>
    </form>
    <?php if (isset($_GET['xlcheck'])): ?>
      <?php
      $xlRows  = xl_chrome_selftest((string) ($_GET['xl_url'] ?? ''));
      $xlLevel = ['ok' => ['正常', '#0a8f4d'], 'bad' => ['异常', '#c22a24'], 'warn' => ['注意', '#b7791f'], 'info' => ['说明', '#5b6472']];
      ?>
      <table style="margin-top:12px">
        <?php foreach ($xlRows as $xr): ?>
        <tr>
          <td style="width:150px"><?= e($xr[0]) ?></td>
          <td style="width:60px"><span style="color:<?= $xlLevel[$xr[1]][1] ?>"><?= $xlLevel[$xr[1]][0] ?></span></td>
          <td class="hint" style="word-break:break-all"><?= e($xr[2]) ?></td>
        </tr>
        <?php endforeach; ?>
      </table>
    <?php endif; ?>

    <?php
    /* ---- 「如何配置」弹窗用的命令文本（同时用于显示与复制） ---- */
    $xlCmds = [
        'os'      => 'cat /etc/os-release | grep -E "^(ID|VERSION_ID)="',
        'debian'  => 'apt update && apt install -y chromium',
        'glibc'   => 'ldd --version | head -1',
        'chrome'  => 'wget https://dl.google.com/linux/direct/google-chrome-stable_current_x86_64.rpm && yum localinstall -y ./google-chrome-stable_current_x86_64.rpm',
        'which'   => 'which chromium chromium-browser google-chrome-stable google-chrome 2>/dev/null',
        'start'   => '/usr/bin/chromium --headless=new --remote-debugging-port=9222 --remote-allow-origins=* --no-sandbox --disable-gpu --disable-dev-shm-usage --user-data-dir=/tmp/hl-chrome about:blank',
        'verify'  => 'curl http://127.0.0.1:9222/json/version',
        'systemd' => "cat > /etc/systemd/system/hl-chrome.service <<'EOF'\n[Unit]\nDescription=HoldLinks Headless Chrome\nAfter=network.target\n\n[Service]\nExecStart=/usr/bin/chromium --headless=new --remote-debugging-port=9222 --remote-allow-origins=* --no-sandbox --disable-gpu --disable-dev-shm-usage --user-data-dir=/tmp/hl-chrome about:blank\nRestart=always\nRestartSec=3\n\n[Install]\nWantedBy=multi-user.target\nEOF\nsystemctl daemon-reload\nsystemctl enable --now hl-chrome\nsystemctl status hl-chrome",
        'pkill'   => 'pkill -f remote-debugging-port=9222',
    ];
    $xlCode = function (string $key) use ($xlCmds): void {
        echo '<div class="hl-code"><pre>' . e($xlCmds[$key]) . '</pre>'
            . '<button type="button" class="btn sm" data-copy="' . e($xlCmds[$key]) . '">复制</button></div>';
    };
    ?>

    <style>
    .hl-modal{position:fixed;inset:0;z-index:9999;display:none;padding:32px 16px;background:rgba(15,23,42,.45);overflow:auto}
    .hl-modal.on{display:block}
    .hl-modal-box{max-width:800px;margin:0 auto;background:#fff;border-radius:14px;padding:22px 24px 28px;box-shadow:0 24px 60px rgba(15,23,42,.25);font-size:13px;line-height:1.85;color:#39404d}
    .hl-modal-head{display:flex;align-items:center;gap:10px;margin-bottom:4px}
    .hl-modal-head h3{margin:0;font-size:16px;color:#1f2430}
    .hl-modal-x{margin-left:auto;border:0;background:#f2f4f8;width:30px;height:30px;border-radius:8px;font-size:18px;line-height:1;cursor:pointer;color:#5b6472}
    .hl-modal-x:hover{background:#e6eaf2}
    .hl-modal h4{margin:20px 0 4px;font-size:14px;color:#1f2430}
    .hl-modal p{margin:4px 0}
    .hl-muted{color:#7b8492;font-size:12.5px}
    .hl-code{position:relative;margin:8px 0;background:#0f172a;color:#e2e8f0;border-radius:10px;padding:10px 66px 10px 12px;font-size:12px;line-height:1.7;overflow:auto}
    .hl-code pre{margin:0;white-space:pre-wrap;word-break:break-all;font-family:ui-monospace,Consolas,monospace;color:inherit;background:none;border:0;padding:0}
    .hl-code .btn{position:absolute;top:8px;right:8px;height:24px;padding:0 8px;font-size:11px;background:#1e293b;border-color:#334155;color:#cbd5e1}
    .hl-code .btn:hover{background:#334155;color:#fff}
    .hl-tbl td{padding:3px 12px 3px 0;font-size:12.5px;vertical-align:top;border:0}
    .hl-tbl td:first-child{color:#7b8492;white-space:nowrap}
    </style>

    <div class="hl-modal" id="xlHelpModal" role="dialog" aria-modal="true" aria-labelledby="xlHelpTitle">
      <div class="hl-modal-box">
        <div class="hl-modal-head">
          <h3 id="xlHelpTitle">如何配置迅雷检测（无头浏览器）</h3>
          <button type="button" class="hl-modal-x" id="xlHelpClose" aria-label="关闭">&times;</button>
        </div>
        <p class="hl-muted">迅雷分享接口强制人机验证，纯 PHP 拿不到数据。需要服务器上常驻一个无头浏览器，PHP 通过调试端口（CDP）连接它。全程不调用任何进程函数，宝塔默认的禁用函数不用改。</p>

        <h4>第 1 步 · 安装 Chromium 内核浏览器（Linux）</h4>
        <p class="hl-muted">在宝塔「终端」或 SSH 里执行。先确认系统版本：</p>
        <?php $xlCode('os'); ?>
        <p class="hl-muted" style="margin-top:10px"><b>Debian / Ubuntu</b></p>
        <?php $xlCode('debian'); ?>
        <p class="hl-muted" style="margin-top:10px"><b>CentOS / Rocky / AlmaLinux</b>（先看 glibc 版本，需要 ≥ 2.25）：</p>
        <?php $xlCode('glibc'); ?>
        <p class="hl-muted">glibc 满足时安装 Google Chrome：</p>
        <?php $xlCode('chrome'); ?>
        <p class="hl-muted">glibc 2.17（CentOS 7）装不了新版 Chrome，可试 <code>yum install -y chromium</code>，版本太老则无法启用。Windows 服务器不用装，系统自带 Edge。</p>
        <p class="hl-muted" style="margin-top:10px">装完查一下可执行文件路径（下面命令里用到）：</p>
        <?php $xlCode('which'); ?>

        <h4>第 2 步 · 常驻启动浏览器（两种方式任选一种）</h4>
        <p class="hl-muted">先手动试跑一次，确认能起来（看到输出后按 Ctrl+C 结束，或执行 <code>pkill</code> 那条命令）：</p>
        <?php $xlCode('start'); ?>
        <div class="hl-code"><pre>curl http://127.0.0.1:9222/json/version</pre><button type="button" class="btn sm" data-copy="curl http://127.0.0.1:9222/json/version">复制</button></div>
        <p class="hl-muted">返回带 <code>"Browser": "Chrome/..."</code> 的 JSON 就说明成功了。</p>

        <p class="hl-muted" style="margin-top:12px"><b>方式 A · 宝塔「进程守护管理器」（图形界面）</b></p>
        <p class="hl-muted">宝塔左侧「软件商店」→ 搜索安装「进程守护管理器」→ 添加守护进程，按下表填写：</p>
        <table class="hl-tbl" style="width:100%;border-collapse:collapse;margin:6px 0 4px">
          <tr><td>名称</td><td><code>hl-chrome</code></td></tr>
          <tr><td>启动用户</td><td><code>root</code></td></tr>
          <tr><td>运行目录</td><td><code>/</code></td></tr>
          <tr><td>启动命令</td><td><code><?= e($xlCmds['start']) ?></code></td></tr>
          <tr><td>进程数量</td><td><code>1</code></td></tr>
        </table>
        <p class="hl-muted">保存后确认状态为「运行中」。</p>

        <p class="hl-muted" style="margin-top:12px"><b>方式 B · systemd（服务器重启自动拉起）</b></p>
        <p class="hl-muted">整段复制到终端执行：</p>
        <?php $xlCode('systemd'); ?>

        <h4>第 3 步 · 回到后台填写</h4>
        <p class="hl-muted">在下方「浏览器调试地址」填 <code>http://127.0.0.1:9222</code>（或直接填 <code>9222</code>，<code>auto</code> 也会自动探测到），保存后点「运行配置自检」。<br>
        如果改了端口（如 9223），把上面所有命令里的 <code>9222</code> 同步改掉即可。</p>

        <h4>常见问题</h4>
        <table class="hl-tbl" style="width:100%;border-collapse:collapse;margin:4px 0">
          <tr><td>curl 无返回</td><td>进程没起来。直接前台跑一遍看报错；缺库时 Debian/Ubuntu 执行 <code>apt install -y libnss3 libatk-bridge2.0-0 libgbm1 libasound2</code></td></tr>
          <tr><td>提示 running as root</td><td>命令里必须带 <code>--no-sandbox</code>（上面已带）</td></tr>
          <tr><td>自检提示 WebSocket 403</td><td>命令里必须带 <code>--remote-allow-origins=*</code>（上面已带）</td></tr>
          <tr><td>自检「打开页面」超时</td><td>服务器连不上迅雷，或内存太小（建议 ≥ 512MB），加 <code>--disable-dev-shm-usage</code></td></tr>
          <tr><td>进程跑一会儿就没了</td><td>要用进程守护或 systemd 托管，不要用 <code>&amp;</code> 在 SSH 里跑</td></tr>
        </table>
        <p class="hl-muted" style="margin-top:10px">不想装浏览器：把「浏览器调试地址」留空保存即可关闭迅雷检测，迅雷短链仍可创建（名称手填），失效检测记为「无法确认」，不会误判；百度、夸克不受影响。</p>
      </div>
    </div>
  </div>
</section>

<!-- 后台入口与安全 -->
<section class="set-pane<?= $activeTab === 'admin' ? ' on' : '' ?>" data-pane="admin">
  <form method="post" class="card" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="site_admin">
    <?= $tabField('admin') ?>
    <h2 class="sec"><b></b>后台入口</h2>
    <p class="sec-desc">可以把后台整体搬到自定义路径，设置后真实的 /admin/ 目录对外返回 404。</p>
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
    <button class="btn primary" type="submit">保存后台入口</button>
  </form>

  <form method="post" class="card" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="password">
    <?= $tabField('admin') ?>
    <h2 class="sec"><b></b>修改登录密码</h2>
    <p class="sec-desc">修改当前登录的管理员账号密码，至少 8 位。</p>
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
    <h2 class="sec"><b></b>运行环境</h2>
    <table>
      <tr><th style="width:180px">PHP 版本</th><td><?= e(PHP_VERSION) ?></td></tr>
      <tr><th>数据库驱动</th><td><?= e(config('db.driver')) ?></td></tr>
      <tr><th>安装时间</th><td><?= e(setting('installed_at', '—')) ?></td></tr>
      <tr><th>落地页目录</th><td><?= e(base_path() === '' ? '/' : base_path()) ?></td></tr>
      <tr><th>后台执行</th><td><?= link_check_can_background() ? 'PHP-FPM（fastcgi_finish_request 可用）' : '不支持 fastcgi_finish_request，访客触发不可用' ?></td></tr>
      <tr><th>迅雷检测</th><td><?= xl_chrome_enabled() ? '无头浏览器（CDP）：' . e(xl_chrome_path()) : '未配置（迅雷链接记为「无法确认」）' ?></td></tr>
    </table>
  </div>
</section>

<!-- 系统升级 -->
<section class="set-pane<?= $activeTab === 'system' ? ' on' : '' ?>" data-pane="system">
  <div class="card">
    <h2 class="sec"><b></b>系统升级</h2>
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
</section>

<script>
(function () {
  var nav = document.getElementById('setTabs');
  if (!nav) { return; }
  var tabs = Array.prototype.slice.call(nav.querySelectorAll('.set-tab'));
  var panes = Array.prototype.slice.call(document.querySelectorAll('.set-pane'));

  function show(name) {
    var exists = panes.some(function (p) { return p.getAttribute('data-pane') === name; });
    if (!exists) { name = 'basic'; }
    tabs.forEach(function (t) { t.classList.toggle('on', t.getAttribute('data-pane') === name); });
    panes.forEach(function (p) { p.classList.toggle('on', p.getAttribute('data-pane') === name); });
  }

  tabs.forEach(function (t) {
    t.addEventListener('click', function (e) {
      if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) { return; }
      e.preventDefault();
      show(t.getAttribute('data-pane'));
      try { history.replaceState(null, '', '?tab=' + encodeURIComponent(t.getAttribute('data-pane'))); } catch (err) {}
    });
  });

  var hash = (location.hash || '').replace(/^#/, '');
  if (hash === 'xlchrome') { hash = 'linkcheck'; }
  if (hash && panes.some(function (p) { return p.getAttribute('data-pane') === hash; })) {
    show(hash);
  }
})();

(function () {
  var openBtn = document.getElementById('xlHelpOpen');
  var modal   = document.getElementById('xlHelpModal');
  if (!openBtn || !modal) { return; }
  var closeBtn = document.getElementById('xlHelpClose');
  function show() { modal.classList.add('on'); document.body.style.overflow = 'hidden'; }
  function hide() { modal.classList.remove('on'); document.body.style.overflow = ''; }
  openBtn.addEventListener('click', show);
  if (closeBtn) { closeBtn.addEventListener('click', hide); }
  modal.addEventListener('click', function (e) { if (e.target === modal) { hide(); } });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && modal.classList.contains('on')) { hide(); }
  });
})();

document.querySelectorAll('[data-copy]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var text = btn.getAttribute('data-copy');
    var done = function () {
      var old = btn.textContent;
      btn.textContent = '已复制';
      setTimeout(function () { btn.textContent = old; }, 1200);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { window.prompt('复制此地址：', text); });
    } else {
      window.prompt('复制此地址：', text);
    }
  });
});
</script>
<?php admin_end(); ?>
