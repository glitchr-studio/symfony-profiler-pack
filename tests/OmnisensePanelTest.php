<?php

namespace Glitchr\ProfilerPack\Tests;

use Glitchr\ProfilerPack\DataCollector\OmnisenseDataCollector;
use Glitchr\ProfilerPack\ProfilerPackBundle;
use Glitchr\ProfilerPack\Tests\App\Packagist;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

final class OmnisensePanelTest extends PackTestCase
{
    private const PATTERNS = ['symfony/*-bundle', '!symfony/framework-bundle'];
    private const PACK = ['packages' => self::PATTERNS, 'catalogue_vendors' => []];

    protected function setUp(): void
    {
        Packagist::$asked = [];
        Packagist::$offline = false;
    }

    public function testTheToolbarListsThePackagesThePatternsName(): void
    {
        $client = self::client(self::PACK);
        $client->request('GET', '/plain');

        $block = (new Crawler(self::blocksOf($client)))->filter('.sf-toolbar-block-omnisense');

        self::assertCount(1, $block);
        self::assertSame('2', trim($block->filter('.sf-toolbar-value')->text()));
        self::assertSame(
            ['glitchr/symfony-profiler-pack', 'symfony/twig-bundle', 'symfony/web-profiler-bundle'],
            $block->filter('.sf-toolbar-info-piece b')->each(static fn ($b) => $b->text()),
            'The application first, then the packages matched, framework-bundle left out by its "!" pattern.',
        );
    }

    public function testTheProfilerHasItsPanel(): void
    {
        $client = self::client(self::PACK);
        $client->request('GET', '/plain');
        $token = $client->getResponse()->headers->get('X-Debug-Token');

        $crawler = $client->request('GET', '/_profiler/'.$token.'?panel=omnisense');
        self::assertResponseIsSuccessful();

        self::assertSame('glitchr/symfony-profiler-pack', trim($crawler->filter('.metric .value')->first()->text()));
        self::assertContains('symfony 2', $crawler->filter('h3')->each(static fn ($h) => preg_replace('~\s+~', ' ', trim($h->text()))), 'A table per vendor.');

        $rows = $crawler->filter('.tab:first-child h3 + table tbody tr');
        self::assertCount(2, $rows);
        self::assertStringStartsWith('symfony/twig-bundle', trim($rows->first()->filter('td')->first()->text()));
        self::assertMatchesRegularExpression('~^v?\d+\.\d+~', trim($rows->first()->filter('td')->eq(1)->text()));
    }

    public function testThePatternsDefaultToTheOmniFamiliesAndGlitchr(): void
    {
        $collector = new OmnisenseDataCollector(ProfilerPackBundle::PACKAGES);
        $matches = new \ReflectionMethod($collector, 'matches');

        self::assertTrue($matches->invoke($collector, 'glitchr/symfony-profiler-pack'));
        self::assertContains('omnipack', ProfilerPackBundle::CATALOGUE_VENDORS);
        self::assertNotContains('omnipay', ProfilerPackBundle::CATALOGUE_VENDORS);
        self::assertTrue($matches->invoke($collector, 'omnipack/admin'));
        self::assertTrue($matches->invoke($collector, 'omnisense/omnibase'));
        self::assertFalse($matches->invoke($collector, 'omnipay/stripe'), 'omnipay is not one of the families.');
        self::assertFalse($matches->invoke($collector, 'symfony/omnibus'));
    }

    public function testSwitchedOffThereIsNoBlockAndNoPanel(): void
    {
        $client = self::client(['omnisense_panel' => false]);
        $client->request('GET', '/plain');
        $token = $client->getResponse()->headers->get('X-Debug-Token');

        self::assertStringNotContainsString('sf-toolbar-block-omnisense', self::blocksOf($client));
        self::assertFalse($client->getContainer()->get('profiler')->loadProfile($token)->hasCollector('omnisense'));
    }

