<?php
// Small view helpers for animated widgets (gauge ring, sparkline, week counts).

/** Leads created per day for the last 7 days (oldest first). */
function ui_week_counts(PDO $pdo, ?int $sellerId = null): array {
    $sql = "SELECT DATE(created_at) d, COUNT(*) c FROM leads WHERE created_at >= (CURDATE() - INTERVAL 6 DAY)" . ($sellerId ? " AND seller_id=?" : "") . " GROUP BY DATE(created_at)";
    $q = $pdo->prepare($sql); $q->execute($sellerId ? [$sellerId] : []);
    $map = []; foreach ($q->fetchAll() as $r) $map[$r['d']] = (int)$r['c'];
    $out = [];
    for ($i = 6; $i >= 0; $i--) { $d = date('Y-m-d', strtotime("-$i day")); $out[] = ['label' => date('D', strtotime($d)), 'v' => $map[$d] ?? 0]; }
    return $out;
}

/** Gauge ring that fills up and counts to $pct on page open. */
function ui_ring(int $pct, string $label, string $sub = ''): string {
    $pct = max(0, min(100, $pct));
    return '<div class="ring-wrap"><svg class="ring" viewBox="0 0 120 120" aria-hidden="true"><defs><linearGradient id="rg' . $pct . 'x" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#4f46e5"/><stop offset="1" stop-color="#0d9488"/></linearGradient></defs>'
        . '<circle class="ring-bg" cx="60" cy="60" r="52"/><circle class="ring-fg" cx="60" cy="60" r="52" stroke="url(#rg' . $pct . 'x)" style="--p:' . $pct . '" data-pct="' . $pct . '"/></svg>'
        . '<div class="ring-num"><strong data-count="' . $pct . '" data-suffix="%">0%</strong></div></div>'
        . '<div class="ring-copy"><b>' . htmlspecialchars($label) . '</b><span>' . htmlspecialchars($sub) . '</span></div>';
}

/** Line chart that draws itself. */
function ui_spark(array $days): string {
    $w = 320; $h = 96; $pad = 10; $n = count($days);
    $max = max(1, max(array_column($days, 'v')));
    $pts = [];
    foreach ($days as $i => $d) { $pts[] = [round($pad + ($w - 2 * $pad) * $i / max(1, $n - 1), 1), round($h - $pad - ($h - 2 * $pad) * $d['v'] / $max, 1)]; }
    $line = ''; foreach ($pts as $i => $p) { $line .= ($i ? ' L' : 'M') . $p[0] . ' ' . $p[1]; }
    $area = $line . ' L' . end($pts)[0] . ' ' . ($h - 2) . ' L' . $pts[0][0] . ' ' . ($h - 2) . ' Z';
    $last = end($pts);
    $svg = '<svg class="spark" viewBox="0 0 ' . $w . ' ' . $h . '" aria-hidden="true"><defs><linearGradient id="sg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#4f46e5" stop-opacity=".22"/><stop offset="1" stop-color="#4f46e5" stop-opacity="0"/></linearGradient></defs>'
        . '<path class="spark-area" d="' . $area . '" fill="url(#sg)"/><path class="spark-line" pathLength="1" d="' . $line . '"/></svg>'
        . '<span class="spark-dot" style="left:' . round($last[0] / $w * 100, 2) . '%;top:' . round($last[1] / $h * 100, 2) . '%"></span>';
    $labels = ''; foreach ($days as $d) $labels .= '<span>' . htmlspecialchars($d['label']) . '</span>';
    return '<div class="spark-box">' . $svg . '</div><div class="spark-days">' . $labels . '</div>';
}
