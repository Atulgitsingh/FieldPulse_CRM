<?php
declare(strict_types=1);
require_once 'config/database.php'; require_once 'includes/auth.php'; require_once 'includes/activity.php'; require_login();

// Users can export only their own log. Admins can export any user's log, or everybody's (?user=all).
$slug = 'my';
if (is_admin()) {
    $u = $_GET['user'] ?? '';
    if ($u === 'all') { $target = null; $slug = 'all_users'; }
    else {
        $q = $pdo->prepare("SELECT id,username FROM users WHERE id=?"); $q->execute([(int)$u]); $row = $q->fetch();
        if (!$row) { http_response_code(404); exit('User not found'); }
        $target = (int)$row['id']; $slug = preg_replace('/[^a-z0-9_-]/i', '', $row['username']);
    }
} else {
    $target = current_user_id(); $slug = preg_replace('/[^a-z0-9_-]/i', '', (string)($_SESSION['user']['name'] ?? 'my')) ?: 'my';
}
$data = build_log_xlsx($pdo, $target);
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="activity_log_' . $slug . '_' . date('Y-m-d') . '.xlsx"');
header('Content-Length: ' . strlen($data));
header('Cache-Control: no-store');
echo $data;
