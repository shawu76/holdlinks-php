<?php
require __DIR__ . '/_auth.php';
require_admin();

$id   = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$user = $id > 0 ? db_row('SELECT * FROM hl_users WHERE id = ? LIMIT 1', [$id]) : null;
if (!$user) {
    flash('用户不存在。', 'err');
    header('Location: ' . admin_url('users.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
    } else {
        $action = (string) ($_POST['action'] ?? '');

        if ($action === 'profile') {
            $email    = trim((string) ($_POST['email'] ?? ''));
            $nickname = trim((string) ($_POST['nickname'] ?? ''));

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('邮箱格式不正确。', 'err');
            } elseif (db_row('SELECT id FROM hl_users WHERE email = ? AND id <> ? LIMIT 1', [$email, $id])) {
                flash('该邮箱已被其他用户使用。', 'err');
            } elseif ((int) $user['is_admin'] === 1 && db_row('SELECT id FROM hl_admins WHERE username = ? AND username <> ? LIMIT 1', [$email, (string) $user['email']])) {
                flash('该邮箱已被其他后台管理员账号占用，请换一个。', 'err');
            } else {
                $oldEmail = (string) $user['email'];
                db_exec('UPDATE hl_users SET email = ?, nickname = ? WHERE id = ?', [$email, mb_substr($nickname, 0, 60), $id]);
                if ((int) $user['is_admin'] === 1) {
                    user_sync_admin_account($oldEmail, $email);
                }
                flash('账号资料已更新' . ($email !== $oldEmail ? '，新邮箱：' . $email : '') . '。');
            }
        } elseif ($action === 'password') {
            $new   = (string) ($_POST['new_password'] ?? '');
            $again = (string) ($_POST['confirm_password'] ?? '');

            if (mb_strlen($new) < 8) {
                flash('新密码至少 8 位。', 'err');
            } elseif ($new !== $again) {
                flash('两次输入的新密码不一致。', 'err');
            } else {
                $hash = password_hash($new, PASSWORD_DEFAULT);
                db_exec('UPDATE hl_users SET password_hash = ? WHERE id = ?', [$hash, $id]);
                if ((int) $user['is_admin'] === 1) {
                    user_sync_admin_account((string) $user['email'], '', $hash);
                }
                flash('用户密码已重置。' . ((int) $user['is_admin'] === 1 ? '（后台管理员账号密码已同步）' : ''));
            }
        }
    }
    header('Location: ' . admin_url('user_edit.php') . '?id=' . $id);
    exit;
}

$isAdmin    = (int) $user['is_admin'] === 1;
$hashInfo   = password_hash_info((string) $user['password_hash']);
$linkCnt    = user_link_count($id);
$totalViews = (int) db_value('SELECT COALESCE(SUM(views), 0) FROM hl_resources WHERE user_id = ?', [$id], 0);
$adminRow   = $isAdmin ? db_row('SELECT id, username FROM hl_admins WHERE username = ? LIMIT 1', [(string) $user['email']]) : null;

admin_head('编辑用户', 'users');
?>
<div class="page-head">
  <h1>编辑用户 <span class="sub" style="font-weight:400">#<?= (int) $id ?> · <?= e($user['email']) ?></span></h1>
  <span class="spacer"></span>
  <a class="btn" href="<?= e(admin_url('users.php')) ?>">← 返回用户列表</a>
</div>

<div class="card">
  <h2 class="sec"><b></b>账号概况</h2>
  <table>
    <tr><th style="width:180px">用户 ID</th><td>#<?= (int) $user['id'] ?></td></tr>
    <tr><th>状态</th><td><?= (int) $user['status'] === 1 ? '<span class="tag">正常</span>' : '<span class="tag off">停用</span>' ?></td></tr>
    <tr><th>注册时间</th><td><?= e((string) $user['created_at']) ?></td></tr>
    <tr><th>最近登录</th>
      <td>
        <?= !empty($user['last_login_at']) ? e((string) $user['last_login_at']) : '从未登录' ?>
        <?php if (!empty($user['last_login_ip'])): ?><span class="hint">IP <?= e((string) $user['last_login_ip']) ?></span><?php endif; ?>
      </td>
    </tr>
    <tr><th>短链数量</th><td><?= $linkCnt ?> 条 · 总访问 <?= $totalViews ?></td></tr>
    <tr><th>额度</th><td><?= e(quota_label($user)) ?></td></tr>
  </table>
