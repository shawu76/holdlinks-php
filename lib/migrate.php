<?php
/**
 * 数据库版本与迁移
 *
 * 设计要点：
 *  - 所有建表 / 加字段都写成「幂等」的迁移项，重复执行不会报错；
 *  - 每次请求都会检查 db_version，落后于代码版本就自动补齐；
 *  - 后台「站点设置 → 系统升级」可查看版本状态并手动触发。
 */

/** 代码版本（发版时改这里） */
define('HL_VERSION', '4.5.0');

/** 构建时间戳：用来确认「上传的代码到底生效没有」 */
define('HL_BUILD', '2026-12-21 13:36');

/**
 * 迁移清单：版本号 => ['title' => 说明, 'sql' => [驱动 => 语句], 'columns' => [[表, 字段, sqlite定义, mysql定义]]]
 */
function hl_migrations(): array
{
    return [

        /* ---------- v1：初始四张表 ---------- */
        1 => [
            'title' => '初始化基础表（资源 / 管理员 / 设置 / 访问）',
            'sql'   => [
                'sqlite' => [
                    "CREATE TABLE IF NOT EXISTS hl_resources (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        code TEXT NOT NULL,
                        title TEXT NOT NULL DEFAULT '',
                        netdisk TEXT NOT NULL DEFAULT 'quark',
                        share_url TEXT NOT NULL DEFAULT '',
                        description TEXT NOT NULL DEFAULT '',
                        accent TEXT NOT NULL DEFAULT '',
                        page_bg TEXT NOT NULL DEFAULT '',
                        status INTEGER NOT NULL DEFAULT 1,
                        views INTEGER NOT NULL DEFAULT 0,
                        created_at TEXT NOT NULL,
                        updated_at TEXT NOT NULL
                    )",
                    "CREATE UNIQUE INDEX IF NOT EXISTS uniq_code ON hl_resources (code)",
                    "CREATE INDEX IF NOT EXISTS idx_status ON hl_resources (status)",
                    "CREATE TABLE IF NOT EXISTS hl_admins (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        username TEXT NOT NULL,
                        password_hash TEXT NOT NULL,
                        last_login_at TEXT NULL,
                        last_login_ip TEXT NOT NULL DEFAULT '',
                        created_at TEXT NOT NULL
                    )",
                    "CREATE UNIQUE INDEX IF NOT EXISTS uniq_username ON hl_admins (username)",
                    "CREATE TABLE IF NOT EXISTS hl_settings (
                        k TEXT PRIMARY KEY,
                        v TEXT NOT NULL DEFAULT ''
                    )",
                    "CREATE TABLE IF NOT EXISTS hl_visits (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        resource_id INTEGER NOT NULL DEFAULT 0,
                        ip TEXT NOT NULL DEFAULT '',
                        ua TEXT NOT NULL DEFAULT '',
                        referer TEXT NOT NULL DEFAULT '',
                        created_at TEXT NOT NULL
                    )",
                    "CREATE INDEX IF NOT EXISTS idx_visits_res ON hl_visits (resource_id)",
                    "CREATE INDEX IF NOT EXISTS idx_visits_time ON hl_visits (created_at)",
                ],
                'mysql' => [
                    "CREATE TABLE IF NOT EXISTS `hl_resources` (
                        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `code` VARCHAR(32) NOT NULL,
                        `title` VARCHAR(255) NOT NULL DEFAULT '',
                        `netdisk` VARCHAR(20) NOT NULL DEFAULT 'quark',
                        `share_url` VARCHAR(1000) NOT NULL DEFAULT '',
                        `description` TEXT NULL,
                        `accent` VARCHAR(20) NOT NULL DEFAULT '',
                        `page_bg` VARCHAR(60) NOT NULL DEFAULT '',
                        `status` TINYINT(1) NOT NULL DEFAULT 1,
                        `views` INT UNSIGNED NOT NULL DEFAULT 0,
                        `created_at` DATETIME NOT NULL,
                        `updated_at` DATETIME NOT NULL,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `uniq_code` (`code`),
                        KEY `idx_status` (`status`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                    "CREATE TABLE IF NOT EXISTS `hl_admins` (
                        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `username` VARCHAR(50) NOT NULL,
                        `password_hash` VARCHAR(255) NOT NULL,
                        `last_login_at` DATETIME NULL,
                        `last_login_ip` VARCHAR(45) NOT NULL DEFAULT '',
                        `created_at` DATETIME NOT NULL,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `uniq_username` (`username`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                    "CREATE TABLE IF NOT EXISTS `hl_settings` (
                        `k` VARCHAR(64) NOT NULL,
                        `v` TEXT NULL,
                        PRIMARY KEY (`k`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                    "CREATE TABLE IF NOT EXISTS `hl_visits` (
                        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `resource_id` INT UNSIGNED NOT NULL DEFAULT 0,
                        `ip` VARCHAR(45) NOT NULL DEFAULT '',
                        `ua` VARCHAR(255) NOT NULL DEFAULT '',
                        `referer` VARCHAR(255) NOT NULL DEFAULT '',
                        `created_at` DATETIME NOT NULL,
                        PRIMARY KEY (`id`),
                        KEY `idx_visits_res` (`resource_id`),
                        KEY `idx_visits_time` (`created_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                ],
            ],
        ],

        /* ---------- v2：资源归属用户 ---------- */
        2 => [
            'title'   => '资源表增加归属字段 user_id（区分站长 / 用户创建）',
            'columns' => [
                ['hl_resources', 'user_id', 'INTEGER NOT NULL DEFAULT 0', 'INT UNSIGNED NOT NULL DEFAULT 0'],
            ],
        ],

        /* ---------- v3：前台用户表 ---------- */
        3 => [
            'title' => '新增前台用户表 hl_users',
            'sql'   => [
                'sqlite' => [
                    "CREATE TABLE IF NOT EXISTS hl_users (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        email TEXT NOT NULL,
                        password_hash TEXT NOT NULL,
                        nickname TEXT NOT NULL DEFAULT '',
                        quota INTEGER NOT NULL DEFAULT 5,
                        api_token TEXT NOT NULL DEFAULT '',
                        status INTEGER NOT NULL DEFAULT 1,
                        last_login_at TEXT NULL,
                        last_login_ip TEXT NOT NULL DEFAULT '',
                        created_at TEXT NOT NULL
                    )",
                    "CREATE UNIQUE INDEX IF NOT EXISTS uniq_user_email ON hl_users (email)",
                ],
                'mysql' => [
                    "CREATE TABLE IF NOT EXISTS `hl_users` (
                        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `email` VARCHAR(120) NOT NULL,
                        `password_hash` VARCHAR(255) NOT NULL,
                        `nickname` VARCHAR(60) NOT NULL DEFAULT '',
                        `quota` INT NOT NULL DEFAULT 5 COMMENT '剩余可创建短链数',
                        `api_token` VARCHAR(64) NOT NULL DEFAULT '',
                        `status` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1正常 0封禁',
                        `last_login_at` DATETIME NULL,
                        `last_login_ip` VARCHAR(45) NOT NULL DEFAULT '',
                        `created_at` DATETIME NOT NULL,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `uniq_user_email` (`email`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='前台用户'",
                ],
            ],
        ],

        /* ---------- v4：邀请码 ---------- */
        4 => [
            'title'   => '用户表增加邀请字段 ref_code / ref_by',
            'columns' => [
                ['hl_users', 'ref_code', "TEXT NOT NULL DEFAULT ''", "VARCHAR(16) NOT NULL DEFAULT ''"],
                ['hl_users', 'ref_by', 'INTEGER NOT NULL DEFAULT 0', 'INT UNSIGNED NOT NULL DEFAULT 0'],
            ],
        ],

        /* ---------- v5：API 调用日志 ---------- */
        5 => [
            'title' => '新增 API 调用日志表 hl_api_logs（频率限制用）',
            'sql'   => [
                'sqlite' => [
                    "CREATE TABLE IF NOT EXISTS hl_api_logs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL DEFAULT 0,
                        action TEXT NOT NULL DEFAULT '',
                        ip TEXT NOT NULL DEFAULT '',
                        created_at TEXT NOT NULL
                    )",
                    "CREATE INDEX IF NOT EXISTS idx_api_user ON hl_api_logs (user_id, created_at)",
                ],
                'mysql' => [
                    "CREATE TABLE IF NOT EXISTS `hl_api_logs` (
                        `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
                        `action` VARCHAR(20) NOT NULL DEFAULT '',
                        `ip` VARCHAR(45) NOT NULL DEFAULT '',
                        `created_at` DATETIME NOT NULL,
                        PRIMARY KEY (`id`),
                        KEY `idx_api_user` (`user_id`, `created_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 调用日志'",
                ],
            ],
        ],

        /* ---------- v6：会员到期时间 + 卡密 ---------- */
        6 => [
            'title'   => '用户表增加会员到期时间；新增卡密表 hl_cards',
            'columns' => [
                ['hl_users', 'vip_expire_at', 'TEXT NULL', 'DATETIME NULL'],
            ],
            'sql'   => [
                'sqlite' => [
                    "CREATE TABLE IF NOT EXISTS hl_cards (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        code TEXT NOT NULL,
                        type TEXT NOT NULL DEFAULT 'quota',
                        value INTEGER NOT NULL DEFAULT 0,
                        status INTEGER NOT NULL DEFAULT 0,
                        batch_no TEXT NOT NULL DEFAULT '',
                        used_by INTEGER NOT NULL DEFAULT 0,
                        used_at TEXT NULL,
                        created_at TEXT NOT NULL
                    )",
                    "CREATE UNIQUE INDEX IF NOT EXISTS uniq_card_code ON hl_cards (code)",
                    "CREATE INDEX IF NOT EXISTS idx_card_status ON hl_cards (status)",
                ],
                'mysql' => [
                    "CREATE TABLE IF NOT EXISTS `hl_cards` (
                        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                        `code` VARCHAR(32) NOT NULL,
                        `type` VARCHAR(16) NOT NULL DEFAULT 'quota' COMMENT 'quota=额度 vip=会员',
                        `value` INT NOT NULL DEFAULT 0 COMMENT '额度条数 或 会员天数',
                        `status` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0未使用 1已使用',
                        `batch_no` VARCHAR(32) NOT NULL DEFAULT '',
                        `used_by` INT UNSIGNED NOT NULL DEFAULT 0,
                        `used_at` DATETIME NULL,
                        `created_at` DATETIME NOT NULL,
                        PRIMARY KEY (`id`),
                        UNIQUE KEY `uniq_card_code` (`code`),
                        KEY `idx_card_status` (`status`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='卡密'",
                ],
            ],
        ],

        /* ---------- v7：VIP 无限额度 + 后台管理员角色 ---------- */
        7 => [
            'title'   => '用户表增加无限额度标记与管理员角色',
            'columns' => [
                ['hl_users', 'quota_unlimited', 'INTEGER NOT NULL DEFAULT 0', 'TINYINT(1) NOT NULL DEFAULT 0'],
                ['hl_users', 'is_admin', 'INTEGER NOT NULL DEFAULT 0', 'TINYINT(1) NOT NULL DEFAULT 0'],
            ],
        ],

        /* ---------- v8：链接失效检测 ---------- */
        8 => [
            'title'   => '资源表增加失效检测字段 check_state / check_msg / check_at',
            'columns' => [
                // check_state：0 未检测 / 1 正常 / 2 已失效 / 3 无法确认
                ['hl_resources', 'check_state', 'INTEGER NOT NULL DEFAULT 0', 'TINYINT(1) NOT NULL DEFAULT 0'],
                ['hl_resources', 'check_msg', "TEXT NOT NULL DEFAULT ''", "VARCHAR(255) NOT NULL DEFAULT ''"],
                ['hl_resources', 'check_at', 'TEXT NULL', 'DATETIME NULL'],
            ],
        ],
    ];
}

/** 最新版本号 */
function hl_latest_version(): int
{
    $keys = array_keys(hl_migrations());
    return (int) max($keys);
}

/** 全部建表语句（首次安装用） */
function schema_statements(string $driver): array
{
    $out = [];
    foreach (hl_migrations() as $m) {
        foreach (($m['sql'][$driver] ?? []) as $sql) {
            $out[] = $sql;
        }
    }
    return $out;
}

/** 字段不存在时补上 */
function ensure_column(PDO $pdo, string $driver, string $table, string $column, string $definition): void
{
    if ($driver === 'sqlite') {
        $cols = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cols as $c) {
            if (strcasecmp((string) $c['name'], $column) === 0) {
                return;
            }
        }
        $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
        return;
    }

    $st = $pdo->query('SHOW COLUMNS FROM `' . $table . '` LIKE ' . $pdo->quote($column));
    if ($st && $st->fetch()) {
        return;
    }
    $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
}

/* ---------------- 版本读写（直接用 PDO，避免 settings 缓存干扰） ---------------- */

function hl_db_version(PDO $pdo): int
{
    try {
        $v = $pdo->query("SELECT v FROM hl_settings WHERE k = 'db_version'")->fetchColumn();
        return $v === false ? 0 : (int) $v;
    } catch (Throwable $e) {
        return 0;
    }
}

function hl_set_db_version(PDO $pdo, int $version): void
{
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM hl_settings WHERE k = ?');
        $st->execute(['db_version']);
        if ((int) $st->fetchColumn() > 0) {
            $pdo->prepare('UPDATE hl_settings SET v = ? WHERE k = ?')->execute([(string) $version, 'db_version']);
        } else {
            $pdo->prepare('INSERT INTO hl_settings (k, v) VALUES (?, ?)')->execute(['db_version', (string) $version]);
        }
    } catch (Throwable $e) {
        // 忽略
    }
}

function hl_code_version(PDO $pdo): string
{
    try {
        $v = $pdo->query("SELECT v FROM hl_settings WHERE k = 'code_version'")->fetchColumn();
        return $v === false ? '' : (string) $v;
    } catch (Throwable $e) {
        return '';
    }
}

function hl_set_code_version(PDO $pdo, string $version): void
{
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM hl_settings WHERE k = ?');
        $st->execute(['code_version']);
        if ((int) $st->fetchColumn() > 0) {
            $pdo->prepare('UPDATE hl_settings SET v = ? WHERE k = ?')->execute([$version, 'code_version']);
        } else {
            $pdo->prepare('INSERT INTO hl_settings (k, v) VALUES (?, ?)')->execute(['code_version', $version]);
        }
    } catch (Throwable $e) {
        // 忽略
    }
}

/**
 * 执行所有未应用的迁移
 *
 * @return array{applied:array<int,string>,from:int,to:int,errors:array<int,string>}
 */
function run_migrations(PDO $pdo, string $driver, bool $force = false): array
{
    $from    = hl_db_version($pdo);
    $applied = [];
    $errors  = [];

    foreach (hl_migrations() as $version => $m) {
        if (!$force && $version <= $from) {
            continue;
        }
        try {
            foreach (($m['sql'][$driver] ?? []) as $sql) {
                $pdo->exec($sql);
            }
            foreach (($m['columns'] ?? []) as $col) {
                // [表, 字段, sqlite 定义, mysql 定义]
                $def = $driver === 'sqlite' ? $col[2] : $col[3];
                ensure_column($pdo, $driver, $col[0], $col[1], $def);
            }
            hl_set_db_version($pdo, (int) $version);
            $applied[] = 'v' . $version . ' ' . $m['title'];
        } catch (Throwable $e) {
            $errors[] = 'v' . $version . ' ' . $e->getMessage();
            error_log('[HL][migrate] v' . $version . ' ' . $e->getMessage());
            // 出错即停止，避免后续迁移建立在错误结构上
            break;
        }
    }

    $to = hl_db_version($pdo);

    // 结构已到最新 → 记录代码版本，用于「换包后强制升级」判断
    if (!$errors && $to >= hl_latest_version() && defined('HL_VERSION')) {
        hl_set_code_version($pdo, HL_VERSION);
    }

    return [
        'applied' => $applied,
        'from'    => $from,
        'to'      => $to,
        'errors'  => $errors,
    ];
}

/** 是否落后于代码版本 */
function hl_need_upgrade(): bool
{
    try {
        return hl_db_version(db()) < hl_latest_version();
    } catch (Throwable $e) {
        return false;
    }
}
