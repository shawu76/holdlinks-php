<?php
/**
 * 链接失效提示页（沿用网盘皮肤的头部与配色）
 * 可用变量：$res（资源记录）、$theme（网盘主题）
 */
$siteName  = (string) setting('name', '网盘短链助手');
$title     = (string) $res['title'];
$label     = (string) $theme['label'];
$accent    = (string) $theme['accent'];
$pageBg    = (string) $theme['bg'];
$checked   = (string) ($res['check_at'] ?? '');
$checkedAt = $checked !== '' ? date('Y-m-d H:i', (int) strtotime($checked)) : '';
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
  <title>资源已失效，暂时无法访问｜<?= e($siteName) ?></title>
  <meta name="robots" content="noindex">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
  <link rel="stylesheet" href="<?= e(asset('shortlink-v3.css')) ?>?v=2">
  <style>
    .hl-expired-mark{width:54px;height:54px;margin:0 auto;border-radius:50%;background:#fff1f0;color:#d93026;
      font-size:32px;font-weight:700;line-height:54px;text-align:center}
    .hl-btn{display:inline-flex;align-items:center;justify-content:center;height:40px;padding:0 20px;border-radius:10px;
      border:1px solid #dfe3ea;background:#fff;color:#39404d;font-size:14px;text-decoration:none}
    .hl-btn:hover{border-color:var(--accent);color:var(--accent)}
    .hl-btn.primary{background:var(--accent);border-color:var(--accent);color:#fff}
    .hl-btn.primary:hover{color:#fff;opacity:.9}
  </style>
</head>
<body class="<?= e($theme['class']) ?>" style="--accent: <?= e($accent) ?>; --page-bg: <?= e($pageBg) ?>">
  <div class="head" data-nosnippet>
    <div class="head-body">
      <div class="head-logo">
        <?php if (!empty($theme['logo'])): ?>
          <img class="logo-image <?= e((string) ($theme['logoclass'] ?? '')) ?>" src="<?= e(asset($theme['logo'])) ?>" alt="<?= e($label) ?>">
        <?php else: ?>
          <span class="logo-mark"><?= e(mb_substr($label, 0, 1)) ?></span>
          <span><?= e($label) ?></span>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <main class="main-content">
    <article class="qrcode" style="display:flex;flex-direction:column;justify-content:center">
      <div class="hl-expired-mark" aria-hidden="true">!</div>
      <h1 class="qrcode-title" style="padding-top:18px">资源已失效，暂时无法访问</h1>
      <p style="margin:0 28px 10px;color:#646a73;text-align:center;line-height:1.8;font-size:14px">
        「<?= e($title) ?>」的<?= e($label) ?>分享链接已失效，<br>分享可能已被取消、删除或过期。
      </p>
      <p style="margin:0 28px 26px;color:#9aa2ae;text-align:center;font-size:12.5px;line-height:1.7">
        请向分享者获取新的链接。<?php if ($checkedAt !== ''): ?><br>系统检测时间：<?= e($checkedAt) ?><?php endif; ?>
      </p>
      <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-bottom:6px">
        <a class="hl-btn primary" href="<?= e(site_url('home_url', '/')) ?>">返回首页</a>
        <a class="hl-btn" href="<?= e(site_url('search_url', '/search')) ?>">资源搜索</a>
      </div>
    </article>
  </main>
  <footer class="site-footer" data-nosnippet>
    <?php if (trim((string) setting('icp', '')) !== ''): ?><span><?= e(setting('icp')) ?></span><?php endif; ?>
    <nav class="resource-nav" aria-label="站内导航">
      <a href="<?= e(site_url('home_url', '/')) ?>">首页</a>
      <a href="<?= e(site_url('search_url', '/search')) ?>">资源搜索</a>
    </nav>
  </footer>
</body>
</html>
