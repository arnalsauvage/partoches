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
require_once __DIR__ . '/../src/public/php/playlist/playlist.php';

class TagServiceTest extends TestCase
{
    private array $backupSession = [];
    private array $createdTagIds = [];
    private array $createdChansonIds = [];
    private array $createdPlaylistIds = [];

    protected function setUp(): void
    {
        $this->backupSession = $_SESSION ?? [];
        $_SESSION['privilege'] = $GLOBALS['PRIVILEGE_ADMIN'] ?? 3;
        $_SESSION['id'] = 1;
    }

    protected function tearDown(): void
    {
        $db = $_SESSION['mysql'] ?? null;
        if ($db instanceof mysqli) {
            foreach ($this->createdPlaylistIds as $pid) {
                $db->query("DELETE FROM playlist WHERE id = " . (int)$pid);
            }
            foreach ($this->createdChansonIds as $cid) {
                $db->query("DELETE FROM lienchansontag WHERE id_chanson = " . (int)$cid);
                $db->query("DELETE FROM chanson WHERE id = " . (int)$cid);
            }
            foreach ($this->createdTagIds as $tid) {
                $db->query("DELETE FROM tag WHERE id = " . (int)$tid);
            }
        }
        $this->createdPlaylistIds = [];
        $this->createdChansonIds = [];
        $this->createdTagIds = [];
        $_SESSION = $this->backupSession;
    }

    private function createTempChanson(string $nom, int $publication = 1): int
    {
        $c = new Chanson();
        $c->setNom($nom);
        $c->setInterprete('Artiste Tag Test');
        $c->setAnnee(2026);
        $c->setIdUser(1);
        $c->setTempo(110);
        $c->setMesure('4/4');
        $c->setPulsation('binaire');
        $c->setTonalite('C');
        $c->setPublication($publication);
        $id = (int)$c->save();
        $this->assertGreaterThan(0, $id);
        $this->createdChansonIds[] = $id;
        return $id;
    }

    public function testSlugifyHandlesAccentsLigaturesAndCase(): void
    {
        $this->assertSame('ecolo', TagService::slugify('Écolo'));
        $this->assertSame('ecolo', TagService::slugify('  ecolo  '));
        $this->assertSame('coeurs-brises', TagService::slugify('Cœurs brisés'));
        $this->assertSame('chanson-francaise', TagService::slugify('Chanson Française'));
        $this->assertSame('bestof2026', TagService::slugify('BestOf2026'));
        $this->assertSame('rock-n-roll', TagService::slugify("Rock'n'Roll !"));
        $this->assertSame('', TagService::slugify('   ***   '));
    }

    public function testMigration007IsIdempotentAndPreinstallsNineTags(): void
    {
        $db = $_SESSION['mysql'];
        $migFile = __DIR__ . '/../src/data/database/migrations/007_create_tags_tables.sql';
        $this->assertFileExists($migFile);
        $sql = file_get_contents($migFile);
        $this->assertNotFalse($sql);

        // Exécution idempotente (deux fois de suite ne doit générer aucune erreur)
        for ($i = 0; $i < 2; $i++) {
            $this->assertTrue($db->multi_query($sql), 'Migration 007 doit être idempotente : ' . $db->error);
            do {
                if ($res = $db->store_result()) {
                    $res->free();
                }
            } while ($db->more_results() && $db->next_result());
        }

        $expected = [
            'bossa'             => ['Style', 'menthe'],
            'rock'              => ['Style', 'corail'],
            'slow'              => ['Style', 'lavande'],
            'coeurs-brises'     => ['Thème', 'rose'],
            'queer'             => ['Thème', 'lilas'],
            'engage'            => ['Thème', 'peche'],
            'ecolo'             => ['Thème', 'pistache'],
            'chanson-francaise' => ['Thème', 'ciel'],
            'bestof2026'        => ['Sélection', 'citron'],
        ];

        foreach ($expected as $slug => [$cat, $color]) {
            $row = TagRepository::findBySlug($slug);
            $this->assertNotNull($row, "Tag pré-installé manquant : $slug");
            $this->assertSame($cat, $row['categorie']);
            $this->assertSame($color, $row['couleur']);
        }
    }

