<?php
/**
 * SERVICE : ApiKeyService
 * Logique métier des clés API homelab : scopes granulaires, presets 1 clic,
 * génération cryptographique SHA-256 et contrôle super-admin (ADR-12, RG-49 → RG-51).
 */

require_once __DIR__ . '/ApiKeyRepository.php';

class ApiKeyService
{
    public const KEY_PREFIX_TAG = 'ptk_';

    public const SCOPES = [
        'catalog:read' => [
            'label'       => 'Lecture catalogue',
            'description' => 'Consulter chansons, documents non-audio, tags, playlists, liens et songbooks.',
        ],
        'audio:read' => [
            'label'       => 'Lecture audio',
            'description' => 'Télécharger les fichiers audio (MP3, WAV, OGG, M4A, FLAC).',
        ],
        'songs:write' => [
            'label'       => 'Écriture chansons',
            'description' => 'Créer et modifier les fiches chansons (brouillon par défaut).',
        ],
        'documents:write' => [
            'label'       => 'Écriture documents',
            'description' => 'Déposer des fichiers versionnés (.crd, .pdf, pochettes, bureautique, audio).',
        ],
        'tags:write' => [
            'label'       => 'Écriture tags',
            'description' => 'Créer, attacher et détacher des tags sur les chansons.',
        ],
        'playlists:write' => [
            'label'       => 'Écriture playlists',
            'description' => 'Créer des playlists et ajouter/retirer des morceaux.',
        ],
        'links:write' => [
            'label'       => 'Écriture liens',
            'description' => 'Ajouter, mettre à jour et supprimer des liens externes (YouTube, tutos...).',
        ],
        'songs:delete' => [
            'label'       => 'Suppression chansons',
            'description' => 'Supprimer définitivement une chanson et ses fichiers associés.',
        ],
    ];

    public const PRESETS = [
        'readonly' => [
            'label'  => 'Lecture seule',
            'scopes' => ['catalog:read'],
        ],
        'editor' => [
            'label'  => 'Script / Éditeur',
            'scopes' => [
                'catalog:read',
                'audio:read',
                'songs:write',
                'documents:write',
                'tags:write',
                'playlists:write',
                'links:write',
            ],
        ],
        'admin' => [
            'label'  => 'Admin complet',
            'scopes' => [
                'catalog:read',
                'audio:read',
                'songs:write',
                'documents:write',
                'tags:write',
                'playlists:write',
                'links:write',
                'songs:delete',
            ],
        ],
    ];

    /**
     * Réservé strictement au super-admin (`privilege >= 3` ou compte `loginParam`, aligné sur menu.php:98).
     * Ne PAS utiliser estAdmin() car il accepte PRIVILEGE_EDITEUR (2).
     */
    public static function canManageApiKeys(): bool
    {
        $privAdmin = (int)($GLOBALS['PRIVILEGE_ADMIN'] ?? 3);
        $hasAdminPrivilege = function_exists('aDroits')
            ? aDroits($privAdmin)
            : ((int)($_SESSION['privilege'] ?? 0) >= $privAdmin);
        if ($hasAdminPrivilege) {
            return true;
        }
        $user = trim((string)($_SESSION['user'] ?? ''));
        $loginParam = trim((string)($_SESSION['loginParam'] ?? ''));
        return ($user !== '' && $user !== 'invite' && $loginParam !== '' && $user === $loginParam);
    }

    /**
     * Filtre et dédoublonne les scopes contre le catalogue autorisé.
     */
    public static function normalizeScopes(array $scopes): array
    {
        $valid = [];
        foreach ($scopes as $scope) {
            if (!is_string($scope)) {
                continue;
            }
            $clean = trim($scope);
            if ($clean !== '' && array_key_exists($clean, self::SCOPES) && !in_array($clean, $valid, true)) {
                $valid[] = $clean;
            }
        }
        return $valid;
    }

    /**
     * Décode une chaîne JSON de scopes stockée en BDD.
     */
    public static function decodeScopes(string $scopesJson): array
    {
        $decoded = json_decode($scopesJson, true);
        if (!is_array($decoded)) {
            return [];
        }
        return self::normalizeScopes($decoded);
    }

    /**
     * Génère une paire clé brute / préfixe / hash SHA-256.
     */
    public static function generateRawKey(): array
    {
        $prefix = self::KEY_PREFIX_TAG . bin2hex(random_bytes(4)); // ptk_ + 8 hex = 12 chars
        $secret = bin2hex(random_bytes(24)); // 48 hex
        $rawKey = $prefix . '_' . $secret;
        return [
            'prefix'   => $prefix,
            'raw_key'  => $rawKey,
            'key_hash' => hash('sha256', $rawKey),
        ];
    }

