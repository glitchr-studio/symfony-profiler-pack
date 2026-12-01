<?php

namespace Glitchr\ProfilerPack\Tests\App;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Packagist as the test application sees it, through a MockHttpClient: the
 * vendor "symfony" publishes four packages, one abandoned, one with a newer
 * version than any installed. PACKAGIST=offline: no answer at all. Every
 * address asked is kept, to count the calls.
 */
final class Packagist
{
    /** @var list<string> */
    public static array $asked = [];

    public static bool $offline = false;

    public function __invoke(string $method, string $url): MockResponse
    {
        self::$asked[] = $url;

        if (self::$offline) {
            return new MockResponse('', ['error' => 'Could not resolve host']);
        }

        $query = [];
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        if (str_starts_with($url, 'https://packagist.org/packages/list.json')) {
            $packages = 'symfony' === ($query['vendor'] ?? null) ? [
                'symfony/twig-bundle' => ['abandoned' => false],
                'symfony/mercure-bundle' => ['abandoned' => false],
                'symfony/old-bundle' => ['abandoned' => 'symfony/mercure-bundle'],
                'symfony/browser-kit' => ['abandoned' => false],
            ] : [];

            return new MockResponse(json_encode(['packages' => $packages]));
        }

        if (1 === preg_match('~^https://repo\.packagist\.org/p2/(.+)\.json$~', $url, $matches)) {
            $versions = match ($matches[1]) {
                // Minified: each version says what changed from the one before; an RC is not stable.
                'symfony/twig-bundle' => [
                    ['name' => 'symfony/twig-bundle', 'description' => 'Twig in Symfony', 'version' => 'v99.0.0-RC1', 'version_normalized' => '99.0.0.0-RC1'],
                    ['version' => 'v98.1.0', 'version_normalized' => '98.1.0.0'],
                    ['version' => 'v7.0.0', 'version_normalized' => '7.0.0.0'],
                ],
                'symfony/mercure-bundle' => [
                    ['name' => 'symfony/mercure-bundle', 'description' => 'Real-time updates', 'version' => 'v0.4.0', 'version_normalized' => '0.4.0.0'],
                    ['version' => 'v0.3.9', 'version_normalized' => '0.3.9.0', 'description' => '__unset'],
                ],
                'symfony/browser-kit' => [
                    ['name' => 'symfony/browser-kit', 'description' => 'Browser', 'version' => 'v1.0.0', 'version_normalized' => '1.0.0.0'],
                ],
                default => null,
            };

            return null === $versions ? new MockResponse('', ['http_code' => 404]) : new MockResponse(json_encode(['minified' => 'composer/2.0', 'packages' => [$matches[1] => $versions]]));
        }

        return new MockResponse('', ['http_code' => 404]);
    }
}
