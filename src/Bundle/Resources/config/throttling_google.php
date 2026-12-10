<?php

declare(strict_types=1);

use Jolicode\WalletKit\Bundle\Google\ThrottledGoogleDispatcher;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('wallet_kit.google.throttled_dispatcher', ThrottledGoogleDispatcher::class)
        ->args([
            service('messenger.default_bus'),
            service(PendingOperationRepositoryInterface::class),
            service('wallet_kit.serializer'),
        ])
    ;
    $services->alias(ThrottledGoogleDispatcher::class, 'wallet_kit.google.throttled_dispatcher');
};
