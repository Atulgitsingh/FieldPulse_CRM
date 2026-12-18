<?php
/*
 * Activity helpers: every action is stored in MySQL and also appended to a
 * personal log file for the user who did it (logs/user_<id>.log).
 */

function user_log_path(int $userId): string {
    $dir = __DIR__ . '/../logs';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    // File names include a secret suffix so they cannot be guessed even if the web server ignores logs/.htaccess.
    $keyFile = $dir . '/.key';
    if (!is_file($keyFile)) @file_put_contents($keyFile, bin2hex(random_bytes(16)));
    $key = is_file($keyFile) ? trim((string)file_get_contents($keyFile)) : 'fallback';
    return $dir . '/user_' . $userId . '_' . substr(hash_hmac('sha256', (string)$userId, $key), 0, 16) . '.log';
}

function user_log_write(int $userId, string $line): void {
    $line = preg_replace('/\s+/', ' ', trim($line));
    @file_put_contents(user_log_path($userId), '[' . date('Y-m-d H:i:s') . '] ' . $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

/** Records a lead activity (message sent, call, status change...) in the database and the user's log file. */
function log_activity(PDO $pdo, int $leadId, int $userId, string $type, ?string $text, string $summary = ''): void {
    $ins = $pdo->prepare("INSERT INTO lead_activities(lead_id,user_id,activity_type,message_text) VALUES(?,?,?,?)");
    $ins->execute([$leadId, $userId, $type, $text !== null && $text !== '' ? $text : null]);
    $who = $summary !== '' ? $summary : ('lead #' . $leadId);
    user_log_write($userId, strtoupper($type) . ' | ' . $who . ($text ? ' | ' . mb_substr($text, 0, 300) : ''));
}

/** Records a login or logout. */
function log_user_event(PDO $pdo, int $userId, string $event): void {
    try {
        $ins = $pdo->prepare("INSERT INTO user_events(user_id,event_type,ip_address) VALUES(?,?,?)");
        $ins->execute([$userId, $event, substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    } catch (PDOException $e) { error_log('FieldPulse user event failed: ' . $e->getMessage()); }
    user_log_write($userId, strtoupper($event));
}

/** Human label + icon for an activity type. */
function activity_label(string $type): array {
    return [
        'whatsapp' => ['WhatsApp message', '💬', 'wa'],
        'email' => ['Email', '✉️', 'mail'],
        'call' => ['Call', '📞', 'call'],
        'follow_up' => ['Follow-up', '↻', 'fu'],
        'message' => ['Message record', '📝', 'msg'],
        'note' => ['Note', '🗒️', 'note'],
        'status_change' => ['Status change', '◉', 'status'],
        'login' => ['Logged in', '🔓', 'login'],
        'logout' => ['Logged out', '🔒', 'logout'],
        'lead_created' => ['New lead created', '➕', 'lead'],
    ][$type] ?? [ucwords(str_replace('_', ' ', $type)), '•', 'note'];
}

/**
 * Full activity history as spreadsheet rows (newest first).
 * $userId = one user, or null for every user (admin export).
 */
function collect_log_rows(PDO $pdo, ?int $userId): array {
    $w = $userId ? ' WHERE %s=?' : ''; $p = $userId ? [$userId] : [];
    $rows = [];
    $q = $pdo->prepare("SELECT a.created_at,u.name uname,u.username,u.role,a.activity_type type,a.message_text,l.business_name,l.person_name,l.mobile,l.address
        FROM lead_activities a JOIN users u ON u.id=a.user_id JOIN leads l ON l.id=a.lead_id" . sprintf($w, 'a.user_id'));
    $q->execute($p);
    foreach ($q->fetchAll() as $r) $rows[] = $r;
    $q = $pdo->prepare("SELECT e.created_at,u.name uname,u.username,u.role,e.event_type type,e.ip_address message_text,'' business_name,'' person_name,'' mobile,'' address
        FROM user_events e JOIN users u ON u.id=e.user_id" . sprintf($w, 'e.user_id'));
    $q->execute($p);
    foreach ($q->fetchAll() as $r) { $r['message_text'] = $r['message_text'] ? 'IP ' . $r['message_text'] : ''; $rows[] = $r; }
    $q = $pdo->prepare("SELECT l.created_at,u.name uname,u.username,u.role,'lead_created' type,l.notes message_text,l.business_name,l.person_name,l.mobile,l.address
        FROM leads l JOIN users u ON u.id=l.seller_id" . sprintf($w, 'l.seller_id'));
    $q->execute($p);
    foreach ($q->fetchAll() as $r) $rows[] = $r;
    usort($rows, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
    return $rows;
}

/** Builds the Excel log file for one user (or everyone when $userId is null). */
function build_log_xlsx(PDO $pdo, ?int $userId): string {
    require_once __DIR__ . '/xlsx.php';
    $out = [];
    foreach (collect_log_rows($pdo, $userId) as $r) {
        $ts = strtotime($r['created_at']);
        $out[] = [date('d-m-Y', $ts), date('h:i:s A', $ts), $r['uname'], $r['username'], ucfirst($r['role']), activity_label($r['type'])[0],
                  $r['business_name'], $r['person_name'], $r['mobile'], $r['address'], (string)$r['message_text']];
    }
    return xlsx_build([[
        'name' => 'Activity Log',
        'headers' => ['Date', 'Time', 'User', 'Username', 'Role', 'Activity', 'Business', 'Person', 'Mobile', 'Address', 'Details / Message'],
        'widths' => [12, 12, 18, 16, 9, 18, 26, 20, 14, 38, 60],
        'rows' => $out,
    ]]);
}