    public function testEnsureSchemaIsIdempotent(): void
    {
        TagRepository::resetSchemaCache();
        $this->assertTrue(TagRepository::ensureSchema());
        $this->assertTrue(TagRepository::ensureSchema());

        $expectedSlugs = [
            'bossa', 'rock', 'slow',
            'coeurs-brises', 'queer', 'engage', 'ecolo', 'chanson-francaise',
            'bestof2026',
        ];
        foreach ($expectedSlugs as $slug) {
            $this->assertNotNull(TagRepository::findBySlug($slug), "Tag manquant après ensureSchema() : $slug");
        }
        $db = $_SESSION['mysql'];
        $res = $db->query("SELECT slug, COUNT(*) AS nb FROM tag GROUP BY slug HAVING nb > 1");
        $this->assertSame(0, $res ? $res->num_rows : -1, 'Aucun doublon de slug ne doit exister.');
    }

    public function testCreateUpdateCollisionAndDeleteTag(): void
    {
        $suffix = (string)time() . mt_rand(10, 99);
        $nomA = 'TagTestA ' . $suffix;
        $nomB = 'TagTestB ' . $suffix;

        $resA = TagService::createTag($nomA, 'Style', 'menthe');
        $this->assertTrue($resA['ok']);
        $this->assertSame(201, $resA['status']);
        $idA = (int)$resA['tag']['id'];
        $this->createdTagIds[] = $idA;

        // Doublon accentué/majuscule détecté par slug
        $dup = TagService::createTag(strtoupper($nomA), 'Thème', 'rose');
        $this->assertFalse($dup['ok']);
        $this->assertSame(409, $dup['status']);

        // Création avec réutilisation
        $reuse = TagService::createTag($nomA, 'Thème', 'rose', true);
        $this->assertTrue($reuse['ok']);
        $this->assertFalse($reuse['created']);
        $this->assertSame($idA, (int)$reuse['tag']['id']);

        $resB = TagService::createTag($nomB, 'Thème', 'ciel');
        $this->assertTrue($resB['ok']);
        $idB = (int)$resB['tag']['id'];
        $this->createdTagIds[] = $idB;

        // Collision de renommage vers le slug d'un autre tag
        $collision = TagService::updateTag($idB, $nomA, 'Sélection', 'citron');
        $this->assertFalse($collision['ok']);
        $this->assertSame(409, $collision['status']);

        // Renommage + changement catégorie/couleur OK
        $newName = 'Été ' . $suffix;
        $updated = TagService::updateTag($idA, $newName, 'Sélection', 'citron');
        $this->assertTrue($updated['ok']);
        $this->assertSame($newName, $updated['tag']['nom']);
        $this->assertSame('ete-' . $suffix, $updated['tag']['slug']);
        $this->assertSame('Sélection', $updated['tag']['categorie']);
        $this->assertSame('citron', $updated['tag']['couleur']);

        // Suppression OK
        $deleted = TagService::deleteTag($idA);
        $this->assertTrue($deleted['ok']);
        $this->assertNull(TagRepository::findById($idA));
    }

