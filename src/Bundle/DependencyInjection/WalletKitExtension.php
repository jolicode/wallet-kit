<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\DependencyInjection;

use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungButtonTracking;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;

final class WalletKitExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('wallet_kit.route_prefix', $config['route_prefix']);
        // Read by the always-loaded context factory, overridden below when Apple is configured.
        $container->setParameter('wallet_kit.apple.web_service_url', null);
        $container->setParameter('wallet_kit.google.defaults', null);
        $container->setParameter('wallet_kit.samsung.defaults', null);

        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));

        $loader->load('context.php');
        $loader->load('serializer.php');

        $batchConfig = [];

        if (\array_key_exists('apple', $config)) {
            $appleConfig = $config['apple'];
            $container->setParameter('wallet_kit.apple.certificate_path', $appleConfig['certificatePath']);
            $container->setParameter('wallet_kit.apple.certificate_password', $appleConfig['certificatePassword']);
            $container->setParameter('wallet_kit.apple.wwdr_certificate_path', $appleConfig['wwdrCertificatePath']);
            $container->setParameter('wallet_kit.apple.apns_key_path', $appleConfig['apnsKeyPath']);
            $container->setParameter('wallet_kit.apple.apns_key_id', $appleConfig['apnsKeyId']);
            $container->setParameter('wallet_kit.apple.apns_team_id', $appleConfig['apnsTeamId']);
            $container->setParameter('wallet_kit.apple.team_identifier', $appleConfig['teamIdentifier']);
            $container->setParameter('wallet_kit.apple.pass_type_identifier', $appleConfig['passTypeIdentifier']);
            $container->setParameter('wallet_kit.apple.apns_certificate_path', $appleConfig['apnsCertificatePath']);
            $container->setParameter('wallet_kit.apple.apns_certificate_password', $appleConfig['apnsCertificatePassword']);
            // Only a sandbox opt-in reaches the (deprecated) notifier argument.
            $container->setParameter('wallet_kit.apple.apns_sandbox', true === $appleConfig['apnsSandbox'] ? true : null);
            $container->setParameter('wallet_kit.apple.web_service_url', $appleConfig['webServiceUrl']);
            $container->setParameter('wallet_kit.apple.push_batch_size', $appleConfig['pushBatchSize']);
            $container->setParameter('wallet_kit.apple.strict_image_validation', $appleConfig['strictImageValidation']);

            $loader->load('apple.php');

            if (ContainerBuilder::willBeAvailable('symfony/console', Command::class, ['jolicode/wallet-kit'])) {
                $loader->load('apple_command.php');
            }

            $this->registerApplePassTypes($container, $appleConfig['passTypes'] ?? []);
            $this->selectApnsAuthenticator($container, $appleConfig);

            $batchConfig['apple'] = [
                'pushBatchSize' => $appleConfig['pushBatchSize'],
                'pushBatchInterval' => $appleConfig['pushBatchInterval'],
            ];
        }

        if (\array_key_exists('google', $config)) {
            $googleConfig = $config['google'];
            $container->setParameter('wallet_kit.google.service_account_json_path', $googleConfig['serviceAccountJsonPath']);
            $container->setParameter('wallet_kit.google.secret_token', $googleConfig['secretToken']);
            $container->setParameter('wallet_kit.google.issuer_id', null === $googleConfig['issuerId'] ? null : (string) $googleConfig['issuerId']);
            $container->setParameter('wallet_kit.google.callback_keys_url', $googleConfig['callbackKeysUrl']);
            $container->setParameter('wallet_kit.google.save_link_origins', array_values($googleConfig['saveLinkOrigins']));
            $container->setParameter('wallet_kit.google.save_link_ttl', $googleConfig['saveLinkTtl']);
            $container->setParameter('wallet_kit.google.defaults', [
                'issuerName' => $googleConfig['issuerName'],
                'defaultReviewStatus' => $googleConfig['defaultReviewStatus'],
                'defaultObjectState' => $googleConfig['defaultObjectState'],
            ]);

            $loader->load('google.php');

            if (null === $googleConfig['issuerId']) {
                // No recipient id → signatures cannot be verified; the controller
                // then rejects callbacks (fail closed) when a handler is registered.
                $container->removeDefinition('wallet_kit.google.callback_verifier');
            }

            $batchConfig['google'] = [
                'apiBatchSize' => $googleConfig['apiBatchSize'],
                'apiBatchInterval' => $googleConfig['apiBatchInterval'],
            ];
        }

        if (\array_key_exists('samsung', $config)) {
            $samsungConfig = $config['samsung'];
            $container->setParameter('wallet_kit.samsung.partner_id', $samsungConfig['partnerId']);
            $container->setParameter('wallet_kit.samsung.private_key_path', $samsungConfig['privateKeyPath']);
            $container->setParameter('wallet_kit.samsung.certificate_id', $samsungConfig['certificateId']);
            $container->setParameter('wallet_kit.samsung.public_key_path', $samsungConfig['publicKeyPath']);
            $container->setParameter('wallet_kit.samsung.region', $samsungConfig['region']);
            $container->setParameter('wallet_kit.samsung.defaults', [
                'language' => $samsungConfig['language'],
                'providerName' => $samsungConfig['providerName'],
                'appLinkLogo' => $samsungConfig['appLinkLogo'],
                'appLinkName' => $samsungConfig['appLinkName'],
                'appLinkData' => $samsungConfig['appLinkData'],
            ]);

            $callbackConfig = $samsungConfig['callback'];

            if ('cdata' === $callbackConfig['cardDataFormat'] && null === $samsungConfig['publicKeyPath']) {
                throw new InvalidConfigurationException('The Samsung "callback.cardDataFormat" "cdata" requires "samsung.publicKeyPath": cdata tokens are encrypted to Samsung\'s public certificate. Use "auto" or "card", or set publicKeyPath.');
            }

            $container->setParameter('wallet_kit.samsung.callback.certificate_id', null === $callbackConfig['certificateId'] ? null : (string) $callbackConfig['certificateId']);
            $container->setParameter('wallet_kit.samsung.callback.accept_relative_path', $callbackConfig['acceptRelativePath']);
            $container->setParameter('wallet_kit.samsung.callback.max_clock_skew', $callbackConfig['maxClockSkew']);
            // A token stays acceptable for ±maxClockSkew, so remember request ids for the whole window.
            $container->setParameter('wallet_kit.samsung.callback.replay_window', 2 * $callbackConfig['maxClockSkew']);
            $container->setParameter('wallet_kit.samsung.callback.card_data_format', $callbackConfig['cardDataFormat']);
            $container->setParameter('wallet_kit.samsung.callback.allow_unverified_requests', $callbackConfig['allowUnverifiedRequests']);
            $container->setParameter('wallet_kit.samsung.callback.allowed_hosts', array_values($callbackConfig['allowedHosts']));

            $loader->load('samsung.php');

            $this->registerSamsungButtonTracking($container, $samsungConfig['button']);

            $batchConfig['samsung'] = [
                'apiBatchSize' => $samsungConfig['apiBatchSize'],
                'apiBatchInterval' => $samsungConfig['apiBatchInterval'],
            ];
        }

        $container->setParameter('wallet_kit.batch_config', $batchConfig);

        // The throttling stack is only loadable when every hard dependency is present:
        // the pending-operation repository needs Doctrine, the handler needs Messenger
        // and at least one platform processor must exist (they are gated per platform).
        $messengerAvailable = ContainerBuilder::willBeAvailable('symfony/messenger', MessageBusInterface::class, ['jolicode/wallet-kit']);

        // NOTE: doctrine is checked through the DoctrineBundle class, because the
        // bare EntityManagerInterface also exists when only doctrine/orm is installed
        // (the "service doctrine.orm.entity_manager" would then be missing at runtime).
        // Passing the class by string keeps static analysis happy on installs
        // where doctrine/doctrine-bundle is not a dependency (dev/test contexts).
        $doctrineBundleClass = 'Doctrine\\Bundle\\DoctrineBundle\\DoctrineBundle';
        $doctrineAvailable = ContainerBuilder::willBeAvailable('doctrine/doctrine-bundle', $doctrineBundleClass, ['jolicode/wallet-kit']);

        if ($messengerAvailable && $doctrineAvailable) {
            $consoleAvailable = ContainerBuilder::willBeAvailable('symfony/console', Command::class, ['jolicode/wallet-kit']);

            $this->loadThrottling($loader, $batchConfig, $consoleAvailable);
        }
    }

    /**
     * Loads the throttling core, then one dispatcher per configured platform: a
     * dispatcher of a platform that is not configured would reference services
     * (processor, client…) that do not exist.
     *
     * @param array<string, array<string, int>> $batchConfig keyed by configured platform
     */
    private function loadThrottling(PhpFileLoader $loader, array $batchConfig, bool $consoleAvailable): void
    {
        if ([] === $batchConfig) {
            return;
        }

        $loader->load('throttling.php');

        foreach (['apple', 'google', 'samsung'] as $platform) {
            if (\array_key_exists($platform, $batchConfig)) {
                $loader->load(\sprintf('throttling_%s.php', $platform));
            }
        }

        if ($consoleAvailable) {
            $loader->load('throttling_command.php');
        }
    }

    /**
     * @param array{apnsAuth: ?string, apnsKeyPath: ?string, apnsKeyId: ?string, apnsTeamId: ?string} $appleConfig
     */
    private function selectApnsAuthenticator(ContainerBuilder $container, array $appleConfig): void
    {
        $hasJwtKey = null !== $appleConfig['apnsKeyPath'] && null !== $appleConfig['apnsKeyId'] && null !== $appleConfig['apnsTeamId'];
        $mode = $appleConfig['apnsAuth'] ?? ($hasJwtKey ? 'jwt' : 'certificate');

        if ('jwt' === $mode && !$hasJwtKey) {
            throw new InvalidConfigurationException('The Apple "apnsAuth" "jwt" requires "apnsKeyPath", "apnsKeyId" and "apnsTeamId". Set them, or use "certificate" to push with the pass type certificate.');
        }

        $container->setAlias(
            'wallet_kit.apple.apns_authenticator',
            'jwt' === $mode ? 'wallet_kit.auth.apple_apns_jwt_authenticator' : 'wallet_kit.auth.apple_apns_certificate',
        );
    }

    /**
     * Registers the "Add to Samsung Wallet" button tracking when the partner code
     * and both tracking URLs are configured (Samsung requires both events).
     *
     * @param array{partnerCode: ?string, rdClickUrl: ?string, rdImpressionUrl: ?string} $button
     */
    private function registerSamsungButtonTracking(ContainerBuilder $container, array $button): void
    {
        $set = array_filter($button, static fn (mixed $value): bool => null !== $value && '' !== $value);

        if ([] === $set) {
            return;
        }

        if (3 !== \count($set)) {
            throw new InvalidConfigurationException('The Samsung "button" settings "partnerCode", "rdClickUrl" and "rdImpressionUrl" must be set together: Samsung requires both impression and click tracking.');
        }

        foreach (['rdClickUrl', 'rdImpressionUrl'] as $key) {
            if (!str_starts_with((string) $button[$key], 'https://')) {
                throw new InvalidConfigurationException(\sprintf('The Samsung "button.%s" must be an HTTPS URL.', $key));
            }
        }

        $container->setDefinition('wallet_kit.samsung.button_tracking', new Definition(SamsungButtonTracking::class, [
            (string) $button['partnerCode'],
            (string) $button['rdClickUrl'],
            (string) $button['rdImpressionUrl'],
        ]));
        $container->setAlias(SamsungButtonTracking::class, 'wallet_kit.samsung.button_tracking');
    }

    /**
     * One credentials + packager pair per extra pass type identifier, collected
     * in the packager registry used by the Apple Web Service controller, and in
     * the certificate APNs authenticator (one TLS identity per APNs topic).
     *
     * @param array<string, array{certificatePath: string, certificatePassword: string}> $passTypes
     */
    private function registerApplePassTypes(ContainerBuilder $container, array $passTypes): void
    {
        $packagers = [];
        $credentials = [];

        foreach ($passTypes as $passTypeIdentifier => $passType) {
            $suffix = '.' . $passTypeIdentifier;

            $container->setDefinition('wallet_kit.credentials.apple' . $suffix, new Definition(AppleCredentials::class, [
                $passType['certificatePath'],
                $passType['certificatePassword'],
                '%wallet_kit.apple.wwdr_certificate_path%',
                '%wallet_kit.apple.apns_key_path%',
                '%wallet_kit.apple.apns_key_id%',
                '%wallet_kit.apple.apns_team_id%',
                '%wallet_kit.apple.team_identifier%',
                $passTypeIdentifier,
            ]));

            $container->setDefinition('wallet_kit.apple.packager' . $suffix, new Definition(ApplePassPackager::class, [
                new Reference('wallet_kit.serializer'),
                new Reference('wallet_kit.credentials.apple' . $suffix),
                '%wallet_kit.apple.strict_image_validation%',
            ]));

            $packagers[$passTypeIdentifier] = new Reference('wallet_kit.apple.packager' . $suffix);
            $credentials[$passTypeIdentifier] = new Reference('wallet_kit.credentials.apple' . $suffix);
        }

        $container->getDefinition('wallet_kit.apple.packager_registry')->replaceArgument(0, $packagers);
        $container->getDefinition('wallet_kit.auth.apple_apns_certificate')->replaceArgument(1, $credentials);
    }
}
