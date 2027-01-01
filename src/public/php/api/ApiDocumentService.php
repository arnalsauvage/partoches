<?php
/**
 * SERVICE : ApiDocumentService
 * Liste, upload versionné (-v{N}) et résolution de téléchargement sécurisé
 * des documents de chansons pour l'API REST v1 (RG-54, RG-56, ADR-08, ADR-12).
 */

require_once __DIR__ . '/PublishSongService.php';
require_once dirname(__DIR__) . '/lib/FichierIni.php';
require_once dirname(__DIR__) . '/media/MediaService.php';
require_once dirname(__DIR__) . '/lib/Image.php';

class ApiDocumentService
{
    public const ALLOWED_EXTENSIONS = [
        'crd', 'pdf',
        'jpg', 'jpeg', 'png', 'webp', 'gif',
        'doc', 'docx', 'odt', 'rtf', 'ppt', 'pptx',
        'mscz', 'txt',
        'mp3', 'm4a', 'ogg', 'wav', 'flac',
    ];

    public const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    public const AUDIO_EXTENSIONS = ['mp3', 'm4a', 'ogg', 'wav', 'flac'];

    public const MAX_FILE_BYTES = 26214400;  // 25 Mo
    public const MAX_IMAGE_BYTES = 5242880;  // 5 Mo

    private mysqli $db;
    private string $baseUrl;
    private string $dataRootDir;
    private string $dataChansonsDir;
    private bool $isDefaultChansonsDir;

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

        $defaultDataRoot = defined('PUBLIC_DATA_DIR') ? PUBLIC_DATA_DIR : dirname(__DIR__, 2) . '/data';
        $this->dataRootDir = rtrim($defaultDataRoot, '/\\');
        $defaultChansonsDir = $this->dataRootDir . '/chansons';

