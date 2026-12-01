<?php

namespace Glitchr\ProfilerPack\Packagist;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The packages a vendor publishes on Packagist, each with its latest stable
 * version and its description; abandoned ones and ones with no stable
 * version left out.
 *
 * Read only when a profiler panel is rendered, never while a request is
 * collected. Each vendor's list is kept in the cache for a day; a vendor
 * Packagist could not be asked about is retried after ten minutes, and
 * until then it is simply missing.
 */
final class Catalogue
{
    public const LIST_URL = 'https://packagist.org/packages/list.json';
    public const PACKAGE_URL = 'https://repo.packagist.org/p2/%s.json';

    private const FAILURE_TTL = 600;

    public function __construct(
        private ?HttpClientInterface $httpClient = null,
        private ?CacheItemPoolInterface $cache = null,
        private int $ttl = 86400,
    ) {
    }

    /**
     * The packages of these vendors by name, and the vendors Packagist could
     * not be asked about.
     *
     * @param list<string> $vendors
     *
     * @return array{packages: array<string, array{name: string, version: string, version_normalized: string, description: string}>, missing: list<string>}
     */
    public function packages(array $vendors): array
    {
        $vendors = array_values(array_unique(array_filter($vendors, static fn ($vendor) => 1 === preg_match('~^[a-z0-9]([_.-]?[a-z0-9]+)*$~', $vendor))));
        $packages = [];
        $missing = [];
        $items = [];
        $todo = [];

        foreach ($vendors as $vendor) {
            $item = $this->cache?->getItem('profiler_pack.packagist.'.$vendor);
            $items[$vendor] = $item;
            if ($item?->isHit()) {
                if (\is_array($item->get())) {
                    $packages += $item->get();
                } else {
                    $missing[] = $vendor;
                }
                continue;
            }
            $todo[] = $vendor;
        }

        if ($todo) {
            $fetched = $this->httpClient ? $this->fetch($this->httpClient, $todo) : [];
            foreach ($todo as $vendor) {
                $found = $fetched[$vendor] ?? null;
                if (null === $found) {
                    $missing[] = $vendor;
                } else {
                    $packages += $found;
                }

                if ($this->httpClient && $item = $items[$vendor]) {
                    $this->cache->save($item->set($found ?? false)->expiresAfter(null === $found ? self::FAILURE_TTL : $this->ttl));
                }
            }
        }

        ksort($packages);
        sort($missing);

        return ['packages' => $packages, 'missing' => $missing];
    }

    /**
     * Every vendor's list first, then every package's versions, all at once:
     * the client sends them side by side.
     *
     * @param list<string> $vendors
     *
     * @return array<string, array<string, array{name: string, version: string, version_normalized: string, description: string}>> by vendor; a vendor that failed is missing
     */
    private function fetch(HttpClientInterface $httpClient, array $vendors): array
    {
        $options = ['timeout' => 5, 'max_duration' => 20, 'headers' => ['Accept' => 'application/json']];

        $lists = [];
        foreach ($vendors as $vendor) {
            $lists[$vendor] = $httpClient->request('GET', self::LIST_URL, $options + ['query' => ['vendor' => $vendor, 'fields' => ['abandoned']]]);
        }

        $requests = [];
        foreach ($lists as $vendor => $response) {
            $names = $this->decode($response)['packages'] ?? null;
            if (!\is_array($names)) {
                continue;
            }

            $requests[$vendor] = [];
            foreach ($names as $name => $fields) {
                if (\is_string($name) && empty($fields['abandoned'])) {
                    $requests[$vendor][$name] = $httpClient->request('GET', \sprintf(self::PACKAGE_URL, $name), $options);
                }
            }
        }

        $found = [];
        foreach ($requests as $vendor => $responses) {
            $found[$vendor] = [];
            foreach ($responses as $name => $response) {
                $versions = $this->decode($response)['packages'][$name] ?? null;
                if (!\is_array($versions)) {
                    // A package that did not answer: the vendor's list is not complete, try again later.
                    unset($found[$vendor]);
                    continue 2;
                }

                $latest = self::latestStable($versions);
                if (null !== $latest && empty($latest['abandoned'])) {
                    $found[$vendor][$name] = [
                        'name' => $name,
                        'version' => (string) $latest['version'],
                        'version_normalized' => (string) $latest['version_normalized'],
                        'description' => \is_string($latest['description'] ?? null) ? $latest['description'] : '',
                    ];
                }
            }
        }

        return $found;
    }

    /** @return array<string, mixed>|null */
    private function decode(ResponseInterface $response): ?array
    {
        try {
            $data = $response->toArray();
        } catch (ExceptionInterface) {
            return null;
        }

        return \is_array($data) ? $data : null;
    }

    /**
     * The newest stable version in Packagist's minified metadata, where each
     * version only says what changed from the one before.
     *
     * @param list<array<string, mixed>> $versions
     *
     * @return array<string, mixed>|null
     */
    public static function latestStable(array $versions): ?array
    {
        $latest = null;
        $current = [];

        foreach ($versions as $version) {
            if (!\is_array($version)) {
                continue;
            }
            foreach ($version as $key => $value) {
                if ('__unset' === $value) {
                    unset($current[$key]);
                } else {
                    $current[$key] = $value;
                }
            }

            $normalized = $current['version_normalized'] ?? null;
            if (!\is_string($normalized) || 1 !== preg_match('~^\d+(\.\d+)*$~', $normalized)) {
                continue;
            }
            if (null === $latest || version_compare($normalized, $latest['version_normalized'], '>')) {
                $latest = $current;
            }
        }

        return $latest;
    }
}
