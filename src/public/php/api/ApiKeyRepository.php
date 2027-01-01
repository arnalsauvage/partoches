<?php
/**
 * REPOSITORY : ApiKeyRepository
 * Persistance BDD des clés API homelab (100 % requêtes préparées, projections nommées, ADR-08, ADR-12).
 */

class ApiKeyRepository
{
    private static bool $schemaChecked = false;

    public static function resetSchemaCache(): void
    {
        self::$schemaChecked = false;
    }

    /**
     * Auto-bootstrap idempotent de la table `api_key` (aligné sur la migration 008).
     * Garantit zéro erreur 500 lors d'un déploiement FTP avant passage manuel de la migration SQL.
     */
    public static function ensureSchema(?mysqli $db = null): bool
    {
        if (self::$schemaChecked) {
            return true;
        }
        $conn = $db ?? ($_SESSION['mysql'] ?? ($GLOBALS['mysqli'] ?? null));
        if (!($conn instanceof mysqli)) {
            return false;
        }

        try {
            $resTable = $conn->query("SHOW TABLES LIKE 'api_key'");
            $hasTable = ($resTable && $resTable->num_rows > 0);

            if (!$hasTable) {
                $conn->query("CREATE TABLE IF NOT EXISTS `api_key` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `name` VARCHAR(100) NOT NULL,
                    `key_prefix` VARCHAR(24) NOT NULL,
                    `key_hash` CHAR(64) NOT NULL,
                    `scopes` TEXT NOT NULL,
                    `user_id` INT(11) NOT NULL DEFAULT 1,
                    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                    `expires_at` DATETIME NULL DEFAULT NULL,
                    `last_used_at` DATETIME NULL DEFAULT NULL,
                    `last_used_ip` VARCHAR(45) NULL DEFAULT NULL,
                    `usage_count` INT(11) NOT NULL DEFAULT 0,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_api_key_prefix` (`key_prefix`),
                    UNIQUE KEY `uniq_api_key_hash` (`key_hash`),
                    KEY `idx_api_key_active` (`is_active`),
                    KEY `idx_api_key_user_id` (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                $resMigTable = $conn->query("SHOW TABLES LIKE 'migrations'");
                if ($resMigTable && $resMigTable->num_rows > 0) {
                    $migName = '008_create_api_keys_table.sql';
                    $stmtCheck = $conn->prepare("SELECT id FROM migrations WHERE version = ? LIMIT 1");
                    if ($stmtCheck) {
                        $stmtCheck->bind_param('s', $migName);
                        $stmtCheck->execute();
                        $resMig = $stmtCheck->get_result();
                        $existsMig = ($resMig && $resMig->num_rows > 0);
                        $stmtCheck->close();
                        if (!$existsMig) {
                            $stmtIns = $conn->prepare("INSERT INTO migrations (version) VALUES (?)");
                            if ($stmtIns) {
                                $stmtIns->bind_param('s', $migName);
                                $stmtIns->execute();
                                $stmtIns->close();
                            }
                        }
                    }
                }
            }

            self::$schemaChecked = true;
            return true;
        } catch (\Throwable $e) {
            error_log('ApiKeyRepository::ensureSchema : ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Liste toutes les clés API sans exposer `key_hash`.
     */
    public static function findAll(mysqli $db): array
    {
        self::ensureSchema($db);
        $sql = "SELECT k.id, k.name, k.key_prefix, k.scopes, k.user_id, k.is_active,
                       k.expires_at, k.last_used_at, k.last_used_ip, k.usage_count, k.created_at,
                       u.login AS user_login
                FROM api_key k
                LEFT JOIN utilisateur u ON u.id = k.user_id
                ORDER BY k.created_at DESC, k.id DESC";
        $res = $db->query($sql);
        if (!$res) {
            return [];
        }
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = self::castPublicRow($row);
        }
        return $rows;
    }

    /**
     * Charge une clé API par ID sans exposer `key_hash`.
     */
    public static function findById(mysqli $db, int $id): ?array
    {
        self::ensureSchema($db);
        $stmt = $db->prepare(
            "SELECT k.id, k.name, k.key_prefix, k.scopes, k.user_id, k.is_active,
                    k.expires_at, k.last_used_at, k.last_used_ip, k.usage_count, k.created_at,
                    u.login AS user_login
             FROM api_key k
             LEFT JOIN utilisateur u ON u.id = k.user_id
             WHERE k.id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? ($res->fetch_assoc() ?: null) : null;
        $stmt->close();

        return $row ? self::castPublicRow($row) : null;
    }

    /**
     * Charge une clé par préfixe avec `key_hash` (usage interne d'authentification uniquement).
     */
    public static function findByPrefixWithHash(mysqli $db, string $prefix): ?array
    {
        self::ensureSchema($db);
        $stmt = $db->prepare(
            "SELECT k.id, k.name, k.key_prefix, k.key_hash, k.scopes, k.user_id, k.is_active,
                    k.expires_at, k.last_used_at, k.last_used_ip, k.usage_count, k.created_at,
                    u.login AS user_login
             FROM api_key k
             LEFT JOIN utilisateur u ON u.id = k.user_id
             WHERE k.key_prefix = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $prefix);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? ($res->fetch_assoc() ?: null) : null;
        $stmt->close();

        if (!$row) {
            return null;
        }
        $keyHash = (string)$row['key_hash'];
        $cast = self::castPublicRow($row);
        $cast['key_hash'] = $keyHash;
        return $cast;
    }

    /**
     * Insère une nouvelle clé API et retourne son ID.
     */
    public static function create(
        mysqli $db,
        string $name,
        string $prefix,
        string $keyHash,
        array $scopes,
        int $userId,
        ?string $expiresAt
    ): int {
        self::ensureSchema($db);
        $scopesJson = json_encode(array_values($scopes), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $stmt = $db->prepare(
            "INSERT INTO api_key (name, key_prefix, key_hash, scopes, user_id, is_active, expires_at)
             VALUES (?, ?, ?, ?, ?, 1, ?)"
        );
        if (!$stmt) {
            throw new RuntimeException('Impossible de préparer la création de la clé API : ' . $db->error);
        }
        $stmt->bind_param('ssssis', $name, $prefix, $keyHash, $scopesJson, $userId, $expiresAt);
        $ok = $stmt->execute();
        $insertId = (int)$stmt->insert_id;
        $err = $stmt->error;
        $stmt->close();

        if (!$ok || $insertId <= 0) {
            throw new RuntimeException('Échec de création de la clé API : ' . $err);
        }
        return $insertId;
    }

    /**
     * Active ou désactive une clé API.
     */
    public static function setActive(mysqli $db, int $id, bool $isActive): bool
    {
        self::ensureSchema($db);
        $flag = $isActive ? 1 : 0;
        $stmt = $db->prepare("UPDATE api_key SET is_active = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $flag, $id);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    /**
     * Supprime définitivement une clé API.
     */
    public static function delete(mysqli $db, int $id): bool
    {
        self::ensureSchema($db);
        $stmt = $db->prepare("DELETE FROM api_key WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $affected = (int)$stmt->affected_rows;
        $stmt->close();
        return $ok && $affected > 0;
    }

    /**
     * Met à jour les métriques d'utilisation d'une clé authentifiée.
     */
    public static function recordUsage(mysqli $db, int $id, string $ip): void
    {
        self::ensureSchema($db);
        $safeIp = substr(trim($ip), 0, 45);
        $stmt = $db->prepare(
            "UPDATE api_key
             SET last_used_at = NOW(), last_used_ip = ?, usage_count = usage_count + 1
             WHERE id = ?"
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('si', $safeIp, $id);
        $stmt->execute();
        $stmt->close();
    }

    private static function castPublicRow(array $row): array
    {
        return [
            'id'           => (int)($row['id'] ?? 0),
            'name'         => (string)($row['name'] ?? ''),
            'key_prefix'   => (string)($row['key_prefix'] ?? ''),
            'scopes'       => (string)($row['scopes'] ?? '[]'),
            'user_id'      => (int)($row['user_id'] ?? 1),
            'user_login'   => (string)($row['user_login'] ?? ''),
            'is_active'    => ((int)($row['is_active'] ?? 0) === 1),
            'expires_at'   => ($row['expires_at'] !== null && $row['expires_at'] !== '') ? (string)$row['expires_at'] : null,
            'last_used_at' => ($row['last_used_at'] !== null && $row['last_used_at'] !== '') ? (string)$row['last_used_at'] : null,
            'last_used_ip' => ($row['last_used_ip'] !== null && $row['last_used_ip'] !== '') ? (string)$row['last_used_ip'] : null,
            'usage_count'  => (int)($row['usage_count'] ?? 0),
            'created_at'   => (string)($row['created_at'] ?? ''),
        ];
    }
}
