<?php
/**
 * CONTRÔLEUR : ApiV1Controller
 * Routeur stateless de l'API REST v1 Partoches (auth `ptk_*`, scopes, rate limit, audit NDJSON).
 * Retourne un tableau structuré testable sans SAPI HTTP (RG-52 → RG-56, ADR-12).
 */

require_once __DIR__ . '/ApiAuthService.php';
require_once __DIR__ . '/ApiAuditLogger.php';
require_once __DIR__ . '/ApiRateLimiter.php';
require_once __DIR__ . '/ApiDocumentService.php';
require_once __DIR__ . '/ApiCatalogService.php';
require_once __DIR__ . '/ApiSongService.php';
require_once __DIR__ . '/ApiOpenApiGenerator.php';
require_once dirname(__DIR__) . '/lib/FichierIni.php';

class ApiV1Controller
{
    private mysqli $db;
    private ApiRateLimiter $rateLimiter;
    private ApiAuditLogger $auditLogger;
    private string $baseUrl;
    private string $siteTitle;
    private string $theme;
    private ApiDocumentService $documentService;
    private ApiCatalogService $catalogService;
    private ApiSongService $songService;

    public function __construct(
        mysqli $db,
        ?ApiRateLimiter $rateLimiter = null,
        ?ApiAuditLogger $auditLogger = null,
        ?string $baseUrl = null,
        ?string $dataChansonsDir = null,
        ?string $siteTitle = null
    ) {
        $this->db = $db;
        $this->rateLimiter = $rateLimiter ?? new ApiRateLimiter();
        $this->auditLogger = $auditLogger ?? new ApiAuditLogger();

        $ini = $this->loadIni();
        $resolvedUrl = $baseUrl
            ?? (!empty($_SESSION['urlSite']) ? (string)$_SESSION['urlSite'] : null)
            ?? ($ini ? $ini->m_valeur('urlSite', 'general') : null)
            ?? 'http://127.0.0.1';
        $this->baseUrl = rtrim(trim($resolvedUrl), '/');

        $resolvedTitle = $siteTitle
            ?? (!empty($_SESSION['titreSite']) ? (string)$_SESSION['titreSite'] : null)
            ?? ($ini ? $ini->m_valeur('titreSite', 'general') : null)
            ?? 'Partoches';
        $this->siteTitle = trim($resolvedTitle) !== '' ? trim($resolvedTitle) : 'Partoches';

        $themeRaw = (string)(!empty($_SESSION['themeSite']) ? $_SESSION['themeSite'] : ($ini ? ($ini->m_valeur('theme', 'general') ?? 'canopee') : 'canopee'));
        $this->theme = preg_match('/^[a-z0-9_-]+$/i', trim($themeRaw)) ? strtolower(trim($themeRaw)) : 'canopee';

        $this->documentService = new ApiDocumentService($db, $this->baseUrl, $dataChansonsDir);
        $this->catalogService = new ApiCatalogService($db, $this->baseUrl);
        $this->songService = new ApiSongService($db, $this->baseUrl, $dataChansonsDir);
    }

