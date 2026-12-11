<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;
use Jolicode\WalletKit\Api\IssuanceHelper;
use Jolicode\WalletKit\Bundle\WalletContextFactory;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('wallet_kit.context_factory', WalletContextFactory::class)
        ->args([
            service('router')->nullOnInvalid(),
            service(AppleCredentials::class)->nullOnInvalid(),
            service(GoogleCredentials::class)->nullOnInvalid(),
            service(SamsungCredentials::class)->nullOnInvalid(),
            param('wallet_kit.route_prefix'),
            param('wallet_kit.apple.web_service_url'),
            param('wallet_kit.google.defaults'),
            param('wallet_kit.samsung.defaults'),
        ])
    ;

    $services->alias(WalletContextFactory::class, 'wallet_kit.context_factory');

    // The Google save link generator only exists when the google platform is configured.
    $services->set('wallet_kit.issuance_helper', IssuanceHelper::class)
        ->args([
            service(GoogleSaveLinkGenerator::class)->nullOnInvalid(),
        ])
    ;
    $services->alias(IssuanceHelper::class, 'wallet_kit.issuance_helper');
};
