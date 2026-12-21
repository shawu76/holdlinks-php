<?php
require __DIR__ . '/_auth.php';
$user = require_user();

/* 生成 / 重置密钥 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_token') {
    if (!csrf_verify()) {
        flash('页面已过期，请重试。', 'err');
    } else {
        $token = random_token(32);
        db_exec('UPDATE hl_users SET api_token = ? WHERE id = ?', [$token, (int) $user['id']]);
        flash('新密钥已生成，旧密钥立即失效。');
    }
    header('Location: api.php');
    exit;
}

if (empty($user['api_token'])) {
    $token = random_token(32);
    db_exec('UPDATE hl_users SET api_token = ? WHERE id = ?', [$token, (int) $user['id']]);
    $user['api_token'] = $token;
}

$key      = (string) $user['api_token'];
$masked   = substr($key, 0, 8) . str_repeat('•', 16);
$apiBase  = site_origin() . base_path() . '/api';
$rateMax  = 30;
$rateWin  = 60;

$endpoints = [
    ['GET',  $apiBase . '/check', '检查密钥', '返回账号状态与剩余额度'],
    ['POST', $apiBase . '/create', '创建短链', '传 url（或 text）即可生成短链'],
    ['GET',  $apiBase . '/query', '查询短链', '按短码查询短链详情与访问量'],
    ['POST', $apiBase . '/update', '修改短链', '修改目标地址、资源名称或启停状态'],
    ['GET',  $apiBase . '/statistics', '查询统计', '返回账号维度的汇总数据'],
];

$params = [
    ['key', '密钥', '必填，个人中心 → 开放 API 里获取'],
    ['url', '长链接', '必填，网盘分享链接（也支持用 text 传整段分享文案）'],
    ['name', '资源名称', '选填，不填会自动从链接/文案中提取'],
    ['pwd', '密码', '选填，4 位提取码，会自动拼到链接后面'],
    ['remark', '备注', '选填，写入资源简介'],
];

$returns = [
    ['code', '状态码', '0 表示成功，其他为失败'],
    ['message', '提示信息', '成功为 ok，失败为具体原因'],
    ['data', '短链信息', '创建时返回 short_url / short_code / title / netdisk / quota_left；query 接口另含 link_state（ok / invalid / unknown / unchecked）与 link_checked_at'],
];

$curl = "curl -X POST '" . $apiBase . "/create' \\\n"
    . "  -d 'key=" . $key . "' \\\n"
    . "  -d 'url=https://pan.baidu.com/s/1vhpZ9WmbC3G0pSXxe8zq7' \\\n"
    . "  -d 'name=示例资源 2026'";

$js = "const res = await fetch('" . $apiBase . "/create', {\n"
    . "  method: 'POST',\n"
    . "  headers: { 'Content-Type': 'application/x-www-form-urlencoded' },\n"
    . "  body: new URLSearchParams({\n"
    . "    key: '" . $key . "',\n"
    . "    url: 'https://pan.quark.cn/s/abcdef123456',\n"
    . "    name: '示例资源'\n"
    . "  })\n"
    . "});\n"
    . "const json = await res.json();\n"
    . "console.log(json.data.short_url);";

$py = "import requests\n\n"
    . "resp = requests.post('" . $apiBase . "/create', data={\n"
    . "    'key': '" . $key . "',\n"
    . "    'url': 'https://pan.xunlei.com/s/VPSryokpdtvsgtxAPTgZGZnA17',\n"
    . "    'name': '示例资源',\n"
    . "    'pwd': '',\n"
    . "}, timeout=10)\n\n"
    . "print(resp.json())";

user_head('开放 API', 'api');
?>
<div class="pcard">
  <div class="pcard-hd">开放 API 管理</div>
  <div class="pcard-bd">
    <p class="hint" style="margin:0 0 12px">
      将密钥粘贴到第三方软件中，即可创建短链接，方便快捷。
    </p>
    <form method="post" onsubmit="return confirm('生成新密钥后旧密钥立即失效，确定继续？');">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="reset_token">
      <button class="btn primary" type="submit">生成新密钥</button>
    </form>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">密钥信息</div>
  <div class="pcard-bd tight">
    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
      <code class="mono" id="keyBox" data-full="<?= e($key) ?>" data-masked="<?= e($masked) ?>"
            style="background:#fafbfc;border:1px solid #eef0f4;border-radius:5px;padding:5px 10px;color:#39404d">
        <?= e($masked) ?>
      </code>
      <button class="btn sm" type="button" id="toggleKey">显示</button>
      <button class="btn sm" type="button" data-copy="<?= e($key) ?>">复制</button>
    </div>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">接口说明</div>
  <div class="pcard-bd">
    <div class="table-wrap">
    <table class="doc-table">
      <thead>
        <tr>
          <th style="width:90px">请求方式</th>
          <th style="width:360px">接口地址</th>
          <th style="width:110px">说明</th>
          <th>备注</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($endpoints as $ep): ?>
        <tr>
          <td><span class="tag <?= $ep[0] === 'POST' ? 'xunlei' : 'baidu' ?>"><?= e($ep[0]) ?></span></td>
          <td class="mono" style="word-break:break-all"><?= e($ep[1]) ?></td>
          <td><?= e($ep[2]) ?></td>
          <td class="hint"><?= e($ep[3]) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <p class="hint" style="margin:12px 0 0">
      接口地址也可写成 <code class="mono"><?= e(site_origin() . base_path()) ?>/api.php?action=create</code>（未开伪静态时用这种形式）。
    </p>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">请求参数</div>
  <div class="pcard-bd">
    <div class="table-wrap">
    <table class="doc-table">
      <thead><tr><th style="width:120px">参数</th><th style="width:110px">名称</th><th>说明</th></tr></thead>
      <tbody>
        <?php foreach ($params as $p): ?>
        <tr>
          <td class="mono"><?= e($p[0]) ?></td>
          <td><?= e($p[1]) ?></td>
          <td class="hint"><?= e($p[2]) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">返回值</div>
  <div class="pcard-bd">
    <div class="table-wrap">
    <table class="doc-table">
      <thead><tr><th style="width:120px">参数</th><th style="width:110px">名称</th><th>说明</th></tr></thead>
      <tbody>
        <?php foreach ($returns as $p): ?>
        <tr>
          <td class="mono"><?= e($p[0]) ?></td>
          <td><?= e($p[1]) ?></td>
          <td class="hint"><?= e($p[2]) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <p class="hint" style="margin:12px 0 0">
      请求频率：每个账号每 <?= $rateWin ?> 秒最多 <?= $rateMax ?> 次，超限返回 <code class="mono">code=1004</code>。
    </p>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">请求示例</div>
  <div class="pcard-bd">
    <div class="code-label">cURL</div>
    <pre class="code"><?= e($curl) ?></pre>

    <div class="code-label">JavaScript（浏览器 / Node）</div>
    <pre class="code"><?= e($js) ?></pre>

    <div class="code-label">Python</div>
    <pre class="code"><?= e($py) ?></pre>
  </div>
</div>

<script>
(function () {
  var box = document.getElementById('keyBox');
  var toggle = document.getElementById('toggleKey');
  var shown = false;
  if (toggle) {
    toggle.addEventListener('click', function () {
      shown = !shown;
      box.textContent = shown ? box.getAttribute('data-full') : box.getAttribute('data-masked');
      toggle.textContent = shown ? '隐藏' : '显示';
    });
  }

  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var v = btn.getAttribute('data-copy');
      var done = function () { var t = btn.textContent; btn.textContent = '已复制'; setTimeout(function () { btn.textContent = t; }, 1000); };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(v).then(done, function () { window.prompt('复制密钥：', v); });
      } else { window.prompt('复制密钥：', v); }
    });
  });
})();
</script>
<?php user_end(); ?>