        if ($dataChansonsDir !== null && trim($dataChansonsDir) !== '') {
            $this->dataChansonsDir = rtrim($dataChansonsDir, '/\\');
            $this->isDefaultChansonsDir = (realpath($this->dataChansonsDir) !== false
                && realpath($defaultChansonsDir) !== false
                && realpath($this->dataChansonsDir) === realpath($defaultChansonsDir));
        } else {
            $this->dataChansonsDir = $defaultChansonsDir;
            $this->isDefaultChansonsDir = true;
        }
    }

    public static function composeVersionedFilename(string $docName, int $version): string
    {
        $safeVersion = $version > 0 ? $version : 1;
        $ext = strtolower((string)pathinfo($docName, PATHINFO_EXTENSION));
        $base = (string)pathinfo($docName, PATHINFO_FILENAME);
        return $ext !== '' ? "{$base}-v{$safeVersion}.{$ext}" : "{$base}-v{$safeVersion}";
    }

    public static function isAudioExtension(string $extension): bool
    {
        return in_array(strtolower($extension), self::AUDIO_EXTENSIONS, true);
    }

    public static function isImageExtension(string $extension): bool
    {
        return in_array(strtolower($extension), self::IMAGE_EXTENSIONS, true);
    }

    /**
     * Liste les documents rattachés à une chanson.
     */
    public function listSongDocuments(int $songId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, nom, tailleKo, date, version, nomTable, idTable, idUser, hits
             FROM document
             WHERE nomTable = 'chanson' AND idTable = ?
             ORDER BY id ASC"
        );
        if (!$stmt) {
            return [];
        }
        $stmt->bind_param('i', $songId);
        $stmt->execute();
        $res = $stmt->get_result();
        $docs = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $docs[] = $this->formatDocumentRow($row);
            }
        }
        $stmt->close();
        return $docs;
    }

    /**
     * Dépose un document versionné (-v{N}) sur une chanson.
     */
    public function uploadDocument(
        int $songId,
        string $originalFilename,
        string $binaryContent,
        int $userId,
        bool $setAsCover = true
    ): array {
        if ($songId <= 0) {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Identifiant de chanson invalide.']];
        }

        // Vérifier l'existence de la chanson
        $stmtSong = $this->db->prepare("SELECT id FROM chanson WHERE id = ? LIMIT 1");
        if (!$stmtSong) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Erreur préparation requête chanson.']];
        }
        $stmtSong->bind_param('i', $songId);
        $stmtSong->execute();
        $resSong = $stmtSong->get_result();
        $songExists = ($resSong && $resSong->num_rows > 0);
        $stmtSong->close();

        if (!$songExists) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Chanson #{$songId} introuvable."]];
        }

        $trimmedName = basename(trim($originalFilename));
        $ext = strtolower((string)pathinfo($trimmedName, PATHINFO_EXTENSION));
        if ($ext === '' || !in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            return [
                'status' => 422,
                'body'   => [
                    'success' => false,
                    'error'   => "Extension de fichier non autorisée (.{$ext}).",
                    'allowed' => self::ALLOWED_EXTENSIONS,
                ],
            ];
        }

        $sizeBytes = strlen($binaryContent);
        if ($sizeBytes <= 0) {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Contenu de fichier vide.']];
        }

        $isImage = self::isImageExtension($ext);
        $maxBytes = $isImage ? self::MAX_IMAGE_BYTES : self::MAX_FILE_BYTES;
        if ($sizeBytes > $maxBytes) {
            $maxMo = (int)round($maxBytes / 1048576);
            return [
                'status' => 413,
                'body'   => [
                    'success' => false,
                    'error'   => "Fichier trop volumineux (max {$maxMo} Mo).",
                ],
            ];
        }

        // Vérification MIME réelle via finfo pour images et PDF
        if (($isImage || $ext === 'pdf') && function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $detectedMime = $finfo ? (string)finfo_buffer($finfo, $binaryContent) : '';
            if ($finfo) {
                finfo_close($finfo);
            }
            if ($isImage && !str_starts_with($detectedMime, 'image/')) {
                return [
                    'status' => 422,
                    'body'   => [
                        'success' => false,
                        'error'   => "Contenu image invalide (MIME détecté : {$detectedMime}).",
                    ],
                ];
            }
            if ($ext === 'pdf' && $detectedMime !== 'application/pdf') {
                return [
                    'status' => 422,
                    'body'   => [
                        'success' => false,
                        'error'   => "Contenu PDF invalide (MIME détecté : {$detectedMime}).",
                    ],
                ];
            }
        }

        $baseName = PublishSongService::sanitizeBaseName($trimmedName);
        $docName = "{$baseName}.{$ext}";
        $tailleKo = max(1, (int)ceil($sizeBytes / 1024));
        $dateJour = date('Y-m-d');
        $effectiveUserId = $userId > 0 ? $userId : 1;

        $dossierChanson = $this->dataChansonsDir . '/' . $songId . '/';
        if (!is_dir($dossierChanson) && !@mkdir($dossierChanson, 0755, true) && !is_dir($dossierChanson)) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Impossible de créer le dossier de la chanson.']];
        }

        // Upsert versionné dans `document`
        $stmtCheck = $this->db->prepare(
            "SELECT id, version FROM document WHERE nom = ? AND nomTable = 'chanson' AND idTable = ? LIMIT 1"
        );
        if (!$stmtCheck) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Erreur préparation requête document.']];
        }
        $stmtCheck->bind_param('si', $docName, $songId);
        $stmtCheck->execute();
        $resCheck = $stmtCheck->get_result();
        $existingDoc = $resCheck ? ($resCheck->fetch_assoc() ?: null) : null;
        $stmtCheck->close();

        if ($existingDoc) {
            $docId = (int)$existingDoc['id'];
            $version = ((int)($existingDoc['version'] ?? 1)) + 1;
            $action = 'updated';
            $stmtUpd = $this->db->prepare(
                "UPDATE document SET tailleKo = ?, date = ?, version = ?, idUser = ? WHERE id = ?"
            );
            $stmtUpd->bind_param('isiii', $tailleKo, $dateJour, $version, $effectiveUserId, $docId);
            $stmtUpd->execute();
            $stmtUpd->close();
        } else {
            $version = 1;
            $action = 'created';
            $stmtIns = $this->db->prepare(
                "INSERT INTO document (nom, tailleKo, date, version, nomTable, idTable, idUser, hits)
                 VALUES (?, ?, ?, 1, 'chanson', ?, ?, 0)"
            );
            $stmtIns->bind_param('sisii', $docName, $tailleKo, $dateJour, $songId, $effectiveUserId);
            $stmtIns->execute();
            $docId = (int)$stmtIns->insert_id;
            $stmtIns->close();
        }

        $versionedFilename = self::composeVersionedFilename($docName, $version);
        $targetPath = $dossierChanson . $versionedFilename;
        if (@file_put_contents($targetPath, $binaryContent) === false) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Échec d\'écriture du fichier sur disque.']];
        }
        @chmod($targetPath, 0644);

        // Si image + setAsCover : mettre à jour chanson.cover et générer les vignettes WebP
        if ($isImage && $setAsCover) {
            $stmtCov = $this->db->prepare("UPDATE chanson SET cover = ? WHERE id = ?");
            if ($stmtCov) {
                $stmtCov->bind_param('si', $versionedFilename, $songId);
                $stmtCov->execute();
                $stmtCov->close();
            }
            if ($this->isDefaultChansonsDir && class_exists('Image')) {
                try {
                    Image::getThumbnailUrl("{$songId}/{$versionedFilename}", 'mini', 'chansons', true);
                    Image::getThumbnailUrl("{$songId}/{$versionedFilename}", 'sd', 'chansons', true);
                } catch (\Throwable $e) {
                    // Tolérance : les vignettes seront générées à la volée si GD/WebP échoue ici.
                }
            }
        }

        // Indexation rapide `media` (hors images pour rester aligné sur MediaService)
        if (!$isImage && class_exists('MediaService') && $docId > 0) {
            try {
                $_SESSION['mysql'] = $this->db;
                MediaService::ajouteDocument($docId);
            } catch (\Throwable $e) {
                // Non bloquant si la table media est absente ou en erreur sur un test isolé.
            }
        }

        $formatted = $this->formatDocumentRow([
            'id'       => $docId,
            'nom'      => $docName,
            'tailleKo' => $tailleKo,
            'date'     => $dateJour,
            'version'  => $version,
            'nomTable' => 'chanson',
            'idTable'  => $songId,
            'idUser'   => $effectiveUserId,
            'hits'     => 0,
        ]);

        return [
            'status' => ($action === 'created') ? 201 : 200,
            'body'   => [
                'success'  => true,
                'action'   => $action,
                'document' => $formatted,
            ],
        ];
    }

    /**
     * Résout un document pour téléchargement binaire sécurisé.
     */
    public function resolveDownload(int $docId, bool $allowAudio): array
    {
        if ($docId <= 0) {
            return ['status' => 400, 'body' => ['success' => false, 'error' => 'Identifiant de document invalide.']];
        }

        $stmt = $this->db->prepare(
            "SELECT id, nom, tailleKo, date, version, nomTable, idTable, idUser, hits
             FROM document
             WHERE id = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return ['status' => 500, 'body' => ['success' => false, 'error' => 'Erreur lecture document.']];
        }
        $stmt->bind_param('i', $docId);
        $stmt->execute();
        $res = $stmt->get_result();
        $doc = $res ? ($res->fetch_assoc() ?: null) : null;
        $stmt->close();

        if (!$doc) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => "Document #{$docId} introuvable."]];
        }

        $nomDoc = (string)($doc['nom'] ?? '');
        $ext = strtolower((string)pathinfo($nomDoc, PATHINFO_EXTENSION));
        if (self::isAudioExtension($ext) && !$allowAudio) {
            return [
                'status' => 403,
                'body'   => [
                    'success'        => false,
                    'error'          => 'Scope manquant pour accéder à un fichier audio.',
                    'required_scope' => 'audio:read',
                ],
            ];
        }

        $nomTable = (string)($doc['nomTable'] ?? '');
        if (!in_array($nomTable, ['chanson', 'songbook'], true)) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => 'Type de document non téléchargeable.']];
        }

        $idTable = (int)($doc['idTable'] ?? 0);
        $version = (int)($doc['version'] ?? 1);
        $tableBaseDir = ($nomTable === 'chanson')
            ? $this->dataChansonsDir
            : ($this->dataRootDir . '/songbooks');

        $versioned = self::composeVersionedFilename($nomDoc, $version);
        $candidatePaths = [
            $tableBaseDir . '/' . $idTable . '/' . $versioned,
            $tableBaseDir . '/' . $idTable . '/' . $nomDoc,
        ];

        $realBase = realpath($tableBaseDir);
        $resolvedPath = null;
        foreach ($candidatePaths as $candidate) {
            $realCandidate = realpath($candidate);
            if ($realBase !== false && $realCandidate !== false && str_starts_with($realCandidate, $realBase . DIRECTORY_SEPARATOR) && is_file($realCandidate)) {
                $resolvedPath = $realCandidate;
                break;
            }
        }

        if ($resolvedPath === null) {
            return ['status' => 404, 'body' => ['success' => false, 'error' => 'Fichier physique introuvable sur le serveur.']];
        }

        $mime = $this->detectMimeType($resolvedPath, $ext);
        return [
            'status' => 200,
            'file'   => [
                'path'     => $resolvedPath,
                'filename' => basename($resolvedPath),
                'mime'     => $mime,
                'size'     => (int)filesize($resolvedPath),
            ],
        ];
    }

    public function formatDocumentRow(array $row): array
    {
        $id = (int)($row['id'] ?? 0);
        $nom = (string)($row['nom'] ?? '');
        $ext = strtolower((string)pathinfo($nom, PATHINFO_EXTENSION));
        $version = (int)($row['version'] ?? 1);
        $idTable = (int)($row['idTable'] ?? 0);
        $isAudio = self::isAudioExtension($ext);
        $isImage = self::isImageExtension($ext);
        $versioned = self::composeVersionedFilename($nom, $version);

        return [
            'id'                 => $id,
            'song_id'            => $idTable,
            'name'               => $nom,
            'extension'          => $ext,
            'version'            => $version,
            'size_kb'            => (int)($row['tailleKo'] ?? 0),
            'date'               => (string)($row['date'] ?? ''),
            'hits'               => (int)($row['hits'] ?? 0),
            'is_audio'           => $isAudio,
            'is_image'           => $isImage,
            'versioned_filename' => $versioned,
            'download_url'       => $this->baseUrl . '/api/v1/documents/' . $id . '/download',
            'public_url'         => $isAudio ? null : ($this->baseUrl . '/data/chansons/' . $idTable . '/' . $versioned),
        ];
    }

    private function detectMimeType(string $path, string $ext): string
    {
        $map = [
            'pdf'  => 'application/pdf',
            'crd'  => 'text/plain; charset=utf-8',
            'txt'  => 'text/plain; charset=utf-8',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            'mp3'  => 'audio/mpeg',
            'm4a'  => 'audio/mp4',
            'ogg'  => 'audio/ogg',
            'wav'  => 'audio/wav',
            'flac' => 'audio/flac',
            'doc'  => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'odt'  => 'application/vnd.oasis.opendocument.text',
            'rtf'  => 'application/rtf',
            'ppt'  => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'mscz' => 'application/octet-stream',
        ];
        if (isset($map[$ext])) {
            return $map[$ext];
        }
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? (string)finfo_file($finfo, $path) : '';
            if ($finfo) {
                finfo_close($finfo);
            }
            if ($mime !== '') {
                return $mime;
            }
        }
        return 'application/octet-stream';
    }
}
