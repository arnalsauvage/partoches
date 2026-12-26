<?php
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../src/public/autoload.php';
require_once __DIR__ . '/../src/public/php/lib/html.php';
require_once __DIR__ . '/../src/public/php/media/MediaService.php';
require_once __DIR__ . '/../src/public/php/admin/AdminService.php';

class MultiInstanceThemeTest extends TestCase
{
    private array $backupSession = [];

    protected function setUp(): void
    {
        $this->backupSession = $_SESSION ?? [];
        $_SERVER['PHP_SELF'] = '/php/chanson/chanson_liste.php';
    }

    protected function tearDown(): void
    {
        $_SESSION = $this->backupSession;
    }

    public function testDefaultThemeIsCanopeeWithoutExtraThemeCss(): void
    {
        unset($_SESSION['themeSite']);
        $_SESSION['titreSite'] = 'Partoches Canopée';

        $head = envoieHead('Catalogue');

        $this->assertStringContainsString('<body class="theme-canopee">', $head);
        $this->assertStringNotContainsString('theme-top5.css', $head);
    }

    public function testTop5ThemeLoadsThemeTop5CssAndBodyClass(): void
    {
        $_SESSION['themeSite'] = 'top5';
        $_SESSION['titreSite'] = 'Partoches Top 5';

        $head = envoieHead('Catalogue');

        $this->assertStringContainsString('<body class="theme-top5">', $head);
        $this->assertStringContainsString('/css/theme-top5.css?v=', $head);
        $this->assertStringContainsString('<title>Partoches Top 5 - Catalogue</title>', $head);
    }

    public function testInvalidThemeNameIsSanitizedToCanopee(): void
    {
        $_SESSION['themeSite'] = '../../etc/passwd';

        $head = envoieHead('Sécurité');

        $this->assertStringContainsString('<body class="theme-canopee">', $head);
        $this->assertStringNotContainsString('etc/passwd', $head);
    }

    public function testFooterUsesDynamicSiteTitle(): void
    {
        $_SESSION['titreSite'] = 'Top 5 Club Ukulélé';
        $_SESSION['urlSite'] = 'https://partoche.top5.re/';

        $footer = envoieFooter();

        $this->assertStringContainsString('&copy; 2018 - 2026 Top 5 Club Ukulélé', $footer);
        $this->assertStringNotContainsString('&copy; 2018 - 2026 Partoches Canopée', $footer);
    }

    public function testAllowedProxyOriginCanBeConfiguredOrDisabled(): void
    {
        $_SESSION['proxyAllowedOrigin'] = 'https://ateliers.top5.re';
        $this->assertSame('https://ateliers.top5.re', MediaService::getAllowedProxyOrigin());

        $_SESSION['proxyAllowedOrigin'] = 'none';
        $this->assertSame('', MediaService::getAllowedProxyOrigin());
    }

    public function testGenerateFaviconFromTop5LogoAndServeOutsideGit(): void
    {
        $siteDir = PUBLIC_DATA_DIR . '/site';
        $favFile = $siteDir . '/favicon.png';
        $appleFile = $siteDir . '/apple-touch-icon.png';
        $hadFav = file_exists($favFile);
        $hadApple = file_exists($appleFile);

        try {
            $service = new AdminService(null);
            $res = $service->generateFaviconFromLogo('logo-top5.png');

            $this->assertSame('logo-top5.png', $res['source']);
            $this->assertFileExists($favFile);
            $this->assertFileExists($appleFile);

            $favInfo = getimagesize($favFile);
            $this->assertSame(64, $favInfo[0]);
            $this->assertSame(64, $favInfo[1]);
            $this->assertSame('image/png', $favInfo['mime']);

            $appleInfo = getimagesize($appleFile);
            $this->assertSame(180, $appleInfo[0]);
            $this->assertSame(180, $appleInfo[1]);

            $tags = getFaviconTagsHtml('', '../../');
            $this->assertStringContainsString('data/site/favicon.png?v=', $tags);
            $this->assertStringContainsString('data/site/apple-touch-icon.png?v=', $tags);
        } finally {
            if (!$hadFav && file_exists($favFile)) {
                unlink($favFile);
            }
            if (!$hadApple && file_exists($appleFile)) {
                unlink($appleFile);
            }
        }
    }
}
