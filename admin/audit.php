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

function audit_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$records = $pdo->query(
    "SELECT a.id, a.actor_id, a.action, a.entity_type,
            a.entity_id, a.details, a.created_at,
            u.username AS administrator
     FROM audit_log a
     LEFT JOIN users u ON u.id = a.actor_id
     ORDER BY a.id DESC"
)->fetchAll(PDO::FETCH_ASSOC);

$total = count($records);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Administrative Audit Trail | ECHO</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .audit-wrap{max-width:1150px;margin:28px auto;padding:0 16px}
        .audit-summary{background:#142338;border:1px solid #2b4058;border-radius:10px;padding:18px;margin:20px 0}
        .audit-summary strong{display:block;font-size:1.7rem;margin-top:5px}
        .audit-table-wrap{overflow-x:auto;border:1px solid #2b4058;border-radius:9px}
        .audit-table{width:100%;border-collapse:collapse;min-width:850px}
        .audit-table th,.audit-table td{text-align:left;vertical-align:top;padding:12px;border-bottom:1px solid #2b4058}
        .audit-table th{background:#142338;color:#55d6a5}
        .audit-table td{overflow-wrap:anywhere}
        .audit-details{white-space:pre-wrap;max-width:420px}
        .audit-note{color:#b5c2d3;margin:16px 0}
    </style>
</head>
<body>
<header>
    <nav>
        <a href="../index.php">ECHO</a>
        <a href="index.php">Dashboard</a>
        <a href="members.php">Members</a>
        <a href="investigations.php">Investigations</a>
        <a href="findings.php">Official Findings</a>
        <a href="../intelligence.php">Intelligence</a>
        <a href="../logout.php">Sign out</a>
    </nav>
</header>

<main class="audit-wrap">
    <p class="audit-note">EVIDENCE. TRUTH. ACCOUNTABILITY.</p>
    <h1>Administrative Audit Trail</h1>
    <p>A chronological record of administrative decisions and important platform actions.</p>

    <div class="audit-summary">
        Total recorded administrative actions
        <strong><?= $total ?></strong>
    </div>

    <h2>Activity History</h2>
    <p class="audit-note">This is a read-only record. Audit entries cannot be edited or deleted from this page.</p>

    <?php if (!$records): ?>
        <p>No administrative activity has been recorded yet.</p>
    <?php else: ?>
        <div class="audit-table-wrap">
            <table class="audit-table">
                <thead>
                    <tr>
                        <th>Date and time</th>
                        <th>Administrator</th>
                        <th>Action</th>
                        <th>Record</th>
                        <th>Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $record): ?>
                        <tr>
                            <td><?= audit_h($record['created_at']) ?></td>
                            <td><?= audit_h($record['administrator'] ?? 'Account unavailable') ?> (ID <?= (int) $record['actor_id'] ?>)</td>
                            <td><?= audit_h($record['action']) ?></td>
                            <td><?= audit_h($record['entity_type']) ?> #<?= (int) $record['entity_id'] ?></td>
                            <td class="audit-details"><?= audit_h($record['details']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <p><a href="index.php">Return to Administrator Control Centre</a></p>
    <p class="audit-note">ECHO Administration — Evidence over influence. Accountability at every stage.</p>
</main>
</body>
</html>
