<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/public/autoload.php';
require_once __DIR__ . '/../src/public/php/lib/configMysql.php';
require_once __DIR__ . '/../src/public/php/api/ApiV1Controller.php';
require_once __DIR__ . '/../src/public/php/api/ApiKeyService.php';
require_once __DIR__ . '/../src/public/php/api/ApiKeyRepository.php';
require_once __DIR__ . '/../src/public/php/tag/TagRepository.php';

class ApiV1Test extends TestCase
{
    private mysqli $db;
    private string $tempDir;
    private string $tempChansonsDir;
    private string $tempRateDir;
    private string $tempAuditLog;
    private ApiV1Controller $controller;

    private array $createdKeyIds = [];
    private array $createdSongIds = [];
    private array $createdTagIds = [];
    private array $createdPlaylistIds = [];

    protected function setUp(): void
    {
        global $mysqli;
        $this->db = $_SESSION['mysql'] ?? $mysqli;
        ApiKeyRepository::ensureSchema($this->db);
        TagRepository::ensureSchema($this->db);

        $this->tempDir = sys_get_temp_dir() . '/partoches_apiv1_test_' . uniqid('', true);
        $this->tempChansonsDir = $this->tempDir . '/chansons';
        $this->tempRateDir = $this->tempDir . '/ratelimit';
        $this->tempAuditLog = $this->tempDir . '/api_audit.log';
        mkdir($this->tempChansonsDir, 0775, true);
        mkdir($this->tempRateDir, 0775, true);

        $this->controller = new ApiV1Controller(
            $this->db,
            new ApiRateLimiter(120, 60, $this->tempRateDir),
            new ApiAuditLogger($this->tempAuditLog),
            'http://localhost:8080',
            $this->tempChansonsDir,
            'Partoches Test'
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->createdPlaylistIds as $plId) {
            $stmt1 = $this->db->prepare('DELETE FROM lienchansonplaylist WHERE id_playlist = ?');
            $stmt1->bind_param('i', $plId);
            $stmt1->execute();
            $stmt1->close();
            $stmt2 = $this->db->prepare('DELETE FROM playlist WHERE id = ?');
            $stmt2->bind_param('i', $plId);
            $stmt2->execute();
            $stmt2->close();
        }
        foreach ($this->createdSongIds as $songId) {
            foreach ([
                'DELETE FROM lienchansontag WHERE id_chanson = ?',
                'DELETE FROM lienchansonplaylist WHERE id_chanson = ?',
                'DELETE FROM lienstrumchanson WHERE idChanson = ?',
                "DELETE FROM lienurl WHERE nomTable = 'chanson' AND idTable = ?",
                "DELETE FROM document WHERE nomTable = 'chanson' AND idTable = ?",
                'DELETE FROM chanson WHERE id = ?',
            ] as $sql) {
                $stmt = $this->db->prepare($sql);
                $stmt->bind_param('i', $songId);
                $stmt->execute();
                $stmt->close();
            }
        }
        foreach ($this->createdTagIds as $tagId) {
            TagRepository::delete((int)$tagId);
        }
        foreach ($this->createdKeyIds as $keyId) {
            ApiKeyRepository::delete($this->db, (int)$keyId);
        }
        $this->rrmdir($this->tempDir);
    }

    private function createTestKey(array $scopes, string $name = 'Test Key'): string
    {
        $res = ApiKeyService::createKey($this->db, $name . ' ' . uniqid(), $scopes, 1);
        $this->createdKeyIds[] = (int)$res['key']['id'];
        return (string)$res['raw_key'];
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (scandir($dir) as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }

    private function makeTinyPngBytes(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    }

    private function makeTinyPdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    }