    public function handleRequest(
        string $method,
        string $route,
        array $query = [],
        ?string $rawBody = null,
        array $files = [],
        array $server = [],
        array $headers = []
    ): array {
        $httpMethod = strtoupper(trim($method));
        $normalizedRoute = '/' . trim($route, '/');
        if ($normalizedRoute === '//') {
            $normalizedRoute = '/';
        }
        $clientIp = (string)($server['REMOTE_ADDR'] ?? '');

        // Route publique : découverte OpenAPI 3.1.0
        if ($httpMethod === 'GET' && $normalizedRoute === '/openapi.json') {
            return [
                'status'  => 200,
                'headers' => ['Cache-Control' => 'public, max-age=300'],
                'body'    => ApiOpenApiGenerator::generate($this->baseUrl, $this->siteTitle),
                'file'    => null,
            ];
        }

        // Authentification obligatoire par clé API `ptk_*`
        $rawKey = ApiAuthService::extractRawKeyFromServer($server, $headers);
        $auth = ApiAuthService::authenticate($this->db, $rawKey, $clientIp, true);
        if ($auth === null) {
            $this->auditLogger->log([
                'method' => $httpMethod,
                'route'  => $normalizedRoute,
                'status' => 401,
                'ip'     => $clientIp,
                'reason' => 'unauthorized',
            ]);
            return $this->jsonResponse(401, [
                'success' => false,
                'error'   => 'Clé API invalide, expirée, révoquée ou manquante.',
            ]);
        }

        // Rate limiting par clé API
        $rateResult = $this->rateLimiter->check('key_' . $auth['key_id']);
        $rateHeaders = ApiRateLimiter::buildHeaders($rateResult);
        if (empty($rateResult['allowed'])) {
            $this->auditLogger->log([
                'key_id'     => $auth['key_id'],
                'key_name'   => $auth['key_name'],
                'key_prefix' => $auth['key_prefix'],
                'method'     => $httpMethod,
                'route'      => $normalizedRoute,
                'status'     => 429,
                'ip'         => $clientIp,
                'reason'     => 'rate_limited',
            ]);
            return $this->jsonResponse(429, [
                'success'     => false,
                'error'       => 'Trop de requêtes. Réessayez plus tard.',
                'retry_after' => (int)$rateResult['retry_after'],
            ], $rateHeaders);
        }

        // Contexte en mémoire uniquement (zéro session PHP active)
        $_SESSION['mysql'] = $this->db;
        $_SESSION['id'] = $auth['user_id'];
        $_SESSION['urlSite'] = $this->baseUrl;
        $_SESSION['titreSite'] = $this->siteTitle;

        try {
            $response = $this->dispatch($httpMethod, $normalizedRoute, $query, $rawBody, $files, $auth);
        } catch (\Throwable $e) {
            $response = $this->jsonResponse(500, [
                'success' => false,
                'error'   => 'Erreur interne API : ' . $e->getMessage(),
            ]);
        }

        $response['headers'] = array_merge($rateHeaders, $response['headers'] ?? []);

        $this->auditLogger->log([
            'key_id'     => $auth['key_id'],
            'key_name'   => $auth['key_name'],
            'key_prefix' => $auth['key_prefix'],
            'method'     => $httpMethod,
            'route'      => $normalizedRoute,
            'status'     => (int)$response['status'],
            'ip'         => $clientIp,
        ]);

        return $response;
    }

