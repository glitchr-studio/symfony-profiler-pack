<?php

namespace Glitchr\ProfilerPack;

use Glitchr\ProfilerPack\DataCollector\LocaleDataCollector;
use Glitchr\ProfilerPack\DataCollector\OmnisenseDataCollector;
use Glitchr\ProfilerPack\DependencyInjection\AjaxReplacePass;
use Glitchr\ProfilerPack\Packagist\Catalogue;
use Glitchr\ProfilerPack\Twig\CatalogueExtension;
use Glitchr\ProfilerPack\Twig\ProfilerPackExtension;
use Glitchr\ProfilerPack\Twig\QueryOriginExtension;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Additions to Symfony's WebProfilerBundle: a floating web debug toolbar, a
 * locale panel, an Omnisense panel, the origin of Doctrine's queries, wider
 * profiler pages. Everything is added on top of the original templates, which
 * stay the ones their bundles ship.
 */
final class ProfilerPackBundle extends AbstractBundle
{
    protected string $extensionAlias = 'profiler_pack';

    /** The packages the Omnisense panel lists by default: the omni families and glitchr's own. */
    public const PACKAGES = ['glitchr/*', 'omni*/*', '!omnipay/*'];

    /** The vendors of the omni families that publish on Packagist, and glitchr. */
    public const CATALOGUE_VENDORS = [
        'glitchr', 'omniauth', 'omnibank', 'omnibill', 'omnibridge', 'omnibus', 'omnical', 'omnicrawl', 'omnidns',
        'omnidocs', 'omnidrive', 'omnifood', 'omnihub', 'omnilab', 'omnilang', 'omnilex', 'omnimap', 'omnimeet',
        'omnipack', 'omniplay', 'omnipost', 'omnipulse', 'omnischolar', 'omnisearch', 'omnisense', 'omnishield',
        'omnishow', 'omnisign', 'omnisong', 'omnistate', 'omnistay', 'omniticket', 'omnitrade', 'omnitravel',
    ];

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('floating')->defaultTrue()
                    ->info('The toolbar as a compact bar that floats over the page, in place of the strip across its bottom.')->end()
                ->booleanNode('draggable')->defaultTrue()
                    ->info('The floating toolbar moves by its handle; its place is remembered by the browser.')->end()
                ->booleanNode('resizable')->defaultTrue()
                    ->info('The floating toolbar is made narrower or wider by its left edge; its width is remembered.')->end()
                ->booleanNode('minimizable')->defaultTrue()
                    ->info('A double click on the left edge folds the floating toolbar, another unfolds it; one on the handle sends it to the other side.')->end()
                ->booleanNode('fixes')->defaultTrue()
                    ->info('No unstyled "Loading the web debug toolbar…" while the toolbar loads, and no script error from a block that has no details.')->end()
                ->scalarNode('hide_when')->defaultNull()
                    ->info('A CSS selector: while an element matches it, the toolbar is hidden (a page transition, say: "html.is-loading").')
                    ->validate()
                        ->ifTrue(static fn ($v) => \is_string($v) && 1 === preg_match('/[{}<>;]/', $v))
                        ->thenInvalid('"hide_when" is one CSS selector: no "{", "}", "<", ">" at its ends or ";" in it. Got %s.')
                    ->end()
                ->end()
                ->booleanNode('profiler_pages')->defaultTrue()
                    ->info('The profiler\'s pages take the whole width of the window.')->end()
                ->booleanNode('locale_panel')->defaultTrue()
                    ->info('A toolbar block and a profiler panel with the locale of the request, and a link per enabled locale when the route has a {_locale}.')->end()
                ->booleanNode('omnisense_panel')->defaultTrue()
                    ->info('A toolbar block and a profiler panel with the application\'s Composer package, the installed packages "packages" names, their version and commit, and those it could install.')->end()
                ->arrayNode('packages')
                    ->info('Shell patterns on the package names the Omnisense panel lists; one that starts with "!" leaves out what it matches.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue(self::PACKAGES)
                ->end()
                ->booleanNode('catalogue')->defaultTrue()
                    ->info('The Omnisense panel asks Packagist, when it is shown, for the packages that could be installed and the newer versions; kept a day in cache.app. false: no network at all.')->end()
                ->arrayNode('catalogue_vendors')
                    ->info('The Packagist vendors the panel offers packages of, besides the vendors of the packages listed; "packages" still filters what is offered.')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue(self::CATALOGUE_VENDORS)
                ->end()
                ->booleanNode('query_origin')->defaultTrue()
                    ->info('Doctrine\'s profiler panel says, under each query, the line of the application that asked for it; the backtraces it needs are collected (doctrine.dbal profiling_collect_backtrace) on every connection that does not set it.')->end()
                ->booleanNode('ajax_replace')->defaultNull()
                    ->info('true or false sets web_profiler.toolbar.ajax_replace (the toolbar follows AJAX requests); null leaves it as the application configured it.')->end()
            ->end()
        ;
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // twig.paths come before the bundles' own templates: these are found
        // first under @WebProfiler, and each begins with its original, still
        // reachable as @!WebProfiler.
        if (!$builder->hasExtension('twig')) {
            return;
        }

        $builder->prependExtensionConfig('twig', [
            'paths' => [$this->getPath().'/templates/bundles/WebProfilerBundle' => 'WebProfiler'],
        ]);

        if ($this->queryOrigin($builder)) {
            $builder->prependExtensionConfig('twig', [
                'paths' => [$this->getPath().'/templates/bundles/DoctrineBundle' => 'Doctrine'],
            ]);
            $this->collectQueryBacktraces($builder);
        }
    }

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $floating = $config['floating'];
        $options = [
            'floating' => $floating,
            'draggable' => $floating && $config['draggable'],
            'resizable' => $floating && $config['resizable'],
            'minimizable' => $floating && $config['minimizable'],
            'fixes' => $config['fixes'],
            'hide_when' => $config['hide_when'],
            'profiler_pages' => $config['profiler_pages'],
            'locale_panel' => $config['locale_panel'],
            'omnisense_panel' => $config['omnisense_panel'],
            'query_origin' => $config['query_origin'],
        ];

