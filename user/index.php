<?php
require __DIR__ . '/_auth.php';
$user = require_user();

$themes = config('theme', []);

/* ============================================================
 * AJAX：手动获取资源名称
 * ========================================================== */
if (($_GET['ajax'] ?? '') === 'title') {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) {
        echo json_encode(['ok' => false, 'title' => '', 'msg' => '请求已过期，请刷新页面重试'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $text = trim((string) ($_POST['text'] ?? ''));
    if ($text === '') {
        echo json_encode(['ok' => false, 'title' => '', 'msg' => '请先粘贴分享链接'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $parsed = parse_share_text($text);
    if (!$parsed['ok']) {
        echo json_encode(['ok' => false, 'title' => '', 'msg' => '没有识别到有效的分享链接'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $got = fetch_share_title($parsed['url'], $parsed['netdisk'], 8);
    echo json_encode([
        'ok'    => $got['ok'],
        'title' => $got['title'],
        'msg'   => $got['ok'] ? '已获取到资源名称' : ('自动获取失败：' . $got['msg']),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ============================================================
 * 写操作
 * ========================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
        header('Location: index.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    /* ---------- 创建短链 ---------- */
    if ($action === 'create') {
        $text = trim((string) ($_POST['text'] ?? ''));
        if ($text === '') {
            flash('请先粘贴网盘分享内容。', 'err');
            header('Location: index.php');
            exit;
        }
        if (!user_quota_unlimited($user) && (int) $user['quota'] <= 0) {
            flash('剩余额度不足，请联系管理员增加额度。', 'err');
            header('Location: index.php');
            exit;
        }

        $parsed = parse_share_text($text);
        if (!$parsed['ok']) {
            flash('没有识别到有效的分享链接，请检查粘贴的内容。', 'err');
            header('Location: index.php');
            exit;
        }

        // 用户手填的名称优先
        $manualTitle = trim((string) ($_POST['name'] ?? ''));
        $fetchErr    = '';
        if ($manualTitle !== '') {
            $parsed['title'] = $manualTitle;
        } elseif (mb_strpos($parsed['title'], '未命名资源') === 0
            && (int) setting('auto_fetch_title', 1) === 1) {
            // 文案里没有名称 → 尝试从网盘抓一次
            $got = fetch_share_title($parsed['url'], $parsed['netdisk'], 6);
            if ($got['ok']) {
                $parsed['title'] = $got['title'];
            } else {
                $fetchErr = $got['msg'];
            }
        }

        $now  = date('Y-m-d H:i:s');
        $code = unique_code();
        db_exec(
            'INSERT INTO hl_resources (code, title, netdisk, share_url, description, accent, page_bg, status, views, user_id, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, ?, ?, ?)',
            [$code, $parsed['title'], $parsed['netdisk'], $parsed['url'], '', '', '', (int) $user['id'], $now, $now]
        );
        if (!user_quota_unlimited($user)) {
            db_exec('UPDATE hl_users SET quota = quota - 1 WHERE id = ?', [(int) $user['id']]);
        }

        $tip = '创建成功：' . short_link($code);
        if (mb_strpos($parsed['title'], '未命名资源') === 0) {
            $tip .= $fetchErr !== ''
                ? '（自动获取名称失败：' . $fetchErr . '，可在列表里点铅笔补上）'
                : '（未识别到资源名称，可在列表里点铅笔补上）';
        }
        flash($tip, $fetchErr !== '' ? 'err' : 'ok');
        header('Location: index.php');
        exit;
    }

    /* ---------- 删除单条 ---------- */
    if ($action === 'delete') {
        $id  = (int) ($_POST['id'] ?? 0);
        $row = db_row('SELECT * FROM hl_resources WHERE id = ? AND user_id = ?', [$id, (int) $user['id']]);
        if ($row) {
            db_exec('DELETE FROM hl_resources WHERE id = ?', [$id]);
            db_exec('DELETE FROM hl_visits WHERE resource_id = ?', [$id]);
            if (!user_quota_unlimited($user)) {
                db_exec('UPDATE hl_users SET quota = quota + 1 WHERE id = ?', [(int) $user['id']]);
            }
            flash('已删除该短链，额度已返还。');
        } else {
            flash('记录不存在。', 'err');
        }
        header('Location: index.php');
        exit;
    }

    /* ---------- 重新检测链接是否有效 ---------- */
    if ($action === 'check') {
        $id  = (int) ($_POST['id'] ?? 0);
        $row = db_row('SELECT * FROM hl_resources WHERE id = ? AND user_id = ?', [$id, (int) $user['id']]);
        if (!$row) {
            flash('记录不存在。', 'err');
        } else {
            $r = link_check_row($row, 8);
            if ($r['state'] === HL_LINK_DEAD) {
                flash('检测完成：链接仍然失效（' . $r['msg'] . '）。更换新的分享链接后再试。', 'err');
            } elseif ($r['state'] === HL_LINK_OK) {
                flash('检测完成：链接已恢复正常。');
            } else {
                flash('检测完成：暂时无法确认链接状态（' . $r['msg'] . '）。');
            }
        }
        header('Location: index.php');
        exit;
    }

    /* ---------- 批量删除 ---------- */
    if ($action === 'batch_delete') {
        $raw = $_POST['ids'] ?? '';
        if (is_array($raw)) {
            $ids = array_map('intval', $raw);
        } else {
            $ids = array_map('intval', array_filter(explode(',', (string) $raw)));
        }
        $ids = array_values(array_filter($ids));
        $n   = 0;
        foreach ($ids as $id) {
            $row = db_row('SELECT id FROM hl_resources WHERE id = ? AND user_id = ?', [$id, (int) $user['id']]);
            if ($row) {
                db_exec('DELETE FROM hl_resources WHERE id = ?', [$id]);
                db_exec('DELETE FROM hl_visits WHERE resource_id = ?', [$id]);
                $n++;
            }
        }
        if ($n > 0) {
            db_exec('UPDATE hl_users SET quota = quota + ? WHERE id = ?', [$n, (int) $user['id']]);
            flash('已删除 ' . $n . ' 条短链，额度已返还。');
        } else {
            flash('没有选中可删除的记录。', 'err');
        }
        header('Location: index.php');
        exit;
    }

    /* ---------- 启用 / 停用 ---------- */
    if ($action === 'toggle') {
        $id  = (int) ($_POST['id'] ?? 0);
        $row = db_row('SELECT id FROM hl_resources WHERE id = ? AND user_id = ?', [$id, (int) $user['id']]);
        if ($row) {
            db_exec('UPDATE hl_resources SET status = CASE WHEN status = 1 THEN 0 ELSE 1 END, updated_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), $id]);
            flash('状态已更新。');
        }
        header('Location: index.php');
        exit;
    }

    /* ---------- 修改目标地址 / 简介 ---------- */
    if ($action === 'update') {
        $id    = (int) ($_POST['id'] ?? 0);
        $url   = trim((string) ($_POST['share_url'] ?? ''));
        $desc  = trim((string) ($_POST['description'] ?? ''));
        $title = trim((string) ($_POST['title'] ?? ''));
        $row  = db_row('SELECT * FROM hl_resources WHERE id = ? AND user_id = ?', [$id, (int) $user['id']]);

        if (!$row) {
            flash('记录不存在。', 'err');
        } elseif ($url === '' || !preg_match('#^https?://#i', $url)) {
            flash('目标地址需以 http:// 或 https:// 开头。', 'err');
        } else {
            $netdisk = detect_netdisk($url);
            $sets    = ['share_url = ?', 'netdisk = ?', 'description = ?', 'updated_at = ?'];
            $params  = [$url, $netdisk, mb_substr($desc, 0, 200), date('Y-m-d H:i:s')];
            if ($title !== '') {
                $sets[]   = 'title = ?';
                $params[] = mb_substr($title, 0, 120);
            }
            $params[] = $id;
            db_exec('UPDATE hl_resources SET ' . implode(', ', $sets) . ' WHERE id = ?', $params);
            // 换了目标地址：清掉旧的失效标记，等下一批检测重新确认
            if (trim((string) $row['share_url']) !== $url) {
                link_reset_state($id);
            }
            flash('已保存，短链保持不变。');
        }
        header('Location: index.php');
        exit;
    }

    header('Location: index.php');
    exit;
}

/* ============================================================
 * 列表
 * ========================================================== */
$q       = trim((string) ($_GET['q'] ?? ''));
$state   = (string) ($_GET['state'] ?? '');
$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

$where  = ' WHERE user_id = ?';
$params = [(int) $user['id']];
if ($state === 'dead') {
    $where .= ' AND check_state = ?';
    $params[] = HL_LINK_DEAD;
}
if ($q !== '') {
    $where   .= ' AND (title LIKE ? OR code LIKE ? OR share_url LIKE ? OR description LIKE ?)';
    $like     = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$total = (int) db_value('SELECT COUNT(*) FROM hl_resources' . $where, $params, 0);
$pages = max(1, (int) ceil($total / $perPage));
$page  = min($page, $pages);
$rows  = db_all(
    'SELECT * FROM hl_resources' . $where . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
    $params
);

user_head('我的短链', 'links');
?>
<div class="card create-box">
  <h2>创建短链</h2>
  <form method="post" id="createForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <textarea name="text" id="shareText" placeholder="可粘贴百度、夸克、迅雷云盘分享内容，系统会自动提取有效链接"></textarea>
    <div class="btn-row" style="align-items:center">
      <input type="text" name="name" id="resName" maxlength="120"
             placeholder="资源名称（留空自动识别，识别不到可点右侧按钮）"
             style="flex:1;min-width:220px;height:34px;border:1px solid #e5e9f2;border-radius:7px;
                    padding:0 11px;font-size:13px;font-family:inherit;outline:none">
      <button class="btn" type="button" id="fetchTitleBtn">获取名称</button>
    </div>
    <div class="btn-row">
      <button class="btn primary" type="submit">＋ 创建</button>
      <button class="btn" type="button" id="clearBtn">清空</button>
      <button class="btn" type="button" id="pasteBtn">粘贴</button>
      <span class="hint" id="pasteHint"></span>
    </div>
    <div class="btn-row">
      <span class="hint">已创建 <b><?= user_link_count((int) $user['id']) ?></b> 条短链 · 剩余额度 <b><?= e(quota_label($user)) ?></b></span>
    </div>
  </form>
</div>

<div class="card">
  <div class="toolbar">
    <form class="search" method="get">
      <input type="text" name="q" value="<?= e($q) ?>" placeholder="搜索短链、资源名称、目标地址">
      <button type="submit" aria-label="搜索">
        <?= user_icon('search') ?>
      </button>
    </form>
    <?php $deadCount = (int) db_value('SELECT COUNT(*) FROM hl_resources WHERE user_id = ? AND check_state = ?', [(int) $user['id'], HL_LINK_DEAD], 0); ?>
    <?php if ($deadCount > 0): ?>
      <a class="btn sm <?= $state === 'dead' ? 'danger' : '' ?>" href="index.php?state=dead" title="只看检测失效的短链">已失效 <?= $deadCount ?></a>
      <?php if ($state === 'dead'): ?><a class="btn sm ghost" href="index.php">查看全部</a><?php endif; ?>
    <?php endif; ?>
    <span class="spacer"></span>
    <button class="btn danger" type="button" id="batchDeleteBtn" disabled>删除选中</button>
  </div>

  <?php if (!$rows): ?>
    <div class="empty"><?= $q !== '' ? '没有找到匹配的短链' : ($state === 'dead' ? '没有检测失效的短链' : '还没有短链，把网盘分享内容粘贴到上方试试') ?></div>
  <?php else: ?>
  <div class="table-wrap">
  <table>
      <thead>
        <tr>
          <th style="width:28px"><input type="checkbox" id="checkAll"></th>
          <th style="width:200px">短链</th>
          <th>资源名称</th>
          <th style="width:150px">简介</th>
          <th style="width:300px">目标地址</th>
          <th style="width:88px">网盘</th>
          <th style="width:88px">状态</th>
          <th style="width:44px"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <?php
          $link   = short_link((string) $r['code']);
          $t      = $themes[$r['netdisk']] ?? $themes['quark'];
          $active = (int) $r['status'] === 1;
        ?>
        <tr>
          <td><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>" class="rowCheck"></td>
          <td>
            <div class="cell-link">
              <a class="short-url" href="<?= e($link) ?>" target="_blank" rel="noopener"><?= e($link) ?></a>
              <button class="copy-btn" type="button" data-copy="<?= e($link) ?>" title="复制短链">
                <?= user_icon('copy') ?>
              </button>
            </div>
          </td>
          <td><span class="res-title" title="<?= e($r['title']) ?>"><?= e($r['title']) ?></span></td>
          <td><span class="res-desc" title="<?= e($r['description']) ?>"><?= e($r['description'] !== '' ? $r['description'] : '—') ?></span></td>
          <td>
            <div class="target">
              <div style="flex:1;min-width:0">
                <div class="target-url"><?= e($r['share_url']) ?></div>
                <form method="post" class="edit-form" style="display:none">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="update">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <div style="display:flex;flex-direction:column;gap:6px;margin-top:6px">
                    <input type="text" name="title" value="<?= e($r['title']) ?>" placeholder="资源名称" maxlength="120">
                    <input type="text" name="share_url" value="<?= e($r['share_url']) ?>" placeholder="新的分享链接">
                    <input type="text" name="description" value="<?= e($r['description']) ?>" placeholder="简介（选填）">
                    <button class="btn sm primary" type="submit" style="align-self:flex-start">保存</button>
                  </div>
                </form>
              </div>
              <button class="icon-btn edit-btn" type="button" title="修改资源名称 / 目标地址">
                <?= user_icon('edit') ?>
              </button>
            </div>
          </td>
          <td><span class="tag <?= e($r['netdisk']) ?>"><?= e($t['label']) ?></span></td>
          <td>
            <form method="post" style="display:inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button type="submit" class="link-btn" style="border:0;background:none;padding:0;cursor:pointer;font:inherit">
                <span class="<?= $active ? 'state-on' : 'state-off' ?>"><?= $active ? '启用' : '停用' ?></span>
              </button>
            </form>
            <?php if (link_is_dead($r)): ?>
              <div>
                <?= link_state_badge($r) ?>
                <form method="post" style="margin-top:2px">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="check">
                  <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                  <button type="submit" class="link-btn" title="更换分享链接后，点这里立即重新检测"
                          style="border:0;background:none;padding:0;cursor:pointer;font:inherit;font-size:12px;color:var(--blue)">重新检测</button>
                </form>
              </div>
            <?php endif; ?>
          </td>
          <td>
            <form method="post" onsubmit="return confirm('删除后该短链立即失效，确定删除？');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="icon-btn" type="submit" title="删除">
                <?= user_icon('trash') ?>
              </button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <form method="post" id="batchForm" style="display:none">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="batch_delete">
    <input type="hidden" name="ids" id="batchIds" value="">
  </form>

  <?php if ($pages > 1): ?>
  <div class="btn-row" style="justify-content:center">
    <?php for ($i = 1; $i <= $pages; $i++): ?>
      <a class="btn sm <?= $i === $page ? 'primary' : 'ghost' ?>" href="index.php?page=<?= $i ?><?= $q !== '' ? '&q=' . urlencode($q) : '' ?><?= $state !== '' ? '&state=' . urlencode($state) : '' ?>"><?= $i ?></a>
    <?php endfor; ?>
  </div>
  <?php endif; ?>
  <?php endif; ?>
</div>

<script>
(function () {
  var text = document.getElementById('shareText');

  document.getElementById('clearBtn').addEventListener('click', function () {
    text.value = '';
    text.focus();
  });

  var pasteBtn = document.getElementById('pasteBtn');
  var hint = document.getElementById('pasteHint');
  pasteBtn.addEventListener('click', function () {
    if (navigator.clipboard && navigator.clipboard.readText) {
      navigator.clipboard.readText().then(function (v) {
        if (v) { text.value = v; hint.textContent = '已粘贴'; }
        else { hint.textContent = '剪贴板是空的，请手动粘贴'; }
      }).catch(function () {
        hint.textContent = '浏览器不允许读取剪贴板，请手动 Ctrl+V';
        text.focus();
      });
    } else {
      hint.textContent = '请手动 Ctrl+V 粘贴';
      text.focus();
    }
  });

  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var v = btn.getAttribute('data-copy');
      var done = function () { btn.style.color = '#1aa06b'; setTimeout(function () { btn.style.color = ''; }, 1000); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(v).then(done, function () { window.prompt('复制此短链：', v); });
      } else {
        window.prompt('复制此短链：', v);
      }
    });
  });

  document.querySelectorAll('.edit-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var f = btn.closest('.target').querySelector('.edit-form');
      f.style.display = f.style.display === 'none' ? 'block' : 'none';
    });
  });

  var all = document.getElementById('checkAll');
  var batchBtn = document.getElementById('batchDeleteBtn');
  var checks = function () { return Array.prototype.slice.call(document.querySelectorAll('.rowCheck')); };
  function syncBtn() {
    var n = checks().filter(function (c) { return c.checked; }).length;
    batchBtn.disabled = n === 0;
    batchBtn.textContent = n === 0 ? '删除选中' : '删除选中 (' + n + ')';
  }
  if (all) {
    all.addEventListener('change', function () {
      checks().forEach(function (c) { c.checked = all.checked; });
      syncBtn();
    });
    checks().forEach(function (c) { c.addEventListener('change', syncBtn); });
  }
  if (batchBtn) {
    batchBtn.addEventListener('click', function () {
      var ids = checks().filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
      if (ids.length && confirm('确定删除选中的 ' + ids.length + ' 条短链？')) {
        document.getElementById('batchIds').value = ids.join(',');
        document.getElementById('batchForm').submit();
      }
    });
  }
})();

</script>
<script>
(function () {
  var btn  = document.getElementById('fetchTitleBtn');
  var box  = document.getElementById('shareText');
  var name = document.getElementById('resName');
  var hint = document.getElementById('pasteHint');
  if (!btn || !box || !name) { return; }

  btn.addEventListener('click', function () {
    var text = (box.value || '').trim();
    if (text === '') {
      hint.textContent = '请先粘贴分享链接';
      return;
    }
    var old = btn.textContent;
    btn.disabled = true;
    btn.textContent = '获取中…';
    hint.textContent = '';

    var body = new URLSearchParams();
    body.append('_token', '<?= e(csrf_token()) ?>');
    body.append('text', text);

    fetch('index.php?ajax=title', {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (res.ok && res.title) {
        name.value = res.title;
        hint.textContent = '已获取：' + res.title;
      } else {
        hint.textContent = res.msg || '获取失败，请手动填写名称';
        name.focus();
      }
    }).catch(function () {
      hint.textContent = '网络异常，获取失败，请手动填写名称';
    }).finally(function () {
      btn.disabled = false;
      btn.textContent = old;
    });
  });
})();
</script>
<?php user_end(); ?>
