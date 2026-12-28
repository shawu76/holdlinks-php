<?php
require __DIR__ . '/_auth.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

/** 生成唯一邀请码 */
function unique_ref_code(): string
{
    for ($i = 0; $i < 20; $i++) {
        $code = strtoupper(random_code(6));
        if (!db_row('SELECT id FROM hl_users WHERE ref_code = ? LIMIT 1', [$code])) {
            return $code;
        }
    }
    return strtoupper(random_code(8));
}

$allow  = (int) setting('allow_register', 1) === 1;
$gt     = geetest_client();
$err    = '';
$tab    = (string) ($_GET['tab'] ?? '');
if (!in_array($tab, ['login', 'register'], true)) {
    $tab = isset($_POST['do_register']) ? 'register' : 'login';
}
if ($tab === 'register' && !$allow) {
    $tab = 'login';
}

$email   = trim((string) ($_POST['email'] ?? ''));
$refCode = strtoupper(trim((string) ($_POST['ref'] ?? $_GET['ref'] ?? '')));
if ($refCode !== '' && $_SERVER['REQUEST_METHOD'] !== 'POST' && $allow) {
    $tab = 'register';
}
$inviter = $refCode !== ''
    ? db_row('SELECT id, quota FROM hl_users WHERE ref_code = ? AND status = 1 LIMIT 1', [$refCode])
    : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $isRegister = isset($_POST['do_register']);

    if (!csrf_verify()) {
        $err = '页面已过期（会话失效），请刷新页面后重试。';
    } elseif ($isRegister && !$allow) {
        $err = '当前已关闭注册，请联系管理员开通账号。';
    } else {
        $check = geetest_verify();
        if (!$check['ok']) {
            $err = $check['msg'];
        } elseif ($isRegister) {
            $password = (string) ($_POST['password'] ?? '');
            $confirm  = (string) ($_POST['confirm'] ?? '');

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $err = '请输入有效的邮箱地址。';
            } elseif (mb_strlen($password) < 8) {
                $err = '密码至少 8 位。';
            } elseif ($password !== $confirm) {
                $err = '两次输入的密码不一致。';
            } elseif (db_row('SELECT id FROM hl_users WHERE email = ? LIMIT 1', [$email])) {
                $err = '该邮箱已注册，请直接登录。';
            } else {
                $now   = date('Y-m-d H:i:s');
                $bonus = (int) setting('ref_bonus', 2);

                db_exec(
                    'INSERT INTO hl_users (email, password_hash, nickname, quota, api_token, ref_code, ref_by, status, last_login_at, last_login_ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?)',
                    [
                        $email,
                        password_hash($password, PASSWORD_DEFAULT),
                        mb_substr($email, 0, strpos($email, '@') ?: mb_strlen($email)),
                        default_quota(),
                        random_token(32),
                        unique_ref_code(),
                        $inviter ? (int) $inviter['id'] : 0,
                        $now,
                        client_ip(),
                        $now,
                    ]
                );
                $newId = (int) db()->lastInsertId();

                if ($inviter && $bonus > 0) {
                    db_exec('UPDATE hl_users SET quota = quota + ? WHERE id = ?', [$bonus, (int) $inviter['id']]);
                    db_exec('UPDATE hl_users SET quota = quota + ? WHERE id = ?', [$bonus, $newId]);
                }

                session_regenerate_id(true);
                $_SESSION['uid'] = $newId;
                flash('注册成功，已赠送 ' . default_quota() . ' 条短链额度。'
                    . ($inviter && $bonus > 0 ? '（邀请奖励 +' . $bonus . ' 条）' : ''));
                header('Location: index.php');
                exit;
            }
        } else {
            $password = (string) ($_POST['password'] ?? '');
            if ($email === '' || $password === '') {
                $err = '请输入邮箱和密码。';
            } else {
                $user = db_row('SELECT * FROM hl_users WHERE email = ? LIMIT 1', [$email]);
                if ($user && password_verify($password, $user['password_hash'])) {
                    if ((int) $user['status'] !== 1) {
                        $err = '该账号已被停用，请联系管理员。';
                    } else {
                        session_regenerate_id(true);
                        $_SESSION['uid'] = (int) $user['id'];
                        db_exec(
                            'UPDATE hl_users SET last_login_at = ?, last_login_ip = ? WHERE id = ?',
                            [date('Y-m-d H:i:s'), client_ip(), (int) $user['id']]
                        );
                        header('Location: index.php');
                        exit;
                    }
                } else {
                    $err = '邮箱或密码不正确。';
                }
            }
        }
    }

    $tab = $isRegister ? 'register' : 'login';
}