    private function dispatch(
        string $method,
        string $route,
        array $query,
        ?string $rawBody,
        array $files,
        array $auth
    ): array {
        $canSeeDrafts = ApiAuthService::hasScope($auth, 'songs:write') || ApiAuthService::hasScope($auth, 'songs:delete');
        $userId = (int)($auth['user_id'] ?? 1);

        // 1. Ping
        if ($route === '/ping' && $method === 'GET') {
            return $this->jsonResponse(200, [
                'success'  => true,
                'status'   => 'ok',
                'instance' => [
                    'title'   => $this->siteTitle,
                    'theme'   => $this->theme,
                    'url'     => $this->baseUrl,
                    'version' => 'v1',
                ],
                'key' => [
                    'id'         => $auth['key_id'],
                    'name'       => $auth['key_name'],
                    'prefix'     => $auth['key_prefix'],
                    'scopes'     => $auth['scopes'],
                    'expires_at' => $auth['expires_at'],
                ],
            ]);
        }

        // 2. Publication composite atomique (/songs/publish)
        if ($route === '/songs/publish' && $method === 'POST') {
            $denied = $this->requireScopes($auth, ['songs:write', 'documents:write']);
            if ($denied !== null) {
                return $denied;
            }
            $payload = $this->parseJsonBody($rawBody);
            if ($payload === null) {
                return $this->jsonResponse(400, ['success' => false, 'error' => 'Payload JSON invalide.']);
            }
            $res = $this->songService->publishComposite($payload, $userId, $this->documentService, $this->catalogService);
            return $this->jsonResponse($res['status'], $res['body']);
        }

        // 3. Collection /songs
        if ($route === '/songs') {
            if ($method === 'GET') {
                $denied = $this->requireScopes($auth, ['catalog:read']);
                if ($denied !== null) {
                    return $denied;
                }
                $data = $this->songService->listSongs($query, $canSeeDrafts);
                return $this->jsonResponse(200, array_merge(['success' => true], $data));
            }
            if ($method === 'POST') {
                $denied = $this->requireScopes($auth, ['songs:write']);
                if ($denied !== null) {
                    return $denied;
                }
                $payload = $this->parseJsonBody($rawBody);
                if ($payload === null) {
                    return $this->jsonResponse(400, ['success' => false, 'error' => 'Payload JSON invalide.']);
                }
                $res = $this->songService->createSong($payload, $userId);
                return $this->jsonResponse($res['status'], $res['body']);
            }
            return $this->methodNotAllowed();
        }

        // 4. Élément /songs/{id}
        if (preg_match('#^/songs/(\d+)$#', $route, $m)) {
            $songId = (int)$m[1];
            if ($method === 'GET') {
                $denied = $this->requireScopes($auth, ['catalog:read']);
                if ($denied !== null) {
                    return $denied;
                }
                $detail = $this->songService->getSongDetail($songId, $canSeeDrafts, $this->documentService, $this->catalogService);
                if ($detail === null) {
                    return $this->jsonResponse(404, ['success' => false, 'error' => "Chanson #{$songId} introuvable."]);
                }
                return $this->jsonResponse(200, ['success' => true, 'song' => $detail]);
            }
            if ($method === 'PATCH' || $method === 'PUT') {
                $denied = $this->requireScopes($auth, ['songs:write']);
                if ($denied !== null) {
                    return $denied;
                }
                $payload = $this->parseJsonBody($rawBody);
                if ($payload === null) {
                    return $this->jsonResponse(400, ['success' => false, 'error' => 'Payload JSON invalide.']);
                }
                $res = $this->songService->updateSong($songId, $payload);
                return $this->jsonResponse($res['status'], $res['body']);
            }
            if ($method === 'DELETE') {
                $denied = $this->requireScopes($auth, ['songs:delete']);
                if ($denied !== null) {
                    return $denied;
                }
                $res = $this->songService->deleteSong($songId);
                return $this->jsonResponse($res['status'], $res['body']);
            }
            return $this->methodNotAllowed();
        }

        // 5. Documents /songs/{id}/documents
        if (preg_match('#^/songs/(\d+)/documents$#', $route, $m)) {
            $songId = (int)$m[1];
            if ($method === 'GET') {
                $denied = $this->requireScopes($auth, ['catalog:read']);
                if ($denied !== null) {
                    return $denied;
                }
                return $this->jsonResponse(200, [
                    'success'   => true,
                    'song_id'   => $songId,
                    'documents' => $this->documentService->listSongDocuments($songId),
                ]);
            }
            if ($method === 'POST') {
                $denied = $this->requireScopes($auth, ['documents:write']);
                if ($denied !== null) {
                    return $denied;
                }
                $uploadInput = $this->extractUploadInput($rawBody, $files);
                if (!$uploadInput['ok']) {
                    return $this->jsonResponse(400, ['success' => false, 'error' => $uploadInput['error']]);
                }
                $res = $this->documentService->uploadDocument(
                    $songId,
                    $uploadInput['filename'],
                    $uploadInput['content'],
                    $userId,
                    $uploadInput['set_as_cover']
                );
                return $this->jsonResponse($res['status'], $res['body']);
            }
            return $this->methodNotAllowed();
        }

        // 6. Téléchargement /documents/{docId}/download
        if (preg_match('#^/documents/(\d+)/download$#', $route, $m)) {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            $denied = $this->requireScopes($auth, ['catalog:read']);
            if ($denied !== null) {
                return $denied;
            }
            $docId = (int)$m[1];
            $allowAudio = ApiAuthService::hasScope($auth, 'audio:read');
            $res = $this->documentService->resolveDownload($docId, $allowAudio);
            if (isset($res['file'])) {
                return [
                    'status'  => 200,
                    'headers' => [],
                    'body'    => null,
                    'file'    => $res['file'],
                ];
            }
            return $this->jsonResponse($res['status'], $res['body']);
        }

        // 7. Tags
        if ($route === '/tags') {
            if ($method === 'GET') {
                $denied = $this->requireScopes($auth, ['catalog:read']);
                if ($denied !== null) {
                    return $denied;
                }
                return $this->jsonResponse(200, [
                    'success' => true,
                    'tags'    => $this->catalogService->listTags(!$canSeeDrafts),
                ]);
            }
            if ($method === 'POST') {
                $denied = $this->requireScopes($auth, ['tags:write']);
                if ($denied !== null) {
                    return $denied;
                }
                $payload = $this->parseJsonBody($rawBody);
                if ($payload === null) {
                    return $this->jsonResponse(400, ['success' => false, 'error' => 'Payload JSON invalide.']);
                }
                $res = $this->catalogService->createTag($payload);
                return $this->jsonResponse($res['status'], $res['body']);
            }
            return $this->methodNotAllowed();
        }

        if (preg_match('#^/songs/(\d+)/tags$#', $route, $m)) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $denied = $this->requireScopes($auth, ['tags:write']);
            if ($denied !== null) {
                return $denied;
            }
            $payload = $this->parseJsonBody($rawBody);
            if ($payload === null) {
                return $this->jsonResponse(400, ['success' => false, 'error' => 'Payload JSON invalide.']);
            }
            $res = $this->catalogService->attachTagToSong((int)$m[1], $payload);
            return $this->jsonResponse($res['status'], $res['body']);
        }

