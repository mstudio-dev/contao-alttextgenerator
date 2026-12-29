<?php

declare(strict_types=1);

namespace Mstudio\ContaoAltTextGenerator\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('mstudio_contao_alt_text_generator');

        $treeBuilder->getRootNode()
            ->children()
                ->enumNode('provider')
                    ->values(['mistral', 'openai'])
                    ->defaultValue('mistral')
                ->end()
                ->scalarNode('model')
                    ->defaultNull()
                ->end()
                ->booleanNode('replace_existing_alt')
                    ->defaultFalse()
                ->end()
                ->booleanNode('warn_on_text_image')
                    ->defaultTrue()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
