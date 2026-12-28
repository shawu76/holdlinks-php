<?php
require __DIR__ . '/_auth.php';
require_admin();

$notice     = '';
$noticeType = 'ok';
$restoreInfo = null;

/* ---------- 导出 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_export'])) {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
        header('Location: ' . admin_url('backup.php'));
        exit;
    }

    $payload = backup_build([
        'visits' => (int) ($_POST['with_visits'] ?? 0) === 1,
        'admins' => (int) ($_POST['with_admins'] ?? 0) === 1,
    ]);

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        flash('生成备份失败：' . json_last_error_msg(), 'err');
        header('Location: ' . admin_url('backup.php'));
        exit;
    }

    $name = 'holdlinks-backup-' . date('Ymd-His') . '.json';

    // 同时存一份到 data/backup（可写时），方便服务器侧留档
    $dir = backup_dir();
    if ($dir !== '') {
        @file_put_contents($dir . '/' . $name, $json);
    }

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . strlen($json));
    header('Cache-Control: no-store');
    echo $json;
    exit;
}

/* ---------- 恢复 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_restore'])) {
    if (!csrf_verify()) {
        $notice     = '页面已过期，请重试。';
        $noticeType = 'err';
    } elseif (empty($_FILES['file']['tmp_name']) || ($_FILES['file']['error'] ?? 1) !== 0) {
        $notice     = '请选择要恢复的备份文件（.json）。';
        $noticeType = 'err';
    } else {
        $raw = (string) @file_get_contents($_FILES['file']['tmp_name']);
        $payload = json_decode($raw, true);

        if (!is_array($payload) || empty($payload['data'])) {
            $notice     = '文件不是有效的备份（无法解析 JSON 或缺少 data 字段）。';
            $noticeType = 'err';
        } elseif (($_POST['confirm'] ?? '') !== 'yes') {
            $notice     = '请先勾选「我已确认要覆盖当前数据」。';
            $noticeType = 'err';
        } else {
            $r = backup_restore($payload, [
                'replace_domain' => (int) ($_POST['replace_domain'] ?? 1) === 1,
                'keep_admins'    => (int) ($_POST['keep_admins'] ?? 1) === 1,
            ]);

            if ($r['ok']) {
                $notice     = '恢复完成，域名替换 ' . (int) $r['replaced'] . ' 处。';
                $noticeType = 'ok';
                $restoreInfo = [
                    'stats'    => $r['stats'],
                    'replaced' => $r['replaced'],
                    'meta'     => $payload['meta'] ?? [],
                ];
            } else {
                $notice     = $r['msg'];
                $noticeType = 'err';
            }
        }
    }
}

/* ---------- 概览 ---------- */
$counts = [];
foreach (backup_tables() as $t => $meta) {
    $counts[$t] = (int) db_value('SELECT COUNT(*) FROM ' . $t, [], 0);
}

$dir      = backup_dir();
$localFiles = [];
if ($dir !== '') {
    foreach ((array) glob($dir . '/*.json') as $f) {
        $localFiles[] = ['name' => basename($f), 'size' => (int) @filesize($f), 'time' => (int) @filemtime($f)];
    }
    usort($localFiles, function ($a, $b) {
        return $b['time'] <=> $a['time'];
    });
}

admin_head('数据备份', 'backup');
?>
<div class="page-head">
  <h1>数据备份</h1>
  <span class="sub">导出 / 恢复用户、短链、卡密与站点设置</span>
</div>

<?php if ($notice !== ''): ?>
  <div class="alert <?= $noticeType === 'err' ? 'err' : 'ok' ?>" style="margin-bottom:16px"><?= e($notice) ?></div>
<?php endif; ?>

<?php if ($restoreInfo): ?>
<div class="card">
  <h2 style="font-size:15px;margin:0 0 12px">恢复结果</h2>
  <table class="resp">
    <thead><tr><th>数据表</th><th>导入行数</th></tr></thead>
    <tbody>
      <?php foreach ($restoreInfo['stats'] as $t => $n): ?>
      <tr><td><?= e(backup_tables()[$t]['label'] ?? $t) ?> <span class="hint"><?= e($t) ?></span></td><td><?= (int) $n ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p class="hint" style="margin:12px 0 0">
    源站域名：<code><?= e((string) ($restoreInfo['meta']['origin'] ?? '未知')) ?></code>
    · 已替换为 <code><?= e(site_origin() . base_path()) ?></code>
    · 共替换 <?= (int) $restoreInfo['replaced'] ?> 处
  </p>
