<?php
/** Animated stick-figure "door" button used for both LOG IN and LOG OUT (identical timing). */
function door_button(string $kind, string $label, string $extraClass = '', string $href = ''): void {
    $tag = $href !== '' ? 'a' : 'button';
    $attrs = $href !== '' ? 'href="' . htmlspecialchars($href, ENT_QUOTES) . '"' : 'type="button"';
    echo '<' . $tag . ' ' . $attrs . ' class="door-btn door-' . htmlspecialchars($kind) . ' ' . htmlspecialchars($extraClass) . '" data-door="' . htmlspecialchars($kind) . '" aria-label="' . htmlspecialchars($label) . '">'
       . '<span class="door-track" aria-hidden="true"><span class="door-line"></span>'
       . '<span class="stickman"><i class="part head"></i><i class="part body"></i><i class="part arm"></i><i class="part leg l1"></i><i class="part leg l2"></i></span>'
       . '<span class="door"><span class="door-frame"></span><span class="door-hole"></span><span class="door-eyes"><i></i><i></i></span></span></span>'
       . '<span class="door-label"><i class="dot"></i><b>' . htmlspecialchars($label) . '</b></span>'
       . '</' . $tag . '>';
}
