<?php
/**
 * Outil CLI de diagnostic rapide de la base MariaDB Partoches.
 * Usage : php scripts/db_status.php (ou composer check:db)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI uniquement.\n");
}

$root = dirname(__DIR__);
require_once $root . '/src/public/autoload.php';
require_once $root . '/src/public/php/lib/configMysql.php';

global $mysqli;
$db = $mysqli ?? ($_SESSION['mysql'] ?? null);
if (!($db instanceof mysqli)) {
    fwrite(STDERR, "❌ Connexion MariaDB indisponible.\n");
    exit(1);
}

$expectedTables = [
    'chanson', 'tag', 'lienchansontag', 'document', 'songbook', 'liendocsongbook',
    'playlist', 'lienchansonplaylist', 'strum', 'lienstrumchanson', 'lienurl', 'media',
    'utilisateur', 'auth_token', 'noteUtilisateur', 'parametres', 'migrations', 'api_key',
];

$existingTables = [];
$resTables = $db->query('SHOW TABLES');
if ($resTables) {
    while ($row = $resTables->fetch_assoc()) {
        $existingTables[] = (string)reset($row);
    }
}
$existingLower = array_map('strtolower', $existingTables);

$missingTables = [];
foreach ($expectedTables as $t) {
    if (!in_array(strtolower($t), $existingLower, true)) {
        $missingTables[] = $t;
    }
}

echo "=== Tables (" . count($existingTables) . " détectées / " . count($expectedTables) . " canoniques) ===\n";
if (!empty($missingTables)) {
    echo "❌ Tables manquantes : " . implode(', ', $missingTables) . "\n";
} else {
    echo "✅ Toutes les 18 tables canoniques sont présentes.\n";
}

// Migrations SQL
$played = [];
if (in_array('migrations', $existingLower, true)) {
    $resMig = $db->query('SELECT version FROM migrations ORDER BY id ASC');
    if ($resMig) {
        while ($row = $resMig->fetch_assoc()) {
            $played[] = (string)$row['version'];
        }
    }
}

$migFiles = glob($root . '/src/data/database/migrations/*.sql') ?: [];
sort($migFiles);
$pending = [];
foreach ($migFiles as $f) {
    $base = basename($f);
    if (!in_array($base, $played, true)) {
        $pending[] = $base;
    }
}

echo "\n=== Migrations SQL ===\n";
echo "Jouées : " . count($played) . " | Fichiers : " . count($migFiles) . " | En attente : " . count($pending) . "\n";
if (!empty($pending)) {
    echo "⚠️ Migrations en attente : " . implode(', ', $pending) . "\n";
} else {
    echo "✅ Toutes les migrations SQL sont appliquées.\n";
}

// Colonnes critiques
echo "\n=== Colonnes critiques ===\n";
$criticalTables = ['strum', 'tag', 'lienchansontag', 'api_key', 'auth_token', 'chanson'];
foreach ($criticalTables as $ct) {
    if (!in_array(strtolower($ct), $existingLower, true)) {
        echo "- {$ct} : ABSENTE\n";
        continue;
    }
    $cols = [];
    $resCols = $db->query("SHOW COLUMNS FROM `{$ct}`");
    if ($resCols) {
        while ($row = $resCols->fetch_assoc()) {
            $cols[] = (string)$row['Field'];
        }
    }
    echo "- {$ct} : " . implode(', ', $cols) . "\n";
}

// Compteur clés API
if (in_array('api_key', $existingLower, true)) {
    $resTotal = $db->query('SELECT COUNT(*) AS total FROM api_key');
    $totalKeys = ($resTotal && ($r = $resTotal->fetch_assoc())) ? (int)$r['total'] : 0;
    $resActive = $db->query('SELECT COUNT(*) AS actives FROM api_key WHERE is_active = 1 AND (expires_at IS NULL OR expires_at > NOW())');
    $activeKeys = ($resActive && ($r = $resActive->fetch_assoc())) ? (int)$r['actives'] : 0;
    echo "\n=== Clés API ===\n";
    echo "Total : {$totalKeys} | Actives : {$activeKeys}\n";
}

if (!empty($missingTables) || !empty($pending)) {
    exit(1);
}

echo "\n🎉 Base de données saine et alignée !\n";
exit(0);
