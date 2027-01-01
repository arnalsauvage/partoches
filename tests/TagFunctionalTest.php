<?php
use PHPUnit\Framework\TestCase;

if (!defined('PHPUNIT_RUNNING')) {
    define('PHPUNIT_RUNNING', true);
}
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

require_once __DIR__ . '/../src/autoload.php';
require_once __DIR__ . '/../src/public/php/tag/TagRepository.php';
require_once __DIR__ . '/../src/public/php/tag/TagService.php';

class TagFunctionalTest extends TestCase
{
    private string $baseUrl = 'http://127.0.0.1';
    private string $cookieFile = '';
    private array $createdTagIds = [];
    private array $createdChansonIds = [];

    protected function setUp(): void
    {
        $this->cookieFile = sys_get_temp_dir() . '/tag_func_cookie_' . uniqid() . '.txt';
    }

    protected function tearDown(): void
    {
        if ($this->cookieFile !== '' && file_exists($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
        $db = $_SESSION['mysql'] ?? null;
        if ($db instanceof mysqli) {
            foreach ($this->createdChansonIds as $cid) {
                $db->query("DELETE FROM lienchansontag WHERE id_chanson = " . (int)$cid);
                $db->query("DELETE FROM chanson WHERE id = " . (int)$cid);
            }
            foreach ($this->createdTagIds as $tid) {
                $db->query("DELETE FROM tag WHERE id = " . (int)$tid);
            }
        }
        $this->createdChansonIds = [];
        $this->createdTagIds = [];
    }

    private function request(string $path, string $method = 'GET', array $postData = [], bool $followRedirects = true): array
    {
        $url = $this->baseUrl . $path;
        $ch = curl_init($url);

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, $followRedirects);
        curl_setopt($ch, CURLOPT_COOKIEJAR, $this->cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $this->cookieFile);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        }

        $body = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false) {
            $this->markTestSkipped("Serveur local inaccessible ($url) : $error");
        }

