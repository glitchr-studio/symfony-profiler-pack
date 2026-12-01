<?php

namespace Glitchr\ProfilerPack\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Where in the application each Doctrine query was asked for: the first
 * frame of its backtrace (DoctrineBundle's profiling_collect_backtrace) in a
 * file of the project's own, outside vendor/, var/ and public/ (the front
 * controller, through which every request comes).
 */
final class QueryOriginExtension extends AbstractExtension
{
    private string $projectDir;

    public function __construct(string $projectDir)
    {
        $this->projectDir = rtrim($projectDir, '/').'/';
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('profiler_pack_query_origins', $this->origins(...)),
        ];
    }

    /**
     * The origin of each query, by the id of its row in the panel
     * ("queryNo-<index>-<connection number>"), and the places that asked for
     * queries, the busiest first; "elsewhere" counts the queries whose
     * backtrace goes through no line of the application (a vendor listener's).
     *
     * @param array<string, list<array<string, mixed>>> $queries the "db" collector's queries, by connection
     *
     * @return array{queries: array<string, array{file: string, line: int, path: string, call: string}>, sites: list<array{file: string, line: int, path: string, call: string, count: int, connection: string}>, elsewhere: int}
     */
    public function origins(array $queries): array
    {
        $byQuery = [];
        $sites = [];
        $elsewhere = 0;
        $number = 0;

        foreach ($queries as $connection => $list) {
            ++$number;
            foreach ($list as $index => $query) {
                if (!\is_array($query['backtrace'] ?? null)) {
                    continue;
                }

                $origin = $this->origin($query['backtrace']);
                if (null === $origin) {
                    ++$elsewhere;
                    continue;
                }

                $byQuery['queryNo-'.$index.'-'.$number] = $origin;
                $site = $connection.' '.$origin['path'].':'.$origin['line'];
                $sites[$site] ??= $origin + ['count' => 0, 'connection' => (string) $connection];
                ++$sites[$site]['count'];
            }
        }

        $sites = array_values($sites);
        usort($sites, static fn (array $a, array $b) => $b['count'] <=> $a['count']);

        return ['queries' => $byQuery, 'sites' => $sites, 'elsewhere' => $elsewhere];
    }

    /**
     * @param list<array<string, mixed>> $backtrace frames as debug_backtrace() gives them, the innermost first
     *
     * @return array{file: string, line: int, path: string, call: string}|null
     */
    public function origin(array $backtrace): ?array
    {
        foreach ($backtrace as $frame) {
            $file = $frame['file'] ?? null;
            if (!\is_string($file) || !str_starts_with($file, $this->projectDir)) {
                continue;
            }

            $path = substr($file, \strlen($this->projectDir));
            if (str_starts_with($path, 'vendor/') || str_starts_with($path, 'var/') || str_starts_with($path, 'public/')) {
                continue;
            }

            // The frame's function is the one this line called: the way into Doctrine.
            $class = $frame['class'] ?? null;

            return [
                'file' => $file,
                'line' => (int) ($frame['line'] ?? 0),
                'path' => $path,
                'call' => (\is_string($class) ? $class.($frame['type'] ?? '::') : '').($frame['function'] ?? ''),
            ];
        }

        return null;
    }
}
