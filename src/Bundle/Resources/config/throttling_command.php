<?php

declare(strict_types=1);

use Jolicode\WalletKit\Bundle\Command\RecoverPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Repository\PendingOperationRepositoryInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Loaded with throttling.php, only when symfony/console is installed.
    $services->set('wallet_kit.command.recover_pending_operations', RecoverPendingOperationsCommand::class)
        ->args([
            service(PendingOperationRepositoryInterface::class),
            service('messenger.default_bus'),
        ])
        ->tag('console.command', ['command' => RecoverPendingOperationsCommand::NAME])
    ;
};
