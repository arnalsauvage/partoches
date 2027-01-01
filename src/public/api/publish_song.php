<?php
/**
 * API Endpoint : Publication de Chanson — Partoches Multi-Instances (RG-25, RG-55)
 *
 * - Mode stateless (`PARTOCHES_API_STATELESS = true`, zéro session_start())
 * - Transition douce US-097 :
 *     1. Clés API BDD `ptk_*` (Authorization: Bearer ou X-API-Key) — aucun fallback legacy si invalide/révoquée.
 *     2. Fallback temporaire ENV `PUBLISH_API_TOKEN` / `params.ini` via PublishSongService.
 * - Requêtes préparées & URL publique dynamique
 */

define('PARTOCHES_API_STATELESS', true);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'POST' && $method !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée. GET ou POST requis.']);
    exit;
}

require_once __DIR__ . '/../autoload.php';
require_once __DIR__ . '/../php/lib/configMysql.php';
require_once __DIR__ . '/../php/lib/utilssi.php';
if (file_exists(__DIR__ . '/../php/lib/html.php')) {
    require_once __DIR__ . '/../php/lib/html.php';
}
require_once __DIR__ . '/../php/api/PublishSongService.php';
require_once __DIR__ . '/../php/api/ApiAuthService.php';
require_once __DIR__ . '/../php/api/ApiAuditLogger.php';
require_once __DIR__ . '/../php/api/ApiRateLimiter.php';

global $mysqli;
if (!$mysqli && isset($_SESSION['mysql'])) {
    $mysqli = $_SESSION['mysql'];
}

if (!($mysqli instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Connexion MySQL indisponible.']);
    exit;
}

$headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
$rawKey = ApiAuthService::extractRawKeyFromServer($_SERVER, $headers);
$clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$auditLogger = new ApiAuditLogger();
$rateLimiter = new ApiRateLimiter();
$apiKeyAuth = null;

if ($rawKey !== null && ApiAuthService::startsWithKeyPrefix($rawKey)) {
    // Clé API préfixée ptk_* : validation EXCLUSIVE en BDD (zéro fallback legacy)
    $apiKeyAuth = ApiAuthService::authenticate($mysqli, $rawKey, $clientIp, true);
    if ($apiKeyAuth === null) {
        $auditLogger->log([
            'method' => $method,
            'route'  => '/api/publish_song.php',
            'status' => 401,
            'ip'     => $clientIp,
            'reason' => 'unauthorized_ptk',
        ]);
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Clé API invalide, expirée ou révoquée.']);
        exit;
    }

    $rateResult = $rateLimiter->check('key_' . $apiKeyAuth['key_id']);
    foreach (ApiRateLimiter::buildHeaders($rateResult) as $hName => $hVal) {
        header($hName . ': ' . $hVal);
    }
    if (empty($rateResult['allowed'])) {
        $auditLogger->log([
            'key_id'     => $apiKeyAuth['key_id'],
            'key_name'   => $apiKeyAuth['key_name'],
            'key_prefix' => $apiKeyAuth['key_prefix'],
            'method'     => $method,
            'route'      => '/api/publish_song.php',
            'status'     => 429,
            'ip'         => $clientIp,
            'reason'     => 'rate_limited',
        ]);
        http_response_code(429);
        echo json_encode(['success' => false, 'error' => 'Trop de requêtes. Réessayez plus tard.']);
        exit;
    }

    $requiredScopes = ($method === 'GET') ? ['catalog:read'] : ['songs:write', 'documents:write'];
    if (!ApiAuthService::hasAllScopes($apiKeyAuth, $requiredScopes)) {
        $auditLogger->log([
            'key_id'     => $apiKeyAuth['key_id'],
            'key_name'   => $apiKeyAuth['key_name'],
            'key_prefix' => $apiKeyAuth['key_prefix'],
            'method'     => $method,
            'route'      => '/api/publish_song.php',
            'status'     => 403,
            'ip'         => $clientIp,
            'reason'     => 'missing_scope',
        ]);
        http_response_code(403);
        echo json_encode([
            'success'         => false,
            'error'           => 'Scope manquant pour publish_song.php.',
            'required_scopes' => $requiredScopes,
        ]);
        exit;
    }

    $_SESSION['id'] = (int)$apiKeyAuth['user_id'];
} else {
    $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
    if (!PublishSongService::isAuthorizedHeader((string)$authHeader)) {
        $auditLogger->log([
            'method' => $method,
            'route'  => '/api/publish_song.php',
            'status' => 401,
            'ip'     => $clientIp,
            'reason' => 'unauthorized_legacy',
        ]);
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Authentification invalide ou manquante.']);
        exit;
    }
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

    $auditEntry = [
        'method' => $method,
        'route'  => '/api/publish_song.php',
        'status' => (int)$result['status'],
        'ip'     => $clientIp,
        'auth'   => $apiKeyAuth ? 'api_key' : 'legacy_token',
    ];
    if ($apiKeyAuth) {
        $auditEntry['key_id'] = $apiKeyAuth['key_id'];
        $auditEntry['key_name'] = $apiKeyAuth['key_name'];
        $auditEntry['key_prefix'] = $apiKeyAuth['key_prefix'];
    }
    $auditLogger->log($auditEntry);

    http_response_code($result['status']);
    echo json_encode($result['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
