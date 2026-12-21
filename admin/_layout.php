<?php
/**
 * 后台公共布局
 */

function admin_head(string $title, string $active = ''): void
{
    $siteName = (string) setting('name', '网盘短链助手');
    $nav      = [
        'resources' => ['index.php', '资源管理'],
        'users'     => ['users.php', '用户管理'],
        'cards'     => ['cards.php', '卡密管理'],
        'backup'    => ['backup.php', '数据备份'],
        'settings'  => ['settings.php', '站点设置'],
        'upgrade'   => ['upgrade.php', '系统升级'],
    ];
    $f = flash();
    ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · 后台管理</title>
<meta name="robots" content="noindex,nofollow">
<link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
<style>
*,*::before,*::after{box-sizing:border-box}
:root{
  --brand:#0d53ff; --brand-soft:#eef3ff; --bg:#f4f6fb; --card:#fff;
  --line:#e5e9f2; --text:#1f2430; --muted:#7b8492; --ok:#0a8f4d; --danger:#e0322b;
}
body{margin:0;background:var(--bg);color:var(--text);font-size:14px;line-height:1.6;
  font-family:-apple-system,BlinkMacSystemFont,"微软雅黑","Segoe UI",Roboto,Arial,sans-serif;}
a{color:var(--brand);text-decoration:none}
a:hover{opacity:.85}
.topbar{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:20}
.topbar-in{max-width:1180px;margin:0 auto;padding:0 20px;height:60px;display:flex;align-items:center;gap:24px}
.brand{display:flex;align-items:center;gap:10px;font-weight:700;font-size:16px;color:var(--text)}
.brand i{width:30px;height:30px;border-radius:9px;background:var(--brand);color:#fff;display:grid;
  place-items:center;font-style:normal;font-size:13px;font-weight:800;letter-spacing:.5px}
.nav{display:flex;gap:6px;margin-left:8px}
.nav a{padding:7px 14px;border-radius:8px;color:#4d5666;font-size:14px}
.nav a:hover{background:#f1f4fa;color:var(--text);opacity:1}
.nav a.on{background:var(--brand-soft);color:var(--brand);font-weight:600}
.ver{background:#eef3ff;border:1px solid #d3e2ff;border-radius:6px;padding:3px 9px;font-size:12px;
  color:var(--brand);font-weight:700;white-space:nowrap}
.topbar-right{margin-left:auto;display:flex;align-items:center;gap:14px;color:var(--muted);font-size:13px}
.wrap{max-width:1180px;margin:0 auto;padding:22px 20px 60px}
.page-head{display:flex;align-items:center;gap:12px;margin-bottom:18px;flex-wrap:wrap}
.page-head h1{font-size:20px;margin:0;font-weight:700}
.page-head .sub{color:var(--muted);font-size:13px}
.page-head .spacer{margin-left:auto}
.card{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:18px 20px;margin-bottom:16px}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:18px}
.stat{display:block;background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px 18px;color:inherit;text-decoration:none}
.stat b{display:block;font-size:24px;line-height:1.3;font-weight:700}
.stat span{color:var(--muted);font-size:13px}
.btn{display:inline-flex;align-items:center;gap:6px;height:34px;padding:0 14px;border-radius:8px;
  border:1px solid var(--line);background:#fff;color:#39404d;font-size:13px;cursor:pointer;
  font-family:inherit;transition:.15s;white-space:nowrap}
.btn:hover{border-color:#c9d3e6;background:#fafbff;opacity:1}
.btn.primary{background:var(--brand);border-color:var(--brand);color:#fff}
.btn.primary:hover{background:#0b47d6;border-color:#0b47d6}
.btn.danger{color:var(--danger);border-color:#f3c9c7}
.btn.danger:hover{background:#fff5f5}
.btn.sm{height:28px;padding:0 10px;font-size:12px}
table{width:100%;border-collapse:collapse;font-size:13px}
th,td{padding:11px 10px;text-align:left;border-bottom:1px solid #eef1f7;vertical-align:middle}
th{color:var(--muted);font-weight:600;font-size:12px;background:#fafbfe;white-space:nowrap}
tr:last-child td{border-bottom:0}
td.title{max-width:320px}
td.title .t{display:block;font-weight:600;color:var(--text);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
td.title .u{display:block;color:var(--muted);font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.tag{display:inline-block;padding:1px 8px;border-radius:6px;font-size:12px;background:#eef3ff;color:var(--brand);white-space:nowrap}
.tag.off{background:#f2f3f5;color:#8a9099}
.tag.baidu{background:#eef5ff;color:#176ee8}
.tag.xunlei{background:#eaf3ff;color:#2f8af5}
.code{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:12px;color:#39404d;
  background:#f5f7fb;border:1px solid var(--line);border-radius:6px;padding:2px 7px}
.actions{display:flex;gap:6px;flex-wrap:wrap}
form.inline{display:inline}
.field{margin-bottom:16px}
.field label{display:block;font-size:13px;font-weight:600;margin-bottom:6px}
.field .hint{color:var(--muted);font-size:12px;font-weight:400;margin-left:6px}
.input,select,textarea{width:100%;border:1px solid var(--line);border-radius:9px;padding:9px 12px;
  font-size:14px;font-family:inherit;color:var(--text);background:#fff;outline:none;transition:.15s}
.input:focus,select:focus,textarea:focus{border-color:var(--brand);box-shadow:0 0 0 3px rgba(13,83,255,.08)}
textarea{min-height:90px;resize:vertical}
.grid2{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}
.alert{padding:11px 14px;border-radius:10px;font-size:13px;margin-bottom:16px;border:1px solid}
.alert.ok{background:#f0fbf4;border-color:#c6ecd6;color:#0a7a44}
.alert.err{background:#fff5f5;border-color:#f6d0cd;color:#c22a24}
.empty{padding:48px 0;text-align:center;color:var(--muted)}
.pager{display:flex;gap:6px;justify-content:center;padding-top:16px;flex-wrap:wrap}
.pager a,.pager span{min-width:32px;height:32px;padding:0 8px;display:grid;place-items:center;
  border:1px solid var(--line);border-radius:8px;font-size:13px;color:#39404d;background:#fff}
.pager .cur{background:var(--brand);border-color:var(--brand);color:#fff}
.searchbar{display:flex;gap:10px;margin-bottom:14px}
.searchbar .input{max-width:320px}
.login-wrap{min-height:100vh;display:grid;place-items:center;padding:20px}
.login-card{width:100%;max-width:380px;background:#fff;border:1px solid var(--line);border-radius:18px;
  padding:32px 28px;box-shadow:0 12px 40px rgba(13,83,255,.08)}
.login-card h1{font-size:19px;margin:0 0 4px}
.login-card p.sub{color:var(--muted);font-size:13px;margin:0 0 22px}
/* 站点设置分页签 */
.set-tabs{display:flex;gap:6px;flex-wrap:wrap;margin:0 0 18px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:8px;position:sticky;top:68px;z-index:15;box-shadow:0 6px 18px rgba(13,83,255,.05)}
.set-tab{display:inline-flex;align-items:center;gap:7px;padding:8px 14px;border-radius:9px;font-size:13.5px;color:#4d5666;text-decoration:none;white-space:nowrap;transition:.15s}
.set-tab:hover{background:#f3f6fc;color:var(--text);opacity:1}
.set-tab.on{background:var(--brand-soft);color:var(--brand);font-weight:700}
.set-tab i{width:6px;height:6px;border-radius:50%;background:#c9d1de;display:inline-block}
.set-tab i.on{background:#0a8f4d;box-shadow:0 0 0 3px rgba(10,143,77,.12)}
.set-tab i.off{background:#e0322b;box-shadow:0 0 0 3px rgba(224,50,43,.10)}
.set-pane{display:none}
.set-pane.on{display:block}
.card h2.sec{display:flex;align-items:center;gap:8px;font-size:15px;margin:0 0 4px;flex-wrap:wrap}
.card h2.sec>b{width:3px;height:14px;border-radius:2px;background:var(--brand);display:inline-block;flex:0 0 3px}
.sec-desc{color:var(--muted);font-size:12.5px;line-height:1.7;margin:0 0 14px}
@media (max-width:760px){
  .set-tabs{position:static;flex-wrap:nowrap;overflow-x:auto;white-space:nowrap}
  .set-tab{flex:0 0 auto}
  .stats{grid-template-columns:1fr 1fr}
  .grid2{grid-template-columns:1fr}
  .wrap{padding:16px 12px 50px}
  .topbar-in{height:auto;min-height:54px;flex-wrap:wrap;gap:8px 10px;padding:8px 12px}
  .brand span{display:none}
  .nav{order:3;flex:0 0 100%;width:100%;margin-left:0;overflow-x:auto;white-space:nowrap;gap:4px;padding-bottom:2px}
  .nav a{flex:0 0 auto;padding:6px 12px;font-size:13px}
  .topbar-right{gap:10px}
  table.resp th:nth-child(3),table.resp td:nth-child(3){display:none}
}
</style>
</head>
<body>
<div class="topbar">
  <div class="topbar-in">
    <div class="brand"><i>HL</i><span><?= e($siteName) ?></span></div>
    <nav class="nav">
      <?php foreach ($nav as $key => $item): ?>
        <a href="<?= e(admin_url($item[0])) ?>" class="<?= $active === $key ? 'on' : '' ?>"><?= e($item[1]) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="topbar-right">
      <span class="ver" title="代码版本 <?= e(HL_VERSION) ?> · 构建 <?= e(HL_BUILD) ?>">v<?= e(HL_VERSION) ?></span>
      <a href="<?= e(base_path()) ?>/" target="_blank" rel="noopener">查看前台</a>
      <a href="<?= e(admin_url('logout.php')) ?>">退出登录</a>
    </div>
  </div>
</div>
<div class="wrap">
<?php if (hl_need_upgrade()): ?>
  <div class="alert err" style="margin-bottom:14px">
    数据库结构落后于代码版本（当前 v<?= (int) hl_db_version(db()) ?>，最新 v<?= hl_latest_version() ?>）。
    请前往 <a href="<?= e(admin_url('settings.php')) ?>?tab=system" style="color:#c22a24;text-decoration:underline">站点设置 → 系统升级</a> 执行升级，否则新功能可能报错。
  </div>
<?php endif; ?>
<?php if ($f): ?>
  <div class="alert <?= $f['type'] === 'err' ? 'err' : 'ok' ?>"><?= e($f['msg']) ?></div>
<?php endif; ?>
<?php
}

function admin_end(): void
{
    ?>
</div>
<div style="max-width:1180px;margin:0 auto;padding:0 20px 28px;color:#9aa2ae;font-size:12px">
  <?= e((string) setting('name', '网盘短链助手')) ?> · 代码 v<?= e(HL_VERSION) ?>（构建 <?= e(HL_BUILD) ?>） · 数据库结构 v<?= (int) hl_db_version(db()) ?>/<?= hl_latest_version() ?>
</div>
</body>
</html>
<?php
}
