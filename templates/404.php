<?php
$siteName = (string) setting('name', '网盘短链助手');
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>资源不存在或已失效｜<?= e($siteName) ?></title>
  <meta name="robots" content="noindex">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
  <link rel="stylesheet" href="<?= e(asset('shortlink-v3.css')) ?>?v=1">
</head>
<body class="quark-page" style="--accent: #0d53ff; --page-bg: rgb(242, 246, 254)">
  <main class="main-content">
    <article class="qrcode" style="display:flex;flex-direction:column;justify-content:center;">
      <h1 class="qrcode-title">资源不存在或已失效</h1>
      <p style="margin:0 28px 24px;color:#646a73;text-align:center;line-height:1.8;">
        该短链可能已被删除、停用，或链接输入有误。<br>请向分享者重新获取最新地址。
      </p>
      <p style="text-align:center;margin-bottom:28px;">
        <a href="<?= e(site_url('home_url', '/')) ?>" style="color:var(--accent);text-decoration:none;">返回首页</a>
      </p>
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
