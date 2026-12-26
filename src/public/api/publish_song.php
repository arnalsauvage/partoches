<?php
/**
 * API Endpoint : Publication de Chanson — Partoches Multi-Instances (RG-25)
 *
 * - Zéro session_start() (compatible Hostinger REX-07)
 * - Authentification Bearer token (ENV / params.ini via PublishSongService)
 * - Requêtes préparées & URL publique dynamique
 */

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'POST' && $method !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée. GET ou POST requis.']);
    exit;
}

require_once __DIR__ . '/../php/lib/configMysql.php';
require_once __DIR__ . '/../php/lib/utilssi.php';
if (file_exists(__DIR__ . '/../php/lib/html.php')) {
    require_once __DIR__ . '/../php/lib/html.php';
}
require_once __DIR__ . '/../php/api/PublishSongService.php';

$headers = function_exists('getallheaders') ? getallheaders() : [];
$authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? '');

if (!PublishSongService::isAuthorizedHeader((string)$authHeader)) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentification invalide ou manquante.']);
    exit;
}

global $mysqli;
if (!$mysqli && isset($_SESSION['mysql'])) {
    $mysqli = $_SESSION['mysql'];
}

if (!$mysqli) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Connexion MySQL indisponible.']);
    exit;
}

try {
    $service = new PublishSongService($mysqli);

    if ($method === 'GET') {
        $result = $service->getCoverByTitle((string)($_GET['title'] ?? ''));
    } else {
        $rawInput = file_get_contents('php://input');
        $data = json_decode((string)$rawInput, true);
        if (!is_array($data)) {
            $result = ['status' => 400, 'body' => ['success' => false, 'error' => 'Payload JSON invalide.']];
        } else {
            $result = $service->publishSong($data);
        }
    }

    http_response_code($result['status']);
    echo json_encode($result['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
