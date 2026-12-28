<?php
/**
 * 系统升级（后台独立页面）
 *
 * 取代原先在 install.php 里的升级入口：
 *   - 安装锁存在后 install.php 直接 403，升级只能在这里做
 *   - 支持补写安装锁、执行数据库迁移、查看更新日志
 */
require __DIR__ . '/_auth.php';
require_once dirname(__DIR__) . '/lib/github_update.php';

$notice     = '';
$noticeType = 'ok';

/* 升级期间允许未登录访问本页，否则会被守卫拦截成死循环 */
$isLogged  = current_admin() !== null;
$dbVer     = hl_db_version(db());
$latest    = hl_latest_version();
$codeVer   = hl_code_version(db());
$needDb    = $dbVer < $latest;
$needCode  = (HL_VERSION !== '' && $codeVer !== HL_VERSION);
$needUpgrade = $needDb || $needCode;

/* ---------- GitHub 在线更新 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gh_action'])) {
    $ghAction = (string) $_POST['gh_action'];
    $ghConf   = ghu_conf();
    $ghMsg    = '';
    $ghType   = 'ok';

    if (!$isLogged) {
        $ghMsg  = '请先登录后台再操作 GitHub 更新。';
        $ghType = 'err';
    } elseif (!csrf_verify()) {
        $ghMsg  = '页面已过期，请重新提交。';
        $ghType = 'err';
    } elseif ($ghAction === 'save') {
        $repo   = trim((string) ($_POST['github_repo'] ?? ''));
        $branch = trim((string) ($_POST['github_branch'] ?? ''));
        $subdir = trim((string) ($_POST['github_subdir'] ?? ''), "/ \t\n\r");
        $mirror = rtrim(trim((string) ($_POST['github_mirror'] ?? '')), '/');
        if ($branch === '') {
            $branch = 'main';
        }

        if ($repo !== '' && !ghu_repo_ok($repo)) {
            $ghMsg  = '仓库格式应为 owner/repo，例如 myname/holdlinks-php';
            $ghType = 'err';
        } elseif (!preg_match('#^[A-Za-z0-9._/\-]+$#', $branch)) {
            $ghMsg  = '分支名只能用字母、数字、点、下划线、横线、斜杠';
            $ghType = 'err';
        } elseif ($subdir !== '' && !preg_match('#^[A-Za-z0-9._/\-]+$#', $subdir)) {
            $ghMsg  = '仓库内子目录只能用字母、数字、点、下划线、横线、斜杠';
            $ghType = 'err';
        } elseif ($mirror !== '' && !preg_match('#^https?://#i', $mirror)) {
            $ghMsg  = '下载加速前缀要以 http:// 或 https:// 开头';
            $ghType = 'err';
        } else {
            set_setting('github_repo', $repo);
            set_setting('github_branch', $branch);
            set_setting('github_subdir', $subdir);
            set_setting('github_mirror', $mirror);
            if (!empty($_POST['github_clear_token'])) {
                set_setting('github_token', '');
            } else {
                $tok = trim((string) ($_POST['github_token'] ?? ''));
                if ($tok !== '') {
                    set_setting('github_token', $tok);
                }
            }
            $ghMsg = $repo === '' ? '已保存，已清空仓库地址。' : 'GitHub 更新设置已保存，可以点「检查更新」。';
        }
    } elseif ($ghAction === 'check') {
        if (!ghu_enabled()) {
            $ghMsg  = '请先填写 GitHub 仓库（owner/repo）并保存。';
            $ghType = 'err';
        } else {
            $latestGh = ghu_latest_commit($ghConf);
            if (!$latestGh['ok']) {
                $ghMsg  = $latestGh['msg'];
                $ghType = 'err';
            } else {
                set_setting('github_latest_sha', $latestGh['sha']);
                set_setting('github_latest_short', $latestGh['short']);
                set_setting('github_latest_msg', $latestGh['message']);
                set_setting('github_latest_date', $latestGh['date']);
                set_setting('github_latest_time', date('Y-m-d H:i:s'));
                $applied = (string) setting('github_commit', '');
                $tail    = $latestGh['message'] !== '' ? ' · ' . $latestGh['message'] : '';
                if ($applied !== '' && $applied === $latestGh['sha']) {
                    $ghMsg = '已是最新：' . $latestGh['short'] . '（' . $latestGh['date'] . '）' . $tail;
                } else {
                    $ghMsg = '发现新提交：' . $latestGh['short'] . '（' . $latestGh['date'] . '）' . $tail . '，可以点「拉取并覆盖更新」。';
                }
            }
        }
    } elseif ($ghAction === 'pull') {
        if (!ghu_enabled()) {
            $ghMsg  = '请先填写 GitHub 仓库（owner/repo）并保存。';
            $ghType = 'err';
        } else {
            $latestGh = ghu_latest_commit($ghConf);
            $work     = ghu_work_dir();
            if (!$latestGh['ok']) {
                $ghMsg  = $latestGh['msg'];
                $ghType = 'err';
            } elseif ($work === '') {
                $ghMsg  = 'data/github-update 目录不可写，无法更新。';
                $ghType = 'err';
            } else {
                $zipFile    = $work . '/update.zip';
                $extractDir = $work . '/extract';
                @unlink($zipFile);
                $dl = ghu_download_zip($ghConf, $zipFile);
                if (!$dl['ok']) {
                    $ghMsg  = $dl['msg'];
                    $ghType = 'err';
                } else {
                    ghu_rmdir($extractDir);
                    $uz  = ghu_unzip($zipFile, $extractDir);
                    $src = $uz['ok'] ? ghu_find_source($extractDir, $ghConf['subdir']) : '';
                    if (!$uz['ok']) {
                        $ghMsg  = $uz['msg'];
                        $ghType = 'err';
                    } elseif ($src === '') {
                        $ghMsg  = '仓库结构不对：解压后没找到 index.php + lib/bootstrap.php。请检查「仓库内子目录」是否填对（项目在仓库的 holdlinks-php 目录里就填 holdlinks-php）。';
                        $ghType = 'err';
                    } else {
                        $stats = ghu_apply($src);
                        set_setting('github_commit', $latestGh['sha']);
                        set_setting('github_updated_at', date('Y-m-d H:i:s'));
                        set_setting('github_latest_sha', $latestGh['sha']);
                        set_setting('github_latest_short', $latestGh['short']);
                        set_setting('github_latest_msg', $latestGh['message']);
                        set_setting('github_latest_date', $latestGh['date']);
                        set_setting('github_latest_time', date('Y-m-d H:i:s'));
                        if (function_exists('opcache_reset')) {
                            @opcache_reset();
                        }
                        if ($stats['errors']) {
                            $ghMsg  = '更新部分完成：写入 ' . $stats['written'] . ' 个文件，失败 ' . count($stats['errors'])
                                . ' 个（' . implode('、', array_slice($stats['errors'], 0, 5)) . '）。';
                            $ghType = 'err';
                        } else {
                            $ghMsg = '已从 GitHub 更新到 ' . $latestGh['short'] . '：写入 ' . $stats['written'] . ' 个文件，'
                                . '更新前已备份 ' . $stats['backed'] . ' 个旧文件到 ' . $stats['backup'] . '。'
                                . '如版本号有变化，请再点一次「立即升级」。';
                        }
                    }
                }
            }
        }
    }

    flash($ghMsg !== '' ? $ghMsg : '操作完成。', $ghType);
    header('Location: ' . admin_url('upgrade.php'));
    exit;
}

/* ---------- 执行升级 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_upgrade'])) {
    if (!$isLogged) {
        $notice     = '请先登录后台再执行升级。';
        $noticeType = 'err';
    } elseif (!csrf_verify()) {
        $notice     = '页面已过期，请重新提交。';
        $noticeType = 'err';
    } else {
        $r = run_migrations(db(), (string) config('db.driver'), true);
        if ($r['errors']) {
            $notice     = '升级中断：' . implode('；', $r['errors']);
            $noticeType = 'err';
        } else {
            // 迁移成功 → 记录代码版本 + 刷新安装锁
            hl_set_code_version(db(), HL_VERSION);
            install_lock_write();

            $notice     = '升级完成：数据库结构 v' . $r['from'] . ' → v' . $r['to']
                . '（本次应用 ' . count($r['applied']) . ' 项），已恢复访问。';
            $noticeType = 'ok';

            $dbVer       = $r['to'];
            $codeVer     = HL_VERSION;
            $needDb      = $dbVer < $latest;
            $needCode    = false;
            $needUpgrade = $needDb;
        }
    }
}

/* ---------- 补写安装锁 ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['write_lock'])) {
    if (!$isLogged) {
        $notice     = '请先登录后台。';
        $noticeType = 'err';
    } elseif (!csrf_verify()) {
        $notice     = '页面已过期，请重新提交。';
        $noticeType = 'err';
    } elseif (install_lock_write()) {
        $notice     = '安装锁已生成：' . str_replace(HL_ROOT, '', install_lock_file());
        $noticeType = 'ok';
    } else {
        $notice     = '写入失败：install 目录不可写，请检查权限（建议 755）。';
        $noticeType = 'err';
    }
}

/* ---------- 待执行的迁移 ---------- */
$pending = [];
foreach (hl_migrations() as $v => $m) {
    if ((int) $v > $dbVer) {
        $pending[] = ['version' => (int) $v, 'title' => (string) ($m['title'] ?? '')];
    }
}

