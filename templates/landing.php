<?php
/**
 * 落地页模板（1:1 复刻原站三套网盘皮肤：夸克 / 百度 / 迅雷）
 * 可用变量：$res（资源记录）、$theme（网盘主题）
 */
$siteName  = (string) setting('name', '网盘短链助手');
$title     = (string) $res['title'];
$label     = (string) $theme['label'];
$appName   = (string) $theme['app'];
$accent    = (string) $theme['accent'];
$pageBg    = (string) $theme['bg'];
$skin      = (string) ($theme['key'] ?? 'quark');
$pageUrl   = short_link((string) $res['code']);
$qrPayload = trim((string) $res['share_url']) !== '' ? trim((string) $res['share_url']) : $pageUrl;
$desc      = $title . ' - ' . $label . '资源页面。页面提供资源名称核对、来源网盘识别与手机扫码访问入口；分享地址变化时，发布者可更新目标地址并继续沿用原短链。';
$logoUrl   = !empty($theme['logo']) ? site_origin() . asset($theme['logo']) : site_origin() . asset('holdlinks-favicon-192.png');
$shareName = mb_strlen($title) > 60 ? mb_substr($title, 0, 60) . '…' : $title;
$tipsAfter = (string) ($theme['tips_after'] ?? ' - 扫码访问资源');
$logoclass = (string) ($theme['logoclass'] ?? '');

$ld = [
    '@context' => 'https://schema.org',
    '@graph'   => [
        [
            '@type'         => 'WebSite',
            '@id'           => site_origin() . '/#website',
            'url'           => site_origin() . '/',
            'name'          => $siteName,
            'alternateName' => '网盘短链助手',
            'inLanguage'    => 'zh-CN',
        ],
        [
            '@type'         => 'WebPage',
            '@id'           => $pageUrl . '#webpage',
            'name'          => $title . ' - 网盘资源｜' . $siteName,
            'headline'      => $title,
            'description'   => $desc,
            'url'           => $pageUrl,
            'isPartOf'      => ['@id' => site_origin() . '/#website'],
            'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => $logoUrl],
            'inLanguage'    => 'zh-CN',
            'dateModified'  => date('c', strtotime((string) $res['updated_at']) ?: time()),
        ],
    ],
];
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
  <title><?= e($title) ?> - 网盘资源｜<?= e($siteName) ?></title>
  <meta name="application-name" content="<?= e($siteName) ?>">
  <meta name="description" content="<?= e($desc) ?>">
  <meta name="robots" content="index,follow">
  <link rel="canonical" href="<?= e($pageUrl) ?>">
  <link rel="icon" type="image/png" sizes="48x48" href="<?= e(asset('holdlinks-favicon-48.png')) ?>">
  <link rel="icon" type="image/png" sizes="192x192" href="<?= e(asset('holdlinks-favicon-192.png')) ?>">
  <link rel="apple-touch-icon" sizes="180x180" href="<?= e(asset('holdlinks-favicon-180.png')) ?>">
  <meta property="og:title" content="<?= e($title) ?> - 网盘资源｜<?= e($siteName) ?>">
  <meta property="og:description" content="<?= e($desc) ?>">
  <meta property="og:url" content="<?= e($pageUrl) ?>">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="zh_CN">
  <meta property="og:site_name" content="<?= e($siteName) ?>">
  <meta property="og:image" content="<?= e($logoUrl) ?>">
  <meta property="og:image:alt" content="<?= e($siteName) ?>">
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($title) ?> - 网盘资源｜<?= e($siteName) ?>">
  <meta name="twitter:description" content="<?= e($desc) ?>">
  <meta name="twitter:image" content="<?= e($logoUrl) ?>">
  <script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
  <link rel="stylesheet" href="<?= e(asset('shortlink-v3.css')) ?>?v=2">
