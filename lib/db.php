<?php
/**
 * 数据库连接（PDO），支持 MySQL 与 SQLite 两种驱动
 */

function config($key = null, $default = null)
{
    $cfg = isset($GLOBALS['hl_config']) ? $GLOBALS['hl_config'] : [];
    if ($key === null) {
        return $cfg;
    }
    $parts = explode('.', $key);
    $node  = $cfg;
    foreach ($parts as $p) {
        if (!is_array($node) || !array_key_exists($p, $node)) {
            return $default;
        }
        $node = $node[$p];
    }
    return $node;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = config('db');
    $opt = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    if ($cfg['driver'] === 'sqlite') {
        $dir = dirname($cfg['sqlite']);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $pdo = new PDO('sqlite:' . $cfg['sqlite'], null, null, $opt);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
    } else {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $cfg['host'],
            (int) $cfg['port'],
            $cfg['database'],
            $cfg['charset']
        );
        $opt[PDO::ATTR_EMULATE_PREPARES] = false;
        $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], $opt);
    }

    ensure_schema($pdo, $cfg['driver']);

    return $pdo;
}

/** 取单行 */
function db_row(string $sql, array $params = [])
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

/** 取多行 */
function db_all(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** 执行写操作，返回受影响行数 */
function db_exec(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

/** 取单个值 */
function db_value(string $sql, array $params = [], $default = null)
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? $default : $v;
}
