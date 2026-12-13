<?php
/**
 * 数据备份 / 恢复
 *
 * 备份格式：JSON（跨 MySQL / SQLite 通用）
 * 内容：settings / users / resources / cards / visits(可选) / admins(可选)
 *
 * 恢复时的域名替换：
 *   备份文件里记录了导出站的域名（meta.origin），导入到新站时，
 *   把数据里出现的旧域名统一替换成当前站域名，并把 short_domain 清空，
 *   让短链自动使用新域名。
 */

/** 备份涉及的表（顺序即导入顺序，先父后子） */
function backup_tables(): array
{
    return [
        'hl_settings'  => ['pk' => 'k',      'label' => '站点设置'],
        'hl_users'     => ['pk' => 'id',     'label' => '用户'],
        'hl_resources' => ['pk' => 'id',     'label' => '短链资源'],
        'hl_cards'     => ['pk' => 'id',     'label' => '卡密'],
        'hl_visits'    => ['pk' => 'id',     'label' => '访问记录'],
        'hl_admins'    => ['pk' => 'id',     'label' => '后台管理员'],
    ];
}

/** 生成备份数组 */
function backup_build(array $opt = []): array
{
    $withVisits = (bool) ($opt['visits'] ?? false);
    $withAdmins = (bool) ($opt['admins'] ?? false);

    $tables = backup_tables();
    if (!$withVisits) {
        unset($tables['hl_visits']);
    }
    if (!$withAdmins) {
        unset($tables['hl_admins']);
    }

    $data = [];
    $counts = [];
    foreach (array_keys($tables) as $t) {
        $rows = db_all('SELECT * FROM ' . $t);
        $data[$t] = $rows;
        $counts[$t] = count($rows);
    }

    return [
        'meta' => [
            'app'        => 'holdlinks',
            'version'    => defined('HL_VERSION') ? HL_VERSION : '',
            'db_version' => hl_db_version(db()),
            'origin'     => site_origin(),          // 导出站域名，如 https://old.com
            'base'       => base_path(),            // 子目录，如 /sub
            'host'       => (string) ($_SERVER['HTTP_HOST'] ?? ''),
            'created_at' => date('Y-m-d H:i:s'),
            'tables'     => $counts,
        ],
        'data' => $data,
    ];
}

/**
 * 构造「旧地址 → 新地址」的映射表
 *
 * 必须按协议形态一一配对，否则 https://old.com 会被 //old.com 规则
 * 替换成 https:http://new.com 这种畸形结果。
 */
function backup_domain_map(string $oldOrigin, string $oldBase, string $newOrigin, string $newBase): array
{
    $oldOrigin = rtrim($oldOrigin, '/');
    $newOrigin = rtrim($newOrigin, '/');
    $oldBase   = rtrim($oldBase, '/');
    $newBase   = rtrim($newBase, '/');

    if ($oldOrigin === '' || $newOrigin === '') {
        return [];
    }

    $oldHost = (string) parse_url($oldOrigin, PHP_URL_HOST);
    $newHost = (string) parse_url($newOrigin, PHP_URL_HOST);
    if ($oldHost === '' || $newHost === '') {
        return [];
    }

    $oldHttp = preg_replace('#^https://#i', 'http://', $oldOrigin);
    $newFull = $newOrigin . $newBase;

    $map = [
        $oldOrigin . $oldBase        => $newFull,
        $oldOrigin                   => $newOrigin,
        $oldHttp . $oldBase          => $newFull,
        $oldHttp                     => $newOrigin,
        '//' . $oldHost . $oldBase   => '//' . $newHost . $newBase,
        '//' . $oldHost              => '//' . $newHost,
        $oldHost . $oldBase          => $newHost . $newBase,
        $oldHost                     => $newHost,
    ];

    $map = array_filter($map, function ($v, $k) {
        return $k !== '' && $k !== $v && strlen($k) >= 4;
    }, ARRAY_FILTER_USE_BOTH);

    // 长的优先，避免短规则先破坏长地址
    uksort($map, function ($a, $b) {
        return strlen($b) <=> strlen($a);
    });

    return $map;
}

/**
 * 按映射表替换字符串里的旧域名
 *
 * @param mixed $value
 * @param array $map  backup_domain_map() 的结果
 */
function backup_replace_domain($value, array $map)
{
    if (!is_string($value) || $value === '' || !$map) {
        return $value;
    }

    foreach ($map as $old => $new) {
        // 裸域名（不含 :// 也不以 // 开头）用边界匹配，避免误伤 xxxold.com
        $isBare = (strpos($old, '://') === false && strpos($old, '//') !== 0);
        if ($isBare) {
            $value = preg_replace(
                '/(?<![A-Za-z0-9.\-])' . preg_quote($old, '/') . '(?![A-Za-z0-9.\-])/i',
                str_replace('\\', '\\\\', $new),
                $value
            );
        } else {
            $value = str_replace($old, $new, $value);
        }
    }

    return $value;
}

/**
 * 导入备份
 *
 * @param array $payload   backup_build() 的结构
 * @param array $opt       ['replace_domain'=>bool, 'keep_admins'=>bool, 'with_visits'=>bool]
 * @return array{ok:bool,msg:string,stats:array,replaced:int}
 */
