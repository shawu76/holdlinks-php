<?php
require __DIR__ . '/_auth.php';
require_admin();

/* ---------- 生成 / 删除 ---------- */
$generated = [];
$genBatch  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
        header('Location: ' . admin_url('cards.php'));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'generate') {
        $count = max(1, min(500, (int) ($_POST['count'] ?? 1)));
        $type  = (string) ($_POST['type'] ?? 'quota') === 'vip' ? 'vip' : 'quota';
        $value = max(1, (int) ($_POST['value'] ?? 1));
        $note  = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 32);
        $batch = 'B' . date('ymdHis');
        $now   = date('Y-m-d H:i:s');

        $made = [];
        for ($i = 0; $i < $count; $i++) {
            for ($try = 0; $try < 8; $try++) {
                $code = gen_card_code(16);
                if (!db_row('SELECT id FROM hl_cards WHERE code = ? LIMIT 1', [$code])) {
                    break;
                }
                $code = '';
            }
            if ($code === '') {
                continue;
            }
            db_exec(
                'INSERT INTO hl_cards (code, type, value, status, batch_no, used_by, used_at, created_at) VALUES (?, ?, ?, 0, ?, 0, NULL, ?)',
                [$code, $type, $value, $batch . ($note !== '' ? '-' . $note : ''), $now]
            );
            $made[] = $code;
        }

        if ($made) {
            $generated = $made;
            $genBatch  = $batch;
            flash('已生成 ' . count($made) . ' 张' . ($type === 'vip' ? '会员' : '额度') . '卡密。');
        } else {
            flash('生成失败，请重试。', 'err');
        }
        // 生成结果在本次请求内直接展示，不走跳转
        $GLOBALS['hl_generated'] = $generated;
    }

    if ($action === 'delete_unused') {
        $n = (int) db_value('SELECT COUNT(*) FROM hl_cards WHERE status = 0', [], 0);
        db_exec('DELETE FROM hl_cards WHERE status = 0', []);
        flash('已清空 ' . $n . ' 张未使用的卡密。');
        header('Location: ' . admin_url('cards.php'));
        exit;
    }

    if ($action === 'delete' && (int) ($_POST['id'] ?? 0) > 0) {
        $id = (int) $_POST['id'];
        db_exec('DELETE FROM hl_cards WHERE id = ? AND status = 0', [$id]);
        flash('已删除该卡密。');
        header('Location: ' . admin_url('cards.php'));
        exit;
    }

    if ($action !== 'generate') {
        header('Location: ' . admin_url('cards.php'));
        exit;
    }
}

/* ---------- 列表 ---------- */
$status = (string) ($_GET['status'] ?? 'all');
$q      = trim((string) ($_GET['q'] ?? ''));
$page   = max(1, (int) ($_GET['page'] ?? 1));
$per    = 30;

$where  = ' WHERE 1=1';
$params = [];
if ($status === 'unused') {
    $where .= ' AND status = 0';
} elseif ($status === 'used') {
    $where .= ' AND status = 1';
}
if ($q !== '') {
    $where   .= ' AND (code LIKE ? OR batch_no LIKE ?)';
    $params[] = '%' . $q . '%';
    $params[] = '%' . $q . '%';
}

$total = (int) db_value('SELECT COUNT(*) FROM hl_cards' . $where, $params, 0);
$pages = max(1, (int) ceil($total / $per));
$page  = min($page, $pages);
$rows  = db_all(
    'SELECT * FROM hl_cards' . $where . ' ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per),
    $params
);

$stat = [
    'all'    => (int) db_value('SELECT COUNT(*) FROM hl_cards', [], 0),
    'unused' => (int) db_value('SELECT COUNT(*) FROM hl_cards WHERE status = 0', [], 0),
    'used'   => (int) db_value('SELECT COUNT(*) FROM hl_cards WHERE status = 1', [], 0),
];

$userIds = [];
foreach ($rows as $r) {
    if ((int) $r['used_by'] > 0) {
        $userIds[(int) $r['used_by']] = true;
    }
}
$userMap = [];
if ($userIds) {
    foreach (db_all('SELECT id, email FROM hl_users WHERE id IN (' . implode(',', array_keys($userIds)) . ')') as $u) {
        $userMap[(int) $u['id']] = $u['email'];
    }
}

admin_head('卡密管理', 'cards');
?>
<div class="page-head">
  <h1>卡密管理</h1>
  <span class="sub">共 <?= $stat['all'] ?> 张 · 未使用 <?= $stat['unused'] ?> · 已使用 <?= $stat['used'] ?></span>
</div>

