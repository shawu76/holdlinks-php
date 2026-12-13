<?php
/**
 * 安装辅助：数据库连通性测试 + 回写 config.php
 * 仅供 install.php 使用
 */

/** 测试 MySQL 连接（库不存在时尝试自动创建） */
function hl_test_db(array $c): array
{
    $base = sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $c['host'], (int) $c['port']);
    $opt  = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 6];

    try {
        new PDO($base . ';dbname=' . $c['database'], $c['username'], $c['password'], $opt);
        return ['ok' => true, 'msg' => '连接成功'];
    } catch (Throwable $e1) {
        $err1 = $e1->getMessage();
    }

    // 可能是库还没建：尝试连服务器后建库
    try {
        $tmp = new PDO($base, $c['username'], $c['password'], $opt);
        $tmp->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $c['database']) . '` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $tmp = null;
        new PDO($base . ';dbname=' . $c['database'], $c['username'], $c['password'], $opt);
        return ['ok' => true, 'msg' => '连接成功，数据库已自动创建'];
    } catch (Throwable $e2) {
        return ['ok' => false, 'msg' => $err1, 'msg2' => $e2->getMessage()];
    }
}

/** 生成需要手动粘贴的配置片段 */
function hl_config_snippet(array $v, ?string $password): string
{
    $pw = $password === null ? '（保持原密码）' : $password;
    return "'db' => [\n"
        . "    'driver'   => 'mysql',\n"
        . "    'host'     => '{$v['host']}',\n"
        . "    'port'     => {$v['port']},\n"
        . "    'database' => '{$v['database']}',\n"
        . "    'username' => '{$v['username']}',\n"
        . "    'password' => '{$pw}',\n"
        . "    'charset'  => 'utf8mb4',\n"
        . "    'sqlite'   => __DIR__ . '/data/app.db',\n"
        . "],";
}

/**
 * 把数据库配置写回 config.php（只改 db 段，保留注释与其它配置）
 *
 * @param array       $vals     host/port/database/username
 * @param string|null $password null 表示保持原密码不动
 * @param string|null $path     配置文件路径，默认 HL_ROOT/config.php
 */
function hl_patch_db_config(array $vals, ?string $password, ?string $path = null): array
{
    $path = $path ?: (defined('HL_ROOT') ? HL_ROOT . '/config.php' : __DIR__ . '/../config.php');

    if (!is_file($path)) {
        return ['ok' => false, 'msg' => 'config.php 不存在', 'snippet' => hl_config_snippet($vals, $password)];
    }
    if (!is_writable($path)) {
        return ['ok' => false, 'msg' => 'config.php 不可写（文件权限不足，请改为 644 或给 PHP 进程写权限）', 'snippet' => hl_config_snippet($vals, $password)];
    }

    $src   = (string) file_get_contents($path);
    $start = strpos($src, "'db'");
    if ($start === false) {
        return ['ok' => false, 'msg' => 'config.php 结构异常：找不到 db 段', 'snippet' => hl_config_snippet($vals, $password)];
    }
    $end = strpos($src, '],', $start);
    if ($end === false) {
        return ['ok' => false, 'msg' => 'config.php 结构异常：db 段未闭合', 'snippet' => hl_config_snippet($vals, $password)];
    }

    $block = substr($src, $start, $end - $start + 2);

    $map = [
        'host'     => (string) $vals['host'],
        'port'     => (int) $vals['port'],
        'database' => (string) $vals['database'],
        'username' => (string) $vals['username'],
    ];
    if ($password !== null) {
        $map['password'] = $password;
    }

    foreach ($map as $key => $val) {
        $block = preg_replace_callback(
            "/('" . preg_quote($key, '/') . "'\s*=>\s*)([^,\n]+)/",
            function ($m) use ($val) {
                return $m[1] . (is_int($val) ? (string) $val : var_export((string) $val, true));
            },
            $block,
            1
        );
    }

    $out = substr($src, 0, $start) . $block . substr($src, $end + 2);

    // 语法自检，避免写出坏文件
    if (function_exists('exec')) {
        $tmp = tempnam(sys_get_temp_dir(), 'hlcfg');
        if ($tmp !== false) {
            file_put_contents($tmp, $out);
            $lintOut  = [];
            $lintCode = 0;
            @exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($tmp) . ' 2>&1', $lintOut, $lintCode);
            @unlink($tmp);
            if ($lintCode !== 0) {
                return ['ok' => false, 'msg' => '生成的新配置有语法错误，已放弃写入', 'snippet' => hl_config_snippet($vals, $password)];
            }
        }
    }

    if (@file_put_contents($path, $out) === false) {
        return ['ok' => false, 'msg' => '写入 config.php 失败', 'snippet' => hl_config_snippet($vals, $password)];
    }
    return ['ok' => true];
}
