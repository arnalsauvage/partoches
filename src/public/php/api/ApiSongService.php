<?php
/**
 * SERVICE : ApiSongService
 * CRUD chansons, recherche avancée et publication composite atomique (/songs/publish)
 * pour l'API REST v1 (100 % requêtes préparées, ADR-08, ADR-12, RG-54, RG-56).
 */

require_once __DIR__ . '/PublishSongService.php';
require_once __DIR__ . '/ApiDocumentService.php';
require_once __DIR__ . '/ApiCatalogService.php';
require_once dirname(__DIR__) . '/chanson/Chanson.php';
require_once dirname(__DIR__) . '/lib/FichierIni.php';

class ApiSongService
{
    private const SORT_MAP = [
        'id'    => 'c.id',
        'nom'   => 'c.nom',
        'title' => 'c.nom',
        'date'  => 'c.datePub',
        'hits'  => 'c.hits',
        'annee' => 'c.annee',
        'year'  => 'c.annee',
        'tempo' => 'c.tempo',
    ];

    private mysqli $db;
    private string $baseUrl;
    private string $dataChansonsDir;

    public function __construct(mysqli $db, ?string $baseUrl = null, ?string $dataChansonsDir = null)
    {
        $this->db = $db;
        $resolvedUrl = $baseUrl;
        if ($resolvedUrl === null || trim($resolvedUrl) === '') {
            if (!empty($_SESSION['urlSite'])) {
                $resolvedUrl = (string)$_SESSION['urlSite'];
            } else {
                $iniPath = class_exists('FichierIni') ? FichierIni::getParamsIniPath() : null;
                if ($iniPath && file_exists($iniPath)) {
                    $ini = new FichierIni();
                    $ini->m_load_fichier($iniPath);
                    $resolvedUrl = (string)($ini->m_valeur('urlSite', 'general') ?? '');
                }
            }
        }
        $this->baseUrl = rtrim(trim((string)($resolvedUrl ?: 'http://127.0.0.1')), '/');

        $defaultChansonsDir = (defined('PUBLIC_DATA_DIR') ? PUBLIC_DATA_DIR : dirname(__DIR__, 2) . '/data') . '/chansons';
        $this->dataChansonsDir = ($dataChansonsDir !== null && trim($dataChansonsDir) !== '')
            ? rtrim($dataChansonsDir, '/\\')
            : $defaultChansonsDir;
    }

    /**
     * Recherche paginée des chansons en requêtes préparées.
     */
    public function listSongs(array $filters, bool $canSeeDrafts): array
    {
        $joins = [];
        $where = [];
        $types = '';
        $params = [];

        // Visibilité brouillons (RG-01 + RG-56)
        $publishedFilter = strtolower(trim((string)($filters['published'] ?? '')));
        if (!$canSeeDrafts) {
            $where[] = 'c.publication = 1';
        } elseif ($publishedFilter === '1' || $publishedFilter === 'true') {
            $where[] = 'c.publication = 1';
        } elseif ($publishedFilter === '0' || $publishedFilter === 'false') {
            $where[] = 'c.publication = 0';
        }

        // Recherche libre titre / interprète
        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(c.nom LIKE ? OR c.interprete LIKE ?)';
            $types .= 'ss';
            $params[] = $like;
            $params[] = $like;
        }

        // Filtre artiste
        $artist = trim((string)($filters['artist'] ?? ''));
        if ($artist !== '') {
            $where[] = 'c.interprete LIKE ?';
            $types .= 's';
            $params[] = '%' . $artist . '%';
        }

        // Filtre tonalité avec équivalences enharmoniques
        $key = trim((string)($filters['key'] ?? ''));
        if ($key !== '') {
            $equivalents = class_exists('Chanson') ? Chanson::getTonaliteEquivalents($key) : [$key];
            $placeholders = implode(', ', array_fill(0, count($equivalents), '?'));
            $where[] = "c.tonalite IN ({$placeholders})";
            foreach ($equivalents as $eq) {
                $types .= 's';
                $params[] = (string)$eq;
            }
        }