$siteName = (string) setting('name', '网盘短链助手');
$captchaFailed = $err !== '' && (mb_strpos($err, '验证') !== false || mb_strpos($err, '人机') !== false);
?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $tab === 'register' ? '注册' : '登录' ?> · <?= e($siteName) ?></title>
<meta name="robots" content="noindex,nofollow">
<link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
<style>
*,*::before,*::after{box-sizing:border-box}
body{margin:0;background:#f4f6f9;color:#1f2430;font-size:13px;line-height:1.6;
  font-family:-apple-system,BlinkMacSystemFont,"微软雅黑","Segoe UI",Roboto,Arial,sans-serif}
.auth-wrap{min-height:100vh;display:grid;place-items:center;padding:24px}
.auth-card{width:100%;max-width:390px;background:#fff;border:1px solid #eef0f4;border-radius:14px;
  padding:30px 26px;box-shadow:0 10px 34px rgba(16,24,40,.06)}
.auth-card h1{font-size:18px;margin:0 0 4px;display:flex;align-items:center;gap:9px}
.mark{width:26px;height:26px;border-radius:7px;background:#2f7df6;color:#fff;display:grid;place-items:center;
  font-size:11px;font-weight:800;flex:0 0 26px}
.auth-card p.sub{color:#8a919c;font-size:12.5px;margin:0 0 18px}
.tabs{display:flex;background:#f2f4f8;border-radius:9px;padding:3px;margin-bottom:18px}
.tabs a{flex:1;text-align:center;padding:8px 0;border-radius:7px;color:#6b7280;font-size:13.5px;
  font-weight:600;text-decoration:none;transition:background .18s,color .18s,box-shadow .18s}
.tabs a:hover{color:#1f2430}
.tabs a.on{background:#fff;color:#1aa06b;box-shadow:0 1px 3px rgba(16,24,40,.1)}
.tabs a.disabled{opacity:.45;pointer-events:none}
.field{margin-bottom:14px}
.field label{display:block;font-size:12.5px;font-weight:600;margin-bottom:6px}
.field label .opt{color:#8a919c;font-weight:400}
.field input{width:100%;height:38px;border:1px solid #e5e9f2;border-radius:7px;padding:0 12px;font-size:13px;
  font-family:inherit;outline:none;transition:border-color .15s,box-shadow .15s}
.field input:focus{border-color:#1aa06b;box-shadow:0 0 0 3px rgba(26,160,107,.08)}
.ai-btn{width:100%;height:40px;border:0;border-radius:7px;background:#1aa06b;color:#fff;font-size:14px;
  font-weight:600;font-family:inherit;cursor:pointer;margin-top:4px;transition:background .15s}
.ai-btn:hover{background:#178f5f}
.ai-btn:disabled{opacity:.5;cursor:not-allowed}
.alert{padding:9px 12px;border-radius:6px;font-size:12.5px;margin-bottom:14px;border:1px solid;
  background:#fff5f5;border-color:#f6d0cd;color:#c22a24}
.captcha-box{margin:2px 0 8px;min-height:44px}
.captcha-tip{color:#c22a24;font-size:12px;margin:2px 0 8px;text-align:center;min-height:0}
.captcha-tip:empty{display:none}
.captcha-tip a{color:#c22a24;text-decoration:underline;cursor:pointer}
.auth-foot{margin-top:14px;text-align:center;color:#8a919c;font-size:12.5px}
.auth-foot a{color:#1aa06b;text-decoration:none}
.ref-tip{background:#f0fbf5;border:1px solid #c9ecd9;color:#0f7a4a;border-radius:6px;padding:8px 11px;
  font-size:12px;margin-bottom:14px}
.pane{display:none}
.pane.on{display:block}
</style>
</head>
<body>
<div class="auth-wrap">
  <div class="auth-card">
    <h1><span class="mark">HL</span><?= $tab === 'register' ? '创建账号' : '用户登录' ?></h1>
    <p class="sub"><?= $tab === 'register'
        ? '注册即赠送 ' . (int) default_quota() . ' 条短链额度'
        : '登录后可自助创建与管理网盘短链' ?></p>

    <div class="tabs">
      <a href="login.php?tab=login" class="<?= $tab === 'login' ? 'on' : '' ?>">登录</a>
      <a href="login.php?tab=register<?= $refCode !== '' ? '&ref=' . urlencode($refCode) : '' ?>"
         class="<?= $tab === 'register' ? 'on' : '' ?><?= $allow ? '' : ' disabled' ?>">注册</a>
    </div>

    <?php if ($err !== ''): ?><div class="alert"><?= e($err) ?></div><?php endif; ?>
    <?php if (!$allow): ?><div class="alert">当前已关闭注册，请联系管理员开通账号。</div><?php endif; ?>
    <?php if ($tab === 'register' && $inviter): ?>
      <div class="ref-tip">已识别邀请码 <?= e($refCode) ?>，注册后双方各得 <?= (int) setting('ref_bonus', 2) ?> 条额度</div>
    <?php endif; ?>

    <!-- 登录表单 -->
    <form class="pane <?= $tab === 'login' ? 'on' : '' ?>" id="loginPane" method="post" action="login.php?tab=login" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="lot_number" id="lot_login">
      <input type="hidden" name="captcha_output" id="out_login">
      <input type="hidden" name="pass_token" id="tok_login">
      <input type="hidden" name="gen_time" id="gen_login">
      <div class="field">
        <label for="login_email">邮箱</label>
        <input id="login_email" name="email" type="email" required value="<?= $tab === 'login' ? e($email) : '' ?>" placeholder="you@example.com">
      </div>
      <div class="field">
        <label for="login_password">密码</label>
        <input id="login_password" name="password" type="password" required>
      </div>
      <?php if ($gt['on']): ?>
        <div class="captcha-box" id="captchaLogin"></div>
        <div class="captcha-tip" id="tipLogin"><?= ($captchaFailed && $tab === 'login') ? '点击「重新验证」可再次尝试' : '' ?></div>
      <?php endif; ?>
      <button class="ai-btn" type="submit">登录</button>
      <?php if ($allow): ?>
        <div class="auth-foot">还没有账号？<a href="login.php?tab=register<?= $refCode !== '' ? '&ref=' . urlencode($refCode) : '' ?>">立即注册</a></div>
      <?php endif; ?>
    </form>

    <!-- 注册表单 -->
    <form class="pane <?= $tab === 'register' ? 'on' : '' ?>" id="regPane" method="post" action="login.php?tab=register" autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="do_register" value="1">
      <input type="hidden" name="lot_number" id="lot_reg">
      <input type="hidden" name="captcha_output" id="out_reg">
      <input type="hidden" name="pass_token" id="tok_reg">
      <input type="hidden" name="gen_time" id="gen_reg">
      <?php if ($refCode !== ''): ?><input type="hidden" name="ref" value="<?= e($refCode) ?>"><?php endif; ?>
      <div class="field">
        <label for="reg_email">邮箱</label>
        <input id="reg_email" name="email" type="email" required value="<?= $tab === 'register' ? e($email) : '' ?>" placeholder="you@example.com">
      </div>
      <div class="field">
        <label for="reg_password">密码 <span class="opt">至少 8 位</span></label>
        <input id="reg_password" name="password" type="password" required minlength="8">
      </div>
      <div class="field">
        <label for="reg_confirm">确认密码</label>
        <input id="reg_confirm" name="confirm" type="password" required minlength="8">
      </div>
      <?php if ($gt['on']): ?>
        <div class="captcha-box" id="captchaReg"></div>
        <div class="captcha-tip" id="tipReg"><?= ($captchaFailed && $tab === 'register') ? '点击「重新验证」可再次尝试' : '' ?></div>
      <?php endif; ?>
      <button class="ai-btn" type="submit" <?= $allow ? '' : 'disabled' ?>>注册并登录</button>
      <div class="auth-foot">已有账号？<a href="login.php?tab=login">返回登录</a></div>
    </form>
  </div>
</div>
<?php if ($gt['on']): ?>
<script src="https://static.geetest.com/v4/gt4.js"></script>
<script>
(function () {
  var GT_ID = <?= json_encode($gt['id']) ?>;

  function setupCaptcha(paneId, boxId, tipId, f) {
    var form = document.getElementById(paneId);
    var box  = document.getElementById(boxId);
    var tip  = document.getElementById(tipId);
    if (!form || !box) { return null; }

    var inst = null, passed = false, ready = false;

    function clearFields() {
      [f.lot, f.out, f.pass, f.time].forEach(function (id) {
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

    // 重置：优先复用官方 reset()，绝不重建实例（重建会多出一个按钮）
    function reset() {
      passed = false;
      clearFields();
      if (inst && typeof inst.reset === 'function') {
        try { inst.reset(); return; } catch (e) {}
      }
      // 兜底：实例不可用时才重建，且先彻底清空容器
      if (inst && typeof inst.destroy === 'function') {
        try { inst.destroy(); } catch (e) {}
      }
      inst   = null;
      ready  = false;
      box.innerHTML = '';
      var parent = box.parentNode;
      if (parent) {
        Array.prototype.slice.call(parent.querySelectorAll('.geetest_holder, .geetest_box')).forEach(function (n) {
          if (n !== box && !box.contains(n)) { n.remove(); }
        });
      }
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
          try { captcha.appendTo('#' + boxId); }
          catch (e) { say('极验渲染失败：' + (e && e.message ? e.message : e)); }

          captcha.onReady(function () { ready = true; if (!passed) { say(''); } });

          captcha.onSuccess(function () {
            var v = captcha.getValidate() || {};
            document.getElementById(f.lot).value  = v.lot_number     || '';
            document.getElementById(f.out).value  = v.captcha_output || '';
            document.getElementById(f.pass).value = v.pass_token     || '';
            document.getElementById(f.time).value = v.gen_time       || '';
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

    // 改动邮箱/密码 → 之前的验证结果对新的一次提交已不可信，清票据并要求重验
    ['email', 'password', 'confirm'].forEach(function (name) {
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
      if (!ready && box.children.length === 0) {
        say('极验未能渲染：请检查 captcha_id 是否正确、浏览器是否拦截了 geetest.com', true);
      }
    }, 8000);

    return { reset: reset };
  }

  // 只初始化「当前可见」的那个表单：
  // 另一个表单是 display:none，极验在其中渲染会量到 0 尺寸，
  // 一旦切换页签就会显示成「第二个验证按钮」（历史 bug）。
  var TAB = <?= json_encode($tab) ?>;
  var cap = null;

  if (TAB === 'login' && document.getElementById('captchaLogin')) {
    cap = setupCaptcha('loginPane', 'captchaLogin', 'tipLogin',
      { lot: 'lot_login', out: 'out_login', pass: 'tok_login', time: 'gen_login' });
  } else if (TAB === 'register' && document.getElementById('captchaReg')) {
    cap = setupCaptcha('regPane', 'captchaReg', 'tipReg',
      { lot: 'lot_reg', out: 'out_reg', pass: 'tok_reg', time: 'gen_reg' });
  }

  // 服务端判定验证失败 → 自动重建验证实例，用户可直接再验一次
  var failedTab = <?= json_encode($captchaFailed ? $tab : '') ?>;
  if (failedTab !== '' && failedTab === TAB && cap) { cap.reset(); }
})();
</script>
<?php endif; ?>
</body>
</html>