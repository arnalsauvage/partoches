<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../src/public/autoload.php';
require_once __DIR__ . '/../../src/public/php/lib/pdf.php';

class SongbookPdfGoldenTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/partoches_pdf_golden_' . uniqid('', true);
        mkdir($this->tempDir, 0775, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            foreach (scandir($this->tempDir) ?: [] as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                @unlink($this->tempDir . '/' . $item);
            }
            @rmdir($this->tempDir);
        }
    }

    public function testSongbookPdfAssemblesCoverUtf8TocAndFpdiImportedPage(): void
    {
        // 1. Couverture PNG synthétique
        $coverPath = $this->tempDir . '/cover.png';
        $img = imagecreatetruecolor(200, 260);
        $bg = imagecolorallocate($img, 139, 69, 19);
        imagefill($img, 0, 0, $bg);
        imagepng($img, $coverPath);
        imagedestroy($img);

        // 2. Partition PDF 1 page générée localement (zéro dépendance à data/)
        $sourcePdfPath = $this->tempDir . '/source_song.pdf';
        $sourcePdf = new TCPDF();
        $sourcePdf->setPrintHeader(false);
        $sourcePdf->setPrintFooter(false);
        $sourcePdf->AddPage();
        $sourcePdf->SetFont('helvetica', 'B', 16);
        $sourcePdf->Cell(0, 10, 'Golden Partition Test', 0, 1, 'C');
        $sourcePdf->Output($sourcePdfPath, 'F');
        $this->assertFileExists($sourcePdfPath);

        // 3. Assemblage via SongbookPdf (TCPDF + FPDI)
        $pdf = new SongbookPdf();
        $pdf->addCover($coverPath, 'Songbook Golden — Été', 2, '01/01/2027');

        $tocSongs = [
            'Écolo — Cœurs brisés & Ça plane pour moi (Artiste Accenté)',
        ];
        $pdf->addTableOfContents($tocSongs, $coverPath, [3]);

        $pageCount = $pdf->setSourceFile($sourcePdfPath);
        $this->assertSame(1, $pageCount);
        $tplId = $pdf->importPage(1);
        $pdf->AddPage();
        $pdf->useTemplate($tplId, 0, 0, 210);

        $this->assertGreaterThanOrEqual(3, $pdf->getNumPages());

        $outputPath = $this->tempDir . '/songbook_golden.pdf';
        $pdf->Output($outputPath, 'F');

        $this->assertFileExists($outputPath);
        $this->assertGreaterThan(2000, filesize($outputPath));

        $fh = fopen($outputPath, 'rb');
        $header = fread($fh, 5);
        fclose($fh);
        $this->assertSame('%PDF-', $header);
    }
}