$logs    = hl_changelog();
$locked  = install_lock_exists();
$lockRel = str_replace(HL_ROOT, '', install_lock_file());

admin_head('系统升级', 'upgrade');
?>
<div class="page-head">
  <h1>系统升级</h1>
  <span class="sub">版本状态、结构升级与更新日志</span>
</div>

<?php if (!$isLogged): ?>
  <div class="alert err" style="margin-bottom:16px;display:flex;align-items:center;gap:12px;flex-wrap:wrap">
    <span><b>还需要登录管理员账号</b> —— 升级操作要求管理员登录，登录后会自动回到本页。</span>
    <a class="btn primary sm" href="<?= e(admin_url('login.php')) ?>">前往登录</a>
  </div>
<?php endif; ?>

<?php if ($notice !== ''): ?>
  <div class="alert <?= $noticeType === 'err' ? 'err' : 'ok' ?>" style="margin-bottom:16px"><?= e($notice) ?></div>
<?php endif; ?>

<?php if ($needUpgrade): ?>
  <div class="alert err" style="margin-bottom:16px">
    <b>系统需要升级后才能使用</b>
    —— 升级完成前，前台、后台其他页面与接口都会被自动跳转到本页。
  </div>
<?php else: ?>
  <div class="alert ok" style="margin-bottom:16px">
    <b>当前已是最新版本，无需升级。</b>
  </div>
