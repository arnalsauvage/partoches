<?php
/**
 * Script CLI de migration idempotente : Partoches v1 (Top 5) -> Partoches v2
 *
 * Usage :
 *   php scripts/migrate_top5_v1_to_v2.php --host=db --user=root --pass=root --db=dbPartoches_top5_test
 *   (ou utilise les variables d'environnement DATABASE_HOST / DATABASE_USER / DATABASE_PASSWORD / DATABASE_NAME)
 *
 * Sécurité : n'affiche jamais aucune donnée personnelle (emails, logins, mots de passe).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ce script doit être exécuté en ligne de commande (CLI).\n");
}

$options = getopt('', ['host::', 'user::', 'pass::', 'db::', 'port::', 'ini::', 'migrations-dir::']);

$host = $options['host'] ?? getenv('DATABASE_HOST') ?: '127.0.0.1';
$user = $options['user'] ?? getenv('DATABASE_USER') ?: 'root';
$pass = $options['pass'] ?? getenv('DATABASE_PASSWORD') ?: '';
$db   = $options['db']   ?? getenv('DATABASE_NAME') ?: '';
$port = (int)($options['port'] ?? getenv('DATABASE_PORT') ?: 3306);

if (!empty($options['ini']) && file_exists($options['ini'])) {
    $fichierIniClass = dirname($options['ini'], 3) . '/php/lib/FichierIni.php';
    if (file_exists($fichierIniClass)) {
        require_once $fichierIniClass;
        $iniObj = new FichierIni();
        $iniObj->m_load_fichier($options['ini']);
        if (!isset($options['host']) && $iniObj->m_valeur('monServeur', 'mysql')) {
            $host = trim((string)$iniObj->m_valeur('monServeur', 'mysql'));
        }
        if (!isset($options['user']) && $iniObj->m_valeur('login', 'mysql')) {
            $user = trim((string)$iniObj->m_valeur('login', 'mysql'));
        }
        if (!isset($options['pass']) && $iniObj->m_valeur('motDePasse', 'mysql') !== null) {
            $pass = (string)$iniObj->m_valeur('motDePasse', 'mysql');
        }
        if (!isset($options['db']) && $iniObj->m_valeur('maBase', 'mysql')) {
            $db = trim((string)$iniObj->m_valeur('maBase', 'mysql'));
        }
    } else {
        $parsedIni = @parse_ini_file($options['ini'], true, INI_SCANNER_RAW);
        if (is_array($parsedIni) && isset($parsedIni['mysql'])) {
            $trimIni = static fn($v) => trim((string)$v, " \t\n\r\0\x0B\"'");
            if (!isset($options['host']) && !empty($parsedIni['mysql']['monServeur'])) {
                $host = $trimIni($parsedIni['mysql']['monServeur']);
            }
            if (!isset($options['user']) && !empty($parsedIni['mysql']['login'])) {
                $user = $trimIni($parsedIni['mysql']['login']);
            }
            if (!isset($options['pass']) && isset($parsedIni['mysql']['motDePasse'])) {
                $pass = $trimIni($parsedIni['mysql']['motDePasse']);
            }
            if (!isset($options['db']) && !empty($parsedIni['mysql']['maBase'])) {
                $db = $trimIni($parsedIni['mysql']['maBase']);
            }
        }
    }
}

if ($db === '') {
    fwrite(STDERR, "Erreur : veuillez préciser --db=<nom_de_la_base>.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $mysqli = new mysqli($host, $user, $pass, $db, $port);
    $mysqli->set_charset('utf8mb4');
} catch (Throwable $e) {
    fwrite(STDERR, "Erreur de connexion MySQL : " . $e->getMessage() . "\n");
    exit(1);
}

echo "=== Migration Partoches v1 -> v2 sur la base `{$db}` ===\n";

// 1. S'assurer que la table migrations existe
$mysqli->query("CREATE TABLE IF NOT EXISTS `migrations` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `version` varchar(255) NOT NULL,
    `date_execution` datetime DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

// 2. Récupérer les migrations déjà exécutées
$played = [];
$resPlayed = $mysqli->query("SELECT version FROM migrations");
while ($row = $resPlayed->fetch_assoc()) {
    $played[] = $row['version'];
}

// 3. Localiser les fichiers SQL de migration
$migrationDirs = array_filter([
    !empty($options['migrations-dir']) ? rtrim($options['migrations-dir'], '/') . '/' : null,
    !empty($options['ini']) ? dirname(dirname($options['ini'])) . '/database/migrations/' : null,
    dirname(__DIR__) . '/src/data/database/migrations/',
    dirname(__DIR__) . '/data/database/migrations/',
]);
$migrationDir = null;
foreach ($migrationDirs as $dir) {
    if (is_dir($dir)) {
        $migrationDir = $dir;
        break;
    }
}

if (!$migrationDir) {
    fwrite(STDERR, "Erreur : dossier des migrations SQL introuvable.\n");
    exit(1);
}

$files = glob($migrationDir . '*.sql');
sort($files);

$executedCount = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $played, true)) {
        echo "  [OK] Déjà appliquée : {$name}\n";
        continue;
    }

    echo "  [RUN] Application de {$name}... ";
    $sql = file_get_contents($file);

    try {
        if ($mysqli->multi_query($sql)) {
            do {
                if ($res = $mysqli->store_result()) {
                    $res->free();
                }
            } while ($mysqli->more_results() && $mysqli->next_result());
        }
        $stmt = $mysqli->prepare("INSERT INTO migrations (version) VALUES (?)");
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $stmt->close();
        $executedCount++;
        echo "SUCCÈS\n";
    } catch (Throwable $e) {
        echo "ÉCHEC\n";
        fwrite(STDERR, "Erreur sur {$name} : " . $e->getMessage() . "\n");
        exit(1);
    }
}

// 4. Contrôles d'intégrité post-migration (sans PII)
echo "\n=== Contrôles d'intégrité post-migration ===\n";

$expectedTables = [
    'auth_token', 'chanson', 'document', 'lienchansonplaylist',
    'liendocsongbook', 'lienstrumchanson', 'lienurl', 'media',
    'migrations', 'noteUtilisateur', 'parametres', 'playlist',
    'songbook', 'strum', 'utilisateur'
];

$existingTables = [];
$resTables = $mysqli->query("SHOW TABLES");
while ($row = $resTables->fetch_row()) {
    $existingTables[] = $row[0];
}

$missingTables = array_diff($expectedTables, $existingTables);
if (!empty($missingTables)) {
    fwrite(STDERR, "ERREUR : Tables manquantes : " . implode(', ', $missingTables) . "\n");
    exit(1);
}
echo "  [OK] Toutes les " . count($expectedTables) . " tables v2 sont présentes.\n";

// Vérifier colonnes critiques
$criticalColumns = [
    'chanson' => ['cover', 'publication', 'tonalite_originale'],
    'strum' => ['nom', 'swing'],
    'lienstrumchanson' => ['idStrum', 'ordre'],
    'utilisateur' => ['token_activation', 'est_actif'],
    'lienurl' => ['nomTable', 'idTable'],
];

foreach ($criticalColumns as $table => $cols) {
    $resCols = $mysqli->query("SHOW COLUMNS FROM `{$table}`");
    $found = [];
    while ($c = $resCols->fetch_assoc()) {
        $found[] = $c['Field'];
    }
    foreach ($cols as $col) {
        if (!in_array($col, $found, true)) {
            fwrite(STDERR, "ERREUR : Colonne manquante ou mal cassée : {$table}.{$col}\n");
            exit(1);
        }
    }
}
echo "  [OK] Toutes les colonnes critiques (et leur casse exacte) sont conformes.\n";

// Statistiques de cohérence (compteurs uniquement, zéro PII)
$statsQueries = [
    'chansons' => "SELECT COUNT(*) AS c FROM chanson",
    'chansons publiées' => "SELECT COUNT(*) AS c FROM chanson WHERE publication = 1",
    'documents' => "SELECT COUNT(*) AS c FROM document",
    'songbooks' => "SELECT COUNT(*) AS c FROM songbook",
    'strums' => "SELECT COUNT(*) AS c FROM strum",
    'liens strum migrés (idStrum > 0)' => "SELECT COUNT(*) AS c FROM lienstrumchanson WHERE idStrum IS NOT NULL AND idStrum > 0",
    'liens strum non résolus' => "SELECT COUNT(*) AS c FROM lienstrumchanson WHERE idStrum IS NULL OR idStrum = 0",
    'utilisateurs actifs' => "SELECT COUNT(*) AS c FROM utilisateur WHERE est_actif = 1",
    'liens URL (type Vidéo)' => "SELECT COUNT(*) AS c FROM lienurl WHERE type = 'Vidéo'",
    'notes utilisateurs' => "SELECT COUNT(*) AS c FROM noteUtilisateur",
];

foreach ($statsQueries as $label => $q) {
    $r = $mysqli->query($q)->fetch_assoc();
    echo "  - {$label} : " . (int)$r['c'] . "\n";
}

// Distribution des types lienurl après normalisation
echo "  - Distribution lienurl.type : ";
$resTypes = $mysqli->query("SELECT COALESCE(type, '') AS t, COUNT(*) AS c FROM lienurl GROUP BY type ORDER BY c DESC");
$parts = [];
while ($rt = $resTypes->fetch_assoc()) {
    $parts[] = ($rt['t'] === '' ? '(vide)' : $rt['t']) . '=' . $rt['c'];
}
echo implode(', ', $parts) . "\n";

echo "\n✅ Migration terminée ({$executedCount} migration(s) appliquée(s)).\n";
$mysqli->close();
