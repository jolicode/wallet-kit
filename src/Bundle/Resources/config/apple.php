<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Apple\ApplePassBundler;
use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Apple\ApplePassPackagerRegistry;
use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Api\Auth\ApnsAuthenticatorInterface;
use Jolicode\WalletKit\Api\Auth\AppleApnsCertificateAuthenticator;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtAuthenticator;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Bundle\Apple\ApplePassProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\ApplePersonalizationHandlerInterface;
use Jolicode\WalletKit\Bundle\Apple\AppleRegistrationHandlerInterface;
use Jolicode\WalletKit\Bundle\Controller\Apple\AppleWebServiceController;
use Jolicode\WalletKit\Bundle\Processor\ApplePushProcessor;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('wallet_kit.credentials.apple', AppleCredentials::class)
        ->args([
            param('wallet_kit.apple.certificate_path'),
            param('wallet_kit.apple.certificate_password'),
            param('wallet_kit.apple.wwdr_certificate_path'),
            param('wallet_kit.apple.apns_key_path'),
            param('wallet_kit.apple.apns_key_id'),
            param('wallet_kit.apple.apns_team_id'),
            param('wallet_kit.apple.team_identifier'),
            param('wallet_kit.apple.pass_type_identifier'),
            param('wallet_kit.apple.apns_certificate_path'),
            param('wallet_kit.apple.apns_certificate_password'),
        ])
    ;
    $services->alias(AppleCredentials::class, 'wallet_kit.credentials.apple');

    $services->set('wallet_kit.auth.apple_apns_jwt', AppleApnsJwtProvider::class)
        ->args([
            service('wallet_kit.credentials.apple'),
        ])
    ;
    $services->alias(AppleApnsJwtProvider::class, 'wallet_kit.auth.apple_apns_jwt');

    $services->set('wallet_kit.auth.apple_apns_jwt_authenticator', AppleApnsJwtAuthenticator::class)
        ->args([
            service('wallet_kit.auth.apple_apns_jwt'),
        ])
    ;

    // Extra pass type identifiers (wallet_kit.apple.passTypes) are added by the extension.
    $services->set('wallet_kit.auth.apple_apns_certificate', AppleApnsCertificateAuthenticator::class)
        ->args([
            service('wallet_kit.credentials.apple'),
            [],
        ])
    ;
    // "wallet_kit.apple.apns_authenticator" is aliased by the extension (apnsAuth).
    $services->alias(ApnsAuthenticatorInterface::class, 'wallet_kit.apple.apns_authenticator');

    $services->set('wallet_kit.apple.packager', ApplePassPackager::class)
        ->args([
            service('wallet_kit.serializer'),
            service('wallet_kit.credentials.apple'),
            param('wallet_kit.apple.strict_image_validation'),
        ])
    ;
    $services->alias(ApplePassPackager::class, 'wallet_kit.apple.packager');

    $services->set('wallet_kit.apple.bundler', ApplePassBundler::class);
    $services->alias(ApplePassBundler::class, 'wallet_kit.apple.bundler');

    // Extra pass type identifiers (wallet_kit.apple.passTypes) are added by the extension.
    $services->set('wallet_kit.apple.packager_registry', ApplePassPackagerRegistry::class)
        ->args([
            [],
            service('wallet_kit.apple.packager'),
            param('wallet_kit.apple.pass_type_identifier'),
        ])
    ;
    $services->alias(ApplePassPackagerRegistry::class, 'wallet_kit.apple.packager_registry');

    $services->set('wallet_kit.apple.push_notifier', ApplePushNotifier::class)
        ->args([
            service('http_client'),
            service('wallet_kit.apple.apns_authenticator'),
            param('wallet_kit.apple.apns_sandbox'),
        ])
    ;
    $services->alias(ApplePushNotifier::class, 'wallet_kit.apple.push_notifier');

    $services->set('wallet_kit.processor.apple_push', ApplePushProcessor::class)
        ->args([
            service(ApplePushNotifier::class),
            service(PassRegistrationRepositoryInterface::class),
        ])
        ->tag('wallet_kit.pending_operation_processor', ['platform' => 'apple'])
    ;

    $services->set('wallet_kit.controller.apple_web_service', AppleWebServiceController::class)
        ->args([
            service(PassRegistrationRepositoryInterface::class),
            service(ApplePassProviderInterface::class),
            service('wallet_kit.apple.packager_registry'),
            service(AppleRegistrationHandlerInterface::class)->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
            service(ApplePersonalizationHandlerInterface::class)->nullOnInvalid(),
        ])
        ->tag('controller.service_arguments')
    ;
    // Routes reference the controller by class name.
    $services->alias(AppleWebServiceController::class, 'wallet_kit.controller.apple_web_service')->public();
};