</head>
<body class="<?= e($theme['class']) ?>" style="--accent: <?= e($accent) ?>; --page-bg: <?= e($pageBg) ?>">
  <div class="head" data-nosnippet>
    <div class="head-body">
      <div class="head-logo">
        <?php if (!empty($theme['logo'])): ?>
          <img class="logo-image <?= e($logoclass) ?>" src="<?= e(asset($theme['logo'])) ?>" alt="<?= e($label) ?>">
        <?php else: ?>
          <span class="logo-mark"><?= e(mb_substr($label, 0, 1)) ?></span>
          <span><?= e($label) ?></span>
        <?php endif; ?>
      </div>
      <div class="head-actions">
        <?php if ($skin === 'quark'): ?>
        <div class="download-platform">
          <div class="download-icon-cell download-trigger" tabindex="0" aria-label="下载<?= e($appName) ?>客户端">
            <svg class="download-svg" viewBox="0 0 1024 1024" aria-hidden="true" focusable="false">
              <path d="M768 64a96 96 0 0 1 96 96v704A96 96 0 0 1 768 960H256a96 96 0 0 1-96-96v-704A96 96 0 0 1 256 64h512z m0 64H256a32 32 0 0 0-32 32v704a32 32 0 0 0 32 32h512a32 32 0 0 0 32-32v-704A32 32 0 0 0 768 128z m-64 64v64H320V192h384z"></path>
              <path d="M482.752 774.4a36.224 36.224 0 0 0 58.496 0.256l0.64-1.024 109.056-148.544a37.568 37.568 0 0 0-22.976-59.264l-6.272-0.512H548.544V378.688H475.52v186.624H402.304c-28.032 0-44.8 30.336-32.64 54.336l3.392 5.44L482.752 774.4z"></path>
            </svg>
            <div class="download-popover" role="tooltip">
              <div class="download-popover-body">
                <div class="download-qr"><img src="<?= e(asset($theme['qrcode'])) ?>" alt="扫码下载<?= e($appName) ?>"></div>
                <div class="download-lottie" aria-hidden="true">
                  <svg viewBox="0 0 120 120" fill="none" aria-hidden="true">
                    <rect x="40" y="14" width="40" height="70" rx="8" fill="#fff" stroke="#b9d6f7" stroke-width="2"/>
                    <rect x="46" y="22" width="28" height="44" rx="3" fill="#e8f3fd"/>
                    <path d="M60 34v18m0 0l-7-7m7 7l7-7" stroke="<?= e($accent) ?>" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    <rect x="52" y="72" width="16" height="3" rx="1.5" fill="#c9dcf5"/>
                    <circle class="lottie-dot d1" cx="38" cy="100" r="3.5" fill="<?= e($accent) ?>"/>
                    <circle class="lottie-dot d2" cx="60" cy="100" r="3.5" fill="#5b9bff"/>
                    <circle class="lottie-dot d3" cx="82" cy="100" r="3.5" fill="#a9c9ff"/>
                  </svg>
                </div>
              </div>
              <div class="download-caption">扫码下载<?= e($appName) ?></div>
            </div>
          </div>
        </div>
        <?php else: ?>
        <div class="client-download-entry" tabindex="0">
          <span>客户端下载</span>
          <div class="client-download-popover" role="tooltip">
            <img src="<?= e(asset($theme['qrcode'])) ?>" width="120" height="120" alt="扫描安装客户端">
            <h5>扫描安装手机、iPad端</h5>
            <p>享受随时随地躺着看视频</p>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <main class="main-content">
    <article class="qrcode">
      <h1 class="qrcode-title">资源名称：<span><?= e($title) ?></span></h1>
      <?php if (trim((string) $res['description']) !== ''): ?>
      <div class="qrcode-description" title="资源说明"><?= nl2br(e($res['description'])) ?></div>
      <?php endif; ?>
      <section class="qrcode-resource-facts" aria-label="资源信息">
        <h2>资源信息</h2>
        <dl>
          <div><dt>资源名称</dt><dd><?= e($title) ?></dd></div>
          <div><dt>资源来源</dt><dd><?= e($label) ?></dd></div>
        </dl>
      </section>
      <div class="content">
        <div class="qrcode-tips" data-nosnippet>手机打开<span><?= e($appName) ?></span><?= e($tipsAfter) ?></div>
        <div class="qrcode-img" data-nosnippet>
          <div id="hl-qrcode" class="hl-qrcode" role="img" aria-label="资源二维码"></div>
          <noscript><span class="hl-qr-fallback">请使用<?= e($appName) ?>扫码访问</span></noscript>
        </div>
        <div class="qrcode-divider" data-nosnippet></div>
        <div class="qrcode-footer" data-nosnippet>
          <div>由于资源仅允许手机端访问<br>请使用<span class="app-name"><?= e($appName) ?></span>扫码打开</div>
        </div>
      </div>
    </article>
    <?php if (!empty($theme['logo'])): ?>
    <div class="demo" aria-hidden="true" data-nosnippet>
      <?php if ($skin === 'quark'): ?>
      <section class="quark-guide-phone" aria-label="<?= e($label) ?>扫码引导动画">
        <img class="quark-guide-screen" src="<?= e(asset('quark-scan-guide.webp')) ?>" alt="<?= e($appName) ?>扫码入口操作界面" width="780" height="1688" decoding="async">
        <div class="quark-guide-tap" aria-hidden="true">
          <span class="quark-guide-ripple"></span>
          <span class="quark-guide-finger">
            <img src="<?= e(asset('xunlei-guide/finger.svg')) ?>" alt="点击扫码入口的手势指引">
          </span>
        </div>
      </section>
      <?php elseif ($skin === 'baidu'): ?>
      <section class="baidu-guide-phone" aria-label="<?= e($label) ?>扫码引导动画">
        <img class="baidu-guide-screen" src="<?= e(asset('baidu-scan-guide.webp')) ?>" alt="<?= e($appName) ?>扫码入口操作界面" width="780" height="1688" decoding="async">
        <div class="baidu-guide-tap" aria-hidden="true">
          <span class="baidu-guide-ripple"></span>
          <span class="baidu-guide-finger">
            <img src="<?= e(asset('xunlei-guide/finger.svg')) ?>" alt="点击扫码入口的手势指引">
          </span>
        </div>
      </section>
      <?php else: ?>
      <section class="xunlei-guide-phone" aria-label="<?= e($label) ?>扫码引导动画">
        <img class="xunlei-guide-screen" src="<?= e(asset('xunlei-guide/home.webp')) ?>" alt="迅雷 APP 首页操作界面">
        <div class="xunlei-guide-scrim" aria-hidden="true"></div>
        <div class="xunlei-guide-tap" aria-hidden="true">
          <span class="xunlei-guide-ripple"></span>
          <span class="xunlei-guide-finger">
            <img src="<?= e(asset('xunlei-guide/finger.svg')) ?>" alt="点击扫码入口的手势指引">
          </span>
        </div>
        <div class="xunlei-guide-sheet" aria-hidden="true">
          <img class="xunlei-guide-sheet-image" src="<?= e(asset('xunlei-guide/sheet.webp')) ?>" alt="迅雷 APP 扫码功能面板">
          <span class="xunlei-guide-scan-press"></span>
        </div>
      </section>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </main>
  <footer class="site-footer" data-nosnippet>
    <?php if (trim((string) setting('icp', '')) !== ''): ?>
    <span><?= e(setting('icp')) ?></span>
    <?php endif; ?>
    <nav class="resource-nav" aria-label="站内导航">
      <a href="<?= e(site_url('home_url', '/')) ?>">首页</a>
      <a href="<?= e(site_url('search_url', '/search')) ?>">资源搜索</a>
    </nav>
    <a href="<?= e(site_url('terms_url', '/terms')) ?>" target="_blank" rel="noopener noreferrer">用户协议</a>
    <a href="<?= e(site_url('privacy_url', '/privacy')) ?>" target="_blank" rel="noopener noreferrer">隐私政策</a>
    <a href="<?= e(site_url('complaint_url', '/complaint')) ?>" target="_blank" rel="noopener noreferrer">侵权投诉</a>
  </footer>
  <script src="<?= e(asset('qrcode.js')) ?>"></script>
  <script>
  (function () {
    var payload = <?= json_encode($qrPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
    var box = document.getElementById('hl-qrcode');
    if (!box || typeof qrcode !== 'function') return;
    try {
      var qr = qrcode(0, 'M');
      qr.addData(payload);
      qr.make();
      box.innerHTML = qr.createSvgTag({ cellSize: 8, margin: 20, alt: <?= json_encode($shareName, JSON_UNESCAPED_UNICODE) ?> });
    } catch (err) {
      box.innerHTML = '<span class="hl-qr-fallback">二维码生成失败</span>';
    }
  })();
  </script>
</body>
</html>
