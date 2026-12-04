<?php
declare(strict_types=1);

/**
 * GET /api/incidents/buzzer.php
 * Used by the ESP32 buzzer. Returns {"alarm":true} while at least one
 * report still has the status "reported" (not yet acknowledged).
 * Needs the X-Device-Key header. Put this file next to _command_common.php.
 */

require_once __DIR__ . '/_command_common.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    command_respond(405, ['success' => false, 'message' => 'Method not allowed.']);
}

// Set BUZZER_API_KEY as an environment variable on Render (different from COMMAND_API_KEY).
$expected = getenv('BUZZER_API_KEY');
if ($expected === false || $expected === '') {
    command_respond(503, ['success' => false, 'message' => 'BUZZER_API_KEY is not set on the server.']);
}

$given = (string)($_SERVER['HTTP_X_DEVICE_KEY'] ?? '');
if (!hash_equals($expected, $given)) {
    command_respond(401, ['success' => false, 'message' => 'Not authorized.']);
}

try {
    $pdo = command_db();

    $row = $pdo->query("
        SELECT COUNT(*) AS n, MAX(incident_id) AS latest
        FROM public.emergency_incidents
        WHERE status = 'reported'
    ")->fetch(PDO::FETCH_ASSOC);

    $count = (int)($row['n'] ?? 0);

    command_respond(200, [
        'success'   => true,
        'alarm'     => $count > 0,
        'count'     => $count,
        'latest_id' => $row['latest'] === null ? null : (int)$row['latest']
    ]);
} catch (Throwable $e) {
    error_log('buzzer.php error: ' . get_class($e) . ': ' . $e->getMessage());
    command_respond(500, ['success' => false, 'message' => 'Unable to check reports.']);
}