        // Filtre tag (id numérique ou slug)
        $tagFilter = trim((string)($filters['tag'] ?? ''));
        if ($tagFilter !== '') {
            $joins[] = 'JOIN lienchansontag lct ON lct.id_chanson = c.id';
            if (ctype_digit($tagFilter)) {
                $where[] = 'lct.id_tag = ?';
                $types .= 'i';
                $params[] = (int)$tagFilter;
            } else {
                $joins[] = 'JOIN tag t ON t.id = lct.id_tag';
                $where[] = 't.slug = ?';
                $types .= 's';
                $params[] = TagService::slugify($tagFilter);
            }
        }

        $joinSql = !empty($joins) ? ' ' . implode(' ', $joins) : '';
        $whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

        // Comptage total
        $countSql = "SELECT COUNT(DISTINCT c.id) AS total FROM chanson c{$joinSql}{$whereSql}";
        $total = 0;
        $stmtCount = $this->db->prepare($countSql);
        if ($stmtCount) {
            if ($types !== '') {
                $stmtCount->bind_param($types, ...$params);
            }
            $stmtCount->execute();
            $resCount = $stmtCount->get_result();
            if ($resCount && ($rowCount = $resCount->fetch_assoc())) {
                $total = (int)$rowCount['total'];
            }
            $stmtCount->close();
        }

        // Tri whitelisté
        $sortKey = strtolower(trim((string)($filters['sort'] ?? 'nom')));
        $sortCol = self::SORT_MAP[$sortKey] ?? 'c.nom';
        $orderRaw = strtolower(trim((string)($filters['order'] ?? 'asc')));
        $orderDir = ($orderRaw === 'desc') ? 'DESC' : 'ASC';

        // Pagination bornée
        $limit = isset($filters['limit']) ? (int)$filters['limit'] : 50;
        $limit = max(1, min(200, $limit));
        $offset = isset($filters['offset']) ? max(0, (int)$filters['offset']) : 0;

        $dataSql = "SELECT DISTINCT c.id, c.nom, c.interprete, c.annee, c.tempo, c.mesure, c.pulsation,
                                    c.datePub, c.idUser, c.hits, c.tonalite, c.tonalite_originale, c.cover, c.publication
                    FROM chanson c{$joinSql}{$whereSql}
                    ORDER BY {$sortCol} {$orderDir}, c.id DESC
                    LIMIT ? OFFSET ?";
        $dataTypes = $types . 'ii';
        $dataParams = array_merge($params, [$limit, $offset]);

        $items = [];
        $stmtData = $this->db->prepare($dataSql);
        if ($stmtData) {
            $stmtData->bind_param($dataTypes, ...$dataParams);
            $stmtData->execute();
            $resData = $stmtData->get_result();
            if ($resData) {
                while ($row = $resData->fetch_assoc()) {
                    $items[] = $this->formatSongRow($row);
                }
            }
            $stmtData->close();
        }

