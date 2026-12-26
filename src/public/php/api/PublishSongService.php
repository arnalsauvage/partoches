<?php
/**
 * SERVICE : PublishSongService
 * Gère l'authentification Bearer, la recherche de pochette et la publication
 * de chansons (.crd) pour l'API Compagnon (RG-25, SOLID, requêtes préparées).
 */

require_once dirname(__DIR__) . '/lib/FichierIni.php';
require_once dirname(__DIR__) . '/chanson/Chanson.php';
require_once dirname(__DIR__) . '/document/Document.php';

class PublishSongService
{
    private mysqli $db;
    private string $baseUrl;
    private string $dataChansonsDir;
    private string $siteTitle;

    public function __construct(mysqli $db, ?string $baseUrl = null, ?string $dataChansonsDir = null, ?string $siteTitle = null)
    {
        $this->db = $db;
        $ini = $this->loadIni();
        $resolvedUrl = $baseUrl
            ?? (!empty($_SESSION['urlSite']) ? (string)$_SESSION['urlSite'] : null)
            ?? ($ini ? $ini->m_valeur('urlSite', 'general') : null)
            ?? 'https://partoches.canopee-musique.fr';
        $this->baseUrl = rtrim(trim($resolvedUrl), '/');

        $resolvedTitle = $siteTitle
            ?? (!empty($_SESSION['titreSite']) ? (string)$_SESSION['titreSite'] : null)
            ?? ($ini ? $ini->m_valeur('titreSite', 'general') : null)
            ?? 'Partoches';
        $this->siteTitle = trim($resolvedTitle) !== '' ? trim($resolvedTitle) : 'Partoches';

        $this->dataChansonsDir = $dataChansonsDir
            ?? ((defined('PUBLIC_DATA_DIR') ? PUBLIC_DATA_DIR : dirname(__DIR__, 2) . '/data') . '/chansons');
    }

    /**
     * Résout le token Bearer attendu (ENV PUBLISH_API_TOKEN > params.ini > fallback rétrocompatible).
     */
    public static function getExpectedToken(): string
    {
        $env = getenv('PUBLISH_API_TOKEN') ?: ($_ENV['PUBLISH_API_TOKEN'] ?? $_SERVER['PUBLISH_API_TOKEN'] ?? null);
        if ($env !== null && trim((string)$env) !== '') {
            return trim((string)$env);
        }

        $iniPath = class_exists('FichierIni') ? FichierIni::getParamsIniPath() : null;
        if ($iniPath && file_exists($iniPath)) {
            $ini = new FichierIni();
            $ini->m_load_fichier($iniPath);
            $val = $ini->m_valeur('publishApiToken', 'api') ?? $ini->m_valeur('publishApiToken', 'general');
            if ($val !== null && trim((string)$val) !== '') {
                return trim((string)$val);
            }
        }

        return 'canopee_secret_2026';
    }

    /**
     * Valide un en-tête HTTP Authorization Bearer en temps constant.
     */
    public static function isAuthorizedHeader(string $authHeader, ?string $expectedToken = null): bool
    {
        if (!preg_match('/Bearer\s+(\S+)/i', $authHeader, $matches)) {
            return false;
        }
        $expected = $expectedToken ?? self::getExpectedToken();
        return hash_equals($expected, $matches[1]);
    }

    /**
     * Recherche une chanson et sa pochette (requêtes préparées).
     */
    public function getCoverByTitle(string $title): array
    {
        $title = trim($title);
        if ($title === '') {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Titre obligatoire pour la recherche.']];
        }

        $row = null;
        $stmt = $this->db->prepare("SELECT id, nom, interprete, tonalite FROM chanson WHERE nom = ? LIMIT 1");
        $stmt->bind_param('s', $title);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res) {
            $row = $res->fetch_assoc() ?: null;
        }
        $stmt->close();

        if ($row === null) {
            $like = '%' . $title . '%';
            $stmtFuzzy = $this->db->prepare("SELECT id, nom, interprete, tonalite FROM chanson WHERE nom LIKE ? OR ? LIKE CONCAT('%', nom, '%') ORDER BY id DESC LIMIT 1");
            $stmtFuzzy->bind_param('ss', $like, $title);
            $stmtFuzzy->execute();
            $resFuzzy = $stmtFuzzy->get_result();
            if ($resFuzzy) {
                $row = $resFuzzy->fetch_assoc() ?: null;
            }
            $stmtFuzzy->close();
        }