    public function testOpenApiIsPublicAndPingRequiresValidKey(): void
    {
        $openApi = $this->controller->handleRequest('GET', '/openapi.json');
        $this->assertSame(200, $openApi['status']);
        $this->assertSame('3.1.0', $openApi['body']['openapi']);
        $this->assertArrayHasKey('/songs/publish', $openApi['body']['paths']);
        $this->assertArrayHasKey('/documents/{docId}/download', $openApi['body']['paths']);

        $unauth = $this->controller->handleRequest('GET', '/ping');
        $this->assertSame(401, $unauth['status']);
        $this->assertStringContainsString('no-store', $unauth['headers']['Cache-Control'] ?? '');
        $this->assertStringNotContainsString('public', $unauth['headers']['Cache-Control'] ?? '');

        $key = $this->createTestKey(ApiKeyService::PRESETS['readonly']['scopes']);
        $pingBearer = $this->controller->handleRequest('GET', '/ping', [], null, [], ['HTTP_AUTHORIZATION' => 'Bearer ' . $key]);
        $this->assertSame(200, $pingBearer['status']);
        $this->assertSame('Partoches Test', $pingBearer['body']['instance']['title']);
        $this->assertArrayHasKey('X-RateLimit-Limit', $pingBearer['headers']);
        $this->assertStringContainsString('no-store', $pingBearer['headers']['Cache-Control'] ?? '');
        $this->assertStringNotContainsString('public', $pingBearer['headers']['Cache-Control'] ?? '');

        $pingHeader = $this->controller->handleRequest('GET', '/ping', [], null, [], ['HTTP_X_API_KEY' => $key]);
        $this->assertSame(200, $pingHeader['status']);

        // Vérifier que le journal d'audit NDJSON existe et ne fuit pas la clé brute
        $logRaw = (string)file_get_contents($this->tempAuditLog);
        $this->assertNotEmpty(trim($logRaw));
        $this->assertStringNotContainsString($key, $logRaw);
        $lines = array_filter(explode("\n", trim($logRaw)));
        foreach ($lines as $line) {
            $decoded = json_decode($line, true);
            $this->assertIsArray($decoded);
            $this->assertArrayHasKey('route', $decoded);
            $this->assertArrayHasKey('status', $decoded);
        }
    }

