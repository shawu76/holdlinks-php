<?php
/**
 * 系统升级（后台独立页面）
 *
 * 取代原先在 install.php 里的升级入口：
 *   - 安装锁存在后 install.php 直接 403，升级只能在这里做
 *   - 支持补写安装锁、执行数据库迁移、查看更新日志
 */
require __DIR__ . '/_auth.php';

$notice     = '';
$noticeType = 'ok';

/* 升级期间允许未登录访问本页，否则会被守卫拦截成死循环 */
$isLogged  = current_admin() !== null;
$dbVer     = hl_db_version(db());
$latest    = hl_latest_version();
$codeVer   = hl_code_version(db());
$needDb    = $dbVer < $latest;
$needCode  = (HL_VERSION !== '' && $codeVer !== HL_VERSION);
$needUpgrade = $needDb || $needCode;

/* ---------- 执行升级 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_upgrade'])) {
    if (!$isLogged) {
        $notice     = '请先登录后台再执行升级。';
        $noticeType = 'err';
    } elseif (!csrf_verify()) {
        $notice     = '页面已过期，请重新提交。';
        $noticeType = 'err';
    } else {
        $r = run_migrations(db(), (string) config('db.driver'), true);
        if ($r['errors']) {
            $notice     = '升级中断：' . implode('；', $r['errors']);
            $noticeType = 'err';
        } else {
            // 迁移成功 → 记录代码版本 + 刷新安装锁
            hl_set_code_version(db(), HL_VERSION);
            install_lock_write();

            $notice     = '升级完成：数据库结构 v' . $r['from'] . ' → v' . $r['to']
                . '（本次应用 ' . count($r['applied']) . ' 项），已恢复访问。';
            $noticeType = 'ok';

            $dbVer       = $r['to'];
            $codeVer     = HL_VERSION;
            $needDb      = $dbVer < $latest;
            $needCode    = false;
            $needUpgrade = $needDb;
        }
    }
}

/* ---------- 补写安装锁 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['write_lock'])) {
    if (!$isLogged) {
        $notice     = '请先登录后台。';
        $noticeType = 'err';
    } elseif (!csrf_verify()) {
        $notice     = '页面已过期，请重新提交。';
        $noticeType = 'err';
    } elseif (install_lock_write()) {
        $notice     = '安装锁已生成：' . str_replace(HL_ROOT, '', install_lock_file());
        $noticeType = 'ok';
    } else {
        $notice     = '写入失败：install 目录不可写，请检查权限（建议 755）。';
        $noticeType = 'err';
    }
}

/* ---------- 待执行的迁移 ---------- */
$pending = [];
foreach (hl_migrations() as $v => $m) {
    if ((int) $v > $dbVer) {
        $pending[] = ['version' => (int) $v, 'title' => (string) ($m['title'] ?? '')];
    }
}

$logs    = hl_changelog();
$locked  = install_lock_exists();
$lockRel = str_replace(HL_ROOT, '', install_lock_file());

admin_head('系统升级', 'upgrade');
?>
<div class="page-head">
  <h1>系统升级</h1>
  <span class="sub">版本状态、结构升级与更新日志</span>
</div>

<?php if ($notice !== ''): ?>
  <div class="alert <?= $noticeType === 'err' ? 'err' : 'ok' ?>" style="margin-bottom:16px"><?= e($notice) ?></div>
<?php endif; ?>

<?php if ($needUpgrade): ?>
  <div class="alert err" style="margin-bottom:16px">
    <b>系统需要升级后才能使用</b>
    —— 升级完成前，前台、后台其他页面与接口都会被自动跳转到本页。
  </div>
<?php else: ?>
  <div class="alert ok" style="margin-bottom:16px">
    <b>当前已是最新版本，无需升级。</b>
  </div>
<?php endif; ?>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">版本状态</h2>
  <table class="resp">
    <tr><th style="width:180px">代码版本</th>
      <td>v<?= e(HL_VERSION) ?> <span class="hint">构建 <?= e(HL_BUILD) ?></span></td></tr>
    <tr><th>数据库结构</th>
      <td>v<?= (int) $dbVer ?> / 需要 v<?= (int) $latest ?>
        <?php if ($needDb): ?><span class="tag off" style="margin-left:6px">落后 <?= (int) $latest - (int) $dbVer ?> 个版本</span><?php endif; ?>
      </td></tr>
    <tr><th>版本记录</th>
      <td><?= $codeVer === '' ? '<span class="tag off">未记录</span>' : 'v' . e($codeVer) ?>
        <?php if ($needCode): ?><span class="tag off" style="margin-left:6px">与代码不一致</span><?php endif; ?>
      </td></tr>
    <tr><th>安装锁</th>
      <td><?= $locked
            ? '已锁定 · <code>' . e($lockRel) . '</code>'
            : '<span class="tag off">未生成</span>' ?></td></tr>
  </table>

  <?php if ($needUpgrade): ?>
  <form method="post" style="margin-top:16px"
        onsubmit="return confirm('将执行数据库结构升级，重复执行是安全的。继续？');">
    <?= csrf_field() ?>
    <button class="btn primary" type="submit" name="do_upgrade" value="1">立即升级</button>
  </form>
  <?php else: ?>
  <form method="post" style="margin-top:16px">
    <?= csrf_field() ?>
    <button class="btn ghost" type="submit" name="do_upgrade" value="1">重新检查结构</button>
  </form>
  <?php endif; ?>
</div>

<?php if ($pending): ?>
<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">待执行的迁移（<?= count($pending) ?> 项）</h2>
  <table class="resp">
    <thead><tr><th style="width:90px">版本</th><th>内容</th></tr></thead>
    <tbody>
      <?php foreach ($pending as $p): ?>
      <tr><td><b>v<?= (int) $p['version'] ?></b></td><td><?= e($p['title']) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p class="hint" style="margin:12px 0 0">升级按版本顺序执行，只新增表或字段，不会修改、删除已有数据。</p>
</div>
<?php endif; ?>

<?php if (!$locked): ?>
<div class="card">
  <h2 style="font-size:15px;margin:0 0 12px">补写安装锁</h2>
  <p class="hint" style="margin:0 0 14px">
    锁文件用于锁定 <code>install.php</code>，防止他人打开安装向导重装或清空数据。
    当前未生成，建议补上。
  </p>
  <form method="post">
    <?= csrf_field() ?>
    <button class="btn" type="submit" name="write_lock" value="1">生成 <?= e($lockRel) ?></button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">更新日志</h2>
  <?php foreach ($logs as $i => $log): ?>
    <?php $isCur = ($log['version'] ?? '') === HL_VERSION; ?>
    <div style="padding:14px 0;<?= $i > 0 ? 'border-top:1px solid #eef1f7' : '' ?>">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <b style="font-size:14px">v<?= e((string) $log['version']) ?></b>
        <?php if ($isCur): ?><span class="tag" style="background:#eef3ff;color:#0d53ff">当前版本</span><?php endif; ?>
        <span class="hint"><?= e((string) $log['date']) ?></span>
        <span style="font-size:13px;color:#39404d"><?= e((string) $log['title']) ?></span>
      </div>
      <ul style="margin:8px 0 0;padding-left:20px;font-size:13px;line-height:1.9;color:#4d5561">
        <?php foreach ((array) $log['items'] as $item): ?>
          <li><?= e((string) $item) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endforeach; ?>
</div>
<?php admin_end(); ?>