        return [
            'items'  => $items,
            'total'  => $total,
            'limit'  => $limit,
            'offset' => $offset,
        ];
    }

    /**
     * Charge le détail complet d'une chanson (documents, tags, liens, strums, playlists).
     */
    public function getSongDetail(
        int $songId,
        bool $canSeeDrafts,
        ApiDocumentService $docService,
        ApiCatalogService $catalogService
    ): ?array {
        $row = $this->fetchSongRow($songId);
        if ($row === null) {
            return null;
        }
        if (!$canSeeDrafts && (int)$row['publication'] !== 1) {
            return null;
        }

        $song = $this->formatSongRow($row);
        $song['documents'] = $docService->listSongDocuments($songId);
        $song['tags'] = $catalogService->getSongTags($songId);
        $song['links'] = $catalogService->listSongLinks($songId);
        $song['strums'] = $catalogService->getSongStrums($songId);
        $song['playlists'] = $catalogService->getSongPlaylists($songId);

        return $song;
    }

    /**
     * Crée une chanson (brouillon par défaut : publication = 0 sauf demande explicite).
     */
    public function createSong(array $payload, int $userId): array
    {
        $title = trim((string)($payload['title'] ?? ($payload['nom'] ?? '')));
        if ($title === '') {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Champ obligatoire manquant : title.']];
        }

        $artist = trim((string)($payload['artist'] ?? ($payload['interprete'] ?? 'Inconnu')));
        if ($artist === '') {
            $artist = 'Inconnu';
        }
        $year = isset($payload['year']) ? (int)$payload['year'] : (isset($payload['annee']) ? (int)$payload['annee'] : (int)date('Y'));
        if ($year < 1000 || $year > 2100) {
            $year = (int)date('Y');
        }
        $tempo = isset($payload['tempo']) ? (int)$payload['tempo'] : 120;
        if ($tempo <= 0 || $tempo > 400) {
            $tempo = 120;
        }
        $mesure = trim((string)($payload['time_signature'] ?? ($payload['mesure'] ?? '4/4')));
        if ($mesure === '') {
            $mesure = '4/4';
        }
        $pulsation = trim((string)($payload['pulsation'] ?? 'binaire'));
        if ($pulsation === '') {
            $pulsation = 'binaire';
        }
        $key = trim((string)($payload['key'] ?? ($payload['tonalite'] ?? 'C')));
        if ($key === '') {
            $key = 'C';
        }
        $originalKeyRaw = $payload['original_key'] ?? ($payload['tonalite_originale'] ?? $key);
        $originalKey = Chanson::normalizeTonaliteOriginale(is_string($originalKeyRaw) ? $originalKeyRaw : $key) ?? $key;

        // Brouillon par défaut (RG-56)
        $publication = self::parsePublicationFlag($payload, 0);
        $datePub = date('Y-m-d');
        $effectiveUserId = $userId > 0 ? $userId : 1;
        $emptyCover = '';

        $stmt = $this->db->prepare(
            "INSERT INTO chanson (nom, interprete, annee, idUser, tempo, mesure, pulsation, datePub, hits, tonalite, tonalite_originale, cover, publication)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?)"
        );
        if (!$stmt) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Erreur préparation insertion chanson.']];
        }
        $stmt->bind_param(
            'ssiiissssssi',
            $title,
            $artist,
            $year,
            $effectiveUserId,
            $tempo,
            $mesure,
            $pulsation,
            $datePub,
            $key,
            $originalKey,
            $emptyCover,
            $publication
        );
        $ok = $stmt->execute();
        $songId = (int)$stmt->insert_id;
        $stmt->close();

        if (!$ok || $songId <= 0) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Échec création chanson.']];
        }

        $row = $this->fetchSongRow($songId);
        return [
            'status' => 201,
            'body'   => [
                'success' => true,
                'action'  => 'created',
                'song'    => $row ? $this->formatSongRow($row) : null,
            ],
        ];
    }

    /**
     * Mise à jour partielle (PATCH) d'une chanson en requêtes préparées.
     */
    public function updateSong(int $songId, array $payload): array
    {
        $existing = $this->fetchSongRow($songId);
        if ($existing === null) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
        }

        $sets = [];
        $types = '';
        $params = [];

        if (array_key_exists('title', $payload) || array_key_exists('nom', $payload)) {
            $title = trim((string)($payload['title'] ?? $payload['nom']));
            if ($title === '') {
                return ['status' => 400, 'body' => ['success' => false, 'error' => 'Le titre ne peut pas être vide.']];
            }
            $sets[] = 'nom = ?';
            $types .= 's';
            $params[] = $title;
        }
        if (array_key_exists('artist', $payload) || array_key_exists('interprete', $payload)) {
            $sets[] = 'interprete = ?';
            $types .= 's';
            $params[] = trim((string)($payload['artist'] ?? $payload['interprete']));
        }
        if (array_key_exists('year', $payload) || array_key_exists('annee', $payload)) {
            $year = (int)($payload['year'] ?? $payload['annee']);
            if ($year >= 1000 && $year <= 2100) {
                $sets[] = 'annee = ?';
                $types .= 'i';
                $params[] = $year;
            }
        }
        if (array_key_exists('tempo', $payload)) {
            $tempo = (int)$payload['tempo'];
            if ($tempo > 0 && $tempo <= 400) {
                $sets[] = 'tempo = ?';
                $types .= 'i';
                $params[] = $tempo;
            }
        }
        if (array_key_exists('time_signature', $payload) || array_key_exists('mesure', $payload)) {
            $sets[] = 'mesure = ?';
            $types .= 's';
            $params[] = trim((string)($payload['time_signature'] ?? $payload['mesure']));
        }
        if (array_key_exists('pulsation', $payload)) {
            $sets[] = 'pulsation = ?';
            $types .= 's';
            $params[] = trim((string)$payload['pulsation']);
        }
        if (array_key_exists('key', $payload) || array_key_exists('tonalite', $payload)) {
            $sets[] = 'tonalite = ?';
            $types .= 's';
            $params[] = trim((string)($payload['key'] ?? $payload['tonalite']));
        }
        if (array_key_exists('original_key', $payload) || array_key_exists('tonalite_originale', $payload)) {
            $rawOrig = $payload['original_key'] ?? $payload['tonalite_originale'];
            $normOrig = Chanson::normalizeTonaliteOriginale(is_string($rawOrig) ? $rawOrig : null) ?? '';
            $sets[] = 'tonalite_originale = ?';
            $types .= 's';
            $params[] = $normOrig;
        }
        if (array_key_exists('published', $payload) || array_key_exists('publication', $payload)) {
            $pub = self::parsePublicationFlag($payload, (int)$existing['publication']);
            $sets[] = 'publication = ?';
            $types .= 'i';
            $params[] = $pub;
        }

        if (empty($sets)) {
            return [
                'status' => 200,
                'body'   => [
                    'success' => true,
                    'action'  => 'unchanged',
                    'song'    => $this->formatSongRow($existing),
                ],
            ];
        }

        $sql = 'UPDATE chanson SET ' . implode(', ', $sets) . ' WHERE id = ?';
        $types .= 'i';
        $params[] = $songId;

        $stmt = $this->db->prepare($sql);
        if (!$stmt) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Erreur préparation mise à jour chanson.']];
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $stmt->close();

        $updated = $this->fetchSongRow($songId);
        return [
            'status' => 200,
            'body'   => [
                'success' => true,
                'action'  => 'updated',
                'song'    => $updated ? $this->formatSongRow($updated) : null,
            ],
        ];
    }

    /**
     * Supprime définitivement une chanson et ses associations/fichiers.
     */
    public function deleteSong(int $songId): array
    {
        $existing = $this->fetchSongRow($songId);
        if ($existing === null) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
        }

        $tablesToClean = [
            "DELETE FROM lienchansontag WHERE id_chanson = ?",
            "DELETE FROM lienchansonplaylist WHERE id_chanson = ?",
            "DELETE FROM lienstrumchanson WHERE idChanson = ?",
            "DELETE FROM lienurl WHERE nomTable = 'chanson' AND idTable = ?",
            "DELETE FROM document WHERE nomTable = 'chanson' AND idTable = ?",
            "DELETE FROM chanson WHERE id = ?",
        ];

        foreach ($tablesToClean as $sql) {
            $stmt = $this->db->prepare($sql);
            if ($stmt) {
                $stmt->bind_param('i', $songId);
                $stmt->execute();
                $stmt->close();
            }
        }

        // Nettoyage des fichiers physiques sous data/chansons/{songId}/
        $songDir = $this->dataChansonsDir . '/' . $songId;
        $realBase = realpath($this->dataChansonsDir);
        $realSongDir = realpath($songDir);
        if ($realBase !== false && $realSongDir !== false && str_starts_with($realSongDir, $realBase . DIRECTORY_SEPARATOR)) {
            $this->removeDirectoryRecursive($realSongDir);
        }

        return [
            'status' => 200,
            'body'   => [
                'success' => true,
                'deleted' => true,
                'song_id' => $songId,
            ],
        ];
    }

    /**
     * Publication composite atomique (pensée pour `crd-to-pdf` et agents IA) :
     * upsert chanson + .crd + .pdf + pochette + tags + liens en 1 seul appel.
     */
    public function publishComposite(
        array $payload,
        int $userId,
        ApiDocumentService $docService,
        ApiCatalogService $catalogService
    ): array {
        $songId = isset($payload['song_id']) ? (int)$payload['song_id'] : 0;
        $title = trim((string)($payload['title'] ?? ($payload['nom'] ?? '')));
        $artist = trim((string)($payload['artist'] ?? ($payload['interprete'] ?? 'Inconnu')));
        if ($artist === '') {
            $artist = 'Inconnu';
        }

        $action = 'updated';
        if ($songId > 0) {
            $existing = $this->fetchSongRow($songId);
            if ($existing === null) {
                return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
            }
            $upd = $this->updateSong($songId, $payload);
            if ($upd['status'] >= 400) {
                return $upd;
            }
            if ($title === '') {
                $title = (string)$existing['nom'];
            }
        } else {
            if ($title === '') {
                return ['status' => 400, 'body' => ['success' => false, 'error' => 'Champ obligatoire manquant : title ou song_id.']];
            }
            $stmtFind = $this->db->prepare(
                "SELECT id FROM chanson WHERE nom = ? AND (interprete = ? OR interprete = '' OR ? = 'Inconnu') LIMIT 1"
            );
            $existingId = 0;
            if ($stmtFind) {
                $stmtFind->bind_param('sss', $title, $artist, $artist);
                $stmtFind->execute();
                $resFind = $stmtFind->get_result();
                if ($resFind && ($rowFind = $resFind->fetch_assoc())) {
                    $existingId = (int)$rowFind['id'];
                }
                $stmtFind->close();
            }

            if ($existingId > 0) {
                $songId = $existingId;
                $upd = $this->updateSong($songId, $payload);
                if ($upd['status'] >= 400) {
                    return $upd;
                }
                $action = 'updated';
            } else {
                $created = $this->createSong($payload, $userId);
                if ($created['status'] >= 400) {
                    return $created;
                }
                $songId = (int)($created['body']['song']['id'] ?? 0);
                $action = 'created';
            }
        }

        $uploadedDocs = [];

        // 1. Fichier ChordPro (.crd) texte
        if (isset($payload['crd_content']) && trim((string)$payload['crd_content']) !== '') {
            $crdFilename = trim((string)($payload['crd_filename'] ?? ''));
            if ($crdFilename === '') {
                $crdFilename = PublishSongService::sanitizeBaseName($title) . '.crd';
            }
            if (!str_ends_with(strtolower($crdFilename), '.crd')) {
                $crdFilename .= '.crd';
            }
            $resCrd = $docService->uploadDocument($songId, $crdFilename, trim((string)$payload['crd_content']), $userId, false);
            if ($resCrd['status'] >= 400) {
                return $resCrd;
            }
            $uploadedDocs[] = $resCrd['body']['document'];
        }

        // 2. Fichier PDF encodé en Base64
        if (isset($payload['pdf_base64']) && trim((string)$payload['pdf_base64']) !== '') {
            $pdfBytes = self::decodeBase64Payload((string)$payload['pdf_base64']);
            if ($pdfBytes === null) {
                return ['status' => 400, 'body' => ['success' => false, 'error' => 'pdf_base64 invalide.']];
            }
            $pdfFilename = trim((string)($payload['pdf_filename'] ?? ''));
            if ($pdfFilename === '') {
                $pdfFilename = PublishSongService::sanitizeBaseName($title) . '.pdf';
            }
            if (!str_ends_with(strtolower($pdfFilename), '.pdf')) {
                $pdfFilename .= '.pdf';
            }
            $resPdf = $docService->uploadDocument($songId, $pdfFilename, $pdfBytes, $userId, false);
            if ($resPdf['status'] >= 400) {
                return $resPdf;
            }
            $uploadedDocs[] = $resPdf['body']['document'];
        }

        // 3. Pochette encodée en Base64
        if (isset($payload['cover_base64']) && trim((string)$payload['cover_base64']) !== '') {
            $coverBytes = self::decodeBase64Payload((string)$payload['cover_base64']);
            if ($coverBytes === null) {
                return ['status' => 400, 'body' => ['success' => false, 'error' => 'cover_base64 invalide.']];
            }
            $coverFilename = trim((string)($payload['cover_filename'] ?? 'cover.png'));
            $resCover = $docService->uploadDocument($songId, $coverFilename, $coverBytes, $userId, true);
            if ($resCover['status'] >= 400) {
                return $resCover;
            }
            $uploadedDocs[] = $resCover['body']['document'];
        }

        // 4. Tags optionnels (tableau de strings ou d'objets {name, category, color})
        if (isset($payload['tags']) && is_array($payload['tags'])) {
            foreach ($payload['tags'] as $tagInput) {
                $tagPayload = is_array($tagInput)
                    ? array_merge(['create_if_missing' => true], $tagInput)
                    : ['name' => (string)$tagInput, 'create_if_missing' => true];
                $catalogService->attachTagToSong($songId, $tagPayload);
            }
        }

        // 5. Liens externes optionnels
        if (isset($payload['links']) && is_array($payload['links'])) {
            foreach ($payload['links'] as $linkInput) {
                if (is_array($linkInput) && !empty($linkInput['url'])) {
                    $catalogService->upsertSongLink($songId, $linkInput, $userId);
                }
            }
        }

        $detail = $this->getSongDetail($songId, true, $docService, $catalogService);
        return [
            'status' => ($action === 'created') ? 201 : 200,
            'body'   => [
                'success'            => true,
                'action'             => $action,
                'song_id'            => $songId,
                'is_draft'           => ((int)($detail['publication'] ?? 0) === 0),
                'uploaded_documents' => $uploadedDocs,
                'song'               => $detail,
            ],
        ];
    }

    public static function decodeBase64Payload(string $raw): ?string
    {
        $clean = trim($raw);
        if (str_starts_with($clean, 'data:') && str_contains($clean, ',')) {
            $clean = substr($clean, strpos($clean, ',') + 1);
        }
        $decoded = base64_decode($clean, true);
        return ($decoded === false || $decoded === '') ? null : $decoded;
    }

    private static function parsePublicationFlag(array $payload, int $default): int
    {
        if (array_key_exists('published', $payload)) {
            $val = $payload['published'];
            return ($val === true || $val === 1 || $val === '1' || $val === 'true') ? 1 : 0;
        }
        if (array_key_exists('publication', $payload)) {
            $val = $payload['publication'];
            return ($val === true || $val === 1 || $val === '1' || $val === 'true') ? 1 : 0;
        }
        return $default;
    }

    private function fetchSongRow(int $songId): ?array
    {
        if ($songId <= 0) {
            return null;
        }
        $stmt = $this->db->prepare(
            "SELECT id, nom, interprete, annee, tempo, mesure, pulsation, datePub, idUser, hits,
                    tonalite, tonalite_originale, cover, publication
             FROM chanson
             WHERE id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $songId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? ($res->fetch_assoc() ?: null) : null;
        $stmt->close();
        return $row;
    }

    private function formatSongRow(array $row): array
    {
        $id = (int)$row['id'];
        $cover = !empty($row['cover']) ? (string)$row['cover'] : null;
        $publication = (int)($row['publication'] ?? 0);
        return [
            'id'                 => $id,
            'title'              => (string)($row['nom'] ?? ''),
            'artist'             => (string)($row['interprete'] ?? ''),
            'year'               => (int)($row['annee'] ?? 0),
            'tempo'              => (int)($row['tempo'] ?? 0),
            'time_signature'     => (string)($row['mesure'] ?? ''),
            'pulsation'          => (string)($row['pulsation'] ?? ''),
            'key'                => (string)($row['tonalite'] ?? ''),
            'original_key'       => !empty($row['tonalite_originale']) ? (string)$row['tonalite_originale'] : null,
            'cover'              => $cover,
            'cover_url'          => $cover ? ($this->baseUrl . '/data/chansons/' . $id . '/' . $cover) : null,
            'publication'        => $publication,
            'is_draft'           => ($publication === 0),
            'date_pub'           => (string)($row['datePub'] ?? ''),
            'hits'               => (int)($row['hits'] ?? 0),
            'user_id'            => (int)($row['idUser'] ?? 1),
            'url'                => $this->baseUrl . '/php/chanson/chanson_voir.php?id=' . $id,
        ];
    }

    private function removeDirectoryRecursive(string $dir): void
    {
        $items = @scandir($dir);
        if (!is_array($items)) {
            return;
        }
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectoryRecursive($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