<?php if ($generated): ?>
<div class="card">
  <h2 style="font-size:15px;margin:0 0 10px">本次生成的卡密（<?= count($generated) ?> 张，批次 <?= e($genBatch) ?>）</h2>
  <p class="hint" style="margin:0 0 12px">请立即复制保存，页面刷新后只能到下方列表里查。</p>
  <textarea id="genOut" readonly style="width:100%;height:150px;border:1px solid #e5e9f2;border-radius:8px;
    padding:10px 12px;font-family:ui-monospace,Consolas,monospace;font-size:13px;line-height:1.7;
    color:#1f2430;background:#fafbfc;resize:vertical"><?php
      foreach ($generated as $c) { echo card_display($c), "\n"; }
    ?></textarea>
  <div style="margin-top:10px;display:flex;gap:8px">
    <button class="btn primary" type="button" id="copyGen">复制全部</button>
    <button class="btn" type="button" id="dlGen">下载 .txt</button>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">生成卡密</h2>
  <form method="post" class="grid2">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="generate">
    <div class="field">
      <label for="count">生成数量 <span class="hint">1 ~ 500</span></label>
      <input class="input" id="count" name="count" type="number" min="1" max="500" value="10" required>
    </div>
    <div class="field">
      <label for="type">卡密类型</label>
      <select class="input" id="type" name="type">
        <option value="quota">额度卡（增加短链额度）</option>
        <option value="vip">会员卡（延长会员天数）</option>
      </select>
    </div>
    <div class="field">
      <label for="value">面值 <span class="hint">额度卡填条数，会员卡填天数</span></label>
      <input class="input" id="value" name="value" type="number" min="1" value="10" required>
    </div>
    <div class="field">
      <label for="note">备注 <span class="hint">选填，写进批次号方便区分</span></label>
      <input class="input" id="note" name="note" type="text" maxlength="32" placeholder="如：双十二活动">
    </div>
    <div class="field" style="grid-column:1/-1">
      <button class="btn primary" type="submit">生成</button>
    </div>
  </form>
</div>

<div class="card">
  <form class="searchbar" method="get" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
    <input type="hidden" name="status" value="<?= e($status) ?>">
    <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="搜索卡密 / 批次号" style="max-width:260px">
    <button class="btn" type="submit">搜索</button>
    <span style="margin-left:auto;display:flex;gap:6px">
      <?php foreach (['all' => '全部', 'unused' => '未使用', 'used' => '已使用'] as $k => $label): ?>
        <a class="btn sm <?= $status === $k ? 'primary' : '' ?>"
           href="<?= e(admin_url('cards.php')) ?>?status=<?= $k ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>"><?= $label ?></a>
      <?php endforeach; ?>
    </span>
  </form>

  <?php if (!$rows): ?>
    <div class="empty">还没有卡密，用上面的表单生成一批。</div>
  <?php else: ?>
  <table class="resp">
    <thead>
      <tr>
        <th style="width:220px">卡密</th>
        <th style="width:110px">类型</th>
        <th style="width:90px">面值</th>
        <th style="width:90px">状态</th>
        <th>使用人</th>
        <th style="width:150px">批次</th>
        <th style="width:70px">操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <tr>
        <td class="mono" style="font-family:ui-monospace,Consolas,monospace;font-size:12.5px"><?= e(card_display((string) $r['code'])) ?></td>
        <td><?= $r['type'] === 'vip' ? '<span class="tag">会员卡</span>' : '<span class="tag off">额度卡</span>' ?></td>
        <td><?= (int) $r['value'] ?><?= $r['type'] === 'vip' ? ' 天' : ' 条' ?></td>
        <td><?= (int) $r['status'] === 1 ? '<span style="color:#7b8492">已使用</span>' : '<span style="color:#0a8f4d">未使用</span>' ?></td>
        <td class="hint"><?= (int) $r['used_by'] > 0 ? e($userMap[(int) $r['used_by']] ?? ('用户#' . (int) $r['used_by'])) : '—' ?>
          <?= $r['used_at'] ? '<br>' . e((string) $r['used_at']) : '' ?></td>
        <td class="hint"><?= e((string) $r['batch_no']) ?></td>
        <td>
          <?php if ((int) $r['status'] === 0): ?>
          <form method="post" onsubmit="return confirm('删除这张未使用的卡密？');">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
            <button class="btn sm danger" type="submit">删除</button>
          </form>
          <?php else: ?>—<?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>

  <?php if ($pages > 1): ?>
  <div style="display:flex;gap:6px;justify-content:center;margin-top:14px">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
      <a class="btn sm <?= $i === $page ? 'primary' : '' ?>"
         href="<?= e(admin_url('cards.php')) ?>?status=<?= e($status) ?>&page=<?= $i ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <?php if ($stat['unused'] > 0): ?>
  <form method="post" style="margin-top:14px" onsubmit="return confirm('将删除全部 <?= $stat['unused'] ?> 张未使用的卡密，确定？');">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="delete_unused">
    <button class="btn danger" type="submit">清空未使用卡密</button>
  </form>
  <?php endif; ?>
</div>

<script>
(function () {
  var out = document.getElementById('genOut');
  if (!out) { return; }
  var copy = document.getElementById('copyGen');
  var dl   = document.getElementById('dlGen');
  copy.addEventListener('click', function () {
    out.select();
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(out.value).then(function () {
        copy.textContent = '已复制';
        setTimeout(function () { copy.textContent = '复制全部'; }, 1200);
      }, function () { document.execCommand('copy'); });
    } else { document.execCommand('copy'); }
  });
  dl.addEventListener('click', function () {
    var blob = new Blob([out.value], { type: 'text/plain;charset=utf-8' });
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'cards-<?= e($genBatch) ?>.txt';
    a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
  });
})();
</script>
<?php admin_end(); ?>
