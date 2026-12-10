<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Serializer\Serializer;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // The bundle never uses the application "serializer": it does not carry the
    // wallet-kit normalizers, so its generic ObjectNormalizer would produce
    // payloads none of the wallet platforms accept.
    $services->set('wallet_kit.serializer', Serializer::class)
        ->factory([WalletSerializerFactory::class, 'create'])
    ;
};
