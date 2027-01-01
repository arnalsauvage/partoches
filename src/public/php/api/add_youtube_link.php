<?php
/**
 * API Webhook : Ajout automatique d'un lien YouTube sur une chanson (RG-55)
 *
 * - Mode stateless (`PARTOCHES_API_STATELESS = true`, zéro session_start())
 * - Transition douce US-097 :
 *     1. Clés API BDD `ptk_*` (Authorization: Bearer ou X-API-Key) avec scope `links:write` (aucun fallback legacy si invalide).
 *     2. Fallback ENV `YOUTUBE_API_TOKEN` ou `params.ini` (`[api] secret_token` puis `[api] publishApiToken`) en `hash_equals()`.
 *     3. Secret en dur historique purgé.
 */

define('PARTOCHES_API_STATELESS', true);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$autoload = file_exists(dirname(__DIR__, 3) . '/autoload.php') ? dirname(__DIR__, 3) . '/autoload.php' : dirname(__DIR__, 2) . '/autoload.php';
if (file_exists($autoload)) {
    require_once $autoload;
}

require_once dirname(__DIR__) . '/lib/configMysql.php';
require_once dirname(__DIR__) . '/lib/utilssi.php';
require_once dirname(__DIR__) . '/lib/FichierIni.php';
require_once dirname(__DIR__) . '/liens/LienUrl.php';
require_once dirname(__DIR__) . '/chanson/Chanson.php';
require_once __DIR__ . '/ApiAuthService.php';
require_once __DIR__ . '/ApiAuditLogger.php';
require_once __DIR__ . '/ApiRateLimiter.php';

