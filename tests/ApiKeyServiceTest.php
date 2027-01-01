<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/public/autoload.php';
require_once __DIR__ . '/../src/public/php/lib/configMysql.php';
require_once __DIR__ . '/../src/public/php/api/ApiKeyRepository.php';
require_once __DIR__ . '/../src/public/php/api/ApiKeyService.php';
require_once __DIR__ . '/../src/public/php/api/ApiAuthService.php';

class ApiKeyServiceTest extends TestCase
{
    private mysqli $db;
    private array $createdKeyIds = [];
    private array $sessionBackup = [];

    protected function setUp(): void
    {
        global $mysqli;
        $this->db = $_SESSION['mysql'] ?? $mysqli;
        $this->sessionBackup = $_SESSION;
        ApiKeyRepository::ensureSchema($this->db);
    }

    protected function tearDown(): void
    {
        foreach ($this->createdKeyIds as $id) {
            ApiKeyRepository::delete($this->db, (int)$id);
        }
        $this->createdKeyIds = [];
        $_SESSION = $this->sessionBackup;
    }

    public function testCreateKeyFormatHashNeverExposedAndUsageTracked(): void
    {
        $res = ApiKeyService::createKey(
            $this->db,
            'Test Homelab ' . uniqid(),
            ['catalog:read', 'songs:write', 'invalid:scope'],
            1,
            date('Y-m-d H:i:s', strtotime('+7 days'))
        );

        $this->assertTrue($res['ok']);
        $this->assertSame(201, $res['status']);
        $rawKey = $res['raw_key'];
        $this->assertMatchesRegularExpression('/^ptk_[a-f0-9]{8}_[a-f0-9]{48}$/', $rawKey);

        $keyId = (int)$res['key']['id'];
        $this->createdKeyIds[] = $keyId;

        $this->assertSame(['catalog:read', 'songs:write'], $res['key']['scopes']);
        $this->assertArrayNotHasKey('key_hash', $res['key']);
        $this->assertSame('active', $res['key']['status']);

        // listKeys() ne doit jamais exposer key_hash
        $listed = ApiKeyService::listKeys($this->db);
        $found = null;
        foreach ($listed as $row) {
            $this->assertArrayNotHasKey('key_hash', $row);
            if ((int)$row['id'] === $keyId) {
                $found = $row;
            }
        }
        $this->assertNotNull($found);

        // Authentification valide + incrément usage_count
        $auth = ApiAuthService::authenticate($this->db, $rawKey, '127.0.0.1', true);
        $this->assertNotNull($auth);
        $this->assertSame($keyId, $auth['key_id']);
        $this->assertSame(['catalog:read', 'songs:write'], $auth['scopes']);
        $this->assertTrue(ApiAuthService::hasScope($auth, 'catalog:read'));
        $this->assertFalse(ApiAuthService::hasScope($auth, 'songs:delete'));

        $afterRow = ApiKeyRepository::findById($this->db, $keyId);
        $this->assertSame(1, $afterRow['usage_count']);
        $this->assertSame('127.0.0.1', $afterRow['last_used_ip']);

        // Clé altérée refusée
        $tampered = substr($rawKey, 0, -2) . (str_ends_with($rawKey, '00') ? '11' : '00');
        $this->assertNull(ApiAuthService::authenticate($this->db, $tampered, '127.0.0.1', true));

        // Désactivation puis réactivation
        $toggleOff = ApiKeyService::toggleKey($this->db, $keyId, false);
        $this->assertTrue($toggleOff['ok']);
        $this->assertSame('revoked', $toggleOff['key']['status']);
        $this->assertNull(ApiAuthService::authenticate($this->db, $rawKey, '127.0.0.1', true));

        $toggleOn = ApiKeyService::toggleKey($this->db, $keyId, true);
        $this->assertTrue($toggleOn['ok']);
        $this->assertNotNull(ApiAuthService::authenticate($this->db, $rawKey, '127.0.0.1', true));

        // Suppression définitive
        $del = ApiKeyService::deleteKey($this->db, $keyId);
        $this->assertTrue($del['ok']);
        $this->assertNull(ApiAuthService::authenticate($this->db, $rawKey, '127.0.0.1', true));
        $this->createdKeyIds = array_values(array_filter($this->createdKeyIds, static fn($id) => (int)$id !== $keyId));
    }

