<?php
/**
 * SERVICE : ApiCatalogService
 * Gestion REST v1 des Tags, Playlists, Liens externes et Songbooks (lecture).
 * 100 % requêtes préparées, projections nommées (ADR-08, ADR-12, RG-54).
 */

require_once dirname(__DIR__) . '/tag/TagRepository.php';
require_once dirname(__DIR__) . '/tag/TagService.php';

class ApiCatalogService
{
    public const VALID_LINK_TYPES = ['Vidéo', 'Audio', 'Tuto', 'Article', 'Outil'];

    private mysqli $db;
    private string $baseUrl;

    public function __construct(mysqli $db, ?string $baseUrl = null)
    {
        $this->db = $db;
        $this->baseUrl = rtrim(trim((string)($baseUrl ?: ($_SESSION['urlSite'] ?? 'http://127.0.0.1'))), '/');
    }

    // -------------------------------------------------------------------------
    // TAGS
    // -------------------------------------------------------------------------

    public function listTags(bool $onlyPublished = true): array
    {
        $_SESSION['mysql'] = $this->db;
        TagRepository::ensureSchema($this->db);
        return TagRepository::findAllWithCounts($onlyPublished);
    }

    public function getSongTags(int $songId): array
    {
        $_SESSION['mysql'] = $this->db;
        TagRepository::ensureSchema($this->db);
        return TagRepository::findByChanson($songId);
    }

    public function createTag(array $payload): array
    {
        $_SESSION['mysql'] = $this->db;
        TagRepository::ensureSchema($this->db);

        $name = (string)($payload['name'] ?? ($payload['nom'] ?? ''));
        $categorie = isset($payload['category']) ? (string)$payload['category'] : (isset($payload['categorie']) ? (string)$payload['categorie'] : null);
        $couleur = isset($payload['color']) ? (string)$payload['color'] : (isset($payload['couleur']) ? (string)$payload['couleur'] : null);
        $reuse = !empty($payload['reuse_if_exists']);

        $res = TagService::createTag($name, $categorie, $couleur, $reuse);
        if (!$res['ok']) {
            return ['status' => (int)($res['status'] ?? 400), 'body' => ['success' => false, 'error' => $res['error'] ?? 'Erreur création tag.']];
        }
        return [
            'status' => (int)($res['status'] ?? 201),
            'body'   => [
                'success' => true,
                'created' => (bool)($res['created'] ?? true),
                'tag'     => $res['tag'],
            ],
        ];
    }

    public function attachTagToSong(int $songId, array $payload): array
    {
        if (!$this->songExists($songId)) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
        }

        $_SESSION['mysql'] = $this->db;
        TagRepository::ensureSchema($this->db);

        $tag = null;
        if (!empty($payload['tag_id'])) {
            $tag = TagRepository::findById((int)$payload['tag_id']);
        } elseif (!empty($payload['slug'])) {
            $tag = TagRepository::findBySlug(TagService::slugify((string)$payload['slug']));
        } elseif (!empty($payload['name']) || !empty($payload['nom'])) {
            $rawName = (string)($payload['name'] ?? $payload['nom']);
            $slug = TagService::slugify($rawName);
            $tag = TagRepository::findBySlug($slug);
            if ($tag === null && !empty($payload['create_if_missing'])) {
                $cat = isset($payload['category']) ? (string)$payload['category'] : (isset($payload['categorie']) ? (string)$payload['categorie'] : null);
                $col = isset($payload['color']) ? (string)$payload['color'] : (isset($payload['couleur']) ? (string)$payload['couleur'] : null);
                $created = TagService::createTag($rawName, $cat, $col, true);
                if (!$created['ok']) {
                    return ['status' => (int)($created['status'] ?? 400), 'body' => ['success' => false, 'error' => $created['error'] ?? 'Impossible de créer le tag.']];
                }
                $tag = $created['tag'] ?? null;
            }
        } else {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Paramètre tag_id, slug ou name obligatoire.']];
        }