<?php endif; ?>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">版本状态</h2>
  <table class="resp">
    <tr><th style="width:180px">代码版本</th>
      <td>v<?= e(HL_VERSION) ?> <span class="hint">构建 <?= e(HL_BUILD) ?></span></td></tr>
    <tr><th>数据库结构</th>
      <td>v<?= (int) $dbVer ?> / 需要 v<?= (int) $latest ?>
        <?php if ($needDb): ?><span class="tag off" style="margin-left:6px">落后 <?= (int) $latest - (int) $dbVer ?> 个版本</span><?php endif; ?>
      </td></tr>
    <tr><th>版本记录</th>
      <td><?= $codeVer === '' ? '<span class="tag off">未记录</span>' : 'v' . e($codeVer) ?>
        <?php if ($needCode): ?><span class="tag off" style="margin-left:6px">与代码不一致</span><?php endif; ?>
      </td></tr>
    <tr><th>安装锁</th>
      <td><?= $locked
            ? '已锁定 · <code>' . e($lockRel) . '</code>'
            : '<span class="tag off">未生成</span>' ?></td></tr>
  </table>

  <?php if ($needUpgrade): ?>
    <?php if ($isLogged): ?>
    <form method="post" style="margin-top:16px"
          onsubmit="return confirm('将执行数据库结构升级，重复执行是安全的。继续？');">
      <?= csrf_field() ?>
      <button class="btn primary" type="submit" name="do_upgrade" value="1">立即升级</button>
    </form>
    <?php else: ?>
    <p style="margin:16px 0 0">
      <a class="btn primary" href="<?= e(admin_url('login.php')) ?>">先登录，再升级</a>
    </p>
    <?php endif; ?>
  <?php elseif ($isLogged): ?>
  <form method="post" style="margin-top:16px">
    <?= csrf_field() ?>
    <button class="btn ghost" type="submit" name="do_upgrade" value="1">重新检查结构</button>
  </form>
  <?php endif; ?>
