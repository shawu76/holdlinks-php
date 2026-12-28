<?php
require __DIR__ . '/_auth.php';
require_admin();

/* ---------- 操作 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $id     = (int) ($_POST['id'] ?? 0);

        if ($action === 'quota' && $id > 0) {
            $delta = (int) ($_POST['delta'] ?? 0);
            $set   = trim((string) ($_POST['quota'] ?? ''));
            if ($set !== '' && is_numeric($set)) {
                db_exec('UPDATE hl_users SET quota = ? WHERE id = ?', [max(0, (int) $set), $id]);
                flash('额度已设为 ' . max(0, (int) $set) . ' 条。');
            } elseif ($delta !== 0) {
                db_exec('UPDATE hl_users SET quota = CASE WHEN quota + ? < 0 THEN 0 ELSE quota + ? END WHERE id = ?', [$delta, $delta, $id]);
                flash($delta > 0 ? '已增加 ' . $delta . ' 条额度。' : '已扣减 ' . abs($delta) . ' 条额度。');
            }
        } elseif ($action === 'toggle' && $id > 0) {
            db_exec('UPDATE hl_users SET status = CASE WHEN status = 1 THEN 0 ELSE 1 END WHERE id = ?', [$id]);
            flash('账号状态已更新。');
        } elseif ($action === 'delete' && $id > 0) {
            db_exec('DELETE FROM hl_visits WHERE resource_id IN (SELECT id FROM hl_resources WHERE user_id = ?)', [$id]);
            db_exec('DELETE FROM hl_resources WHERE user_id = ?', [$id]);
            db_exec('DELETE FROM hl_users WHERE id = ?', [$id]);
            flash('用户及其短链已删除。');
        } elseif ($action === 'unlimited' && $id > 0) {
            db_exec('UPDATE hl_users SET quota_unlimited = CASE WHEN quota_unlimited = 1 THEN 0 ELSE 1 END WHERE id = ?', [$id]);
            $now = db_row('SELECT quota_unlimited FROM hl_users WHERE id = ?', [$id]);
            flash((int) $now['quota_unlimited'] === 1 ? '已设为无限额度（创建短链不再扣减）。' : '已取消无限额度。');
        } elseif ($action === 'admin_role' && $id > 0) {
            $target = db_row('SELECT * FROM hl_users WHERE id = ?', [$id]);
            if (!$target) {
                flash('用户不存在。', 'err');
            } elseif ((int) $target['is_admin'] === 0) {
                // 提权：在 hl_admins 里建同名账号（用相同密码哈希），并标记 is_admin
                $exists = db_row('SELECT id FROM hl_admins WHERE username = ?', [$target['email']]);
                if (!$exists) {
                    db_exec(
                        'INSERT INTO hl_admins (username, password_hash, last_login_at, last_login_ip, created_at) VALUES (?, ?, NULL, ?, ?)',
                        [$target['email'], $target['password_hash'], '', date('Y-m-d H:i:s')]
                    );
                }
                db_exec('UPDATE hl_users SET is_admin = 1 WHERE id = ?', [$id]);
                flash('已设为管理员，可用该邮箱 + 原密码登录后台。');
            } else {
                db_exec('DELETE FROM hl_admins WHERE username = ?', [$target['email']]);
                db_exec('UPDATE hl_users SET is_admin = 0 WHERE id = ?', [$id]);
                flash('已取消管理员权限。');
            }
        } elseif ($action === 'create') {
            $email = trim((string) ($_POST['email'] ?? ''));
            $pass  = (string) ($_POST['password'] ?? '');
            $quota     = (int) ($_POST['new_quota'] ?? default_quota());
            $unlimited = (int) ($_POST['new_unlimited'] ?? 0) === 1;
            $asAdmin   = (int) ($_POST['new_admin'] ?? 0) === 1;

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('邮箱格式不正确。', 'err');
            } elseif (mb_strlen($pass) < 8) {
                flash('初始密码至少 8 位。', 'err');
            } elseif (db_row('SELECT id FROM hl_users WHERE email = ?', [$email])) {
                flash('该邮箱已存在。', 'err');
            } else {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                db_exec(
                    'INSERT INTO hl_users (email, password_hash, nickname, quota, quota_unlimited, is_admin, api_token, status, last_login_at, last_login_ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)',
                    [
                        $email,
                        $hash,
                        mb_substr($email, 0, strpos($email, '@') ?: mb_strlen($email)),
                        max(0, $quota),
                        $unlimited ? 1 : 0,
                        $asAdmin ? 1 : 0,
                        random_token(32),
                        null,
                        '',
                        date('Y-m-d H:i:s'),
                    ]
                );
                if ($asAdmin && !db_row('SELECT id FROM hl_admins WHERE username = ?', [$email])) {
                    db_exec(
                        'INSERT INTO hl_admins (username, password_hash, last_login_at, last_login_ip, created_at) VALUES (?, ?, NULL, ?, ?)',
                        [$email, $hash, '', date('Y-m-d H:i:s')]
                    );
                }
                flash('用户已创建' . ($asAdmin ? '（同时具备后台管理员权限）' : '') . '。');
            }
        }
    }
    header('Location: ' . admin_url('users.php'));
    exit;
}

/* ---------- 列表 ---------- */
$q       = trim((string) ($_GET['q'] ?? ''));
$where   = '';
$params  = [];
if ($q !== '') {
    $where  = ' WHERE email LIKE ? OR nickname LIKE ?';
    $params = ['%' . $q . '%', '%' . $q . '%'];
}
$users = db_all(
    'SELECT u.*, (SELECT COUNT(*) FROM hl_resources r WHERE r.user_id = u.id) AS link_count,
            (SELECT COALESCE(SUM(views),0) FROM hl_resources r WHERE r.user_id = u.id) AS total_views
       FROM hl_users u' . $where . ' ORDER BY u.id DESC LIMIT 200',
    $params
);

