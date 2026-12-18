<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_once 'includes/leads.php'; require_once 'includes/activity.php'; require_once 'includes/mailer.php'; require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed'); }
require_csrf();
$lead = load_accessible_lead($pdo, (int)($_POST['lead_id'] ?? 0));
if (!$lead) { http_response_code(404); exit('Lead not found'); }
$channel = ($_POST['channel'] ?? '') === 'email' ? 'email' : 'whatsapp';
$message = trim(str_replace("\r\n", "\n", (string)($_POST['message'] ?? '')));
if ($message === '' || mb_strlen($message) > 4000) { http_response_code(400); exit('Please enter a message (up to 4000 characters).'); }
$summary = $lead['business_name'] . ' / ' . $lead['person_name'];

if ($channel === 'whatsapp') {
    log_activity($pdo, (int)$lead['id'], current_user_id(), 'whatsapp', 'WhatsApp to ' . $lead['person_name'] . ' (' . $lead['mobile'] . ")\n" . $message, $summary);
    header('Location: https://wa.me/' . wa_number($lead['mobile']) . '?text=' . rawurlencode($message)); exit;
}
$to = trim((string)($_POST['to_email'] ?? ''));
$subject = trim(preg_replace('/\s+/', ' ', (string)($_POST['subject'] ?? '')));
if (!filter_var($to, FILTER_VALIDATE_EMAIL) || strlen($to) > 190) { http_response_code(400); exit('Please enter a valid email address.'); }
if ($subject === '') $subject = 'Message from ' . $_SESSION['user']['name'];
// Real send: the server delivers the email itself (SMTP). Nothing is logged as "sent" unless the mail server accepted it.
$wantsJson = ($_POST['ajax'] ?? '') === '1';
$replyTo = (string)($_SESSION['user']['email'] ?? '');
[$ok, $err] = send_mail($to, $subject, $message, (string)$_SESSION['user']['name'], $replyTo);
if ($ok) {
    if (empty($lead['email'])) { $pdo->prepare("UPDATE leads SET email=? WHERE id=?")->execute([$to, $lead['id']]); }
    log_activity($pdo, (int)$lead['id'], current_user_id(), 'email', 'Email to ' . $lead['person_name'] . ' <' . $to . ">\nSubject: " . $subject . "\n" . $message, $summary);
} else {
    user_log_write(current_user_id(), 'EMAIL FAILED | ' . $summary . ' | to ' . $to . ' | ' . $err);
}
if ($wantsJson) {
    header('Content-Type: application/json; charset=utf-8');
    if (!$ok) http_response_code(502);
    echo json_encode(['ok' => $ok, 'error' => $ok ? null : $err, 'to' => $to], JSON_UNESCAPED_UNICODE); exit;
}
if (!$ok) { http_response_code(502); exit('Email was NOT sent: ' . $err); }
header('Location: compose.php?lead_id=' . (int)$lead['id'] . '&sent=1'); exit;
