<?php
require_once __DIR__ . '/../src/public/autoload.php';
require_once __DIR__ . '/../src/public/php/document/Document.php';

use PHPUnit\Framework\TestCase;

/**
 * Test unitaire pour la classe Document (Django Style)
 */
class DocumentTest extends TestCase
{
    private $oldMysql;

    protected function setUp(): void
    {
        // On sauvegarde l'ancienne connexion pour ne pas casser les autres tests
        if (isset($_SESSION['mysql'])) {
            $this->oldMysql = $_SESSION['mysql'];
        }

        // On mocke la session MySQL pour éviter les accès réels à la BDD dans ce test unitaire
        $mysqlMock = $this->getMockBuilder(stdClass::class)
            ->addMethods(['query', 'error'])
            ->getMock();
            
        $_SESSION['mysql'] = $mysqlMock;
    }

    protected function tearDown(): void
    {
        // On restaure l'ancienne connexion
        if ($this->oldMysql !== null) {
            $_SESSION['mysql'] = $this->oldMysql;
        } else {
            unset($_SESSION['mysql']);
        }
    }

    /**
     * Teste la composition du nom de fichier avec version
     */
    public function testComposeNomVersion()
    {
        $nom = "ma_partition.pdf";
        $version = 2;
        $attendu = "ma_partition-v2.pdf";
        
        $resultat = Document::composeNomVersion($nom, $version);
        $this->assertEquals($attendu, $resultat);
    }

    /**
     * Teste la composition avec un point dans le nom
     */
    public function testComposeNomVersionPointDansNom()
    {
        $nom = "ma.partition.super.pdf";
        $version = 3;
        $attendu = "ma.partition.super-v3.pdf";
        
        $resultat = Document::composeNomVersion($nom, $version);
        $this->assertEquals($attendu, $resultat);
    }

    /**
     * Teste le repli strict sur v1 si la version est null ou vide
     * (Éradication du bug -v.ext)
     */
    public function testComposeNomVersionFallbackWhenVersionMissing()
    {
        $nom = "Tab-uku-riff-muchas-gracias.mp3";
        $resultat = Document::composeNomVersion($nom, null);
        $this->assertEquals("Tab-uku-riff-muchas-gracias-v1.mp3", $resultat);

        $resultatVide = Document::composeNomVersion($nom, "");
        $this->assertEquals("Tab-uku-riff-muchas-gracias-v1.mp3", $resultatVide);
    }

    /**
     * Teste la recherche de document (Mock MySQL avec fetch_assoc)
     */
    public function testChercheDocument()
    {
        $id = 42;
        $mockResult = $this->getMockBuilder(stdClass::class)
            ->addMethods(['fetch_assoc'])
            ->getMock();
            
        $mockResult->expects($this->once())
            ->method('fetch_assoc')
            ->willReturn([
                'id' => 42,
                'nom' => 'test.pdf',
                'tailleKo' => 100,
                'date' => '2026-03-11',
                'version' => 1,
                'nomTable' => 'chanson',
                'idTable' => 123,
                'idUser' => 1,
                'hits' => 0
            ]);

        $_SESSION['mysql']->expects($this->once())
            ->method('query')
            ->with($this->stringContains("SELECT id, nom, tailleKo, date, version, nomTable, idTable, idUser, hits FROM document WHERE document.id = '42'"))
            ->willReturn($mockResult);

        $resultat = Document::chercheDocument($id);
        
        $this->assertIsArray($resultat);
        $this->assertEquals('test.pdf', $resultat['nom']);
        $this->assertEquals(1, $resultat['version']);
    }
}
