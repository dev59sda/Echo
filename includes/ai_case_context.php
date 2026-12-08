<?php
declare(strict_types=1);

/*
 * ECHO AI Case Context
 * Prepares authorised, non-sensitive case information.
 * No database access and no official record changes.
 */

function echo_ai_prepare_case_context(array $case): array
{
    $required = ['case_id', 'title', 'claim'];

    foreach ($required as $field) {
        if (
            !isset($case[$field]) ||
            !is_string($case[$field]) ||
            trim($case[$field]) === ''
        ) {
            return [
                'success' => false,
                'message' => "Missing required field: $field"
            ];
        }
    }

    $allowed = [
        'case_id',
        'title',
        'claim',
        'objectives',
        'key_questions',
        'evidence_gaps',
        'progress_status'
    ];

    $context = [];

    foreach ($allowed as $field) {
        if (!array_key_exists($field, $case)) {
            continue;
        }

        $value = $case[$field];

        if (is_string($value)) {
            $context[$field] = mb_substr($value, 0, 5000);
        } elseif (is_array($value)) {
            $context[$field] = array_map(
                static fn($item) =>
                    is_string($item) ? mb_substr($item, 0, 1000) : '',
                array_slice($value, 0, 20)
            );
        }
    }

    return [
        'success' => true,
        'classification' => 'advisory_case_context',
        'private_evidence_included' => false,
        'official_decision_included' => false,
        'case_context' => $context
    ];
}
