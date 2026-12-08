<?php
declare(strict_types=1);

/*
 * ECHO AI Case Access
 * Requires the existing bootstrap.php to be loaded.
 * Active administrators and reviewers only.
 */

require_once __DIR__ . '/ai_case_context.php';

function echo_ai_load_case_for_analysis(
    PDO $pdo,
    int $claimId
): array {
    if (!isset($_SESSION['user_id'])) {
        return [
            'success' => false,
            'status' => 'not_authenticated'
        ];
    }

    $userStmt = $pdo->prepare(
        "SELECT role, status FROM users WHERE id = ? LIMIT 1"
    );
    $userStmt->execute([(int) $_SESSION['user_id']]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$user ||
        $user['status'] !== 'active' ||
        !in_array($user['role'], ['admin', 'reviewer'], true)
    ) {
        return [
            'success' => false,
            'status' => 'access_denied'
        ];
    }

    if ($claimId < 1) {
        return [
            'success' => false,
            'status' => 'invalid_case'
        ];
    }

    $stmt = $pdo->prepare(
        "SELECT
            c.id,
            c.title,
            c.claim_text,
            f.objectives,
            f.key_questions,
            f.evidence_gaps,
            f.progress_status
         FROM intel_claims c
         LEFT JOIN intel_case_files f ON f.claim_id = c.id
         WHERE c.id = ? AND c.status = 'open'
         LIMIT 1"
    );

    $stmt->execute([$claimId]);
    $case = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$case) {
        return [
            'success' => false,
            'status' => 'case_not_found_or_not_open'
        ];
    }

    $prepared = echo_ai_prepare_case_context([
        'case_id' => 'ECHO-' . str_pad(
            (string) $case['id'], 5, '0', STR_PAD_LEFT
        ),
        'title' => $case['title'],
        'claim' => $case['claim_text'],
        'objectives' => $case['objectives'] ?? '',
        'key_questions' => $case['key_questions'] ?? '',
        'evidence_gaps' => $case['evidence_gaps'] ?? '',
        'progress_status' => $case['progress_status'] ?? ''
    ]);

    if (!$prepared['success']) {
        return [
            'success' => false,
            'status' => 'case_preparation_failed'
        ];
    }

    return [
        'success' => true,
        'status' => 'advisory_context_prepared',
        'requester_id' => (int) $_SESSION['user_id'],
        'case_context' => $prepared
    ];
}
