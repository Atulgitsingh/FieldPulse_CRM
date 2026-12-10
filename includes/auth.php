<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): bool {
    $token = $_POST['csrf_token'] ?? '';
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function require_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf()) {
        http_response_code(403);
        exit('Invalid or expired form token. Refresh the page and try again.');
    }
}

function require_login(): void {
    if (empty($_SESSION['user']) || !isset($_SESSION['user']['id'])) {
        header('Location: login.php');
        exit;
    }

    if (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        try {
            $stmt = $GLOBALS['pdo']->prepare('SELECT id, name, role, active FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([current_user_id()]);
            $account = $stmt->fetch();
            if (!$account || !(bool)$account['active']) {
                $_SESSION = [];
                session_destroy();
                header('Location: login.php');
                exit;
            }
            $_SESSION['user']['name'] = $account['name'];
            $_SESSION['user']['role'] = $account['role'];
        } catch (PDOException $e) {
            error_log('FieldPulse session account check failed: ' . $e->getMessage());
        }
    }
}

function is_admin(): bool { return ($_SESSION['user']['role'] ?? '') === 'admin'; }
function current_user_id(): int { return (int)($_SESSION['user']['id'] ?? 0); }
function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function require_admin(): void { require_login(); if (!is_admin()) { http_response_code(403); exit('Admin access only.'); } }
