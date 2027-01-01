<?php
// Chargement de l'autoloader et des constantes globales de chemins (Django)
$autoloaderPath = dirname(__DIR__, 2) . '/autoload.php';
if (file_exists($autoloaderPath)) {
    require_once $autoloaderPath;
}

if (!defined('IMAGES')) {
    define('IMAGES', "../../images");
}
if (!defined('ICONES')) {
    define('ICONES', IMAGES . "/icones/");
}

if (session_status() === PHP_SESSION_NONE && !headers_sent() && (!defined('PARTOCHES_API_STATELESS') || !PARTOCHES_API_STATELESS)) {
    session_start();
}

if (!isset ($FichierUtilsSi)) {
    // Déclaration des variables globales
    $FichierUtilsSi = 1;

    // --- DÉFINITION DES PRIVILÈGES (Centralisé) ---
    $GLOBALS["PRIVILEGE_INVITE"] = 0;
    $GLOBALS["PRIVILEGE_MEMBRE"] = 1;
    $GLOBALS["PRIVILEGE_EDITEUR"] = 2;
    $GLOBALS["PRIVILEGE_ADMIN"] = 3;

    // Inclusion des différentes librairies
    require_once __DIR__ . "/FichierIni.php";
    require_once(__DIR__ . "/compteur.php");
    require_once(__DIR__ . "/configMysql.php");
    include_once(__DIR__ . "/config-images.php");
    require_once(__DIR__ . "/formulaire.php");
    require_once(__DIR__ . "/html.php");
    require_once(__DIR__ . "/mysql.php");
    include_once(__DIR__ . "/tableHtml.php");
    require_once(__DIR__ . "/Chiffrement.php");
    if (!isset ($_SESSION ["privilege"])) {
        $_SESSION ["privilege"] = 0;
    }

    // MODE SMOKE TEST : On force l'admin si on est en local et qu'on le demande
    if (isset($_GET['smoke_test']) && $_GET['smoke_test'] == '1') {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($ip == '127.0.0.1' || $ip == '::1' || strpos($ip, '172.') === 0) { // Localhost ou réseau Docker
            $_SESSION['privilege'] = 3; // ADMIN
            $_SESSION['id'] = 1;        // Utilisateur par défaut
            $_SESSION['user'] = 'SmokeTest';
        }
    }

    // --- RECONNAISSANCE AUTOMATIQUE ("SE SOUVENIR DE MOI" - 14 JOURS) ---
    if ((empty($_SESSION['user']) || $_SESSION['user'] === 'invite') && class_exists('AuthTokenService')) {
        AuthTokenService::verifierEtConnecter();
    }

    /**
     * Limite la longueur d'une chaine à x caractères
     * @param string $chaine
     * @param int $tailleMax
     * @return string
     */
    function limiteLongueur($chaine, $tailleMax)
    {
        if (strlen((string)$chaine) > $tailleMax) {
            return mb_substr((string)$chaine, 0, $tailleMax - 4) . "...";
        } else {
            return (string)$chaine;
        }
    }

    // Cette fonction retourne une liste des images disponibles sur le site, éventuellement dans un sous-dossier
    function listeImages($subDir = "")
    {
        // On adapte le chemin pour le dossier utilisateurs déplacé dans data/
        $cheminRecherche = IMAGES . $subDir;
        if ($subDir === "/utilisateur") {
            $cheminRecherche = __DIR__ . "/../../data/utilisateurs";
        }

        $tableau = [];
        if (is_dir($cheminRecherche)) {
            $d = dir($cheminRecherche);
            while (false !== ($entry = $d->read())) {
                if (($entry != ".") && ($entry != "..")) {
                    $tableau [$entry] = $entry;
                }
            }
            $d->close();
            asort($tableau);
        }
        return $tableau;
    }

    // Cette fonction retourne un bouton de suppression avec message de confirmation
    function boutonSuppression($lien, $iconePoubelle = "", $cheminImages = "") :string
    {
        $msg = "Voulez-vous vraiment supprimer cet élément ?";
        return "<button type='button' class='btn btn-xs btn-danger' title='Supprimer' onclick=\"confirmeSuppr('$lien', '$msg');\"><i class='glyphicon glyphicon-trash'></i></button>";
    }
    /**
     * Vérifie si l'utilisateur a au moins le privilège demandé
     */
    function aDroits(int $privilegeMin): bool
    {
        if (!isset($_SESSION['privilege'])) return false;
        return (int)$_SESSION['privilege'] >= $privilegeMin;
    }

    /**
     * Raccourci pour vérifier si l'utilisateur est Admin
     */
    function estAdmin(): bool
    {
        $privAdmin = $GLOBALS["PRIVILEGE_EDITEUR"] ?? 2;
        return aDroits((int)$privAdmin);
    }

    // Vérifie qu'une date, selon un format donné, est bien valide - repris sur un exemple dans la doc php
    function validateDate($date, $format = 'd/m/Y') :bool
    {
        $d = DateTime::createFromFormat($format, $date);
        return $d && $d->format($format) == $date;
    }

    /**
     * Reconstruit la table des médias (utilisé après ajout/modif de fichiers ou liens)
     */
    function actualiseMedias(): void
    {
        // On évite les inclusions multiples si on est déjà dans un processus complexe
        MediaService::resetMediaTable();
    }

    // Fonction pour filtrer les données venant de POST et GET
    function filtreGetPost($source, $cle, $type = 'string', $options = []) {
        $valeur = null;

        if (!isset($source[$cle])) {
            return null;
        }

        switch ($type) {
            case 'int':
                $valeur = filter_var($source[$cle], FILTER_VALIDATE_INT);
                break;

            case 'float':
                $valeur = filter_var($source[$cle], FILTER_VALIDATE_FLOAT);
                break;

            case 'bool':
                $valeur = filter_var($source[$cle], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                break;

            case 'email':
                $valeur = filter_var($source[$cle], FILTER_VALIDATE_EMAIL);
                break;

            case 'url':
                $valeur = filter_var($source[$cle], FILTER_VALIDATE_URL);
                break;

            case 'string':
            default:
                $valeur = strip_tags($source[$cle]);
                $valeur = trim($valeur);
                if (isset($options['max_length'])) {
                    $valeur = substr($valeur, 0, (int)$options['max_length']);
                }
                break;
        }

        return $valeur;
    }

    function generateQRCode($url, $size): string
    {

        $apiUrl = "https://api.qrserver.com/v1/create-qr-code/?data=" . urlencode($url) . "&amp;size=".$size."x"."$size";
        return "<img src='$apiUrl' alt='QR Code'>";
    }

}
