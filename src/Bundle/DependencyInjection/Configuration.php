<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('wallet_kit');

        $treeBuilder->getRootNode()
            ->children()
                ->arrayNode('apple')
                    ->children()
                        ->scalarNode('certificatePath')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('certificatePassword')
                            // Empty passwords are allowed on purpose: unencrypted-scoped P12s exist.
                            ->isRequired()->info('May be empty when the P12 is not encryption-protected.')
                        ->end()
                        ->scalarNode('wwdrCertificatePath')->defaultNull()->end()
                        ->scalarNode('apnsKeyPath')->defaultNull()->end()
                        ->scalarNode('apnsKeyId')->defaultNull()->end()
                        ->scalarNode('apnsTeamId')->defaultNull()->end()
                        ->scalarNode('teamIdentifier')->defaultNull()->end()
                        ->scalarNode('passTypeIdentifier')->defaultNull()->end()
                        ->booleanNode('apnsSandbox')->defaultFalse()->end()
                        ->scalarNode('webServiceUrl')
                            ->defaultNull()
                            ->info('Public HTTPS base URL of the Apple Web Service ("webServiceURL" of the passes), e.g. https://example.com/wallet-kit/apple/. When null it is generated from the imported Apple routes, and left out of the passes when that is not possible (routes not imported, non-HTTPS URL such as http://localhost in CLI).')
                            ->validate()
                                ->ifTrue(static fn (mixed $url): bool => null !== $url && !str_starts_with((string) $url, 'https://'))
                                ->thenInvalid('The Apple webServiceUrl must be an https:// URL (Apple Wallet refuses other schemes), %s given.')
                            ->end()
                        ->end()
                        ->integerNode('pushBatchSize')->min(1)->defaultValue(500)->end()
                        ->integerNode('pushBatchInterval')->min(0)->defaultValue(300)->end()
                        ->arrayNode('passTypes')
                            ->info('Extra pass type identifiers, each signed with its own certificate (keyed by pass type identifier). The top-level certificate signs "passTypeIdentifier".')
                            ->useAttributeAsKey('passTypeIdentifier')
                            ->normalizeKeys(false)
                            ->arrayPrototype()
                                ->children()
                                    ->scalarNode('certificatePath')->isRequired()->cannotBeEmpty()->end()
                                    ->scalarNode('certificatePassword')->isRequired()->info('May be empty when the P12 is not encryption-protected.')->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('google')
                    ->children()
                        ->scalarNode('serviceAccountJsonPath')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('issuerId')
                            ->defaultNull()
                            ->info('Your Google Wallet issuer id: the recipient id of signed callbacks. Required to accept callbacks (they are rejected while null).')
                        ->end()
                        ->scalarNode('callbackKeysUrl')
                            ->defaultValue('https://pay.google.com/gp/m/issuer/keys')
                            ->info('Where Google publishes the root keys that sign Wallet callbacks.')
                        ->end()
                        // Google signs callbacks (ECv2SigningOnly), which the bundle verifies.
                        // This optional secret is an additional guard: when set, the callback
                        // URL must carry it as ?token=… (put it in callbackOptions.url).
                        ->scalarNode('secretToken')
                            ->defaultNull()
                            ->info('Optional shared secret expected in the callback URL query string (?token=...).')
                        ->end()
                        ->arrayNode('saveLinkOrigins')
                            ->info('Domains allowed to embed the "Add to Google Wallet" button ("origins" JWT claim), as scheme://host[:port].')
                            ->scalarPrototype()->end()
                            ->defaultValue([])
                        ->end()
                        ->integerNode('saveLinkTtl')
                            ->min(1)
                            ->defaultNull()
                            ->info('Optional save link lifetime in seconds ("exp" claim). Null keeps links valid indefinitely (emails, QR codes).')
                        ->end()
                        ->integerNode('apiBatchSize')->min(1)->defaultValue(50)->end()
                        ->integerNode('apiBatchInterval')->min(0)->defaultValue(60)->end()
                    ->end()
                ->end()
                ->arrayNode('samsung')
                    ->children()
                        ->scalarNode('partnerId')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('privateKeyPath')->isRequired()->cannotBeEmpty()->end()
                        ->scalarNode('certificateId')
                            ->isRequired()
                            ->cannotBeEmpty()
                            ->info('Your certificate identifier from the Samsung Partner site, used in every Authorization JWS header.')
                        ->end()
                        ->scalarNode('publicKeyPath')
                            ->defaultNull()
                            ->info('Samsung public certificate (PEM) — encrypts cdata/ctemplate tokens and verifies inbound notification JWS signatures. Leave null to skip verification (logged warning).')
                        ->end()
                        ->enumNode('region')->values(['us', 'eu', 'kr'])->defaultValue('eu')->end()
                        ->integerNode('apiBatchSize')->min(1)->defaultValue(100)->end()
                        ->integerNode('apiBatchInterval')->min(0)->defaultValue(30)->end()
                    ->end()
                ->end()
                ->scalarNode('route_prefix')->defaultValue('/wallet-kit')->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
