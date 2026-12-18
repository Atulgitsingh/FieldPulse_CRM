<?php
/** Normalises text for loose comparison (case, spaces and punctuation ignored). */
function norm_text(string $s): string { return preg_replace('/[^a-z0-9]/', '', strtolower($s)); }

/** Distance in metres between two GPS points (haversine). */
function gps_distance_m(float $lat1, float $lng1, float $lat2, float $lng2): float {
    $r = 6371000; $p1 = deg2rad($lat1); $p2 = deg2rad($lat2);
    $a = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;
    return 2 * $r * asin(min(1, sqrt($a)));
}

/**
 * Finds earlier leads of the SAME business at the SAME place.
 * A lead is a duplicate only when BOTH are true:
 *   1) the business name is the same (case, spaces and punctuation ignored), and
 *   2) the place is the same: same address text, OR the GPS points are within DUP_GPS_RADIUS_M metres.
 * Mobile number and person name are deliberately NOT used: different firms can share a SIM / number.
 * Returns up to 3 matches (newest first) with follow-up statistics, or [] for a genuinely new business.
 */
const DUP_GPS_RADIUS_M = 100;
function find_previous_leads(PDO $pdo, string $business, string $address, $lat = null, $lng = null): array {
    $nb = norm_text($business); $na = norm_text($address);
    if ($nb === '') return [];
    $hasGps = $lat !== null && $lat !== '' && $lng !== null && $lng !== '' && is_numeric($lat) && is_numeric($lng);
    $norm = fn(string $col) => "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE($col,',',''),' ',''),'.',''),'-',''),'/',''),'#',''))";
    $sql = "SELECT l.id,l.business_name,l.person_name,l.mobile,l.address,l.latitude,l.longitude,l.created_at,l.followup_date,l.status,u.name seller_name,
      (SELECT COUNT(*) FROM lead_activities a WHERE a.lead_id=l.id AND a.activity_type IN ('follow_up','call','whatsapp','email','message')) followups,
      (SELECT MAX(a.created_at) FROM lead_activities a WHERE a.lead_id=l.id AND a.activity_type IN ('follow_up','call','whatsapp','email','message')) last_followup
      FROM leads l JOIN users u ON u.id=l.seller_id WHERE " . $norm('l.business_name') . " = ? ORDER BY l.created_at DESC LIMIT 200";
    $q = $pdo->prepare($sql); $q->execute([$nb]);
    $out = [];
    foreach ($q->fetchAll() as $r) {
        $why = '';
        if ($na !== '' && norm_text((string)$r['address']) === $na) $why = 'same business + same address';
        elseif ($hasGps && $r['latitude'] !== null && $r['longitude'] !== null
            && gps_distance_m((float)$lat, (float)$lng, (float)$r['latitude'], (float)$r['longitude']) <= DUP_GPS_RADIUS_M) $why = 'same business + same place';
        if ($why === '') continue;
        $r['reason'] = $why; $out[] = $r;
        if (count($out) >= 3) break;
    }
    return $out;
}

/** Number for wa.me: digits only, with the default country code added to 10-digit local numbers. */
function wa_number(string $mobile, string $defaultCc = '91'): string {
    $d = preg_replace('/\D/', '', $mobile);
    $d = ltrim($d, '0');
    return strlen($d) === 10 ? $defaultCc . $d : $d;
}

/** Loads a lead the current user may access (admins can access every lead). */
function load_accessible_lead(PDO $pdo, int $id): ?array {
    $q = $pdo->prepare("SELECT * FROM leads WHERE id=?" . (is_admin() ? '' : ' AND seller_id=?'));
    $q->execute(is_admin() ? [$id] : [$id, current_user_id()]);
    $r = $q->fetch();
    return $r ?: null;
}
