<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

if (empty($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

$stmt = $pdo->prepare(
    "SELECT role, status FROM users WHERE id = ? LIMIT 1"
);
$stmt->execute([(int)$_SESSION['user_id']]);
$currentUser = $stmt->fetch(PDO::FETCH_ASSOC);

if (
    !$currentUser ||
    $currentUser['role'] !== 'admin' ||
    $currentUser['status'] !== 'active'
) {
    http_response_code(403);
    exit('Access denied. Active ECHO administrators only.');
}

function members_h(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (empty($_SESSION['admin_members_csrf'])) {
    $_SESSION['admin_members_csrf'] = bin2hex(random_bytes(32));
}
$csrf = (string)$_SESSION['admin_members_csrf'];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        $message = 'Security check failed. Reload the page and try again.';
    } else {
        $actorStmt = $pdo->prepare(
            "SELECT role, status FROM users WHERE id = ? LIMIT 1"
        );
        $actorStmt->execute([(int)$_SESSION['user_id']]);
        $actor = $actorStmt->fetch(PDO::FETCH_ASSOC);

        if (!$actor || $actor['role'] !== 'admin' || $actor['status'] !== 'active') {
            http_response_code(403);
            exit('Access denied. Active ECHO administrators only.');
        }

        $action = (string)($_POST['action'] ?? '');
        $memberId = (int)($_POST['member_id'] ?? 0);
        $reason = trim((string)($_POST['reason'] ?? ''));

        if (!in_array($action, ['suspend', 'reactivate'], true) || $memberId < 1) {
            $message = 'Invalid member action.';
        } elseif ($reason === '' || strlen($reason) > 5000) {
            $message = 'A reason is required, up to 5000 characters.';
        } elseif ($memberId === (int)$_SESSION['user_id']) {
            $message = 'You cannot change your own account status.';
        } else {
            $targetStmt = $pdo->prepare(
                "SELECT id, username, role, status FROM users WHERE id = ? LIMIT 1"
            );
            $targetStmt->execute([$memberId]);
            $targetMember = $targetStmt->fetch(PDO::FETCH_ASSOC);

            if (!$targetMember) {
                $message = 'Member account not found.';
            } elseif ($targetMember['role'] === 'admin') {
                $message = 'Administrator accounts are protected from these actions.';
            } elseif (
                ($action === 'suspend' && $targetMember['status'] !== 'active') ||
                ($action === 'reactivate' && $targetMember['status'] !== 'suspended')
            ) {
                $message = 'The account status has changed. Reload the page.';
            } else {
                try {
                    $pdo->beginTransaction();

                    $newStatus = $action === 'suspend' ? 'suspended' : 'active';
                    $oldStatus = $action === 'suspend' ? 'active' : 'suspended';

                    $update = $pdo->prepare(
                        "UPDATE users SET status = ?
                         WHERE id = ? AND status = ? AND role <> 'admin'"
                    );
                    $update->execute([$newStatus, $memberId, $oldStatus]);

                    if ($update->rowCount() !== 1) {
                        throw new RuntimeException('Account status was not changed.');
                    }

                    $audit = $pdo->prepare("
                        INSERT INTO audit_log
                        (actor_id, action, entity_type, entity_id, details)
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $audit->execute([
                        (int)$_SESSION['user_id'],
                        $action . '_member',
                        'user',
                        $memberId,
                        'username=' . $targetMember['username'] . '; reason=' . $reason
                    ]);

                    $pdo->commit();
                    $message = $action === 'suspend'
                        ? 'Member account suspended successfully.'
                        : 'Member account reactivated successfully.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('ECHO member status action failed.');
                    $message = 'The account action could not be completed. No change was saved.';
                }
            }
        }
    }
}

$members = $pdo->query(
    "SELECT id, username, email, role, status, created_at
     FROM users
     ORDER BY id ASC"
)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#10243a">
    <title>Member Management — ECHO</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .admin-main{max-width:1150px;margin:35px auto;padding:0 20px 60px}
        .admin-heading{margin-bottom:28px}
        .admin-heading h1{font-size:clamp(2rem,5vw,3rem);margin:8px 0}
        .admin-heading p,.admin-note{color:var(--muted)}
        .admin-panel{background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:20px;overflow-x:auto}
        .admin-table{width:100%;border-collapse:collapse;text-align:left}
        .admin-table th,.admin-table td{padding:12px;border-bottom:1px solid var(--border);vertical-align:top}
        .admin-table th{color:var(--accent)}
        .member-action-form{min-width:210px;display:grid;gap:8px}
        .member-action-form textarea{width:100%;min-height:58px;padding:8px;border:1px solid var(--border);border-radius:6px;background:var(--surface);color:var(--text);font:inherit}
        .member-action-form button{padding:8px 12px;border:0;border-radius:6px;background:var(--accent);color:#10243a;font-weight:bold}
        .admin-message{padding:12px;margin:16px 0;border:1px solid var(--border);border-radius:8px}
        @media(max-width:650px){.admin-table{font-size:.85rem}.admin-panel{padding:12px}}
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

<main class="admin-main">
    <section class="admin-heading">
        <p class="eyebrow">EVIDENCE. TRUTH. ACCOUNTABILITY.</p>
        <h1>Member Management</h1>
        <p>Registered ECHO accounts and their current access status.</p>
        <p class="admin-note">Manage member access carefully. Every suspension and reactivation requires a reason and is recorded in the audit log. Administrator accounts are protected.</p>
    </section>

    <?php if ($message !== ''): ?>
        <p class="admin-message" role="status"><?= members_h($message) ?></p>
    <?php endif; ?>

    <section class="admin-panel">
        <h2>Registered Members (<?= count($members) ?>)</h2>
        <?php if (!$members): ?>
            <p>No registered accounts found.</p>
        <?php else: ?>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th>Account Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($members as $member): ?>
                    <tr>
                        <td><?= (int)$member['id'] ?></td>
                        <td><?= members_h($member['username']) ?></td>
                        <td><?= members_h($member['email']) ?></td>
                        <td><?= members_h($member['role']) ?></td>
                        <td><?= members_h($member['status']) ?></td>
                        <td><?= members_h($member['created_at']) ?></td>
                        <td>
                            <?php if ($member['role'] === 'admin'): ?>
                                <span class="admin-note">Protected administrator account</span>
                            <?php elseif ($member['status'] === 'active'): ?>
                                <form method="post" class="member-action-form">
                                    <input type="hidden" name="csrf" value="<?= members_h($csrf) ?>">
                                    <input type="hidden" name="action" value="suspend">
                                    <input type="hidden" name="member_id" value="<?= (int)$member['id'] ?>">
                                    <textarea name="reason" maxlength="5000" required placeholder="Reason for suspension"></textarea>
                                    <button type="submit">Suspend Member</button>
                                </form>
                            <?php else: ?>
                                <form method="post" class="member-action-form">
                                    <input type="hidden" name="csrf" value="<?= members_h($csrf) ?>">
                                    <input type="hidden" name="action" value="reactivate">
                                    <input type="hidden" name="member_id" value="<?= (int)$member['id'] ?>">
                                    <textarea name="reason" maxlength="5000" required placeholder="Reason for reactivation"></textarea>
                                    <button type="submit">Reactivate Member</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</main>

<footer>
    <p>ECHO Administration — Evidence over influence. Accountability at every stage.</p>
</footer>
</body>
</html>