    /**
     * Crée une clé API persistée en base et retourne la clé brute une seule fois.
     */
    public static function createKey(
        mysqli $db,
        string $name,
        array $scopes,
        int $userId,
        ?string $expiresAt = null
    ): array {
        $cleanName = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        $nameLen = mb_strlen($cleanName, 'UTF-8');
        if ($nameLen < 2 || $nameLen > 100) {
            return [
                'ok'     => false,
                'status' => 400,
                'error'  => 'Le nom de la clé doit contenir entre 2 et 100 caractères.',
            ];
        }

        $cleanScopes = self::normalizeScopes($scopes);
        if (empty($cleanScopes)) {
            return [
                'ok'     => false,
                'status' => 400,
                'error'  => 'Sélectionnez au moins une permission (scope) valide.',
            ];
        }

        $normalizedExpires = null;
        if ($expiresAt !== null && trim($expiresAt) !== '') {
            $ts = strtotime(trim($expiresAt));
            if ($ts === false) {
                return [
                    'ok'     => false,
                    'status' => 400,
                    'error'  => 'Date d\'expiration invalide.',
                ];
            }
            if ($ts <= time()) {
                return [
                    'ok'     => false,
                    'status' => 400,
                    'error'  => 'La date d\'expiration doit être dans le futur.',
                ];
            }
            $normalizedExpires = date('Y-m-d H:i:s', $ts);
        }

        $effectiveUserId = $userId > 0 ? $userId : 1;
        $generated = self::generateRawKey();

        try {
            $id = ApiKeyRepository::create(
                $db,
                $cleanName,
                $generated['prefix'],
                $generated['key_hash'],
                $cleanScopes,
                $effectiveUserId,
                $normalizedExpires
            );
            $row = ApiKeyRepository::findById($db, $id);
            return [
                'ok'      => true,
                'status'  => 201,
                'key'     => $row ? self::formatPublicRow($row) : null,
                'raw_key' => $generated['raw_key'],
            ];
        } catch (\Throwable $e) {
            return [
                'ok'     => false,
                'status' => 500,
                'error'  => 'Erreur lors de la création de la clé API : ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Retourne toutes les clés API enrichies (sans `key_hash`).
     */
    public static function listKeys(mysqli $db): array
    {
        $rows = ApiKeyRepository::findAll($db);
        return array_map([self::class, 'formatPublicRow'], $rows);
    }

    /**
     * Active ou désactive une clé API.
     */
    public static function toggleKey(mysqli $db, int $id, bool $isActive): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'status' => 400, 'error' => 'Identifiant de clé invalide.'];
        }
        $existing = ApiKeyRepository::findById($db, $id);
        if (!$existing) {
            return ['ok' => false, 'status' => 404, 'error' => 'Clé API introuvable.'];
        }
        $ok = ApiKeyRepository::setActive($db, $id, $isActive);
        if (!$ok) {
            return ['ok' => false, 'status' => 500, 'error' => 'Impossible de mettre à jour la clé API.'];
        }
        $updated = ApiKeyRepository::findById($db, $id);
        return [
            'ok'      => true,
            'status'  => 200,
            'key'     => $updated ? self::formatPublicRow($updated) : null,
            'message' => $isActive ? 'Clé API réactivée.' : 'Clé API désactivée.',
        ];
    }

    /**
     * Révoque (supprime) définitivement une clé API.
     */
    public static function deleteKey(mysqli $db, int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'status' => 400, 'error' => 'Identifiant de clé invalide.'];
        }
        $deleted = ApiKeyRepository::delete($db, $id);
        if (!$deleted) {
            return ['ok' => false, 'status' => 404, 'error' => 'Clé API introuvable.'];
        }
        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'Clé API révoquée définitivement.',
        ];
    }

    /**
     * Met en forme une ligne publique (sans `key_hash`) avec statut calculé.
     */
    public static function formatPublicRow(array $row): array
    {
        $scopes = is_array($row['scopes'] ?? null)
            ? self::normalizeScopes($row['scopes'])
            : self::decodeScopes((string)($row['scopes'] ?? '[]'));

        $expiresAt = $row['expires_at'] ?? null;
        $isExpired = false;
        if ($expiresAt !== null && $expiresAt !== '') {
            $expTs = strtotime((string)$expiresAt);
            $isExpired = ($expTs !== false && $expTs <= time());
        }

        $isActive = !empty($row['is_active']);
        if (!$isActive) {
            $status = 'revoked';
        } elseif ($isExpired) {
            $status = 'expired';
        } else {
            $status = 'active';
        }

        unset($row['key_hash']);
        $row['scopes'] = $scopes;
        $row['is_active'] = $isActive;
        $row['is_expired'] = $isExpired;
        $row['status'] = $status;

        return $row;
    }
}
