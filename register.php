<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';
$accountType = 'member';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');

    if (!isset($_SESSION['csrf_token'])
        || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Session expired. Refresh the page and try again.';
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
$accountType = (string)($_POST['account_type'] ?? 'member');

        $businessName = trim((string)($_POST['business_name'] ?? ''));
        $registrationNumber = trim((string)($_POST['registration_number'] ?? ''));
        $businessType = trim((string)($_POST['business_type'] ?? ''));
        $businessAddress = trim((string)($_POST['business_address'] ?? ''));
        $businessPhone = trim((string)($_POST['business_phone'] ?? ''));
        $businessWebsite = trim((string)($_POST['business_website'] ?? ''));

        if (!in_array($accountType, ['member', 'business'], true)) {
            $error = 'Invalid account type selected.';
        } elseif (!preg_match('/\A[A-Za-z0-9_]{3,30}\z/', $username)) {
            $error = 'Username must be 3–30 letters, numbers or underscores.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 254) {
            $error = 'Enter a valid email address.';
        } elseif (strlen($password) < 12 || strlen($password) > 1024) {
            $error = 'Password must contain at least 12 characters.';
        } elseif ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } elseif ($accountType === 'business' && (
            $businessName === '' || strlen($businessName) > 200 ||
            $businessType === '' || strlen($businessType) > 100 ||
            $businessAddress === '' || strlen($businessAddress) > 500 ||
            $businessPhone === '' || strlen($businessPhone) > 40
        )) {
            $error = 'Complete the required business details.';
        } elseif ($accountType === 'business' &&
            $businessWebsite !== '' &&
            !filter_var($businessWebsite, FILTER_VALIDATE_URL)) {
            $error = 'Enter a valid business website address.';
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    'INSERT INTO users (username, email, password_hash, role)
                     VALUES (:username, :email, :password_hash, :role)'
                );

                $stmt->execute([
                    ':username' => $username,
                    ':email' => $email,
                    ':role' => $accountType,
                    ':password_hash' => password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    ),
                ]);

                if ($accountType === 'business') {
                    $profile = $pdo->prepare("
                        INSERT INTO business_profiles (
                            user_id, business_name, registration_number,
                            business_type, business_address, contact_phone,
                            website
                        ) VALUES (
                            :user_id, :business_name, :registration_number,
                            :business_type, :business_address, :contact_phone,
                            :website
                        )
                    ");

                    $profile->execute([
                        ':user_id' => (int)$pdo->lastInsertId(),
                        ':business_name' => $businessName,
                        ':registration_number' => $registrationNumber ?: null,
                        ':business_type' => $businessType,
                        ':business_address' => $businessAddress,
                        ':contact_phone' => $businessPhone,
                        ':website' => $businessWebsite ?: null,
                    ]);
                }

                $pdo->commit();
                $success = $accountType === 'business'
                    ? 'Business account created. Verification is pending administrator review.'
                    : 'Account created. You can now sign in.';
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (str_contains(
                    strtolower($e->getMessage()),
                    'unique'
                )) {
                    $error = 'That username or email is already registered.';
                } else {
                    error_log('ECHO registration database error.');
                    $error = 'Registration is temporarily unavailable.';
                }
            }
        }
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Create an account — ECHO</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php">ECHO</a>
    <nav aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="login.php">Sign in</a>
    </nav>
</header>

<main class="hero">
    <p class="eyebrow">JOIN THE INVESTIGATION</p>
    <h1>Create your ECHO account</h1>
    <p>Build accountability through evidence, not influence.</p>

    <?php if ($error !== ''): ?>
        <p role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <p role="status"><?= e($success) ?></p>
        <p><a class="primary-link" href="login.php">Sign in</a></p>
    <?php else: ?>
        <form method="post" action="register.php"
              style="max-width:440px;margin:30px auto;text-align:left">
            <input type="hidden" name="csrf_token"
                   value="<?= e($_SESSION['csrf_token']) ?>">

            <label for="account_type">Account type</label>
            <select id="account_type" name="account_type" required
                    style="display:block;width:100%;padding:12px;margin:8px 0 18px">
                <option value="member" <?= $accountType === 'member' ? 'selected' : '' ?>>Member</option>
                <option value="business" <?= $accountType === 'business' ? 'selected' : '' ?>>Business</option>
            </select>
            <fieldset id="business-details" style="border:1px solid #ccd5df;padding:16px;margin:18px 0">
                <legend>Business details</legend>
                <p>Required only when registering as a Business. Verification is subject to administrator review.</p>

                <label for="business_name">Business name</label>
                <input id="business_name" name="business_name" maxlength="200"
                       style="display:block;width:100%;padding:12px;margin:8px 0 14px">

                <label for="registration_number">CAC registration number (if registered)</label>
                <input id="registration_number" name="registration_number" maxlength="100"
                       style="display:block;width:100%;padding:12px;margin:8px 0 14px">

                <label for="business_type">Business type</label>
                <input id="business_type" name="business_type" maxlength="100"
                       style="display:block;width:100%;padding:12px;margin:8px 0 14px">

                <label for="business_address">Business address</label>
                <textarea id="business_address" name="business_address" maxlength="500"
                          style="display:block;width:100%;padding:12px;margin:8px 0 14px"></textarea>

                <label for="business_phone">Business contact phone</label>
                <input id="business_phone" name="business_phone" maxlength="40"
                       style="display:block;width:100%;padding:12px;margin:8px 0 14px">

                <label for="business_website">Business website (optional)</label>
                <input id="business_website" name="business_website" type="url"
                       style="display:block;width:100%;padding:12px;margin:8px 0 14px">
            </fieldset>

            <p>Business registration is not business verification. Bounty participation requires administrator approval.</p>

            <label for="username">Username</label>
            <input id="username" name="username" required
                   minlength="3" maxlength="30"
                   pattern="[A-Za-z0-9_]{3,30}" autocomplete="username"
                   style="display:block;width:100%;padding:12px;margin:8px 0 18px">

            <label for="email">Email address</label>
            <input id="email" type="email" name="email" required
                   maxlength="254" autocomplete="email"
                   style="display:block;width:100%;padding:12px;margin:8px 0 18px">

            <label for="password">Password (at least 12 characters)</label>
            <input id="password" type="password" name="password" required
                   minlength="12" maxlength="1024"
                   autocomplete="new-password"
                   style="display:block;width:100%;padding:12px;margin:8px 0 18px">

            <label for="confirm_password">Confirm password</label>
            <input id="confirm_password" type="password"
                   name="confirm_password" required
                   minlength="12" maxlength="1024"
                   autocomplete="new-password"
                   style="display:block;width:100%;padding:12px;margin:8px 0 22px">

            <button class="primary-link" type="submit"
                    style="border:0;cursor:pointer">Create account</button>
        </form>
        <script>
        (function () {
            const type = document.getElementById('account_type');
            const panel = document.getElementById('business-details');
            const requiredFields = [
                'business_name', 'business_type',
                'business_address', 'business_phone'
            ];

            function updateBusinessFields() {
                const active = type.value === 'business';
                panel.hidden = !active;
                requiredFields.forEach(function (id) {
                    document.getElementById(id).required = active;
                });
            }

            type.addEventListener('change', updateBusinessFields);
            updateBusinessFields();
        })();
        </script>
        <p>Already registered? <a href="login.php">Sign in</a></p>
    <?php endif; ?>
</main>
</body>
</html>
