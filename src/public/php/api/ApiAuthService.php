<?php
/**
 * SERVICE : ApiAuthService
 * Extraction et vérification en temps constant des clés API `ptk_*` (ADR-12, RG-49, RG-52).
 */

require_once __DIR__ . '/ApiKeyRepository.php';
require_once __DIR__ . '/ApiKeyService.php';

class ApiAuthService
{
    /**
     * Extrait un token brut depuis Authorization: Bearer <token> ou X-API-Key.
     */
    public static function extractRawKeyFromServer(?array $server = null, ?array $headers = null): ?string
    {
        $srv = $server ?? $_SERVER;
        $hdr = $headers ?? (function_exists('getallheaders') ? (getallheaders() ?: []) : []);

        $normalizedHeaders = [];
        foreach ($hdr as $k => $v) {
            $normalizedHeaders[strtolower((string)$k)] = trim((string)$v);
        }

        $authHeader = '';
        if (!empty($srv['HTTP_AUTHORIZATION'])) {
            $authHeader = trim((string)$srv['HTTP_AUTHORIZATION']);
        } elseif (!empty($srv['REDIRECT_HTTP_AUTHORIZATION'])) {
            $authHeader = trim((string)$srv['REDIRECT_HTTP_AUTHORIZATION']);
        } elseif (!empty($normalizedHeaders['authorization'])) {
            $authHeader = $normalizedHeaders['authorization'];
        }

        if ($authHeader !== '' && preg_match('/^Bearer\s+(\S+)$/i', $authHeader, $matches)) {
            return trim($matches[1]);
        }

        $xApiKey = '';
        if (!empty($srv['HTTP_X_API_KEY'])) {
            $xApiKey = trim((string)$srv['HTTP_X_API_KEY']);
        } elseif (!empty($normalizedHeaders['x-api-key'])) {
            $xApiKey = $normalizedHeaders['x-api-key'];
        }

        return $xApiKey !== '' ? $xApiKey : null;
    }

    /**
     * Indique si une chaîne correspond au format d'une clé API préfixée `ptk_`.
     */
    public static function isPrefixedApiKey(string $rawKey): bool
    {
        return (bool)preg_match('/^ptk_[a-f0-9]{8}_[a-f0-9]{48}$/', trim($rawKey));
    }

    /**
     * Indique si une chaîne commence par le préfixe réservé `ptk_` (même malformée).
     */
    public static function startsWithKeyPrefix(string $rawKey): bool
    {
        return str_starts_with(trim($rawKey), ApiKeyService::KEY_PREFIX_TAG);
    }

    /**
     * Authentifie une clé API `ptk_*` contre la table `api_key`.
     * Retourne le contexte auth (sans `key_hash`) ou null si invalide/révoquée/expirée.
     */
    public static function authenticate(
        mysqli $db,
        ?string $rawKey,
        string $clientIp = '',
        bool $recordUsage = true
    ): ?array {
        if ($rawKey === null) {
            return null;
        }
        $cleanKey = trim($rawKey);
        if (!self::isPrefixedApiKey($cleanKey)) {
            return null;
        }

        $prefix = substr($cleanKey, 0, 12); // ptk_ + 8 hex
        $row = ApiKeyRepository::findByPrefixWithHash($db, $prefix);
        if ($row === null) {
            return null;
        }

        if (empty($row['is_active'])) {
            return null;
        }

        if (!empty($row['expires_at'])) {
            $expTs = strtotime((string)$row['expires_at']);
            if ($expTs !== false && $expTs <= time()) {
                return null;
            }
        }

        $expectedHash = (string)($row['key_hash'] ?? '');
        $providedHash = hash('sha256', $cleanKey);
        if ($expectedHash === '' || !hash_equals($expectedHash, $providedHash)) {
            return null;
        }

        $keyId = (int)$row['id'];
        if ($recordUsage && $keyId > 0) {
            ApiKeyRepository::recordUsage($db, $keyId, $clientIp);
        }

        $scopes = ApiKeyService::decodeScopes((string)($row['scopes'] ?? '[]'));

        return [
            'auth_type'  => 'api_key',
            'key_id'     => $keyId,
            'key_name'   => (string)$row['name'],
            'key_prefix' => (string)$row['key_prefix'],
            'user_id'    => (int)($row['user_id'] ?? 1),
            'user_login' => (string)($row['user_login'] ?? ''),
            'scopes'     => $scopes,
            'expires_at' => $row['expires_at'] ?? null,
        ];
    }

    public static function hasScope(array $auth, string $scope): bool
    {
        $scopes = $auth['scopes'] ?? [];
        return is_array($scopes) && in_array($scope, $scopes, true);
    }

    public static function hasAllScopes(array $auth, array $requiredScopes): bool
    {
        foreach ($requiredScopes as $scope) {
            if (!self::hasScope($auth, (string)$scope)) {
                return false;
            }
        }
        return true;
    }
}
