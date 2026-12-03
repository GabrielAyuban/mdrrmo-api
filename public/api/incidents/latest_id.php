<?php
declare(strict_types=1);

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

/**
 * MDRRMO Response Emergency System
 * ESP32 Buzzer Trigger API
 *
 * Endpoint: GET /api/incidents/latest_id.php
 *
 * Lightweight endpoint for the physical ESP32 buzzer to poll.
 * Returns only the newest incident's id and status — small payload,
 * fast to parse on a microcontroller.
 *
 * Optional query parameter:
 * ?status=reported   (only consider incidents with this status "new")
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

function mdrrmoLatestIdResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    mdrrmoLatestIdResponse(405, [
        'success' => false,
        'message' => 'Use GET to check for the latest incident.',
    ]);
}

try {
    $databaseFile = dirname(__DIR__, 3) . '/src/db_connection.php';

    if (!is_file($databaseFile) || !is_readable($databaseFile)) {
        throw new RuntimeException(
            'Database connection helper not found or unreadable: ' . $databaseFile
        );
    }

    require_once $databaseFile;

    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException('getDatabaseConnection() is not defined.');
    }

    $pdo = getDatabaseConnection();

    if (!$pdo instanceof PDO) {
        throw new RuntimeException('Database helper did not return a valid PDO connection.');
    }

    $statusFilter = isset($_GET['status']) ? trim((string)$_GET['status']) : '';

    $sql = '
        SELECT incident_id, emergency_type, status, reported_at
        FROM public.emergency_incidents
    ';

    $params = [];

    if ($statusFilter !== '') {
        $sql .= ' WHERE LOWER(status) = LOWER(:status)';
        $params['status'] = $statusFilter;
    }

    $sql .= ' ORDER BY reported_at DESC NULLS LAST, incident_id DESC LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        mdrrmoLatestIdResponse(200, [
            'success'     => true,
            'has_incident' => false,
            'latest_incident_id' => 0,
        ]);
    }

    mdrrmoLatestIdResponse(200, [
        'success'            => true,
        'has_incident'       => true,
        'latest_incident_id' => (int)$row['incident_id'],
        'emergency_type'     => $row['emergency_type'],
        'status'             => $row['status'],
        'reported_at'        => $row['reported_at'],
    ]);

} catch (Throwable $e) {
    error_log('MDRRMO latest_id API error: ' . $e->getMessage());
    mdrrmoLatestIdResponse(500, [
        'success' => false,
        'message' => 'Unable to check for the latest incident.',
    ]);
}
