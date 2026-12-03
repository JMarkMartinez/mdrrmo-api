<?php
declare(strict_types=1);

/**
 * MDRRMO Emergency Reporting API
 * POST /api/incidents/create.php
 *
 * Inserts an emergency report into public.emergency_incidents.
 * Creates the required PostGIS geom value from longitude/latitude.
 * Optional photo: sent as base64 JPEG (photo_base64) and stored in
 * the photo_data / photo_mime columns.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: https://mdrrmo-constituents-x9pf.hatchable.site');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Max-Age: 86400');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode(
        $data,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    respond(405, [
        'success' => false,
        'message' => 'Use POST to submit an emergency report.'
    ]);
}

try {
    // Find db_connection.php in the common locations.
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

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException(
            'Database connection helper was not loaded.'
        );
    }

    // The website sends form fields.
    $emergencyType = trim((string)($_POST['emergency_type'] ?? ''));
    $description   = trim((string)($_POST['description'] ?? ''));
    $personsRaw    = $_POST['persons_affected'] ?? null;
    $latitudeRaw   = $_POST['latitude'] ?? null;
    $longitudeRaw  = $_POST['longitude'] ?? null;
    $accuracyRaw   = $_POST['gps_accuracy'] ?? null;
    $photoBase64   = (string)($_POST['photo_base64'] ?? '');

    $allowedTypes = [
        'Flood',
        'Fire',
        'Landslide',
        'Road Accident',
        'Medical Emergency',
        'Storm/Typhoon',
        'Earthquake',
        'Other'
    ];

    if (!in_array($emergencyType, $allowedTypes, true)) {
        respond(422, [
            'success' => false,
            'message' => 'Please select a valid emergency type.'
        ]);
    }

    if ($description === '') {
        respond(422, [
            'success' => false,
            'message' => 'Please describe the emergency.'
        ]);
    }

    if (strlen($description) > 5000) {
        respond(422, [
            'success' => false,
            'message' => 'The description must not exceed 5000 characters.'
        ]);
    }

    if (
        $personsRaw === null ||
        filter_var($personsRaw, FILTER_VALIDATE_INT) === false ||
        (int)$personsRaw < 0
    ) {
        respond(422, [
            'success' => false,
            'message' => 'Enter a valid number of persons affected.'
        ]);
    }

    if (!is_numeric($latitudeRaw) || !is_numeric($longitudeRaw)) {
        respond(422, [
            'success' => false,
            'message' => 'Valid GPS latitude and longitude are required.'
        ]);
    }

    $latitude        = (float)$latitudeRaw;
    $longitude       = (float)$longitudeRaw;
    $personsAffected = (int)$personsRaw;

    if (
        $latitude < -90 || $latitude > 90 ||
        $longitude < -180 || $longitude > 180
    ) {
        respond(422, [
            'success' => false,
            'message' => 'GPS coordinates are outside the valid range.'
        ]);
    }

    $accuracy = null;

    if ($accuracyRaw !== null && $accuracyRaw !== '') {
        if (!is_numeric($accuracyRaw) || (float)$accuracyRaw < 0) {
            respond(422, [
                'success' => false,
                'message' => 'GPS accuracy must be a non-negative number.'
            ]);
        }

        $accuracy = (float)$accuracyRaw;
    }

    /*
     * Optional photo (base64 JPEG from the website).
     * Decode it, check the size, and confirm it is really a JPEG
     * before storing it.
     */
    $photoBinary = null;
    $photoMime   = null;

    if ($photoBase64 !== '') {
        $decoded = base64_decode($photoBase64, true);

        if ($decoded === false || $decoded === '') {
            respond(422, [
                'success' => false,
                'message' => 'The photo could not be read. Please try again.'
            ]);
        }

        if (strlen($decoded) > 2 * 1024 * 1024) {
            respond(422, [
                'success' => false,
                'message' => 'The photo must not exceed 2 MB.'
            ]);
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime  = $finfo->buffer($decoded);

        if ($mime !== 'image/jpeg') {
            respond(422, [
                'success' => false,
                'message' => 'The photo must be a valid image.'
            ]);
        }

        $photoBinary = $decoded;
        $photoMime   = $mime;
    }

    $pdo = getDatabaseConnection();

    /*
     * geom is NOT NULL: build it from longitude first, then latitude,
     * using the WGS84 coordinate reference system.
     *
     * Requires the photo_data (bytea) and photo_mime (text) columns.
     */
    $sql = "
        INSERT INTO public.emergency_incidents (
            emergency_type,
            latitude,
            longitude,
            gps_accuracy,
            geom,
            description,
            persons_affected,
            photo_data,
            photo_mime,
            status,
            reported_at,
            updated_at
        )
        VALUES (
            :emergency_type,
            :latitude,
            :longitude,
            :gps_accuracy,
            ST_SetSRID(
                ST_MakePoint(:geom_longitude, :geom_latitude),
                4326
            ),
            :description,
            :persons_affected,
            :photo_data,
            :photo_mime,
            'reported',
            CURRENT_TIMESTAMP,
            CURRENT_TIMESTAMP
        )
        RETURNING incident_id, reported_at
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->bindValue(':emergency_type', $emergencyType, PDO::PARAM_STR);
    $stmt->bindValue(':latitude', $latitude);
    $stmt->bindValue(':longitude', $longitude);
    $stmt->bindValue(
        ':gps_accuracy',
        $accuracy,
        $accuracy === null ? PDO::PARAM_NULL : PDO::PARAM_STR
    );
    $stmt->bindValue(':geom_longitude', $longitude);
    $stmt->bindValue(':geom_latitude', $latitude);
    $stmt->bindValue(':description', $description, PDO::PARAM_STR);
    $stmt->bindValue(':persons_affected', $personsAffected, PDO::PARAM_INT);

    // bytea needs a stream with PDO PostgreSQL.
    $photoStream = null;
    if ($photoBinary !== null) {
        $photoStream = fopen('php://memory', 'r+');
        fwrite($photoStream, $photoBinary);
        rewind($photoStream);
        $stmt->bindParam(':photo_data', $photoStream, PDO::PARAM_LOB);
        $stmt->bindValue(':photo_mime', $photoMime, PDO::PARAM_STR);
    } else {
        $stmt->bindValue(':photo_data', null, PDO::PARAM_NULL);
        $stmt->bindValue(':photo_mime', null, PDO::PARAM_NULL);
    }

    $stmt->execute();

    // pdo_pgsql may already have consumed or replaced the stream.
    if (is_resource($photoStream)) {
        fclose($photoStream);
    }

    $incident = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$incident) {
        throw new RuntimeException(
            'The database did not return the newly created incident.'
        );
    }

    // Set photo_path to the link that serves the saved photo.
    if ($photoBinary !== null) {
        $pathStmt = $pdo->prepare(
            'UPDATE public.emergency_incidents
             SET photo_path = :photo_path
             WHERE incident_id = :incident_id'
        );
        $pathStmt->execute([
            ':photo_path'  => '/api/incidents/photo.php?id=' . (int)$incident['incident_id'],
            ':incident_id' => (int)$incident['incident_id']
        ]);
    }

    respond(201, [
        'success'     => true,
        'message'     => 'Emergency report submitted successfully.',
        'incident_id' => (int)$incident['incident_id'],
        'reported_at' => $incident['reported_at'],
        'photo_saved' => $photoBinary !== null
    ]);

} catch (Throwable $e) {
    // The real error goes to the Render logs only.
    error_log('create.php error: ' . get_class($e) . ': ' . $e->getMessage());

    respond(500, [
        'success' => false,
        'message' => 'Unable to save the emergency report. Check the Render server logs.'
    ]);
}
