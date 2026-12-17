<?php

declare(strict_types=1);

use Jolicode\WalletKit\Bundle\Command\RestoreDisabledRegistrationsCommand;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    // Loaded with apple.php, only when symfony/console is installed.
    $services->set('wallet_kit.command.restore_disabled_registrations', RestoreDisabledRegistrationsCommand::class)
        ->args([
            service(PassRegistrationRepositoryInterface::class),
        ])
        ->tag('console.command', ['command' => RestoreDisabledRegistrationsCommand::NAME])
    ;
};
