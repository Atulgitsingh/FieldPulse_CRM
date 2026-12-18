<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/activity.php';
if (!empty($_SESSION['user']['id'])) log_user_event($pdo, (int)$_SESSION['user']['id'], 'logout');
$_SESSION = [];
session_destroy();
header('Location: login.php');
exit;
