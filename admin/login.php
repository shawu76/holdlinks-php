<?php
require __DIR__ . '/_auth.php';

if (current_admin()) {
    header('Location: ' . admin_url('index.php'));
    exit;
}

$err = '';
$gt  = geetest_client();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $err = '页面已过期（会话失效），请刷新页面后重试。';
    } else {
        $check = geetest_verify();
        if (!$check['ok']) {
            $err = $check['msg'];
        } else {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');

            if ($username === '' || $password === '') {
                $err = '请输入用户名和密码。';
            } else {
                $admin = db_row('SELECT * FROM hl_admins WHERE username = ? LIMIT 1', [$username]);
                if ($admin && password_verify($password, $admin['password_hash'])) {
                    session_regenerate_id(true);
                    $_SESSION['admin_id'] = (int) $admin['id'];
                    db_exec(
                        'UPDATE hl_admins SET last_login_at = ?, last_login_ip = ? WHERE id = ?',
                        [date('Y-m-d H:i:s'), client_ip(), (int) $admin['id']]
                    );
                    header('Location: ' . admin_url('index.php'));
                    exit;
                }
                $err = '用户名或密码不正确。';
            }
        }
    }
}

$captchaFailed = $err !== '' && (mb_strpos($err, '验证') !== false || mb_strpos($err, '人机') !== false);
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登录 · 后台管理</title>
<meta name="robots" content="noindex,nofollow">
<link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
<style>
*,*::before,*::after{box-sizing:border-box}
body{margin:0;background:#f4f6fb;color:#1f2430;font-size:14px;line-height:1.6;
  font-family:-apple-system,BlinkMacSystemFont,"微软雅黑","Segoe UI",Roboto,Arial,sans-serif}
.login-wrap{min-height:100vh;display:grid;place-items:center;padding:20px}
.login-card{width:100%;max-width:380px;background:#fff;border:1px solid #e5e9f2;border-radius:18px;
  padding:32px 28px;box-shadow:0 12px 40px rgba(13,83,255,.08)}
.login-card h1{font-size:19px;margin:0 0 4px;display:flex;align-items:center;gap:10px}
.login-card h1 i{width:30px;height:30px;border-radius:9px;background:#0d53ff;color:#fff;display:grid;
  place-items:center;font-style:normal;font-size:13px;font-weight:800}