</div>

<form method="post" class="card" autocomplete="off">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="profile">
  <h2 class="sec"><b></b>账号资料</h2>
  <p class="sec-desc">修改用户登录邮箱与昵称<?= $isAdmin ? '；该用户同时是后台管理员，邮箱变更会同步后台登录账号' : '' ?>。</p>
  <div class="grid2">
    <div class="field">
      <label for="email">邮箱</label>
      <input class="input" id="email" name="email" type="email" value="<?= e((string) $user['email']) ?>" required>
    </div>
    <div class="field">
      <label for="nickname">昵称</label>
      <input class="input" id="nickname" name="nickname" type="text" maxlength="60" value="<?= e((string) $user['nickname']) ?>">
    </div>
  </div>
  <button class="btn primary" type="submit">保存资料</button>
</form>

<div class="card">
  <h2 class="sec"><b></b>密码信息</h2>
  <p class="sec-desc">系统只保存密码的单向哈希，<b>无法查看明文</b>（任何程序都还原不回来）；用户忘记密码时在下方直接重置一个新密码。</p>
  <table>
    <tr><th style="width:180px">密码状态</th>
      <td><?= $hashInfo['set'] ? '<span class="tag">已设置</span>' : '<span class="tag off">未设置</span>' ?></td></tr>
    <tr><th>存储方式</th><td>单向哈希（<?= e($hashInfo['algo']) ?>），不保存明文密码</td></tr>
    <tr><th>哈希指纹</th>
      <td><code><?= e($hashInfo['masked']) ?></code>
        <span class="hint">仅用于确认密码已设置，无法反推出原密码</span></td></tr>
    <tr><th>后台管理员账号</th>
      <td>
        <?php if (!$isAdmin): ?>
          否
        <?php elseif ($adminRow): ?>
          是，后台登录账号：<code><?= e((string) $adminRow['username']) ?></code>（与用户密码保持一致）
        <?php else: ?>
          是（未找到对应的后台账号记录，重新保存管理员身份可修复）
        <?php endif; ?>
      </td></tr>
  </table>
</div>

<form method="post" class="card" autocomplete="off">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="password">
  <h2 class="sec"><b></b>重置用户密码</h2>
  <p class="sec-desc">保存后立即生效，用户下次登录请使用新密码<?= $isAdmin ? '；后台管理员账号密码会同步更新' : '' ?>。</p>
  <div class="grid2">
    <div class="field">
      <label for="new_password">新密码 <span class="hint">至少 8 位</span></label>
      <input class="input" id="new_password" name="new_password" type="text" required minlength="8">
    </div>
    <div class="field">
      <label for="confirm_password">确认新密码</label>
      <input class="input" id="confirm_password" name="confirm_password" type="text" required minlength="8">
    </div>
  </div>
  <p class="hint" style="margin:-4px 0 14px">
    <button class="btn sm" type="button" id="genPass">生成随机密码</button>
    <span style="margin-left:8px">生成后会填到两个输入框里，可复制发给用户；保存后页面只显示哈希</span>
  </p>
  <button class="btn primary" type="submit">重置密码</button>
</form>

<script>
document.getElementById('genPass').addEventListener('click', function () {
  var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
  var out = '';
  var buf = new Uint32Array(12);
  if (window.crypto && window.crypto.getRandomValues) {
    window.crypto.getRandomValues(buf);
  } else {
    for (var i = 0; i < 12; i++) { buf[i] = Math.floor(Math.random() * 4294967296); }
  }
  for (var j = 0; j < 12; j++) { out += chars[buf[j] % chars.length]; }
  document.getElementById('new_password').value = out;
  document.getElementById('confirm_password').value = out;
});
</script>
<?php admin_end(); ?>
