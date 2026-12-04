<?php
declare(strict_types=1);

/**
 * GET /api/incidents/list.php
 * Returns the latest incidents for the MDRRMO Command Center.
 * Needs the X-API-Key header. Run add_responder_column.sql first.
 */

require_once __DIR__ . '/_command_common.php';

command_prepare(['GET']);

try {
    $pdo = command_db();

    $rows = $pdo->query("
        SELECT
            incident_id,
            emergency_type,
            description,
            persons_affected,
            latitude,
            longitude,
            gps_accuracy,
            status,
            responder,
            reported_at::text AS reported_at,
            updated_at::text AS updated_at,
            photo_path,
            (photo_data IS NOT NULL) AS has_photo
        FROM public.emergency_incidents
        ORDER BY incident_id DESC
        LIMIT 300
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $r['incident_id']      = (int)$r['incident_id'];
        $r['persons_affected'] = (int)$r['persons_affected'];
        $r['latitude']         = $r['latitude'] === null ? null : (float)$r['latitude'];
        $r['longitude']        = $r['longitude'] === null ? null : (float)$r['longitude'];
        $r['gps_accuracy']     = $r['gps_accuracy'] === null ? null : (float)$r['gps_accuracy'];
        $r['has_photo']        = in_array($r['has_photo'], [true, 't', 'true', '1', 1], true);

        if ($r['has_photo'] && empty($r['photo_path'])) {
            $r['photo_path'] = '/api/incidents/photo.php?id=' . $r['incident_id'];
        }
    }
    unset($r);

    command_respond(200, ['success' => true, 'count' => count($rows), 'incidents' => $rows]);
} catch (Throwable $e) {
    error_log('list.php error: ' . get_class($e) . ': ' . $e->getMessage());
    command_respond(500, ['success' => false, 'message' => 'Unable to load incidents.']);
}
