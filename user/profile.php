<?php
require __DIR__ . '/_auth.php';
$user = require_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
        header('Location: profile.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    /* ---------- 换绑邮箱 ---------- */
    if ($action === 'email') {
        $newEmail = trim((string) ($_POST['new_email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            flash('请输入有效的新邮箱地址。', 'err');
        } elseif ($newEmail === (string) $user['email']) {
            flash('新邮箱与当前邮箱相同。', 'err');
        } elseif (!password_verify($password, $user['password_hash'])) {
            flash('账号密码不正确。', 'err');
        } elseif (db_row('SELECT id FROM hl_users WHERE email = ? LIMIT 1', [$newEmail])) {
            flash('该邮箱已被其他账号使用。', 'err');
        } elseif ((int) $user['is_admin'] === 1 && db_row('SELECT id FROM hl_admins WHERE username = ? AND username <> ? LIMIT 1', [$newEmail, (string) $user['email']])) {
            flash('该邮箱已被其他后台管理员账号占用，请换一个。', 'err');
        } else {
            $oldEmail = (string) $user['email'];
            db_exec('UPDATE hl_users SET email = ? WHERE id = ?', [$newEmail, (int) $user['id']]);
            if ((int) $user['is_admin'] === 1) {
                user_sync_admin_account($oldEmail, $newEmail);
            }
            flash('邮箱已更换为 ' . $newEmail);
        }
        header('Location: profile.php');
        exit;
    }

    /* ---------- 兑换卡密 ---------- */
    if ($action === 'redeem') {
        $code = trim((string) ($_POST['code'] ?? ''));
        if ($code === '') {
            flash('请输入卡密。', 'err');
        } else {
            $r = redeem_card((int) $user['id'], $code);
            flash($r['msg'], $r['ok'] ? 'ok' : 'err');
        }
        header('Location: profile.php');
        exit;
    }

    /* ---------- 修改密码 ---------- */
    if ($action === 'password') {
        $old   = (string) ($_POST['old_password'] ?? '');
        $new   = (string) ($_POST['new_password'] ?? '');
        $again = (string) ($_POST['confirm_password'] ?? '');

        if (!password_verify($old, $user['password_hash'])) {
            flash('当前密码不正确。', 'err');
        } elseif (mb_strlen($new) < 8) {
            flash('新密码至少 8 位。', 'err');
        } elseif ($new !== $again) {
            flash('两次输入的新密码不一致。', 'err');
        } else {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            db_exec('UPDATE hl_users SET password_hash = ? WHERE id = ?', [$hash, (int) $user['id']]);
            if ((int) $user['is_admin'] === 1) {
                user_sync_admin_account((string) $user['email'], '', $hash);
            }
            flash('登录密码已更新。');
        }
        header('Location: profile.php');
        exit;
    }

    header('Location: profile.php');
    exit;
}

$used       = user_link_count((int) $user['id']);
$refCode    = (string) $user['ref_code'];
$refLink    = site_origin() . base_path() . '/user/login.php?tab=register&ref=' . rawurlencode($refCode);
$refBonus   = (int) setting('ref_bonus', 2);
$refCount   = (int) db_value('SELECT COUNT(*) FROM hl_users WHERE ref_by = ?', [(int) $user['id']], 0);
$serviceUrl = (string) site_url('complaint_url', '/complaint');

user_head('个人资料', 'profile');
?>
<div class="pcard">
  <div class="pcard-hd">个人信息</div>
  <div class="pcard-bd">
    <div class="pgrid">
      <div class="pfield">
        <div class="k">邮箱</div>
        <div class="v"><?= e($user['email']) ?></div>
      </div>
      <div class="pfield">
        <div class="k">注册时间</div>
        <div class="v"><?= e(date('Y/m/d H:i', strtotime((string) $user['created_at']) ?: time())) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">会员等级</div>
  <div class="pcard-bd">
    <div class="prow">
      <label>当前等级</label>
      <div class="prow-line">
        <input type="text" value="<?= e(user_vip_label($user)) ?>" readonly style="width:340px">
        <?php if (!user_vip_active($user)): ?>
          <a class="btn" href="<?= e($serviceUrl) ?>" target="_blank" rel="noopener">了解会员</a>
        <?php endif; ?>
      </div>
    </div>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="redeem">
      <div class="prow">
        <label>兑换会员</label>
        <div class="prow-line">
          <input type="text" name="code" placeholder="输入会员卡密，如 ABCD-EFGH-JKLM-NPQR" style="width:340px">
          <button class="btn brown" type="submit">兑换会员</button>
        </div>
      </div>
    </form>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">我的额度</div>
  <div class="pcard-bd">
    <div class="prow">
      <label>剩余额度</label>
      <div class="prow-line">
        <input type="text" value="<?= e(quota_label($user)) ?>" readonly style="width:200px">
        <?php if ($showRef): ?><a class="btn" href="#referral">邀请获取</a><?php endif; ?>
      </div>
    </div>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="redeem">
      <div class="prow">
        <label>兑换额度</label>
        <div class="prow-line">
          <input type="text" name="code" placeholder="输入额度卡密，如 ABCD-EFGH-JKLM-NPQR" style="width:340px">
          <button class="btn primary" type="submit">兑换额度</button>
        </div>
      </div>
    </form>
    <p class="hint" style="margin:10px 0 0">
      已创建 <?= $used ?> 条短链<?= $showRef ? ' · 邀请好友注册可增加额度' : '' ?>
    </p>
  </div>
</div>

<?php if ($showRef): ?>
<div class="pcard" id="referral">
  <div class="pcard-hd">推荐有礼</div>
  <div class="pcard-bd">
    <div class="ref-row">
      <div class="qr-box" id="refQr"></div>
      <div class="ref-text">
        扫码或复制链接分享给好友，好友注册后<b>双方各得 <?= $refBonus ?> 条额度</b>。<br>
        已邀请 <b><?= $refCount ?></b> 人 · 邀请码 <b><?= e($refCode) ?></b>
        <div style="margin-top:6px;display:flex;gap:8px;align-items:center;flex-wrap:wrap">
          <input type="text" value="<?= e($refLink) ?>" readonly
                 style="height:28px;border:1px solid #e5e9f2;border-radius:6px;padding:0 8px;font-size:12px;
                        width:320px;max-width:100%;background:#fafbfc;color:#5b6472">
          <button class="btn sm" type="button" data-copy="<?= e($refLink) ?>">复制链接</button>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="pcard">
  <div class="pcard-hd">
    邮箱绑定
    <span class="spacer"></span>
    <span class="badge-on">已绑定</span>
  </div>
  <div class="pcard-bd">
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="email">
      <div class="prow">
        <label>新邮箱</label>
        <input type="email" name="new_email" placeholder="输入新的邮箱地址" required>
      </div>
      <div class="prow">
        <label>当前账号密码</label>
        <input type="password" name="password" placeholder="输入登录密码" required>
      </div>
      <div class="prow">
        <label>新邮箱验证码</label>
        <div class="prow-line">
          <input type="text" placeholder="6 位验证码" disabled style="width:150px;background:#fafbfc">
          <button class="btn sm" type="button" id="sendCodeBtn">发送验证码</button>
        </div>
      </div>
      <div class="prow">
        <button class="btn primary" type="submit">保存</button>
      </div>
    </form>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">修改密码</div>
  <div class="pcard-bd">
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="password">
      <div class="prow">
        <label>当前密码</label>
        <input type="password" name="old_password" placeholder="输入当前密码" required>
      </div>
      <div class="prow">
        <label>新密码</label>
        <input type="password" name="new_password" placeholder="至少 8 位" required minlength="8">
      </div>
      <div class="prow">
        <label>确认新密码</label>
        <input type="password" name="confirm_password" placeholder="再次输入新密码" required minlength="8">
      </div>
      <div class="prow">
        <button class="btn primary" type="submit">保存</button>
      </div>
    </form>
  </div>
</div>

<script src="<?= e(asset('qrcode.js')) ?>"></script>
<script>
(function () {
  var box = document.getElementById('refQr');
  if (box && typeof qrcode === 'function') {
    try {
      var qr = qrcode(0, 'M');
      qr.addData(<?= json_encode($refLink, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
      qr.make();
      box.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 0 });
    } catch (e) {}
  }

  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var v = btn.getAttribute('data-copy');
      var done = function () { var t = btn.textContent; btn.textContent = '已复制'; setTimeout(function () { btn.textContent = t; }, 1000); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(v).then(done, function () { window.prompt('复制：', v); });
      } else { window.prompt('复制：', v); }
    });
  });

  var sendBtn = document.getElementById('sendCodeBtn');
  if (sendBtn) {
    sendBtn.addEventListener('click', function () {
      sendBtn.textContent = '未配置邮件服务';
      sendBtn.disabled = true;
      setTimeout(function () { sendBtn.textContent = '发送验证码'; sendBtn.disabled = false; }, 2000);
    });
  }
})();
</script>
<?php user_end(); ?>
