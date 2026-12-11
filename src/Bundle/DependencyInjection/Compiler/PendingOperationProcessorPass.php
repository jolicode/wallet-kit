<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\DependencyInjection\Compiler;

use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * Processors are looked up by platform (a service locator indexed by the tag's
 * "platform" attribute): a tag without a valid platform would silently index the
 * processor by its service id, where the Messenger handler never finds it.
 */
final class PendingOperationProcessorPass implements CompilerPassInterface
{
    public const TAG = 'wallet_kit.pending_operation_processor';

    public function process(ContainerBuilder $container): void
    {
        $platforms = [];

        foreach ($container->findTaggedServiceIds(self::TAG) as $serviceId => $tags) {
            foreach ($tags as $attributes) {
                $platform = \array_key_exists('platform', $attributes) ? $attributes['platform'] : null;

                if (!\is_string($platform) || null === WalletPlatformEnum::tryFrom($platform)) {
                    throw new InvalidArgumentException(\sprintf('The "%s" tag of service "%s" needs a "platform" attribute, one of "%s".', self::TAG, $serviceId, implode('", "', array_map(static fn (WalletPlatformEnum $case): string => $case->value, WalletPlatformEnum::cases()))));
                }

                if (\array_key_exists($platform, $platforms) && $platforms[$platform] !== $serviceId) {
                    throw new InvalidArgumentException(\sprintf('Services "%s" and "%s" are both tagged "%s" for platform "%s": only one processor per platform is allowed.', $platforms[$platform], $serviceId, self::TAG, $platform));
                }

                $platforms[$platform] = $serviceId;
            }
        }
    }
}
