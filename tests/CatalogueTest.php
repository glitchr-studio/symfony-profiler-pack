<?php

namespace Glitchr\ProfilerPack\Tests;

use Glitchr\ProfilerPack\Packagist\Catalogue;
use Glitchr\ProfilerPack\Tests\App\Packagist;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CatalogueTest extends TestCase
{
    protected function setUp(): void
    {
        Packagist::$asked = [];
        Packagist::$offline = false;
    }

    public function testAVendorIsAskedOnceADay(): void
    {
        $cache = new ArrayAdapter();
        $catalogue = new Catalogue(new MockHttpClient(new Packagist()), $cache);

        $first = $catalogue->packages(['symfony', 'nobody']);
        self::assertSame(['symfony/browser-kit', 'symfony/mercure-bundle', 'symfony/twig-bundle'], array_keys($first['packages']));
        self::assertSame([], $first['missing']);
        self::assertSame(['name' => 'symfony/mercure-bundle', 'version' => 'v0.4.0', 'version_normalized' => '0.4.0.0', 'description' => 'Real-time updates'], $first['packages']['symfony/mercure-bundle']);
        self::assertCount(5, Packagist::$asked, 'Two lists, then one package each, the abandoned one left out.');

        self::assertSame($first, $catalogue->packages(['symfony', 'nobody']));
        self::assertCount(5, Packagist::$asked, 'The second time, from the cache.');
    }

    public function testOfflineEveryVendorIsMissingAndAskedAgainLater(): void
    {
        Packagist::$offline = true;
        $cache = new ArrayAdapter();
        $catalogue = new Catalogue(new MockHttpClient(new Packagist()), $cache);

        self::assertSame(['packages' => [], 'missing' => ['symfony']], $catalogue->packages(['symfony']));
        self::assertSame(['packages' => [], 'missing' => ['symfony']], $catalogue->packages(['symfony']));
        self::assertCount(1, Packagist::$asked, 'The failure is kept for a while: no timeout on every page.');
    }

    public function testAVendorWithAPackageThatDoesNotAnswerIsMissing(): void
    {
        $client = new MockHttpClient(static fn (string $method, string $url) => str_contains($url, 'list.json')
            ? new MockResponse(json_encode(['packages' => ['acme/a' => ['abandoned' => false]]]))
            : new MockResponse('', ['http_code' => 500]));

        self::assertSame(['packages' => [], 'missing' => ['acme']], (new Catalogue($client))->packages(['acme']));
    }

    public function testWithoutAnHttpClientNothingIsKnown(): void
    {
        self::assertSame(['packages' => [], 'missing' => ['acme']], (new Catalogue(null, new ArrayAdapter()))->packages(['acme']));
    }

    public function testTheLatestStableVersionOfMinifiedMetadata(): void
    {
        $latest = Catalogue::latestStable([
            ['name' => 'acme/a', 'description' => 'A', 'version' => 'v3.0.0-beta1', 'version_normalized' => '3.0.0.0-beta1'],
            ['version' => 'v2.10.0', 'version_normalized' => '2.10.0.0'],
            ['version' => 'v2.9.0', 'version_normalized' => '2.9.0.0', 'abandoned' => true],
            ['version' => 'dev-main', 'version_normalized' => 'dev-main', 'abandoned' => '__unset'],
        ]);

        self::assertSame('v2.10.0', $latest['version']);
        self::assertSame('A', $latest['description'], 'Carried over from the version before.');
        self::assertNull(Catalogue::latestStable([['version' => 'dev-main', 'version_normalized' => 'dev-main']]));
    }
}