        if ($row !== null) {
            $songId = (int)$row['id'];
            $_SESSION['mysql'] = $this->db;
            $image = Document::imageTableId('chanson', $songId);
            $coverUrl = !empty($image) ? ($this->baseUrl . '/data/chansons/' . $songId . '/' . $image) : null;

            return [
                'status' => 200,
                'body' => [
                    'success' => true,
                    'found' => true,
                    'song_id' => $songId,
                    'title' => $row['nom'],
                    'artist' => $row['interprete'],
                    'key' => $row['tonalite'],
                    'cover_filename' => $image ?: null,
                    'cover_url' => $coverUrl,
                ],
            ];
        }

        return [
            'status' => 200,
            'body' => [
                'success' => true,
                'found' => false,
                'message' => "Aucune chanson trouvée sur {$this->siteTitle}.",
            ],
        ];
    }

    /**
     * Crée ou met à jour une chanson (brouillon par défaut) et dépose son .crd versionné (requêtes préparées).
     */
    public function publishSong(array $data): array
    {
        if (empty($data['title']) || empty($data['crd_content'])) {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Champs obligatoires manquants (title, crd_content).']];
        }

        $title = trim((string)$data['title']);
        $artist = trim((string)($data['artist'] ?? 'Inconnu'));
        $key = trim((string)($data['key'] ?? 'C'));
        $crdContent = trim((string)$data['crd_content']);

        $publishFlag = 0;
        if (isset($data['published']) && ($data['published'] === true || $data['published'] === 1 || $data['published'] === '1')) {
            $publishFlag = 1;
        }

        $_SESSION['mysql'] = $this->db;
        $_SESSION['id'] = $_SESSION['id'] ?? 1;

        $stmtCheck = $this->db->prepare("SELECT id FROM chanson WHERE nom = ? AND (interprete = ? OR interprete = '' OR ? = 'Inconnu') LIMIT 1");
        $stmtCheck->bind_param('sss', $title, $artist, $artist);
        $stmtCheck->execute();
        $resCheck = $stmtCheck->get_result();
        $existing = $resCheck ? $resCheck->fetch_assoc() : null;
        $stmtCheck->close();

        if ($existing) {
            $songId = (int)$existing['id'];
            $chanson = Chanson::load($songId);
            $chanson->setTonalite($key);
            $chanson->setTonaliteOriginale($key);
            if (isset($data['published'])) {
                $chanson->setPublication($publishFlag);
            }
            $chanson->save();
            $action = 'updated';
        } else {
            $chanson = new Chanson();
            $chanson->setNom($title);
            $chanson->setInterprete($artist);
            $chanson->setTonalite($key);
            $chanson->setTonaliteOriginale($key);
            $chanson->setIdUser(1);
            $chanson->setPublication($publishFlag);
            $songId = $chanson->save();
            $action = 'created';
        }

        $dossierChanson = rtrim($this->dataChansonsDir, '/') . '/' . $songId . '/';
        if (!is_dir($dossierChanson)) {
            mkdir($dossierChanson, 0755, true);
        }

        $baseName = self::sanitizeBaseName($title);
        $docName = $baseName . '.crd';
        $tailleKo = max(1, (int)ceil(strlen($crdContent) / 1024));
        $dateJour = date('Y-m-d');

        $stmtDoc = $this->db->prepare("SELECT id, version FROM document WHERE nom = ? AND nomTable = 'chanson' AND idTable = ? LIMIT 1");
        $stmtDoc->bind_param('si', $docName, $songId);
        $stmtDoc->execute();
        $resDoc = $stmtDoc->get_result();
        $docRow = $resDoc ? $resDoc->fetch_assoc() : null;
        $stmtDoc->close();

        if ($docRow) {
            $docId = (int)$docRow['id'];
            $version = ((int)($docRow['version'] ?? 1)) + 1;
            $stmtUpd = $this->db->prepare("UPDATE document SET tailleKo = ?, date = ?, version = ? WHERE id = ?");
            $stmtUpd->bind_param('isii', $tailleKo, $dateJour, $version, $docId);
            $stmtUpd->execute();
            $stmtUpd->close();
        } else {
            $version = 1;
            $stmtIns = $this->db->prepare("INSERT INTO document (nom, tailleKo, date, version, nomTable, idTable, idUser, hits) VALUES (?, ?, ?, 1, 'chanson', ?, 1, 0)");
            $stmtIns->bind_param('sisi', $docName, $tailleKo, $dateJour, $songId);
            $stmtIns->execute();
            $stmtIns->close();
        }

        $crdFilePath = $dossierChanson . $baseName . '-v' . $version . '.crd';
        file_put_contents($crdFilePath, $crdContent);
        @chmod($crdFilePath, 0644);

        $isDraft = ((int)$chanson->getPublication() === 0);
        $statusText = $isDraft ? 'en mode Brouillon' : 'en mode Public';

        return [
            'status' => 200,
            'body' => [
                'success' => true,
                'action' => $action,
                'song_id' => $songId,
                'title' => $title,
                'artist' => $artist,
                'publication' => $chanson->getPublication(),
                'is_draft' => $isDraft,
                'url' => $this->baseUrl . '/php/chanson/chanson_voir.php?id=' . $songId,
                'message' => "Partition enregistrée {$statusText} sur {$this->siteTitle} !",
            ],
        ];
    }

    public static function sanitizeBaseName(string $nomOriginal): string
    {
        if (function_exists('simplifieNomFichier')) {
            $s = simplifieNomFichier($nomOriginal);
            return $s !== '' ? $s : 'chanson';
        }
        $info = pathinfo($nomOriginal);
        $baseName = $info['filename'] ?? $nomOriginal;
        $table = [
            'Š'=>'S', 'š'=>'s', 'Đ'=>'Dj', 'đ'=>'dj', 'Ž'=>'Z', 'ž'=>'z', 'Č'=>'C', 'č'=>'c', 'Ć'=>'C', 'ć'=>'c',
            'À'=>'A', 'Á'=>'A', 'Â'=>'A', 'Ã'=>'A', 'Ä'=>'A', 'Å'=>'A', 'Æ'=>'A', 'Ç'=>'C', 'È'=>'E', 'É'=>'E',
            'Ê'=>'E', 'Ë'=>'E', 'Ì'=>'I', 'Í'=>'I', 'Î'=>'I', 'Ï'=>'I', 'Ñ'=>'N', 'Ò'=>'O', 'Ó'=>'O', 'Ô'=>'O',
            'Õ'=>'O', 'Ö'=>'O', 'Ø'=>'O', 'Ù'=>'U', 'Ú'=>'U', 'Û'=>'U', 'Ü'=>'U', 'Ý'=>'Y', 'Þ'=>'B', 'ß'=>'Ss',
            'à'=>'a', 'á'=>'a', 'â'=>'a', 'ã'=>'a', 'ä'=>'a', 'å'=>'a', 'æ'=>'a', 'ç'=>'c', 'è'=>'e', 'é'=>'e',
            'ê'=>'e', 'ë'=>'e', 'ì'=>'i', 'í'=>'i', 'î'=>'i', 'ï'=>'i', 'ð'=>'o', 'ñ'=>'n', 'ò'=>'o', 'ó'=>'o',
            'ô'=>'o', 'õ'=>'o', 'ö'=>'o', 'ø'=>'o', 'ù'=>'u', 'ú'=>'u', 'û'=>'u', 'ý'=>'y', 'ÿ'=>'y', 'Ŕ'=>'R', 'ŕ'=>'r',
        ];
        $clean = strtr($baseName, $table);
        $clean = str_replace('#', 'diese', $clean);
        $clean = preg_replace('/[^a-zA-Z0-9]+/', '-', $clean);
        $clean = preg_replace('/-+/', '-', $clean);
        $clean = trim($clean, '-');
        return $clean !== '' ? $clean : 'chanson';
    }

    private function loadIni(): ?FichierIni
    {
        $iniPath = class_exists('FichierIni') ? FichierIni::getParamsIniPath() : null;
        if ($iniPath && file_exists($iniPath)) {
            $ini = new FichierIni();
            $ini->m_load_fichier($iniPath);
            return $ini;
        }
        return null;
    }
}
