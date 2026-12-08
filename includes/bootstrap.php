<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS'])
            && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
        'path' => '/',
    ]);

    session_start();
}

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

$dbPath = dirname(__DIR__) . '/data/echo.sqlite3';

if (!is_file($dbPath)) {
    http_response_code(500);
    exit('ECHO database is not available.');
}

try {
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');
} catch (PDOException $e) {
    error_log('ECHO database connection failed.');
    http_response_code(500);
    exit('ECHO is temporarily unavailable.');
}

// Revalidate every authenticated session against the current account status.
if (isset($_SESSION['user_id'])) {
    try {
        $sessionAccessStmt = $pdo->prepare(
            "SELECT username, role, status FROM users WHERE id = ? LIMIT 1"
        );
        $sessionAccessStmt->execute([(int)$_SESSION['user_id']]);
        $sessionAccount = $sessionAccessStmt->fetch(PDO::FETCH_ASSOC);

        if (!$sessionAccount || $sessionAccount['status'] !== 'active') {
            unset(
                $_SESSION['user_id'],
                $_SESSION['username'],
                $_SESSION['role']
            );
            session_regenerate_id(true);
        } else {
            $_SESSION['username'] = $sessionAccount['username'];
            $_SESSION['role'] = $sessionAccount['role'];
        }
    } catch (PDOException $e) {
        error_log('ECHO account access check failed.');
        unset(
            $_SESSION['user_id'],
            $_SESSION['username'],
            $_SESSION['role']
        );
        session_regenerate_id(true);
    }
}