        if (preg_match('#^/songs/(\d+)/tags/(\d+)$#', $route, $m)) {
            if ($method !== 'DELETE') {
                return $this->methodNotAllowed();
            }
            $denied = $this->requireScopes($auth, ['tags:write']);
            if ($denied !== null) {
                return $denied;
            }
            $res = $this->catalogService->detachTagFromSong((int)$m[1], (int)$m[2]);
            return $this->jsonResponse($res['status'], $res['body']);
        }

        // 8. Playlists
        if ($route === '/playlists') {
            if ($method === 'GET') {
                $denied = $this->requireScopes($auth, ['catalog:read']);
                if ($denied !== null) {
                    return $denied;
                }
                return $this->jsonResponse(200, [
                    'success'   => true,
                    'playlists' => $this->catalogService->listPlaylists(),
                ]);
            }
            if ($method === 'POST') {
                $denied = $this->requireScopes($auth, ['playlists:write']);
                if ($denied !== null) {
                    return $denied;
                }
                $payload = $this->parseJsonBody($rawBody);
                if ($payload === null) {
                    return $this->jsonResponse(400, ['success' => false, 'error' => 'Payload JSON invalide.']);
                }
                $res = $this->catalogService->createPlaylist($payload, $userId);
                return $this->jsonResponse($res['status'], $res['body']);
            }
            return $this->methodNotAllowed();
        }

        if (preg_match('#^/playlists/(\d+)$#', $route, $m)) {
            if ($method !== 'GET') {
                return $this->methodNotAllowed();
            }
            $denied = $this->requireScopes($auth, ['catalog:read']);
            if ($denied !== null) {
                return $denied;
            }
            $playlist = $this->catalogService->getPlaylistDetail((int)$m[1], $canSeeDrafts);
            if ($playlist === null) {
                return $this->jsonResponse(404, ['success' => false, 'error' => "Playlist #{$m[1]} introuvable."]);
            }
            return $this->jsonResponse(200, ['success' => true, 'playlist' => $playlist]);
        }

