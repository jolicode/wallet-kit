<?php

declare(strict_types=1);

use Jolicode\WalletKit\Bundle\Push\ThrottledPushDispatcher;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('wallet_kit.push.throttled_dispatcher', ThrottledPushDispatcher::class)
        ->args([
            service('messenger.default_bus'),
            service(PendingOperationRepositoryInterface::class),
            service(PassRegistrationRepositoryInterface::class),
            param('wallet_kit.apple.push_batch_size'),
        ])
    ;
    $services->alias(ThrottledPushDispatcher::class, 'wallet_kit.push.throttled_dispatcher');
};