    public function testFullSongDocumentTagPlaylistLinkSongbookWorkflowAndScopeGuards(): void
    {
        $editorKey = $this->createTestKey(ApiKeyService::PRESETS['editor']['scopes'], 'crd-to-pdf');
        $readonlyKey = $this->createTestKey(ApiKeyService::PRESETS['readonly']['scopes'], 'reader');
        $adminKey = $this->createTestKey(ApiKeyService::PRESETS['admin']['scopes'], 'admin');

        $editorSrv = ['HTTP_AUTHORIZATION' => 'Bearer ' . $editorKey, 'REMOTE_ADDR' => '10.0.0.5'];
        $readonlySrv = ['HTTP_X_API_KEY' => $readonlyKey];
        $adminSrv = ['HTTP_AUTHORIZATION' => 'Bearer ' . $adminKey];

        $uniqueTitle = 'APIv1 Song ' . uniqid();
        $tagName = 'ApiTag_' . substr(uniqid(), -6);

        // 1. Publication composite : chanson brouillon par défaut + .crd + .pdf + cover + tag + lien
        $publishPayload = json_encode([
            'title'          => $uniqueTitle,
            'artist'         => 'Artiste Homelab',
            'key'            => 'G',
            'tempo'          => 112,
            'year'           => 2027,
            'crd_content'    => "{title: {$uniqueTitle}}\n[G]Hello Homelab",
            'pdf_filename'   => 'partition.pdf',
            'pdf_base64'     => base64_encode($this->makeTinyPdfBytes()),
            'cover_filename' => 'cover.png',
            'cover_base64'   => base64_encode($this->makeTinyPngBytes()),
            'tags'           => [$tagName],
            'links'          => [['url' => 'https://youtu.be/dQw4w9WgXcQ', 'type' => 'video', 'description' => 'Démo']],
        ]);

        $pubRes = $this->controller->handleRequest('POST', '/songs/publish', [], $publishPayload, [], $editorSrv);
        $this->assertSame(201, $pubRes['status']);
        $this->assertTrue($pubRes['body']['is_draft']);
        $songId = (int)$pubRes['body']['song_id'];
        $this->createdSongIds[] = $songId;

        $songDetail = $pubRes['body']['song'];
        $this->assertSame(0, $songDetail['publication']);
        $this->assertNotEmpty($songDetail['cover']);
        $this->assertCount(3, $songDetail['documents']);
        $this->assertCount(1, $songDetail['tags']);
        $tagId = (int)$songDetail['tags'][0]['id'];
        $this->createdTagIds[] = $tagId;
        $this->assertCount(1, $songDetail['links']);
        $this->assertSame('Vidéo', $songDetail['links'][0]['type']);
        $linkId = (int)$songDetail['links'][0]['id'];

        // 2. La clé readonly ne voit pas le brouillon
        $roSearch = $this->controller->handleRequest('GET', '/songs', ['q' => $uniqueTitle], null, [], $readonlySrv);
        $this->assertSame(200, $roSearch['status']);
        $this->assertSame(0, $roSearch['body']['total']);

        // 3. Rejet d'extension dangereuse (.php)
        $badUpload = $this->controller->handleRequest(
            'POST',
            "/songs/{$songId}/documents",
            [],
            json_encode(['filename' => 'evil.php', 'content' => '<?php echo 1;']),
            [],
            $editorSrv
        );
        $this->assertSame(422, $badUpload['status']);

        // 4. Versionnement -v1 -> -v2 sur document .crd
        $crdV2 = $this->controller->handleRequest(
            'POST',
            "/songs/{$songId}/documents",
            [],
            json_encode(['filename' => \PublishSongService::sanitizeBaseName($uniqueTitle) . '.crd', 'content' => '[G]V2 updated']),
            [],
            $editorSrv
        );
        $this->assertSame(200, $crdV2['status']);
        $this->assertSame('updated', $crdV2['body']['action']);
        $this->assertSame(2, $crdV2['body']['document']['version']);
        $crdDocId = (int)$crdV2['body']['document']['id'];

        // Téléchargement du .crd avec clé readonly OK
        $dlCrd = $this->controller->handleRequest('GET', "/documents/{$crdDocId}/download", [], null, [], $readonlySrv);
        $this->assertSame(200, $dlCrd['status']);
        $this->assertFileExists($dlCrd['file']['path']);

        // 5. Protection audio : mp3 refusé sans audio:read, autorisé avec audio:read
        $mp3Upload = $this->controller->handleRequest(
            'POST',
            "/songs/{$songId}/documents",
            [],
            json_encode(['filename' => 'piste.mp3', 'content_base64' => base64_encode('ID3fakeaudio')]),
            [],
            $editorSrv
        );
        $this->assertSame(201, $mp3Upload['status']);
        $mp3DocId = (int)$mp3Upload['body']['document']['id'];
        $this->assertTrue($mp3Upload['body']['document']['is_audio']);
        $this->assertNull($mp3Upload['body']['document']['public_url']);

        $dlMp3Denied = $this->controller->handleRequest('GET', "/documents/{$mp3DocId}/download", [], null, [], $readonlySrv);
        $this->assertSame(403, $dlMp3Denied['status']);
        $dlMp3Ok = $this->controller->handleRequest('GET', "/documents/{$mp3DocId}/download", [], null, [], $editorSrv);
        $this->assertSame(200, $dlMp3Ok['status']);

        // 6. PATCH publication -> visible par readonly
        $patchRes = $this->controller->handleRequest('PATCH', "/songs/{$songId}", [], json_encode(['published' => true]), [], $editorSrv);
        $this->assertSame(200, $patchRes['status']);
        $this->assertSame(1, $patchRes['body']['song']['publication']);

        $roDetail = $this->controller->handleRequest('GET', "/songs/{$songId}", [], null, [], $readonlySrv);
        $this->assertSame(200, $roDetail['status']);

        // 7. Recherche par tag
        $byTag = $this->controller->handleRequest('GET', '/songs', ['tag' => $songDetail['tags'][0]['slug']], null, [], $readonlySrv);
        $this->assertSame(200, $byTag['status']);
        $this->assertGreaterThanOrEqual(1, $byTag['body']['total']);

        // 8. Playlist CRUD + ajout/retrait chanson
        $plRes = $this->controller->handleRequest('POST', '/playlists', [], json_encode(['name' => 'PL Test ' . uniqid()]), [], $editorSrv);
        $this->assertSame(201, $plRes['status']);
        $plId = (int)$plRes['body']['playlist']['id'];
        $this->createdPlaylistIds[] = $plId;

        $addPl = $this->controller->handleRequest('POST', "/playlists/{$plId}/songs", [], json_encode(['song_id' => $songId]), [], $editorSrv);
        $this->assertSame(201, $addPl['status']);
        $plDetail = $this->controller->handleRequest('GET', "/playlists/{$plId}", [], null, [], $readonlySrv);
        $this->assertSame(200, $plDetail['status']);
        $this->assertCount(1, $plDetail['body']['playlist']['songs']);
        $rmPl = $this->controller->handleRequest('DELETE', "/playlists/{$plId}/songs/{$songId}", [], null, [], $editorSrv);
        $this->assertSame(200, $rmPl['status']);

        // 9. Suppression lien + détachement tag
        $delLink = $this->controller->handleRequest('DELETE', "/songs/{$songId}/links/{$linkId}", [], null, [], $editorSrv);
        $this->assertSame(200, $delLink['status']);
        $delTag = $this->controller->handleRequest('DELETE', "/songs/{$songId}/tags/{$tagId}", [], null, [], $editorSrv);
        $this->assertSame(200, $delTag['status']);

        // 10. Songbooks (lecture)
        $sbs = $this->controller->handleRequest('GET', '/songbooks', [], null, [], $readonlySrv);
        $this->assertSame(200, $sbs['status']);
        $this->assertIsArray($sbs['body']['songbooks']);

        // 11. DELETE chanson refusé avec editor (pas de scope songs:delete), autorisé avec admin
        $delDenied = $this->controller->handleRequest('DELETE', "/songs/{$songId}", [], null, [], $editorSrv);
        $this->assertSame(403, $delDenied['status']);

        $delOk = $this->controller->handleRequest('DELETE', "/songs/{$songId}", [], null, [], $adminSrv);
        $this->assertSame(200, $delOk['status']);
        $this->createdSongIds = array_values(array_filter($this->createdSongIds, static fn($id) => (int)$id !== $songId));
    }

    public function testRateLimiterReturns429WhenLimitExceeded(): void
    {
        $tightDir = $this->tempDir . '/tight_rl';
        mkdir($tightDir, 0775, true);
        $tightController = new ApiV1Controller(
            $this->db,
            new ApiRateLimiter(2, 60, $tightDir),
            new ApiAuditLogger($this->tempAuditLog),
            'http://localhost:8080',
            $this->tempChansonsDir,
            'Partoches Rate'
        );

        $key = $this->createTestKey(['catalog:read'], 'rl-test');
        $srv = ['HTTP_AUTHORIZATION' => 'Bearer ' . $key];

        $this->assertSame(200, $tightController->handleRequest('GET', '/ping', [], null, [], $srv)['status']);
        $this->assertSame(200, $tightController->handleRequest('GET', '/ping', [], null, [], $srv)['status']);
        $blocked = $tightController->handleRequest('GET', '/ping', [], null, [], $srv);
        $this->assertSame(429, $blocked['status']);
        $this->assertArrayHasKey('Retry-After', $blocked['headers']);
        $this->assertSame('0', $blocked['headers']['X-RateLimit-Remaining']);
    }
}
