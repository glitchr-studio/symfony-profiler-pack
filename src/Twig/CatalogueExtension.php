<?php

namespace Glitchr\ProfilerPack\Twig;

use Glitchr\ProfilerPack\DataCollector\OmnisenseDataCollector;
use Glitchr\ProfilerPack\Packagist\Catalogue;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * What the Omnisense panel offers besides what is installed, read from
 * Packagist when the panel is rendered: never while a request is collected,
 * never for the toolbar.
 */
final class CatalogueExtension extends AbstractExtension
{
    public function __construct(private ?Catalogue $catalogue = null)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('profiler_pack_catalogue', $this->catalogue(...)),
        ];
    }

    /**
     * The packages the application could install, by vendor; the newer
     * stable version of those installed, by name; the vendors Packagist could
     * not be asked about.
     *
     * @return array{enabled: bool, available: array<string, list<array{name: string, version: string, version_normalized: string, description: string}>>, updates: array<string, string>, missing: list<string>}
     */
    public function catalogue(OmnisenseDataCollector $collector): array
    {
        $result = ['enabled' => null !== $this->catalogue, 'available' => [], 'updates' => [], 'missing' => []];
        if (null === $this->catalogue) {
            return $result;
        }

        $catalogue = $this->catalogue->packages($collector->getCatalogueVendors());
        $result['missing'] = $catalogue['missing'];

        $installed = [];
        foreach ($collector->getPackages() as $package) {
            $installed[$package['name']] = $package['version_normalized'] ?? '';
        }

        foreach ($catalogue['packages'] as $name => $package) {
            if (isset($installed[$name])) {
                // A branch install (dev-main, 1.x-dev) is not compared: it follows its branch.
                if (1 === preg_match('~^\d+(\.\d+)*$~', $installed[$name]) && version_compare($package['version_normalized'], $installed[$name], '>')) {
                    $result['updates'][$name] = $package['version'];
                }
            } elseif (!$collector->isKnown($name) && $collector->matches($name)) {
                $result['available'][strstr($name, '/', true) ?: $name][] = $package;
            }
        }

        return $result;
    }
}
