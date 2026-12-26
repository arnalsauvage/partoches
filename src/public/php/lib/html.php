<?php
require_once __DIR__ . '/../../autoload.php'; // load path constants
require_once PHP_DIR . '/navigation/Footer.php';
require_once PHP_DIR . '/lib/Image.php';

if (!isset($FichierHtml)) {
    $FichierHtml = 1;

    function ancre($url, $libelle, $classe = -1, $nouvellefenetre = -1, $titre=-1)
    {
        $optionClasse = ($classe != -1) ? " class=\"$classe\"" : "";
        $optionTitre = ($titre != -1) ? " title=\"" . htmlspecialchars($titre) . "\"" : "";
        $optionFenetre = ($nouvellefenetre != -1) ? ' target="_blank"' : "";
        
        $urlPropre = str_replace('&amp;', '&', $url);
        $urlPropre = str_replace('&', '&amp;', $urlPropre);
        
        return "<a href=\"$urlPropre\"$optionFenetre$optionClasse$optionTitre>$libelle</a>";
    }

    function titre($texte, $niveau)
    {
        return "<h$niveau>$texte</h$niveau>";
    }

    function image($urlImage, $largeur = -1, $hauteur = -1, $alt = "image décorative", $class = "")
    {
        $attrLargeur = ($largeur != -1 && $largeur <> "100%") ? " width=\"$largeur\"" : "";
        $attrHauteur = ($hauteur != -1 && $hauteur <> "100%") ? " height=\"$hauteur\"" : "";
        return "<img src=\"$urlImage\"" . $attrLargeur . $attrHauteur . " alt=\"$alt\" class=\"$class\">\n";
    }

    function affichePochette($nomFichier, $id, $largeur = 48, $hauteur = 48)
    {
        if (empty($nomFichier) && !empty($id)) {
            if (class_exists('Chanson')) {
                $ch = Chanson::load($id);
                if ($ch && $ch->getCover()) {
                    $nomFichier = $ch->getCover();
                }
            }
        }

        if (empty($nomFichier)) return fallbackPochette($largeur, $hauteur);

        if (str_starts_with($nomFichier, 'http://') || str_starts_with($nomFichier, 'https://')) {
            return "<img src=\"" . htmlspecialchars($nomFichier) . "\" width=\"$largeur\" height=\"$hauteur\" alt=\"couverture\" class=\"img-thumbnail\" loading=\"lazy\" style=\"object-fit: cover;\">";
        }

        if (str_contains($nomFichier, '/')) {
            $nomFichier = basename($nomFichier);
        }

        $tailleVignette = ($largeur > 100) ? 'sd' : 'mini';
        $relPath = $id . "/" . $nomFichier;
        $urlVignette = Image::getThumbnailUrl($relPath, $tailleVignette);

        if (str_contains($urlVignette, 'icone_musique.png') || str_contains($urlVignette, 'vinyle.png')) {
            $directUrl = "../../data/chansons/$id/$nomFichier";
            $directPath = dirname(__DIR__, 2) . "/data/chansons/$id/$nomFichier";
            if (file_exists($directPath)) {
                return "<img src=\"$directUrl\" width=\"$largeur\" height=\"$hauteur\" alt=\"couverture\" class=\"img-thumbnail\" loading=\"lazy\" style=\"object-fit: cover;\">";
            }
            return fallbackPochette($largeur, $hauteur);
        }
        return "<img src=\"$urlVignette\" width=\"$largeur\" height=\"$hauteur\" alt=\"couverture\" class=\"img-thumbnail\" loading=\"lazy\" style=\"object-fit: cover;\">";
    }

    function fallbackPochette($largeur, $hauteur)
    {
        $urlFallback = "../../images/icones/vinyle.png";
        return "<img src=\"$urlFallback\" width=\"$largeur\" height=\"$hauteur\" alt=\"Pochette vinyle par défaut\" class=\"img-thumbnail\" loading=\"lazy\" style=\"object-fit: cover;\">";
    }

    function champSelect($liste, $numero, $nom)
    {
        $champSelect = "<select name=$nom size=\"1\">";
        $choix = 0;
        while ($ligne = $liste->fetch_assoc()) {
            $choix++;
            $selected = ($numero == $choix) ? "selected " : "";
            $val = $ligne['nom'] ?? $ligne[1] ?? reset($ligne);
            $champSelect .= "<option $selected value=$choix>" . $val . "</option>";
        }
        return $champSelect . "</select>";
    }

    function ecritHtml($texte)
    {
        return $texte;
    }

    function entreBalise($texte, $balise)
    {
        return "<" . $balise . "> " . htmlentities($texte) . "</" . $balise . ">";
    }

    function redirection($url)
    {
        if (headers_sent()) echo '<meta http-equiv="refresh" content="0;URL=' . $url . '">';
        else header("Location: $url");
        exit;
    }

    function lienCliquable($texte)
    {
        $texte = preg_replace('/https?:\/\/[\w\-\.!~#?&=+\*\'"(),\/]+/','<a href="$0">$0</a>', $texte);
        return str_replace("href=\"www.", "href=\"http://www.", $texte);
    }

    function transformerAdressesEnLiens(int $indice, array $tableau, $debug_fonc=false): array
    {
        if (!str_contains($tableau[$indice], "<")) {
            $chaine = $tableau[$indice];
            $tableau[$indice] = lienCliquable($tableau[$indice]);
        } else {
            $chaine = $tableau[$indice];
        }
        return array($chaine, $tableau);
    }

    function ajouteLiens($texte)
    {
        $indice = 0; $niveau = 0; $tableau = array("");
        $longueur = strlen($texte);
        for ($i = 0; $i < $longueur; $i++) {
            if ($texte[$i] == "<") {
                if (($i > 0) && ($niveau == 0)) { $indice++; $tableau[$indice] = ""; }
                $niveau++;
            }
            if ($texte[$i] == ">") {
                $niveau--; $tableau[$indice] .= $texte[$i];
                if ($niveau == 0) { $indice++; $tableau[$indice] = ""; }
            } else { $tableau[$indice] .= $texte[$i]; }
        }
        for ($j = 0; $j <= $indice; $j++) {
            list($unused, $tableau) = transformerAdressesEnLiens($j, $tableau);
        }
        return implode($tableau);
    }

    /**
     * Alias pour envoieHead (historique)
     */
    function envoieEntete($titrePage = "", $feuilleCss = "")
    {
        return envoieHead($titrePage, $feuilleCss);
    }

    /**
     * Génère les balises HTML <link> de favicon en privilégiant la favicon générée hors Git (data/site/favicon.png).
     */
    function getFaviconTagsHtml(string $publicUrl = '', string $relPath = ''): string
    {
        $publicDir = defined('PUBLIC_DIR') ? PUBLIC_DIR : dirname(__DIR__, 2);
        $dataDir = defined('PUBLIC_DATA_DIR') ? PUBLIC_DATA_DIR : ($publicDir . '/data');
        $customFav = $dataDir . '/site/favicon.png';
        $customApple = $dataDir . '/site/apple-touch-icon.png';
        $baseUrl = ($publicUrl !== '') ? rtrim($publicUrl, '/') . '/' : (($relPath !== '') ? $relPath : '/');

        if (file_exists($customFav)) {
            $vFav = filemtime($customFav) ?: time();
            $tags = '<link rel="icon" type="image/png" href="' . $baseUrl . 'data/site/favicon.png?v=' . $vFav . '">';
            if (file_exists($customApple)) {
                $vApp = filemtime($customApple) ?: $vFav;
                $tags .= "\n    " . '<link rel="apple-touch-icon" href="' . $baseUrl . 'data/site/apple-touch-icon.png?v=' . $vApp . '">';
            }
            return $tags;
        }

        return '<link rel="icon" href="' . $relPath . 'favicon.ico" type="image/x-icon">';
    }

    function envoieHead($titrePage = "", $feuilleCss = "")
    {
        $siteTitle = $_SESSION['titreSite'] ?? 'Partoches Canopée';
        $fullTitle = ($titrePage && !str_contains(strtolower($titrePage), strtolower($siteTitle))) ? "$siteTitle - $titrePage" : ($titrePage ?: $siteTitle);
        
        $relPath = (strpos($_SERVER['PHP_SELF'], '/php/') !== false) ? "../../" : "";
        $v = time();

        // Utilisation des constantes de l'autoloader
        $vendorUrl = defined('VENDOR_URL') ? VENDOR_URL : "{$relPath}vendor";
        $publicUrl = defined('PUBLIC_URL') ? PUBLIC_URL : "{$relPath}";

        // Gestion multi-thèmes (par défaut : canopee)
        $themeSite = $_SESSION['themeSite'] ?? 'canopee';
        $themeSite = preg_match('/^[a-z0-9_-]+$/i', (string)$themeSite) ? strtolower((string)$themeSite) : 'canopee';
        $themeCssTag = "";
        if ($themeSite !== 'canopee') {
            $themeCssPath = (defined('PUBLIC_DIR') ? PUBLIC_DIR : dirname(__DIR__, 2)) . "/css/theme-{$themeSite}.css";
            if (file_exists($themeCssPath)) {
                $themeCssTag = "\n    <link rel=\"stylesheet\" type=\"text/css\" href=\"{$publicUrl}/css/theme-{$themeSite}.css?v=$v\">";
            }
        }
        $bodyClass = "theme-{$themeSite}";
        $faviconTags = getFaviconTagsHtml($publicUrl, $relPath);

        $head = <<<HTML
<!doctype html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {$faviconTags}
    
    <!-- Vendor CSS -->
    <link href="{$vendorUrl}/css/bootstrap.min.css" rel="stylesheet">
    <link href="{$vendorUrl}/css/jquery-ui.1.12.1.css" rel="stylesheet">
    <link href="{$vendorUrl}/css/toastr.min.css" rel="stylesheet" type="text/css">
    
    <!-- Design System -->
    <link rel="stylesheet" type="text/css" href="{$publicUrl}/css/styles-communs.css?v=$v">
    <link rel="stylesheet" type="text/css" href="{$publicUrl}/css/composants-canopee.css?v=$v">
    <link rel="stylesheet" type="text/css" href="{$publicUrl}/css/params.css?v=$v">
    <link rel="stylesheet" media="screen" type="text/css" title="resolution" href="$feuilleCss" />{$themeCssTag}
    
    <style>
        /* Django CSS Fix : On s'assure que le voile sombre ne reste jamais bloqué */
        body:not(.modal-open) .modal-backdrop { display: none !important; }
        .modal-backdrop { z-index: 1040 !important; }
        .modal { z-index: 1050 !important; }
    </style>

    <!-- Vendor JS (Ordre CRITIQUE) -->
    <script src="{$vendorUrl}/js/jquery-1.12.4.min.js"></script>
    <script src="{$vendorUrl}/js/jquery-ui.1.12.1.min.js"></script>
    <script src="{$vendorUrl}/js/bootstrap.min.js"></script>
    <script src="{$vendorUrl}/js/toastr.min.js"></script>
    
    <!-- Scripts locaux -->
    <script src="{$publicUrl}/js/utilsJquery.js?v=$v"></script>
    <script src="{$publicUrl}/js/precise-star-rating.js?v=$v"></script>
    
    <!-- Select2 (CDN) -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    
    <title>$fullTitle</title>
</head>
<body class="$bodyClass">
HTML;
        return $head;
    }

    function envoieFooter()
    {
        $footer = new Footer();
        $footerHtml = $footer->getHtml();

        $titreCopyright = htmlspecialchars(!empty($_SESSION['titreSite']) ? $_SESSION['titreSite'] : 'Partoches Canopée', ENT_QUOTES, 'UTF-8');
        $urlSiteFallback = htmlspecialchars(!empty($_SESSION['urlSite']) ? $_SESSION['urlSite'] : 'https://partoches.canopee-musique.fr', ENT_QUOTES, 'UTF-8');

        if (!$footerHtml) {
            $footerHtml = <<<HTML
            {$titreCopyright} : 
            <a href="{$urlSiteFallback}" target="_blank">Partoches</a>
HTML;
        }

        $relPath = (strpos($_SERVER['PHP_SELF'], '/php/') !== false) ? "../../" : "";
        $publicUrl = defined('PUBLIC_URL') ? PUBLIC_URL : "{$relPath}";

        $retour = <<<HTML
<footer class="site-footer">
    <div class="container">
        <div class="footer-content">$footerHtml</div>
        <div class="footer-legal">
            <a href="../../html/mentionsLegales.html" target="_blank">Mentions légales</a>
            <span class="separator">|</span>
            <a href="../../html/merci.html" target="_blank">Mercis</a>
            <span class="separator">|</span>
            <span>&copy; 2018 - 2026 {$titreCopyright}</span>
        </div>
    </div>
</footer>

<div class="modal fade" id="modalConfirmation" tabindex="-1" role="dialog" aria-labelledby="modalConfirmationLabel" aria-hidden="true">
  <div class="modal-dialog modal-sm">
    <div class="modal-content modal-django-content">
      <div class="modal-header modal-django-header">
        <h2 class="modal-title modal-django-title" id="modalConfirmationLabel"><i class="glyphicon glyphicon-warning-sign"></i> Confirmation</h2>
      </div>
      <div class="modal-body text-center modal-django-body">
        <p id="modalConfirmationMessage" class="modal-django-text"></p>
      </div>
      <div class="modal-footer modal-django-footer">
        <button type="button" class="btn btn-default btn-sm btn-modal-django btn-modal-django-cancel" data-dismiss="modal">Annuler</button>
        <button type="button" id="btnConfirmAction" class="btn btn-danger btn-sm btn-modal-django btn-modal-django-confirm">Confirmer</button>
      </div>
    </div>
  </div>
</div>
</body>
</html>
HTML;
        return $retour;
    }

    function myUrlEncode($string)
    {
        $entities = array('%25', '%20', '%21', '%2A', '%27', '%28', '%29', '%3B', '%3A', '%40', '%26', '%3D', '%2B', '%24', '%2C', '%2F', '%3F', '%23', '%5B', '%5D');
        $replacements = array("%", ' ', '!', '*', "'", "(", ")", ";", ":", "@", "&", "=", "+", "$", ",", "/", "?", "#", "[", "]");
        return str_replace($replacements, $entities, $string);
    }

    function echappeGuillemetSimple($chaine)
    {
        return str_replace("'", "&#39;", $chaine);
    }

    function simplifieNomFichier($nomOriginal) {
        $info = pathinfo($nomOriginal);
        $baseName = $info['filename'] ?? $nomOriginal;
        $ext = isset($info['extension']) && $info['extension'] !== '' ? '.' . strtolower($info['extension']) : '';

        $table = array(
            'Š'=>'S', 'š'=>'s', 'Đ'=>'Dj', 'đ'=>'dj', 'Ž'=>'Z', 'ž'=>'z', 'Č'=>'C', 'č'=>'c', 'Ć'=>'C', 'ć'=>'c',
            'À'=>'A', 'Á'=>'A', 'Â'=>'A', 'Ã'=>'A', 'Ä'=>'A', 'Å'=>'A', 'Æ'=>'A', 'Ç'=>'C', 'È'=>'E', 'É'=>'E',
            'Ê'=>'E', 'Ë'=>'E', 'Ì'=>'I', 'Í'=>'I', 'Î'=>'I', 'Ï'=>'I', 'Ñ'=>'N', 'Ò'=>'O', 'Ó'=>'O', 'Ô'=>'O',
            'Õ'=>'O', 'Ö'=>'O', 'Ø'=>'O', 'Ù'=>'U', 'Ú'=>'U', 'Û'=>'U', 'Ü'=>'U', 'Ý'=>'Y', 'Þ'=>'B', 'ß'=>'Ss',
            'à'=>'a', 'á'=>'a', 'â'=>'a', 'ã'=>'a', 'ä'=>'a', 'å'=>'a', 'æ'=>'a', 'ç'=>'c', 'è'=>'e', 'é'=>'e',
            'ê'=>'e', 'ë'=>'e', 'ì'=>'i', 'í'=>'i', 'î'=>'i', 'ï'=>'i', 'ð'=>'o', 'ñ'=>'n', 'ò'=>'o', 'ó'=>'o',
            'ô'=>'o', 'õ'=>'o', 'ö'=>'o', 'ø'=>'o', 'ù'=>'u', 'ú'=>'u', 'û'=>'u', 'ý'=>'y', 'ÿ'=>'y', 'Ŕ'=>'R', 'ŕ'=>'r'
        );
        $clean = strtr($baseName, $table);
        $clean = str_replace('#', 'diese', $clean);
        $clean = preg_replace('/[^a-zA-Z0-9]+/', '-', $clean);
        $clean = preg_replace('/-+/', '-', $clean);
        $clean = trim($clean, '-');

        if ($clean === '') {
            $clean = 'fichier';
        }

        return $clean . $ext;
    }
}
