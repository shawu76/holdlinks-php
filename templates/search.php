<?php
/**
 * 资源搜索页（复刻原站 search 布局）
 */
$siteName = (string) setting('name', '网盘短链助手');
$q        = trim((string) ($_GET['q'] ?? ''));
$themes   = config('theme', []);
$limit    = 50;

if ($q !== '') {
    $like = '%' . $q . '%';
    $rows = db_all(
        'SELECT * FROM hl_resources WHERE status = 1 AND (title LIKE ? OR description LIKE ?) ORDER BY id DESC LIMIT ' . $limit,
        [$like, $like]
    );
} else {
    $rows = db_all('SELECT * FROM hl_resources WHERE status = 1 ORDER BY id DESC LIMIT ' . $limit);
}

$count = count($rows);
$origin = site_origin() . base_path();
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $q !== '' ? e($q) . ' 的搜索结果' : '网盘资源搜索' ?>｜<?= e($siteName) ?></title>
  <meta name="description" content="搜索<?= e($siteName) ?>公开的百度网盘、夸克网盘与迅雷云盘资源。">
  <meta name="robots" content="index,follow">
  <link rel="canonical" href="<?= e($origin) ?>/search">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
  <link rel="icon" type="image/png" sizes="192x192" href="<?= e(asset('holdlinks-favicon-192.png')) ?>">
  <link rel="stylesheet" href="<?= e(asset('resource-search.css')) ?>?v=1">
</head>
<body>
  <header class="search-header">
    <div class="search-header-inner">
      <a class="search-brand" href="<?= e(base_path()) ?>/" aria-label="返回 <?= e($siteName) ?> 首页">
        <span class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9.5 14.5 14.5 9.5"/>
            <path d="M11 6.5 12.4 5a3.5 3.5 0 0 1 5 5L16 11.4"/>
            <path d="M13 17.5 11.6 19a3.5 3.5 0 0 1-5-5L8 12.6"/>
          </svg>
        </span>
        <span class="brand-name"><?= e($siteName) ?></span>
      </a>
      <?php $loggedIn = function_exists('current_user_via_session') && current_user_via_session() !== null; ?>
      <nav style="margin-left:auto;display:flex;align-items:center;gap:10px">
        <?php if ($loggedIn): ?>
          <a href="<?= e(base_path()) ?>/user/" style="padding:7px 14px;border-radius:7px;background:#1672ef;color:#fff;font-size:14px;font-weight:700">进入后台</a>
        <?php else: ?>
          <a href="<?= e(base_path()) ?>/user/login.php" style="padding:7px 14px;border-radius:7px;background:#1672ef;color:#fff;font-size:14px;font-weight:700">登录 / 注册</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <main class="search-main">
    <section class="search-hero" aria-labelledby="search-title">
      <h1 id="search-title">搜索网盘资源</h1>
      <p>输入资源名称，查找公开的百度网盘、夸克网盘和迅雷云盘资源。</p>
      <form class="resource-search-form" action="<?= e(base_path()) ?>/search" method="get" role="search">
        <label class="sr-only" for="resource-query">资源名称</label>
        <input id="resource-query" name="q" type="search" value="<?= e($q) ?>" maxlength="80" placeholder="输入资源名称" autocomplete="off">
        <button type="submit">搜索</button>
      </form>
    </section>

    <section class="resource-results" aria-labelledby="results-title">
      <?php if ($q !== ''): ?>
      <div class="results-heading">
        <div>
          <h2 id="results-title">“<?= e($q) ?>”的搜索结果</h2>
          <p>找到 <?= $count ?> 条匹配资源，最多显示 <?= $limit ?> 条。</p>
        </div>
        <a class="latest-link" href="<?= e(base_path()) ?>/search">返回</a>
      </div>
      <?php endif; ?>

      <div class="resource-grid">
        <?php if (!$rows): ?>
          <p class="empty-state">
            <?= $q !== '' ? '没有找到与“' . e($q) . '”匹配的资源。' : '还没有公开资源。' ?>
          </p>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $theme = $themes[$r['netdisk']] ?? $themes['quark'];
              $desc  = trim((string) $r['description']);
              $dead  = link_is_dead($r);
            ?>
            <article class="resource-card"<?= $dead ? ' style="opacity:.72"' : '' ?>>
              <a class="resource-card-link" href="<?= e(short_link((string) $r['code'])) ?>"
                 aria-label="<?= $dead ? '资源已失效' : '打开资源' ?>：<?= e($r['title']) ?>">
                <div class="resource-card-meta">
                  <span class="provider-badge provider-<?= e($r['netdisk']) ?>"><?= e($theme['label']) ?></span>
                  <?php if ($dead): ?><span class="provider-badge" style="margin-left:6px;color:#d93026;background:#fff1f0">已失效</span><?php endif; ?>
                </div>
                <h2><?= e($r['title']) ?></h2>
                <?php if ($desc !== ''): ?>
                  <p title="<?= e($desc) ?>"><?= e($desc) ?></p>
                <?php endif; ?>
              </a>
            </article>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>
  </main>

  <footer class="search-footer">
    <div>
      <?php if (trim((string) setting('icp', '')) !== ''): ?>
        <a href="https://beian.miit.gov.cn/" target="_blank" rel="noreferrer"><?= e(setting('icp')) ?></a>
      <?php endif; ?>
      <nav>
        <a href="<?= e(base_path()) ?>/">首页</a>
        <a href="<?= e(site_url('terms_url', '/terms')) ?>">用户协议</a>
        <a href="<?= e(site_url('privacy_url', '/privacy')) ?>">隐私政策</a>
        <a href="<?= e(site_url('complaint_url', '/complaint')) ?>">侵权投诉</a>
      </nav>
    </div>
  </footer>
</body>
</html>
