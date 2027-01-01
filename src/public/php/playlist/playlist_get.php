<?php
require_once __DIR__ . "/../lib/utilssi.php";
$pasDeMenu = true; // Empêche menu.php de faire un echo, pour que header() fonctionne
require_once __DIR__ . "/../navigation/menu.php";
require_once("playlist.php");
require_once __DIR__ . '/PlaylistFormService.php';

$nomTable = "playlist";

// Sécurité : au moins membre pour voir (redirection déjà faite dans menu?), 
// mais ici on traite des données donc PRIVILEGE_EDITEUR minimum.
if ($_SESSION ['privilege'] < $GLOBALS["PRIVILEGE_EDITEUR"]) {
    redirection($nomTable . "_liste.php");
}

// Récupération des variables de pilotage
$mode = $_POST['mode'] ?? $_GET['mode'] ?? '';
$id = $_POST['id'] ?? $_GET['id'] ?? null;

// Initialisation des données du formulaire pour éviter les warnings
$fnom = $_POST['fnom'] ?? '';
$fdescription = $_POST['fdescription'] ?? '';
$fimage = $_POST['fimage'] ?? '';
$fdate = $_POST['fdate'] ?? date("d/m/Y");
$fhits = $_POST['fhits'] ?? 0;
$ftype = $_POST['ftype'] ?? 0;

// Gestion des critères dynamiques
$criteresArr = [];
if ($ftype == 1) {
    if (!empty($_POST['dyn_tonalite'])) $criteresArr['tonalite'] = $_POST['dyn_tonalite'];
    if (!empty($_POST['dyn_tempo'])) $criteresArr['tempo_famille'] = $_POST['dyn_tempo'];
    if (!empty($_POST['dyn_saison'])) $criteresArr['saison'] = $_POST['dyn_saison'];
    if (!empty($_POST['dyn_strum'])) $criteresArr['idStrum'] = $_POST['dyn_strum'];
    if (!empty($_POST['dyn_tag']) && is_numeric($_POST['dyn_tag'])) $criteresArr['id_tag'] = (int)$_POST['dyn_tag'];
}
$fcriteres = json_encode($criteresArr);

// Nettoyage SQL
if ($_SESSION['mysql']) {
    $fnom = $_SESSION['mysql']->real_escape_string($fnom);
    $fdescription = $_SESSION['mysql']->real_escape_string($fdescription);
}

// Téléversement d'une illustration personnalisée (si fournie)
if (isset($_FILES['fimage_file']) && $_FILES['fimage_file']['error'] === UPLOAD_ERR_OK) {
    $uploaded = PlaylistFormService::handleIllustrationUpload($_FILES['fimage_file'], (int)$id, $fnom);
    if ($uploaded !== null) {
        $fimage = $uploaded;
    }
}

// TRAITEMENT
if ($mode == "MAJ" && $id) {
    if ($_SESSION ['privilege'] < $GLOBALS["PRIVILEGE_ADMIN"]) {
        // Seul l'admin peut changer hits et date, donc on les recharge si on n'est pas admin
        $playlist = cherchePlaylist($id);
        if ($playlist) {
            $fhits = $playlist['hits'] ?? 0;
            $fdate = dateMysqlVersTexte($playlist['date_creation'] ?? $playlist['date'] ?? date("Y-m-d"));
        }
    }

    // Gestion Mosaïque Automatique ou Manuelle Multiple (uniquement si pas d'image fixe uploadée)
    if (empty($fimage) || str_contains($fimage, 'mosaique-automatique')) {
        // On récupère les covers contextuelles
        $covers = PlaylistFormService::getPlaylistContextualCovers($id, 4);
        $fimage = PlaylistFormService::generateMosaic($covers, $fnom, $id);
    } elseif (str_starts_with($fimage, 'preview_')) {
        $applied = PlaylistFormService::applyMosaicPreview($fimage, $fnom, $id);
        if ($applied) {
            $fimage = $applied;
        }
    } elseif (str_contains($fimage, ',')) {
        // Sélection multiple par l'utilisateur (URLs séparées par des virgules)
        $selectedCovers = array_filter(explode(',', $fimage));
        $gridSize = (int)($_POST['mosaic_grid_size'] ?? 0);
        $colorOrder = trim($_POST['mosaic_color_order'] ?? 'manual');
        $fimage = PlaylistFormService::generateMosaic($selectedCovers, $fnom, $id, $gridSize, $colorOrder);
    }

    modifiePlaylist($id, $fnom, $fdescription, $fdate, $fimage, $fhits, $ftype, $fcriteres);
}

if ($mode == "INS") {
    // Par défaut à la création
    $fhits = 0;
    $fdate = date("d/m/Y");

    // Si aucune illustration n'a été téléversée, on génère le visuel neutre par défaut
    if (empty($fimage)) {
        $fimage = PlaylistFormService::generateMosaic([], $fnom);
    }

    creePlaylist($fnom, $fdescription, $fdate, $fimage, $fhits, $ftype, $fcriteres);
}

// Gestion de la demande de suppression
if ($id && $mode == "SUPPR") {
    supprimePlaylist($id);
}

// Redirection finale
redirection($nomTable . "_liste.php");
