<?php
/**
 * 站点首页（复刻 holdlinks.com 首页结构）
 */
$siteName = (string) setting('name', '网盘短链助手');
$total    = (int) db_value('SELECT COUNT(*) FROM hl_resources WHERE status = 1', [], 0);
$views    = (int) db_value('SELECT COALESCE(SUM(views), 0) FROM hl_resources', [], 0);
$searchUrl = base_path() . '/search';
$loginUrl  = base_path() . '/user/login.php';
$regUrl    = base_path() . '/user/login.php?tab=register';
$panelUrl  = base_path() . '/user/';
$origin    = site_origin() . base_path();

$ld = [
    '@context'      => 'https://schema.org',
    '@type'         => 'WebSite',
    '@id'           => $origin . '/#website',
    'name'          => $siteName,
    'url'           => $origin . '/',
    'inLanguage'    => 'zh-CN',
    'description'   => $siteName . '支持百度网盘、夸克网盘与迅雷云盘分享链接，提供失效资源识别、短链创建、电脑端扫码引导、目标地址替换和访问统计。资源地址变化时可继续沿用原短链，减少推广入口失效造成的流量损失。',
];
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($siteName) ?>｜网盘短链智能跳转系统</title>
  <meta name="description" content="<?= e($siteName) ?>支持百度网盘、夸克网盘与迅雷云盘分享链接，提供失效资源识别、短链创建、电脑端扫码引导、目标地址替换和访问统计。资源地址变化时可继续沿用原短链，减少推广入口失效造成的流量损失。">
  <meta name="robots" content="index,follow">
  <link rel="canonical" href="<?= e($origin) ?>/">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
  <link rel="icon" type="image/png" sizes="192x192" href="<?= e(asset('holdlinks-favicon-192.png')) ?>">
  <meta property="og:title" content="<?= e($siteName) ?>｜网盘短链智能跳转系统">
  <meta property="og:description" content="<?= e($siteName) ?>支持百度网盘、夸克网盘与迅雷云盘分享链接，提供失效资源识别、短链创建、扫码引导与访问统计。">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="zh_CN">
  <meta property="og:site_name" content="<?= e($siteName) ?>">
  <meta property="og:url" content="<?= e($origin) ?>/">
  <script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  <link rel="stylesheet" href="<?= e(asset('home.css')) ?>?v=1">
