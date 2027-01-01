<?php
/**
 * REPOSITORY : TagRepository
 * Accès BDD 100 % requêtes préparées et projections nommées (ADR-08, ADR-11).
 */

class TagRepository
{
    private const SORT_MAP = [
        'nom'   => 'c.nom ASC',
        'date'  => 'c.datePub DESC',
        'hits'  => 'c.hits DESC',
        'tona'  => 'c.tonalite ASC',
        'annee' => 'c.annee DESC',
        'bpm'   => 'c.tempo DESC',
    ];

    private static bool $schemaChecked = false;

    public static function resetSchemaCache(): void
    {
        self::$schemaChecked = false;
    }

    /**
     * Auto-bootstrap idempotent des tables `tag` et `lienchansontag` (aligné sur migration 007).
     * Garantit zéro erreur 500 lors d'un déploiement FTP avant passage manuel de la migration SQL.
     */
    public static function ensureSchema(?mysqli $db = null): bool
    {
        if (self::$schemaChecked) {
            return true;
        }
        $conn = $db ?? ($_SESSION['mysql'] ?? null);
        if (!($conn instanceof mysqli)) {
            return false;
        }

        try {
            $resTag = $conn->query("SHOW TABLES LIKE 'tag'");
            $hasTag = ($resTag && $resTag->num_rows > 0);
            $resLink = $conn->query("SHOW TABLES LIKE 'lienchansontag'");
            $hasLink = ($resLink && $resLink->num_rows > 0);

            if (!$hasTag || !$hasLink) {
                $conn->query("CREATE TABLE IF NOT EXISTS `tag` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `nom` VARCHAR(80) NOT NULL,
                    `slug` VARCHAR(100) NOT NULL,
                    `categorie` VARCHAR(50) NOT NULL DEFAULT 'Thème',
                    `couleur` VARCHAR(30) NOT NULL DEFAULT 'ciel',
                    `date_creation` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_tag_slug` (`slug`),
                    KEY `idx_tag_categorie` (`categorie`),
                    KEY `idx_tag_nom` (`nom`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                $conn->query("CREATE TABLE IF NOT EXISTS `lienchansontag` (
                    `id` INT(11) NOT NULL AUTO_INCREMENT,
                    `id_chanson` INT(11) NOT NULL,
                    `id_tag` INT(11) NOT NULL,
                    `date_ajout` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_chanson_tag` (`id_chanson`, `id_tag`),
                    KEY `idx_lct_chanson` (`id_chanson`),
                    KEY `idx_lct_tag` (`id_tag`),
                    CONSTRAINT `fk_lct_tag` FOREIGN KEY (`id_tag`) REFERENCES `tag` (`id`) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                $conn->query("INSERT IGNORE INTO `tag` (`nom`, `slug`, `categorie`, `couleur`) VALUES
                    ('bossa', 'bossa', 'Style', 'menthe'),
                    ('rock', 'rock', 'Style', 'corail'),
                    ('slow', 'slow', 'Style', 'lavande'),
                    ('cœurs brisés', 'coeurs-brises', 'Thème', 'rose'),
                    ('queer', 'queer', 'Thème', 'lilas'),
                    ('engagé', 'engage', 'Thème', 'peche'),
                    ('écolo', 'ecolo', 'Thème', 'pistache'),
                    ('chanson française', 'chanson-francaise', 'Thème', 'ciel'),
                    ('bestof2026', 'bestof2026', 'Sélection', 'citron')");

                $resMigTable = $conn->query("SHOW TABLES LIKE 'migrations'");
                if ($resMigTable && $resMigTable->num_rows > 0) {
                    $migName = '007_create_tags_tables.sql';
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
            error_log('TagRepository::ensureSchema : ' . $e->getMessage());
            return false;
        }
    }

    private static function getDb(): ?mysqli
    {
        $db = $_SESSION['mysql'] ?? null;
        if (!($db instanceof mysqli)) {
            return null;
        }
        self::ensureSchema($db);
        return $db;
    }

    /**
     * Retourne tous les tags triés par catégorie puis nom.
     */
    public static function findAll(): array
    {
        $db = self::getDb();
        if (!$db) {
            return [];
        }
        $sql = "SELECT id, nom, slug, categorie, couleur, date_creation
                FROM tag
                ORDER BY categorie ASC, nom ASC";
        $res = $db->query($sql);
        if (!$res) {
            return [];
        }
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $row['id'] = (int)$row['id'];
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Retourne tous les tags avec le nombre de chansons associées.
     */
    public static function findAllWithCounts(bool $onlyPublished = true): array
    {
        $db = self::getDb();
        if (!$db) {
            return [];
        }
        $pubCond = $onlyPublished ? " AND c.publication = 1" : "";
        $sql = "SELECT t.id, t.nom, t.slug, t.categorie, t.couleur, t.date_creation,
                       COUNT(c.id) AS nb_chansons
                FROM tag t
                LEFT JOIN lienchansontag lct ON lct.id_tag = t.id
                LEFT JOIN chanson c ON c.id = lct.id_chanson{$pubCond}
                GROUP BY t.id, t.nom, t.slug, t.categorie, t.couleur, t.date_creation
                ORDER BY t.categorie ASC, t.nom ASC";
        $res = $db->query($sql);
        if (!$res) {
            return [];
        }
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $row['id'] = (int)$row['id'];
            $row['nb_chansons'] = (int)$row['nb_chansons'];
            $rows[] = $row;
        }
        return $rows;
    }

    public static function findById(int $id): ?array
    {
        $db = self::getDb();
        if (!$db || $id <= 0) {
            return null;
        }
        $stmt = $db->prepare("SELECT id, nom, slug, categorie, couleur, date_creation FROM tag WHERE id = ?");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if (!$row) {
            return null;
        }
        $row['id'] = (int)$row['id'];
        return $row;
    }

    public static function findBySlug(string $slug): ?array
    {
        $db = self::getDb();
        if (!$db || $slug === '') {
            return null;
        }
        $stmt = $db->prepare("SELECT id, nom, slug, categorie, couleur, date_creation FROM tag WHERE slug = ?");
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('s', $slug);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        if (!$row) {
            return null;
        }
        $row['id'] = (int)$row['id'];
        return $row;
    }

    public static function findByChanson(int $idChanson): array
    {
        $db = self::getDb();
        if (!$db || $idChanson <= 0) {
            return [];
        }
        $sql = "SELECT t.id, t.nom, t.slug, t.categorie, t.couleur, t.date_creation
                FROM tag t
                INNER JOIN lienchansontag lct ON lct.id_tag = t.id
                WHERE lct.id_chanson = ?
                ORDER BY t.categorie ASC, t.nom ASC";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $idChanson);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['id'] = (int)$row['id'];
                $rows[] = $row;
            }
        }
        $stmt->close();
        return $rows;
    }

    public static function findAvailableForChanson(int $idChanson): array
    {
        $db = self::getDb();
        if (!$db) {
            return [];
        }
        if ($idChanson <= 0) {
            return self::findAll();
        }
        $sql = "SELECT t.id, t.nom, t.slug, t.categorie, t.couleur, t.date_creation
                FROM tag t
                WHERE NOT EXISTS (
                    SELECT 1 FROM lienchansontag lct
                    WHERE lct.id_tag = t.id AND lct.id_chanson = ?
                )
                ORDER BY t.categorie ASC, t.nom ASC";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $idChanson);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['id'] = (int)$row['id'];
                $rows[] = $row;
            }
        }
        $stmt->close();
        return $rows;
    }

