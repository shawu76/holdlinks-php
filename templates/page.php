<?php
/**
 * 协议 / 隐私 / 投诉 等静态说明页
 * 内容为通用示例文本，正式运营前请替换为你自己的条款。
 */
$siteName = (string) setting('name', '网盘短链助手');

$pages = [
    'terms' => [
        'title' => '用户协议',
        'body'  => [
            '本页面仅为示例条款，正式运营前请替换为你自己的用户协议内容。',
            '本站提供网盘资源分享地址的短链跳转与页面展示服务，不存储、不传播任何资源文件本身。资源内容均由第三方网盘提供，本站不对资源的合法性、完整性与可用性作出保证。',
            '访问者应在遵守当地法律法规的前提下使用本站服务，不得利用本站从事任何违法活动。如发现资源涉嫌侵权或违法，可通过「侵权投诉」页面反馈，我们将在核实后及时处理。',
        ],
    ],
    'privacy' => [
        'title' => '隐私政策',
        'body'  => [
            '本页面仅为示例条款，正式运营前请替换为你自己的隐私政策内容。',
            '为统计页面访问量，本站会记录访问时间、访问的资源短码、来源页面以及脱敏后的 IP 地址与浏览器标识。上述信息仅用于站点运营分析，不用于识别个人身份，也不会出售或提供给第三方。',
            '本站不使用 Cookie 追踪你的浏览行为（后台登录除外）。如你希望删除访问记录，可通过投诉渠道联系我们。',
        ],
    ],
    'complaint' => [
        'title' => '侵权投诉',
        'body'  => [
            '如你认为本站展示的某个短链指向的内容侵犯了你的合法权益，请通过下方邮箱提交投诉。',
            '投诉时请提供：权利证明（著作权登记、商标注册证等）、涉嫌侵权短链地址、联系方式，以及你希望我们采取的措施。',
            '我们在收到有效通知后会尽快核实，并对确认违规的短链作停用或删除处理。',
            '联系邮箱：请在此处填写你的投诉邮箱',
        ],
    ],
];

$key  = isset($pageKey) && isset($pages[$pageKey]) ? $pageKey : 'terms';
$page = $pages[$key];
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($page['title']) ?>｜<?= e($siteName) ?></title>
  <meta name="robots" content="noindex,follow">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
  <link rel="stylesheet" href="<?= e(asset('shortlink-v3.css')) ?>?v=1">
  <style>
    .doc-card{width:720px;max-width:100%;background:#fff;border-radius:20px;padding:30px 32px;
      box-shadow:0 8px 50px 0 rgba(0,65,217,.08);margin:10px 0 30px}
    .doc-card h1{font-size:20px;margin:0 0 18px;color:#242830}
    .doc-card p{color:#4d5561;font-size:14px;line-height:1.9;margin:0 0 14px}
    .doc-card a{color:var(--accent)}
  </style>
</head>
<body class="quark-page" style="--accent: #0d53ff; --page-bg: rgb(242, 246, 254)">
  <div class="head" data-nosnippet>
    <div class="head-body">
      <div class="head-logo"><a href="<?= e(base_path()) ?>/" style="display:flex"><img class="logo-image quark-logo-image" src="<?= e(asset('quark-logo.png')) ?>" alt="<?= e($siteName) ?>"></a></div>
    </div>
  </div>
  <main class="main-content" style="align-items:flex-start;padding-top:20px">
    <article class="doc-card">
      <h1><?= e($page['title']) ?></h1>
      <?php foreach ($page['body'] as $p): ?>
        <p><?= e($p) ?></p>
      <?php endforeach; ?>
    </article>
  </main>
  <footer class="site-footer" data-nosnippet>
    <?php if (trim((string) setting('icp', '')) !== ''): ?><span><?= e(setting('icp')) ?></span><?php endif; ?>
    <nav class="resource-nav" aria-label="站内导航">
      <a href="<?= e(site_url('home_url', '/')) ?>">首页</a>
      <a href="<?= e(site_url('search_url', '/search')) ?>">资源搜索</a>
    </nav>
    <a href="<?= e(site_url('terms_url', '/terms')) ?>">用户协议</a>
    <a href="<?= e(site_url('privacy_url', '/privacy')) ?>">隐私政策</a>
    <a href="<?= e(site_url('complaint_url', '/complaint')) ?>">侵权投诉</a>
  </footer>
</body>
</html>
