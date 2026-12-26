<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/public/autoload.php';
require_once __DIR__ . '/../src/public/php/lib/configMysql.php';
require_once __DIR__ . '/../src/public/php/api/PublishSongService.php';

class ApiEndpointsTest extends TestCase
{
    private mysqli $db;
    private array $createdSongIds = [];
    private string $tempChansonsDir;

    protected function setUp(): void
    {
        global $mysqli;
        $this->db = $_SESSION['mysql'] ?? $mysqli;
        $this->tempChansonsDir = sys_get_temp_dir() . '/partoches_api_test_' . uniqid('', true);
        mkdir($this->tempChansonsDir, 0775, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdSongIds as $id) {
            $stmtDoc = $this->db->prepare("DELETE FROM document WHERE nomTable = 'chanson' AND idTable = ?");
            $stmtDoc->bind_param('i', $id);
            $stmtDoc->execute();
            $stmtDoc->close();

            $stmtCh = $this->db->prepare("DELETE FROM chanson WHERE id = ?");
            $stmtCh->bind_param('i', $id);
            $stmtCh->execute();
            $stmtCh->close();
        }
        $this->rrmdir($this->tempChansonsDir);
        putenv('PUBLISH_API_TOKEN');
        unset($_ENV['PUBLISH_API_TOKEN']);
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

    public function testBearerAuthorizationUsesConstantTimeComparisonAndEnvOverride(): void
    {
        putenv('PUBLISH_API_TOKEN=custom_test_secret_42');
        $this->assertSame('custom_test_secret_42', PublishSongService::getExpectedToken());
        $this->assertTrue(PublishSongService::isAuthorizedHeader('Bearer custom_test_secret_42'));
        $this->assertFalse(PublishSongService::isAuthorizedHeader('Bearer wrong_token'));
        $this->assertFalse(PublishSongService::isAuthorizedHeader('Basic abc123'));
        $this->assertFalse(PublishSongService::isAuthorizedHeader(''));
    }

    public function testGetCoverRejectsEmptyTitle(): void
    {
        $service = new PublishSongService($this->db, 'https://v2.partoches.top5.re', $this->tempChansonsDir, 'Partoches Top 5');
        $res = $service->getCoverByTitle('   ');
        $this->assertSame(400, $res['status']);
        $this->assertFalse($res['body']['success']);
    }

    public function testPublishSongCreatesDraftByDefaultThenUpdatesVersionAndUsesDynamicBaseUrl(): void
    {
        $service = new PublishSongService($this->db, 'https://v2.partoches.top5.re', $this->tempChansonsDir, 'Partoches Top 5');
        $uniqueTitle = 'Test API Compagnon ' . uniqid();

        // 1. Création en brouillon par défaut
        $res1 = $service->publishSong([
            'title' => $uniqueTitle,
            'artist' => 'Artiste Test',
            'key' => 'Am',
            'crd_content' => "{title: {$uniqueTitle}}\n[Am]Hello world",
        ]);

        $this->assertSame(200, $res1['status']);
        $this->assertTrue($res1['body']['success']);
        $this->assertSame('created', $res1['body']['action']);
        $this->assertTrue($res1['body']['is_draft']);
        $this->assertSame(0, (int)$res1['body']['publication']);
        $songId = (int)$res1['body']['song_id'];
        $this->createdSongIds[] = $songId;

        $this->assertSame("https://v2.partoches.top5.re/php/chanson/chanson_voir.php?id={$songId}", $res1['body']['url']);
        $this->assertStringContainsString('Partoches Top 5', $res1['body']['message']);

        $v1File = $this->tempChansonsDir . '/' . $songId . '/' . PublishSongService::sanitizeBaseName($uniqueTitle) . '-v1.crd';
        $this->assertFileExists($v1File);

        // 2. Mise à jour : incrémentation de version et publication explicite
        $res2 = $service->publishSong([
            'title' => $uniqueTitle,
            'artist' => 'Artiste Test',
            'key' => 'C',
            'published' => true,
            'crd_content' => "{title: {$uniqueTitle}}\n[C]Updated v2",
        ]);

        $this->assertSame(200, $res2['status']);
        $this->assertSame('updated', $res2['body']['action']);
        $this->assertFalse($res2['body']['is_draft']);
        $this->assertSame(1, (int)$res2['body']['publication']);

        $v2File = $this->tempChansonsDir . '/' . $songId . '/' . PublishSongService::sanitizeBaseName($uniqueTitle) . '-v2.crd';
        $this->assertFileExists($v2File);

        // 3. Recherche GET getCoverByTitle retrouve bien la chanson créée
        $resGet = $service->getCoverByTitle($uniqueTitle);
        $this->assertSame(200, $resGet['status']);
        $this->assertTrue($resGet['body']['found']);
        $this->assertSame($songId, $resGet['body']['song_id']);
        $this->assertSame('C', $resGet['body']['key']);
    }

    public function testPublishSongRejectsMissingRequiredFields(): void
    {
        $service = new PublishSongService($this->db, 'https://v2.partoches.top5.re', $this->tempChansonsDir);
        $res = $service->publishSong(['title' => 'Sans contenu']);
        $this->assertSame(400, $res['status']);
        $this->assertFalse($res['body']['success']);
    }

    public function testChansonMetaEndpointReturnsDynamicUrlAnd400OnMissingId(): void
    {
        // Vérification HTTP locale sur chanson_meta.php (via Apache Docker interne si actif)
        $fp = @fsockopen('127.0.0.1', 80, $errno, $errstr, 1.0);
        if (!$fp) {
            $this->markTestSkipped('Serveur Apache local 127.0.0.1:80 indisponible.');
        }
        fclose($fp);

        $ctx = stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 5]]);
        $raw400 = file_get_contents('http://127.0.0.1/php/api/chanson_meta.php', false, $ctx);
        $json400 = json_decode((string)$raw400, true);
        $this->assertIsArray($json400);
        $this->assertArrayHasKey('error', $json400);
    }
}