$totalUsers = (int) db_value('SELECT COUNT(*) FROM hl_users', [], 0);
$totalLinks = (int) db_value('SELECT COUNT(*) FROM hl_resources WHERE user_id > 0', [], 0);

admin_head('用户管理', 'users');
?>
<div class="page-head">
  <h1>用户管理</h1>
  <span class="sub">共 <?= $totalUsers ?> 个用户 · 用户创建的短链 <?= $totalLinks ?> 条 · 点「编辑」可查看账号信息、改邮箱、重置密码</span>
</div>

<div class="card">
  <form class="searchbar" method="get">
    <input class="input" type="text" name="q" value="<?= e($q) ?>" placeholder="搜索邮箱 / 昵称">
    <button class="btn" type="submit">搜索</button>
    <?php if ($q !== ''): ?><a class="btn" href="<?= e(admin_url('users.php')) ?>">重置</a><?php endif; ?>
  </form>

  <?php if (!$users): ?>
    <div class="empty">还没有用户注册。把 <code><?= e(site_origin() . base_path()) ?>/user/login.php?tab=register</code> 发给用户，或直接在下方手动创建。</div>
  <?php else: ?>
  <table class="resp">
    <thead>
      <tr>
        <th style="width:48px">ID</th>
        <th>用户</th>
        <th style="width:80px">短链</th>
        <th style="width:90px">总访问</th>
        <th style="width:200px">额度</th>
        <th style="width:150px">身份</th>
        <th style="width:72px">状态</th>
        <th style="width:230px">操作</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($users as $u): ?>
      <?php $on = (int) $u['status'] === 1; ?>
      <tr>
        <td><?= (int) $u['id'] ?></td>
        <td class="title">
          <span class="t"><?= e($u['email']) ?></span>
          <span class="u"><?= e($u['nickname'] !== '' ? $u['nickname'] : '—') ?> · 注册于 <?= e($u['created_at']) ?></span>
        </td>
        <td><?= (int) $u['link_count'] ?></td>
        <td><?= (int) $u['total_views'] ?></td>
        <?php $unlimited = (int) $u['quota_unlimited'] === 1; ?>
        <td>
          <?php if ($unlimited): ?>
            <span class="tag" style="background:#eef3ff;color:#0d53ff">无限额度</span>
          <?php else: ?>
          <form class="inline" method="post" style="display:flex;gap:4px;align-items:center">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="quota">
            <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
            <input class="input" type="number" name="quota" value="<?= (int) $u['quota'] ?>" style="height:28px;width:64px;padding:0 8px;font-size:12px">
            <button class="btn sm" type="submit">设置</button>
          </form>
          <?php endif; ?>
        </td>
        <td>
          <?php if ((int) $u['is_admin'] === 1): ?>
            <span class="tag" style="background:#fff4e6;color:#b07a2a">管理员</span>
          <?php else: ?>
            <span class="tag off">普通用户</span>
          <?php endif; ?>
          <?php if ($unlimited): ?><br><span class="tag" style="margin-top:3px">VIP</span><?php endif; ?>
        </td>
        <td><?= $on ? '<span class="tag">正常</span>' : '<span class="tag off">停用</span>' ?></td>
        <td>
          <div class="actions">
            <a class="btn sm" href="<?= e(admin_url('user_edit.php')) ?>?id=<?= (int) $u['id'] ?>">编辑</a>
            <form class="inline" method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="unlimited">
              <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
              <button class="btn sm" type="submit"><?= $unlimited ? '取消无限' : '无限额度' ?></button>
            </form>
            <form class="inline" method="post" onsubmit="return confirm('<?= (int) $u['is_admin'] === 1 ? '取消该用户的后台管理员权限？' : '将该用户设为后台管理员？可用邮箱+原密码登录后台。' ?>');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="admin_role">
              <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
              <button class="btn sm" type="submit"><?= (int) $u['is_admin'] === 1 ? '取消管理员' : '设为管理员' ?></button>
            </form>
            <form class="inline" method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="toggle">
              <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
              <button class="btn sm" type="submit"><?= $on ? '停用' : '启用' ?></button>
            </form>
            <form class="inline" method="post" onsubmit="return confirm('删除该用户及其全部短链？不可恢复。');">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
              <button class="btn sm danger" type="submit">删除</button>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>

