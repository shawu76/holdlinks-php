<?php
require __DIR__ . '/_auth.php';

unset($_SESSION['uid']);
session_regenerate_id(true);

header('Location: login.php');
exit;