    public function testAttachDetachMultiTagsAndSongDeleteCleanup(): void
    {
        $suffix = (string)time() . mt_rand(10, 99);
        $t1 = TagService::createTag('Alpha ' . $suffix, 'Style', 'ciel');
        $t2 = TagService::createTag('Beta ' . $suffix, 'Thème', 'rose');
        $idT1 = (int)$t1['tag']['id'];
        $idT2 = (int)$t2['tag']['id'];
        $this->createdTagIds[] = $idT1;
        $this->createdTagIds[] = $idT2;

        $songId = $this->createTempChanson('Chanson MultiTag ' . $suffix, 1);

        // Pose de 2 tags + pose en double idempotente
        $this->assertTrue(TagService::attachTag($songId, $idT1)['ok']);
        $this->assertTrue(TagService::attachTag($songId, $idT1)['ok']);
        $this->assertTrue(TagService::attachTag($songId, $idT2)['ok']);

        $attached = TagRepository::findByChanson($songId);
        $this->assertCount(2, $attached);

        $availableIds = array_column(TagRepository::findAvailableForChanson($songId), 'id');
        $this->assertNotContains($idT1, $availableIds);
        $this->assertNotContains($idT2, $availableIds);

        // Détachement d'un tag
        $this->assertTrue(TagService::detachTag($songId, $idT1)['ok']);
        $attachedAfter = TagRepository::findByChanson($songId);
        $this->assertCount(1, $attachedAfter);
        $this->assertSame($idT2, (int)$attachedAfter[0]['id']);

        // La suppression de la chanson purge lienchansontag
        $song = Chanson::load($songId);
        $song->delete();
        $this->assertSame(0, TagRepository::countChansonsByTag($idT2, false));
    }

    public function testAjaxPrivilegesStrictSeparationEditorVsAdmin(): void
    {
        $suffix = (string)time() . mt_rand(10, 99);
        $tagRes = TagService::createTag('PrivTest ' . $suffix, 'Style', 'corail');
        $tagId = (int)$tagRes['tag']['id'];
        $this->createdTagIds[] = $tagId;
        $songId = $this->createTempChanson('Song PrivTest ' . $suffix, 1);

        $_SESSION['loginParam'] = 'admin';

        // Invité (0) et Membre (1) : 403 sur toutes les mutations
        foreach ([0, 1] as $priv) {
            $_SESSION['privilege'] = $priv;
            $_SESSION['user'] = ($priv === 0) ? 'invite' : 'membre_lambda';
            $this->assertSame(403, TagService::handleAjaxRequest(['action' => 'attach', 'id_chanson' => $songId, 'id_tag' => $tagId], 'POST')['status']);
            $this->assertSame(403, TagService::handleAjaxRequest(['action' => 'detach', 'id_chanson' => $songId, 'id_tag' => $tagId], 'POST')['status']);
            $this->assertSame(403, TagService::handleAjaxRequest(['action' => 'create', 'nom' => 'NoWay ' . $priv . $suffix], 'POST')['status']);
            $this->assertSame(403, TagService::handleAjaxRequest(['action' => 'update', 'id' => $tagId, 'nom' => 'NoWay'], 'POST')['status']);
            $this->assertSame(403, TagService::handleAjaxRequest(['action' => 'delete', 'id' => $tagId], 'POST')['status']);
            // Lecture list publique OK
            $this->assertSame(200, TagService::handleAjaxRequest(['action' => 'list'], 'GET')['status']);
        }

        // Éditeur ordinaire (2, user != loginParam) : 200 sur attach/detach/create, MAIS 403 sur update/delete
        $_SESSION['privilege'] = $GLOBALS['PRIVILEGE_EDITEUR'] ?? 2;
        $_SESSION['user'] = 'editeur_lambda';
        $this->assertSame(200, TagService::handleAjaxRequest(['action' => 'attach', 'id_chanson' => $songId, 'id_tag' => $tagId], 'POST')['status']);
        $this->assertSame(200, TagService::handleAjaxRequest(['action' => 'detach', 'id_chanson' => $songId, 'id_tag' => $tagId], 'POST')['status']);
        $editCreate = TagService::handleAjaxRequest([
            'action' => 'create',
            'nom' => 'EditCreated ' . $suffix,
            'categorie' => 'Thème',
            'couleur' => 'lavande',
            'id_chanson' => $songId,
        ], 'POST');
        $this->assertSame(201, $editCreate['status']);
        $this->assertTrue($editCreate['payload']['attached']);
        $editCreatedId = (int)$editCreate['payload']['tag']['id'];
        $this->createdTagIds[] = $editCreatedId;

        $this->assertSame(403, TagService::handleAjaxRequest(['action' => 'update', 'id' => $tagId, 'nom' => 'Forbidden'], 'POST')['status']);
        $this->assertSame(403, TagService::handleAjaxRequest(['action' => 'delete', 'id' => $tagId], 'POST')['status']);

        // Compte super-admin configuré (`loginParam`, même avec privilege = 2, aligné sur menu.php:98) : 200 sur update
        $_SESSION['privilege'] = $GLOBALS['PRIVILEGE_EDITEUR'] ?? 2;
        $_SESSION['user'] = 'admin';
        $this->assertSame(200, TagService::handleAjaxRequest([
            'action' => 'update',
            'id' => $tagId,
            'nom' => 'LoginParamRenamed ' . $suffix,
            'categorie' => 'Sélection',
            'couleur' => 'ciel',
        ], 'POST')['status']);

        // Admin (3) : 200 sur update et delete
        $_SESSION['privilege'] = $GLOBALS['PRIVILEGE_ADMIN'] ?? 3;
        $_SESSION['user'] = 'autre_admin';
        $this->assertSame(200, TagService::handleAjaxRequest([
            'action' => 'update',
            'id' => $tagId,
            'nom' => 'AdminRenamed ' . $suffix,
            'categorie' => 'Sélection',
            'couleur' => 'pistache',
        ], 'POST')['status']);
        $this->assertSame(200, TagService::handleAjaxRequest(['action' => 'delete', 'id' => $tagId], 'POST')['status']);

        // Méthode GET refusée sur mutation
        $this->assertSame(405, TagService::handleAjaxRequest(['action' => 'attach', 'id_chanson' => $songId, 'id_tag' => $editCreatedId], 'GET')['status']);
    }

