<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/public/autoload.php';
require_once __DIR__ . '/../../src/public/php/playlist/PlaylistFormService.php';

class MosaicHslGoldenTest extends TestCase
{
    private string $tempPrefix;
    private array $generatedFiles = [];
    private string $playlistsDir;

    protected function setUp(): void
    {
        $this->tempPrefix = 'golden_tmp_' . uniqid() . '_';
        $this->playlistsDir = (defined('PUBLIC_DATA_DIR') ? PUBLIC_DATA_DIR : dirname(__DIR__, 2) . '/src/public/data') . '/playlists';
        if (!is_dir($this->playlistsDir)) {
            @mkdir($this->playlistsDir, 0775, true);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->generatedFiles as $fileName) {
            $fullPath = $this->playlistsDir . '/' . $fileName;
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
        $this->generatedFiles = [];
    }

    private function createSolidPng(string $name, int $r, int $g, int $b): string
    {
        $fileName = $this->tempPrefix . $name . '.png';
        $fullPath = $this->playlistsDir . '/' . $fileName;
        $img = imagecreatetruecolor(32, 32);
        $color = imagecolorallocate($img, $r, $g, $b);
        imagefill($img, 0, 0, $color);
        imagepng($img, $fullPath);
        imagedestroy($img);
        $this->generatedFiles[] = $fileName;
        return '/data/playlists/' . $fileName;
    }

    public function testColorHarmonySortingIsDeterministic(): void
    {
        $red = $this->createSolidPng('red', 255, 0, 0);
        $yellow = $this->createSolidPng('yellow', 255, 255, 0);
        $green = $this->createSolidPng('green', 0, 255, 0);
        $blue = $this->createSolidPng('blue', 0, 0, 255);

        $input = [$blue, $green, $yellow, $red];
        $strip = fn(string $u): string => str_replace($this->tempPrefix, '', basename($u));

        // Mode rainbow (serpentin 2x2 sur teinte H : 0=red, 60=yellow, 120=green, 240=blue)
        $rainbow = array_map($strip, PlaylistFormService::sortImagesByColorHarmony($input, 'rainbow', 2));
        $this->assertSame(['red.png', 'yellow.png', 'blue.png', 'green.png'], $rainbow);

        // Mode brightness (tri Sombre -> Clair sur luminosité L)
        $bright = $this->createSolidPng('bright', 240, 240, 240);
        $mid = $this->createSolidPng('mid', 120, 120, 120);
        $dark = $this->createSolidPng('dark', 20, 20, 20);
        $byBright = array_map($strip, PlaylistFormService::sortImagesByColorHarmony([$mid, $dark, $bright], 'brightness', 2));
        $this->assertSame(['dark.png', 'mid.png', 'bright.png'], $byBright);

        // Mode warm_cold : proximité avec orange (30°), les teintes chaudes précèdent le vert puis le bleu
        $warmCold = array_map($strip, PlaylistFormService::sortImagesByColorHarmony($input, 'warm_cold', 2));
        $this->assertSame('green.png', $warmCold[2]);
        $this->assertSame('blue.png', $warmCold[3]);
        $this->assertContains($warmCold[0], ['red.png', 'yellow.png']);
    }

    public function testGenerateMosaicProducesExpectedDimensions(): void
    {
        $tiles = [
            $this->createSolidPng('t1', 255, 0, 0),
            $this->createSolidPng('t2', 255, 255, 0),
            $this->createSolidPng('t3', 0, 255, 0),
            $this->createSolidPng('t4', 0, 0, 255),
        ];

        $file2x2 = PlaylistFormService::generateMosaic($tiles, 'Golden 2x2 ' . uniqid(), 0, 4, 'rainbow', true);
        $this->generatedFiles[] = $file2x2;
        $path2x2 = $this->playlistsDir . '/' . $file2x2;
        $this->assertFileExists($path2x2);
        $info2x2 = getimagesize($path2x2);
        $this->assertIsArray($info2x2);
        $this->assertSame(400, $info2x2[0]);
        $this->assertSame(400, $info2x2[1]);
        $this->assertSame(IMAGETYPE_JPEG, $info2x2[2]);

        $file3x3 = PlaylistFormService::generateMosaic($tiles, 'Golden 3x3 ' . uniqid(), 0, 9, 'manual', true);
        $this->generatedFiles[] = $file3x3;
        $path3x3 = $this->playlistsDir . '/' . $file3x3;
        $this->assertFileExists($path3x3);
        $info3x3 = getimagesize($path3x3);
        $this->assertIsArray($info3x3);
        $this->assertSame(600, $info3x3[0]);
        $this->assertSame(600, $info3x3[1]);
        $this->assertSame(IMAGETYPE_JPEG, $info3x3[2]);
    }
}
