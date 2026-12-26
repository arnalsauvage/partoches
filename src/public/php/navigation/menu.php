<?php
require_once file_exists(dirname(__DIR__, 3) . '/autoload.php') ? dirname(__DIR__, 3) . '/autoload.php' : dirname(__DIR__, 2) . '/autoload.php';

/**
 * Gère l'affichage du menu supérieur et l'état de la session utilisateur.
 */
$contenu = "";

// Initialisation de la largeur de fenêtre si absente
if (!isset($_SESSION['largeur-fenetre'])) {
    $_SESSION['largeur-fenetre'] = 800;
}

// Gestion automatique du compte invité si non connecté
if (!isset($_SESSION['user'])) {
    $donnee = Utilisateur::login_utilisateur("invite", "invite");
    if ($donnee) {
        $_SESSION['id'] = $donnee[0];
        $_SESSION['user'] = $donnee[1];
        $_SESSION['email'] = $donnee[7];
        $_SESSION['image'] = $donnee[5];
        $_SESSION['privilege'] = $donnee[11];
    } else {
        $_SESSION['id'] = 1;
        $_SESSION['user'] = "invite";
        $_SESSION['email'] = "test@test.mail";
        $_SESSION['image'] = "";
        $_SESSION['privilege'] = 0;
    }
}

// Messages flash de connexion/déconnexion (Toastr)
$flashToastJs = "";
if (!empty($_SESSION['login'])) {
    $toastCode = match ($_SESSION['login']) {
        "ok"     => "toastr.success('Vous êtes bien connecté.e !');",
        "logout" => "toastr.info('Vous êtes bien déconnecté.e.');",
        "ko"     => "toastr.error('Erreur de login ou mot de passe !');",
        default  => ""
    };
    if ($toastCode) {
        $flashToastJs = "<script>$(function() { $toastCode });</script>";
    }
    $_SESSION['login'] = "";
}

// Construction du Menu (sans le Head automatique)
$logoSite = !empty($_SESSION['logoSite']) ? $_SESSION['logoSite'] : 'logo_site.png';
$titreSite = $_SESSION['titreSite'] ?? 'Partoches Canopée';

// Correction encodage titre site si besoin
if (!empty($titreSite) && !mb_check_encoding($titreSite, 'UTF-8')) {
    $titreSite = mb_convert_encoding($titreSite, 'UTF-8', 'ISO-8859-1');
}

$privilege = $_SESSION['privilege'];
$user = $_SESSION['user'];

// --- CONSTRUCTION DU MENU (HEREDOC) ---

// 1. Médias (Tous)
$lienMedias = "<li><a href=\"../media/listeMedias.php\">Médias</a></li>";

// 2. Chansons (Tous)
$lienChansons = "<li><a href=\"../chanson/chanson_liste.php?razFiltres\">Chansons</a></li>";

// 3. Strums (Tous)
$lienStrums = "<li><a href=\"../strum/strum_liste.php\">Strums</a></li>";

// 4. Songbooks (Tous - destination selon privilège)
$liensSongbook = ($privilege > $GLOBALS["PRIVILEGE_MEMBRE"]) 
    ? "<li><a href=\"../songbook/songbook_liste.php\">Songbooks</a></li>"
    : "<li><a href=\"../songbook/songbook-portfolio.php\">Songbooks</a></li>";

// 5. Playlists (Tous en consultation ; création/édition réservées aux éditeurs/admins)
$lienPlaylists = "<li><a href=\"../playlist/playlist_liste.php\">Playlists</a></li>";

// 6. Liens (Tous)
$lienLiens = "<li><a href=\"../liens/lienurl_liste.php\">Liens</a></li>";

// 7. Outils (Tous)
$lienOutils = <<<HTML
    <li>
        <a href="../../html/diagrammes/">
            <img src="../../images/icones/diagramme.png" class="menu-icon-diagramme" alt="Outils"> Outils
        </a>
    </li>
HTML;

// 8. Utilisateurs (Admin / Editeur)
$liensAdminUsers = "";
if ($privilege > $GLOBALS["PRIVILEGE_MEMBRE"]) {
    $liensAdminUsers = "<li><a href=\"../utilisateur/utilisateur_liste.php\">Utilisateurs</a></li>";
}