        if (preg_match('#^/playlists/(\d+)/songs$#', $route, $m)) {
            if ($method !== 'POST') {
                return $this->methodNotAllowed();
            }
            $denied = $this->requireScopes($auth, ['playlists:write']);
            if ($denied !== null) {
                return $denied;
            }
            $payload = $this->parseJsonBody($rawBody);
            if ($payload === null || empty($payload['song_id'])) {
                return $this->jsonResponse(400, ['success' => false, 'error' => 'Paramètre song_id obligatoire.']);
            }
            $ordre = isset($payload['order']) ? (int)$payload['order'] : (isset($payload['ordre']) ? (int)$payload['ordre'] : null);
            $res = $this->catalogService->addSongToPlaylist((int)$m[1], (int)$payload['song_id'], $ordre);
            return $this->jsonResponse($res['status'], $res['body']);
        }

        if (preg_match('#^/playlists/(\d+)/songs/(\d+)$#', $route, $m)) {
            if ($method !== 'DELETE') {
                return $this->methodNotAllowed();
            }
            $denied = $this->requireScopes($auth, ['playlists:write']);
            if ($denied !== null) {
                return $denied;
            }
            $res = $this->catalogService->removeSongFromPlaylist((int)$m[1], (int)$m[2]);
            return $this->jsonResponse($res['status'], $res['body']);
        }

        // 9. Liens externes
        if (preg_match('#^/songs/(\d+)/links$#', $route, $m)) {
            $songId = (int)$m[1];
            if ($method === 'GET') {
                $denied = $this->requireScopes($auth, ['catalog:read']);
                if ($denied !== null) {
                    return $denied;
                }
                return $this->jsonResponse(200, [
                    'success' => true,
                    'song_id' => $songId,
                    'links'   => $this->catalogService->listSongLinks($songId),
                ]);
            }
            if ($method === 'POST') {
                $denied = $this->requireScopes($auth, ['links:write']);
                if ($denied !== null) {
                    return $denied;
                }
                $payload = $this->parseJsonBody($rawBody);
                if ($payload === null) {
                    return $this->jsonResponse(400, ['success' => false, 'error' => 'Payload JSON invalide.']);
                }
                $res = $this->catalogService->upsertSongLink($songId, $payload, $userId);
                return $this->jsonResponse($res['status'], $res['body']);
            }
            return $this->methodNotAllowed();
        }

        if (preg_match('#^/songs/(\d+)/links/(\d+)$#', $route, $m)) {
            if ($method !== 'DELETE') {
                return $this->methodNotAllowed();
            }
            $denied = $this->requireScopes($auth, ['links:write']);
            if ($denied !== null) {
                return $denied;
            }
            $res = $this->catalogService->deleteSongLink((int)$m[1], (int)$m[2]);
            return $this->jsonResponse($res['status'], $res['body']);
        }

        // 10. Songbooks (lecture seule)
        if ($route === '/songbooks' && $method === 'GET') {
            $denied = $this->requireScopes($auth, ['catalog:read']);
            if ($denied !== null) {
                return $denied;
            }
            return $this->jsonResponse(200, [
                'success'   => true,
                'songbooks' => $this->catalogService->listSongbooks(),
            ]);
        }

        if (preg_match('#^/songbooks/(\d+)$#', $route, $m) && $method === 'GET') {
            $denied = $this->requireScopes($auth, ['catalog:read']);
            if ($denied !== null) {
                return $denied;
            }
            $songbook = $this->catalogService->getSongbookDetail((int)$m[1]);
            if ($songbook === null) {
                return $this->jsonResponse(404, ['success' => false, 'error' => "Songbook #{$m[1]} introuvable."]);
            }
            return $this->jsonResponse(200, ['success' => true, 'songbook' => $songbook]);
        }

