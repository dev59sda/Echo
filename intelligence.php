<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    http_response_code(500);
    exit('STOP: Database connection $pdo is unavailable in bootstrap.php.');
}

$pdo->exec("
CREATE TABLE IF NOT EXISTS intel_claims (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    claim_text TEXT NOT NULL,
    source_url TEXT NOT NULL DEFAULT '',
    context TEXT NOT NULL DEFAULT '',
    status TEXT NOT NULL DEFAULT 'pending',
    created_by INTEGER NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    outcome TEXT NOT NULL DEFAULT '',
    conclusion TEXT NOT NULL DEFAULT '',
    concluded_at TEXT
)");

$pdo->exec("
CREATE TABLE IF NOT EXISTS intel_contributions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    claim_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    contribution_type TEXT NOT NULL,
    content TEXT NOT NULL,
    source_url TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)");

$pdo->exec("
CREATE TABLE IF NOT EXISTS intel_contribution_reviews (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    contribution_id INTEGER NOT NULL REFERENCES intel_contributions(id),
    reviewer_id INTEGER NOT NULL REFERENCES users(id),
    decision TEXT NOT NULL CHECK(decision IN ('accept','reject','request_more')),
    reason TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
)");

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function intel_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Safe migration: preserve existing claims and mark them as member-originated.
$columns = $pdo->query("PRAGMA table_info(intel_claims)")
                ->fetchAll(PDO::FETCH_ASSOC);
$hasOrigin = false;
foreach ($columns as $column) {
    if ($column['name'] === 'origin') {
        $hasOrigin = true;
        break;
    }
}
if (!$hasOrigin) {
    $pdo->exec(
        "ALTER TABLE intel_claims
         ADD COLUMN origin TEXT NOT NULL DEFAULT 'member'"
    );
}

$loggedIn = isset($_SESSION['user_id']);
$userId = $loggedIn ? (int)$_SESSION['user_id'] : 0;

$currentUser = false;
if ($loggedIn) {
    $roleCheck = $pdo->prepare(
        "SELECT role, status FROM users WHERE id = ?"
    );
    $roleCheck->execute([$userId]);
    $currentUser = $roleCheck->fetch(PDO::FETCH_ASSOC);
}

$isAdmin = $currentUser
    && $currentUser['status'] === 'active'
    && $currentUser['role'] === 'admin';

$canReview = $currentUser
    && $currentUser['status'] === 'active'
    && in_array($currentUser['role'], ['admin', 'reviewer'], true);

if (empty($_SESSION['intel_csrf'])) {
    $_SESSION['intel_csrf'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['intel_csrf'];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$loggedIn) {
        $message = 'Please sign in before contributing.';
    } elseif (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $message = 'Security check failed. Reload the page and try again.';
    } else {
        $action = (string)($_POST['action'] ?? '');

        if ($isAdmin && $action === 'create_trending') {
            $title = trim((string)($_POST['title'] ?? ''));
            $claim = trim((string)($_POST['claim_text'] ?? ''));
            $source = trim((string)($_POST['source_url'] ?? ''));
            $context = trim((string)($_POST['context'] ?? ''));

            if ($title === '' || $claim === '') {
                $message = 'Enter both a title and the exact claim to investigate.';
            } elseif (strlen($title) > 180 || strlen($claim) > 10000
                || strlen($context) > 10000) {
                $message = 'The title, claim, or background is too long.';
            } elseif ($source !== '' && !filter_var($source, FILTER_VALIDATE_URL)) {
                $message = 'The source must be a complete URL, including https://.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO intel_claims
                    (title, claim_text, source_url, context, status, created_by, origin)
                    VALUES (?, ?, ?, ?, 'open', ?, 'echo')
                ");
                $stmt->execute([$title, $claim, $source, $context, $userId]);
                $message = 'ECHO trending investigation published and open for contributions.';
            }
        } elseif ($action === 'propose') {
            $title = trim((string)($_POST['title'] ?? ''));
            $claim = trim((string)($_POST['claim_text'] ?? ''));
            $source = trim((string)($_POST['source_url'] ?? ''));
            $context = trim((string)($_POST['context'] ?? ''));

            if ($title === '' || $claim === '') {
                $message = 'Enter both a claim title and the exact claim to investigate.';
            } elseif (strlen($title) > 180 || strlen($claim) > 10000) {
                $message = 'The title or claim is too long.';
            } elseif ($source !== '' && !filter_var($source, FILTER_VALIDATE_URL)) {
                $message = 'The source must be a complete URL, including https://.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO intel_claims
                    (title, claim_text, source_url, context, status, created_by)
                    VALUES (?, ?, ?, ?, 'pending', ?)
                ");
                $stmt->execute([$title, $claim, $source, $context, $userId]);
                $message = 'Claim proposal submitted. It is awaiting ECHO approval and is not yet a published investigation.';
            }
        } elseif ($action === 'contribute') {
            $claimId = (int)($_POST['claim_id'] ?? 0);
            $type = (string)($_POST['contribution_type'] ?? 'other');
            $content = trim((string)($_POST['content'] ?? ''));
            $source = trim((string)($_POST['source_url'] ?? ''));
            $allowedTypes = ['lead', 'testimony', 'photo_description', 'document', 'contradiction', 'other'];

            $check = $pdo->prepare("SELECT id FROM intel_claims WHERE id = ? AND status = 'open'");
            $check->execute([$claimId]);

            if (!$check->fetch()) {
                $message = 'This investigation is not open for contributions.';
            } elseif (!in_array($type, $allowedTypes, true) || $content === '') {
                $message = 'Choose a contribution type and describe the evidence or lead.';
            } elseif (strlen($content) > 15000) {
                $message = 'The contribution is too long.';
            } elseif ($source !== '' && !filter_var($source, FILTER_VALIDATE_URL)) {
                $message = 'The source must be a complete URL, including https://.';
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO intel_contributions
                    (claim_id, user_id, contribution_type, content, source_url)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$claimId, $userId, $type, $content, $source]);
                $message = 'Contribution recorded. It is not automatically verified.';
            }
        } elseif ($action === 'review_contribution') {
            if (!$isAdmin || !$canReview) {
                $message = 'Only an active ECHO administrator may approve or moderate evidence.';
            } else {
                $contributionId = (int)($_POST['contribution_id'] ?? 0);
                $decision = (string)($_POST['decision'] ?? '');
                $reason = trim((string)($_POST['reason'] ?? ''));
                $allowedDecisions = ['accept', 'reject', 'request_more'];

                $check = $pdo->prepare(
                    "SELECT id, user_id FROM intel_contributions WHERE id = ?"
                );
                $check->execute([$contributionId]);
                $contribution = $check->fetch(PDO::FETCH_ASSOC);

                if (!$contribution) {
                    $message = 'Contribution not found; no review was recorded.';
                } elseif ((int)$contribution['user_id'] === $userId) {
                    $message = 'You cannot review your own contribution.';
                } elseif (!in_array($decision, $allowedDecisions, true)
                    || $reason === '' || strlen($reason) > 5000) {
                    $message = 'Choose a decision and provide a reason of up to 5000 characters.';
                } else {
                    try {
                        $pdo->beginTransaction();

                        $review = $pdo->prepare("
                            INSERT INTO intel_contribution_reviews
                            (contribution_id, reviewer_id, decision, reason)
                            VALUES (?, ?, ?, ?)
                        ");
                        $review->execute([
                            $contributionId, $userId, $decision, $reason
                        ]);
                        $reviewId = (int)$pdo->lastInsertId();

                        $audit = $pdo->prepare("
                            INSERT INTO audit_log
                            (actor_id, action, entity_type, entity_id, details)
                            VALUES (?, ?, ?, ?, ?)
                        ");
                        $audit->execute([
                            $userId,
                            'review_intel_contribution',
                            'intel_contribution',
                            $contributionId,
                            'Review ID ' . $reviewId
                                . '; decision=' . $decision
                                . '; reason=' . $reason
                        ]);

                        $newStatus = [
                            'accept' => 'approved',
                            'reject' => 'rejected',
                            'request_more' => 'needs_info'
                        ][$decision];

                        $update = $pdo->prepare(
                            "UPDATE intel_contributions SET status = ? WHERE id = ?"
                        );
                        $update->execute([$newStatus, $contributionId]);

                        $pdo->commit();
                        $message = $decision === 'accept'
                            ? 'Evidence approved and published publicly.'
                            : ($decision === 'reject'
                                ? 'Evidence rejected and kept private.'
                                : 'More information requested. Evidence remains private.');
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        error_log('ECHO contribution review failed: ' . $e->getMessage());
                        $message = 'The review could not be saved. No partial review was retained.';
                    }
                }
            }
        } elseif ($isAdmin && $action === 'publish') {
            $claimId = (int)($_POST['claim_id'] ?? 0);
            $stmt = $pdo->prepare("UPDATE intel_claims SET status = 'open' WHERE id = ? AND status = 'pending'");
            $stmt->execute([$claimId]);
            $message = $stmt->rowCount() ? 'Claim published for public investigation.' : 'No pending claim was changed.';
        } elseif ($isAdmin && $action === 'conclude') {
            $claimId = (int)($_POST['claim_id'] ?? 0);
            $outcome = (string)($_POST['outcome'] ?? '');
            $conclusion = trim((string)($_POST['conclusion'] ?? ''));
            $allowedOutcomes = ['supported', 'contradicted', 'partly_supported', 'inconclusive'];

            if (!in_array($outcome, $allowedOutcomes, true) || $conclusion === '') {
                $message = 'Select a finding and enter the reasons and evidence behind it.';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE intel_claims
                    SET status = 'closed', outcome = ?, conclusion = ?, concluded_at = CURRENT_TIMESTAMP
                    WHERE id = ? AND status = 'open'
                ");
                $stmt->execute([$outcome, $conclusion, $claimId]);
                $message = $stmt->rowCount() ? 'Official finding recorded.' : 'No open investigation was changed.';
            }
        } else {
            $message = 'That action is not permitted.';
        }
    }
}

$pending = $pdo->query("SELECT intel_claims.*, users.username AS submitter_username FROM intel_claims LEFT JOIN users ON users.id = intel_claims.created_by WHERE intel_claims.status = 'pending' ORDER BY intel_claims.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$pendingContributions = $pdo->query("
    SELECT c.*, cl.title AS claim_title, u.username AS contributor_username
    FROM intel_contributions c
    LEFT JOIN intel_claims cl ON cl.id = c.claim_id
    LEFT JOIN users u ON u.id = c.user_id
    WHERE c.status IN ('pending', 'needs_info')
    ORDER BY c.created_at ASC
")->fetchAll(PDO::FETCH_ASSOC);

$openClaims = $pdo->query("SELECT * FROM intel_claims WHERE status = 'open' ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
$closedClaims = $pdo->query("SELECT * FROM intel_claims WHERE status = 'closed' ORDER BY concluded_at DESC")->fetchAll(PDO::FETCH_ASSOC);

function intel_contributions(PDO $pdo, int $claimId): array {
    $stmt = $pdo->prepare("
        SELECT intel_contributions.*, users.username AS contributor_username
        FROM intel_contributions
        LEFT JOIN users ON users.id = intel_contributions.user_id
        WHERE intel_contributions.claim_id = ?
          AND intel_contributions.status = 'approved'
        ORDER BY intel_contributions.created_at DESC
    ");
    $stmt->execute([$claimId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function intel_contribution_reviews(PDO $pdo, int $contributionId): array {
    $stmt = $pdo->prepare("
        SELECT intel_contribution_reviews.*, users.username AS reviewer_username
        FROM intel_contribution_reviews
        LEFT JOIN users ON users.id = intel_contribution_reviews.reviewer_id
        WHERE intel_contribution_reviews.contribution_id = ?
        ORDER BY intel_contribution_reviews.created_at DESC,
                 intel_contribution_reviews.id DESC
    ");
    $stmt->execute([$contributionId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function intel_review_label(string $decision): string {
    return [
        'accept' => 'Accepted for assessment — NOT proof of the claim',
        'reject' => 'Rejected for assessment',
        'request_more' => 'More information requested'
    ][$decision] ?? 'Review decision recorded';
}

function intel_outcome(string $outcome): string {
    return [
        'supported' => 'Supported by evidence',
        'contradicted' => 'Contradicted by evidence',
        'partly_supported' => 'Partly supported or misleading',
        'inconclusive' => 'Inconclusive'
    ][$outcome] ?? 'Not concluded';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ECHO Intelligence</title>
<link rel="stylesheet" href="assets/style.css">
<style>
.intel-wrap{max-width:1100px;margin:0 auto;padding:20px;color:var(--text,#f3f6fb)}
.intel-card{border:1px solid var(--border,#2b4058);border-radius:12px;padding:18px;margin:16px 0;background:var(--surface,#142338);color:var(--text,#f3f6fb)}
.intel-card h2,.intel-card h3,.intel-card h4{color:var(--text,#f3f6fb)}
.intel-card p,.intel-card div{color:var(--text,#f3f6fb)}
.intel-card a{color:var(--accent,#55d6a5);overflow-wrap:anywhere}
.intel-wrap button,.intel-btn{display:inline-block;padding:10px 15px;border:0;border-radius:7px;background:#55d6a5;color:#082018;font-weight:750;text-decoration:none;cursor:pointer}
.intel-wrap button:hover,.intel-btn:hover{background:#83e7c2}
.intel-muted{color:var(--muted,#b5c2d3)!important;font-size:.94rem}
.intel-tag{display:inline-block;padding:4px 8px;border-radius:6px;background:#2b4058;color:#f3f6fb;margin:4px 0}
.intel-msg{padding:12px;background:#203b32;color:#f3f6fb;border:1px solid #376650;border-radius:8px}
.intel-card input,.intel-card textarea,.intel-card select{max-width:100%;width:100%;padding:10px;border:1px solid var(--border,#2b4058);border-radius:7px;background:#0b1422;color:#f3f6fb}
.intel-card label{display:block;margin:10px 0 5px;color:var(--text,#f3f6fb)}
@media(max-width:650px){.intel-wrap{padding:12px}.intel-card{padding:14px}}
</style>
</head>
<body>
<main class="intel-wrap">
<p><a href="index.php">← ECHO Home</a></p>
<h1>ECHO Intelligence</h1>
<p><strong>Truth must stand on evidence.</strong></p>
<p class="intel-muted">National claims are investigated here through public contributions, source checking and recorded findings. An allegation is not proof of a crime.</p>

<?php if ($message !== ''): ?>
<p class="intel-msg"><?= intel_h($message) ?></p>
<?php endif; ?>

<?php if ($isAdmin): ?>
<section class="intel-card">
<h2>ECHO Administration: Create a Trending Investigation</h2>
<p class="intel-muted">Publish an important public-interest issue directly as an ECHO-led investigation. State allegations neutrally and do not present them as proven facts.</p>
<form method="post">
<input type="hidden" name="csrf" value="<?= intel_h($csrf) ?>">
<input type="hidden" name="action" value="create_trending">
<label>Investigation title</label>
<input name="title" maxlength="180" required placeholder="Clear, neutral investigation title">
<label>Exact claim or question to investigate</label>
<textarea name="claim_text" rows="4" required placeholder="What exactly needs to be investigated?"></textarea>
<label>Original source URL (if available)</label>
<input type="url" name="source_url" placeholder="https://...">
<label>Background and why it matters</label>
<textarea name="context" rows="3" placeholder="Known facts, dates, locations, and unanswered questions"></textarea>
<button type="submit">Publish ECHO Trending Investigation</button>
</form>
</section>
<?php elseif ($loggedIn): ?>
<section class="intel-card">
<h2>Propose a claim</h2>
<p class="intel-muted">Member proposals remain pending until ECHO reviews them. Submission does not mean a claim is verified.</p>
<form method="post">
<input type="hidden" name="csrf" value="<?= intel_h($csrf) ?>">
<input type="hidden" name="action" value="propose">
<label>Claim title</label>
<input name="title" maxlength="180" required placeholder="A clear, neutral title">
<label>Exact claim to investigate</label>
<textarea name="claim_text" rows="4" required placeholder="What exactly is being alleged?"></textarea>
<label>Original source URL (if available)</label>
<input type="url" name="source_url" placeholder="https://...">
<label>Background and why it matters</label>
<textarea name="context" rows="3" placeholder="Known facts, date, location, and unanswered questions"></textarea>
<button type="submit">Submit for ECHO review</button>
</form>
</section>
<?php else: ?>
<section class="intel-card">
<p><a class="intel-btn" href="login.php">Sign in to investigate</a></p>
<p class="intel-muted">You can read published investigations without signing in.</p>
</section>
<?php endif; ?>

<?php if ($isAdmin && $pending): ?>
<section class="intel-card">
<h2>Admin: proposals awaiting approval</h2>
<?php foreach ($pending as $c): ?>
<article class="intel-card" style="margin:1.5rem 0;padding:1.25rem;line-height:1.7;">
<span class="intel-tag">PENDING ADMIN REVIEW</span>
<h3>Proposal #<?= (int)$c['id'] ?>: <?= intel_h($c['title']) ?></h3>

<h4>Original claim as submitted</h4>
<div style="white-space:pre-wrap;overflow-wrap:anywhere;padding:0.75rem;border:1px solid #888;border-radius:8px;"><?= intel_h($c['claim_text'] ?? '') ?></div>

<h4>Background and explanation</h4>
<div style="white-space:pre-wrap;overflow-wrap:anywhere;padding:0.75rem;border:1px solid #888;border-radius:8px;"><?= intel_h(($c['context'] ?? '') !== '' ? $c['context'] : 'No background was supplied.') ?></div>

<h4>Original source</h4>
<?php if (!empty($c['source_url'])): ?>
<p style="overflow-wrap:anywhere;"><a href="<?= intel_h($c['source_url']) ?>" rel="nofollow noopener" target="_blank"><?= intel_h($c['source_url']) ?></a></p>
<?php else: ?>
<p>No source URL supplied.</p>
<?php endif; ?>

<p class="intel-muted">Submitted: <?= intel_h($c['created_at'] ?? 'Date unavailable') ?> · Submitted by: <strong><?= intel_h($c['submitter_username'] ?? 'Unknown account') ?></strong></p>
<p><strong>Review carefully:</strong> approval makes this a public investigation; it does not establish that the claim is true.</p>

<form method="post">
<input type="hidden" name="csrf" value="<?= intel_h($csrf) ?>">
<input type="hidden" name="action" value="publish">
<input type="hidden" name="claim_id" value="<?= (int)$c['id'] ?>">
<button type="submit">Approve and publish for investigation</button>
</form>
</article>
<?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($isAdmin && $pendingContributions): ?>
<section class="intel-card">
<h2>Admin: private evidence awaiting decision</h2>
<p class="intel-muted">These submissions are visible only to administrators. Approval publishes the contribution; other decisions keep it private.</p>
<?php foreach ($pendingContributions as $item): ?>
<article class="intel-card">
<span class="intel-tag">PRIVATE: <?= intel_h($item['status'] === 'needs_info' ? 'MORE INFORMATION REQUESTED' : 'AWAITING APPROVAL') ?></span>
<h3><?= intel_h($item['claim_title'] ?? 'Investigation unavailable') ?></h3>
<p><strong>Contribution type:</strong> <?= intel_h(str_replace('_', ' ', $item['contribution_type'])) ?></p>
<p><?= nl2br(intel_h($item['content'])) ?></p>
<?php if ($item['source_url'] !== ''): ?>
<p>Source: <a href="<?= intel_h($item['source_url']) ?>" rel="nofollow noopener" target="_blank"><?= intel_h($item['source_url']) ?></a></p>
<?php endif; ?>
<p class="intel-muted">Submitted <?= intel_h($item['created_at']) ?> by <?= intel_h($item['contributor_username'] ?? 'Unknown account') ?></p>

<?php $reviews = intel_contribution_reviews($pdo, (int)$item['id']); ?>
<?php if ($reviews): ?>
<h4>Private review history</h4>
<?php foreach ($reviews as $review): ?>
<div class="intel-card">
<strong><?= intel_h(intel_review_label($review['decision'])) ?></strong>
<p><?= nl2br(intel_h($review['reason'])) ?></p>
<p class="intel-muted">Reviewed by <?= intel_h($review['reviewer_username'] ?? 'Unknown reviewer') ?> · <?= intel_h($review['created_at']) ?></p>
</div>
<?php endforeach; ?>
<?php endif; ?>

<form method="post">
<input type="hidden" name="csrf" value="<?= intel_h($csrf) ?>">
<input type="hidden" name="action" value="review_contribution">
<input type="hidden" name="contribution_id" value="<?= (int)$item['id'] ?>">
<label>Administrator decision</label>
<select name="decision" required>
<option value="">Choose decision</option>
<option value="accept">Approve and publish publicly</option>
<option value="request_more">Request more information — keep private</option>
<option value="reject">Reject — keep private</option>
</select>
<label>Reason for the decision</label>
<textarea name="reason" rows="3" maxlength="5000" required></textarea>
<button type="submit">Record administrator decision</button>
</form>
</article>
<?php endforeach; ?>
</section>
<?php endif; ?>

<h2>Open investigations</h2>
<?php if (!$openClaims): ?><p class="intel-muted">No claims have been published yet. Approved investigations will appear here.</p><?php endif; ?>

<?php foreach ($openClaims as $c): ?>
<section class="intel-card" id="case-<?= (int)$c['id'] ?>">
<span class="intel-tag">Case ECHO-<?= str_pad((string)$c['id'], 5, '0', STR_PAD_LEFT) ?></span>
<span class="intel-tag">Open investigation</span>
<span class="intel-tag"><?= (($c['origin'] ?? 'member') === 'echo') ? 'ECHO Trending Claim' : 'Member-proposed claim' ?></span>
<h2><?= intel_h($c['title']) ?></h2>
<p><?= nl2br(intel_h($c['claim_text'])) ?></p>
<?php if ($c['source_url'] !== ''): ?><p>Original source: <a href="<?= intel_h($c['source_url']) ?>" rel="nofollow noopener"><?= intel_h($c['source_url']) ?></a></p><?php endif; ?>
<?php if ($c['context'] !== ''): ?><p><?= nl2br(intel_h($c['context'])) ?></p><?php endif; ?>

<h3>Public evidence and leads</h3>
<?php $items = intel_contributions($pdo, (int)$c['id']); ?>
<?php if (!$items): ?><p class="intel-muted">No contributions yet. Help investigate the claim.</p><?php endif; ?>
<?php foreach ($items as $item): ?>
<div class="intel-card">
<span class="intel-tag"><?= intel_h(str_replace('_', ' ', $item['contribution_type'])) ?></span>
<p><?= nl2br(intel_h($item['content'])) ?></p>
<?php if ($item['source_url'] !== ''): ?><p>Source: <a href="<?= intel_h($item['source_url']) ?>" rel="nofollow noopener"><?= intel_h($item['source_url']) ?></a></p><?php endif; ?>
<p class="intel-muted">Submitted <?= intel_h($item['created_at']) ?> by <?= intel_h($item['contributor_username'] ?? 'Unknown account') ?> · Submission is not automatically verified</p>

</div>
<?php endforeach; ?>
<?php if ($loggedIn): ?>
<form method="post">
<input type="hidden" name="csrf" value="<?= intel_h($csrf) ?>">
<input type="hidden" name="action" value="contribute">
<input type="hidden" name="claim_id" value="<?= (int)$c['id'] ?>">
<label>Contribution type</label>
<select name="contribution_type">
<option value="lead">New lead</option>
<option value="testimony">Witness account / testimony</option>
<option value="photo_description">Photograph description</option>
<option value="document">Document or record</option>
<option value="contradiction">Contradictory evidence</option>
<option value="other">Other relevant information</option>
</select>
<label>Explain the evidence or lead</label>
<textarea name="content" rows="4" required placeholder="What does it show? Where did it come from? What still needs checking?"></textarea>
<label>Source URL, if available</label>
<input type="url" name="source_url" placeholder="https://...">
<button type="submit">Submit contribution</button>
</form>
<?php else: ?>
<p><a href="login.php">Sign in to contribute evidence</a></p>
<?php endif; ?>

<?php if ($isAdmin): ?>
<hr>
<h3>Admin: record official finding</h3>
<form method="post">
<input type="hidden" name="csrf" value="<?= intel_h($csrf) ?>">
<input type="hidden" name="action" value="conclude">
<input type="hidden" name="claim_id" value="<?= (int)$c['id'] ?>">
<label>Finding</label>
<select name="outcome" required>
<option value="">Choose finding</option>
<option value="supported">Supported by evidence</option>
<option value="contradicted">Contradicted by evidence</option>
<option value="partly_supported">Partly supported or misleading</option>
<option value="inconclusive">Inconclusive</option>
</select>
<label>Reasons, key evidence and limitations</label>
<textarea name="conclusion" rows="5" required></textarea>
<button type="submit">Record official finding and close case</button>
</form>
<?php endif; ?>
</section>
<?php endforeach; ?>

<h2>Concluded investigations</h2>
<?php if (!$closedClaims): ?><p class="intel-muted">No official findings published yet.</p><?php endif; ?>
<?php foreach ($closedClaims as $c): ?>
<section class="intel-card">
<span class="intel-tag">Case ECHO-<?= str_pad((string)$c['id'], 5, '0', STR_PAD_LEFT) ?></span>
<h2><?= intel_h($c['title']) ?></h2>
<p><?= nl2br(intel_h($c['claim_text'])) ?></p>
<h3><?= intel_h(intel_outcome($c['outcome'])) ?></h3>
<p><?= nl2br(intel_h($c['conclusion'])) ?></p>
<p class="intel-muted">Finding recorded: <?= intel_h((string)$c['concluded_at']) ?></p>
</section>
<?php endforeach; ?>

<p><a href="index.php">Return to ECHO Home</a></p>
</main>
</body>
</html>