        if ($tag === null) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => 'Tag introuvable.']];
        }

        TagRepository::attachToChanson($songId, (int)$tag['id']);
        return [
            'status' => 200,
            'body'   => [
                'success' => true,
                'song_id' => $songId,
                'tag'     => $tag,
                'tags'    => TagRepository::findByChanson($songId),
            ],
        ];
    }

    public function detachTagFromSong(int $songId, int $tagId): array
    {
        if (!$this->songExists($songId)) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
        }
        $_SESSION['mysql'] = $this->db;
        TagRepository::ensureSchema($this->db);
        TagRepository::detachFromChanson($songId, $tagId);
        return [
            'status' => 200,
            'body'   => [
                'success' => true,
                'song_id' => $songId,
                'tag_id'  => $tagId,
                'tags'    => TagRepository::findByChanson($songId),
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // PLAYLISTS
    // -------------------------------------------------------------------------

    public function listPlaylists(): array
    {
        $sql = "SELECT p.id, p.nom, p.description, p.date_creation, p.id_utilisateur, p.type, p.criteres, p.image, p.hits,
                       COUNT(lcp.id) AS song_count
                FROM playlist p
                LEFT JOIN lienchansonplaylist lcp ON lcp.id_playlist = p.id
                GROUP BY p.id, p.nom, p.description, p.date_creation, p.id_utilisateur, p.type, p.criteres, p.image, p.hits
                ORDER BY p.nom ASC";
        $res = $this->db->query($sql);
        if (!$res) {
            return [];
        }
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $this->formatPlaylistRow($row);
        }
        return $rows;
    }

    public function getPlaylistDetail(int $playlistId, bool $canSeeDrafts = true): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id, nom, description, date_creation, id_utilisateur, type, criteres, image, hits
             FROM playlist
             WHERE id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $playlistId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? ($res->fetch_assoc() ?: null) : null;
        $stmt->close();
        if (!$row) {
            return null;
        }

        $playlist = $this->formatPlaylistRow($row);
        $pubCond = $canSeeDrafts ? '' : ' AND c.publication = 1';
        $stmtSongs = $this->db->prepare(
            "SELECT c.id, c.nom, c.interprete, c.tonalite, c.tempo, c.annee, c.publication, lcp.ordre
             FROM lienchansonplaylist lcp
             JOIN chanson c ON c.id = lcp.id_chanson
             WHERE lcp.id_playlist = ?{$pubCond}
             ORDER BY lcp.ordre ASC, c.nom ASC"
        );
        $songs = [];
        if ($stmtSongs) {
            $stmtSongs->bind_param('i', $playlistId);
            $stmtSongs->execute();
            $resSongs = $stmtSongs->get_result();
            if ($resSongs) {
                while ($s = $resSongs->fetch_assoc()) {
                    $songs[] = [
                        'id'          => (int)$s['id'],
                        'title'       => (string)$s['nom'],
                        'artist'      => (string)$s['interprete'],
                        'key'         => (string)$s['tonalite'],
                        'tempo'       => (int)$s['tempo'],
                        'year'        => (int)$s['annee'],
                        'publication' => (int)$s['publication'],
                        'order'       => (int)$s['ordre'],
                    ];
                }
            }
            $stmtSongs->close();
        }
        $playlist['song_count'] = count($songs);
        $playlist['songs'] = $songs;
        return $playlist;
    }

    public function getSongPlaylists(int $songId): array
    {
        $stmt = $this->db->prepare(
            "SELECT p.id, p.nom, p.type, p.image
             FROM lienchansonplaylist lcp
             JOIN playlist p ON p.id = lcp.id_playlist
             WHERE lcp.id_chanson = ?
             ORDER BY p.nom ASC"
        );
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $songId);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = [
                    'id'    => (int)$row['id'],
                    'name'  => (string)$row['nom'],
                    'type'  => (string)$row['type'],
                    'image' => $row['image'] ?: null,
                    'url'   => $this->baseUrl . '/php/playlist/playlist_voir.php?id=' . (int)$row['id'],
                ];
            }
        }
        $stmt->close();
        return $rows;
    }

    public function createPlaylist(array $payload, int $userId): array
    {
        $name = trim((string)($payload['name'] ?? ($payload['nom'] ?? '')));
        if ($name === '') {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Le nom de la playlist est obligatoire.']];
        }
        $description = trim((string)($payload['description'] ?? ''));
        $rawType = strtolower(trim((string)($payload['type'] ?? 'manuelle')));
        $type = in_array($rawType, ['manuelle', 'dynamique'], true) ? $rawType : 'manuelle';
        $criteres = '';
        if (isset($payload['criteria']) && is_array($payload['criteria'])) {
            $criteres = (string)json_encode($payload['criteria'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (isset($payload['criteres'])) {
            $criteres = is_array($payload['criteres'])
                ? (string)json_encode($payload['criteres'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : trim((string)$payload['criteres']);
        }
        $effectiveUserId = $userId > 0 ? $userId : 1;
        $dateNow = date('Y-m-d H:i:s');
        $emptyImg = '';

        $stmt = $this->db->prepare(
            "INSERT INTO playlist (nom, description, date_creation, id_utilisateur, type, criteres, image, hits)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0)"
        );
        if (!$stmt) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Erreur création playlist.']];
        }
        $stmt->bind_param('sssisss', $name, $description, $dateNow, $effectiveUserId, $type, $criteres, $emptyImg);
        $ok = $stmt->execute();
        $playlistId = (int)$stmt->insert_id;
        $stmt->close();

        if (!$ok || $playlistId <= 0) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Échec insertion playlist.']];
        }

        return [
            'status' => 201,
            'body'   => [
                'success'  => true,
                'playlist' => $this->getPlaylistDetail($playlistId, true),
            ],
        ];
    }

    public function addSongToPlaylist(int $playlistId, int $songId, ?int $ordre = null): array
    {
        if (!$this->playlistExists($playlistId)) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Playlist #{$playlistId} introuvable."]];
        }
        if (!$this->songExists($songId)) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
        }

        $stmtCheck = $this->db->prepare(
            "SELECT id, ordre FROM lienchansonplaylist WHERE id_playlist = ? AND id_chanson = ? LIMIT 1"
        );
        $stmtCheck->bind_param('ii', $playlistId, $songId);
        $stmtCheck->execute();
        $resCheck = $stmtCheck->get_result();
        $existing = $resCheck ? ($resCheck->fetch_assoc() ?: null) : null;
        $stmtCheck->close();

        if ($existing) {
            if ($ordre !== null) {
                $linkId = (int)$existing['id'];
                $stmtUpd = $this->db->prepare("UPDATE lienchansonplaylist SET ordre = ? WHERE id = ?");
                $stmtUpd->bind_param('ii', $ordre, $linkId);
                $stmtUpd->execute();
                $stmtUpd->close();
            }
            return [
                'status' => 200,
                'body'   => [
                    'success'     => true,
                    'action'      => 'already_present',
                    'playlist_id' => $playlistId,
                    'song_id'     => $songId,
                ],
            ];
        }

        if ($ordre === null) {
            $stmtMax = $this->db->prepare("SELECT COALESCE(MAX(ordre), 0) AS max_ordre FROM lienchansonplaylist WHERE id_playlist = ?");
            $stmtMax->bind_param('i', $playlistId);
            $stmtMax->execute();
            $resMax = $stmtMax->get_result();
            $maxRow = $resMax ? $resMax->fetch_assoc() : null;
            $stmtMax->close();
            $ordre = ((int)($maxRow['max_ordre'] ?? 0)) + 1;
        }

        $stmtIns = $this->db->prepare(
            "INSERT INTO lienchansonplaylist (id_chanson, id_playlist, ordre) VALUES (?, ?, ?)"
        );
        $stmtIns->bind_param('iii', $songId, $playlistId, $ordre);
        $stmtIns->execute();
        $stmtIns->close();

        return [
            'status' => 201,
            'body'   => [
                'success'     => true,
                'action'      => 'added',
                'playlist_id' => $playlistId,
                'song_id'     => $songId,
                'order'       => $ordre,
            ],
        ];
    }

    public function removeSongFromPlaylist(int $playlistId, int $songId): array
    {
        if (!$this->playlistExists($playlistId)) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Playlist #{$playlistId} introuvable."]];
        }
        $stmt = $this->db->prepare("DELETE FROM lienchansonplaylist WHERE id_playlist = ? AND id_chanson = ?");
        $stmt->bind_param('ii', $playlistId, $songId);
        $stmt->execute();
        $stmt->close();

        return [
            'status' => 200,
            'body'   => [
                'success'     => true,
                'playlist_id' => $playlistId,
                'song_id'     => $songId,
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // LIENS EXTERNES
    // -------------------------------------------------------------------------

    public function listSongLinks(int $songId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, nomTable, idTable, url, type, description, date, idUser, hits
             FROM lienurl
             WHERE nomTable = 'chanson' AND idTable = ?
             ORDER BY id ASC"
        );
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $songId);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $this->formatLinkRow($row);
            }
        }
        $stmt->close();
        return $rows;
    }

    public function upsertSongLink(int $songId, array $payload, int $userId): array
    {
        if (!$this->songExists($songId)) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
        }

        $url = trim((string)($payload['url'] ?? ''));
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'URL invalide ou manquante.']];
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Seules les URL http:// et https:// sont autorisées.']];
        }

        $type = self::normalizeLinkType((string)($payload['type'] ?? 'Vidéo'));
        $description = trim((string)($payload['description'] ?? ''));
        $dateJour = date('Y-m-d');
        $effectiveUserId = $userId > 0 ? $userId : 1;

        $stmtCheck = $this->db->prepare(
            "SELECT id FROM lienurl WHERE url = ? AND nomTable = 'chanson' AND idTable = ? LIMIT 1"
        );
        $stmtCheck->bind_param('si', $url, $songId);
        $stmtCheck->execute();
        $resCheck = $stmtCheck->get_result();
        $existing = $resCheck ? ($resCheck->fetch_assoc() ?: null) : null;
        $stmtCheck->close();

        if ($existing) {
            $linkId = (int)$existing['id'];
            $stmtUpd = $this->db->prepare(
                "UPDATE lienurl SET type = ?, description = ?, date = ?, idUser = ? WHERE id = ?"
            );
            $stmtUpd->bind_param('sssii', $type, $description, $dateJour, $effectiveUserId, $linkId);
            $stmtUpd->execute();
            $stmtUpd->close();
            $status = 200;
            $action = 'updated';
        } else {
            $stmtIns = $this->db->prepare(
                "INSERT INTO lienurl (nomTable, idTable, url, type, description, date, idUser, hits)
                 VALUES ('chanson', ?, ?, ?, ?, ?, ?, 0)"
            );
            $stmtIns->bind_param('issssi', $songId, $url, $type, $description, $dateJour, $effectiveUserId);
            $stmtIns->execute();
            $linkId = (int)$stmtIns->insert_id;
            $stmtIns->close();
            $status = 201;
            $action = 'created';
        }

        return [
            'status' => $status,
            'body'   => [
                'success' => true,
                'action'  => $action,
                'link'    => [
                    'id'          => $linkId,
                    'song_id'     => $songId,
                    'url'         => $url,
                    'type'        => $type,
                    'description' => $description,
                    'date'        => $dateJour,
                ],
            ],
        ];
    }

    public function deleteSongLink(int $songId, int $linkId): array
    {
        if (!$this->songExists($songId)) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
        }
        $stmt = $this->db->prepare("DELETE FROM lienurl WHERE id = ? AND nomTable = 'chanson' AND idTable = ?");
        $stmt->bind_param('ii', $linkId, $songId);
        $stmt->execute();
        $affected = (int)$stmt->affected_rows;
        $stmt->close();

        if ($affected <= 0) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Lien #{$linkId} introuvable sur la chanson #{$songId}."]];
        }
        return [
            'status' => 200,
            'body'   => [
                'success' => true,
                'song_id' => $songId,
                'link_id' => $linkId,
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // STRUMS (lecture pour fiche chanson)
    // -------------------------------------------------------------------------

    public function getSongStrums(int $songId): array
    {
        $stmt = $this->db->prepare(
            "SELECT lsc.id, lsc.idStrum, lsc.strum, lsc.ordre, s.description, s.unite, s.swing
             FROM lienstrumchanson lsc
             LEFT JOIN strum s ON s.id = lsc.idStrum
             WHERE lsc.idChanson = ?
             ORDER BY lsc.ordre ASC, lsc.id ASC"
        );
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $songId);
        $stmt->execute();
        $res = $stmt->get_result();
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = [
                    'id'          => (int)$row['id'],
                    'strum_id'    => (int)($row['idStrum'] ?? 0),
                    'pattern'     => (string)($row['strum'] ?? ''),
                    'order'       => (int)($row['ordre'] ?? 0),
                    'description' => (string)($row['description'] ?? ''),
                    'unite'       => $row['unite'] !== null ? (int)$row['unite'] : null,
                    'swing'       => $row['swing'] !== null ? (string)$row['swing'] : null,
                ];
            }
        }
        $stmt->close();
        return $rows;
    }

    // -------------------------------------------------------------------------
    // SONGBOOKS (lecture seule)
    // -------------------------------------------------------------------------

    public function listSongbooks(): array
    {
        $sql = "SELECT sb.id, sb.nom, sb.description, sb.date, sb.image, sb.hits, sb.idUser, sb.type,
                       COUNT(lds.id) AS doc_count
                FROM songbook sb
                LEFT JOIN liendocsongbook lds ON lds.idSongbook = sb.id
                GROUP BY sb.id, sb.nom, sb.description, sb.date, sb.image, sb.hits, sb.idUser, sb.type
                ORDER BY sb.date DESC, sb.id DESC";
        $res = $this->db->query($sql);
        if (!$res) {
            return [];
        }
        $rows = [];
        while ($row = $res->fetch_assoc()) {
            $rows[] = $this->formatSongbookRow($row);
        }
        return $rows;
    }

    public function getSongbookDetail(int $songbookId): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT id, nom, description, date, image, hits, idUser, type
             FROM songbook
             WHERE id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return null;
        }
        $stmt->bind_param('i', $songbookId);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? ($res->fetch_assoc() ?: null) : null;
        $stmt->close();
        if (!$row) {
            return null;
        }

        $songbook = $this->formatSongbookRow($row);
        $stmtDocs = $this->db->prepare(
            "SELECT lds.ordre, d.id AS doc_id, d.nom AS doc_name, d.version, d.nomTable, d.idTable,
                    c.id AS song_id, c.nom AS song_title, c.interprete AS song_artist, c.tonalite AS song_key
             FROM liendocsongbook lds
             JOIN document d ON d.id = lds.idDocument
             LEFT JOIN chanson c ON (d.nomTable = 'chanson' AND c.id = d.idTable)
             WHERE lds.idSongbook = ?
             ORDER BY lds.ordre ASC, lds.id ASC"
        );
        $items = [];
        if ($stmtDocs) {
            $stmtDocs->bind_param('i', $songbookId);
            $stmtDocs->execute();
            $resDocs = $stmtDocs->get_result();
            if ($resDocs) {
                while ($item = $resDocs->fetch_assoc()) {
                    $docId = (int)$item['doc_id'];
                    $items[] = [
                        'order'       => (int)$item['ordre'],
                        'document_id' => $docId,
                        'doc_name'    => (string)$item['doc_name'],
                        'version'     => (int)$item['version'],
                        'download_url' => $this->baseUrl . '/api/v1/documents/' . $docId . '/download',
                        'song_id'     => $item['song_id'] !== null ? (int)$item['song_id'] : null,
                        'song_title'  => $item['song_title'] !== null ? (string)$item['song_title'] : null,
                        'song_artist' => $item['song_artist'] !== null ? (string)$item['song_artist'] : null,
                        'song_key'    => $item['song_key'] !== null ? (string)$item['song_key'] : null,
                    ];
                }
            }
            $stmtDocs->close();
        }
        $songbook['doc_count'] = count($items);
        $songbook['items'] = $items;
        return $songbook;
    }

    // -------------------------------------------------------------------------
    // HELPERS
    // -------------------------------------------------------------------------

    public static function normalizeLinkType(string $rawType): string
    {
        $clean = trim($rawType);
        $lower = mb_strtolower($clean, 'UTF-8');
        return match ($lower) {
            'video', 'vidéo' => 'Vidéo',
            'audio'          => 'Audio',
            'tuto', 'tutoriel' => 'Tuto',
            'article'        => 'Article',
            'outil', 'tool'  => 'Outil',
            default          => in_array($clean, self::VALID_LINK_TYPES, true) ? $clean : 'Vidéo',
        };
    }

    private function songExists(int $songId): bool
    {
        if ($songId <= 0) {
            return false;
        }
        $stmt = $this->db->prepare("SELECT id FROM chanson WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $songId);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();
        return $exists;
    }

    private function playlistExists(int $playlistId): bool
    {
        if ($playlistId <= 0) {
            return false;
        }
        $stmt = $this->db->prepare("SELECT id FROM playlist WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('i', $playlistId);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();
        return $exists;
    }

    private function formatPlaylistRow(array $row): array
    {
        $id = (int)($row['id'] ?? 0);
        $criteresRaw = (string)($row['criteres'] ?? '');
        $decodedCriteres = $criteresRaw !== '' ? json_decode($criteresRaw, true) : null;
        return [
            'id'            => $id,
            'name'          => (string)($row['nom'] ?? ''),
            'description'   => (string)($row['description'] ?? ''),
            'date_creation' => (string)($row['date_creation'] ?? ''),
            'type'          => (string)($row['type'] ?? 'manuelle'),
            'criteria'      => is_array($decodedCriteres) ? $decodedCriteres : null,
            'image'         => !empty($row['image']) ? (string)$row['image'] : null,
            'hits'          => (int)($row['hits'] ?? 0),
            'song_count'    => isset($row['song_count']) ? (int)$row['song_count'] : null,
            'url'           => $this->baseUrl . '/php/playlist/playlist_voir.php?id=' . $id,
        ];
    }

    private function formatLinkRow(array $row): array
    {
        return [
            'id'          => (int)($row['id'] ?? 0),
            'song_id'     => (int)($row['idTable'] ?? 0),
            'url'         => (string)($row['url'] ?? ''),
            'type'        => (string)($row['type'] ?? 'Vidéo'),
            'description' => (string)($row['description'] ?? ''),
            'date'        => (string)($row['date'] ?? ''),
            'hits'        => (int)($row['hits'] ?? 0),
        ];
    }

    private function formatSongbookRow(array $row): array
    {
        $id = (int)($row['id'] ?? 0);
        $type = (int)($row['type'] ?? 0);
        $typeLabel = match ($type) {
            1 => 'Anthologie',
            2 => 'Concert',
            3 => 'Thématique',
            default => 'Standard',
        };
        return [
            'id'          => $id,
            'name'        => (string)($row['nom'] ?? ''),
            'description' => (string)($row['description'] ?? ''),
            'date'        => (string)($row['date'] ?? ''),
            'image'       => !empty($row['image']) ? (string)$row['image'] : null,
            'hits'        => (int)($row['hits'] ?? 0),
            'type'        => $type,
            'type_label'  => $typeLabel,
            'doc_count'   => isset($row['doc_count']) ? (int)$row['doc_count'] : null,
            'url'         => $this->baseUrl . '/php/songbook/songbook_voir.php?id=' . $id,
        ];
    }
}