    public static function create(string $nom, string $slug, string $categorie, string $couleur): int
    {
        $db = self::getDb();
        if (!$db) {
            return 0;
        }
        $stmt = $db->prepare("INSERT INTO tag (nom, slug, categorie, couleur) VALUES (?, ?, ?, ?)");
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('ssss', $nom, $slug, $categorie, $couleur);
        $ok = $stmt->execute();
        $insertId = $ok ? (int)$db->insert_id : 0;
        $stmt->close();
        return $insertId;
    }

    public static function update(int $id, string $nom, string $slug, string $categorie, string $couleur): bool
    {
        $db = self::getDb();
        if (!$db || $id <= 0) {
            return false;
        }
        $stmt = $db->prepare("UPDATE tag SET nom = ?, slug = ?, categorie = ?, couleur = ? WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ssssi', $nom, $slug, $categorie, $couleur, $id);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public static function delete(int $id): bool
    {
        $db = self::getDb();
        if (!$db || $id <= 0) {
            return false;
        }
        $stmt = $db->prepare("DELETE FROM tag WHERE id = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $id);
        $ok = $stmt->execute();
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $ok && $affected > 0;
    }

    public static function attachToChanson(int $idChanson, int $idTag): bool
    {
        $db = self::getDb();
        if (!$db || $idChanson <= 0 || $idTag <= 0) {
            return false;
        }
        $stmt = $db->prepare("INSERT IGNORE INTO lienchansontag (id_chanson, id_tag) VALUES (?, ?)");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $idChanson, $idTag);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public static function detachFromChanson(int $idChanson, int $idTag): bool
    {
        $db = self::getDb();
        if (!$db || $idChanson <= 0 || $idTag <= 0) {
            return false;
        }
        $stmt = $db->prepare("DELETE FROM lienchansontag WHERE id_chanson = ? AND id_tag = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ii', $idChanson, $idTag);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    public static function detachAllFromChanson(int $idChanson): bool
    {
        $db = self::getDb();
        if (!$db || $idChanson <= 0) {
            return false;
        }
        $stmt = $db->prepare("DELETE FROM lienchansontag WHERE id_chanson = ?");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $idChanson);
        $ok = $stmt->execute();
        $stmt->close();
        return $ok;
    }

    /**
     * Retourne les chansons associées à un tag selon une liste blanche de tris.
     */
    public static function getChansonsByTag(int $idTag, string $tri = 'nom', bool $onlyPublished = true): array
    {
        $db = self::getDb();
        if (!$db || $idTag <= 0) {
            return [];
        }
        $orderBy = self::SORT_MAP[$tri] ?? self::SORT_MAP['nom'];
        $pubCond = $onlyPublished ? " AND c.publication = 1" : "";
        $sql = "SELECT DISTINCT c.id, c.nom, c.interprete, c.annee, c.tempo, c.mesure, c.pulsation,
                                c.datePub, c.idUser, c.hits, c.tonalite, c.cover, c.publication, c.tonalite_originale
                FROM chanson c
                INNER JOIN lienchansontag lct ON lct.id_chanson = c.id
                WHERE lct.id_tag = ?{$pubCond}
                ORDER BY {$orderBy}";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $idTag);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['id'] = (int)$row['id'];
                $rows[] = $row;
            }
        }
        $stmt->close();
        return $rows;
    }

    public static function countChansonsByTag(int $idTag, bool $onlyPublished = true): int
    {
        $db = self::getDb();
        if (!$db || $idTag <= 0) {
            return 0;
        }
        $pubCond = $onlyPublished ? " AND c.publication = 1" : "";
        $sql = "SELECT COUNT(DISTINCT c.id) AS total
                FROM chanson c
                INNER JOIN lienchansontag lct ON lct.id_chanson = c.id
                WHERE lct.id_tag = ?{$pubCond}";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return 0;
        }
        $stmt->bind_param('i', $idTag);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        return (int)($row['total'] ?? 0);
    }

    /**
     * Retourne jusqu'à $limit chansons d'un tag disposant potentiellement d'une pochette.
     */
    public static function getCoverChansonsByTag(int $idTag, int $limit = 4, bool $onlyPublished = true): array
    {
        $db = self::getDb();
        if (!$db || $idTag <= 0 || $limit <= 0) {
            return [];
        }
        $pubCond = $onlyPublished ? " AND c.publication = 1" : "";
        $sql = "SELECT c.id, c.nom, c.cover
                FROM chanson c
                INNER JOIN lienchansontag lct ON lct.id_chanson = c.id
                WHERE lct.id_tag = ?{$pubCond}
                  AND (
                      (c.cover IS NOT NULL AND c.cover <> '')
                      OR EXISTS (
                          SELECT 1 FROM document d
                          WHERE d.nomTable = 'chanson' AND d.idTable = c.id
                            AND (LOWER(d.nom) LIKE '%.jpg' OR LOWER(d.nom) LIKE '%.jpeg' OR LOWER(d.nom) LIKE '%.png' OR LOWER(d.nom) LIKE '%.webp')
                      )
                  )
                ORDER BY c.hits DESC, c.nom ASC
                LIMIT ?";
        $stmt = $db->prepare($sql);
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('ii', $idTag, $limit);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $row['id'] = (int)$row['id'];
                $rows[] = $row;
            }
        }
        $stmt->close();
        return $rows;
    }
}
