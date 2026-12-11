<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Bundle\Controller\Samsung\SamsungCallbackController;
use Jolicode\WalletKit\Bundle\Processor\SamsungApiProcessor;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCallbackHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCardDataProviderInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungNotificationVerifier;
use Jolicode\WalletKit\Bundle\Samsung\SamsungRequestIdStore;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('wallet_kit.credentials.samsung', SamsungCredentials::class)
        ->args([
            param('wallet_kit.samsung.partner_id'),
            param('wallet_kit.samsung.private_key_path'),
            param('wallet_kit.samsung.certificate_id'),
            param('wallet_kit.samsung.public_key_path'),
            inline_service(SamsungRegionEnum::class)
                ->factory([SamsungRegionEnum::class, 'from'])
                ->args([param('wallet_kit.samsung.region')]),
        ])
    ;
    $services->alias(SamsungCredentials::class, 'wallet_kit.credentials.samsung');

    $services->set('wallet_kit.auth.samsung_request', SamsungRequestAuthenticator::class)
        ->args([
            service('wallet_kit.credentials.samsung'),
        ])
    ;
    $services->alias(SamsungRequestAuthenticator::class, 'wallet_kit.auth.samsung_request');

    $services->set('wallet_kit.samsung.client', SamsungWalletClient::class)
        ->args([
            service('http_client'),
            service('wallet_kit.serializer'),
            service('wallet_kit.auth.samsung_request'),
            service('wallet_kit.credentials.samsung'),
        ])
    ;
    $services->alias(SamsungWalletClient::class, 'wallet_kit.samsung.client');

    $services->set('wallet_kit.processor.samsung_api', SamsungApiProcessor::class)
        ->args([
            service(SamsungWalletClient::class),
            service('wallet_kit.serializer'),
            service('logger')->nullOnInvalid(),
            param('wallet_kit.samsung.callback.allowed_hosts'),
        ])
        ->tag('wallet_kit.pending_operation_processor', ['platform' => 'samsung'])
    ;

    $services->set('wallet_kit.samsung.notification_verifier', SamsungNotificationVerifier::class)
        ->args([
            param('wallet_kit.samsung.public_key_path'),
            param('wallet_kit.samsung.partner_id'),
            param('wallet_kit.samsung.callback.certificate_id'),
            param('wallet_kit.samsung.callback.max_clock_skew'),
            param('wallet_kit.samsung.callback.accept_relative_path'),
            service('logger')->nullOnInvalid(),
            param('wallet_kit.samsung.callback.allow_unverified_requests'),
        ])
    ;

    $services->set('wallet_kit.samsung.request_id_store', SamsungRequestIdStore::class)
        ->args([
            service('cache.app')->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
            service('lock.factory')->nullOnInvalid(),
        ])
    ;

    $services->set('wallet_kit.samsung.card_tokenizer', SamsungCardTokenizer::class)
        ->args([
            service('wallet_kit.credentials.samsung'),
        ])
    ;
    $services->alias(SamsungCardTokenizer::class, 'wallet_kit.samsung.card_tokenizer');

    $services->set('wallet_kit.controller.samsung_callback', SamsungCallbackController::class)
        ->args([
            service('wallet_kit.samsung.notification_verifier'),
            service(SamsungCallbackHandlerInterface::class)->nullOnInvalid(),
            service(SamsungCardDataProviderInterface::class)->nullOnInvalid(),
            service('wallet_kit.samsung.card_tokenizer'),
            service('wallet_kit.serializer'),
            service('wallet_kit.samsung.request_id_store'),
            param('wallet_kit.samsung.callback.card_data_format'),
            param('wallet_kit.samsung.callback.replay_window'),
            service('logger')->nullOnInvalid(),
            service(SamsungActionHandlerInterface::class)->nullOnInvalid(),
        ])
        ->tag('controller.service_arguments')
    ;
    // Routes reference the controller by class name.
    $services->alias(SamsungCallbackController::class, 'wallet_kit.controller.samsung_callback')->public();
};