// 8. Paramétrage (Admin)
$lienParametrage = "";
if (($user == ($_SESSION['loginParam'] ?? '')) || ($privilege > $GLOBALS["PRIVILEGE_EDITEUR"])) {
    $lienParametrage = "<li><a href=\"../admin/params.php\" title=\"Paramétrage\"><i class=\"glyphicon glyphicon-cog\"></i></a></li>";
}

// ... GESTION DE L'AVATAR ... (inchangé)


// --- GESTION DU ROLE ---
$statutTexte = Utilisateur::statut($privilege);

$roleIcon = match(true) {
    $privilege > $GLOBALS["PRIVILEGE_EDITEUR"] => "glyphicon-king",      // Admin
    $privilege > $GLOBALS["PRIVILEGE_MEMBRE"]  => "glyphicon-pencil",    // Editeur
    $privilege > $GLOBALS["PRIVILEGE_INVITE"]  => "glyphicon-user",      // Membre
    default                                    => "glyphicon-eye-open"   // Invite / Visiteur
};

// Lien connexion / déconnexion
$extraHtml = "";
if ($user != "invite") {
    $authLink = "<a href='../navigation/login.php?logoff=1' title='Se déconnecter' class='auth-btn'><i class='glyphicon glyphicon-off'></i></a>";
} else {
    $extraHtml = file_get_contents(__DIR__ . '/../../html/composants/menuLogin.html');
    $authLink = "<a id='afficherPopup' href='#' title='Se connecter' class='auth-btn auth-btn-pointer'><i class='glyphicon glyphicon-log-in'></i></a>";
    
    // Script de gestion de la popup
    $extraHtml .= <<<JS
    <script>
    $(function() {
        $('#afficherPopup').on('click', function(e) {
            e.preventDefault();
            $('.contenu_popup').fadeToggle(200);
            if ($('.contenu_popup').is(':visible')) {
                $('#login').focus();
            }
        });

        $('.btn-fermer-popup').on('click', function() {
            $('.contenu_popup').fadeOut(200);
        });

        // Empêcher la fermeture quand on clique à l'intérieur de la popup
        $('.contenu_popup').on('mouseup', function(e) {
            e.stopPropagation();
        });

        // Fermeture si clic en dehors
        $(document).on('mouseup', function(e) {
            if (!$('#afficherPopup').is(e.target) && $('#afficherPopup').has(e.target).length === 0) {
                $('.contenu_popup').fadeOut(200);
            }
        });

        // Echap pour fermer
        $(document).on('keyup', function(e) {
            if (e.key === "Escape") {
                $(".contenu_popup").fadeOut(200);
            }
        });
    });
    </script>
JS;
}

$userNav = <<<HTML
    <ul class="nav navbar-nav navbar-right">
        <li class="navbar-user-info">
            <span class="glyphicon $roleIcon role-icon" title="$user ($statutTexte)"></span>
            $authLink
        </li>
    </ul>
HTML;

$contenu .= <<<HTML
<nav class="navbar navbar-inverse navbar-fixed-top">
    <div class="container">
        <div class="navbar-header">
            <button class="navbar-toggle collapsed" data-toggle="collapse" data-target="#main-menu" aria-expanded="false">
                <span class="sr-only">Menu</span>
                <span class="icon-bar"></span><span class="icon-bar"></span><span class="icon-bar"></span>
            </button>
            <a class="navbar-brand navbar-brand-flex" href="../media/listeMedias.php">
                <span class="site-title-nav">$titreSite</span>
                <img src="../../images/navigation/$logoSite" class="logo-nav" alt="logo">
            </a>
        </div>
        <div id="main-menu" class="collapse navbar-collapse">
            <ul class="nav navbar-nav">
                <li class="divider" aria-hidden="true"></li>
                $lienMedias
                $lienChansons
                $lienStrums
                $liensSongbook
                $lienPlaylists
                $lienLiens
                $lienOutils
                $liensAdminUsers
                $lienParametrage
            </ul>
            $userNav
        </div>
    </div>
</nav>
HTML;

$MENU_HTML = $contenu . $extraHtml . $flashToastJs;

// On n'affiche le menu AUTOMATIQUEMENT que si $pasDeMenu n'est pas défini.
// Cela permet aux pages de contrôler l'ordre d'affichage (après envoieHead).
if (!isset($pasDeMenu) || $pasDeMenu === false) {
    echo $MENU_HTML;
}
