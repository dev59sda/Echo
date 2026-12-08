<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$auth = $pdo->prepare(
    "SELECT username, role, status FROM users WHERE id = ? LIMIT 1"
);
$auth->execute([(int)$_SESSION['user_id']]);
$admin = $auth->fetch(PDO::FETCH_ASSOC);

if (!$admin || $admin['role'] !== 'admin' || $admin['status'] !== 'active') {
    http_response_code(403);
    exit('Access denied. Active ECHO administrators only.');
}

function inv_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$userId = (int)$_SESSION['user_id'];

if (empty($_SESSION['admin_investigations_csrf'])) {
    $_SESSION['admin_investigations_csrf'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['admin_investigations_csrf'];
$message = '';
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $message = 'Security check failed. Reload the page and try again.';
        $messageType = 'error';
    } else {
        $action = (string)($_POST['action'] ?? '');

        try {
            if ($action === 'publish') {
                $claimId = (int)($_POST['claim_id'] ?? 0);

                if ($claimId < 1) {
                    throw new RuntimeException('Invalid proposal selected.');
                }

                $pdo->beginTransaction();

                $update = $pdo->prepare(
                    "UPDATE intel_claims
                     SET status = 'open'
                     WHERE id = ? AND status = 'pending'"
                );
                $update->execute([$claimId]);

                if ($update->rowCount() !== 1) {
                    throw new RuntimeException(
                        'The proposal was not pending or has already changed.'
                    );
                }

                $audit = $pdo->prepare(
                    "INSERT INTO audit_log
                     (actor_id, action, entity_type, entity_id, details)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $audit->execute([
                    $userId, 'publish_investigation',
                    'intel_claim', $claimId,
                    'Pending investigation proposal approved and published.'
                ]);

                $pdo->commit();
                $message = 'Investigation published successfully.';
            } elseif ($action === 'create') {
                $title = trim((string)($_POST['title'] ?? ''));
                $claim = trim((string)($_POST['claim_text'] ?? ''));
                $source = trim((string)($_POST['source_url'] ?? ''));
                $context = trim((string)($_POST['context'] ?? ''));

                if ($title === '' || $claim === '') {
                    throw new RuntimeException(
                        'Enter both an investigation title and the exact claim.'
                    );
                }
                if (strlen($title) > 180 || strlen($claim) > 10000
                    || strlen($context) > 10000) {
                    throw new RuntimeException('One or more fields are too long.');
                }
                if ($source !== '' && !filter_var($source, FILTER_VALIDATE_URL)) {
                    throw new RuntimeException(
                        'Enter a complete source URL beginning with https://.'
                    );
                }

                $pdo->beginTransaction();

                $insert = $pdo->prepare(
                    "INSERT INTO intel_claims
                     (title, claim_text, source_url, context, status, created_by, origin)
                     VALUES (?, ?, ?, ?, 'open', ?, 'echo')"
                );
                $insert->execute([
                    $title, $claim, $source, $context, $userId
                ]);
                $claimId = (int)$pdo->lastInsertId();

                $audit = $pdo->prepare(
                    "INSERT INTO audit_log
                     (actor_id, action, entity_type, entity_id, details)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $audit->execute([
                    $userId, 'create_echo_investigation',
                    'intel_claim', $claimId,
                    'ECHO-led investigation created: ' . $title
                ]);

                $pdo->commit();
                $message = 'ECHO-led investigation created and published.';
            } elseif ($action === 'save_case_file') {
                $claimId = (int)($_POST['claim_id'] ?? 0);
                $objectives = trim((string)($_POST['objectives'] ?? ''));
                $questions = trim((string)($_POST['key_questions'] ?? ''));
                $gaps = trim((string)($_POST['evidence_gaps'] ?? ''));
                $notes = trim((string)($_POST['investigator_notes'] ?? ''));
                $progress = (string)($_POST['progress_status'] ?? '');

                $allowedProgress = [
                    'not_started', 'in_progress',
                    'awaiting_evidence', 'ready_for_findings'
                ];

                if ($claimId < 1
                    || !in_array($progress, $allowedProgress, true)
                    || strlen($objectives) > 10000
                    || strlen($questions) > 10000
                    || strlen($gaps) > 10000
                    || strlen($notes) > 15000) {
                    throw new RuntimeException(
                        'Invalid case-file details or field length exceeded.'
                    );
                }

                $check = $pdo->prepare(
                    "SELECT status FROM intel_claims WHERE id = ? LIMIT 1"
                );
                $check->execute([$claimId]);

                if ($check->fetchColumn() !== 'open') {
                    throw new RuntimeException(
                        'Only an open investigation can be edited.'
                    );
                }

                $pdo->beginTransaction();

                $save = $pdo->prepare(
                    "INSERT INTO intel_case_files
                     (claim_id, objectives, key_questions, evidence_gaps,
                      investigator_notes, progress_status, updated_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON CONFLICT(claim_id) DO UPDATE SET
                       objectives = excluded.objectives,
                       key_questions = excluded.key_questions,
                       evidence_gaps = excluded.evidence_gaps,
                       investigator_notes = excluded.investigator_notes,
                       progress_status = excluded.progress_status,
                       updated_by = excluded.updated_by,
                       updated_at = CURRENT_TIMESTAMP"
                );
                $save->execute([
                    $claimId, $objectives, $questions, $gaps,
                    $notes, $progress, $userId
                ]);

                $audit = $pdo->prepare(
                    "INSERT INTO audit_log
                     (actor_id, action, entity_type, entity_id, details)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $audit->execute([
                    $userId, 'update_investigation_case_file',
                    'intel_claim', $claimId,
                    'Investigation case file updated. Progress: ' . $progress
                ]);

                $pdo->commit();
                $message = 'Investigation case file saved successfully.';
            } elseif ($action === 'conclude') {
                $claimId = (int)($_POST['claim_id'] ?? 0);
                $outcome = (string)($_POST['outcome'] ?? '');
                $conclusion = trim((string)($_POST['conclusion'] ?? ''));

                $allowedOutcomes = [
                    'supported', 'contradicted',
                    'partly_supported', 'inconclusive'
                ];

                if ($claimId < 1 || !in_array($outcome, $allowedOutcomes, true)
                    || $conclusion === '' || strlen($conclusion) > 15000) {
                    throw new RuntimeException(
                        'Select a valid finding and provide its explanation.'
                    );
                }

                $pdo->beginTransaction();

                $update = $pdo->prepare(
                    "UPDATE intel_claims
                     SET status = 'closed', outcome = ?, conclusion = ?,
                         concluded_at = CURRENT_TIMESTAMP
                     WHERE id = ? AND status = 'open'"
                );
                $update->execute([$outcome, $conclusion, $claimId]);

                if ($update->rowCount() !== 1) {
                    throw new RuntimeException(
                        'The investigation was not open or has already changed.'
                    );
                }

                $audit = $pdo->prepare(
                    "INSERT INTO audit_log
                     (actor_id, action, entity_type, entity_id, details)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $audit->execute([
                    $userId, 'conclude_investigation',
                    'intel_claim', $claimId,
                    'Official outcome: ' . $outcome . '; conclusion: ' . $conclusion
                ]);

                $pdo->commit();
                $message = 'Official finding recorded. Investigation concluded.';
            } else {
                throw new RuntimeException('That administrative action is not permitted.');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ECHO investigation management failed: ' . $e->getMessage());
            $message = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'The operation failed. No partial change was retained.';
            $messageType = 'error';
        }
    }
}

$counts = [
    'Pending proposals' => (int)$pdo->query(
        "SELECT COUNT(*) FROM intel_claims WHERE status = 'pending'"
    )->fetchColumn(),
    'Open investigations' => (int)$pdo->query(
        "SELECT COUNT(*) FROM intel_claims WHERE status = 'open'"
    )->fetchColumn(),
    'Concluded investigations' => (int)$pdo->query(
        "SELECT COUNT(*) FROM intel_claims WHERE status = 'closed'"
    )->fetchColumn(),
];

$pending = $pdo->query(
    "SELECT c.*, u.username AS submitter
     FROM intel_claims c
     LEFT JOIN users u ON u.id = c.created_by
     WHERE c.status = 'pending'
     ORDER BY c.created_at DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$open = $pdo->query(
    "SELECT c.*, u.username AS submitter
     FROM intel_claims c
     LEFT JOIN users u ON u.id = c.created_by
     WHERE c.status = 'open'
     ORDER BY c.created_at DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$closed = $pdo->query(
    "SELECT c.*, u.username AS submitter
     FROM intel_claims c
     LEFT JOIN users u ON u.id = c.created_by
     WHERE c.status = 'closed'
     ORDER BY c.concluded_at DESC, c.id DESC
     LIMIT 50"
)->fetchAll(PDO::FETCH_ASSOC);
$caseFiles = [];
$caseFileRows = $pdo->query(
    "SELECT f.*, u.username AS updated_by_username
     FROM intel_case_files f
     LEFT JOIN users u ON u.id = f.updated_by"
)->fetchAll(PDO::FETCH_ASSOC);

foreach ($caseFileRows as $fileRow) {
    $caseFiles[(int)$fileRow['claim_id']] = $fileRow;
}

$caseContributionCounts = [];
$countRows = $pdo->query(
    "SELECT claim_id, COUNT(*) AS total
     FROM intel_contributions GROUP BY claim_id"
)->fetchAll(PDO::FETCH_ASSOC);

foreach ($countRows as $countRow) {
    $caseContributionCounts[(int)$countRow['claim_id']] =
        (int)$countRow['total'];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#10243a">
<title>Investigation Management — ECHO</title>
<link rel="stylesheet" href="../assets/style.css">
<style>
.inv-main{max-width:1150px;margin:35px auto;padding:0 20px 60px}
.inv-main h1{font-size:clamp(2rem,5vw,3rem)}
.inv-section{margin-top:32px}
.inv-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:15px}
.inv-card,.inv-panel{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:20px;margin:14px 0}
.inv-number{font-size:2rem;font-weight:800;color:var(--accent)}
.inv-muted{color:var(--muted)}
.inv-form{display:grid;gap:12px;margin-top:16px}
.inv-form label{font-weight:600}
.inv-form input,.inv-form textarea,.inv-form select{width:100%;padding:12px;border:1px solid var(--border);border-radius:8px;background:var(--background);color:var(--text)}
.inv-form textarea{min-height:110px}
.inv-form button{padding:12px 18px;border:0;border-radius:8px;background:var(--accent);color:#10243a;font-weight:700}
.inv-action{border-top:1px solid var(--border);margin-top:18px;padding-top:14px}
.inv-message{padding:14px;border-radius:8px;margin:18px 0}
.inv-success{border:1px solid var(--accent)}
.inv-error{border:1px solid #d66}
.inv-nav{display:flex;flex-wrap:wrap;gap:14px}
.inv-nav a{padding:10px 14px;border:1px solid var(--border);border-radius:8px}

.ai-assistant {
    margin-top: 30px;
    padding: 24px;
    border: 1px solid var(--accent);
    border-radius: 14px;
    background: var(--surface);
}
.ai-assistant-header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.ai-assistant h2 { margin-top: 0; }
.ai-status {
    display: inline-block;
    padding: 6px 11px;
    border: 1px solid var(--border);
    border-radius: 20px;
    font-size: .85rem;
}
.ai-capabilities {
    display: grid;
    grid-template-columns: repeat(auto-fit,minmax(190px,1fr));
    gap: 12px;
    margin-top: 18px;
}
.ai-capability {
    padding: 14px;
    border: 1px solid var(--border);
    border-radius: 9px;
}
.ai-unavailable {
    margin-top: 18px;
    padding: 14px;
    border-radius: 9px;
    border: 1px solid #d69b42;
}
.ai-disabled {
    padding: 11px 16px;
    border: 0;
    border-radius: 8px;
    background: var(--border);
    color: var(--muted);
    font-weight: 700;
    cursor: not-allowed;
}

@media(max-width:600px){.inv-card,.inv-panel{padding:14px}}
</style>
</head>
<body>
<header class="site-header">
<a class="brand" href="../index.php">ECHO</a>
<nav aria-label="Administrator navigation">
<a href="index.php">Dashboard</a>
<a href="members.php">Members</a>
<a href="../intelligence.php">Intelligence</a>
<a href="../logout.php">Sign out</a>
</nav>
</header>

<main class="inv-main">
<p class="eyebrow">EVIDENCE. TRUTH. ACCOUNTABILITY.</p>
<h1>Investigation Management</h1>
<p class="inv-muted">Private administrator workspace. Welcome, <?= inv_h((string)$admin['username']) ?>.</p>

<div class="inv-nav">
<a href="#pending">Pending proposals</a>
<a href="#open">Open investigations</a>
<a href="#ai-assistant">ECHO AI Assistant</a>
<a href="#create">Create investigation</a>
<a href="#closed">Concluded investigations</a>
</div>

<?php if ($message !== ''): ?>
<div class="inv-message <?= $messageType === 'success' ? 'inv-success' : 'inv-error' ?>" role="status">
<?= inv_h($message) ?>
</div>
<?php endif; ?>

<section class="inv-section">
<h2>Investigation Overview</h2>
<div class="inv-grid">
<?php foreach ($counts as $label => $number): ?>
<article class="inv-card">
<p class="inv-muted"><?= inv_h($label) ?></p>
<div class="inv-number"><?= $number ?></div>
</article>
<?php endforeach; ?>
</div>
</section>

<section class="inv-section" id="pending">
<h2>Pending Proposals</h2>
<p class="inv-muted">Member proposals remain private until an administrator publishes them.</p>
<?php if (!$pending): ?>
<p>No pending proposals.</p>
<?php endif; ?>
<?php foreach ($pending as $item): ?>
<article class="inv-card">
<h3><?= inv_h((string)$item['title']) ?></h3>
<p><strong>Claim:</strong> <?= nl2br(inv_h((string)$item['claim_text'])) ?></p>
<p><strong>Submitted by:</strong> <?= inv_h((string)($item['submitter'] ?? 'Unknown')) ?></p>
<p><strong>Submitted:</strong> <?= inv_h((string)$item['created_at']) ?></p>
<?php if ($item['source_url'] !== ''): ?>
<p><strong>Source:</strong> <a href="<?= inv_h((string)$item['source_url']) ?>" target="_blank" rel="noopener noreferrer">View submitted source</a></p>
<?php endif; ?>
<?php if ($item['context'] !== ''): ?>
<p><strong>Background:</strong><br><?= nl2br(inv_h((string)$item['context'])) ?></p>
<?php endif; ?>
<form method="post" class="inv-form inv-action" onsubmit="return confirm('Publish this proposal as an open public investigation?');">
<input type="hidden" name="csrf" value="<?= inv_h($csrf) ?>">
<input type="hidden" name="action" value="publish">
<input type="hidden" name="claim_id" value="<?= (int)$item['id'] ?>">
<button type="submit">Approve and Publish Investigation</button>
</form>
</article>
<?php endforeach; ?>
</section>

<section class="inv-section" id="open">

<section class="ai-assistant" id="ai-assistant">
    <div class="ai-assistant-header">
        <div>
            <p class="eyebrow">ECHO INTELLIGENCE SUPPORT</p>
            <h2>AI Investigation Assistant</h2>
        </div>
        <span class="ai-status">AI connection: Not yet active</span>
    </div>

    <p>
        ECHO is preparing an AI assistant to support investigators
        with structured analysis. Human investigators retain full
        authority over evidence reviews and official findings.
    </p>

    <div class="ai-capabilities">
        <div class="ai-capability">
            <strong>Investigation questions</strong>
            <p class="inv-muted">Identify unanswered questions and areas requiring clarification.</p>
        </div>
        <div class="ai-capability">
            <strong>Evidence gaps</strong>
            <p class="inv-muted">Highlight information that may still be needed.</p>
        </div>
        <div class="ai-capability">
            <strong>Contradictions</strong>
            <p class="inv-muted">Help examine conflicting accounts and alternative explanations.</p>
        </div>
        <div class="ai-capability">
            <strong>Analytical reports</strong>
            <p class="inv-muted">Assist with organising findings for human review.</p>
        </div>
    </div>

    <div class="ai-unavailable">
        <strong>Connection not configured</strong>
        <p>
            The AI gateway and case-access foundation have been prepared,
            but live AI request execution has not yet been implemented.
            No investigation will be sent to an external AI service at this stage.
        </p>
        <button type="button" class="ai-disabled" disabled>
            AI analysis not yet available
        </button>
    </div>
</section>

<h2>Open Investigations</h2>
<?php if (!$open): ?>
<p>No open investigations.</p>
<?php endif; ?>
<?php foreach ($open as $item): ?>
<article class="inv-card">
<h3>#<?= (int)$item['id'] ?> — <?= inv_h((string)$item['title']) ?></h3>
<p><strong>Claim:</strong> <?= nl2br(inv_h((string)$item['claim_text'])) ?></p>
<p><strong>Origin:</strong> <?= inv_h((string)$item['origin']) ?> · <strong>Created:</strong> <?= inv_h((string)$item['created_at']) ?></p>
<?php if ($item['source_url'] !== ''): ?>
<p><strong>Source:</strong> <a href="<?= inv_h((string)$item['source_url']) ?>" target="_blank" rel="noopener noreferrer">View source</a></p>
<?php endif; ?>
<?php if ($item['context'] !== ''): ?>
<p><strong>Background:</strong><br><?= nl2br(inv_h((string)$item['context'])) ?></p>
<?php endif; ?>
<?php $caseFile = $caseFiles[(int)$item['id']] ?? []; ?>
<section class="inv-panel">
<h3>Investigation Case File</h3>
<p class="inv-muted">
Evidence and contribution records:
<strong><?= $caseContributionCounts[(int)$item['id']] ?? 0 ?></strong>.
All review states are included in this count.
</p>
<p><a href="../intelligence.php#case-<?= (int)$item['id'] ?>">
Open this investigation's evidence and contribution records
</a></p>

<form method="post" class="inv-form">
<input type="hidden" name="csrf" value="<?= inv_h($csrf) ?>">
<input type="hidden" name="action" value="save_case_file">
<input type="hidden" name="claim_id" value="<?= (int)$item['id'] ?>">

<label>Investigation objectives
<textarea name="objectives" maxlength="10000" rows="4"><?= inv_h((string)($caseFile['objectives'] ?? '')) ?></textarea>
</label>

<label>Key questions requiring answers
<textarea name="key_questions" maxlength="10000" rows="4"><?= inv_h((string)($caseFile['key_questions'] ?? '')) ?></textarea>
</label>

<label>Outstanding evidence gaps
<textarea name="evidence_gaps" maxlength="10000" rows="4"><?= inv_h((string)($caseFile['evidence_gaps'] ?? '')) ?></textarea>
</label>

<label>Investigator's research notes
<textarea name="investigator_notes" maxlength="15000" rows="5"><?= inv_h((string)($caseFile['investigator_notes'] ?? '')) ?></textarea>
</label>

<label>Investigation progress
<select name="progress_status" required>
<option value="not_started" <?= (($caseFile['progress_status'] ?? 'not_started') === 'not_started') ? 'selected' : '' ?>>Not started</option>
<option value="in_progress" <?= (($caseFile['progress_status'] ?? '') === 'in_progress') ? 'selected' : '' ?>>In progress</option>
<option value="awaiting_evidence" <?= (($caseFile['progress_status'] ?? '') === 'awaiting_evidence') ? 'selected' : '' ?>>Awaiting evidence</option>
<option value="ready_for_findings" <?= (($caseFile['progress_status'] ?? '') === 'ready_for_findings') ? 'selected' : '' ?>>Ready for findings</option>
</select>
</label>

<button type="submit">Save Investigation Case File</button>
</form>

<?php if (!empty($caseFile['updated_at'])): ?>
<p class="inv-muted">
Last updated: <?= inv_h((string)$caseFile['updated_at']) ?>
<?php if (!empty($caseFile['updated_by_username'])): ?>
by <?= inv_h((string)$caseFile['updated_by_username']) ?>
<?php endif; ?>
</p>
<?php endif; ?>
</section>

<div class="inv-action">
<strong>Record official finding and conclude</strong>
<form method="post" class="inv-form" onsubmit="return confirm('Record this official finding and close the investigation?');">
<input type="hidden" name="csrf" value="<?= inv_h($csrf) ?>">
<input type="hidden" name="action" value="conclude">
<input type="hidden" name="claim_id" value="<?= (int)$item['id'] ?>">
<label>Finding
<select name="outcome" required>
<option value="">Select finding</option>
<option value="supported">Supported</option>
<option value="contradicted">Contradicted</option>
<option value="partly_supported">Partly supported</option>
<option value="inconclusive">Inconclusive</option>
</select>
</label>
<label>Official conclusion and supporting explanation
<textarea name="conclusion" maxlength="15000" required></textarea>
</label>
<button type="submit">Record Finding and Conclude</button>
</form>
</div>
</article>
<?php endforeach; ?>
</section>

<section class="inv-section" id="create">
<h2>Create ECHO-led Investigation</h2>
<p class="inv-muted">This creates an open investigation visible to the public and open for contributions.</p>
<div class="inv-panel">
<form method="post" class="inv-form">
<input type="hidden" name="csrf" value="<?= inv_h($csrf) ?>">
<input type="hidden" name="action" value="create">
<label>Investigation title
<input type="text" name="title" maxlength="180" required>
</label>
<label>Exact claim to investigate
<textarea name="claim_text" maxlength="10000" required></textarea>
</label>
<label>Source URL (optional)
<input type="url" name="source_url" maxlength="2000" placeholder="https://">
</label>
<label>Background and context (optional)
<textarea name="context" maxlength="10000"></textarea>
</label>
<button type="submit">Create and Publish Investigation</button>
</form>
</div>
</section>

<section class="inv-section" id="closed">
<h2>Concluded Investigations</h2>
<?php if (!$closed): ?>
<p>No concluded investigations yet.</p>
<?php endif; ?>
<?php foreach ($closed as $item): ?>
<article class="inv-card">
<h3>#<?= (int)$item['id'] ?> — <?= inv_h((string)$item['title']) ?></h3>
<p><strong>Finding:</strong> <?= inv_h((string)$item['outcome']) ?></p>
<p><strong>Conclusion:</strong><br><?= nl2br(inv_h((string)$item['conclusion'])) ?></p>
<?php $closedFile = $caseFiles[(int)$item['id']] ?? []; ?>
<?php if ($closedFile): ?>
<section class="inv-panel">
<h4>Preserved Investigation Case File</h4>
<p><strong>Objectives:</strong><br><?= nl2br(inv_h((string)$closedFile['objectives'])) ?></p>
<p><strong>Key questions:</strong><br><?= nl2br(inv_h((string)$closedFile['key_questions'])) ?></p>
<p><strong>Evidence gaps:</strong><br><?= nl2br(inv_h((string)$closedFile['evidence_gaps'])) ?></p>
<p><strong>Investigator's notes:</strong><br><?= nl2br(inv_h((string)$closedFile['investigator_notes'])) ?></p>
<p><strong>Progress at last update:</strong> <?= inv_h((string)$closedFile['progress_status']) ?></p>
<p class="inv-muted">Last updated: <?= inv_h((string)$closedFile['updated_at']) ?></p>
</section>
<?php endif; ?>
<p class="inv-muted">Concluded: <?= inv_h((string)($item['concluded_at'] ?? 'Date unavailable')) ?></p>
</article>
<?php endforeach; ?>
</section>
</main>

<footer>
<p>ECHO Administration — Evidence over influence. Accountability at every stage.</p>
</footer>
</body>
</html>
