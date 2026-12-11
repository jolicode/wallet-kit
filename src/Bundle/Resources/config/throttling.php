<?php

declare(strict_types=1);

use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsHandler;
use Jolicode\WalletKit\Bundle\Repository\DoctrinePendingOperationRepository;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // NOTE: platform processors are registered by apple.php / google.php / samsung.php,
    // the platform dispatchers by throttling_{apple,google,samsung}.php (each loaded only
    // when its platform is configured). This file is loaded only when Doctrine +
    // Messenger + at least one platform are available, per WalletKitExtension.

    // Repository
    $services->set('wallet_kit.pending_operation_repository', DoctrinePendingOperationRepository::class)
        ->args([
            service('doctrine.orm.entity_manager'),
        ])
    ;
    $services->alias(PendingOperationRepositoryInterface::class, 'wallet_kit.pending_operation_repository');

    // Messenger handler
    $services->set('wallet_kit.messenger.handler.process_pending_operations', ProcessPendingOperationsHandler::class)
        ->args([
            service(PendingOperationRepositoryInterface::class),
            service('messenger.default_bus'),
            // Processors keyed by platform. Lazy: a processor (and its client,
            // credentials) is only built when a batch of its platform is processed,
            // so one broken platform cannot break the others.
            tagged_locator('wallet_kit.pending_operation_processor', 'platform'),
            param('wallet_kit.batch_config'),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('messenger.message_handler')
    ;
};
