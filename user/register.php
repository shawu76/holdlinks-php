<?php
/**
 * 注册已合并到 login.php（一体化登录/注册页），此文件仅做跳转以兼容旧链接
 */
require __DIR__ . '/_auth.php';

$q = [];
if (!empty($_GET['ref'])) {
    $q['ref'] = (string) $_GET['ref'];
}
$q['tab'] = 'register';

header('Location: login.php?' . http_build_query($q), true, 301);
exit;
