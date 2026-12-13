<?php
require __DIR__ . '/_auth.php';
require_admin();

/* ---------- 批量操作 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $id     = (int) ($_POST['id'] ?? 0);

        if ($id > 0 && $action === 'toggle') {
            db_exec('UPDATE hl_resources SET status = CASE WHEN status = 1 THEN 0 ELSE 1 END, updated_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
            flash('已更新该资源的启用状态。');
        } elseif ($id > 0 && $action === 'delete') {
            db_exec('DELETE FROM hl_resources WHERE id = ?', [$id]);
            db_exec('DELETE FROM hl_visits WHERE resource_id = ?', [$id]);
            flash('资源已删除。');
        } else {
            flash('未知操作。', 'err');
        }
    }
    header('Location: ' . admin_url('index.php') . (isset($_GET['q']) ? '?q=' . urlencode((string) $_GET['q']) : ''));
    exit;
}

/* ---------- 列表查询 ---------- */
$q       = trim((string) ($_GET['q'] ?? ''));
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$where  = '';
$params = [];
if ($q !== '') {
    $where  = ' WHERE title LIKE ? OR code LIKE ? OR share_url LIKE ?';
    $like   = '%' . $q . '%';
    $params = [$like, $like, $like];
}

$totalRows = (int) db_value('SELECT COUNT(*) FROM hl_resources' . $where, $params, 0);
$pages     = max(1, (int) ceil($totalRows / $perPage));
$page      = min($page, $pages);
$offset    = ($page - 1) * $perPage;

$rows = db_all(
    'SELECT * FROM hl_resources' . $where . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . $offset,
    $params
);

$statTotal  = (int) db_value('SELECT COUNT(*) FROM hl_resources', [], 0);
$statActive = (int) db_value('SELECT COUNT(*) FROM hl_resources WHERE status = 1', [], 0);
$statViews  = (int) db_value('SELECT COALESCE(SUM(views),0) FROM hl_resources', [], 0);
$statToday  = (int) db_value('SELECT COUNT(*) FROM hl_visits WHERE created_at >= ?', [date('Y-m-d 00:00:00')], 0);

$themes = config('theme', []);

// 归属用户
$uids = [];
foreach ($rows as $r) { if ((int) $r['user_id'] > 0) { $uids[(int) $r['user_id']] = true; } }
$userMap = [];
if ($uids) {
    $in = implode(',', array_keys($uids));
    foreach (db_all('SELECT id, email FROM hl_users WHERE id IN (' . $in . ')') as $u) {
        $userMap[(int) $u['id']] = $u['email'];
    }
}

admin_head('资源管理', 'resources');
?>
<div class="page-head">
  <h1>资源管理</h1>
  <span class="sub">共 <?= $statTotal ?> 条资源</span>
  <span class="spacer"></span>
  <a class="btn primary" href="<?= e(admin_url('edit.php')) ?>">+ 新建资源</a>
</div>

<div class="stats">
  <div class="stat"><b><?= $statTotal ?></b><span>资源总数</span></div>
  <div class="stat"><b><?= $statActive ?></b><span>启用中</span></div>
  <div class="stat"><b><?= $statViews ?></b><span>累计访问</span></div>
  <div class="stat"><b><?= $statToday ?></b><span>今日访问</span></div>
</div>

<div class="card">
  <form class="searchbar" method="get">
    <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="搜索资源名称 / 短码 / 分享链接">
    <button class="btn" type="submit">搜索</button>
    <?php if ($q !== ''): ?><a class="btn" href="<?= e(admin_url('index.php')) ?>">重置</a><?php endif; ?>
  </form>

  <?php if (!$rows): ?>
    <div class="empty">暂无资源，点击右上角「新建资源」开始。</div>
  <?php else: ?>
  <table class="resp">
    <thead>
      <tr>
        <th style="width:56px">ID</th>
        <th>资源</th>
        <th style="width:96px">来源</th>
        <th style="width:120px">创建者</th>
        <th style="width:190px">短链</th>
        <th style="width:76px">访问</th>
        <th style="width:72px">状态</th>
        <th style="width:242px">操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <?php
        $t      = $themes[$r['netdisk']] ?? $themes['quark'];
        $link   = short_link((string) $r['code']);
        $active = (int) $r['status'] === 1;
      ?>
      <tr>
        <td><?= (int) $r['id'] ?></td>
        <td class="title">
          <span class="t" title="<?= e($r['title']) ?>"><?= e($r['title']) ?></span>
          <span class="u" title="<?= e($r['share_url']) ?>"><?= e($r['share_url'] !== '' ? $r['share_url'] : '（未填写分享链接）') ?></span>
        </td>
        <td><span class="tag <?= e($r['netdisk']) ?>"><?= e($t['label']) ?></span></td>
        <td><?php if ((int) $r['user_id'] > 0): ?><span style="font-size:12px"><?= e($userMap[(int) $r['user_id']] ?? '已删除用户') ?></span><?php else: ?><span class="tag off">站长</span><?php endif; ?></td>
        <td>
          <a href="<?= e($link) ?>" target="_blank" rel="noopener"><span class="code">/<?= e($r['code']) ?></span></a>
        </td>
        <td><?= (int) $r['views'] ?></td>
        <td><?= $active ? '<span class="tag">启用</span>' : '<span class="tag off">停用</span>' ?></td>
        <td>
          <div class="actions">
            <button class="btn sm" type="button" data-copy="<?= e($link) ?>">复制</button>
            <a class="btn sm" href="<?= e(admin_url('edit.php')) ?>?id=<?= (int) $r['id'] ?>">编辑</a>
            <form class="inline" method="post" onsubmit="return true;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn sm" type="submit"><?= $active ? '停用' : '启用' ?></button>
            </form>
            <form class="inline" method="post" onsubmit="return confirm('确定删除这条资源？删除后短链立即失效，且不可恢复。');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn sm danger" type="submit">删除</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($pages > 1): ?>
  <div class="pager">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
      <?php if ($i === $page): ?>
        <span class="cur"><?= $i ?></span>
      <?php else: ?>
        <a href="<?= e(admin_url('index.php')) ?>?page=<?= $i ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>"><?= $i ?></a>
      <?php endif; ?>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<script>
document.querySelectorAll('[data-copy]').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var text = btn.getAttribute('data-copy');
    var done = function () {
      var old = btn.textContent;
      btn.textContent = '已复制';
      setTimeout(function () { btn.textContent = old; }, 1200);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, function () { window.prompt('复制此短链：', text); });
    } else {
      window.prompt('复制此短链：', text);
    }
  });
});
</script>
<?php admin_end(); ?>
