<?php
/**
 * 前台用户中心 · 公共布局（复刻 holdlinks 用户面板）
 */

function user_icon(string $name): string
{
    $icons = [
        'link'   => '<path d="M9.5 14.5 14.5 9.5"/><path d="M11 6.5 12.4 5a3.5 3.5 0 0 1 5 5L16 11.4"/><path d="M13 17.5 11.6 19a3.5 3.5 0 0 1-5-5L8 12.6"/>',
        'chart'  => '<path d="M4 20V10"/><path d="M10 20V4"/><path d="M16 20v-7"/><path d="M22 20H2"/>',
        'api'    => '<path d="M8 7 4 12l4 5"/><path d="M16 7l4 5-4 5"/><path d="M13 4l-2 16"/>',
        'user'   => '<circle cx="12" cy="8" r="3.6"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/>',
        'copy'   => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M15 5H6a2 2 0 0 0-2 2v9"/>',
        'edit'   => '<path d="M4 20h4l10-10-4-4L4 16v4z"/><path d="M14.5 5.5 18.5 9.5"/>',
        'trash'  => '<path d="M4 7h16"/><path d="M9 7V5h6v2"/><path d="M6 7l1 13h10l1-13"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="m20 20-4.5-4.5"/>',
    ];
    $p = $icons[$name] ?? '';
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

function user_head(string $title, string $active = ''): void
{
    $u      = current_user();
    $links  = $u ? user_link_count((int) $u['id']) : 0;
    $quota  = $u ? quota_label($u) : '0';
    $email  = $u ? (string) $u['email'] : '';
    $avatar = $email !== '' ? mb_strtoupper(mb_substr($email, 0, 1)) : 'U';
    $f      = flash();

    $nav = [
        'links'   => ['index.php', '短链', 'link'],
        'stats'   => ['stats.php', '访问统计', 'chart'],
        'api'     => ['api.php', '开放 API', 'api'],
        'profile' => ['profile.php', '个人资料', 'user'],
    ];
    ?>
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · 网盘短链智能跳转系统</title>
<meta name="robots" content="noindex,nofollow">
<link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
<style>
*,*::before,*::after{box-sizing:border-box}
:root{
  --green:#1aa06b; --green-soft:#eaf7f0; --blue:#2f7df6; --blue-soft:#eaf2ff;
  --bg:#f4f6f9; --card:#fff; --line:#eef0f4; --text:#1f2430; --muted:#8a919c;
  --danger:#e0322b;
}
body{margin:0;background:var(--bg);color:var(--text);font-size:13px;line-height:1.6;
  font-family:-apple-system,BlinkMacSystemFont,"微软雅黑","Segoe UI",Roboto,Arial,sans-serif;
  -webkit-font-smoothing:antialiased}
a{color:inherit;text-decoration:none}
.ico{width:16px;height:16px;display:block;flex:0 0 16px}

/* ---------- 顶栏 ---------- */
.topbar{height:56px;background:#fff;border-bottom:1px solid var(--line);display:flex;align-items:center;
  padding:0 18px;gap:14px;position:sticky;top:0;z-index:30}
.tb-left{display:flex;align-items:center;gap:10px;min-width:0}
.brand-mark{width:26px;height:26px;border-radius:7px;background:var(--blue);color:#fff;display:grid;
  place-items:center;font-size:11px;font-weight:800;letter-spacing:.3px;flex:0 0 26px}
.brand-name{font-size:15px;font-weight:700;letter-spacing:-.2px;white-space:nowrap}
.tb-divider{width:1px;height:16px;background:var(--line);margin:0 4px}
.tb-title{font-size:13px;color:#4b5361;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.tb-right{margin-left:auto;display:flex;align-items:center;gap:8px;font-size:12px;color:#5b6472}
.pill{background:#f3f6fa;border-radius:6px;padding:3px 9px;white-space:nowrap;color:#5b6472}
.pill b{color:var(--text);font-weight:600}
.tb-link{padding:3px 6px;color:#5b6472;border-radius:5px}
.tb-link:hover{background:#f3f6fa}
.user-chip{display:flex;align-items:center;gap:7px;padding:2px 8px 2px 2px;border-radius:20px}
.user-chip:hover{background:#f3f6fa}
.avatar{width:22px;height:22px;border-radius:50%;background:var(--green-soft);color:var(--green);
  display:grid;place-items:center;font-size:11px;font-weight:700}

/* ---------- 布局 ---------- */
.layout{display:flex;min-height:calc(100vh - 56px);align-items:flex-start}
.side{width:172px;flex:0 0 172px;background:#fff;border-right:1px solid var(--line);
  min-height:calc(100vh - 56px);padding:14px 10px;position:sticky;top:56px}
.side-item{display:flex;align-items:center;gap:9px;height:38px;padding:0 12px;border-radius:7px;
  color:#4b5361;font-size:13px;margin-bottom:4px}
.side-item:hover{background:#f6f8fb}
.side-item.on{background:var(--green-soft);color:var(--green);font-weight:600}
.main{flex:1 1 auto;min-width:0;padding:16px 20px 60px}

/* ---------- 卡片 ---------- */
.card{background:var(--card);border:1px solid var(--line);border-radius:8px;padding:16px 18px;margin-bottom:14px;
  box-shadow:0 1px 2px rgba(16,24,40,.03)}
.card h2{font-size:14px;margin:0 0 12px;font-weight:600}
.create-box textarea{width:100%;min-height:86px;border:1px solid #e5e9f2;border-radius:6px;padding:11px 12px;
  font-size:13px;font-family:inherit;color:var(--text);outline:none;resize:vertical;line-height:1.7;background:#fff}
.create-box textarea:focus{border-color:var(--green);box-shadow:0 0 0 3px rgba(26,160,107,.08)}
.create-box textarea::placeholder{color:#a8aeb8}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:5px;height:32px;padding:0 15px;
  border-radius:6px;border:1px solid var(--line);background:#f7f8fa;color:#4b5361;font-size:13px;
  font-family:inherit;cursor:pointer;transition:.15s;white-space:nowrap}
.btn:hover{background:#f0f2f5}
.btn.primary{background:var(--green);border-color:var(--green);color:#fff;font-weight:600}
.btn.primary:hover{background:#178f5f;border-color:#178f5f}
.btn.sm{height:26px;padding:0 9px;font-size:12px}
.btn.ghost{background:#fff}
.btn.danger{color:var(--danger);border-color:#f6d3d0;background:#fff}
.btn.danger:hover{background:#fff6f5}
.btn:disabled{opacity:.5;cursor:not-allowed}
.btn-row{display:flex;gap:8px;margin-top:12px;align-items:center;flex-wrap:wrap}
.hint{color:var(--muted);font-size:12px}
.hint.ok{color:var(--green)}
.hint.err{color:var(--danger)}

/* ---------- 搜索栏 ---------- */
.toolbar{display:flex;gap:10px;align-items:center;margin-bottom:12px;flex-wrap:wrap}
.search{position:relative;flex:0 1 360px;display:flex}
.search input{width:100%;height:32px;border:1px solid #e5e9f2;border-radius:6px 0 0 6px;padding:0 12px;
  font-size:13px;font-family:inherit;outline:none;color:var(--text)}
.search input:focus{border-color:var(--green)}
.search button{width:36px;height:32px;border:1px solid #e5e9f2;border-left:0;border-radius:0 6px 6px 0;
  background:#f7f8fa;color:#6b7280;cursor:pointer;display:grid;place-items:center}
.search button:hover{background:#eff1f5}
.toolbar .spacer{margin-left:auto}

/* ---------- 表格 ---------- */
.table-wrap{overflow-x:auto;-webkit-overflow-scrolling:touch;margin:0 -2px;padding:0 2px}
.table-wrap table{min-width:820px}
table{width:100%;border-collapse:collapse}
th,td{padding:10px 8px;text-align:left;border-bottom:1px solid #f2f4f7;vertical-align:top;font-size:13px}
th{color:var(--muted);font-weight:500;font-size:12px;background:#fafbfc;white-space:nowrap}
th:first-child,td:first-child{padding-left:10px}
tr:last-child td{border-bottom:0}
tbody tr:hover{background:#fbfcfe}
.cell-link{display:flex;flex-direction:column;align-items:flex-start;gap:3px;color:#39404d}
.short-url{color:#39404d;word-break:break-all;font-size:12.5px}
.copy-btn{border:0;background:transparent;color:#9aa2ae;cursor:pointer;padding:0;display:grid;place-items:center}
.copy-btn:hover{color:var(--green)}
.res-title{color:#1f2430;font-weight:500;display:block;max-width:260px;overflow:hidden;text-overflow:ellipsis;
  white-space:nowrap}
.res-desc{color:#9aa2ae;font-size:12px;display:block;max-width:220px;overflow:hidden;text-overflow:ellipsis;
  white-space:nowrap}
.target{display:flex;align-items:flex-start;gap:6px;max-width:320px}
.target-url{color:#39404d;font-size:12px;word-break:break-all;line-height:1.55}
.target form{display:flex;gap:6px;margin-top:6px}
.target input{height:26px;border:1px solid #e5e9f2;border-radius:5px;padding:0 8px;font-size:12px;
  font-family:inherit;width:100%;outline:none}
.tag{display:inline-block;padding:1px 8px;border-radius:4px;font-size:12px;white-space:nowrap}
.tag.quark{background:#eef3ff;color:#0d53ff}
.tag.baidu{background:var(--blue-soft);color:var(--blue)}
.tag.xunlei{background:var(--green-soft);color:var(--green)}
.state-on{color:var(--green);font-weight:500}
.state-off{color:#9aa2ae}
.row-actions{display:flex;gap:4px;align-items:center;justify-content:flex-end}
.icon-btn{border:0;background:transparent;color:#9aa2ae;cursor:pointer;padding:3px;border-radius:4px;display:grid;place-items:center}
.icon-btn:hover{background:#f2f4f7;color:var(--danger)}
.empty{padding:44px 0;text-align:center;color:var(--muted)}

/* ---------- 分区卡片（个人资料 / 开放 API / 统计） ---------- */
.pcard{background:#fff;border:1px solid var(--line);border-radius:8px;margin-bottom:14px;
  box-shadow:0 1px 2px rgba(16,24,40,.03);overflow:hidden}
.pcard-hd{padding:12px 18px;border-bottom:1px solid #f4f6f9;font-size:13px;font-weight:600;
  display:flex;align-items:center;gap:10px;min-height:44px}
.pcard-hd .spacer{margin-left:auto}
.pcard-bd{padding:16px 18px}
.pcard-bd.tight{padding:12px 18px}
.pgrid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.pfield{background:#fafbfc;border:1px solid #f2f4f7;border-radius:6px;padding:9px 12px}
.pfield .k{color:var(--muted);font-size:12px}
.pfield .v{color:var(--text);font-size:13px;margin-top:2px;word-break:break-all}
.prow{display:block;margin-bottom:14px}
.prow:last-child{margin-bottom:0}
.prow > label{display:block;margin-bottom:6px;color:var(--muted);font-size:12.5px}
.prow-line{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.prow input,.prow select{height:32px;border:1px solid #e5e9f2;border-radius:6px;padding:0 10px;font-size:13px;
  font-family:inherit;outline:none;width:240px;max-width:100%;background:#fff;color:var(--text)}
.prow input:focus,.prow select:focus{border-color:var(--green);box-shadow:0 0 0 3px rgba(26,160,107,.07)}
.prow input[readonly]{background:#fafbfc;color:#5b6472}
.btn.brown{background:#b07a2a;border-color:#b07a2a;color:#fff}
.btn.brown:hover{background:#9a6a24;border-color:#9a6a24}
.badge-on{display:inline-flex;align-items:center;gap:4px;background:var(--green-soft);color:var(--green);
  border-radius:4px;padding:1px 7px;font-size:12px}
.qr-box{width:72px;height:72px;border:1px solid #eef0f4;border-radius:6px;padding:4px;background:#fff;flex:0 0 72px}
.qr-box svg,.qr-box img{width:100%;height:100%;display:block}
.ref-row{display:flex;align-items:center;gap:14px}
.ref-text{font-size:12.5px;color:#5b6472;line-height:1.8}
.ref-text b{color:var(--text)}
.big-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:0}
.big-stat{padding:4px 0}
.big-stat .n{font-size:22px;font-weight:700;line-height:1.3}
.big-stat .l{color:var(--muted);font-size:12px;margin-top:2px}
.big-stat + .big-stat{border-left:1px solid #f2f4f7;padding-left:26px}
pre.code{background:#1e2a3a;color:#c9d6e4;border-radius:6px;padding:14px 16px;font-size:12px;line-height:1.7;
  overflow:auto;margin:0;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;white-space:pre}
.code-label{color:var(--muted);font-size:12px;margin:14px 0 6px}
.doc-table th{background:#fafbfc}
.mono{font-family:ui-monospace,SFMono-Regular,Consolas,monospace;font-size:12px}
.alert{padding:9px 12px;border-radius:6px;font-size:12.5px;margin-bottom:12px;border:1px solid}
.alert.ok{background:#f0fbf5;border-color:#c9ecd9;color:#0f7a4a}
.alert.err{background:#fff5f5;border-color:#f6d0cd;color:#c22a24}

/* ---------- 登录/注册 ---------- */
.auth-wrap{min-height:100vh;display:grid;place-items:center;padding:24px;background:var(--bg)}
.auth-card{width:100%;max-width:380px;background:#fff;border:1px solid var(--line);border-radius:14px;
  padding:30px 26px;box-shadow:0 10px 34px rgba(16,24,40,.06)}
.auth-card h1{font-size:18px;margin:0 0 4px;display:flex;align-items:center;gap:9px}
.auth-card p.sub{color:var(--muted);font-size:12.5px;margin:0 0 20px}
.field{margin-bottom:14px}
.field label{display:block;font-size:12.5px;font-weight:600;margin-bottom:6px}
.field input{width:100%;height:38px;border:1px solid #e5e9f2;border-radius:7px;padding:0 12px;
  font-size:13px;font-family:inherit;outline:none}
.field input:focus{border-color:var(--green);box-shadow:0 0 0 3px rgba(26,160,107,.08)}
.auth-card .btn.primary{width:100%;height:40px;font-size:14px;margin-top:4px}
.auth-foot{margin-top:16px;text-align:center;color:var(--muted);font-size:12.5px}
.auth-foot a{color:var(--green)}

@media (max-width:820px){
  .tb-title,.pill{display:none}
  .topbar{padding:0 12px;gap:8px;overflow:hidden}
  .tb-left{min-width:0;overflow:hidden}
  .tb-right{flex:0 0 auto}
  .tb-right .user-chip span:last-child{display:none}
  .tb-right .logout-link{display:none}
  .side{width:56px;flex:0 0 56px;padding:10px 6px}
  .side-item{justify-content:center;padding:0}
  .side-item span{display:none}
  .main{padding:12px}
  .target{max-width:none}
}
@media (max-width:560px){
  .tb-right .tb-link{display:none}
}
</style>
</head>
<body>
<header class="topbar">
  <div class="tb-left">
    <span class="brand-mark">HL</span>
    <span class="brand-name"><?= e((string) setting('name', '网盘短链助手')) ?></span>
    <span class="tb-divider"></span>
    <span class="tb-title">网盘短链智能跳转系统</span>
  </div>
  <div class="tb-right">
    <span class="pill">短链数量：<b><?= $links ?></b></span>
    <span class="pill">剩余额度：<b><?= $quota ?></b></span>
    <a class="tb-link" href="<?= e(site_url('home_url', '/')) ?>" target="_blank" rel="noopener">公告</a>
    <a class="tb-link" href="<?= e(site_url('complaint_url', '/complaint')) ?>" target="_blank" rel="noopener">客服</a>
    <a class="user-chip" href="profile.php" title="个人资料">
      <span class="avatar"><?= e($avatar) ?></span>
      <span><?= e($email) ?></span>
    </a>
    <a class="tb-link logout-link" href="logout.php" title="退出登录">»</a>
  </div>
</header>
<div class="layout">
  <aside class="side">
    <?php foreach ($nav as $key => $item): ?>
      <a class="side-item <?= $active === $key ? 'on' : '' ?>" href="<?= e($item[0]) ?>">
        <?= user_icon($item[2]) ?><span><?= e($item[1]) ?></span>
      </a>
    <?php endforeach; ?>
  </aside>
  <main class="main">
    <?php if ($f): ?>
      <div class="alert <?= $f['type'] === 'err' ? 'err' : 'ok' ?>"><?= e($f['msg']) ?></div>
    <?php endif; ?>
<?php
}

function user_end(): void
{
    ?>
  </main>
</div>
</body>
</html>
<?php
}
