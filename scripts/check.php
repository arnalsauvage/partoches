<?php
/**
 * Boucle de validation déterministe unique — Partoches (Méthode Arnal v3.0)
 * Exécutée via : composer check (ou php scripts/check.php)
 *
 * Enchaîne :
 *   1. Lint syntaxique PHP (php -l) sur src/, scripts/, tests/
 *   2. Lint syntaxique JS (node -c) si node est disponible
 *   3. Suite PHPUnit complète (tests/)
 *   4. Smoke Tests & HTML Lint (tests/smoke/)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI uniquement.\n");
}

$root = dirname(__DIR__);

function runStep(string $title, callable $fn): void
{
    echo "\n=== {$title} ===\n";
    $ok = $fn();
    if (!$ok) {
        fwrite(STDERR, "\n❌ ÉCHEC sur : {$title}\n");
        exit(1);
    }
    echo "✅ OK : {$title}\n";
}

// 1. Lint syntaxique PHP
runStep('1/4 — Lint syntaxique PHP (src/, scripts/, tests/)', static function () use ($root): bool {
    $dirs = [$root . '/src/public/php', $root . '/src/public/api', $root . '/scripts', $root . '/tests'];
    $checked = 0;
    $errors = 0;
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!$file->isFile()) continue;
            $ext = strtolower($file->getExtension());
            if (!in_array($ext, ['php', 'phtml'], true)) continue;
            $cmd = PHP_BINARY . ' -l ' . escapeshellarg($file->getPathname()) . ' 2>&1';
            $out = [];
            $code = 0;
            exec($cmd, $out, $code);
            $checked++;
            if ($code !== 0) {
                $errors++;
                fwrite(STDERR, implode("\n", $out) . "\n");
            }
        }
    }
    echo "Fichiers PHP/PHTML vérifiés : {$checked} (erreurs : {$errors})\n";
    return $errors === 0;
});

// 2. Lint syntaxique JS (si node présent)
runStep('2/4 — Lint syntaxique JS (src/public/js/*.js)', static function () use ($root): bool {
    $nodeBin = trim((string)shell_exec('command -v node 2>/dev/null'));
    if ($nodeBin === '') {
        echo "Info : binaire `node` non installé dans cet environnement (vérifier côté hôte avec `node -c`).\n";
        return true;
    }
    $jsFiles = glob($root . '/src/public/js/*.js') ?: [];
    $errors = 0;
    foreach ($jsFiles as $f) {
        $out = [];
        $code = 0;
        exec(escapeshellcmd($nodeBin) . ' -c ' . escapeshellarg($f) . ' 2>&1', $out, $code);
        if ($code !== 0) {
            $errors++;
            fwrite(STDERR, "Erreur JS dans " . basename($f) . " :\n" . implode("\n", $out) . "\n");
        }
    }
    echo "Fichiers JS vérifiés : " . count($jsFiles) . " (erreurs : {$errors})\n";
    return $errors === 0;
});

// 3. Tests unitaires & intégration PHPUnit
runStep('3/4 — Suite PHPUnit (tests/)', static function () use ($root): bool {
    $phpunit = $root . '/vendor/bin/phpunit';
    if (!file_exists($phpunit)) {
        fwrite(STDERR, "PHPUnit introuvable : {$phpunit}\n");
        return false;
    }
    $code = 0;
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($phpunit) . ' ' . escapeshellarg($root . '/tests'), $code);
    return $code === 0;
});

// 4. Smoke Tests & HTML Lint
runStep('4/4 — Smoke Tests & HTML Lint (tests/smoke/)', static function () use ($root): bool {
    $phpunit = $root . '/vendor/bin/phpunit';
    $smokeDir = $root . '/tests/smoke';
    if (!is_dir($smokeDir)) {
        echo "Aucun dossier tests/smoke trouvé.\n";
        return true;
    }
    $fp = @fsockopen('127.0.0.1', 80, $errno, $errstr, 1.0);
    if ($fp) {
        fclose($fp);
    } elseif (getenv('CI') === 'true' || getenv('GITHUB_ACTIONS') === 'true') {
        echo "Info CI : pas de serveur HTTP sur 127.0.0.1:80 dans ce runner — Smoke Tests HTTP réservés à l'environnement Docker.\n";
        return true;
    }
    $code = 0;
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($phpunit) . ' ' . escapeshellarg($smokeDir), $code);
    return $code === 0;
});

echo "\n🎉 BOUCLE DÉTERMINISTE 100 % PASS !\n";