</head>
<body>
<div class="shell">
  <header class="topbar">
    <div class="bar-inner">
      <a class="brand" href="<?= e(base_path()) ?>/" aria-label="<?= e($siteName) ?> 首页">
        <span class="brand-mark" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M9.5 14.5 14.5 9.5"/>
            <path d="M11 6.5 12.4 5a3.5 3.5 0 0 1 5 5L16 11.4"/>
            <path d="M13 17.5 11.6 19a3.5 3.5 0 0 1-5-5L8 12.6"/>
          </svg>
        </span>
        <span class="brand-name"><?= e($siteName) ?></span>
      </a>
      <?php $loggedIn = current_user_via_session() !== null; ?>
      <nav class="top-actions" aria-label="主要导航">
        <a class="search-entry" href="<?= e($searchUrl) ?>">资源搜索</a>
        <?php if ($loggedIn): ?>
          <a class="admin-entry" href="<?= e($panelUrl) ?>">进入后台</a>
        <?php else: ?>
          <a class="admin-entry" href="<?= e($loginUrl) ?>">登录 / 注册</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>
  <main>
    <section class="home-landing" aria-label="<?= e($siteName) ?> 首页介绍">
      <div class="hero">
        <h1 class="sr-only"><?= e($siteName) ?> 网盘短链智能跳转系统</h1>
        <div class="home-card-carousel" aria-label="百度、夸克和迅雷网盘短链卡片轮播">
          <article class="home-card-slide home-card-baidu home-shortlink-card" aria-hidden="true">
            <h2>资源名称：<span><?= e($siteName) ?></span></h2>
            <p class="home-shortlink-tip">手机打开<span>百度网盘APP</span> - 点击搜索框相机 - 扫码</p>
            <div class="home-shortlink-qr" data-home-qr></div>
            <div class="home-shortlink-divider"></div>
            <p class="home-shortlink-footer">由于资源仅允许手机端访问<br>请使用<em>百度网盘APP</em>扫码打开</p>
          </article>
          <article class="home-card-slide home-card-quark home-shortlink-card" aria-hidden="true">
            <h2>资源名称：<span><?= e($siteName) ?></span></h2>
            <p class="home-shortlink-tip">手机打开<span>夸克APP</span> - 点击搜索框相机 - 扫码</p>
            <div class="home-shortlink-qr" data-home-qr></div>
            <div class="home-shortlink-divider"></div>
            <p class="home-shortlink-footer">由于资源仅允许手机端访问<br>请使用<em>夸克APP</em>扫码打开</p>
          </article>
          <article class="home-card-slide home-card-xunlei home-shortlink-card" aria-hidden="true">
            <h2>资源名称：<span><?= e($siteName) ?></span></h2>
            <p class="home-shortlink-tip">手机打开<span>迅雷APP</span> - 扫码访问资源</p>
            <div class="home-shortlink-qr" data-home-qr></div>
            <div class="home-shortlink-divider"></div>
            <p class="home-shortlink-footer">由于资源仅允许手机端访问<br>请使用<em>迅雷APP</em>扫码打开</p>
          </article>
        </div>
        <div class="home-demo" aria-label="百度、夸克和迅雷网盘扫码引导动画轮播">
          <div class="home-guide-slide home-guide-baidu">
            <section class="baidu-guide-phone" aria-label="百度网盘扫码引导动画">
              <img class="baidu-guide-screen" src="<?= e(asset('baidu-scan-guide.webp')) ?>" alt="百度网盘 APP 扫码入口操作界面" width="780" height="1688" decoding="async">
              <div class="baidu-guide-tap" aria-hidden="true">
                <span class="baidu-guide-ripple"></span>
                <span class="baidu-guide-finger"><img src="<?= e(asset('xunlei-guide/finger.svg')) ?>" alt="点击扫码入口的手势指引"></span>
              </div>
            </section>
          </div>
          <div class="home-guide-slide home-guide-quark">
            <section class="quark-guide-phone" aria-label="夸克网盘扫码引导动画">
              <img class="quark-guide-screen" src="<?= e(asset('quark-scan-guide.webp')) ?>" alt="夸克 APP 扫码入口操作界面" width="780" height="1688" decoding="async">
              <div class="quark-guide-tap" aria-hidden="true">
                <span class="quark-guide-ripple"></span>
                <span class="quark-guide-finger"><img src="<?= e(asset('xunlei-guide/finger.svg')) ?>" alt="点击扫码入口的手势指引"></span>
              </div>
            </section>
          </div>
          <div class="home-guide-slide home-guide-xunlei">
            <section class="xunlei-guide-phone" aria-label="迅雷云盘扫码引导动画">
              <img class="xunlei-guide-screen" src="<?= e(asset('xunlei-guide/home.webp')) ?>" alt="迅雷 APP 首页操作界面">
              <div class="xunlei-guide-scrim" aria-hidden="true"></div>
              <div class="xunlei-guide-tap" aria-hidden="true">
                <span class="xunlei-guide-ripple"></span>
                <span class="xunlei-guide-finger"><img src="<?= e(asset('xunlei-guide/finger.svg')) ?>" alt="点击扫码入口的手势指引"></span>
              </div>
              <div class="xunlei-guide-sheet" aria-hidden="true">
                <img class="xunlei-guide-sheet-image" src="<?= e(asset('xunlei-guide/sheet.webp')) ?>" alt="迅雷 APP 扫码功能面板">
                <span class="xunlei-guide-scan-press"></span>
              </div>
            </section>
          </div>
        </div>
      </div>
    </section>

    <section class="feature-section features-section" id="features">
      <div class="features">
        <article class="feature feature-status"><span class="feature-icon" aria-hidden="true">!</span><h2>识别失效资源</h2><p>创建前筛出打不开的资源，避免推广流量白白浪费。</p></article>
        <article class="feature feature-mobile"><span class="feature-icon" aria-hidden="true">&#8599;</span><h2>引导电脑端用户扫码转存</h2><p>电脑端完成转存无法获得佣金；引导用户扫码到手机端转存，减少佣金流失，提升推广收益。</p></article>
        <article class="feature feature-promotion"><span class="feature-icon" aria-hidden="true">+</span><h2>曝光资源</h2><p>平台公开内容可被搜索引擎抓取和收录，增加资源曝光，持续扩大推广触达。</p></article>
        <article class="feature feature-refresh"><span class="feature-icon" aria-hidden="true">&#8635;</span><h2>链接永不失效</h2><p>网盘地址随时可能失效，只需替换短链目标地址即可恢复访问，让已发布的推广继续生效。</p></article>
        <article class="feature feature-analytics"><span class="feature-icon" aria-hidden="true">&#9638;</span><h2>访问统计</h2><p>看清用户与设备转化，及时调整每次推广投入。</p></article>
      </div>
    </section>

    <section class="product-section" id="supported-providers">
      <div class="feature-section">
        <div class="section-heading">
          <p class="section-kicker">支持的网盘类型</p>
          <h2>一个入口，管理多种网盘分享链接</h2>
          <p>创建短链后，可根据访客设备展示扫码指引；资源地址变更时，在后台替换目标地址即可继续使用已发布的推广入口。</p>
        </div>
        <div class="provider-grid">
          <article class="provider-card"><strong>百度网盘</strong><p>为访问者提供手机端扫码打开与资源访问指引。</p></article>
          <article class="provider-card"><strong>夸克网盘</strong><p>统一管理分享入口，帮助移动端访客继续访问资源。</p></article>
          <article class="provider-card"><strong>迅雷云盘</strong><p>为迅雷云盘资源创建可持续使用的短链推广入口。</p></article>
        </div>
      </div>
    </section>

    <section class="guide-section" id="guides">
      <div class="feature-section">
        <div class="section-heading">
          <p class="section-kicker">使用指南</p>
          <h2>按网盘类型查看创建短链的方法</h2>
          <p>阅读对应指南，了解如何粘贴分享链接、创建短链并引导访客在手机端访问。</p>
        </div>
        <nav class="guide-grid" aria-label="网盘短链使用指南">
          <a class="guide-card" href="<?= e($loggedIn ? $panelUrl : $loginUrl) ?>"><h3>百度网盘短链指南</h3><p>创建百度网盘短链，并设置手机扫码访问指引。</p><span>查看指南 →</span></a>
          <a class="guide-card" href="<?= e($loggedIn ? $panelUrl : $loginUrl) ?>"><h3>夸克网盘短链指南</h3><p>创建夸克网盘短链，并设置手机扫码访问指引。</p><span>查看指南 →</span></a>
          <a class="guide-card" href="<?= e($loggedIn ? $panelUrl : $loginUrl) ?>"><h3>迅雷云盘短链指南</h3><p>创建迅雷云盘短链，并设置手机扫码访问指引。</p><span>查看指南 →</span></a>
        </nav>
      </div>
    </section>
  </main>

  <footer>
    <div class="footer-inner">
      <?php if (trim((string) setting('icp', '')) !== ''): ?>
        <a href="https://beian.miit.gov.cn/" target="_blank" rel="noreferrer"><?= e(setting('icp')) ?></a>
      <?php endif; ?>
      <nav class="footer-links">
        <a href="<?= e(site_url('terms_url', '/terms')) ?>">用户协议</a>
        <a href="<?= e(site_url('privacy_url', '/privacy')) ?>">隐私政策</a>
        <a href="<?= e(site_url('complaint_url', '/complaint')) ?>">侵权投诉</a>
      </nav>
    </div>
  </footer>
</div>
<script src="<?= e(asset('qrcode.js')) ?>"></script>
<script>
(function () {
  if (typeof qrcode !== 'function') { return; }
  var svg = '';
  try {
    var qr = qrcode(0, 'M');
    qr.addData(<?= json_encode($origin . '/', JSON_UNESCAPED_SLASHES) ?>);
    qr.make();
    svg = qr.createSvgTag({ cellSize: 4, margin: 8 });
  } catch (e) { return; }
  document.querySelectorAll('[data-home-qr]').forEach(function (box) { box.innerHTML = svg; });
})();
</script>
</body>
</html>
