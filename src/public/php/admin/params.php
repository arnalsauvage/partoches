<?php
/**
 * CONTROLEUR : params.php (Anciennement paramsEdit.php)
 * Gere l'administration du site.
 */

require_once dirname(__DIR__) . "/lib/configMysql.php";
require_once "AdminService.php";
require_once dirname(__DIR__) . "/api/ApiKeyService.php";

// 1. SECURITE
if (!estAdmin()) {
    header("Location: ../navigation/login.php");
    exit();
}

global $mysqli; 
$adminService = new AdminService($mysqli);
$canManageApiKeys = ApiKeyService::canManageApiKeys();

// 2. ACTIONS AJAX
if (isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'lecture_log':
            echo $adminService->getLogContent($_POST['fichier'] ?? '');
            break;
        case 'execute_sql':
            echo $adminService->executeRawSql($_POST['sql'] ?? '');
            break;
        case 'diagnostic_systeme':
            require_once __DIR__ . "/params_ajax.php";
            handleDiagnostic($adminService, $mysqli);
            break;
        case 'run_migrations':
            try {
                $count = $adminService->runPendingMigrations();
                echo "✅ $count migration(s) appliquee(s) avec succes !";
            } catch (Exception $e) {
                echo "❌ " . $e->getMessage();
            }
            break;
        case 'regenere_medias':
            MediaService::resetMediaTable(); 
            echo "✅ Catalogue regenere avec succes !";
            break;
        case 'regenere_vignettes_all':
            try {
                $res = $adminService->batchRegenerateThumbnails();
                echo "✅ {$res['total']} image(s) vérifiée(s). {$res['generated']} miniature(s) générée(s).";
            } catch (Exception $e) {
                echo "❌ " . $e->getMessage();
            }
            break;
        case 'regenere_favicon':
            header('Content-Type: application/json; charset=UTF-8');
            try {
                $res = $adminService->generateFaviconFromLogo();
                echo json_encode([
                    'ok' => true,
                    'message' => "✅ Favicon générée depuis {$res['source']} dans data/site/favicon.png !",
                    'url' => '../../' . $res['favicon'] . '?v=' . $res['version'],
                ], JSON_UNESCAPED_UNICODE);
            } catch (Exception $e) {
                http_response_code(400);
                echo json_encode([
                    'ok' => false,
                    'message' => "❌ " . $e->getMessage(),
                ], JSON_UNESCAPED_UNICODE);
            }
            break;
        case 'api_key_list':
            header('Content-Type: application/json; charset=UTF-8');
            if (!$canManageApiKeys) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Accès réservé au super-administrateur.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            echo json_encode(['ok' => true, 'keys' => ApiKeyService::listKeys($mysqli)], JSON_UNESCAPED_UNICODE);
            break;
        case 'api_key_create':
            header('Content-Type: application/json; charset=UTF-8');
            if (!$canManageApiKeys) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Accès réservé au super-administrateur.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $name = (string)($_POST['name'] ?? '');
            $rawScopes = $_POST['scopes'] ?? [];
            $scopes = is_array($rawScopes) ? $rawScopes : array_filter(array_map('trim', explode(',', (string)$rawScopes)));
            $expiresDays = isset($_POST['expires_days']) ? (int)$_POST['expires_days'] : 0;
            $expiresAt = ($expiresDays > 0) ? date('Y-m-d H:i:s', strtotime("+{$expiresDays} days")) : null;
            $res = ApiKeyService::createKey($mysqli, $name, $scopes, (int)($_SESSION['id'] ?? 1), $expiresAt);
            http_response_code((int)($res['status'] ?? 200));
            $res['keys'] = ApiKeyService::listKeys($mysqli);
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            break;
        case 'api_key_toggle':
            header('Content-Type: application/json; charset=UTF-8');
            if (!$canManageApiKeys) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Accès réservé au super-administrateur.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $keyId = (int)($_POST['id'] ?? 0);
            $isActive = !empty($_POST['is_active']) && $_POST['is_active'] !== '0' && $_POST['is_active'] !== 'false';
            $res = ApiKeyService::toggleKey($mysqli, $keyId, $isActive);
            http_response_code((int)($res['status'] ?? 200));
            $res['keys'] = ApiKeyService::listKeys($mysqli);
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            break;
        case 'api_key_delete':
            header('Content-Type: application/json; charset=UTF-8');
            if (!$canManageApiKeys) {
                http_response_code(403);
                echo json_encode(['ok' => false, 'error' => 'Accès réservé au super-administrateur.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $keyId = (int)($_POST['id'] ?? 0);
            $res = ApiKeyService::deleteKey($mysqli, $keyId);
            http_response_code((int)($res['status'] ?? 200));
            $res['keys'] = ApiKeyService::listKeys($mysqli);
            echo json_encode($res, JSON_UNESCAPED_UNICODE);
            break;
        case 'export_db':
            $filePath = $adminService->exportDatabase();
            if ($filePath && file_exists($filePath)) {
                if (ob_get_level()) ob_end_clean();
                
                header('Content-Description: File Transfer');
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="' . basename($filePath) . '"');
                header('Expires: 0');
                header('Cache-Control: must-revalidate');
                header('Pragma: public');
                header('Content-Length: ' . filesize($filePath));
                readfile($filePath);
                exit;
            } else {
                http_response_code(500);
                echo "❌ Erreur lors de l'export de la base de données. Verifiez les permissions du dossier data/backups et la presence de mysqldump.";
            }
            break;
    }
    exit;
}

// 3. LOGIQUE METIER (Chargement des donnees)
$fichierIni = class_exists('FichierIni') ? FichierIni::getParamsIniPath() : (defined('CONF_DIR') ? CONF_DIR . "/params.ini" : dirname(__DIR__, 2) . "/data/conf/params.ini");
$ini_objet = new FichierIni();
$ini_objet->m_load_fichier($fichierIni);
$alerts = "";

// Sauvegarde si POST normal
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $bModif = false;
    $footer = new Footer();
    $allKeys = ["loginParam", "urlSite", "EmailAdmin", "titreSite", "sousTitreSite", "logoSite", "theme", "proxyAllowedOrigin", "mailOubliMotDePasse", "nomEmailOubliMotDePasse", "largeurMaxImageChanson", "hauteurMaxImageChanson", "cleGetSongBpm", "GEMINI_API_KEY", "MAMMOUTH_API_KEY", "monServeur", "maBase", "login", "motDePasse", "log_level"];
    foreach ($allKeys as $key) {
        if (isset($_POST[$key])) {
            $group = (in_array($key, ["monServeur", "maBase", "login", "motDePasse"])) ? "mysql" : (in_array($key, ["log_level"]) ? "admin" : "general");
            $valToSave = $_POST[$key];
            if ($key === 'theme') {
                $valToSave = preg_match('/^[a-z0-9_-]+$/i', (string)$valToSave) ? strtolower((string)$valToSave) : 'canopee';
                $_SESSION['themeSite'] = $valToSave;
            } elseif ($key === 'proxyAllowedOrigin') {
                $_SESSION['proxyAllowedOrigin'] = trim((string)$valToSave);
            } elseif ($key === 'titreSite') {
                $_SESSION['titreSite'] = $valToSave;
            } elseif ($key === 'urlSite') {
                $_SESSION['urlSite'] = $valToSave;
            } elseif ($key === 'logoSite') {
                $_SESSION['logoSite'] = basename((string)$valToSave);
                $valToSave = $_SESSION['logoSite'];
            }
            $ini_objet->m_put($valToSave, $key, $group);
            $bModif = true;
        }
    }

    // Gestion du switch display_errors (case à cocher)
    if (isset($_POST['display_errors_submitted'])) {
        $displayErrorsNew = (!empty($_POST['display_errors'])) ? "1" : "0";
        $ini_objet->m_put($displayErrorsNew, "display_errors", "admin");
        $bModif = true;
    }

    if (isset($_POST['footerHtml'])) {
        $footerHtmlRaw = strip_tags($_POST['footerHtml'], '<a><br><img><strong><em><p>');
        $ini_objet->m_put($footerHtmlRaw, 'footerHtml', 'footer');
        $footer->setHtml($footerHtmlRaw);
        $bModif = true;
    }
    if ($bModif) { 
        $footer->sauveBdd(); 
        $ini_objet->save(); 
        $alerts = "<div class='alert alert-success'><span class='glyphicon glyphicon-ok'></span> Configuration enregistrée avec succès !</div>"; 
    }
}

// Preparation des variables pour la vue
$logoActuel = $ini_objet->m_valeur('logoSite', 'general');
$dataDirFav = defined('PUBLIC_DATA_DIR') ? PUBLIC_DATA_DIR : dirname(__DIR__, 2) . '/data';
$customFavFile = $dataDirFav . '/site/favicon.png';
$faviconPreviewUrl = file_exists($customFavFile)
    ? '../../data/site/favicon.png?v=' . (filemtime($customFavFile) ?: time())
    : '../../favicon.ico';
$faviconSourceLabel = file_exists($customFavFile) ? 'Personnalisée (data/site/favicon.png — hors Git)' : 'Par défaut (favicon.ico)';
$footer = new Footer();
$footerHtml = htmlspecialchars($footer->getHtml());

$displayErrorsVal = $ini_objet->m_valeur('display_errors', 'admin');
$displayErrorsChecked = ($displayErrorsVal === "1" || $displayErrorsVal === 1) ? 'checked' : '';

function champInputView($ini, $name, $label, $type, $groupe) {
    $val = $ini->m_valeur($name, $groupe) ?? '';
    if (!empty($val) && !mb_check_encoding($val, 'UTF-8')) $val = mb_convert_encoding($val, 'UTF-8', 'ISO-8859-1');
    $val = htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
    $isPwd = (str_contains(strtolower($name), 'key') || str_contains(strtolower($name), 'passe') || $name === 'cleGetSongBpm');
    
    $out = "<div class='form-group-django'><label class='label-django'>$label</label><div class='input-group-django'>";
    $out .= "<input type='" . ($isPwd ? "password" : $type) . "' class='input-django' name='$name' id='$name' value='$val'>";
    if ($isPwd) $out .= "<button type='button' class='btn-toggle-pwd' data-target='$name'><span class='glyphicon glyphicon-eye-open'></span></button>";
    $out .= "</div></div>";
    return $out;
}

$themeActuel = strtolower(trim((string)($ini_objet->m_valeur('theme', 'general') ?? 'canopee')));
if (!in_array($themeActuel, ['canopee', 'top5'], true)) {
    $themeActuel = 'canopee';
}
$selCanopee = ($themeActuel === 'canopee') ? ' selected' : '';
$selTop5 = ($themeActuel === 'top5') ? ' selected' : '';
$themeField = "<div class='form-group-django'><label class='label-django' for='theme'>Thème visuel</label><div class='input-group-django'>"
    . "<select class='input-django' name='theme' id='theme'>"
    . "<option value='canopee'{$selCanopee}>Canopée (Bois, Terroir &amp; Beige)</option>"
    . "<option value='top5'{$selTop5}>Top 5 — Club Ukulélé (Noir, Or, Rouge &amp; Blanc)</option>"
    . "</select></div></div>";

$genFields1 = champInputView($ini_objet, "titreSite", "Nom du site", "text", "general") . champInputView($ini_objet, "sousTitreSite", "Slogan", "text", "general") . champInputView($ini_objet, "urlSite", "URL racine", "text", "general") . $themeField;
$genFields2 = champInputView($ini_objet, "EmailAdmin", "Email admin", "email", "general") . champInputView($ini_objet, "proxyAllowedOrigin", "Origine Proxy autorisée ('none' pour désactiver)", "text", "general") . champInputView($ini_objet, "cleGetSongBpm", "Cle GetSongBpm", "text", "general") . champInputView($ini_objet, "GEMINI_API_KEY", "Cle Gemini", "text", "general") . champInputView($ini_objet, "MAMMOUTH_API_KEY", "Cle Mammouth", "text", "general");
$mysqlFields = champInputView($ini_objet, "monServeur", "Serveur MySQL", "text", "mysql") . champInputView($ini_objet, "maBase", "Base MySQL", "text", "mysql") . champInputView($ini_objet, "login", "Login MySQL", "text", "mysql") . champInputView($ini_objet, "motDePasse", "Mot de passe MySQL", "password", "mysql");

$logLinks = "";
$logsPattern = (defined('DATA_DIR') ? DATA_DIR : dirname(__DIR__, 2) . '/data') . "/logs/*.{txt,htm,log,html}";
foreach (glob($logsPattern, GLOB_BRACE) as $l) {
    $b = basename($l); 
    $logLinks .= "<a href='#' class='list-group-item item-log-dj' data-file='$b'>$b</a>";
}

// Données de l'onglet Clés API (super-admin uniquement)
$apiKeysList = [];
$apiScopesCatalog = ApiKeyService::SCOPES;
$apiPresets = ApiKeyService::PRESETS;
$urlSiteBase = rtrim(trim((string)($ini_objet->m_valeur('urlSite', 'general') ?? '')), '/');
if ($urlSiteBase === '') {
    $urlSiteBase = 'http://localhost:8080';
}
$apiV1BaseUrl = $urlSiteBase . '/api/v1';
$apiOpenApiUrl = '/api/v1/openapi.json';
if ($canManageApiKeys) {
    $apiKeysList = ApiKeyService::listKeys($mysqli);
}

// 4. RENDU
$headHtml = envoieHead("Parametrage", "../../css/params.css");
$pasDeMenu = true;
require_once "../navigation/menu.php";

echo $headHtml;
echo $MENU_HTML;
include "params_view.phtml";
echo envoieFooter();
