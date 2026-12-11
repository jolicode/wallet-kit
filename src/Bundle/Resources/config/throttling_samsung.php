<?php

declare(strict_types=1);

use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Samsung\ThrottledSamsungDispatcher;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('wallet_kit.samsung.throttled_dispatcher', ThrottledSamsungDispatcher::class)
        ->args([
            service('messenger.default_bus'),
            service(PendingOperationRepositoryInterface::class),
            service('wallet_kit.serializer'),
            param('wallet_kit.samsung.callback.allowed_hosts'),
        ])
    ;
    $services->alias(ThrottledSamsungDispatcher::class, 'wallet_kit.samsung.throttled_dispatcher');
};
