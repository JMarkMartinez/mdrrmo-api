<?php
declare(strict_types=1);

/**
 * POST /api/incidents/update-status.php
 * Body (JSON): { "incident_id": 5, "status": "dispatched", "responder": "Ambulance" }
 * Needs the X-API-Key header. Run add_responder_column.sql first.
 */

require_once __DIR__ . '/_command_common.php';

command_prepare(['POST']);

try {
    $input = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $id = filter_var($input['incident_id'] ?? null, FILTER_VALIDATE_INT);
    $status = (string)($input['status'] ?? '');
    $responder = isset($input['responder']) ? trim((string)$input['responder']) : '';

    $allowed = ['reported', 'acknowledged', 'dispatched', 'resolved'];

    if ($id === false || $id === null || $id < 1) {
        command_respond(422, ['success' => false, 'message' => 'A valid incident id is required.']);
    }

    if (!in_array($status, $allowed, true)) {
        command_respond(422, ['success' => false, 'message' => 'Invalid status.']);
    }

    if (strlen($responder) > 100) {
        command_respond(422, ['success' => false, 'message' => 'Responder name is too long.']);
    }

    $pdo = command_db();

    $stmt = $pdo->prepare("
        UPDATE public.emergency_incidents
        SET status = :status,
            responder = COALESCE(NULLIF(:responder, ''), responder),
            updated_at = CURRENT_TIMESTAMP
        WHERE incident_id = :id
        RETURNING incident_id, status, responder
    ");
    $stmt->bindValue(':status', $status, PDO::PARAM_STR);
    $stmt->bindValue(':responder', $responder, PDO::PARAM_STR);
    $stmt->bindValue(':id', $id, PDO::PARAM_INT);
    $stmt->execute();

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        command_respond(404, ['success' => false, 'message' => 'Incident not found.']);
    }

    command_respond(200, ['success' => true, 'incident' => $row]);
} catch (Throwable $e) {
    error_log('update-status.php error: ' . get_class($e) . ': ' . $e->getMessage());
    command_respond(500, ['success' => false, 'message' => 'Unable to update the incident.']);
}