<form class="card" method="post" autocomplete="off">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="create">
  <h2 style="font-size:15px;margin:0 0 14px">手动创建用户</h2>
  <div class="grid2">
    <div class="field">
      <label for="email">邮箱</label>
      <input class="input" id="email" name="email" type="email" required placeholder="user@example.com">
    </div>
    <div class="field">
      <label for="password">初始密码</label>
      <input class="input" id="password" name="password" type="text" required minlength="8" placeholder="至少 8 位">
    </div>
    <div class="field">
      <label for="new_quota">赠送额度</label>
      <input class="input" id="new_quota" name="new_quota" type="number" value="<?= default_quota() ?>" min="0">
    </div>
    <div class="field">
      <label for="new_unlimited">额度类型</label>
      <select class="input" id="new_unlimited" name="new_unlimited">
        <option value="0">按条数计（默认）</option>
        <option value="1">VIP 无限额度</option>
      </select>
    </div>
    <div class="field">
      <label for="new_admin">后台权限</label>
      <select class="input" id="new_admin" name="new_admin">
        <option value="0">仅普通用户</option>
        <option value="1">同时设为管理员</option>
      </select>
    </div>
  </div>
  <p class="hint" style="margin:-4px 0 14px">
    VIP 无限额度用户创建短链不再扣减额度；设为管理员后可用该邮箱 + 原密码登录后台。
  </p>
  <button class="btn primary" type="submit">创建用户</button>
</form>
<?php admin_end(); ?>
