<?php
/**
 * GitHub 在线更新
 *
 * 用途：把项目代码放到 GitHub 仓库里，以后 push 新代码后，在后台「系统升级」页
 * 点「检查更新」→「拉取更新」，后台会下载仓库对应分支的 zip 包并覆盖本站文件。
 *
 * 设计要点：
 *  - 不依赖服务器的 git / exec：走 GitHub API + codeload zip 下载，PHP 解压
 *    （优先 ZipArchive，没有就退回 PharData；两者都不可用才报错）
 *  - 永不覆盖：config.php、data/、install/install.lock、install.lock、.git/、.github/
 *  - 覆盖前把旧文件备份到 data/github-update/backup-<时间>/，出问题可手工还原
 *  - 只覆盖 / 新增文件，不删除仓库里已经移除的旧文件（避免误删 data 等运行文件）
 *  - 私有仓库填 GitHub Token（Contents: Read 即可）；公共仓库可不填
 *  - 服务器连不上 GitHub 时，可给下载地址加「加速前缀」（如 https://ghproxy.net/）
 */

/** 读取配置 */
function ghu_conf(): array
{
    $branch = trim((string) setting('github_branch', ''));
    $subdir = trim((string) setting('github_subdir', ''), "/ \t\n\r");
    return [
        'repo'   => trim((string) setting('github_repo', '')),
        'branch' => $branch !== '' ? $branch : 'main',
        'subdir' => $subdir,
        'token'  => trim((string) setting('github_token', '')),
        'mirror' => rtrim(trim((string) setting('github_mirror', '')), '/'),
    ];
}

/** 仓库名是否合法（owner/repo） */
function ghu_repo_ok(string $repo): bool
{
    return (bool) preg_match('#^[A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+$#', $repo);
}

/** 是否已配置好仓库 */
function ghu_enabled(): bool
{
    $c = ghu_conf();
    return ghu_repo_ok($c['repo']);
}

/** 请求头 */
function ghu_headers(array $conf, bool $json = true): array
{
    $h = [
        'User-Agent: holdlinks-github-updater',
        'Accept: ' . ($json ? 'application/vnd.github+json' : '*/*'),
        'X-GitHub-Api-Version: 2022-11-28',
    ];
    if ($conf['token'] !== '') {
        $h[] = 'Authorization: Bearer ' . $conf['token'];
    }
    return $h;
}

/**
 * 取分支最新提交
 *
 * 先请求 api.github.com；失败（被网络拦截 / 限流）时退回 github.com 的 commits Atom 订阅。
 *
 * @return array{ok:bool,sha:string,short:string,date:string,message:string,msg:string}
 */
