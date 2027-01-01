<?php
/**
 * CONTRÔLEUR : playlist_voir.php
 * Affiche une playlist classique (?id=<id>) ou une playlist automatique par tag (?tag=<slug>).
 */

require_once file_exists(dirname(__DIR__, 3) . '/autoload.php')
    ? dirname(__DIR__, 3) . '/autoload.php'
    : dirname(__DIR__, 2) . '/autoload.php';
require_once LIB_DIR . '/utilssi.php';
$pasDeMenu = true;
require_once PHP_DIR . '/navigation/menu.php';
require_once __DIR__ . '/playlist.php';
require_once PHP_DIR . '/liens/lienChansonPlaylist.php';
require_once PHP_DIR . '/chanson/Chanson.php';
require_once PHP_DIR . '/document/Document.php';
require_once PHP_DIR . '/tag/TagRepository.php';
require_once PHP_DIR . '/tag/TagService.php';
if (!class_exists('Utilisateur')) {
    require_once PHP_DIR . '/utilisateur/Utilisateur.php';
}

function adapterLiensCartePourPlaylist(string $card): string
{
    $card = str_replace("href='chanson_voir.php", "href='../chanson/chanson_voir.php", $card);
    $card = str_replace("href='chanson_form.php", "href='../chanson/chanson_form.php", $card);
    return str_replace("href='?filtre", "href='../chanson/chanson_liste.php?filtre", $card);
}

$viewMode = 'playlist';
$notFoundMessage = '';
$cardsHtml = [];
$tagData = null;

// --- MODE PLAYLIST AUTOMATIQUE PAR TAG (?tag=<slug>) ---
if (isset($_GET['tag']) && trim((string)$_GET['tag']) !== '') {
    $viewMode = 'tag';
    $tagSlug = (string)$_GET['tag'];
    $triTag = (string)($_GET['tri'] ?? 'nom');
    $tagData = TagService::buildTagViewData($tagSlug, $triTag);

    if ($tagData === null) {
        http_response_code(404);
        $notFoundMessage = "Ce tag est introuvable.";
        $pageTitle = "Tag introuvable";
    } else {
        $pageTitle = "Tag : " . $tagData['tag']['nom'];
        foreach ($tagData['chansons'] as $row) {
            $chansonObj = Chanson::load((int)$row['id']);
            if ($chansonObj && $chansonObj->getId() > 0) {
                $cardsHtml[] = adapterLiensCartePourPlaylist($chansonObj->afficheCarteChanson());
            }
        }
    }

    echo envoieHead($pageTitle, '');
    echo $MENU_HTML;
    include __DIR__ . '/views/playlist_voir_view.phtml';
    echo envoieFooter();
    exit;
}

// --- MODE PLAYLIST CLASSIQUE (?id=<id>) ---
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    http_response_code(400);
    $notFoundMessage = "Identifiant de playlist invalide.";
    echo envoieHead("Voir Playlist", '');
    echo $MENU_HTML;
    include __DIR__ . '/views/playlist_voir_view.phtml';
    echo envoieFooter();
    exit;
}

$idPlaylist = (int)$_GET['id'];
$donnee = chercheplaylist($idPlaylist);

if (!$donnee) {
    http_response_code(404);
    $notFoundMessage = "Playlist introuvable.";
    echo envoieHead("Playlist introuvable", '');
    echo $MENU_HTML;
    include __DIR__ . '/views/playlist_voir_view.phtml';
    echo envoieFooter();
    exit;
}

augmenteHits('playlist', $idPlaylist);

$nomPlaylist = (string)($donnee['nom'] ?? '');
$description = (string)($donnee['description'] ?? '');
$datePub = dateMysqlVersTexte($donnee['date_creation'] ?? $donnee['date'] ?? '');
$hits = (int)($donnee['hits'] ?? 0);
$typePl = (int)($donnee['type'] ?? 0);
$tri = (string)($_GET['tri'] ?? ($typePl == 1 ? 'nom' : 'ordre'));

$canEditPlaylist = isset($_SESSION['privilege']) && (int)$_SESSION['privilege'] > (int)$GLOBALS['PRIVILEGE_MEMBRE'];
global $playlistForm;
$playlistFormUrl = $playlistForm ?? 'playlist_form.php';

$imagePochette = (string)($donnee['image'] ?? '');
$srcPochette = '';
if ($imagePochette !== '') {
    $srcPochette = str_contains($imagePochette, '/') ? $imagePochette : '/data/playlists/' . $imagePochette;
} else {
    $legacyImage = imagePlaylist($idPlaylist);
    if (!empty($legacyImage)) {
        $srcPochette = '/data/playlists/' . $legacyImage;
    }
}

$labels = [
    'ordre' => 'Ordre manuel',
    'nom'   => 'Ordre Alpha',
    'date'  => 'Date publication',
    'hits'  => 'Nombre de vues',
    'tona'  => 'Tonalité',
    'annee' => 'Année chanson',
    'bpm'   => 'Tempo (BPM)',
];

$lignes = getMorceauxPlaylist($idPlaylist, $tri);
if ($lignes && $lignes->num_rows > 0) {
    while ($ligne = $lignes->fetch_assoc()) {
        $chansonObj = Chanson::load((int)$ligne['id']);
        if ($chansonObj && $chansonObj->getId() > 0) {
            $cardsHtml[] = adapterLiensCartePourPlaylist($chansonObj->afficheCarteChanson());
        }
    }
}

echo envoieHead("Voir Playlist", '');
echo $MENU_HTML;
include __DIR__ . '/views/playlist_voir_view.phtml';
echo envoieFooter();