        $builder->setParameter('profiler_pack.options', $options);
        $builder->setParameter('profiler_pack.ajax_replace', $config['ajax_replace']);

        $services = $container->services();

        $services->set('profiler_pack.twig_extension', ProfilerPackExtension::class)
            ->args([param('profiler_pack.options')])
            ->tag('twig.extension');

        if ($config['locale_panel']) {
            $services->set('profiler_pack.locale_collector', LocaleDataCollector::class)
                ->args([
                    service('router')->nullOnInvalid(),
                    param('kernel.enabled_locales'),
                    param('kernel.default_locale'),
                ])
                ->tag('data_collector', [
                    'id' => LocaleDataCollector::NAME,
                    'template' => '@ProfilerPack/Collector/locale.html.twig',
                    'priority' => 200,
                ]);
        }

        if ($config['omnisense_panel']) {
            $services->set('profiler_pack.omnisense_collector', OmnisenseDataCollector::class)
                ->args([$config['packages'], param('kernel.project_dir'), $config['catalogue_vendors']])
                ->tag('data_collector', [
                    'id' => OmnisenseDataCollector::NAME,
                    'template' => '@ProfilerPack/Collector/omnisense.html.twig',
                    'priority' => -200,
                ]);

            if ($config['catalogue']) {
                $services->set('profiler_pack.catalogue', Catalogue::class)
                    ->args([service('http_client')->nullOnInvalid(), service('cache.app')->nullOnInvalid()]);
            }

            $services->set('profiler_pack.catalogue_twig_extension', CatalogueExtension::class)
                ->args([$config['catalogue'] ? service('profiler_pack.catalogue') : null])
                ->tag('twig.extension');
        }

        if ($config['query_origin'] && $this->queryOrigin($builder)) {
            $services->set('profiler_pack.query_origin_twig_extension', QueryOriginExtension::class)
                ->args([param('kernel.project_dir')])
                ->tag('twig.extension');
        }
    }

    /**
     * Whether the query origin applies: DoctrineBundle is there, its panel
     * with it (debug), and the application did not switch it off.
     */
    private function queryOrigin(ContainerBuilder $builder): bool
    {
        // kernel.bundles, not hasExtension(): the container given to loadExtension() has no extension registered.
        if (!isset($builder->getParameter('kernel.bundles')['DoctrineBundle']) || !$builder->getParameter('kernel.debug')) {
            return false;
        }

        foreach ($builder->getExtensionConfig($this->extensionAlias) as $config) {
            if (\array_key_exists('query_origin', $config) && false === $config['query_origin']) {
                return false;
            }
        }

        return true;
    }

    /**
     * profiling_collect_backtrace on every connection the application
     * configures, prepended: a connection that sets it keeps its own value.
     */
    private function collectQueryBacktraces(ContainerBuilder $builder): void
    {
        $connections = [];
        foreach ($builder->getExtensionConfig('doctrine') as $config) {
            $dbal = $config['dbal'] ?? null;
            if (!\is_array($dbal)) {
                continue;
            }

            if (\is_array($dbal['connections'] ?? null)) {
                $connections += array_fill_keys(array_keys($dbal['connections']), true);
            } elseif (array_diff_key($dbal, ['default_connection' => true, 'driver_schemes' => true, 'driver_scheme' => true, 'types' => true, 'type' => true])) {
                // One connection written at the root of dbal: DoctrineBundle names it after default_connection.
                $connections[\is_string($dbal['default_connection'] ?? null) ? $dbal['default_connection'] : 'default'] = true;
            }
        }

        if ($connections) {
            $builder->prependExtensionConfig('doctrine', [
                'dbal' => ['connections' => array_map(static fn () => ['profiling_collect_backtrace' => true], $connections)],
            ]);
        }
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new AjaxReplacePass());
    }
}