        return [
            'status' => $httpCode,
            'body'   => (string)$body,
        ];
    }

    private function createTempPublishedSong(string $nom): int
    {
        $c = new Chanson();
        $c->setNom($nom);
        $c->setInterprete('Artiste Func');
        $c->setAnnee(2026);
        $c->setIdUser(1);
        $c->setTempo(124);
        $c->setMesure('4/4');
        $c->setPulsation('binaire');
        $c->setTonalite('C');
        $c->setPublication(1);
        $id = (int)$c->save();
        $this->assertGreaterThan(0, $id);
        $this->createdChansonIds[] = $id;
        return $id;
    }

    public function testGuestCanBrowseTagsAndCannotMutate(): void
    {
        $resTags = $this->request('/php/tag/tag_liste.php');
        $this->assertSame(200, $resTags['status']);
        foreach (['Style', 'Thème', 'Sélection', 'bossa', 'cœurs brisés', 'bestof2026'] as $needle) {
            $this->assertStringContainsString($needle, $resTags['body']);
        }
        $this->assertStringNotContainsString('id="form-admin-create-tag"', $resTags['body']);
        $this->assertStringNotContainsString('btn-edit-tag', $resTags['body']);

        $resPl = $this->request('/php/playlist/playlist_liste.php');
        $this->assertSame(200, $resPl['status']);
        $this->assertStringContainsString('tag-explorer-bar', $resPl['body']);
        $this->assertStringContainsString('playlist_voir.php?tag=bossa', $resPl['body']);

        $resCh = $this->request('/php/chanson/chanson_liste.php?razFiltres=1');
        $this->assertSame(200, $resCh['status']);
        $this->assertStringContainsString('../tag/tag_liste.php', $resCh['body']);

        $resAjax = $this->request('/php/tag/tag_ajax.php', 'POST', [
            'action'    => 'create',
            'nom'       => 'InterditInv',
            'categorie' => 'Style',
            'couleur'   => 'ciel',
        ]);
        $this->assertSame(403, $resAjax['status']);
        $payload = json_decode($resAjax['body'], true);
        $this->assertIsArray($payload);
        $this->assertFalse($payload['ok']);
    }

    public function testAdminFullTagHttpLifecycle(): void
    {
        $suffix = substr((string)time(), -6) . mt_rand(10, 99);
        $tagName = "FuncTag_$suffix";
        $tagRenamed = "FuncRen_$suffix";
        $songName = "FuncSong_$suffix";

        // 1. Connexion Admin
        $resLogin = $this->request('/php/navigation/login.php', 'POST', [
            'user' => 'admin',
            'pass' => 'kazoo',
        ]);
        $this->assertSame(200, $resLogin['status']);

        // 2. Chanson temporaire publiée
        $songId = $this->createTempPublishedSong($songName);

        // 3. Création tag via AJAX (couleur pastel pêche, catégorie Sélection)
        $resCreate = $this->request('/php/tag/tag_ajax.php', 'POST', [
            'action'    => 'create',
            'nom'       => $tagName,
            'categorie' => 'Sélection',
            'couleur'   => 'peche',
        ]);
        $this->assertSame(201, $resCreate['status']);
        $created = json_decode($resCreate['body'], true);
        $this->assertTrue($created['ok'] ?? false);
        $tagId = (int)$created['tag']['id'];
        $oldSlug = (string)$created['tag']['slug'];
        $this->createdTagIds[] = $tagId;

        // 4. Attachement du tag à la chanson
        $resAttach = $this->request('/php/tag/tag_ajax.php', 'POST', [
            'action'     => 'attach',
            'id_chanson' => $songId,
            'id_tag'     => $tagId,
        ]);
        $this->assertSame(200, $resAttach['status']);
        $this->assertTrue((json_decode($resAttach['body'], true))['ok'] ?? false);

        // 5. Fiche chanson affiche le tag pastel + contrôles éditeur + lien playlist auto
        $resVoir = $this->request('/php/chanson/chanson_voir.php?id=' . $songId);
        $this->assertSame(200, $resVoir['status']);
        $this->assertStringContainsString('tag-color-peche', $resVoir['body']);
        $this->assertStringContainsString($tagName, $resVoir['body']);
        $this->assertStringContainsString('id="btn-open-tag-picker"', $resVoir['body']);
        $this->assertStringContainsString('tag-pill-remove', $resVoir['body']);
        $this->assertStringContainsString('playlist_voir.php?tag=' . urlencode($oldSlug), $resVoir['body']);

        // 6. Vue playlist automatique du tag avec tri BPM
        $resAuto = $this->request('/php/playlist/playlist_voir.php?tag=' . urlencode($oldSlug) . '&tri=bpm');
        $this->assertSame(200, $resAuto['status']);
        $this->assertStringContainsString('Playlist automatique', $resAuto['body']);
        $this->assertStringContainsString($songName, $resAuto['body']);

        // 7. Renommage Admin + changement catégorie (Style) + couleur pastel menthe
        $resUpdate = $this->request('/php/tag/tag_ajax.php', 'POST', [
            'action'    => 'update',
            'id'        => $tagId,
            'nom'       => $tagRenamed,
            'categorie' => 'Style',
            'couleur'   => 'menthe',
        ]);
        $this->assertSame(200, $resUpdate['status']);
        $updated = json_decode($resUpdate['body'], true);
        $this->assertTrue($updated['ok'] ?? false);
        $newSlug = (string)$updated['tag']['slug'];
        $this->assertNotSame($oldSlug, $newSlug);

        // 8. Ancien slug -> 404, nouveau slug -> 200 avec la chanson
        $resOldSlug = $this->request('/php/playlist/playlist_voir.php?tag=' . urlencode($oldSlug));
        $this->assertSame(404, $resOldSlug['status']);

        $resNewSlug = $this->request('/php/playlist/playlist_voir.php?tag=' . urlencode($newSlug));
        $this->assertSame(200, $resNewSlug['status']);
        $this->assertStringContainsString($tagRenamed, $resNewSlug['body']);
        $this->assertStringContainsString($songName, $resNewSlug['body']);

        // 9. Détachement & suppression
        $resDetach = $this->request('/php/tag/tag_ajax.php', 'POST', [
            'action'     => 'detach',
            'id_chanson' => $songId,
            'id_tag'     => $tagId,
        ]);
        $this->assertSame(200, $resDetach['status']);

        $resDelete = $this->request('/php/tag/tag_ajax.php', 'POST', [
            'action' => 'delete',
            'id'     => $tagId,
        ]);
        $this->assertSame(200, $resDelete['status']);
        $this->createdTagIds = array_values(array_diff($this->createdTagIds, [$tagId]));
    }
}