        return $this->jsonResponse(404, [
            'success' => false,
            'error'   => "Route introuvable : {$method} {$route}",
        ]);
    }

    private function requireScopes(array $auth, array $required): ?array
    {
        $missing = [];
        foreach ($required as $scope) {
            if (!ApiAuthService::hasScope($auth, $scope)) {
                $missing[] = $scope;
            }
        }
        if (empty($missing)) {
            return null;
        }
        return $this->jsonResponse(403, [
            'success'         => false,
            'error'           => 'Permission insuffisante (scope manquant : ' . implode(', ', $missing) . ').',
            'missing_scopes'  => $missing,
        ]);
    }

    private function extractUploadInput(?string $rawBody, array $files): array
    {
        if (isset($files['file']) && is_array($files['file']) && isset($files['file']['tmp_name'])) {
            $err = (int)($files['file']['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($err !== UPLOAD_ERR_OK) {
                return ['ok' => false, 'error' => 'Erreur lors de la réception du fichier multipart.'];
            }
            $tmpPath = (string)$files['file']['tmp_name'];
            $bytes = (is_file($tmpPath)) ? @file_get_contents($tmpPath) : false;
            if ($bytes === false) {
                return ['ok' => false, 'error' => 'Impossible de lire le fichier uploadé.'];
            }
            $filename = (string)($files['file']['name'] ?? '');
            return [
                'ok'           => true,
                'filename'     => $filename,
                'content'      => $bytes,
                'set_as_cover' => true,
            ];
        }

        $payload = $this->parseJsonBody($rawBody);
        if ($payload === null) {
            return ['ok' => false, 'error' => 'Attendu : multipart/form-data (champ file) ou JSON (filename + content / content_base64).'];
        }
        $filename = trim((string)($payload['filename'] ?? ''));
        if ($filename === '') {
            return ['ok' => false, 'error' => 'Champ filename obligatoire.'];
        }
        $setAsCover = !array_key_exists('set_as_cover', $payload) || !empty($payload['set_as_cover']);

        if (isset($payload['content_base64'])) {
            $decoded = ApiSongService::decodeBase64Payload((string)$payload['content_base64']);
            if ($decoded === null) {
                return ['ok' => false, 'error' => 'content_base64 invalide.'];
            }
            return [
                'ok'           => true,
                'filename'     => $filename,
                'content'      => $decoded,
                'set_as_cover' => $setAsCover,
            ];
        }

        if (array_key_exists('content', $payload)) {
            return [
                'ok'           => true,
                'filename'     => $filename,
                'content'      => (string)$payload['content'],
                'set_as_cover' => $setAsCover,
            ];
        }

        return ['ok' => false, 'error' => 'Fournissez content ou content_base64.'];
    }

    private function parseJsonBody(?string $rawBody): ?array
    {
        if ($rawBody === null || trim($rawBody) === '') {
            return null;
        }
        $decoded = json_decode($rawBody, true);
        return is_array($decoded) ? $decoded : null;
    }

    private function methodNotAllowed(): array
    {
        return $this->jsonResponse(405, ['success' => false, 'error' => 'Méthode HTTP non autorisée pour cette route.']);
    }

    private function jsonResponse(int $status, array $body, array $headers = []): array
    {
        $defaultHeaders = [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma'        => 'no-cache',
        ];
        return [
            'status'  => $status,
            'headers' => array_merge($defaultHeaders, $headers),
            'body'    => $body,
            'file'    => null,
        ];
    }

    private function loadIni(): ?FichierIni
    {
        $iniPath = class_exists('FichierIni') ? FichierIni::getParamsIniPath() : null;
        if ($iniPath && file_exists($iniPath)) {
            $ini = new FichierIni();
            $ini->m_load_fichier($iniPath);
            return $ini;
        }
        return null;
    }
}
