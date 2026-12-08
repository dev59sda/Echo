<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$adminStmt = $pdo->prepare(
    "SELECT role, status FROM users WHERE id = ? LIMIT 1"
);
$adminStmt->execute([(int) $_SESSION['user_id']]);
$admin = $adminStmt->fetch(PDO::FETCH_ASSOC);

if (!$admin || $admin['role'] !== 'admin' || $admin['status'] !== 'active') {
    http_response_code(403);
    exit('Access denied. Active administrator access is required.');
}

function findings_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$findings = $pdo->query(
    "SELECT id, title, claim_text, outcome, conclusion,
            concluded_at, created_at, origin, source_url
     FROM intel_claims
     WHERE status = 'closed'
     ORDER BY concluded_at DESC, id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$counts = [
    'supported' => 0,
    'contradicted' => 0,
    'partly_supported' => 0,
    'inconclusive' => 0,
];

foreach ($findings as $finding) {
    $outcome = (string) ($finding['outcome'] ?? '');
    if (array_key_exists($outcome, $counts)) {
        $counts[$outcome]++;
    }
}

$outcomeLabels = [
    'supported' => 'Supported',
    'contradicted' => 'Contradicted',
    'partly_supported' => 'Partly supported',
    'inconclusive' => 'Inconclusive',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Official Findings | ECHO Administration</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .findings-wrap{max-width:1050px;margin:28px auto;padding:0 16px}
        .finding-card{border:1px solid #2b4058;border-radius:10px;padding:20px;margin:18px 0;background:#142338;overflow-wrap:anywhere}
        .finding-card h2{margin-top:0}
        .finding-meta{color:#b5c2d3;font-size:.92rem}
        .finding-section{margin-top:18px}
        .finding-label{font-weight:bold;color:#55d6a5}
        .finding-text{white-space:pre-wrap;line-height:1.65}
        .finding-summary{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:12px;margin:20px 0}
        .finding-stat{background:#142338;border:1px solid #2b4058;border-radius:9px;padding:15px}
        .finding-stat strong{display:block;font-size:1.5rem;margin-top:5px}
        .finding-empty{padding:20px;border:1px dashed #2b4058;border-radius:9px}
    </style>
</head>
<body>
<header>
    <nav>
        <a href="../index.php">ECHO</a>
        <a href="index.php">Dashboard</a>
        <a href="members.php">Members</a>
        <a href="investigations.php">Investigations</a>
        <a href="../intelligence.php">Intelligence</a>
        <a href="../logout.php">Sign out</a>
    </nav>
</header>

<main class="findings-wrap">
    <p class="finding-meta">EVIDENCE. TRUTH. ACCOUNTABILITY.</p>
    <h1>Official Findings Management</h1>
    <p>Private administrator record of concluded investigations and their recorded findings.</p>

    <div class="finding-summary">
        <div class="finding-stat">Total concluded investigations<strong><?= count($findings) ?></strong></div>
        <?php foreach ($outcomeLabels as $key => $label): ?>
            <div class="finding-stat"><?= findings_h($label) ?><strong><?= $counts[$key] ?></strong></div>
        <?php endforeach; ?>
    </div>

    <h2>Recorded Official Findings</h2>
    <?php if (!$findings): ?>
        <div class="finding-empty">
            <strong>No official findings recorded yet.</strong>
            <p>When an administrator concludes an investigation and records its finding, it will appear here.</p>
            <a href="investigations.php">Go to Investigation Management</a>
        </div>
    <?php else: ?>
        <?php foreach ($findings as $finding): ?>
            <article class="finding-card">
                <h2>#<?= (int) $finding['id'] ?> — <?= findings_h($finding['title']) ?></h2>
                <p class="finding-meta">
                    Origin: <?= findings_h($finding['origin']) ?>
                    · Created: <?= findings_h($finding['created_at']) ?>
                    · Concluded: <?= findings_h($finding['concluded_at'] ?: 'Date not recorded') ?>
                </p>

                <div class="finding-section">
                    <div class="finding-label">Claim investigated</div>
                    <div class="finding-text"><?= findings_h($finding['claim_text']) ?></div>
                </div>

                <div class="finding-section">
                    <div class="finding-label">Official finding</div>
                    <strong><?= findings_h($outcomeLabels[$finding['outcome']] ?? 'Not specified') ?></strong>
                </div>

                <div class="finding-section">
                    <div class="finding-label">Official conclusion and explanation</div>
                    <div class="finding-text"><?= findings_h($finding['conclusion'] ?: 'No explanation recorded.') ?></div>
                </div>

                <?php if (!empty($finding['source_url'])): ?>
                    <div class="finding-section">
                        <div class="finding-label">Submitted source</div>
                        <a href="<?= findings_h($finding['source_url']) ?>" target="_blank" rel="noopener noreferrer">View source</a>
                    </div>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>

    <p><a href="index.php">Return to Administrator Control Centre</a></p>
    <p class="finding-meta">ECHO Administration — Evidence over influence. Accountability at every stage.</p>
</main>
</body>
</html>
