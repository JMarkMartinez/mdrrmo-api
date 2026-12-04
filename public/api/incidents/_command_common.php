<?php
declare(strict_types=1);

/**
 * Shared helpers for the Command Center endpoints (list.php, update-status.php).
 * Put this file in the same folder as create.php.
 */

const COMMAND_ORIGIN = 'https://mdrrmo-command-b6x1.hatchable.site';

function command_respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function command_prepare(array $methods): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: ' . COMMAND_ORIGIN);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: ' . implode(', ', $methods) . ', OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-API-Key');
    header('Access-Control-Max-Age: 86400');

    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(204);
        exit;
    }

    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        header('Allow: ' . implode(', ', $methods) . ', OPTIONS');
        command_respond(405, ['success' => false, 'message' => 'Method not allowed.']);
    }

    // The key is set as the COMMAND_API_KEY environment variable on Render.
    $expected = getenv('COMMAND_API_KEY');
    if ($expected === false || $expected === '') {
        command_respond(503, ['success' => false, 'message' => 'COMMAND_API_KEY is not set on the server.']);
    }

    $given = (string)($_SERVER['HTTP_X_API_KEY'] ?? '');
    if (!hash_equals($expected, $given)) {
        command_respond(401, ['success' => false, 'message' => 'Not authorized.']);
    }
}

function command_db(): PDO
{
    $candidates = [
        __DIR__ . '/../../src/db_connection.php',
        __DIR__ . '/../../../src/db_connection.php',
        __DIR__ . '/../src/db_connection.php',
    ];

    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;
            return getDatabaseConnection();
        }
    }

    throw new RuntimeException('db_connection.php not found.');
}