    public function testPackagistIsAskedWhenThePanelIsShownNeverBefore(): void
    {
        $client = self::client(self::PACK + ['catalogue_vendors' => ['symfony']]);
        $client->request('GET', '/plain');
        $token = $client->getResponse()->headers->get('X-Debug-Token');
        self::blocksOf($client);

        self::assertSame([], Packagist::$asked, 'Neither the page nor its toolbar calls the network.');

        $crawler = $client->request('GET', '/_profiler/'.$token.'?panel=omnisense');
        self::assertResponseIsSuccessful();
        self::assertNotSame([], Packagist::$asked);

        $available = $crawler->filter('table.profiler-pack-available tbody tr');
        self::assertSame(
            [['symfony/mercure-bundle', 'v0.4.0', 'composer require symfony/mercure-bundle', 'Real-time updates']],
            $available->each(static fn ($row) => $row->filter('td')->each(static fn ($td) => trim($td->text()))),
            'Not installed, not abandoned (old-bundle), matching the patterns (browser-kit does not, and is installed): its latest stable version.',
        );

        $updates = $crawler->filter('.tab:first-child .badge.status-warning');
        self::assertSame(['update available: v98.1.0'], $updates->each(static fn ($badge) => trim($badge->text())), 'A release candidate is not stable.');
        self::assertStringContainsString('symfony/twig-bundle', $updates->closest('tr')->text());
    }

    public function testOfflineTheCatalogueIsUnavailable(): void
    {
        Packagist::$offline = true;
        $client = self::client(self::PACK);
        $client->request('GET', '/plain');
        $token = $client->getResponse()->headers->get('X-Debug-Token');

        $crawler = $client->request('GET', '/_profiler/'.$token.'?panel=omnisense');
        self::assertResponseIsSuccessful();

        self::assertCount(1, $crawler->filter('.profiler-pack-catalogue-unavailable'));
        self::assertCount(2, $crawler->filter('.tab:first-child h3 + table tbody tr'), 'What is installed is still listed.');
        self::assertCount(0, $crawler->filter('.badge.status-warning'));
    }

    public function testWithoutTheCatalogueNothingIsAsked(): void
    {
        $client = self::client(self::PACK + ['catalogue' => false]);
        $client->request('GET', '/plain');
        $token = $client->getResponse()->headers->get('X-Debug-Token');

        $crawler = $client->request('GET', '/_profiler/'.$token.'?panel=omnisense');
        self::assertResponseIsSuccessful();

        self::assertSame([], Packagist::$asked);
        self::assertStringContainsString('The catalogue is switched off', $crawler->filter('.tab')->last()->text());
    }

    public function testAGitCheckoutIsReadFromItsFiles(): void
    {
        $fs = new Filesystem();
        $dir = sys_get_temp_dir().'/profiler-pack-git-'.bin2hex(random_bytes(4));
        $commit = str_repeat('a1', 20);
        $packed = str_repeat('b2', 20);

        try {
            self::assertNull(OmnisenseDataCollector::gitCheckout($dir), 'Not a git checkout.');

            $fs->dumpFile($dir.'/.git/HEAD', "ref: refs/heads/main\n");
            $fs->dumpFile($dir.'/.git/refs/heads/main', $commit."\n");
            self::assertSame(['branch' => 'main', 'commit' => $commit], OmnisenseDataCollector::gitCheckout($dir));

            $fs->dumpFile($dir.'/.git/HEAD', "ref: refs/heads/1.x\n");
            $fs->dumpFile($dir.'/.git/packed-refs', "# pack-refs with: peeled fully-peeled sorted\n".$packed." refs/heads/1.x\n");
            self::assertSame(['branch' => '1.x', 'commit' => $packed], OmnisenseDataCollector::gitCheckout($dir), 'A branch found in packed-refs.');

            $fs->dumpFile($dir.'/.git/HEAD', $commit."\n");
            self::assertSame(['branch' => null, 'commit' => $commit], OmnisenseDataCollector::gitCheckout($dir), 'A detached HEAD.');

            $fs->dumpFile($dir.'/worktree/.git', 'gitdir: '.$dir.'/.git/worktrees/w'."\n");
            $fs->dumpFile($dir.'/.git/worktrees/w/HEAD', "ref: refs/heads/main\n");
            $fs->dumpFile($dir.'/.git/worktrees/w/commondir', "../..\n");
            self::assertSame(['branch' => 'main', 'commit' => $commit], OmnisenseDataCollector::gitCheckout($dir.'/worktree'), 'A worktree, its branch in the repository.');
        } finally {
            $fs->remove($dir);
        }
    }
}