</div>

<?php
$gh          = ghu_conf();
$ghEnabled   = ghu_enabled();
$ghCommit    = (string) setting('github_commit', '');
$ghUpdated   = (string) setting('github_updated_at', '');
$ghLatestSha = (string) setting('github_latest_sha', '');
$ghLatestSht = (string) setting('github_latest_short', '');
$ghLatestMsg = (string) setting('github_latest_msg', '');
$ghLatestDat = (string) setting('github_latest_date', '');
$ghLatestTim = (string) setting('github_latest_time', '');
$ghHasNew    = $ghLatestSha !== '' && $ghLatestSha !== $ghCommit;
?>
<div class="card" id="github">
  <h2 class="sec"><b></b>GitHub 在线更新</h2>
  <p class="sec-desc">
    把项目代码放到 GitHub 仓库后，以后在本地 push 新代码，回到这里点「检查更新」→「拉取并覆盖更新」即可把新文件同步到本站。
    不需要服务器装 git；不会覆盖 <code>config.php</code>、<code>data/</code> 与安装锁，被覆盖的旧文件会自动备份到
    <code>data/github-update/backup-…</code>。什么时候把代码推到 GitHub 都可以，更新要等你在这里点按钮才会发生。
  </p>

  <?php if (!$isLogged): ?>
    <div class="alert err" style="font-size:12.5px">登录管理员账号后才能配置 / 拉取 GitHub 更新。</div>
  <?php else: ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <input type="hidden" name="gh_action" value="save">
    <div class="grid2">
      <div class="field">
        <label for="github_repo">GitHub 仓库 <span class="hint">owner/repo，例如 myname/holdlinks-php</span></label>
        <input class="input" id="github_repo" name="github_repo" type="text" value="<?= e($gh['repo']) ?>" placeholder="myname/holdlinks-php">
      </div>
      <div class="field">
        <label for="github_branch">分支 <span class="hint">默认 main</span></label>
        <input class="input" id="github_branch" name="github_branch" type="text" value="<?= e($gh['branch']) ?>" placeholder="main">
      </div>
      <div class="field">
        <label for="github_subdir">仓库内子目录 <span class="hint">项目在仓库根目录就留空；在 holdlinks-php 目录里就填 holdlinks-php</span></label>
        <input class="input" id="github_subdir" name="github_subdir" type="text" value="<?= e($gh['subdir']) ?>" placeholder="留空 = 根目录">
      </div>
      <div class="field">
        <label for="github_mirror">下载加速前缀 <span class="hint">可选；服务器连不上 GitHub 时填，如 https://ghproxy.net/</span></label>
        <input class="input" id="github_mirror" name="github_mirror" type="text" value="<?= e($gh['mirror']) ?>" placeholder="https://ghproxy.net/">
      </div>
      <div class="field">
        <label for="github_token">GitHub Token <span class="hint">私有仓库必填（只需 Contents: Read 权限）；公共仓库可留空</span></label>
        <input class="input" id="github_token" name="github_token" type="password" value="" autocomplete="new-password"
               placeholder="<?= $gh['token'] !== '' ? '已保存（留空保持不变）' : 'ghp_… 或 github_pat_…' ?>">
      </div>
    </div>
    <?php if ($gh['token'] !== ''): ?>
    <label class="hint" style="display:inline-flex;gap:6px;align-items:center;margin:-4px 0 12px">
      <input type="checkbox" name="github_clear_token" value="1"> 清除已保存的 Token
    </label>
    <?php endif; ?>
    <div style="margin-top:2px">
      <button class="btn primary" type="submit">保存 GitHub 设置</button>
    </div>
  </form>

  <div style="margin-top:16px;padding-top:14px;border-top:1px solid #eef1f7">
    <table class="resp">
      <tr><th style="width:180px">当前仓库</th>
        <td><?= $ghEnabled
              ? e($gh['repo']) . ' · 分支 ' . e($gh['branch']) . ($gh['subdir'] !== '' ? ' · 子目录 ' . e($gh['subdir']) : '')
              : '<span class="tag off">未配置</span>' ?></td></tr>
      <tr><th>上次拉取的提交</th>
        <td><?= $ghCommit !== ''
              ? '<code>' . e(substr($ghCommit, 0, 7)) . '</code> <span class="hint">' . e($ghUpdated) . '</span>'
              : '还没有通过后台拉取过' ?></td></tr>
      <tr><th>最近一次检查</th>
        <td>
          <?php if ($ghLatestSha !== ''): ?>
            <code><?= e($ghLatestSht !== '' ? $ghLatestSht : substr($ghLatestSha, 0, 7)) ?></code>
            <span class="hint"><?= e($ghLatestDat) ?> · 检查于 <?= e($ghLatestTim) ?></span>
            <?php if ($ghHasNew && $ghCommit !== ''): ?><span class="tag" style="margin-left:6px;background:#fff4e6;color:#b07a2a">有新提交</span><?php endif; ?>
            <?php if ($ghLatestMsg !== ''): ?><br><span style="font-size:13px;color:#39404d"><?= e($ghLatestMsg) ?></span><?php endif; ?>
          <?php else: ?>
            还没有检查过
          <?php endif; ?>
        </td></tr>
    </table>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px">
      <form method="post" style="display:inline">
        <?= csrf_field() ?>
        <input type="hidden" name="gh_action" value="check">
        <button class="btn" type="submit"<?= $ghEnabled ? '' : ' disabled' ?>>检查更新</button>
      </form>
      <form method="post" style="display:inline"
            onsubmit="return confirm('从 GitHub 拉取最新代码并覆盖本站文件？\n不会动 config.php / data/，被覆盖的旧文件会自动备份。');">
        <?= csrf_field() ?>
        <input type="hidden" name="gh_action" value="pull">
        <button class="btn primary" type="submit"<?= $ghEnabled ? '' : ' disabled' ?>>拉取并覆盖更新</button>
      </form>
    </div>
    <?php if (!$ghEnabled): ?>
      <p class="hint" style="margin:10px 0 0">先填好上面的「GitHub 仓库」并保存，才能检查 / 拉取。</p>
    <?php else: ?>
      <p class="hint" style="margin:10px 0 0">
        拉取前会自动把被覆盖的旧文件备份到 <code>data/github-update/backup-日期-时间/</code>；
        若新版本带了数据库变更，更新后按页面提示点一次「立即升级」即可。
      </p>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($pending): ?>
