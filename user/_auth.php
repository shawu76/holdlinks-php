<?php
/**
 * 前台用户中心 · 鉴权
 */
require_once dirname(__DIR__) . '/lib/bootstrap.php';
require_once __DIR__ . '/_layout.php';

hl_guard_system();

function current_user(): ?array
{
    static $u = null;
    if ($u !== null) {
        return $u;
    }
    if (empty($_SESSION['uid'])) {
        return null;
    }
    $u = db_row('SELECT * FROM hl_users WHERE id = ?', [(int) $_SESSION['uid']]);
    if (!$u || (int) $u['status'] !== 1) {
        unset($_SESSION['uid']);
        return null;
    }
    return $u;
}

function require_user(): array
{
    $u = current_user();
    if (!$u) {
        header('Location: ' . base_path() . '/user/login.php');
        exit;
    }
    return $u;
}

/** 校验分享链接是否属于受支持的网盘 */
function valid_share_url(string $url): bool
{
    return (bool) preg_match('#^https?://[\w.-]+\.(?:quark\.cn|baidu\.com|xunlei\.com)(?:[/?].*)?$#i', $url)
        || (bool) preg_match('#^https?://#i', $url);
}
