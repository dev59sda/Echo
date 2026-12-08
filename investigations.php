<?php
require_once __DIR__ . '/includes/bootstrap.php';

function public_inv_h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function public_inv_source($url): string {
    $url = trim((string)$url);
    if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
        return '';
    }

    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return '';
    }

    return '<a href="' . public_inv_h($url) . '" target="_blank" rel="noopener noreferrer nofollow">View source</a>';
}

$openClaims = $pdo->query(
    "SELECT id, title, claim_text, source_url, context, created_at
     FROM intel_claims
     WHERE status = 'open'
     ORDER BY created_at DESC, id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$closedClaims = $pdo->query(
    "SELECT id, title, claim_text, source_url, context,
            outcome, conclusion, concluded_at, created_at
     FROM intel_claims
     WHERE status = 'closed'
     ORDER BY concluded_at DESC, id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$approvedEvidence = $pdo->query(
    "SELECT id, claim_id, contribution_type, content, source_url, created_at
     FROM intel_contributions
     WHERE status = 'approved'
     ORDER BY created_at ASC, id ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$evidenceByCase = [];
foreach ($approvedEvidence as $evidence) {
    $evidenceByCase[(int)$evidence['claim_id']][] = $evidence;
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
<title>ECHO Public Investigation Centre</title>
<link rel="stylesheet" href="assets/style.css">
<style>
.investigation-wrap{max-width:1100px;margin:0 auto;padding:24px 16px;color:var(--text,#f3f6fb)}
.inv-intro{margin:12px 0 26px;color:var(--muted,#b5c2d3);line-height:1.7}
.inv-nav{display:flex;flex-wrap:wrap;gap:16px;margin:18px 0 28px}
.inv-nav a,.inv-card a{color:var(--accent,#55d6a5)}
.inv-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin:22px 0}
.inv-stat,.inv-card{background:var(--surface,#142338);border:1px solid var(--border,#2b4058);border-radius:12px;padding:18px}
.inv-stat strong{display:block;font-size:1.8rem;margin-top:5px}
.inv-section{margin-top:34px}
.inv-card{margin:16px 0;overflow-wrap:anywhere}
.inv-card h3{margin-top:0}
.inv-muted{color:var(--muted,#b5c2d3);font-size:.92rem}
.inv-evidence{border-top:1px solid var(--border,#2b4058);margin-top:16px;padding-top:12px}
.inv-evidence-item{padding:12px 0;border-bottom:1px solid var(--border,#2b4058)}
.inv-evidence-item:last-child{border-bottom:0}
.inv-outcome{display:inline-block;padding:5px 10px;border:1px solid var(--border,#2b4058);border-radius:20px;margin-bottom:10px}
.inv-empty{padding:18px;border:1px dashed var(--border,#2b4058);border-radius:10px;color:var(--muted,#b5c2d3)}
.inv-card p{line-height:1.65}
</style>
</head>
<body>
<main class="investigation-wrap">
    <h1>ECHO Public Investigation Centre</h1>
    <p><strong>Evidence. Truth. Accountability.</strong></p>
    <p class="inv-intro">
        This is the public record of ECHO investigations. It presents active
        investigations, evidence approved for public viewing, and concluded
        investigations with their recorded findings. Publication of evidence
        does not, by itself, establish that a claim is true.
    </p>

    <nav class="inv-nav" aria-label="Main navigation">
        <a href="index.php">ECHO Home</a>
        <a href="intelligence.php">Intelligence and Contributions</a>
        <a href="login.php">Sign in</a>
    </nav>

    <div class="inv-stats">
        <div class="inv-stat">
            Active investigations
            <strong><?= count($openClaims) ?></strong>
        </div>
        <div class="inv-stat">
            Concluded investigations
            <strong><?= count($closedClaims) ?></strong>
        </div>
    </div>

    <section class="inv-section" id="evidence-transparency">
        <h2>Evidence Review and Transparency</h2>
        <article class="inv-card">
            <h3>Public evidence record</h3>
            <p><strong><?= count($approvedEvidence) ?></strong> evidence contributions approved for public viewing.</p>
            <p>Evidence submitted by members remains private until it has been reviewed and approved for publication.</p>
            <p>Only approved contributions appear in this public investigation centre. Pending, rejected, and requests for further information are not displayed here.</p>
            <p><strong>Important:</strong> Approval permits evidence to be examined publicly. It does not automatically establish that the evidence is accurate or that an allegation is true.</p>
            <p><a href="intelligence.php">Visit ECHO Intelligence to participate and contribute evidence</a></p>
        </article>
    </section>

    <section class="inv-section" id="active">
        <h2>Active Investigations</h2>
        <p class="inv-muted">These investigations are currently open for examination and evidence gathering.</p>

        <?php if (!$openClaims): ?>
            <div class="inv-empty">There are no active investigations at present.</div>
        <?php else: ?>
            <?php foreach ($openClaims as $claim): ?>
                <article class="inv-card" id="case-<?= (int)$claim['id'] ?>">
                    <p class="inv-muted">Case ECHO-<?= str_pad((string)$claim['id'], 5, '0', STR_PAD_LEFT) ?></p>
                    <h3><?= public_inv_h($claim['title']) ?></h3>
                    <p><?= nl2br(public_inv_h($claim['claim_text'])) ?></p>

                    <?php if (!empty($claim['context'])): ?>
                        <p><strong>Background:</strong><br><?= nl2br(public_inv_h($claim['context'])) ?></p>
                    <?php endif; ?>

                    <?php if ($source = public_inv_source($claim['source_url'])): ?>
                        <p><?= $source ?></p>
                    <?php endif; ?>

                    <p class="inv-muted">Investigation opened: <?= public_inv_h($claim['created_at']) ?></p>

                    <div class="inv-evidence">
                        <h4>Approved Public Evidence</h4>
                        <?php $items = $evidenceByCase[(int)$claim['id']] ?? []; ?>

                        <?php if (!$items): ?>
                            <p class="inv-muted">No evidence has yet been approved for public viewing in this case.</p>
                        <?php else: ?>
                            <?php foreach ($items as $item): ?>
                                <div class="inv-evidence-item">
                                    <p><strong><?= public_inv_h(ucwords(str_replace('_', ' ', $item['contribution_type']))) ?></strong></p>
                                    <p><?= nl2br(public_inv_h($item['content'])) ?></p>
                                    <?php if ($evidenceSource = public_inv_source($item['source_url'])): ?>
                                        <p><?= $evidenceSource ?></p>
                                    <?php endif; ?>
                                    <p class="inv-muted">Published: <?= public_inv_h($item['created_at']) ?></p>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <p><a href="intelligence.php#case-<?= (int)$claim['id'] ?>">Contribute evidence or a lead to this investigation</a></p>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <section class="inv-section" id="concluded">
        <h2>Concluded Investigations and Official Findings</h2>
        <p class="inv-muted">These cases have been formally concluded and their recorded outcomes are displayed here.</p>

        <?php if (!$closedClaims): ?>
            <div class="inv-empty">No investigations have been formally concluded yet.</div>
        <?php else: ?>
            <?php foreach ($closedClaims as $claim): ?>
                <article class="inv-card" id="case-<?= (int)$claim['id'] ?>">
                    <p class="inv-muted">Case ECHO-<?= str_pad((string)$claim['id'], 5, '0', STR_PAD_LEFT) ?></p>
                    <h3><?= public_inv_h($claim['title']) ?></h3>
                    <p><?= nl2br(public_inv_h($claim['claim_text'])) ?></p>

                    <p>
                        <span class="inv-outcome">
                            Official outcome:
                            <?= public_inv_h($outcomeLabels[$claim['outcome']] ?? 'Outcome recorded') ?>
                        </span>
                    </p>

                    <?php if (!empty($claim['conclusion'])): ?>
                        <p><strong>Official finding:</strong><br><?= nl2br(public_inv_h($claim['conclusion'])) ?></p>
                    <?php endif; ?>

                    <?php if ($source = public_inv_source($claim['source_url'])): ?>
                        <p><?= $source ?></p>
                    <?php endif; ?>

                    <p class="inv-muted">
                        Concluded: <?= public_inv_h($claim['concluded_at'] ?: 'Date unavailable') ?>
                    </p>

                    <?php $items = $evidenceByCase[(int)$claim['id']] ?? []; ?>
                    <?php if ($items): ?>
                        <div class="inv-evidence">
                            <h4>Approved Public Evidence</h4>
                            <?php foreach ($items as $item): ?>
                                <div class="inv-evidence-item">
                                    <p><strong><?= public_inv_h(ucwords(str_replace('_', ' ', $item['contribution_type']))) ?></strong></p>
                                    <p><?= nl2br(public_inv_h($item['content'])) ?></p>
                                    <?php if ($evidenceSource = public_inv_source($item['source_url'])): ?>
                                        <p><?= $evidenceSource ?></p>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <p class="inv-muted">ECHO — Truth must stand on evidence.</p>
</main>
</body>
</html>
