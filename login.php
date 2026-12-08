<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if (empty($_SESSION['login_csrf'])) {
    $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');

    if (!hash_equals($_SESSION['login_csrf'], $token)) {
        $error = 'Session expired. Refresh the page and try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        try {
            $stmt = $pdo->prepare(
                'SELECT id, username, password_hash, role, status
                 FROM users
                 WHERE username = :username
                 LIMIT 1'
            );
            $stmt->execute([':username' => $username]);
            $user = $stmt->fetch();

            if ($user
                && $user['status'] === 'active'
                && password_verify($password, $user['password_hash'])) {

                session_regenerate_id(true);

                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];

                unset($_SESSION['login_csrf']);

                header('Location: index.php');
                exit;
            }

            $error = 'Invalid username or password.';
        } catch (PDOException $e) {
            error_log('ECHO login database error.');
            $error = 'Sign-in is temporarily unavailable.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in — ECHO</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php">ECHO</a>
    <nav aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="register.php">Create account</a>
    </nav>
</header>

<main class="hero">
    <p class="eyebrow">EVIDENCE OVER INFLUENCE</p>
    <h1>Sign in to ECHO</h1>
    <p>Continue your work in public-interest investigations.</p>

    <?php if ($error !== ''): ?>
        <p role="alert"><?= htmlspecialchars(
            $error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'
        ) ?></p>
    <?php endif; ?>

    <form method="post" action="login.php"
          style="max-width:440px;margin:30px auto;text-align:left">
        <input type="hidden" name="csrf_token"
               value="<?= htmlspecialchars(
                   $_SESSION['login_csrf'],
                   ENT_QUOTES | ENT_SUBSTITUTE,
                   'UTF-8'
               ) ?>">

        <label for="username">Username</label>
        <input id="username" name="username" required
               maxlength="30" autocomplete="username"
               style="display:block;width:100%;padding:12px;margin:8px 0 20px">

        <label for="password">Password</label>
        <input id="password" type="password" name="password" required
               maxlength="1024" autocomplete="current-password"
               style="display:block;width:100%;padding:12px;margin:8px 0 24px">

        <button class="primary-link" type="submit"
                style="border:0;cursor:pointer">Sign in</button>
    </form>

    <p>New to ECHO? <a href="register.php">Create an account</a></p>
</main>
</body>
</html>
