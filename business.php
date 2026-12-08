<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

function business_escape($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$cases = [];
$pageError = '';

try {
    $stmt = $pdo->prepare("
        SELECT id, title, claim_text, created_at
        FROM intel_claims
        WHERE status = 'open'
        ORDER BY created_at DESC, id DESC
    ");
    $stmt->execute();
    $cases = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $pageError = 'Investigation opportunities are temporarily unavailable.';
}

$loggedIn = isset($_SESSION['user_id']);
$role = (string)($_SESSION['role'] ?? '');
$isBusiness = $loggedIn && $role === 'business';
$isAdmin = $loggedIn && $role === 'admin';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Business &amp; Bounties | ECHO</title>
<style>
*{box-sizing:border-box}
body{margin:0;background:#f4f7f5;color:#20332b;font-family:Arial,sans-serif;line-height:1.6}
header{background:#142d25;color:white;padding:18px 5%;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px}
header a{color:white;text-decoration:none;margin-right:14px}
.brand{font-size:25px;font-weight:bold;letter-spacing:2px}
main{max-width:1050px;margin:30px auto;padding:0 18px}
.hero{background:#245b45;color:white;padding:30px;border-radius:12px}
.hero h1{margin-top:0}
.panel,.case{background:white;border:1px solid #d5dfd9;border-radius:10px;padding:20px;margin:18px 0}
.case h3{margin-top:0;color:#245b45}
.status{display:inline-block;background:#e4f1e9;color:#245b45;padding:4px 10px;border-radius:20px;font-size:13px}
.notice{background:#fff7df;border-left:4px solid #d39b22;padding:14px;margin:18px 0}
a.action{display:inline-block;background:#245b45;color:white;padding:10px 16px;border-radius:6px;text-decoration:none;margin:5px 8px 5px 0}
footer{text-align:center;padding:25px;color:#65736b}
</style>
</head>
<body>
<header>
    <a class="brand" href="index.php">ECHO</a>
    <nav>
        <a href="index.php">Home</a>
        <a href="intelligence.php">Intelligence</a>
        <a href="investigations.php">Investigation Centre</a>
        <a href="business.php">Business &amp; Bounties</a>
        <?php if ($loggedIn): ?>
            <a href="logout.php">Sign out</a>
        <?php else: ?>
            <a href="login.php">Sign in</a>
        <?php endif; ?>
    </nav>
</header>

<main>
<section class="hero">
    <h1>Business &amp; Bounties</h1>
    <p>Support independent investigations. Encourage responsible evidence gathering. Promote accountability.</p>
    <p><strong>EVIDENCE. TRUTH. ACCOUNTABILITY.</strong></p>
</section>

<section class="panel">
    <h2>Welcome to ECHO's Business Centre</h2>
    <p><a class="action" href="bounty-policy.php">Read Bounty Rules &amp; Reward Policy</a></p>
    <p>Businesses and sponsors can support investigations through transparent, accountable bounty arrangements.</p>

    <?php if (!$loggedIn): ?>
        <p>Sign in to access your account or register to participate as a business.</p>
        <a class="action" href="register.php">Create an account</a>
        <a class="action" href="login.php">Sign in</a>
    <?php elseif ($isBusiness): ?>
        <p>Your account is registered with the business role.</p>
        <span class="status">Business account</span>
    <?php elseif ($isAdmin): ?>
        <p>You are viewing this page as an administrator.</p>
    <?php else: ?>
        <p>You are signed in as a member. Business participation requires a business account.</p>
    <?php endif; ?>
</section>

<section>
    <h2>Open Investigation Opportunities</h2>
    <p>These are current open investigations from ECHO's Investigation Centre.</p>

    <?php if ($pageError !== ''): ?>
        <div class="notice"><?= business_escape($pageError) ?></div>
    <?php elseif (!$cases): ?>
        <div class="panel">
            <p>There are currently no open investigation opportunities.</p>
        </div>
    <?php else: ?>
        <?php foreach ($cases as $case): ?>
            <article class="case">
                <span class="status">Open investigation</span>
                <h3><?= business_escape($case['title']) ?></h3>
                <p><?= nl2br(business_escape($case['claim_text'])) ?></p>
                <p>
                    <a class="action" href="investigations.php#case-<?= (int)$case['id'] ?>">
                        View investigation
                    </a>
                </p>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>

<section class="panel">
    <h2>Our Sponsorship Principles</h2>
    <ul>
        <li>Bounty proposals must be transparent and subject to approval.</li>
        <li>Rewards must be properly authorised and recorded.</li>
        <li>Sponsors cannot dictate investigation findings.</li>
        <li>Payment does not guarantee a particular conclusion.</li>
        <li>Evidence review and final findings remain independent.</li>
    </ul>
</section>
</main>

<footer>
    <p>Evidence over influence. Accountability at every stage.</p>
</footer>
</body>
</html>
