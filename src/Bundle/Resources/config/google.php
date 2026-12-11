<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\GoogleOAuth2Authenticator;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;
use Jolicode\WalletKit\Api\Google\GoogleWalletClient;
use Jolicode\WalletKit\Bundle\Controller\Google\GoogleCallbackController;
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackHandlerInterface;
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackNonceStore;
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackVerifier;
use Jolicode\WalletKit\Bundle\Google\GoogleSigningKeyProviderInterface;
use Jolicode\WalletKit\Bundle\Google\HttpGoogleSigningKeyProvider;
use Jolicode\WalletKit\Bundle\Processor\GoogleApiProcessor;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('wallet_kit.credentials.google', GoogleCredentials::class)
        ->args([
            param('wallet_kit.google.service_account_json_path'),
        ])
    ;
    $services->alias(GoogleCredentials::class, 'wallet_kit.credentials.google');

    $services->set('wallet_kit.auth.google_oauth2', GoogleOAuth2Authenticator::class)
        ->args([
            service('http_client'),
            service('wallet_kit.credentials.google'),
        ])
    ;
    $services->alias(GoogleOAuth2Authenticator::class, 'wallet_kit.auth.google_oauth2');

    $services->set('wallet_kit.google.client', GoogleWalletClient::class)
        ->args([
            service('http_client'),
            service('wallet_kit.serializer'),
            service('wallet_kit.auth.google_oauth2'),
        ])
    ;
    $services->alias(GoogleWalletClient::class, 'wallet_kit.google.client');

    $services->set('wallet_kit.processor.google_api', GoogleApiProcessor::class)
        ->args([
            service(GoogleWalletClient::class),
            service('wallet_kit.serializer'),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('wallet_kit.pending_operation_processor', ['platform' => 'google'])
    ;

    $services->set('wallet_kit.google.save_link_generator', GoogleSaveLinkGenerator::class)
        ->args([
            service('wallet_kit.serializer'),
            service('wallet_kit.credentials.google'),
            param('wallet_kit.google.save_link_origins'),
            param('wallet_kit.google.save_link_ttl'),
        ])
    ;
    $services->alias(GoogleSaveLinkGenerator::class, 'wallet_kit.google.save_link_generator');

    $services->set('wallet_kit.google.signing_key_provider', HttpGoogleSigningKeyProvider::class)
        ->args([
            service('http_client'),
            param('wallet_kit.google.callback_keys_url'),
            service('cache.app')->nullOnInvalid(),
        ])
    ;
    $services->alias(GoogleSigningKeyProviderInterface::class, 'wallet_kit.google.signing_key_provider');

    // Removed by the extension when no issuerId is configured.
    $services->set('wallet_kit.google.callback_verifier', GoogleCallbackVerifier::class)
        ->args([
            service('wallet_kit.google.signing_key_provider'),
            param('wallet_kit.google.issuer_id'),
            service('logger')->nullOnInvalid(),
        ])
    ;

    $services->set('wallet_kit.google.callback_nonce_store', GoogleCallbackNonceStore::class)
        ->args([
            service('cache.app')->nullOnInvalid(),
            service('logger')->nullOnInvalid(),
            service('lock.factory')->nullOnInvalid(),
        ])
    ;

    $services->set('wallet_kit.controller.google_callback', GoogleCallbackController::class)
        ->args([
            service(GoogleCallbackHandlerInterface::class)->nullOnInvalid(),
            service('wallet_kit.google.callback_verifier')->nullOnInvalid(),
            service('wallet_kit.google.callback_nonce_store'),
            param('wallet_kit.google.secret_token'),
            service('logger')->nullOnInvalid(),
        ])
        ->tag('controller.service_arguments')
    ;
    // Routes reference the controller by class name.
    $services->alias(GoogleCallbackController::class, 'wallet_kit.controller.google_callback')->public();
};
