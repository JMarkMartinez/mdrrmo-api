<?php
declare(strict_types=1);

/**
 * GET /api/incidents/photo.php?id=5
 * Serves the photo saved for an incident (photo_data / photo_mime).
 * Put this file in the same folder as create.php.
 */

function fail(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    echo $message;
    exit;
}

try {
    $dbCandidates = [
        __DIR__ . '/../../src/db_connection.php',
        __DIR__ . '/../../../src/db_connection.php',
        __DIR__ . '/../src/db_connection.php',
    ];

    $dbFile = null;
    foreach ($dbCandidates as $candidate) {
        if (is_file($candidate)) {
            $dbFile = $candidate;
            break;
        }
    }

    if ($dbFile === null) {
        throw new RuntimeException('db_connection.php not found.');
    }

    require_once $dbFile;

    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id === false || $id === null || $id < 1) {
        fail(400, 'A valid incident id is required.');
    }

    $pdo  = getDatabaseConnection();
    $stmt = $pdo->prepare(
        'SELECT photo_data, photo_mime
         FROM public.emergency_incidents
         WHERE incident_id = :id'
    );
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $stmt->bindColumn(1, $photoData, PDO::PARAM_LOB);
    $stmt->bindColumn(2, $photoMime);

    if (!$stmt->fetch(PDO::FETCH_BOUND) || $photoData === null) {
        fail(404, 'No photo for this incident.');
    }

    $bytes = is_resource($photoData) ? stream_get_contents($photoData) : (string)$photoData;

    header('Content-Type: ' . ($photoMime ?: 'image/jpeg'));
    header('Content-Length: ' . strlen($bytes));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=300');
    echo $bytes;
} catch (Throwable $e) {
    error_log('photo.php error: ' . get_class($e) . ': ' . $e->getMessage());
    fail(500, 'Unable to load the photo.');
}