.login-card p.sub{color:#7b8492;font-size:13px;margin:0 0 22px}
label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
input{width:100%;border:1px solid #e5e9f2;border-radius:9px;padding:10px 12px;font-size:14px;
  font-family:inherit;outline:none;transition:.15s}
input:focus{border-color:#0d53ff;box-shadow:0 0 0 3px rgba(13,83,255,.08)}
.field{margin-bottom:16px}
button[type=submit]{width:100%;height:42px;border:0;border-radius:10px;background:#0d53ff;color:#fff;font-size:15px;
  font-weight:600;font-family:inherit;cursor:pointer;margin-top:6px}
button[type=submit]:hover{background:#0b47d6}
.alert{padding:10px 13px;border-radius:10px;font-size:13px;margin-bottom:16px;
  background:#fff5f5;border:1px solid #f6d0cd;color:#c22a24}
.captcha-box{margin:2px 0 10px;min-height:44px}
.captcha-tip{color:#c22a24;font-size:12px;margin-top:8px;text-align:center}
.foot{margin-top:20px;text-align:center;color:#9aa2ae;font-size:12px}
</style>
</head>
<body>
<div class="login-wrap">
  <form class="login-card" id="adminLoginForm" method="post" autocomplete="off">
    <h1><i>HL</i>后台登录</h1>
    <p class="sub">请输入管理员账号以管理资源短链</p>
    <?php if ($err !== ''): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <div class="field">
      <label for="username">用户名</label>
      <input id="username" name="username" type="text" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
    </div>
    <div class="field">
      <label for="password">密码</label>
      <input id="password" name="password" type="password" required>
    </div>
    <?php if ($gt['on']): ?>
      <input type="hidden" name="lot_number" id="lot_number">
      <input type="hidden" name="captcha_output" id="captcha_output">
      <input type="hidden" name="pass_token" id="pass_token">
      <input type="hidden" name="gen_time" id="gen_time">
      <div class="captcha-box" id="captchaBox"></div>
      <div class="captcha-tip" id="captchaTip"></div>
    <?php endif; ?>
    <button type="submit">登录</button>
    <div class="foot"><a href="<?= e(base_path()) ?>/" style="color:#7b8492;text-decoration:none">← 返回前台</a></div>
  </form>
</div>
<?php if ($gt['on']): ?>
<script src="https://static.geetest.com/v4/gt4.js"></script>
<script>
(function () {
  var form = document.getElementById('adminLoginForm');
  var box  = document.getElementById('captchaBox');
  var tip  = document.getElementById('captchaTip');
  var F = { lot: 'lot_number', out: 'captcha_output', pass: 'pass_token', time: 'gen_time' };
  var inst = null, passed = false, ready = false;
  var GT_ID = <?= json_encode($gt['id']) ?>;

  function clearFields() {
    [F.lot, F.out, F.pass, F.time].forEach(function (id) {
      var el = document.getElementById(id);
      if (el) { el.value = ''; }
    });
  }

  function say(msg, retry) {
    if (!tip) { return; }
    if (!msg) { tip.innerHTML = ''; return; }
    tip.innerHTML = msg + (retry ? ' <a href="javascript:;">重新验证</a>' : '');
    var a = tip.querySelector('a');
    if (a) { a.addEventListener('click', function () { reset(); say(''); }); }
  }

  // 复用官方 reset()，不重建实例（重建会多出一个按钮）
  function reset() {
    passed = false;
    clearFields();
    if (inst && typeof inst.reset === 'function') {
      try { inst.reset(); return; } catch (e) {}
    }
    if (inst && typeof inst.destroy === 'function') {
      try { inst.destroy(); } catch (e) {}
    }
    inst = null; ready = false;
    if (box) { box.innerHTML = ''; }
    init();
  }

  function init() {
    if (typeof initGeetest4 !== 'function') {
      say('极验脚本未能加载，请刷新页面或检查网络');
      return;
    }
    try {
      initGeetest4({
        captchaId: GT_ID,
        product: 'float',
        language: 'zho',
        nativeButton: { width: '100%', height: '42px' }
      }, function (captcha) {
        inst = captcha;
        try { captcha.appendTo('#captchaBox'); }
        catch (e) { say('极验渲染失败：' + (e && e.message ? e.message : e)); }

        captcha.onReady(function () { ready = true; if (!passed) { say(''); } });

        captcha.onSuccess(function () {
          var v = captcha.getValidate() || {};
          document.getElementById(F.lot).value  = v.lot_number     || '';
          document.getElementById(F.out).value  = v.captcha_output || '';
          document.getElementById(F.pass).value = v.pass_token     || '';
          document.getElementById(F.time).value = v.gen_time       || '';
          passed = true;
          say('');
        });

        captcha.onClose(function () { if (!passed) { clearFields(); say(''); } });

        captcha.onError(function (e) {
          var d = (e && (e.code || e.msg)) ? ('（' + (e.code || '') + ' ' + (e.msg || '') + '）') : '';
          say('极验加载失败' + d + '，请检查 captcha_id 或刷新页面');
        });
      });
    } catch (err) {
      say('极验初始化异常：' + (err && err.message ? err.message : err));
    }
  }

  // 改动账号/密码 → 票据作废，要求重验
  ['username', 'password'].forEach(function (name) {
    var el = form.querySelector('input[name="' + name + '"]');
    if (!el) { return; }
    el.addEventListener('input', function () {
      if (passed) {
        passed = false;
        clearFields();
        say('');
        if (inst && typeof inst.reset === 'function') { try { inst.reset(); } catch (e) {} }
      }
    });
  });

  form.addEventListener('submit', function (e) {
    if (passed) { return; }
    e.preventDefault();
    if (inst && ready) {
      try { (inst.showBox || inst.showCaptcha).call(inst); } catch (e2) {}
      say('请先完成上方的人机验证');
    } else {
      say('验证组件尚未就绪，请稍候重试');
    }
  });

  init();

  setTimeout(function () {
    if (!ready && box && box.children.length === 0) {
      say('极验未能渲染：请检查 captcha_id 是否正确、浏览器是否拦截了 geetest.com', true);
    }
  }, 8000);

  // 服务端判定验证失败 → 自动重建，用户可直接再验
  <?php if ($captchaFailed): ?>reset();<?php endif; ?>
})();
</script>
<?php endif; ?>
</body>
</html>
