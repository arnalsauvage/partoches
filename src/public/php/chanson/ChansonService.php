<?php
/**
 * Service pour la logique métier de la page chanson_voir.
 */
class ChansonService
{
    /**
     * Rassemble toutes les données nécessaires à l'affichage d'une chanson.
     */
    public static function getChansonViewData(Chanson $chanson): array
    {
        $id = $chanson->getId();
        
        // 1. Utilisateur (Auteur)
        $userRow = Utilisateur::chercheUtilisateur($chanson->getIdUser());
        $utilisateur = $userRow['pseudo'] ?? $userRow['nom'] ?? $userRow[1] ?? 'Inconnu';

        // 2. Documents et filtrage (Pochettes vs Médias)
        $resultDocs = Document::chercheDocumentsTableId("chanson", $id);
        $documents = [];
        $medias = [];
        $nbImages = 0;
        $hasAudio = false;
        $canAccessAudio = MediaService::estAudioAccessible();

        if (!empty($resultDocs)) {
            while ($ligne = $resultDocs->fetch_assoc()) {
                $ext = strtolower(pathinfo($ligne['nom'] ?? $ligne[1], PATHINFO_EXTENSION));
                
                if (in_array($ext, ['mp3', 'm4a', 'aac', 'mp4'])) {
                    if (in_array($ext, ['mp3', 'm4a', 'aac'])) {
                        $hasAudio = true;
                    }
                    $medias[] = $ligne;
                } else {
                    $documents[] = $ligne;
                    if (in_array($ext, ['jpg', 'png', 'webp'])) $nbImages++;
                }
            }
        }

        // 3. Strums (Rythmiques)
        $strums = [];
        if (class_exists('LienStrumChanson')) {
            $resStrum = LienStrumChanson::chercheLiensStrumChanson("idChanson", $id);
            if ($resStrum) {
                while ($l = $resStrum->fetch_assoc()) {
                    $s = new Strum();
                    $s->chercheStrumParChaine($l['strum'] ?? $l[3] ?? $l[1] ?? '');
                    $strums[] = $s;
                }
            }
        }

        // 4. Liens URL
        $liens = ChansonRepository::getLinks($id);

        // 5. Songbooks
        $songbooks = ChansonRepository::getSongbooks($id);

        // 6. Playlists associées
        $playlists = ChansonRepository::getPlaylists($id);

        // 7. Tags associés & disponibles (US-096)
        $tags = [];
        $availableTags = [];
        $canEditTags = false;
        $canAdminTags = false;
        $tagCategories = [];
        $tagPalette = [];
        $tagDefaultColors = [];
        if (class_exists('TagRepository') && class_exists('TagService')) {
            $tags = TagRepository::findByChanson($id);
            $canEditTags = TagService::canEditTags();
            $canAdminTags = TagService::canAdminTags();
            if ($canEditTags) {
                $availableTags = TagRepository::findAvailableForChanson($id);
            }
            $tagCategories = TagService::CATEGORIES;
            $tagPalette = TagService::PASTEL_PALETTE;
            $tagDefaultColors = TagService::CATEGORY_DEFAULT_COLORS;
        }

        return [
            'chanson' => $chanson,
            'id' => $id,
            'auteur' => $utilisateur,
            'documents' => $documents,
            'medias' => $medias,
            'hasAudio' => $hasAudio,
            'canAccessAudio' => $canAccessAudio,
            'nbImages' => $nbImages,
            'strums' => $strums,
            'liens' => $liens,
            'songbooks' => $songbooks,
            'playlists' => $playlists,
            'tags' => $tags,
            'availableTags' => $availableTags,
            'canEditTags' => $canEditTags,
            'canAdminTags' => $canAdminTags,
            'tagCategories' => $tagCategories,
            'tagPalette' => $tagPalette,
            'tagDefaultColors' => $tagDefaultColors,
            'tempoInfo' => self::getTempoInfo($chanson->getTempo())
        ];
    }

    /**
     * Résout l'URL relative de la vignette d'une playlist (mosaïque, upload ou fallback).
     */
    public static function getPlaylistThumbnailUrl(array $pl): string
    {
        $imagePochette = $pl['image'] ?? '';
        $idPlaylist = (int)($pl['id'] ?? 0);

        if (empty($imagePochette)) {
            require_once dirname(__DIR__) . "/playlist/playlist.php";
            $legacyImage = imagePlaylist($idPlaylist);
            if (!empty($legacyImage)) {
                $imagePochette = "data/playlists/" . $idPlaylist . "/" . $legacyImage;
            }
        }

        if (!empty($imagePochette)) {
            if (str_starts_with($imagePochette, 'http')) {
                return $imagePochette;
            }
            $cleanPath = ltrim($imagePochette, '/');
            if (!str_starts_with($cleanPath, 'data/')) {
                $cleanPath = 'data/playlists/' . $cleanPath;
            }
            return '../../' . $cleanPath;
        }

        return "";
    }

    public static function getTempoInfo(int $bpm): array 
    {
        return match(true) {
            $bpm < 60  => ['name' => 'Largo',    'label' => 'Largo'],
            $bpm < 76  => ['name' => 'Adagio',   'label' => 'Adagio'],
            $bpm < 108 => ['name' => 'Andante',  'label' => 'Andante'],
            $bpm < 120 => ['name' => 'Moderato', 'label' => 'Moderato'],
            $bpm < 156 => ['name' => 'Allegro',  'label' => 'Allegro'],
            $bpm < 176 => ['name' => 'Vivace',   'label' => 'Vivace'],
            default    => ['name' => 'Presto',   'label' => 'Presto'],
        };
    }
}