    public function testTagPlaylistViewRespectsPublicationAndDynamicPlaylistFilter(): void
    {
        $suffix = (string)time() . mt_rand(10, 99);
        $tagRes = TagService::createTag('ViewTag ' . $suffix, 'Style', 'sable');
        $tagId = (int)$tagRes['tag']['id'];
        $slug = $tagRes['tag']['slug'];
        $this->createdTagIds[] = $tagId;

        $pubId = $this->createTempChanson('AAA Publiée ' . $suffix, 1);
        $draftId = $this->createTempChanson('BBB Brouillon ' . $suffix, 0);

        TagService::attachTag($pubId, $tagId);
        TagService::attachTag($draftId, $tagId);

        // Visiteur : uniquement la chanson publiée (RG-01)
        $_SESSION['privilege'] = $GLOBALS['PRIVILEGE_INVITE'] ?? 0;
        $guestView = TagService::buildTagViewData($slug, 'nom');
        $this->assertNotNull($guestView);
        $this->assertSame(1, $guestView['count']);
        $this->assertSame($pubId, (int)$guestView['chansons'][0]['id']);

        // Éditeur : voit publiée + brouillon
        $_SESSION['privilege'] = $GLOBALS['PRIVILEGE_EDITEUR'] ?? 2;
        $editorView = TagService::buildTagViewData($slug, 'nom');
        $this->assertNotNull($editorView);
        $this->assertSame(2, $editorView['count']);

        // Playlist dynamique avec critère id_tag
        $db = $_SESSION['mysql'];
        $criteresJson = $db->real_escape_string(json_encode(['id_tag' => $tagId]));
        $db->query("INSERT INTO playlist (nom, description, date_creation, id_utilisateur, type, criteres, image, hits)
                    VALUES ('DynTag $suffix', 'Test', NOW(), 1, 1, '$criteresJson', '', 0)");
        $plId = (int)$db->insert_id;
        $this->assertGreaterThan(0, $plId);
        $this->createdPlaylistIds[] = $plId;

        $_SESSION['privilege'] = $GLOBALS['PRIVILEGE_INVITE'] ?? 0;
        $resGuest = getMorceauxPlaylist($plId, 'nom');
        $this->assertNotNull($resGuest);
        $this->assertSame(1, $resGuest->num_rows);

        $_SESSION['privilege'] = $GLOBALS['PRIVILEGE_EDITEUR'] ?? 2;
        $resEditor = getMorceauxPlaylist($plId, 'nom');
        $this->assertNotNull($resEditor);
        $this->assertSame(2, $resEditor->num_rows);
    }
}
