<?php
$uri  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . $uri;
if ($uri !== '/' && file_exists($file)) { return false; }
if (preg_match('#^/api/([a-z]+)?/?$#', $uri, $m)) { $_GET['action'] = $m[1] ?? ''; require __DIR__ . '/api.php'; return true; }
if (is_dir($file) && file_exists(rtrim($file,'/') . '/index.php')) { $_SERVER['SCRIPT_NAME'] = rtrim($uri,'/') . '/index.php'; require rtrim($file,'/') . '/index.php'; return true; }
require __DIR__ . '/index.php';
