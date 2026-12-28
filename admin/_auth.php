<?php
/**
 * 后台鉴权
 */
require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once __DIR__ . '/_layout.php';

/**
 * 自定义后台入口守卫
 *
 * 设置了 admin_alias 之后：
 *   - 通过 /别名/xxx.php 进来的请求，index.php 会定义 HL_ADMIN_ROUTED，放行；
 *   - 直接访问真实的 /admin/xxx.php，一律 404（彻底隐藏目录）。
 * 不依赖 session，避免会话丢失时误判 404。
 *
 * 必须放在 hl_guard_system() 之前：升级期间 /admin/xxx.php 也统一 404，
 * 不能 302 到 /别名/upgrade（既暴露了别名，也让 WAF 多一次无谓请求）。
 */
if (!defined('HL_ADMIN_ROUTED') && trim((string) setting('admin_alias', ''), '/ ') !== '') {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>404</title>'
        . '<div style="font-family:system-ui;max-width:520px;margin:120px auto;text-align:center;color:#888">'
        . '<h1 style="font-size:56px;margin:0">404</h1><p>页面不存在</p></div>';
    exit;
}

hl_guard_system();

function current_admin(): ?array
{
    static $admin = null;
    if ($admin !== null) {
        return $admin;
    }
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    $admin = db_row('SELECT * FROM hl_admins WHERE id = ?', [(int) $_SESSION['admin_id']]);
    return $admin ?: null;
}

function require_admin(): void
{
    if (!current_admin()) {
        header('Location: ' . admin_url('login.php'));
        exit;
    }
}