    public function testExpiredKeyIsRejected(): void
    {
        $generated = ApiKeyService::generateRawKey();
        $expiredAt = date('Y-m-d H:i:s', time() - 3600);
        $id = ApiKeyRepository::create(
            $this->db,
            'Clé expirée test',
            $generated['prefix'],
            $generated['key_hash'],
            ['catalog:read'],
            1,
            $expiredAt
        );
        $this->createdKeyIds[] = $id;

        $this->assertNull(ApiAuthService::authenticate($this->db, $generated['raw_key'], '127.0.0.1', true));
        $row = ApiKeyService::formatPublicRow(ApiKeyRepository::findById($this->db, $id));
        $this->assertTrue($row['is_expired']);
        $this->assertSame('expired', $row['status']);
    }

    public function testValidationRejectsInvalidInputs(): void
    {
        $shortName = ApiKeyService::createKey($this->db, 'A', ['catalog:read'], 1);
        $this->assertFalse($shortName['ok']);
        $this->assertSame(400, $shortName['status']);

        $noScope = ApiKeyService::createKey($this->db, 'Sans scope', ['inconnu:xyz'], 1);
        $this->assertFalse($noScope['ok']);
        $this->assertSame(400, $noScope['status']);

        $pastDate = ApiKeyService::createKey($this->db, 'Passé', ['catalog:read'], 1, '2020-01-01 00:00:00');
        $this->assertFalse($pastDate['ok']);
        $this->assertSame(400, $pastDate['status']);
    }

    public function testPresetsAndCanManageApiKeysAuthorization(): void
    {
        $this->assertSame(['catalog:read'], ApiKeyService::PRESETS['readonly']['scopes']);
        $this->assertNotContains('songs:delete', ApiKeyService::PRESETS['editor']['scopes']);
        $this->assertContains('songs:delete', ApiKeyService::PRESETS['admin']['scopes']);
        $this->assertCount(8, ApiKeyService::SCOPES);

        // Super-admin par privilège 3
        $_SESSION['privilege'] = 3;
        $_SESSION['user'] = 'boss';
        $_SESSION['loginParam'] = 'admin';
        $this->assertTrue(ApiKeyService::canManageApiKeys());

        // Super-admin par loginParam même si privilege == 2 (aligné sur menu.php:98)
        $_SESSION['privilege'] = 2;
        $_SESSION['user'] = 'admin';
        $_SESSION['loginParam'] = 'admin';
        $this->assertTrue(ApiKeyService::canManageApiKeys());

        // Éditeur ordinaire refusé
        $_SESSION['privilege'] = 2;
        $_SESSION['user'] = 'editeur_lambda';
        $_SESSION['loginParam'] = 'admin';
        $this->assertFalse(ApiKeyService::canManageApiKeys());

        // Invité refusé
        $_SESSION['privilege'] = 0;
        $_SESSION['user'] = 'invite';
        $_SESSION['loginParam'] = 'invite';
        $this->assertFalse(ApiKeyService::canManageApiKeys());
    }

    public function testExtractRawKeyFromBearerAndXApiKeyHeaders(): void
    {
        $key = 'ptk_12345678_' . str_repeat('a', 48);
        $this->assertSame($key, ApiAuthService::extractRawKeyFromServer(['HTTP_AUTHORIZATION' => 'Bearer ' . $key], []));
        $this->assertSame($key, ApiAuthService::extractRawKeyFromServer(['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer ' . $key], []));
        $this->assertSame($key, ApiAuthService::extractRawKeyFromServer([], ['Authorization' => 'Bearer ' . $key]));
        $this->assertSame($key, ApiAuthService::extractRawKeyFromServer(['HTTP_X_API_KEY' => $key], []));
        $this->assertSame($key, ApiAuthService::extractRawKeyFromServer([], ['x-api-key' => $key]));
        $this->assertNull(ApiAuthService::extractRawKeyFromServer([], []));
    }
}
