<?php
declare(strict_types=1);

/*
 * ECHO AI Gateway
 * Secure configuration and request preparation only.
 * No database access and no network requests.
 */

function echo_ai_configuration(): array
{
    $key = getenv('OPENAI_API_KEY');
    $model = getenv('OPENAI_MODEL');

    return [
        'configured' =>
            is_string($key) && trim($key) !== '' &&
            is_string($model) && trim($model) !== '',
        'key_present' =>
            is_string($key) && trim($key) !== '',
        'model_present' =>
            is_string($model) && trim($model) !== '',
    ];
}

function echo_ai_prepare_request(string $instruction): array
{
    $config = echo_ai_configuration();

    if (!$config['configured']) {
        return [
            'ready' => false,
            'message' => 'AI connection is not configured.'
        ];
    }

    if (trim($instruction) === '') {
        return [
            'ready' => false,
            'message' => 'No investigation instruction supplied.'
        ];
    }

    $model = trim((string) getenv('OPENAI_MODEL'));

    return [
        'ready' => true,
        'endpoint' => 'https://api.openai.com/v1/responses',
        'headers' => [
            'Authorization: Bearer ' . trim((string) getenv('OPENAI_API_KEY')),
            'Content-Type: application/json'
        ],
        'body' => [
            'model' => $model,
            'input' => $instruction
        ]
    ];
}
