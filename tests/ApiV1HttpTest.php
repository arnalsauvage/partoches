<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/public/autoload.php';
require_once __DIR__ . '/../src/public/php/lib/configMysql.php';
require_once __DIR__ . '/../src/public/php/api/ApiKeyRepository.php';
require_once __DIR__ . '/../src/public/php/api/ApiKeyService.php';

class ApiV1HttpTest extends TestCase
{
    private mysqli $db;
    private array $createdKeyIds = [];

    protected function setUp(): void
    {
        global $mysqli;
        $this->db = $_SESSION['mysql'] ?? $mysqli;
        ApiKeyRepository::ensureSchema($this->db);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdKeyIds as $id) {
            ApiKeyRepository::delete($this->db, (int)$id);
        }
        $this->createdKeyIds = [];
    }

    private function httpRequest(string $url, array $headers = []): array
    {
        $headerLines = implode("\r\n", $headers);
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'header'        => $headerLines,
                'ignore_errors' => true,
                'timeout'       => 5,
            ],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $respHeaders = $http_response_header ?? [];
        $status = 0;
        if (!empty($respHeaders[0]) && preg_match('/HTTP\/\S+\s+(\d+)/', $respHeaders[0], $m)) {
            $status = (int)$m[1];
        }
        return [
            'status'  => $status,
            'headers' => $respHeaders,
            'body'    => (string)$body,
        ];
    }

    private function ensureLocalApacheAvailable(): void
    {
        $fp = @fsockopen('127.0.0.1', 80, $errno, $errstr, 1.0);
        if (!$fp) {
            $this->markTestSkipped('Serveur Apache local 127.0.0.1:80 indisponible.');
        }
        fclose($fp);
    }

    public function testHtaccessRoutingAuthHeadersAndStatelessResponses(): void
    {
        $this->ensureLocalApacheAvailable();

        // 1. OpenAPI public sans PHPSESSID
        $openApi = $this->httpRequest('http://127.0.0.1/api/v1/openapi.json');
        $this->assertSame(200, $openApi['status'], 'Réponse OpenAPI brute : ' . $openApi['body']);
        $decodedOpenApi = json_decode($openApi['body'], true);
        $this->assertSame('3.1.0', $decodedOpenApi['openapi'] ?? null);
        $this->assertHeaderContains($openApi['headers'], 'Cache-Control', 'public');
        $this->assertNoSessionCookie($openApi['headers']);

        // 1b. Ping non authentifié : 401 avec Cache-Control no-store (jamais public)
        $pingUnauth = $this->httpRequest('http://127.0.0.1/api/v1/ping');
        $this->assertSame(401, $pingUnauth['status']);
        $this->assertHeaderContains($pingUnauth['headers'], 'Cache-Control', 'no-store');
        $this->assertHeaderNotContains($pingUnauth['headers'], 'Cache-Control', 'public');
        $this->assertNoSessionCookie($pingUnauth['headers']);

        // 2. Clé créée en BDD : Bearer et X-API-Key transmis correctement via Apache
        $created = ApiKeyService::createKey($this->db, 'HTTP Test ' . uniqid(), ['catalog:read'], 1);
        $keyId = (int)$created['key']['id'];
        $rawKey = (string)$created['raw_key'];
        $this->createdKeyIds[] = $keyId;

        $pingBearer = $this->httpRequest('http://127.0.0.1/api/v1/ping', ['Authorization: Bearer ' . $rawKey]);
        $this->assertSame(200, $pingBearer['status'], 'Réponse ping Bearer : ' . $pingBearer['body']);
        $this->assertHeaderContains($pingBearer['headers'], 'Cache-Control', 'no-store');
        $this->assertHeaderNotContains($pingBearer['headers'], 'Cache-Control', 'public');
        $this->assertNoSessionCookie($pingBearer['headers']);

        $pingXKey = $this->httpRequest('http://127.0.0.1/api/v1/ping', ['X-API-Key: ' . $rawKey]);
        $this->assertSame(200, $pingXKey['status'], 'Réponse ping X-API-Key : ' . $pingXKey['body']);
        $this->assertNoSessionCookie($pingXKey['headers']);

        // 3. Transition douce publish_song.php : clé ptk_* valide acceptée, révoquée refusée sans fallback
        $legacyOk = $this->httpRequest('http://127.0.0.1/api/publish_song.php?title=__inexistant_http_test__', [
            'Authorization: Bearer ' . $rawKey,
        ]);
        $this->assertSame(200, $legacyOk['status'], 'Réponse publish_song ptk_* : ' . $legacyOk['body']);
        $this->assertNoSessionCookie($legacyOk['headers']);

        ApiKeyService::toggleKey($this->db, $keyId, false);
        $legacyRevoked = $this->httpRequest('http://127.0.0.1/api/publish_song.php?title=__inexistant_http_test__', [
            'Authorization: Bearer ' . $rawKey,
        ]);
        $this->assertSame(401, $legacyRevoked['status'], 'Clé ptk_* révoquée doit retourner 401 sur publish_song.php');
        $this->assertNoSessionCookie($legacyRevoked['headers']);
    }

    private function assertNoSessionCookie(array $headers): void
    {
        foreach ($headers as $header) {
            if (stripos($header, 'Set-Cookie:') === 0) {
                $this->assertStringNotContainsStringIgnoringCase('PHPSESSID', $header, 'Réponse API stateless ne doit pas émettre PHPSESSID');
            }
        }
    }

    private function findHeaderValues(array $headers, string $name): array
    {
        $values = [];
        $prefix = strtolower($name) . ':';
        foreach ($headers as $header) {
            if (str_starts_with(strtolower($header), $prefix)) {
                $values[] = trim(substr($header, strlen($prefix)));
            }
        }
        return $values;
    }

    private function assertHeaderContains(array $headers, string $name, string $needle): void
    {
        $values = $this->findHeaderValues($headers, $name);
        $this->assertNotEmpty($values, "En-tête {$name} absent. En-têtes reçus : " . implode(' | ', $headers));
        $combined = implode(', ', $values);
        $this->assertStringContainsStringIgnoringCase($needle, $combined, "En-tête {$name} = '{$combined}' ne contient pas '{$needle}'");
    }

    private function assertHeaderNotContains(array $headers, string $name, string $needle): void
    {
        $combined = implode(', ', $this->findHeaderValues($headers, $name));
        $this->assertStringNotContainsStringIgnoringCase($needle, $combined, "En-tête {$name} = '{$combined}' ne doit pas contenir '{$needle}'");
    }
}
