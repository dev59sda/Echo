<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';

$publicClaims = $pdo->query(
    "SELECT id, title, claim_text, source_url, context, created_at
     FROM intel_claims
     WHERE status = 'open'
     ORDER BY CASE WHEN origin = 'member' THEN 0 ELSE 1 END,
              created_at DESC
     LIMIT 3"
)->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#10243a">
    <title>ECHO — Evidence. Truth. Accountability.</title>
    
<link rel="stylesheet" href="assets/style.css">
<style>
.public-claims{max-width:960px;margin:28px auto;padding:22px 16px}
.public-claim{border:1px solid #ccd5df;border-radius:10px;padding:18px;margin:16px 0;overflow-wrap:anywhere}
.public-claim h3{margin-top:8px}
.public-claim a{font-weight:bold}
</style>
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php">ECHO</a>
    <nav aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="intelligence.php">Intelligence</a>
        <a href="investigations.php">Investigation Centre</a>
        <a href="business.php">Business &amp; Bounties</a>
        <?php if (isset($_SESSION['user_id'])): ?>
            <span>Welcome, <?= htmlspecialchars(
                (string)$_SESSION['username'],
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            ) ?></span>
            <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
                <a href="admin/index.php">Administrator Dashboard</a>
            <?php endif; ?>
            <a href="logout.php">Sign out</a>
        <?php else: ?>
            <a href="login.php">Sign in</a>
            <a href="register.php">Create account</a>
        <?php endif; ?>
    </nav>
</header>

<main>
    <section class="hero">
        <p class="eyebrow">EVIDENCE. TRUTH. ACCOUNTABILITY.</p>
        <h1>Truth must stand on evidence.</h1>
        <p>
            A public-interest investigation platform where claims are
            examined, evidence is assessed, and credible findings
            can earn approved rewards.
        </p>
        <a class="primary-link" href="login.php">Enter ECHO</a>
    </section>

    
    <section class="public-claims" aria-labelledby="public-claims-title">
        <h2 id="public-claims-title">PUBLICLY PUBLISHED CLAIMS</h2>
        <p>These investigations are open for evidence and public scrutiny.
        An allegation is not proof; conclusions must be based on evidence.</p>

        <?php if (!$publicClaims): ?>
            <p>No investigations have been published yet.</p>
        <?php else: ?>
            <?php foreach ($publicClaims as $claim): ?>
                <article class="public-claim">
                    <p><strong>Open investigation #<?= (int)$claim['id'] ?></strong></p>
                    <h3><?= htmlspecialchars(
                        (string)$claim['title'],
                        ENT_QUOTES | ENT_SUBSTITUTE,
                        'UTF-8'
                    ) ?></h3>

                    <p><?= nl2br(htmlspecialchars(
                        (string)$claim['claim_text'],
                        ENT_QUOTES | ENT_SUBSTITUTE,
                        'UTF-8'
                    )) ?></p>

                    <?php if (trim((string)$claim['context']) !== ''): ?>
                        <p><strong>Context:</strong>
                        <?= nl2br(htmlspecialchars(
                            (string)$claim['context'],
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        )) ?></p>
                    <?php endif; ?>

                    <?php if (trim((string)$claim['source_url']) !== ''): ?>
                        <p><strong>Submitted source:</strong>
                        <?= htmlspecialchars(
                            (string)$claim['source_url'],
                            ENT_QUOTES | ENT_SUBSTITUTE,
                            'UTF-8'
                        ) ?></p>
                    <?php endif; ?>

                    <p><a href="investigations.php#case-<?= (int)$claim['id'] ?>">View this investigation</a></p>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

<section class="features">
        <article>
            <h2>ECHO Intelligence</h2>
            <p>Discover trending issues and claims that need investigation.</p>
        </article>
        <article>
            <h2>Investigation Arena</h2>
            <p>Examine clues, solve mysteries, and test conclusions against evidence.</p>
        </article>
        <article>
            <h2>Business &amp; Bounties</h2>
            <p>Propose investigations and offer rewards through an approval process.</p>
        </article>
        <article>
            <h2>Independent Review</h2>
            <p>Assess evidence independently. Sponsors cannot dictate findings.</p>
        </article>
    </section>
</main>

<footer>
    <p>Evidence over influence. Accountability at every stage.</p>
</footer>
</body>
</html>
