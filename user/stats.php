<?php
require __DIR__ . '/_auth.php';
$user = require_user();
$uid  = (int) $user['id'];

$today      = date('Y-m-d');
$yesterday  = date('Y-m-d', strtotime('-1 day'));
$totalLinks = user_link_count($uid);
$totalViews = (int) db_value('SELECT COALESCE(SUM(views),0) FROM hl_resources WHERE user_id = ?', [$uid], 0);

$todayViews = (int) db_value(
    'SELECT COUNT(*) FROM hl_visits v JOIN hl_resources r ON r.id = v.resource_id WHERE r.user_id = ? AND SUBSTR(v.created_at,1,10) = ?',
    [$uid, $today],
    0
);
$yestViews = (int) db_value(
    'SELECT COUNT(*) FROM hl_visits v JOIN hl_resources r ON r.id = v.resource_id WHERE r.user_id = ? AND SUBSTR(v.created_at,1,10) = ?',
    [$uid, $yesterday],
    0
);

/* 每日明细（近 14 天） */
$daily = db_all(
    'SELECT SUBSTR(v.created_at,1,10) AS d,
            COUNT(*) AS pv,
            COUNT(DISTINCT v.ip) AS uv,
            SUM(CASE WHEN v.ua LIKE "%Mobile%" OR v.ua LIKE "%Android%" OR v.ua LIKE "%iPhone%" THEN 1 ELSE 0 END) AS mobile
       FROM hl_visits v JOIN hl_resources r ON r.id = v.resource_id
      WHERE r.user_id = ? AND v.created_at >= ?
      GROUP BY SUBSTR(v.created_at,1,10)
      ORDER BY d DESC',
    [$uid, date('Y-m-d 00:00:00', strtotime('-13 day'))]
);

$createdByDay = [];
foreach (db_all(
    'SELECT SUBSTR(created_at,1,10) AS d, COUNT(*) AS c FROM hl_resources WHERE user_id = ? AND created_at >= ? GROUP BY SUBSTR(created_at,1,10)',
    [$uid, date('Y-m-d 00:00:00', strtotime('-13 day'))]
) as $row) {
    $createdByDay[$row['d']] = (int) $row['c'];
}

/* 最近访问 */
$recent = db_all(
    'SELECT v.created_at, v.ip, v.ua, v.referer, r.code, r.title, r.netdisk
       FROM hl_visits v JOIN hl_resources r ON r.id = v.resource_id
      WHERE r.user_id = ?
      ORDER BY v.id DESC LIMIT 20',
    [$uid]
);

$themes = config('theme', []);

user_head('访问统计', 'stats');
?>
<div class="pcard">
  <div class="pcard-hd">
    访问概览
    <span class="spacer"></span>
    <a class="hint" href="index.php">查看全部短链 →</a>
  </div>
  <div class="pcard-bd">
    <div class="big-stats">
      <div class="big-stat">
        <div class="n"><?= $todayViews ?></div>
        <div class="l">今日访问</div>
      </div>
      <div class="big-stat">
        <div class="n"><?= $yestViews ?></div>
        <div class="l">昨日访问</div>
      </div>
      <div class="big-stat">
        <div class="n"><?= e(quota_label($user)) ?></div>
        <div class="l">剩余额度</div>
      </div>
    </div>
    <p class="hint" style="margin:14px 0 0">
      累计访问 <b><?= $totalViews ?></b> 次 · 共 <b><?= $totalLinks ?></b> 条短链
    </p>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">
    数据明细
    <span class="spacer"></span>
    <span class="hint">近 14 天</span>
  </div>
  <div class="pcard-bd" style="padding:0">
    <?php if (!$daily): ?>
      <div class="empty">暂无访问数据</div>
    <?php else: ?>
    <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th style="width:130px">日期</th>
          <th style="width:110px">访问量</th>
          <th style="width:130px">创建短链数</th>
          <th style="width:160px">访问设备</th>
          <th style="width:110px">独立 IP</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($daily as $d): ?>
        <?php
          $mobile  = (int) $d['mobile'];
          $desktop = max(0, (int) $d['pv'] - $mobile);
        ?>
        <tr>
          <td><?= e($d['d']) ?></td>
          <td><?= (int) $d['pv'] ?></td>
          <td><?= (int) ($createdByDay[$d['d']] ?? 0) ?></td>
          <td class="hint">手机 <?= $mobile ?> · 电脑 <?= $desktop ?></td>
          <td><?= (int) $d['uv'] ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<div class="pcard">
  <div class="pcard-hd">最近访问明细</div>
  <div class="pcard-bd" style="padding:0">
    <?php if (!$recent): ?>
      <div class="empty">还没有访问记录</div>
    <?php else: ?>
    <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th style="width:150px">时间</th>
          <th style="width:130px">IP</th>
          <th>访问的短链</th>
          <th style="width:150px">来源</th>
          <th style="width:80px">设备</th>
          <th style="width:80px">地区</th>
          <th style="width:60px">操作</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recent as $v): ?>
        <?php $t = $themes[$v['netdisk']] ?? $themes['quark']; ?>
        <tr>
          <td class="hint"><?= e($v['created_at']) ?></td>
          <td class="mono"><?= e($v['ip'] !== '' ? $v['ip'] : '—') ?></td>
          <td>
            <a href="<?= e(short_link((string) $v['code'])) ?>" target="_blank" rel="noopener"
               class="short-url">/<?= e($v['code']) ?></a>
            <span class="tag <?= e($v['netdisk']) ?>" style="margin-left:6px"><?= e($t['label']) ?></span>
          </td>
          <td class="hint"><?= e(referer_host((string) $v['referer'])) ?></td>
          <td class="hint"><?= e(device_label((string) $v['ua'])) ?></td>
          <td class="hint">未知</td>
          <td><a href="<?= e(short_link((string) $v['code'])) ?>" target="_blank" rel="noopener">打开</a></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php user_end(); ?>
