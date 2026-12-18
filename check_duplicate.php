<?php
require_once 'config/database.php'; require_once 'includes/auth.php'; require_once 'includes/leads.php'; require_login();
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"error":"Method not allowed"}'; exit; }
if (!verify_csrf()) { http_response_code(403); echo '{"error":"Invalid token"}'; exit; }
$business = trim($_POST['business_name'] ?? ''); $address = trim($_POST['address'] ?? '');
$rows = find_previous_leads($pdo, $business, $address, $_POST['latitude'] ?? null, $_POST['longitude'] ?? null);
$out = [];
foreach ($rows as $r) {
    $out[] = [
        'business' => $r['business_name'], 'person' => $r['person_name'], 'mobile' => $r['mobile'], 'reason' => $r['reason'],
        'saved_by' => $r['seller_name'], 'saved_on' => date('d M Y', strtotime($r['created_at'])),
        'followups' => (int)$r['followups'],
        'last_followup' => $r['last_followup'] ? date('d M Y, h:i A', strtotime($r['last_followup'])) : null,
        'status' => ucfirst(str_replace('_', ' ', $r['status'])),
    ];
}
echo json_encode(['found' => count($out) > 0, 'matches' => $out]);
