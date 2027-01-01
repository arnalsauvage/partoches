<?php
/**
 * SERVICE : TagService
 * Logique métier des tags catégorisés pastel, contrôles de droits et endpoints AJAX (US-096).
 */

class TagService
{
    public const CATEGORIES = ['Style', 'Thème', 'Sélection'];

    public const CATEGORY_DEFAULT_COLORS = [
        'Style'     => 'ciel',
        'Thème'     => 'rose',
        'Sélection' => 'citron',
    ];

    public const PASTEL_PALETTE = [
        'ciel'     => ['label' => 'Bleu ciel',   'hex' => '#CFE8FC'],
        'menthe'   => ['label' => 'Menthe',      'hex' => '#CCF0E1'],
        'pistache' => ['label' => 'Pistache',    'hex' => '#DCF2C6'],
        'citron'   => ['label' => 'Citron',      'hex' => '#FAF0B8'],
        'sable'    => ['label' => 'Sable',       'hex' => '#F3E5CE'],
        'peche'    => ['label' => 'Pêche',       'hex' => '#FCE0C6'],
        'corail'   => ['label' => 'Corail',      'hex' => '#FAD1CC'],
        'rose'     => ['label' => 'Rose poudré', 'hex' => '#F9D6E5'],
        'lilas'    => ['label' => 'Lilas',       'hex' => '#E9D8F5'],
        'lavande'  => ['label' => 'Lavande',     'hex' => '#D8DCF8'],
    ];

    public const SORT_LABELS = [
        'nom'   => 'Ordre Alpha',
        'date'  => 'Date publication',
        'hits'  => 'Nombre de vues',
        'tona'  => 'Tonalité',
        'annee' => 'Année chanson',
        'bpm'   => 'Tempo (BPM)',
    ];

    /**
     * Normalise un nom de tag en slug URL stable (indépendant de la locale OS).
     */
    public static function slugify(string $nom): string
    {
        $nom = trim($nom);
        if ($nom === '') {
            return '';
        }
        $lower = mb_strtolower($nom, 'UTF-8');
        $map = [
            'œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss',
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ñ' => 'n',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
            '’' => '-', "'" => '-',
        ];
        $ascii = strtr($lower, $map);
        $slug = preg_replace('/[^a-z0-9]+/', '-', $ascii) ?? '';
        return trim($slug, '-');
    }

    public static function normalizeCategory(?string $categorie): string
    {
        $cat = trim((string)$categorie);
        if (in_array($cat, self::CATEGORIES, true)) {
            return $cat;
        }
        return 'Thème';
    }

    public static function normalizeColor(?string $couleur, string $categorie = 'Thème'): string
    {
        $col = strtolower(trim((string)$couleur));
        if (array_key_exists($col, self::PASTEL_PALETTE)) {
            return $col;
        }
        $normCat = self::normalizeCategory($categorie);
        return self::CATEGORY_DEFAULT_COLORS[$normCat] ?? 'ciel';
    }

    public static function getColorClass(string $couleur): string
    {
        $safeColor = array_key_exists($couleur, self::PASTEL_PALETTE) ? $couleur : 'ciel';
        return 'tag-color-' . $safeColor;
    }

    /**
     * Éditeur (>= 2) : pose, retrait et création de tags.
     */
    public static function canEditTags(): bool
    {
        $privEditeur = (int)($GLOBALS['PRIVILEGE_EDITEUR'] ?? 2);
        return function_exists('aDroits')
            ? aDroits($privEditeur)
            : ((int)($_SESSION['privilege'] ?? 0) >= $privEditeur);
    }

    /**
     * Administrateur (>= 3) ou compte super-admin configuré (`loginParam`, aligné sur menu.php:98) :
     * renommage, changement catégorie/couleur et suppression.
     * Note : ne PAS utiliser estAdmin() car il teste >= PRIVILEGE_EDITEUR (2).
     */
    public static function canAdminTags(): bool
    {
        $privAdmin = (int)($GLOBALS['PRIVILEGE_ADMIN'] ?? 3);
        $hasAdminPrivilege = function_exists('aDroits')
            ? aDroits($privAdmin)
            : ((int)($_SESSION['privilege'] ?? 0) >= $privAdmin);
        if ($hasAdminPrivilege) {
            return true;
        }
        $user = trim((string)($_SESSION['user'] ?? ''));
        $loginParam = trim((string)($_SESSION['loginParam'] ?? ''));
        return ($user !== '' && $user !== 'invite' && $loginParam !== '' && $user === $loginParam);
    }

