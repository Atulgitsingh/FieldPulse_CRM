<?php
// Legacy link: the message composer now handles WhatsApp and email.
header('Location: compose.php?lead_id=' . (int)($_GET['lead_id'] ?? 0)); exit;