</div>
<?php endif; ?>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 12px">当前数据量</h2>
  <table class="resp">
    <thead><tr><th>数据表</th><th>行数</th></tr></thead>
    <tbody>
      <?php foreach ($counts as $t => $n): ?>
      <tr><td><?= e(backup_tables()[$t]['label'] ?? $t) ?> <span class="hint"><?= e($t) ?></span></td><td><?= $n ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 12px">导出备份</h2>
  <p class="hint" style="margin:0 0 14px">
    导出一个 <code>.json</code> 文件，包含站点设置、用户、短链、卡密。换服务器或换域名时用它恢复即可。
  </p>
  <form method="post">
    <?= csrf_field() ?>
    <div class="grid2">
      <div class="field">
        <label for="with_visits">访问记录</label>
        <select class="input" id="with_visits" name="with_visits">
          <option value="0">不导出（文件更小，推荐）</option>
          <option value="1">一并导出（数据量大）</option>
        </select>
      </div>
      <div class="field">
        <label for="with_admins">后台管理员</label>
        <select class="input" id="with_admins" name="with_admins">
          <option value="0">不导出（新站沿用现有账号）</option>
          <option value="1">一并导出</option>
        </select>
      </div>
    </div>
    <button class="btn primary" type="submit" name="do_export" value="1">下载备份文件</button>
  </form>
  <?php if ($dir === ''): ?>
    <p class="hint" style="margin:12px 0 0;color:#8a6516">
      提示：<code>data/backup</code> 目录不可写，备份只会直接下载，不会在服务器留档。
    </p>
  <?php endif; ?>
</div>

<?php if ($localFiles): ?>
<div class="card">
  <h2 style="font-size:15px;margin:0 0 12px">服务器上的备份（data/backup）</h2>
  <table class="resp">
    <thead><tr><th>文件</th><th style="width:110px">大小</th><th style="width:170px">时间</th></tr></thead>
    <tbody>
      <?php foreach (array_slice($localFiles, 0, 20) as $f): ?>
      <tr>
        <td class="mono" style="font-family:ui-monospace,Consolas,monospace;font-size:12.5px"><?= e($f['name']) ?></td>
        <td><?= number_format($f['size'] / 1024, 1) ?> KB</td>
        <td class="hint"><?= e(date('Y-m-d H:i:s', $f['time'])) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 12px">恢复数据</h2>
  <div class="alert err" style="margin-bottom:14px">
    <b>恢复会清空并覆盖当前所有用户、短链、卡密与站点设置</b>，操作不可撤销。建议先导出一份当前数据再恢复。
  </div>
  <form method="post" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="field">
      <label for="file">备份文件 <span class="hint">.json</span></label>
      <input class="input" id="file" name="file" type="file" accept=".json,application/json" required>
    </div>
    <div class="grid2">
      <div class="field">
        <label for="replace_domain">域名替换</label>
        <select class="input" id="replace_domain" name="replace_domain">
          <option value="1">自动把旧域名换成本站域名（推荐）</option>
          <option value="0">保持原样，不替换</option>
        </select>
      </div>
      <div class="field">
        <label for="keep_admins">后台管理员</label>
        <select class="input" id="keep_admins" name="keep_admins">
          <option value="1">保留本站现有管理员（推荐）</option>
          <option value="0">用备份里的管理员覆盖</option>
        </select>
      </div>
    </div>
    <label style="display:flex;align-items:flex-start;gap:8px;font-size:13px;margin:0 0 14px">
      <input type="checkbox" name="confirm" value="yes" style="margin-top:4px">
      <span>我已确认要覆盖当前数据</span>
    </label>
    <button class="btn danger" type="submit" name="do_restore" value="1"
            onclick="return confirm('恢复将清空当前数据，确定继续？');">开始恢复</button>
  </form>
</div>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 12px">域名替换规则</h2>
  <p class="hint" style="margin:0 0 10px">
    恢复时会把备份中出现的旧站地址统一替换成当前站地址，覆盖以下形态：
  </p>
  <table class="resp">
    <thead><tr><th style="width:46%">备份中的旧地址</th><th>恢复后</th></tr></thead>
    <tbody>
      <tr><td class="mono">https://old.com/短码</td><td class="mono">https://new.com/短码</td></tr>
      <tr><td class="mono">http://old.com</td><td class="mono">https://new.com</td></tr>
      <tr><td class="mono">old.com</td><td class="mono">new.com</td></tr>
      <tr><td class="mono">子目录 old.com/sub</td><td class="mono">new.com（按当前站点根）</td></tr>
    </tbody>
  </table>
  <p class="hint" style="margin:12px 0 0">
    同时会把「短链域名」设置清空，让所有短链自动使用当前域名；
    页脚、协议等绝对地址也会一并替换。网盘分享链接（pan.baidu.com 等）不受影响。
  </p>
</div>
<?php admin_end(); ?>
