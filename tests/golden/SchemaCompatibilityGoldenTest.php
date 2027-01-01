<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/public/autoload.php';
require_once __DIR__ . '/../../src/public/php/lib/configMysql.php';
require_once __DIR__ . '/../../src/public/php/tag/TagRepository.php';
require_once __DIR__ . '/../../src/public/php/api/ApiKeyRepository.php';

class SchemaCompatibilityGoldenTest extends TestCase
{
    /**
     * Contrat canonique minimal des 18 tables MariaDB de SPEC.md.
     * Note : `strum` exclut volontairement `nom` (absente en prod Canopée).
     */
    private const CANONICAL_SCHEMA = [
        'chanson' => ['id', 'nom', 'interprete', 'annee', 'tempo', 'mesure', 'pulsation', 'datePub', 'idUser', 'hits', 'tonalite', 'cover', 'publication', 'tonalite_originale'],
        'tag' => ['id', 'nom', 'slug', 'categorie', 'couleur', 'date_creation'],
        'lienchansontag' => ['id', 'id_chanson', 'id_tag', 'date_ajout'],
        'document' => ['id', 'nom', 'tailleKo', 'date', 'version', 'nomTable', 'idTable', 'idUser', 'hits'],
        'songbook' => ['id', 'nom', 'description', 'date', 'image', 'hits', 'idUser', 'type'],
        'liendocsongbook' => ['id', 'idDocument', 'idSongbook', 'ordre'],
        'playlist' => ['id', 'nom', 'description', 'date_creation', 'id_utilisateur', 'type', 'criteres', 'image', 'hits'],
        'lienchansonplaylist' => ['id', 'id_chanson', 'id_playlist', 'ordre'],
        'strum' => ['id', 'unite', 'longueur', 'strum', 'description', 'swing'],
        'lienstrumchanson' => ['id', 'idChanson', 'idStrum', 'strum', 'ordre'],
        'lienurl' => ['id', 'nomTable', 'idTable', 'url', 'type', 'description', 'date', 'idUser', 'hits'],
        'media' => ['id', 'type', 'titre', 'image', 'auteur', 'lien', 'description', 'tags', 'datePub', 'hits'],
        'utilisateur' => ['id', 'login', 'mdp', 'prenom', 'nom', 'image', 'site', 'email', 'signature', 'dateDernierLogin', 'nbreLogins', 'privilege', 'token_activation', 'est_actif'],
        'auth_token' => ['id', 'user_id', 'selector', 'token_hash', 'date_creation', 'date_expiration'],
        'noteUtilisateur' => ['id', 'idUtilisateur', 'nomObjet', 'idObjet', 'note'],
        'parametres' => ['nom', 'valeur'],
        'migrations' => ['id', 'version', 'date_execution'],
        'api_key' => ['id', 'name', 'key_prefix', 'key_hash', 'scopes', 'user_id', 'is_active', 'expires_at', 'last_used_at', 'last_used_ip', 'usage_count', 'created_at'],
    ];

    public function testAllCanonicalTablesAndMinimalColumnsExist(): void
    {
        global $mysqli;
        $db = $_SESSION['mysql'] ?? $mysqli;
        $this->assertInstanceOf(mysqli::class, $db);

        TagRepository::ensureSchema($db);
        ApiKeyRepository::ensureSchema($db);

        $existingTables = [];
        $resTables = $db->query('SHOW TABLES');
        $this->assertNotFalse($resTables);
        while ($row = $resTables->fetch_assoc()) {
            $firstVal = reset($row);
            $existingTables[] = (string)$firstVal;
        }
        $existingTablesLower = array_map('strtolower', $existingTables);

        foreach (self::CANONICAL_SCHEMA as $table => $requiredCols) {
            $this->assertContains(
                strtolower($table),
                $existingTablesLower,
                "Table canonique manquante en BDD : {$table}"
            );

            $realTable = $table;
            foreach ($existingTables as $t) {
                if (strtolower($t) === strtolower($table)) {
                    $realTable = $t;
                    break;
                }
            }

            $cols = [];
            $resCols = $db->query("SHOW COLUMNS FROM `{$realTable}`");
            $this->assertNotFalse($resCols, "Impossible de lire les colonnes de {$realTable}");
            while ($colRow = $resCols->fetch_assoc()) {
                $cols[] = strtolower((string)$colRow['Field']);
            }

            foreach ($requiredCols as $requiredCol) {
                $this->assertContains(
                    strtolower($requiredCol),
                    $cols,
                    "Colonne canonique manquante : {$realTable}.{$requiredCol}"
                );
            }
        }
    }

    public function testNoFetchRowAndNoStrumNomInSourceCode(): void
    {
        $root = dirname(__DIR__, 2);
        $dirs = [
            $root . '/src/public/php',
            $root . '/src/public/api',
        ];

        $fetchRowHits = [];
        $strumNomHits = [];

        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                    continue;
                }
                $content = (string)file_get_contents($file->getPathname());
                $relPath = str_replace($root . DIRECTORY_SEPARATOR, '', $file->getPathname());

                if (preg_match('/->\s*fetch_row\s*\(/i', $content)) {
                    $fetchRowHits[] = $relPath;
                }

                if (preg_match('/\bstrum\.nom\b/i', $content)) {
                    $strumNomHits[] = $relPath . ' (strum.nom)';
                }

                if (preg_match('/\bFROM\s+strum\b[^;]*\bnom\b/is', $content) || preg_match('/\bJOIN\s+strum\s+s\b[^;]*\bs\.nom\b/is', $content)) {
                    $strumNomHits[] = $relPath . ' (JOIN/FROM strum avec colonne nom)';
                }
            }
        }

        $this->assertEmpty($fetchRowHits, 'Usage interdit de fetch_row() détecté dans : ' . implode(', ', $fetchRowHits));
        $this->assertEmpty($strumNomHits, 'Référence fragile à strum.nom détectée dans : ' . implode(', ', $strumNomHits));
    }

    public function testMigrationsArePresentOrderedAndIdempotent(): void
    {
        $migDir = dirname(__DIR__, 2) . '/src/data/database/migrations';
        $this->assertDirectoryExists($migDir);

        $files = glob($migDir . '/*.sql') ?: [];
        sort($files);
        $names = array_map('basename', $files);

        $expectedPrefixes = ['000_', '001_', '002_', '003_', '004_', '006_', '007_', '008_'];
        foreach ($expectedPrefixes as $prefix) {
            $matched = array_filter($names, static fn(string $n): bool => str_starts_with($n, $prefix));
            $this->assertNotEmpty($matched, "Migration attendue manquante pour le préfixe {$prefix}");
        }

        foreach (['006_create_auth_token_table.sql', '007_create_tags_tables.sql', '008_create_api_keys_table.sql'] as $ddlFile) {
            $fullPath = $migDir . '/' . $ddlFile;
            $this->assertFileExists($fullPath);
            $sql = (string)file_get_contents($fullPath);
            $this->assertStringContainsStringIgnoringCase('IF NOT EXISTS', $sql, "La migration {$ddlFile} doit être idempotente (IF NOT EXISTS).");
        }
    }
}
