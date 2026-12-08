<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT username, role, status FROM users WHERE id = ? LIMIT 1"
);
$stmt->execute([(int)$_SESSION['user_id']]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin || $admin['role'] !== 'admin' || $admin['status'] !== 'active') {
    http_response_code(403);
    exit('Access denied. Active ECHO administrators only.');
}

function admin_h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function admin_count(PDO $pdo, string $sql): int {
    return (int)$pdo->query($sql)->fetchColumn();
}

$stats = [
    'Total members' => admin_count($pdo, "SELECT COUNT(*) FROM users"),
    'Active members' => admin_count($pdo, "SELECT COUNT(*) FROM users WHERE status = 'active'"),
    'All claims' => admin_count($pdo, "SELECT COUNT(*) FROM intel_claims"),
    'Open claims' => admin_count($pdo, "SELECT COUNT(*) FROM intel_claims WHERE status = 'open'"),
    'Pending claims' => admin_count($pdo, "SELECT COUNT(*) FROM intel_claims WHERE status = 'pending'"),
    'Private evidence awaiting decision' => admin_count($pdo, "SELECT COUNT(*) FROM intel_contributions WHERE status IN ('pending','needs_info')"),
    'Investigations' => admin_count($pdo, "SELECT COUNT(*) FROM intel_claims WHERE status IN ('pending','open','closed')"),
    'Evidence records' => admin_count($pdo, "SELECT COUNT(*) FROM evidence"),
    'Bounty proposals' => admin_count($pdo, "SELECT COUNT(*) FROM bounty_proposals"),
    'Reward records' => admin_count($pdo, "SELECT COUNT(*) FROM rewards_ledger"),
];

$recentActivity = $pdo->query(
    "SELECT a.action, a.entity_type, a.entity_id, a.details,
            a.created_at, u.username
     FROM audit_log a
     LEFT JOIN users u ON u.id = a.actor_id
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT 10"
)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#10243a">
    <title>Administrator Control Centre — ECHO</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .admin-main{max-width:1150px;margin:35px auto;padding:0 20px 60px}
        .admin-heading{margin-bottom:28px}
        .admin-heading h1{font-size:clamp(2rem,5vw,3rem);margin:8px 0}
        .admin-heading p{color:var(--muted)}
        .admin-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:15px}
        .admin-card{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:20px}
        .admin-card h2{font-size:1rem;color:var(--muted);margin:0 0 10px}
        .admin-number{font-size:2rem;font-weight:800;color:var(--accent)}
        .admin-section{margin-top:35px}
        .admin-section h2{font-size:1.35rem}
        .admin-panel{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:20px;overflow-x:auto}
        .admin-table{width:100%;border-collapse:collapse;text-align:left}
        .admin-table th,.admin-table td{padding:12px;border-bottom:1px solid var(--border);vertical-align:top}
        .admin-table th{color:var(--accent)}
        .admin-links{display:flex;flex-wrap:wrap;gap:12px}
        .admin-links a{border:1px solid var(--border);border-radius:8px;padding:12px 16px}
        .admin-links a:hover{border-color:var(--accent);color:var(--accent)}
        .admin-note{color:var(--muted);font-size:.9rem}
        @media(max-width:600px){.admin-table{font-size:.85rem}.admin-panel{padding:12px}}
    </style>
</head>
<body>
<header class="site-header">
    <a class="brand" href="../index.php">ECHO</a>
    <nav aria-label="Administrator navigation">
        <a href="index.php">Dashboard</a>
        <a href="../intelligence.php">Intelligence</a>
        <a href="../index.php">Public website</a>
        <a href="../logout.php">Sign out</a>
    </nav>
</header>

<main class="admin-main">
    <section class="admin-heading">
        <p class="eyebrow">EVIDENCE. TRUTH. ACCOUNTABILITY.</p>
        <h1>Administrator Control Centre</h1>
        <p>Welcome, <?= admin_h((string)$admin['username']) ?>.
           This is the private operational area of ECHO.</p>
        <p class="admin-note">Dashboard access: active administrator. This first version is read-only.</p>
    </section>

    <section class="admin-section">
        <h2>Platform Overview</h2>
        <div class="admin-grid">
            <?php foreach ($stats as $label => $value): ?>
                <article class="admin-card">
                    <h2><?= admin_h($label) ?></h2>
                    <div class="admin-number"><?= $value ?></div>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="admin-section">
        <h2>Administration</h2>
        <div class="admin-panel">
            <div class="admin-links">
                <a href="../intelligence.php">Evidence and claim moderation</a>
                <a href="members.php">Member Management</a>
                <a href="investigations.php">Investigation Management</a>
                <a href="findings.php">Official Findings Management</a>
                <a href="audit.php">Administrative Audit Trail</a>
            </div>
        </div>
    </section>

    <section class="admin-section">
        <h2>Recent Administrative Activity</h2>
        <div class="admin-panel">
            <?php if (!$recentActivity): ?>
                <p>No administrative activity has been recorded yet.</p>
            <?php else: ?>
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Administrator</th>
                            <th>Action</th>
                            <th>Record</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentActivity as $activity): ?>
                        <tr>
                            <td><?= admin_h((string)$activity['created_at']) ?></td>
                            <td><?= admin_h((string)($activity['username'] ?? 'Unknown')) ?></td>
                            <td><?= admin_h((string)$activity['action']) ?></td>
                            <td><?= admin_h((string)$activity['entity_type']) ?>
                                #<?= (int)$activity['entity_id'] ?></td>
                            <td><?= admin_h((string)$activity['details']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </section>
</main>

<footer>
    <p>ECHO Administration — Evidence over influence. Accountability at every stage.</p>
</footer>
</body>
</html>