global $mysqli;
$db = $mysqli ?? ($_SESSION['mysql'] ?? null);
if (!($db instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['error' => 'Connexion MySQL indisponible.']);
    exit;
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $data = [];
    if ($method === 'POST') {
        $jsonInput = file_get_contents('php://input');
        $decoded = json_decode((string)$jsonInput, true);
        $data = is_array($decoded) ? $decoded : $_POST;
    } else {
        $data = $_GET;
    }

    $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
    $providedToken = ApiAuthService::extractRawKeyFromServer($_SERVER, $headers)
        ?? (isset($data['token']) ? trim((string)$data['token']) : '');
    $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $auditLogger = new ApiAuditLogger();
    $rateLimiter = new ApiRateLimiter();
    $apiKeyAuth = null;
    $effectiveUserId = 1;

    if ($providedToken !== '' && ApiAuthService::startsWithKeyPrefix($providedToken)) {
        // Validation EXCLUSIVE en BDD pour les clés préfixées ptk_*
        $apiKeyAuth = ApiAuthService::authenticate($db, $providedToken, $clientIp, true);
        if ($apiKeyAuth === null) {
            $auditLogger->log([
                'method' => $method,
                'route'  => '/php/api/add_youtube_link.php',
                'status' => 401,
                'ip'     => $clientIp,
                'reason' => 'unauthorized_ptk',
            ]);
            http_response_code(401);
            echo json_encode(['error' => 'Non autorisé : clé API invalide, expirée ou révoquée.']);
            exit;
        }

        $rateResult = $rateLimiter->check('key_' . $apiKeyAuth['key_id']);
        foreach (ApiRateLimiter::buildHeaders($rateResult) as $hName => $hVal) {
            header($hName . ': ' . $hVal);
        }
        if (empty($rateResult['allowed'])) {
            http_response_code(429);
            echo json_encode(['error' => 'Trop de requêtes. Réessayez plus tard.']);
            exit;
        }

        if (!ApiAuthService::hasScope($apiKeyAuth, 'links:write')) {
            $auditLogger->log([
                'key_id'     => $apiKeyAuth['key_id'],
                'key_name'   => $apiKeyAuth['key_name'],
                'key_prefix' => $apiKeyAuth['key_prefix'],
                'method'     => $method,
                'route'      => '/php/api/add_youtube_link.php',
                'status'     => 403,
                'ip'         => $clientIp,
                'reason'     => 'missing_scope',
            ]);
            http_response_code(403);
            echo json_encode(['error' => 'Permission insuffisante (scope manquant : links:write).']);
            exit;
        }

        $effectiveUserId = (int)$apiKeyAuth['user_id'];
        $_SESSION['id'] = $effectiveUserId;
    } else {
        // Fallback transition : ENV YOUTUBE_API_TOKEN > params.ini [api] secret_token > [api] publishApiToken
        $expectedToken = '';
        $envToken = getenv('YOUTUBE_API_TOKEN') ?: ($_ENV['YOUTUBE_API_TOKEN'] ?? $_SERVER['YOUTUBE_API_TOKEN'] ?? '');
        if (trim((string)$envToken) !== '') {
            $expectedToken = trim((string)$envToken);
        } else {
            $iniPath = class_exists('FichierIni') ? FichierIni::getParamsIniPath() : null;
            if ($iniPath && file_exists($iniPath)) {
                $ini = new FichierIni();
                $ini->m_load_fichier($iniPath);
                $iniToken = $ini->m_valeur('secret_token', 'api') ?? $ini->m_valeur('publishApiToken', 'api');
                if ($iniToken !== null && trim((string)$iniToken) !== '') {
                    $expectedToken = trim((string)$iniToken);
                }
            }
        }

        if ($expectedToken === '' || $providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            $auditLogger->log([
                'method' => $method,
                'route'  => '/php/api/add_youtube_link.php',
                'status' => 401,
                'ip'     => $clientIp,
                'reason' => 'unauthorized_legacy',
            ]);
            http_response_code(401);
            echo json_encode(['error' => 'Non autorisé : token invalide ou manquant.']);
            exit;
        }
    }

    $_SESSION['mysql'] = $db;

    // Action spéciale : Normalisation de tous les anciens 'video' vers 'Vidéo'
    if (isset($data['action']) && $data['action'] === 'normalize_types') {
        $videoType = 'Vidéo';
        $stmtNorm = $db->prepare("UPDATE lienurl SET type = ? WHERE LOWER(type) = 'video'");
        $stmtNorm->bind_param('s', $videoType);
        $stmtNorm->execute();
        $affected = (int)$stmtNorm->affected_rows;
        $stmtNorm->close();

        echo json_encode([
            'success' => true,
            'message' => "Normalisation terminée : $affected ligne(s) mise(s) à jour vers 'Vidéo'.",
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $idChanson = isset($data['idChanson']) ? (int)$data['idChanson'] : (isset($data['id']) ? (int)$data['id'] : 0);
    $url = trim((string)($data['url'] ?? ''));
    $description = trim((string)($data['description'] ?? ''));
    $type = !empty($data['type']) ? trim((string)$data['type']) : 'Vidéo';

    if ($idChanson <= 0 || empty($url)) {
        http_response_code(400);
        echo json_encode(['error' => 'Paramètres idChanson et url obligatoires.']);
        exit;
    }

    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        http_response_code(400);
        echo json_encode(['error' => 'Format d\'URL invalide.']);
        exit;
    }

    $chanson = Chanson::load($idChanson);
    if (!$chanson || $chanson->getId() <= 0) {
        http_response_code(404);
        echo json_encode(['error' => "Chanson ID $idChanson introuvable."]);
        exit;
    }

    $existant = LienUrl::chercheLienurlUrlTableId($url, 'chanson', $idChanson);
    if ($existant != null) {
        $idLien = is_array($existant) ? (int)($existant['id'] ?? $existant[0]) : 0;
        if ($idLien > 0) {
            LienUrl::modifieLienurl($idLien, $url, $type, $description, 'chanson', $idChanson, date('d/m/Y'), $effectiveUserId, 0);
        }
        $auditLogger->log([
            'method' => $method,
            'route'  => '/php/api/add_youtube_link.php',
            'status' => 200,
            'ip'     => $clientIp,
            'auth'   => $apiKeyAuth ? 'api_key' : 'legacy_token',
            'key_id' => $apiKeyAuth['key_id'] ?? null,
        ]);
        echo json_encode([
            'success'     => true,
            'message'     => 'Lien déjà présent : type et description actualisés avec succès.',
            'idChanson'   => $idChanson,
            'url'         => $url,
            'type'        => $type,
            'description' => $description,
            'mis_a_jour'  => true,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $res = LienUrl::creeLienurl(
        $url,
        $type,
        $description,
        'chanson',
        $idChanson,
        date('d/m/Y'),
        $effectiveUserId,
        0
    );

    if ($res) {
        $auditLogger->log([
            'method' => $method,
            'route'  => '/php/api/add_youtube_link.php',
            'status' => 200,
            'ip'     => $clientIp,
            'auth'   => $apiKeyAuth ? 'api_key' : 'legacy_token',
            'key_id' => $apiKeyAuth['key_id'] ?? null,
        ]);
        echo json_encode([
            'success'      => true,
            'message'      => 'Lien Vidéo associé avec succès.',
            'idChanson'    => $idChanson,
            'titreChanson' => $chanson->getNom(),
            'url'          => $url,
            'type'         => $type,
            'description'  => $description,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Échec lors de la création du lien dans la base de données.']);
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
