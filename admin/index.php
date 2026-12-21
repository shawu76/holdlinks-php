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
        } elseif ($id > 0 && $action === 'check') {
            // 立即检测这一条的分享链接
            $row = db_row('SELECT * FROM hl_resources WHERE id = ?', [$id]);
            if (!$row) {
                flash('资源不存在。', 'err');
            } else {
                $r = link_check_row($row, 8);
                flash(
                    '检测结果：' . link_state_label($r['state']) . ($r['msg'] !== '' ? '（' . $r['msg'] . '）' : ''),
                    $r['state'] === HL_LINK_DEAD ? 'err' : 'ok'
                );
            }
        } elseif ($action === 'check_all') {
            // 检测一批到期的链接
            $r = link_check_run(link_check_batch(), 30);
            flash('已检测 ' . $r['checked'] . ' 条：正常 ' . $r['ok'] . '、已失效 ' . $r['dead'] . '、无法确认 ' . $r['unknown']
                . ($r['left'] > 0 ? '；还有 ' . $r['left'] . ' 条待检，之后会自动继续' : '') . '。');
        } else {
            flash('未知操作。', 'err');
        }
    }
    // 跳回原来的筛选与页码
    $keep = [];
    foreach (['q', 'state', 'page'] as $k) {
        if (isset($_GET[$k]) && (string) $_GET[$k] !== '') {
            $keep[$k] = (string) $_GET[$k];
        }
    }
    header('Location: ' . admin_url('index.php') . ($keep ? '?' . http_build_query($keep) : ''));
    exit;
}

/* ---------- 列表查询 ---------- */
$q       = trim((string) ($_GET['q'] ?? ''));
$state   = (string) ($_GET['state'] ?? '');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$conds  = [];
$params = [];
if ($q !== '') {
    $like    = '%' . $q . '%';
    $conds[] = '(title LIKE ? OR code LIKE ? OR share_url LIKE ?)';
    $params  = [$like, $like, $like];
}
if ($state === 'dead') {
    $conds[]  = 'check_state = ?';
    $params[] = HL_LINK_DEAD;
}
$where = $conds ? ' WHERE ' . implode(' AND ', $conds) : '';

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
$statDead   = (int) db_value('SELECT COUNT(*) FROM hl_resources WHERE status = 1 AND check_state = ?', [HL_LINK_DEAD], 0);
$pending    = link_check_pending();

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
  <form method="post" style="display:inline">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="check_all">
    <button class="btn" type="submit" title="立即检测一批到期的链接">检测到期链接<?= $pending > 0 ? '（' . $pending . '）' : '' ?></button>
  </form>
  <a class="btn primary" href="<?= e(admin_url('edit.php')) ?>">+ 新建资源</a>
</div>

<div class="stats">
  <div class="stat"><b><?= $statTotal ?></b><span>资源总数</span></div>
  <div class="stat"><b><?= $statActive ?></b><span>启用中</span></div>
  <a class="stat" href="<?= e(admin_url('index.php')) ?>?state=dead" style="color:inherit;text-decoration:none" title="只看检测失效的资源">
    <b style="color:<?= $statDead > 0 ? '#c22a24' : 'inherit' ?>"><?= $statDead ?></b><span>已失效</span>
  </a>
  <div class="stat"><b><?= $statViews ?></b><span>累计访问</span></div>
  <div class="stat"><b><?= $statToday ?></b><span>今日访问</span></div>
</div>

<div class="card">
  <form class="searchbar" method="get">
    <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="搜索资源名称 / 短码 / 分享链接">
    <select class="input" name="state" style="max-width:140px">
      <option value="">全部链接</option>
      <option value="dead" <?= $state === 'dead' ? 'selected' : '' ?>>已失效</option>
    </select>
    <button class="btn" type="submit">搜索</button>
    <?php if ($q !== '' || $state !== ''): ?><a class="btn" href="<?= e(admin_url('index.php')) ?>">重置</a><?php endif; ?>
  </form>

  <?php if ($state === 'dead'): ?>
  <div class="alert err" style="font-size:12.5px">
    只显示检测为<b>已失效</b>的资源。分享链接换好后点该行的「检测」立即复核，结果正常会自动解除标记。
  </div>
  <?php endif; ?>

  <?php if (!$rows): ?>
    <div class="empty"><?= $state === 'dead' ? '没有检测失效的资源。' : '暂无资源，点击右上角「新建资源」开始。' ?></div>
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
        <th style="width:104px">状态</th>
        <th style="width:300px">操作</th>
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
        <td>
          <?= $active ? '<span class="tag">启用</span>' : '<span class="tag off">停用</span>' ?>
          <div><?= link_state_badge($r, true) ?></div>
        </td>
        <td>
          <div class="actions" style="flex-wrap:nowrap">
            <button class="btn sm" type="button" data-copy="<?= e($link) ?>">复制</button>
            <a class="btn sm" href="<?= e(admin_url('edit.php')) ?>?id=<?= (int) $r['id'] ?>">编辑</a>
            <form class="inline" method="post" onsubmit="return true;">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn sm" type="submit"><?= $active ? '停用' : '启用' ?></button>
            </form>
            <form class="inline" method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="check">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn sm" type="submit" title="立即检测分享链接是否有效">检测</button>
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
        <a href="<?= e(admin_url('index.php')) ?>?page=<?= $i ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?><?= $state !== '' ? '&state=' . urlencode($state) : '' ?>"><?= $i ?></a>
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