    public static function shouldFilterPublishedOnly(): bool
    {
        return !self::canEditTags();
    }

    public static function createTag(
        string $nom,
        ?string $categorie = null,
        ?string $couleur = null,
        bool $reuseIfExists = false
    ): array {
        $nomClean = trim(preg_replace('/\s+/', ' ', $nom) ?? '');
        if ($nomClean === '') {
            return ['ok' => false, 'status' => 400, 'error' => 'Le nom du tag est obligatoire.'];
        }
        if (mb_strlen($nomClean, 'UTF-8') > 80) {
            return ['ok' => false, 'status' => 400, 'error' => 'Le nom du tag ne doit pas dépasser 80 caractères.'];
        }

        $slug = self::slugify($nomClean);
        if ($slug === '') {
            return ['ok' => false, 'status' => 400, 'error' => 'Le nom du tag doit contenir au moins une lettre ou un chiffre.'];
        }

        $existing = TagRepository::findBySlug($slug);
        if ($existing !== null) {
            if ($reuseIfExists) {
                return [
                    'ok'      => true,
                    'status'  => 200,
                    'created' => false,
                    'tag'     => $existing,
                    'message' => "Tag existant « {$existing['nom']} » réutilisé.",
                ];
            }
            return [
                'ok'     => false,
                'status' => 409,
                'error'  => "Un tag équivalent existe déjà : « {$existing['nom']} ».",
                'tag'    => $existing,
            ];
        }

        $normCat = self::normalizeCategory($categorie);
        $normColor = self::normalizeColor($couleur, $normCat);

        $newId = TagRepository::create($nomClean, $slug, $normCat, $normColor);
        if ($newId <= 0) {
            return ['ok' => false, 'status' => 500, 'error' => 'Impossible de créer le tag.'];
        }

        $createdTag = TagRepository::findById($newId);
        return [
            'ok'      => true,
            'status'  => 201,
            'created' => true,
            'tag'     => $createdTag,
            'message' => "Tag « {$nomClean} » créé.",
        ];
    }