function ghu_latest_commit(array $conf): array
{
    $fail = function (string $msg): array {
        return ['ok' => false, 'sha' => '', 'short' => '', 'date' => '', 'message' => '', 'msg' => $msg];
    };
    if (!ghu_repo_ok($conf['repo'])) {
        return $fail('请先填写 GitHub 仓库（owner/repo），例如 myname/holdlinks-php');
    }

    $apiUrl = 'https://api.github.com/repos/' . $conf['repo'] . '/commits/' . rawurlencode($conf['branch']);
    $r = hl_http($apiUrl, ['headers' => ghu_headers($conf), 'timeout' => 20, 'encoding' => false]);

    // 没有 curl 扩展时 hl_http 走 stream 兜底，拿不到 HTTP 状态码（code = 0），只要请求成功就按 200 处理
    $apiCode = (int) $r['code'];
    $apiOk   = $r['ok'] && ($apiCode === 0 || $apiCode === 200);
    $j       = $apiOk ? json_decode($r['body'], true) : null;
    if ($apiOk && is_array($j) && !empty($j['sha'])) {
        $commit = isset($j['commit']) && is_array($j['commit']) ? $j['commit'] : [];
        $msg    = trim((string) ($commit['message'] ?? ''));
        $first  = strtok($msg, "\n");
        $date   = (string) ($commit['committer']['date'] ?? ($commit['author']['date'] ?? ''));
        return [
            'ok'      => true,
            'sha'     => (string) $j['sha'],
            'short'   => substr((string) $j['sha'], 0, 7),
            'date'    => $date,
            'message' => mb_substr($first !== false ? $first : $msg, 0, 120),
            'msg'     => '',
        ];
    }

    if ($apiCode === 404) {
        return $fail('仓库或分支不存在（私有仓库请填 Token）');
    }
    if ($apiCode === 401 || $apiCode === 403) {
        $m = is_array($j) ? trim((string) ($j['message'] ?? '')) : '';
        return $fail('GitHub 拒绝访问（HTTP ' . $apiCode . '）' . ($m !== '' ? '：' . $m : '') . '。请检查仓库名 / Token 权限。');
    }
    if (is_array($j) && isset($j['message'])) {
        $m = (string) $j['message'];
        if (stripos($m, 'Not Found') !== false) {
            return $fail('仓库或分支不存在（私有仓库请填 Token）');
        }
        if (stripos($m, 'Bad credentials') !== false || stripos($m, 'Requires authentication') !== false) {
            return $fail('GitHub Token 无效或没有权限，请检查 Token');
        }
        if (stripos($m, 'rate limit') !== false) {
            return $fail('GitHub API 请求过于频繁（被限流），请稍后再试或填一个 Token');
        }
    }

    // 退路：github.com 的 commits Atom 订阅（无需 Token，公共仓库可用）
    $branchPath = implode('/', array_map('rawurlencode', explode('/', $conf['branch'])));
    $atomUrl = 'https://github.com/' . $conf['repo'] . '/commits/' . $branchPath . '.atom';
    $a = hl_http($atomUrl, ['headers' => ['User-Agent: holdlinks-github-updater'], 'timeout' => 20, 'encoding' => false]);
    if ($a['ok'] && in_array((int) $a['code'], [0, 200], true) && preg_match('#<entry>(.*?)</entry>#s', $a['body'], $em)) {
        $entry = $em[1];
        if (preg_match('#<id>[^<]*Commit/([a-f0-9]{40})</id>#', $entry, $ms)
            && preg_match('#<updated>([^<]+)</updated>#', $entry, $md)) {
            $title = '';
            if (preg_match('#<title>\s*(.*?)\s*</title>#s', $entry, $mt)) {
                $title = trim((string) html_entity_decode(strip_tags($mt[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            return [
                'ok'      => true,
                'sha'     => $ms[1],
                'short'   => substr($ms[1], 0, 7),
                'date'    => trim($md[1]),
                'message' => mb_substr($title, 0, 120),
                'msg'     => '',
            ];
        }
    }

    return $fail('连不上 GitHub（api.github.com / github.com 都没响应）。请检查服务器网络，或稍后再试。');
}

/** 下载分支 zip 到指定文件 */
function ghu_download_zip(array $conf, string $destFile): array
{
    $branchPath = implode('/', array_map('rawurlencode', explode('/', $conf['branch'])));

    if ($conf['token'] !== '') {
        // 私有仓库走 API zipball（会 302 到带签名的 codeload 地址）
        $url     = 'https://api.github.com/repos/' . $conf['repo'] . '/zipball/' . rawurlencode($conf['branch']);
        $headers = ghu_headers($conf, false);
    } else {
        $url     = 'https://codeload.github.com/' . $conf['repo'] . '/zip/refs/heads/' . $branchPath;
        if ($conf['mirror'] !== '') {
            $url = $conf['mirror'] . '/' . $url;
        }
        $headers = ['User-Agent: holdlinks-github-updater'];
    }

    $r = hl_http($url, ['headers' => $headers, 'timeout' => 180, 'encoding' => false]);
    if (!$r['ok'] || $r['body'] === '') {
        return ['ok' => false, 'msg' => '下载更新包失败：连不上 GitHub（可尝试填写「下载加速前缀」）'];
    }
    $code = (int) $r['code'];
    if ($code !== 0 && $code !== 200) {
        $snippet = mb_substr(trim((string) preg_replace('/\s+/', ' ', strip_tags($r['body']))), 0, 120);
        return ['ok' => false, 'msg' => '下载更新包失败（HTTP ' . $code . '）' . ($snippet !== '' ? '：' . $snippet : '')];
    }
    if (substr($r['body'], 0, 2) !== 'PK') {
        return ['ok' => false, 'msg' => '下载到的不是 zip 压缩包（加速地址可能返回了网页）'];
    }
    if (@file_put_contents($destFile, $r['body']) === false) {
        return ['ok' => false, 'msg' => '写入更新包失败：data/github-update 目录不可写'];
    }
    return ['ok' => true, 'msg' => ''];
}

/** 工作目录（data/github-update），返回绝对路径，不可写返回 '' */
function ghu_work_dir(): string
{
    $dir = HL_ROOT . '/data/github-update';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    if (is_dir($dir) && !is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Order allow,deny\n  Deny from all\n</IfModule>\n");
    }
    return is_dir($dir) && is_writable($dir) ? $dir : '';
}

/** 递归删除目录（只在 data/github-update 内部使用） */
function ghu_rmdir(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        if ($f->isDir()) {
            @rmdir($f->getPathname());
        } else {
            @unlink($f->getPathname());
        }
    }
    @rmdir($dir);
}

/**
 * 解压 zip
 *
 * @return array{ok:bool,msg:string}
 */
function ghu_unzip(string $zipFile, string $destDir): array
{
    if (!is_file($zipFile) || (int) @filesize($zipFile) < 22) {
        return ['ok' => false, 'msg' => '更新包不存在或为空'];
    }
    if (!is_dir($destDir) && !@mkdir($destDir, 0755, true)) {
        return ['ok' => false, 'msg' => '无法创建临时解压目录'];
    }

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            return ['ok' => false, 'msg' => '更新包无法打开（不是有效的 zip）'];
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($name === '' || strpos($name, '/') === 0 || strpos($name, "\0") !== false || preg_match('#(^|/)\.\.(/|$)#', $name)) {
                $zip->close();
                return ['ok' => false, 'msg' => '更新包中包含可疑路径，已中止'];
            }
        }
        $ok = $zip->extractTo($destDir);
        $zip->close();
        return $ok ? ['ok' => true, 'msg' => ''] : ['ok' => false, 'msg' => '解压失败（目录不可写？）'];
    }

    if (class_exists('PharData')) {
        try {
            $phar   = new PharData($zipFile);
            $prefix = 'phar://' . str_replace('\\', '/', $zipFile) . '/';
            $it     = new RecursiveIteratorIterator($phar, RecursiveIteratorIterator::SELF_FIRST);
            foreach ($it as $file) {
                $full = str_replace('\\', '/', $file->getPathname());
                if (strpos($full, $prefix) !== 0) {
                    continue;
                }
                $rel = substr($full, strlen($prefix));
                if ($rel === '' || preg_match('#(^|/)\.\.(/|$)#', $rel)) {
                    continue;
                }
                $target = $destDir . '/' . $rel;
                if ($file->isDir()) {
                    @mkdir($target, 0755, true);
                    continue;
                }
                if (!is_dir(dirname($target))) {
                    @mkdir(dirname($target), 0755, true);
                }
                $data = @file_get_contents($full);
                if ($data === false || @file_put_contents($target, $data) === false) {
                    return ['ok' => false, 'msg' => '解压写入失败：' . $rel];
                }
            }
            return ['ok' => true, 'msg' => ''];
        } catch (Throwable $e) {
            return ['ok' => false, 'msg' => '解压失败：' . $e->getMessage()];
        }
    }

    return ['ok' => false, 'msg' => '服务器缺少 zip 解压能力（ZipArchive / PharData 都不可用）'];
}

/**
 * 在解压目录里找到项目根目录（GitHub zip 解压后有一个顶层目录，如 repo-main/）
 * 项目可能还在仓库的子目录里（由「仓库内子目录」指定）。
 */
function ghu_find_source(string $extractDir, string $subdir = ''): string
{
    $names = @scandir($extractDir);
    if (!is_array($names)) {
        return '';
    }
    $top = '';
    foreach ($names as $n) {
        if ($n === '.' || $n === '..') {
            continue;
        }
        if (is_dir($extractDir . '/' . $n)) {
            $top = $n;
            break;
        }
    }
    if ($top === '') {
        return '';
    }
    $root = $extractDir . '/' . $top;
    if ($subdir !== '') {
        $root .= '/' . trim($subdir, '/');
    }
    return (is_file($root . '/index.php') && is_file($root . '/lib/bootstrap.php')) ? $root : '';
}

/**
 * 把解压出来的文件覆盖到本站
 *
 * @return array{ok:bool,written:int,backed:int,errors:string[],backup:string}
 */
function ghu_apply(string $srcRoot): array
{
    $srcRoot  = rtrim(str_replace('\\', '/', $srcRoot), '/');
    $destRoot = rtrim(str_replace('\\', '/', HL_ROOT), '/');
    $skipTop  = ['data', '.git', '.github'];
    $skipRel  = ['config.php', 'install/install.lock', 'install.lock'];

    $rels = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($srcRoot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $file) {
        $full = str_replace('\\', '/', $file->getPathname());
        if (strpos($full, $srcRoot . '/') !== 0) {
            continue;
        }
        $rel = substr($full, strlen($srcRoot) + 1);
        if ($rel === '' || $file->isDir()) {
            continue;
        }
        $top = explode('/', $rel)[0];
        if (in_array($top, $skipTop, true) || in_array($rel, $skipRel, true)) {
            continue;
        }
        $rels[] = $rel;
    }

    $stamp     = date('Ymd-His');
    $backupRel = 'data/github-update/backup-' . $stamp;
    $backupDir = $destRoot . '/' . $backupRel;
    $written   = 0;
    $backed    = 0;
    $errors    = [];

    foreach ($rels as $rel) {
        $from = $srcRoot . '/' . $rel;
        $to   = $destRoot . '/' . $rel;
        $dir  = dirname($to);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
            $errors[] = $rel . '（目录不可写）';
            continue;
        }
        if (is_file($to)) {
            $bk = $backupDir . '/' . $rel;
            if (is_dir(dirname($bk)) || @mkdir(dirname($bk), 0755, true)) {
                if (@copy($to, $bk)) {
                    $backed++;
                }
            }
        }
        if (@copy($from, $to)) {
            $written++;
        } else {
            $errors[] = $rel;
        }
    }

    return [
        'ok'      => !$errors,
        'written' => $written,
        'backed'  => $backed,
        'errors'  => $errors,
        'backup'  => $backupRel,
    ];
}