<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">待执行的迁移（<?= count($pending) ?> 项）</h2>
  <table class="resp">
    <thead><tr><th style="width:90px">版本</th><th>内容</th></tr></thead>
    <tbody>
      <?php foreach ($pending as $p): ?>
      <tr><td><b>v<?= (int) $p['version'] ?></b></td><td><?= e($p['title']) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <p class="hint" style="margin:12px 0 0">升级按版本顺序执行，只新增表或字段，不会修改、删除已有数据。</p>
</div>
<?php endif; ?>

<?php if (!$locked): ?>
<div class="card">
  <h2 style="font-size:15px;margin:0 0 12px">补写安装锁</h2>
  <p class="hint" style="margin:0 0 14px">
    锁文件用于锁定 <code>install.php</code>，防止他人打开安装向导重装或清空数据。
    当前未生成，建议补上。
  </p>
  <form method="post">
    <?= csrf_field() ?>
    <button class="btn" type="submit" name="write_lock" value="1">生成 <?= e($lockRel) ?></button>
  </form>
</div>
<?php endif; ?>

<div class="card">
  <h2 style="font-size:15px;margin:0 0 14px">更新日志</h2>
  <?php foreach ($logs as $i => $log): ?>
    <?php $isCur = ($log['version'] ?? '') === HL_VERSION; ?>
    <div style="padding:14px 0;<?= $i > 0 ? 'border-top:1px solid #eef1f7' : '' ?>">
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <b style="font-size:14px">v<?= e((string) $log['version']) ?></b>
        <?php if ($isCur): ?><span class="tag" style="background:#eef3ff;color:#0d53ff">当前版本</span><?php endif; ?>
        <span class="hint"><?= e((string) $log['date']) ?></span>
        <span style="font-size:13px;color:#39404d"><?= e((string) $log['title']) ?></span>
      </div>
      <ul style="margin:8px 0 0;padding-left:20px;font-size:13px;line-height:1.9;color:#4d5561">
        <?php foreach ((array) $log['items'] as $item): ?>
          <li><?= e((string) $item) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endforeach; ?>
</div>
<?php admin_end(); ?>