    public static function updateTag(int $id, string $nom, string $categorie, string $couleur): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'status' => 400, 'error' => 'Identifiant de tag invalide.'];
        }

        $current = TagRepository::findById($id);
        if ($current === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Tag introuvable.'];
        }

        $nomClean = trim(preg_replace('/\s+/', ' ', $nom) ?? '');
        if ($nomClean === '') {
            return ['ok' => false, 'status' => 400, 'error' => 'Le nom du tag est obligatoire.'];
        }
        if (mb_strlen($nomClean, 'UTF-8') > 80) {
            return ['ok' => false, 'status' => 400, 'error' => 'Le nom du tag ne doit pas dépasser 80 caractères.'];
        }

        $slug = self::slugify($nomClean);
        if ($slug === '') {
            return ['ok' => false, 'status' => 400, 'error' => 'Le nom du tag doit contenir au moins une lettre ou un chiffre.'];
        }

        $collision = TagRepository::findBySlug($slug);
        if ($collision !== null && (int)$collision['id'] !== $id) {
            return [
                'ok'     => false,
                'status' => 409,
                'error'  => "Impossible de renommer : un autre tag « {$collision['nom']} » utilise déjà ce nom.",
            ];
        }

        $normCat = self::normalizeCategory($categorie);
        $normColor = self::normalizeColor($couleur, $normCat);

        if (!TagRepository::update($id, $nomClean, $slug, $normCat, $normColor)) {
            return ['ok' => false, 'status' => 500, 'error' => 'Erreur lors de la mise à jour du tag.'];
        }

        $updated = TagRepository::findById($id);
        return [
            'ok'      => true,
            'status'  => 200,
            'tag'     => $updated,
            'message' => "Tag mis à jour : « {$nomClean} ».",
        ];
    }

    public static function deleteTag(int $id): array
    {
        if ($id <= 0) {
            return ['ok' => false, 'status' => 400, 'error' => 'Identifiant de tag invalide.'];
        }

        $current = TagRepository::findById($id);
        if ($current === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Tag introuvable.'];
        }

        if (!TagRepository::delete($id)) {
            return ['ok' => false, 'status' => 500, 'error' => 'Erreur lors de la suppression du tag.'];
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'id'      => $id,
            'message' => "Tag « {$current['nom']} » supprimé.",
        ];
    }

    public static function attachTag(int $idChanson, int $idTag): array
    {
        if ($idChanson <= 0 || $idTag <= 0) {
            return ['ok' => false, 'status' => 400, 'error' => 'Identifiants invalides.'];
        }

        $tag = TagRepository::findById($idTag);
        if ($tag === null) {
            return ['ok' => false, 'status' => 404, 'error' => 'Tag introuvable.'];
        }

        if (!TagRepository::attachToChanson($idChanson, $idTag)) {
            return ['ok' => false, 'status' => 500, 'error' => 'Erreur lors de l\'ajout du tag.'];
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'tag'     => $tag,
            'message' => "Tag « {$tag['nom']} » ajouté.",
        ];
    }

    public static function detachTag(int $idChanson, int $idTag): array
    {
        if ($idChanson <= 0 || $idTag <= 0) {
            return ['ok' => false, 'status' => 400, 'error' => 'Identifiants invalides.'];
        }

        $tag = TagRepository::findById($idTag);
        if (!TagRepository::detachFromChanson($idChanson, $idTag)) {
            return ['ok' => false, 'status' => 500, 'error' => 'Erreur lors du retrait du tag.'];
        }

        $label = $tag['nom'] ?? '';
        return [
            'ok'      => true,
            'status'  => 200,
            'id_tag'  => $idTag,
            'tag'     => $tag,
            'message' => $label !== '' ? "Tag « {$label} » retiré." : 'Tag retiré.',
        ];
    }

    /**
     * Regroupe une liste de tags selon l'ordre canonique des catégories.
     */
    public static function groupTagsByCategory(array $tags, bool $includeEmpty = false): array
    {
        $grouped = [];
        foreach (self::CATEGORIES as $cat) {
            $grouped[$cat] = [];
        }
        foreach ($tags as $tag) {
            $cat = self::normalizeCategory($tag['categorie'] ?? 'Thème');
            $grouped[$cat][] = $tag;
        }
        if (!$includeEmpty) {
            $grouped = array_filter($grouped, static fn(array $list): bool => !empty($list));
        }
        return $grouped;
    }

    /**
     * Construit les données de la vue playlist automatique pour un tag donné.
     */
    public static function buildTagViewData(string $slug, string $tri = 'nom'): ?array
    {
        $cleanSlug = self::slugify($slug);
        if ($cleanSlug === '') {
            return null;
        }

        $tag = TagRepository::findBySlug($cleanSlug);
        if ($tag === null) {
            return null;
        }

        $triValide = array_key_exists($tri, self::SORT_LABELS) ? $tri : 'nom';
        $onlyPublished = self::shouldFilterPublishedOnly();
        $chansons = TagRepository::getChansonsByTag($tag['id'], $triValide, $onlyPublished);
        $coverRows = TagRepository::getCoverChansonsByTag($tag['id'], 4, $onlyPublished);

        $covers = [];
        foreach ($coverRows as $row) {
            $songId = (int)$row['id'];
            $nomImage = '';
            if (class_exists('Document')) {
                $nomImage = Document::imageTableId('chanson', $songId);
            }
            if ($nomImage === '' && !empty($row['cover'])) {
                $nomImage = (string)$row['cover'];
            }
            if ($nomImage === '') {
                continue;
            }
            $url = self::resolveCoverThumbUrl($nomImage, $songId);
            if ($url !== '') {
                $covers[] = [
                    'url' => $url,
                    'alt' => (string)($row['nom'] ?? ''),
                ];
            }
        }

        return [
            'tag'       => $tag,
            'tri'       => $triValide,
            'chansons'  => $chansons,
            'count'     => count($chansons),
            'covers'    => $covers,
            'canAdmin'  => self::canAdminTags(),
            'canEdit'   => self::canEditTags(),
            'labelsTri' => self::SORT_LABELS,
        ];
    }

    private static function resolveCoverThumbUrl(string $nomImage, int $songId): string
    {
        if (str_starts_with($nomImage, 'http://') || str_starts_with($nomImage, 'https://')) {
            return $nomImage;
        }
        $fileName = basename($nomImage);
        if (class_exists('Image')) {
            $thumb = Image::getThumbnailUrl($songId . '/' . $fileName, 'sd');
            if (!str_contains($thumb, 'vinyle.png') && !str_contains($thumb, 'icone_musique.png')) {
                return $thumb;
            }
        }
        $directPath = (defined('PUBLIC_DATA_DIR') ? PUBLIC_DATA_DIR : dirname(__DIR__, 2) . '/data') . "/chansons/{$songId}/{$fileName}";
        if (file_exists($directPath)) {
            return "../../data/chansons/{$songId}/" . rawurlencode($fileName);
        }
        return '';
    }

    /**
     * Routeur testable pour l'endpoint AJAX tag_ajax.php.
     * Retourne ['status' => int, 'payload' => array].
     */
    public static function handleAjaxRequest(array $params, string $method = 'POST'): array
    {
        $method = strtoupper($method);
        $action = trim((string)($params['action'] ?? ''));

        if ($action === 'list') {
            $idChanson = (int)($params['id_chanson'] ?? 0);
            $onlyPublished = self::shouldFilterPublishedOnly();
            $all = TagRepository::findAllWithCounts($onlyPublished);
            $payload = [
                'ok'         => true,
                'tags'       => $all,
                'categories' => self::CATEGORIES,
                'palette'    => self::PASTEL_PALETTE,
            ];
            if ($idChanson > 0) {
                $payload['attached'] = TagRepository::findByChanson($idChanson);
                $payload['available'] = TagRepository::findAvailableForChanson($idChanson);
            }
            return ['status' => 200, 'payload' => $payload];
        }

        if ($method !== 'POST') {
            return [
                'status'  => 405,
                'payload' => ['ok' => false, 'error' => 'Méthode HTTP non autorisée.'],
            ];
        }

        if (in_array($action, ['attach', 'detach', 'create'], true)) {
            if (!self::canEditTags()) {
                return [
                    'status'  => 403,
                    'payload' => ['ok' => false, 'error' => 'Action réservée aux éditeurs et administrateurs.'],
                ];
            }

            if ($action === 'attach') {
                $res = self::attachTag((int)($params['id_chanson'] ?? 0), (int)($params['id_tag'] ?? 0));
                $status = (int)($res['status'] ?? 200);
                unset($res['status']);
                return ['status' => $status, 'payload' => $res];
            }

            if ($action === 'detach') {
                $res = self::detachTag((int)($params['id_chanson'] ?? 0), (int)($params['id_tag'] ?? 0));
                $status = (int)($res['status'] ?? 200);
                unset($res['status']);
                return ['status' => $status, 'payload' => $res];
            }

            // action === 'create'
            $idChanson = (int)($params['id_chanson'] ?? 0);
            $reuse = ($idChanson > 0) || !empty($params['reuse']);
            $res = self::createTag(
                (string)($params['nom'] ?? ''),
                isset($params['categorie']) ? (string)$params['categorie'] : null,
                isset($params['couleur']) ? (string)$params['couleur'] : null,
                $reuse
            );
            $status = (int)($res['status'] ?? 200);
            unset($res['status']);

            if (!empty($res['ok']) && $idChanson > 0 && !empty($res['tag']['id'])) {
                $attachRes = self::attachTag($idChanson, (int)$res['tag']['id']);
                if (empty($attachRes['ok'])) {
                    $attachStatus = (int)($attachRes['status'] ?? 500);
                    unset($attachRes['status']);
                    return ['status' => $attachStatus, 'payload' => $attachRes];
                }
                $res['attached'] = true;
            }

            return ['status' => $status, 'payload' => $res];
        }

        if (in_array($action, ['update', 'delete'], true)) {
            if (!self::canAdminTags()) {
                return [
                    'status'  => 403,
                    'payload' => ['ok' => false, 'error' => 'Action réservée aux administrateurs.'],
                ];
            }

            if ($action === 'update') {
                $res = self::updateTag(
                    (int)($params['id'] ?? $params['id_tag'] ?? 0),
                    (string)($params['nom'] ?? ''),
                    (string)($params['categorie'] ?? 'Thème'),
                    (string)($params['couleur'] ?? '')
                );
                $status = (int)($res['status'] ?? 200);
                unset($res['status']);
                return ['status' => $status, 'payload' => $res];
            }

            $res = self::deleteTag((int)($params['id'] ?? $params['id_tag'] ?? 0));
            $status = (int)($res['status'] ?? 200);
            unset($res['status']);
            return ['status' => $status, 'payload' => $res];
        }

        return [
            'status'  => 400,
            'payload' => ['ok' => false, 'error' => 'Action inconnue.'],
        ];
    }
}
