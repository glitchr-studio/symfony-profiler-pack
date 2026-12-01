<?php

namespace Glitchr\ProfilerPack\DataCollector;

use Composer\InstalledVersions;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;

/**
 * The application's own Composer package and the installed packages whose
 * names match the patterns given, with their version, the commit Composer
 * installed, and, for a package that is a git checkout (a path repository, a
 * clone in vendor/), the branch and commit checked out now.
 */
final class PackagesDataCollector extends DataCollector
{
    public const NAME = 'packages';

    /**
     * @param list<string> $patterns shell patterns on the package name, as "acme/*"; one that starts with "!"
     *                               leaves out the packages it matches
     */
    public function __construct(
        private array $patterns = [],
        private ?string $projectDir = null,
    ) {
    }

    public function collect(Request $request, Response $response, ?\Throwable $exception = null): void
    {
        $this->data = ['root' => null, 'packages' => [], 'patterns' => $this->patterns];

        if (!class_exists(InstalledVersions::class)) {
            return;
        }

        $root = InstalledVersions::getRootPackage();
        $this->data['root'] = [
            'name' => $root['name'],
            'version' => $root['pretty_version'],
            'reference' => $root['reference'],
            'path' => $this->projectDir,
            'git' => null !== $this->projectDir ? self::gitCheckout($this->projectDir) : null,
        ];

        $packages = [];
        foreach (InstalledVersions::getAllRawData() as $installed) {
            foreach ($installed['versions'] as $name => $package) {
                // A name only replaced or provided by another package is not installed itself.
                if (isset($packages[$name]) || $name === $root['name'] || !isset($package['pretty_version']) || !$this->matches($name)) {
                    continue;
                }

                $path = isset($package['install_path']) ? (realpath($package['install_path']) ?: null) : null;
                $packages[$name] = [
                    'name' => $name,
                    'version' => $package['pretty_version'],
                    'reference' => $package['reference'] ?? null,
                    'dev_requirement' => (bool) ($package['dev_requirement'] ?? false),
                    'path' => $path,
                    'symlink' => isset($package['install_path']) && is_link(rtrim($package['install_path'], '/')),
                    'git' => null !== $path ? self::gitCheckout($path) : null,
                ];
            }
        }

        ksort($packages);
        $this->data['packages'] = array_values($packages);
    }

    public function getName(): string
    {
        return self::NAME;
    }

    /** @return array{name: string, version: string, reference: ?string, path: ?string, git: ?array{branch: ?string, commit: ?string}}|null */
    public function getRoot(): ?array
    {
        return $this->data['root'] ?? null;
    }

    /** @return list<array{name: string, version: string, reference: ?string, dev_requirement: bool, path: ?string, symlink: bool, git: ?array{branch: ?string, commit: ?string}}> */
    public function getPackages(): array
    {
        return $this->data['packages'] ?? [];
    }

    /** @return array<string, list<array<string, mixed>>> the packages by vendor name */
    public function getVendors(): array
    {
        $vendors = [];
        foreach ($this->getPackages() as $package) {
            $vendors[strstr($package['name'], '/', true) ?: $package['name']][] = $package;
        }

        return $vendors;
    }

    /** @return list<string> */
    public function getPatterns(): array
    {
        return $this->data['patterns'] ?? [];
    }

    private function matches(string $name): bool
    {
        $matched = false;
        foreach ($this->patterns as $pattern) {
            if (str_starts_with($pattern, '!')) {
                if (fnmatch(substr($pattern, 1), $name)) {
                    return false;
                }
            } elseif (fnmatch($pattern, $name)) {
                $matched = true;
            }
        }

        return $matched;
    }

    /**
     * The branch and commit checked out in a directory that is a git working
     * tree, read from its files: no git command is run.
     *
     * @return array{branch: ?string, commit: ?string}|null
     */
    public static function gitCheckout(string $directory): ?array
    {
        $gitDir = $directory.'/.git';
        if (is_file($gitDir)) {
            // A worktree or a submodule: ".git" names the real directory.
            if (1 !== preg_match('~^gitdir:\s*(.+)$~m', (string) @file_get_contents($gitDir), $matches)) {
                return null;
            }
            $gitDir = str_starts_with($matches[1], '/') ? $matches[1] : $directory.'/'.$matches[1];
        }

        $head = is_dir($gitDir) ? @file_get_contents($gitDir.'/HEAD') : false;
        if (false === $head) {
            return null;
        }
        $head = trim($head);

        if (!str_starts_with($head, 'ref: ')) {
            return ['branch' => null, 'commit' => 1 === preg_match('~^[0-9a-f]{40,64}$~', $head) ? $head : null];
        }

        $ref = substr($head, 5);
        // A worktree keeps its HEAD; branches are in the repository it belongs to.
        $commonDir = is_file($gitDir.'/commondir') ? $gitDir.'/'.trim((string) file_get_contents($gitDir.'/commondir')) : $gitDir;
        $commit = null;

        foreach (array_unique([$gitDir, $commonDir]) as $dir) {
            if (is_file($dir.'/'.$ref)) {
                $commit = trim((string) file_get_contents($dir.'/'.$ref));
                break;
            }
            if (is_file($dir.'/packed-refs') && 1 === preg_match('~^([0-9a-f]{40,64}) '.preg_quote($ref, '~').'$~m', (string) file_get_contents($dir.'/packed-refs'), $matches)) {
                $commit = $matches[1];
                break;
            }
        }

        return [
            'branch' => str_starts_with($ref, 'refs/heads/') ? substr($ref, 11) : $ref,
            // A branch with no commit yet.
            'commit' => $commit ?: null,
        ];
    }
}
