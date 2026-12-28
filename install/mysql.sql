-- ============================================================
--  网盘资源短链系统 · MySQL 建表脚本
--  代码版本 4.0.0 / 数据库结构 v5
--  本文件由 lib/migrate.php 的迁移清单自动生成，请勿手工改动
--  用法：phpMyAdmin 选中数据库后导入，或 mysql -u root -p 库名 < install/mysql.sql
--  说明：站点首次访问时也会自动建表，本文件仅供手动导入 / 备份结构
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- v1：初始化基础表（资源 / 管理员 / 设置 / 访问）
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `hl_resources` (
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
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hl_admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `last_login_at` DATETIME NULL,
  `last_login_ip` VARCHAR(45) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_username` (`username`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hl_settings` (
  `k` VARCHAR(64) NOT NULL,
  `v` TEXT NULL,
  PRIMARY KEY (`k`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hl_visits` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `resource_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `ip` VARCHAR(45) NOT NULL DEFAULT '',
  `ua` VARCHAR(255) NOT NULL DEFAULT '',
  `referer` VARCHAR(255) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_visits_res` (`resource_id`),
  KEY `idx_visits_time` (`created_at`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- v2：资源表增加归属字段 user_id（区分站长 / 用户创建）
-- ------------------------------------------------------------
-- 字段升级（老库执行）：
-- ALTER TABLE `hl_resources` ADD COLUMN `user_id` INT UNSIGNED NOT NULL DEFAULT 0;

-- ------------------------------------------------------------
-- v3：新增前台用户表 hl_users
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `hl_users` (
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
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='前台用户';

-- ------------------------------------------------------------
-- v4：用户表增加邀请字段 ref_code / ref_by
-- ------------------------------------------------------------
-- 字段升级（老库执行）：
-- ALTER TABLE `hl_users` ADD COLUMN `ref_code` VARCHAR(16) NOT NULL DEFAULT '';
-- 字段升级（老库执行）：
-- ALTER TABLE `hl_users` ADD COLUMN `ref_by` INT UNSIGNED NOT NULL DEFAULT 0;

-- ------------------------------------------------------------
-- v5：新增 API 调用日志表 hl_api_logs（频率限制用）
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `hl_api_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `action` VARCHAR(20) NOT NULL DEFAULT '',
  `ip` VARCHAR(45) NOT NULL DEFAULT '',
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_api_user` (`user_id`, `created_at`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='API 调用日志';

SET FOREIGN_KEY_CHECKS = 1;
