<?php

namespace Glitchr\ProfilerPack\Tests;

use Glitchr\ProfilerPack\DataCollector\PackagesDataCollector;
use Glitchr\ProfilerPack\ProfilerPackBundle;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;

final class PackagesPanelTest extends PackTestCase
{
    private const PATTERNS = ['symfony/*-bundle', '!symfony/framework-bundle'];

    public function testTheToolbarListsThePackagesThePatternsName(): void
    {
        $client = self::client(['packages' => self::PATTERNS]);
        $client->request('GET', '/plain');

        $block = (new Crawler(self::blocksOf($client)))->filter('.sf-toolbar-block-packages');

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
        $client = self::client(['packages' => self::PATTERNS]);
        $client->request('GET', '/plain');
        $token = $client->getResponse()->headers->get('X-Debug-Token');

        $crawler = $client->request('GET', '/_profiler/'.$token.'?panel=packages');
        self::assertResponseIsSuccessful();

        self::assertSame('glitchr/symfony-profiler-pack', trim($crawler->filter('.metric .value')->first()->text()));
        self::assertContains('symfony 2', $crawler->filter('h3')->each(static fn ($h) => preg_replace('~\s+~', ' ', trim($h->text()))), 'A table per vendor.');

        $rows = $crawler->filter('h3 + table tbody tr');
        self::assertCount(2, $rows);
        self::assertStringStartsWith('symfony/twig-bundle', trim($rows->first()->filter('td')->first()->text()));
        self::assertMatchesRegularExpression('~^v?\d+\.\d+~', trim($rows->first()->filter('td')->eq(1)->text()));
    }

    public function testThePatternsDefaultToTheOmniFamiliesAndGlitchr(): void
    {
        $collector = new PackagesDataCollector(ProfilerPackBundle::PACKAGES);
        $matches = new \ReflectionMethod($collector, 'matches');

        self::assertTrue($matches->invoke($collector, 'glitchr/symfony-profiler-pack'));
        self::assertTrue($matches->invoke($collector, 'omnipack/admin'));
        self::assertTrue($matches->invoke($collector, 'omnisense/omnibase'));
        self::assertFalse($matches->invoke($collector, 'omnipay/stripe'), 'omnipay is not one of the families.');
        self::assertFalse($matches->invoke($collector, 'symfony/omnibus'));
    }

    public function testSwitchedOffThereIsNoBlockAndNoPanel(): void
    {
        $client = self::client(['packages_panel' => false]);
        $client->request('GET', '/plain');
        $token = $client->getResponse()->headers->get('X-Debug-Token');

        self::assertStringNotContainsString('sf-toolbar-block-packages', self::blocksOf($client));
        self::assertFalse($client->getContainer()->get('profiler')->loadProfile($token)->hasCollector('packages'));
    }

    public function testAGitCheckoutIsReadFromItsFiles(): void
    {
        $fs = new Filesystem();
        $dir = sys_get_temp_dir().'/profiler-pack-git-'.bin2hex(random_bytes(4));
        $commit = str_repeat('a1', 20);
        $packed = str_repeat('b2', 20);

        try {
            self::assertNull(PackagesDataCollector::gitCheckout($dir), 'Not a git checkout.');

            $fs->dumpFile($dir.'/.git/HEAD', "ref: refs/heads/main\n");
            $fs->dumpFile($dir.'/.git/refs/heads/main', $commit."\n");
            self::assertSame(['branch' => 'main', 'commit' => $commit], PackagesDataCollector::gitCheckout($dir));

            $fs->dumpFile($dir.'/.git/HEAD', "ref: refs/heads/1.x\n");
            $fs->dumpFile($dir.'/.git/packed-refs', "# pack-refs with: peeled fully-peeled sorted\n".$packed." refs/heads/1.x\n");
            self::assertSame(['branch' => '1.x', 'commit' => $packed], PackagesDataCollector::gitCheckout($dir), 'A branch found in packed-refs.');

            $fs->dumpFile($dir.'/.git/HEAD', $commit."\n");
            self::assertSame(['branch' => null, 'commit' => $commit], PackagesDataCollector::gitCheckout($dir), 'A detached HEAD.');

            $fs->dumpFile($dir.'/worktree/.git', 'gitdir: '.$dir.'/.git/worktrees/w'."\n");
            $fs->dumpFile($dir.'/.git/worktrees/w/HEAD', "ref: refs/heads/main\n");
            $fs->dumpFile($dir.'/.git/worktrees/w/commondir', "../..\n");
            self::assertSame(['branch' => 'main', 'commit' => $commit], PackagesDataCollector::gitCheckout($dir.'/worktree'), 'A worktree, its branch in the repository.');
        } finally {
            $fs->remove($dir);
        }
    }
}
