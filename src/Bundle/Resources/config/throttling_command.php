<?php

declare(strict_types=1);

use Jolicode\WalletKit\Bundle\Command\ListFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Command\PurgeFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Command\RecoverPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Command\RetryFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_locator;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Loaded with throttling.php, only when symfony/console is installed.
    // The processor locators only answer has(): no processor is built by a command.
    $services->set('wallet_kit.command.recover_pending_operations', RecoverPendingOperationsCommand::class)
        ->args([
            service(PendingOperationRepositoryInterface::class),
            service('messenger.default_bus'),
            tagged_locator('wallet_kit.pending_operation_processor', 'platform'),
        ])
        ->tag('console.command', ['command' => RecoverPendingOperationsCommand::NAME])
    ;

    $services->set('wallet_kit.command.list_failed_pending_operations', ListFailedPendingOperationsCommand::class)
        ->args([
            service(PendingOperationRepositoryInterface::class),
        ])
        ->tag('console.command', ['command' => ListFailedPendingOperationsCommand::NAME])
    ;

    $services->set('wallet_kit.command.retry_failed_pending_operations', RetryFailedPendingOperationsCommand::class)
        ->args([
            service(PendingOperationRepositoryInterface::class),
            service('messenger.default_bus'),
            tagged_locator('wallet_kit.pending_operation_processor', 'platform'),
        ])
        ->tag('console.command', ['command' => RetryFailedPendingOperationsCommand::NAME])
    ;

    $services->set('wallet_kit.command.purge_failed_pending_operations', PurgeFailedPendingOperationsCommand::class)
        ->args([
            service(PendingOperationRepositoryInterface::class),
        ])
        ->tag('console.command', ['command' => PurgeFailedPendingOperationsCommand::NAME])
    ;
};
