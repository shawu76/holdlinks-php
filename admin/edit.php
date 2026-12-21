<?php
require __DIR__ . '/_auth.php';
require_admin();

$id  = (int) ($_GET['id'] ?? 0);
$row = $id > 0 ? db_row('SELECT * FROM hl_resources WHERE id = ?', [$id]) : null;
if ($id > 0 && !$row) {
    flash('资源不存在。', 'err');
    header('Location: ' . admin_url('index.php'));
    exit;
}

$errors = [];
$data   = [
    'title'       => $row['title'] ?? '',
    'netdisk'     => $row['netdisk'] ?? 'quark',
    'share_url'   => $row['share_url'] ?? '',
    'code'        => $row['code'] ?? '',
    'description' => $row['description'] ?? '',
    'accent'      => $row['accent'] ?? '',
    'page_bg'     => $row['page_bg'] ?? '',
    'status'      => (int) ($row['status'] ?? 1),
];

/* 「立即检测」按钮：单独提交，不保存上面的表单 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'check_now' && $row) {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
    } else {
        $r = link_check_row($row, 8);
        flash(
            '检测结果：' . link_state_label($r['state']) . ($r['msg'] !== '' ? '（' . $r['msg'] . '）' : ''),
            $r['state'] === HL_LINK_DEAD ? 'err' : 'ok'
        );
    }
    header('Location: ' . admin_url('edit.php') . '?id=' . (int) $row['id']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = '页面已过期，请重新提交。';
    } else {
        $data['title']       = trim((string) ($_POST['title'] ?? ''));
        $data['netdisk']     = (string) ($_POST['netdisk'] ?? 'quark');
        $data['share_url']   = trim((string) ($_POST['share_url'] ?? ''));
        $data['code']        = trim((string) ($_POST['code'] ?? ''));
        $data['description'] = trim((string) ($_POST['description'] ?? ''));
        $data['accent']      = trim((string) ($_POST['accent'] ?? ''));
        $data['page_bg']     = trim((string) ($_POST['page_bg'] ?? ''));
        $data['status']      = isset($_POST['status']) ? 1 : 0;

        if ($data['title'] === '') {
            $errors[] = '请填写资源名称。';
        } elseif (mb_strlen($data['title']) > 120) {
            $errors[] = '资源名称最多 120 个字。';
        }

        if (!isset(config('theme', [])[$data['netdisk']])) {
            $data['netdisk'] = 'quark';
        }

        if ($data['share_url'] !== '' && !preg_match('#^https?://#i', $data['share_url'])) {
            $errors[] = '分享链接需以 http:// 或 https:// 开头。';
        }
        if (mb_strlen($data['share_url']) > 900) {
            $errors[] = '分享链接过长。';
        }

        if ($data['code'] !== '') {
            if (!preg_match('/^[A-Za-z0-9_\-]{1,32}$/', $data['code'])) {
                $errors[] = '短码只能包含字母、数字、下划线或短横线，长度 1-32。';
            } elseif (reserved_code($data['code'])) {
                $errors[] = '该短码为系统保留字，请更换。';
            } elseif (code_exists($data['code'], $id)) {
                $errors[] = '短码「' . $data['code'] . '」已被占用。';
            }
        }

        if (!$errors) {
            if ($data['code'] === '') {
                $data['code'] = unique_code();
            }
            $now = date('Y-m-d H:i:s');

            if ($id > 0) {
                db_exec(
                    'UPDATE hl_resources SET title = ?, netdisk = ?, share_url = ?, code = ?, description = ?, accent = ?, page_bg = ?, status = ?, updated_at = ? WHERE id = ?',
                    [$data['title'], $data['netdisk'], $data['share_url'], $data['code'], $data['description'], $data['accent'], $data['page_bg'], $data['status'], $now, $id]
                );
                // 换了分享链接：清掉旧的失效标记，等下一批检测重新确认
                if (trim((string) ($row['share_url'] ?? '')) !== $data['share_url']) {
                    link_reset_state($id);
                }
                flash('资源已保存。');
            } else {
                db_exec(
                    'INSERT INTO hl_resources (title, netdisk, share_url, code, description, accent, page_bg, status, views, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?)',
                    [$data['title'], $data['netdisk'], $data['share_url'], $data['code'], $data['description'], $data['accent'], $data['page_bg'], $data['status'], $now, $now]
                );
                $id = (int) db()->lastInsertId();
                flash('资源已创建，短链已生成。');
            }
            header('Location: ' . admin_url('edit.php') . '?id=' . $id);
            exit;
        }
    }
}

$themes    = config('theme', []);
$currentLink = $data['code'] !== '' ? short_link($data['code']) : '';

admin_head($id > 0 ? '编辑资源' : '新建资源', 'resources');
?>
<div class="page-head">
  <h1><?= $id > 0 ? '编辑资源' : '新建资源' ?></h1>
  <span class="spacer"></span>
  <a class="btn" href="<?= e(admin_url('index.php')) ?>">← 返回列表</a>
</div>

<?php if ($errors): ?>
  <div class="alert err"><?= implode('<br>', array_map('e', $errors)) ?></div>
<?php endif; ?>

<form method="post" class="card" autocomplete="off">
  <?= csrf_field() ?>

  <div class="field">
    <label for="title">资源名称 <span class="hint">显示在落地页标题与「资源信息」中</span></label>
    <input class="input" id="title" name="title" type="text" required maxlength="120" value="<?= e($data['title']) ?>" placeholder="例如：示例资源 · 4K 风景壁纸合集 (2026)">
  </div>

  <div class="grid2">
    <div class="field">
      <label for="netdisk">来源网盘 <span class="hint">决定落地页皮肤与配色</span></label>
      <select id="netdisk" name="netdisk">
        <?php foreach ($themes as $key => $t): ?>
          <option value="<?= e($key) ?>" <?= $data['netdisk'] === $key ? 'selected' : '' ?>><?= e($t['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="code">短码 <span class="hint">留空自动生成，可自定义</span></label>
      <input class="input" id="code" name="code" type="text" maxlength="32" value="<?= e($data['code']) ?>" placeholder="例如：pMJoBP">
    </div>
  </div>

  <div class="field">
    <label for="share_url">分享链接 <span class="hint">二维码将编码此链接；更换链接后原短链继续有效</span></label>
    <input class="input" id="share_url" name="share_url" type="text" maxlength="900" value="<?= e($data['share_url']) ?>" placeholder="https://pan.quark.cn/s/xxxxxxxx">
  </div>

  <div class="field">
    <label for="description">资源说明 <span class="hint">选填，显示在标题下方</span></label>
    <textarea id="description" name="description" maxlength="500"><?= e($data['description']) ?></textarea>
  </div>

  <div class="grid2">
    <div class="field">
      <label for="accent">主题色 <span class="hint">选填，留空用网盘默认色</span></label>
      <input class="input" id="accent" name="accent" type="text" maxlength="20" value="<?= e($data['accent']) ?>" placeholder="#0d53ff">
    </div>
    <div class="field">
      <label for="page_bg">页面底色 <span class="hint">选填，如 rgb(242, 246, 254)</span></label>
      <input class="input" id="page_bg" name="page_bg" type="text" maxlength="60" value="<?= e($data['page_bg']) ?>" placeholder="rgb(242, 246, 254)">
    </div>
  </div>

  <div class="field">
    <label style="display:flex;align-items:center;gap:8px;font-weight:400;">
      <input type="checkbox" name="status" value="1" <?= $data['status'] === 1 ? 'checked' : '' ?> style="width:auto">
      启用该短链（关闭后访问将返回 404）
    </label>
  </div>

  <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:6px">
    <button class="btn primary" type="submit">保存</button>
    <?php if ($currentLink !== ''): ?>
      <a class="btn" href="<?= e($currentLink) ?>" target="_blank" rel="noopener">打开落地页 ↗</a>
      <span class="code"><?= e($currentLink) ?></span>
    <?php endif; ?>
  </div>
</form>

<?php if ($row && trim((string) ($row['share_url'] ?? '')) !== ''): ?>
<?php $checkMsg = trim((string) ($row['check_msg'] ?? '')); ?>
<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">链接检测</h2>
  <table>
    <tr>
      <th style="width:140px">检测结果</th>
      <td><?= link_state_badge($row, true) ?: '<span class="tag off">未检测</span>' ?></td>
    </tr>
    <?php if ($checkMsg !== ''): ?>
    <tr><th>说明</th><td><?= e($checkMsg) ?></td></tr>
    <?php endif; ?>
    <tr><th>上次检测</th><td><?= e((string) ($row['check_at'] ?? '') !== '' ? (string) $row['check_at'] : '尚未检测') ?></td></tr>
  </table>
  <form method="post" style="margin-top:14px">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="check_now">
    <button class="btn" type="submit">立即检测</button>
    <span class="hint" style="margin-left:8px">会访问一次分享链接。已失效的短链在前台显示失效提示页；换新的分享链接并保存后，旧结果会自动清空。</span>
  </form>
</div>
<?php endif; ?>

<script>
(function () {
  var url = document.getElementById('share_url');
  var sel = document.getElementById('netdisk');
  if (!url || !sel) return;
  url.addEventListener('blur', function () {
    var v = url.value.toLowerCase();
    if (!v) return;
    var guess = null;
    if (v.indexOf('quark') > -1) guess = 'quark';
    else if (v.indexOf('baidu') > -1 || v.indexOf('bdys') > -1) guess = 'baidu';
    else if (v.indexOf('xunlei') > -1) guess = 'xunlei';
    if (guess && sel.value !== guess) sel.value = guess;
  });
})();
</script>
<?php admin_end(); ?>