function backup_restore(array $payload, array $opt = []): array
{
    $meta = $payload['meta'] ?? [];
    $data = $payload['data'] ?? [];
    if (!is_array($data) || !$data) {
        return ['ok' => false, 'msg' => '备份文件内容为空或格式不正确。', 'stats' => [], 'replaced' => 0];
    }

    $doReplace  = (bool) ($opt['replace_domain'] ?? true);
    $keepAdmins = (bool) ($opt['keep_admins'] ?? true);

    $oldOrigin = (string) ($meta['origin'] ?? '');
    $oldBase   = (string) ($meta['base'] ?? '');
    $newOrigin = site_origin();
    $newBase   = base_path();
    $map     = $doReplace ? backup_domain_map($oldOrigin, $oldBase, $newOrigin, $newBase) : [];
    $newFull = $newOrigin . $newBase;

    // 允许的表（防止备份文件里塞别的表名）
    $allowed = backup_tables();
    if ($keepAdmins) {
        unset($allowed['hl_admins']);
    }

    $stats    = [];
    $replaced = 0;
    $pdo      = db();

    try {
        $pdo->beginTransaction();

        // 先清空（按子表 → 父表顺序）
        $order = array_reverse(array_keys($allowed));
        foreach ($order as $t) {
            $pdo->exec('DELETE FROM ' . $t);
        }

        // 再写入（按父表 → 子表顺序）
        foreach (array_keys($allowed) as $t) {
            $rows = $data[$t] ?? [];
            if (!is_array($rows) || !$rows) {
                $stats[$t] = 0;
                continue;
            }

            $n = 0;
            foreach ($rows as $row) {
                if (!is_array($row) || !$row) {
                    continue;
                }
                $clean = [];
                foreach ($row as $col => $val) {
                    // 只保留目标表真实存在的列，兼容旧版本备份
                    if (!backup_column_exists($t, (string) $col)) {
                        continue;
                    }
                    if ($doReplace && is_string($val)) {
                        $new = backup_replace_domain($val, $map);
                        if ($new !== $val) {
                            $replaced++;
                        }
                        $val = $new;
                    }
                    $clean[$col] = $val;
                }
                if (!$clean) {
                    continue;
                }

                $cols = array_keys($clean);
                $sql  = 'INSERT INTO ' . $t . ' (' . implode(',', $cols) . ') VALUES ('
                    . implode(',', array_fill(0, count($cols), '?')) . ')';
                $st = $pdo->prepare($sql);
                $st->execute(array_values($clean));
                $n++;
            }
            $stats[$t] = $n;
        }

        // 短链域名：清空 → 自动使用当前站域名
        if ($doReplace) {
            backup_set_setting($pdo, 'short_domain', '');
            // 绝对地址类设置若仍指向旧站，也换掉
            foreach (['home_url', 'search_url', 'terms_url', 'privacy_url', 'complaint_url'] as $k) {
                $st = $pdo->prepare('SELECT v FROM hl_settings WHERE k = ?');
                $st->execute([$k]);
                $v = (string) $st->fetchColumn();
                if ($v !== '' && strpos($v, 'http') === 0) {
                    $nv = backup_replace_domain($v, $map);
                    if ($nv !== $v) {
                        backup_set_setting($pdo, $k, $nv);
                    }
                }
            }
        }

        // 保证 installed 标记存在
        backup_set_setting($pdo, 'installed', '1');

        // 结构版本对齐代码
        hl_set_db_version($pdo, hl_latest_version());

        $pdo->commit();

        // setting() 有静态缓存，恢复后必须重载，否则读到的还是旧值
        settings_all(true);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'msg' => '恢复失败：' . $e->getMessage(), 'stats' => [], 'replaced' => 0];
    }

    return [
        'ok'       => true,
        'msg'      => '数据已恢复。',
        'stats'    => $stats,
        'replaced' => $replaced,
    ];
}

/** 安全写设置项（先查后写，避免主键冲突） */
function backup_set_setting(PDO $pdo, string $k, string $v): void
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM hl_settings WHERE k = ?');
    $st->execute([$k]);
    if ((int) $st->fetchColumn() > 0) {
        $pdo->prepare('UPDATE hl_settings SET v = ? WHERE k = ?')->execute([$v, $k]);
    } else {
        $pdo->prepare('INSERT INTO hl_settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
    }
}

/** 表是否存在某列（带缓存） */
function backup_column_exists(string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $driver = (string) config('db.driver', 'mysql');
    try {
        if ($driver === 'sqlite') {
            $cols = db_all('PRAGMA table_info(' . $table . ')');
            foreach ($cols as $c) {
                if ((string) $c['name'] === $column) {
                    return $cache[$key] = true;
                }
            }
        } else {
            $cols = db_all('SHOW COLUMNS FROM `' . $table . '`');
            foreach ($cols as $c) {
                if ((string) $c['Field'] === $column) {
                    return $cache[$key] = true;
                }
            }
        }
    } catch (Throwable $e) {
        return $cache[$key] = false;
    }
    return $cache[$key] = false;
}

/** 备份文件落盘目录（不可写时返回空） */
function backup_dir(): string
{
    $dir = HL_ROOT . '/data/backup';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return is_dir($dir) && is_writable($dir) ? $dir : '';
}
