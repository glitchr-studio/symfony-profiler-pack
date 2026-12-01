<?php

namespace Glitchr\ProfilerPack\Tests;

use Glitchr\ProfilerPack\Twig\QueryOriginExtension;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

final class QueryOriginTest extends PackTestCase
{
    public function testEachQueryOfThePanelSaysTheLineThatAskedForIt(): void
    {
        $client = self::client([], [], []);
        $client->request('GET', '/queries');
        self::assertResponseIsSuccessful();
        $token = $client->getResponse()->headers->get('X-Debug-Token');

        $crawler = $client->request('GET', '/_profiler/'.$token.'?panel=db');
        self::assertResponseIsSuccessful();

        $first = self::lineOf("executeQuery('SELECT 1')");
        $loop = self::lineOf("executeQuery('SELECT ?'");

        self::assertSame(
            [['3', 'Kernel.php:'.$loop], ['1', 'Kernel.php:'.$first]],
            $crawler->filter('table.profiler-pack-query-sites tbody tr')->each(static fn ($row) => [trim($row->filter('td')->eq(0)->text()), trim($row->filter('td')->eq(1)->text())]),
            'The lines that asked for queries, the busiest first.',
        );

        $origins = $crawler->filter('template[data-profiler-pack-origin]');
        self::assertSame(['queryNo-0-1', 'queryNo-1-1', 'queryNo-2-1', 'queryNo-3-1'], $origins->each(static fn ($t) => $t->attr('data-profiler-pack-origin')));
        self::assertCount(1, $crawler->filter('#queryNo-0-1'), 'Each origin names a row of the panel.');
        self::assertStringContainsString('Kernel.php:'.$first, $origins->first()->html());
        self::assertStringContainsString('Doctrine\DBAL\Connection->executeQuery', $origins->first()->text());
    }

    public function testAConnectionThatSetsItsBacktracesKeepsItsChoice(): void
    {
        $client = self::client([], [], ['profiling_collect_backtrace' => false]);
        $client->request('GET', '/queries');

        $queries = self::queriesOf($client);
        self::assertCount(4, $queries);
        self::assertArrayNotHasKey('backtrace', $queries[0]);
        self::assertCount(0, self::panelOf($client)->filter('template[data-profiler-pack-origin]'));
    }

    public function testSwitchedOffNoBacktraceIsCollected(): void
    {
        $client = self::client(['query_origin' => false], [], []);
        $client->request('GET', '/queries');

        self::assertArrayNotHasKey('backtrace', self::queriesOf($client)[0]);
        $panel = self::panelOf($client);
        self::assertCount(1, $panel->filter('#queryNo-0-1'), 'DoctrineBundle\'s own panel.');
        self::assertCount(0, $panel->filter('.profiler-pack-query-sites'));
    }

    public function testTheOriginIsTheFirstFrameOfTheProject(): void
    {
        $extension = new QueryOriginExtension('/app');

        self::assertSame(
            ['file' => '/app/src/Repository/Books.php', 'line' => 12, 'path' => 'src/Repository/Books.php', 'call' => 'Doctrine\ORM\EntityRepository->findBy'],
            $extension->origin([
                ['file' => '/app/vendor/doctrine/dbal/src/Connection.php', 'line' => 40, 'function' => 'executeQuery'],
                ['function' => 'closure'],
                ['file' => '/app/var/cache/dev/ContainerX/BooksGhost.php', 'line' => 5, 'function' => 'load'],
                ['file' => '/elsewhere/lib/Query.php', 'line' => 8, 'function' => 'run'],
                ['file' => '/app/public/index.php', 'line' => 5, 'function' => 'require_once'],
                ['file' => '/app/src/Repository/Books.php', 'line' => 12, 'class' => 'Doctrine\ORM\EntityRepository', 'type' => '->', 'function' => 'findBy'],
                ['file' => '/app/src/Controller/Shelf.php', 'line' => 30, 'function' => 'all'],
            ]),
        );
        self::assertNull($extension->origin([['file' => '/app/vendor/x.php', 'line' => 1, 'function' => 'f'], ['file' => '/app/public/index.php', 'line' => 5, 'function' => 'require_once']]), 'The front controller is no origin.');

        $origins = $extension->origins(['default' => [
            ['backtrace' => [['file' => '/app/src/A.php', 'line' => 3, 'function' => 'f']]],
            ['backtrace' => [['file' => '/app/vendor/x.php', 'line' => 1, 'function' => 'f']]],
            ['sql' => 'SELECT 1'],
        ]]);
        self::assertSame(['queryNo-0-1'], array_keys($origins['queries']));
        self::assertSame(1, $origins['elsewhere'], 'A query without backtrace is not counted.');
    }

    private static function lineOf(string $code): int
    {
        foreach (file(__DIR__.'/App/Kernel.php') as $number => $line) {
            if (str_contains($line, $code)) {
                return $number + 1;
            }
        }

        self::fail($code.' is not in the test application.');
    }

    /** @return list<array<string, mixed>> the default connection's queries in the last request's profile */
    private static function queriesOf(KernelBrowser $client): array
    {
        $token = $client->getResponse()->headers->get('X-Debug-Token');

        return $client->getContainer()->get('profiler')->loadProfile($token)->getCollector('db')->getQueries()['default'];
    }

    private static function panelOf(KernelBrowser $client): Crawler
    {
        $token = $client->getResponse()->headers->get('X-Debug-Token');
        $crawler = $client->request('GET', '/_profiler/'.$token.'?panel=db');
        self::assertResponseIsSuccessful();

        return $crawler;
    }
}
