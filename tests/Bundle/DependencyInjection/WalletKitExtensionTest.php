<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\DependencyInjection;

use Doctrine\ORM\EntityManagerInterface;
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;
use Jolicode\WalletKit\Api\IssuanceHelper;
use Jolicode\WalletKit\Api\Samsung\SamsungButtonTracking;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Bundle\Command\ListFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Command\PurgeFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Command\RecoverPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Command\RestoreDisabledRegistrationsCommand;
use Jolicode\WalletKit\Bundle\Command\RetryFailedPendingOperationsCommand;
use Jolicode\WalletKit\Bundle\Controller\Apple\AppleWebServiceController;
use Jolicode\WalletKit\Bundle\Controller\Google\GoogleCallbackController;
use Jolicode\WalletKit\Bundle\Controller\Samsung\SamsungCallbackController;
use Jolicode\WalletKit\Bundle\DependencyInjection\Compiler\PendingOperationProcessorPass;
use Jolicode\WalletKit\Bundle\DependencyInjection\WalletKitExtension;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsHandler;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionHandlerInterface;
use Jolicode\WalletKit\Bundle\WalletKitBundle;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Service\ServiceProviderInterface;

final class WalletKitExtensionTest extends TestCase
{
    /**
     * Builds a container through the extension, stubbing the shared framework
     * services the config files reference (http_client, router, logger…)
     * so the container can be compiled without a full Symfony app. The app
     * "serializer" is deliberately absent: the bundle must not depend on it.
     */
    private function createProcessedContainer(array $config = []): ContainerBuilder
    {
        $extension = new WalletKitExtension();
        $container = new ContainerBuilder();

        foreach (['http_client', 'router', 'logger'] as $serviceId) {
            $container->register($serviceId, \stdClass::class);
        }

        $extension->load([$config], $container);

        return $container;
    }

    public function testEmptyConfigSetsDefaultsAndNoPlatformServices(): void
    {
        $container = $this->createProcessedContainer();

        self::assertSame('/wallet-kit', $container->getParameter('wallet_kit.route_prefix'));
        self::assertSame([], $container->getParameter('wallet_kit.batch_config'));

        // No platform configured → no platform services, no throttling stack.
        self::assertFalse($container->hasParameter('wallet_kit.apple.certificate_path'));
        self::assertFalse($container->hasParameter('wallet_kit.google.service_account_json_path'));
        self::assertFalse($container->hasParameter('wallet_kit.samsung.partner_id'));
    }

    public function testAppleConfigLoadsAppleServices(): void
    {
        $container = $this->createProcessedContainer([
            'apple' => [
                'certificatePath' => '/certs/pass.p12',
                'certificatePassword' => 'secret',
            ],
        ]);

        self::assertSame('/certs/pass.p12', $container->getParameter('wallet_kit.apple.certificate_path'));
        self::assertSame('secret', $container->getParameter('wallet_kit.apple.certificate_password'));
        self::assertNull($container->getParameter('wallet_kit.apple.wwdr_certificate_path'));
        self::assertNull($container->getParameter('wallet_kit.apple.apns_key_path'));
        self::assertNull($container->getParameter('wallet_kit.apple.apns_key_id'));
        self::assertNull($container->getParameter('wallet_kit.apple.apns_team_id'));
        self::assertNull($container->getParameter('wallet_kit.apple.team_identifier'));
        self::assertNull($container->getParameter('wallet_kit.apple.pass_type_identifier'));
        self::assertNull($container->getParameter('wallet_kit.apple.apns_sandbox'));
        self::assertNull($container->getParameter('wallet_kit.apple.apns_certificate_path'));
        self::assertFalse($container->getParameter('wallet_kit.apple.strict_image_validation'));
        // No p8 key: pushes use the pass type certificate.
        self::assertSame('wallet_kit.auth.apple_apns_certificate', (string) $container->getAlias('wallet_kit.apple.apns_authenticator'));
        self::assertSame('wallet_kit.apple.apns_authenticator', (string) $container->getDefinition('wallet_kit.apple.push_notifier')->getArgument(1));

        self::assertTrue($container->hasDefinition('wallet_kit.credentials.apple'));
        self::assertTrue($container->hasDefinition('wallet_kit.auth.apple_apns_jwt'));
        self::assertTrue($container->hasDefinition('wallet_kit.apple.packager'));
        self::assertTrue($container->hasDefinition('wallet_kit.apple.push_notifier'));
        self::assertTrue($container->hasDefinition('wallet_kit.controller.apple_web_service'));

        // No AppleRegistrationHandlerInterface service in the app → the
        // controller's handler argument is optional (null-on-invalid), not a
        // hard requirement: it resolves to null instead of a compile error.
        $handlerArgument = $container->getDefinition('wallet_kit.controller.apple_web_service')->getArgument(3);
        self::assertInstanceOf(Reference::class, $handlerArgument);
        self::assertSame(ContainerBuilder::NULL_ON_INVALID_REFERENCE, $handlerArgument->getInvalidBehavior());

        // The Apple processor joins the throttling tag set, even though the
        // Messenger stack itself is (optionally) not installed.
        self::assertTrue($container->getDefinition('wallet_kit.processor.apple_push')->hasTag('wallet_kit.pending_operation_processor'));
    }

    public function testGoogleConfigLoadsGoogleServices(): void
    {
        $container = $this->createProcessedContainer([
            'google' => [
                'serviceAccountJsonPath' => '/sa.json',
                'secretToken' => 'callback-secret',
            ],
        ]);

        self::assertSame('/sa.json', $container->getParameter('wallet_kit.google.service_account_json_path'));
        self::assertSame('callback-secret', $container->getParameter('wallet_kit.google.secret_token'));

        self::assertTrue($container->hasDefinition('wallet_kit.credentials.google'));
        self::assertTrue($container->hasDefinition('wallet_kit.auth.google_oauth2'));
        self::assertTrue($container->hasDefinition('wallet_kit.google.client'));
        self::assertTrue($container->hasDefinition('wallet_kit.google.save_link_generator'));
        self::assertTrue($container->hasDefinition('wallet_kit.controller.google_callback'));
        self::assertTrue($container->hasDefinition('wallet_kit.processor.google_api'));
        self::assertTrue($container->hasDefinition('wallet_kit.google.signing_key_provider'));
        self::assertTrue($container->hasDefinition('wallet_kit.google.callback_nonce_store'));

        self::assertSame('https://pay.google.com/gp/m/issuer/keys', $container->getParameter('wallet_kit.google.callback_keys_url'));
        // No issuerId → no verifier: the controller fails closed.
        self::assertNull($container->getParameter('wallet_kit.google.issuer_id'));
        self::assertFalse($container->hasDefinition('wallet_kit.google.callback_verifier'));

        $verifierArgument = $container->getDefinition('wallet_kit.controller.google_callback')->getArgument(1);
        self::assertInstanceOf(Reference::class, $verifierArgument);
        self::assertSame('wallet_kit.google.callback_verifier', (string) $verifierArgument);
        self::assertSame(ContainerBuilder::NULL_ON_INVALID_REFERENCE, $verifierArgument->getInvalidBehavior());
    }

    public function testGoogleIssuerIdRegistersCallbackVerifier(): void
    {
        $container = $this->createProcessedContainer([
            'google' => [
                'serviceAccountJsonPath' => '/sa.json',
                'issuerId' => '3388000000012345678',
                'callbackKeysUrl' => 'https://keys.test/issuer/keys',
            ],
        ]);

        self::assertSame('3388000000012345678', $container->getParameter('wallet_kit.google.issuer_id'));
        self::assertSame('https://keys.test/issuer/keys', $container->getParameter('wallet_kit.google.callback_keys_url'));
        self::assertTrue($container->hasDefinition('wallet_kit.google.callback_verifier'));

        $arguments = $container->getDefinition('wallet_kit.google.callback_verifier')->getArguments();
        self::assertSame('wallet_kit.google.signing_key_provider', (string) $arguments[0]);
        self::assertSame('%wallet_kit.google.issuer_id%', (string) $arguments[1]);
    }

    public function testSamsungConfigLoadsSamsungServices(): void
    {
        $container = $this->createProcessedContainer([
            'samsung' => [
                'partnerId' => 'partner-1',
                'privateKeyPath' => '/key.pem',
                'certificateId' => 'YMtt',
                'publicKeyPath' => '/samsung.crt',
                'region' => 'kr',
            ],
        ]);

        self::assertSame('partner-1', $container->getParameter('wallet_kit.samsung.partner_id'));
        self::assertSame('/key.pem', $container->getParameter('wallet_kit.samsung.private_key_path'));
        self::assertSame('YMtt', $container->getParameter('wallet_kit.samsung.certificate_id'));
        self::assertSame('/samsung.crt', $container->getParameter('wallet_kit.samsung.public_key_path'));
        self::assertSame('kr', $container->getParameter('wallet_kit.samsung.region'));

        self::assertTrue($container->hasDefinition('wallet_kit.credentials.samsung'));
        self::assertTrue($container->hasDefinition('wallet_kit.auth.samsung_request'));
        self::assertTrue($container->hasDefinition('wallet_kit.samsung.client'));
        self::assertTrue($container->hasDefinition('wallet_kit.controller.samsung_callback'));
        self::assertTrue($container->hasDefinition('wallet_kit.samsung.notification_verifier'));
        self::assertTrue($container->hasDefinition('wallet_kit.processor.samsung_api'));
        self::assertTrue($container->hasDefinition('wallet_kit.samsung.card_tokenizer'));

        self::assertSame(
            [
                '%wallet_kit.samsung.public_key_path%',
                '%wallet_kit.samsung.partner_id%',
                '%wallet_kit.samsung.callback.certificate_id%',
                '%wallet_kit.samsung.callback.max_clock_skew%',
                '%wallet_kit.samsung.callback.accept_relative_path%',
            ],
            array_map('strval', \array_slice($container->getDefinition('wallet_kit.samsung.notification_verifier')->getArguments(), 0, 5)),
        );

        // Callback defaults.
        self::assertNull($container->getParameter('wallet_kit.samsung.callback.certificate_id'));
        self::assertFalse($container->getParameter('wallet_kit.samsung.callback.accept_relative_path'));
        self::assertSame(30, $container->getParameter('wallet_kit.samsung.callback.max_clock_skew'));
        self::assertSame(60, $container->getParameter('wallet_kit.samsung.callback.replay_window'));
        self::assertSame('auto', $container->getParameter('wallet_kit.samsung.callback.card_data_format'));

        $cacheArgument = $container->getDefinition('wallet_kit.samsung.request_id_store')->getArgument(0);
        self::assertInstanceOf(Reference::class, $cacheArgument);
        self::assertSame('cache.app', (string) $cacheArgument);
        self::assertSame(ContainerBuilder::NULL_ON_INVALID_REFERENCE, $cacheArgument->getInvalidBehavior());

        $controller = $container->getDefinition('wallet_kit.controller.samsung_callback');
        $providerArgument = $controller->getArgument(2);
        self::assertInstanceOf(Reference::class, $providerArgument);
        self::assertSame(ContainerBuilder::NULL_ON_INVALID_REFERENCE, $providerArgument->getInvalidBehavior());
        self::assertSame('wallet_kit.samsung.request_id_store', (string) $controller->getArgument(5));
        self::assertSame('%wallet_kit.samsung.callback.card_data_format%', (string) $controller->getArgument(6));
        self::assertSame('%wallet_kit.samsung.callback.replay_window%', (string) $controller->getArgument(7));

        $actionHandlerArgument = $controller->getArgument(9);
        self::assertInstanceOf(Reference::class, $actionHandlerArgument);
        self::assertSame(SamsungActionHandlerInterface::class, (string) $actionHandlerArgument);
        self::assertSame(ContainerBuilder::NULL_ON_INVALID_REFERENCE, $actionHandlerArgument->getInvalidBehavior());
    }

    public function testSamsungCallbackSecurityDefaults(): void
    {
        $container = $this->createProcessedContainer([
            'samsung' => ['partnerId' => 'partner-1', 'privateKeyPath' => '/key.pem', 'certificateId' => 'YMtt'],
        ]);

        self::assertFalse($container->getParameter('wallet_kit.samsung.callback.allow_unverified_requests'));
        self::assertSame(['*.walletsvc.samsung.com'], $container->getParameter('wallet_kit.samsung.callback.allowed_hosts'));
        self::assertSame('%wallet_kit.samsung.callback.allow_unverified_requests%', (string) $container->getDefinition('wallet_kit.samsung.notification_verifier')->getArgument(6));
        self::assertSame('%wallet_kit.samsung.callback.allowed_hosts%', (string) $container->getDefinition('wallet_kit.processor.samsung_api')->getArgument(3));

        $this->loadThrottling($container, $container->getParameter('wallet_kit.batch_config'), false);
        self::assertSame('%wallet_kit.samsung.callback.allowed_hosts%', (string) $container->getDefinition('wallet_kit.samsung.throttled_dispatcher')->getArgument(3));

        $lockArgument = $container->getDefinition('wallet_kit.samsung.request_id_store')->getArgument(2);
        self::assertInstanceOf(Reference::class, $lockArgument);
        self::assertSame('lock.factory', (string) $lockArgument);
        self::assertSame(ContainerBuilder::NULL_ON_INVALID_REFERENCE, $lockArgument->getInvalidBehavior());
    }

    public function testSamsungCallbackSecurityCanBeConfigured(): void
    {
        $container = $this->createProcessedContainer([
            'samsung' => [
                'partnerId' => 'partner-1',
                'privateKeyPath' => '/key.pem',
                'certificateId' => 'YMtt',
                'callback' => ['allowUnverifiedRequests' => true, 'allowedHosts' => ['wallet.example.com', '*.walletsvc.samsung.com']],
            ],
        ]);

        self::assertTrue($container->getParameter('wallet_kit.samsung.callback.allow_unverified_requests'));
        self::assertSame(['wallet.example.com', '*.walletsvc.samsung.com'], $container->getParameter('wallet_kit.samsung.callback.allowed_hosts'));
    }

    public function testSamsungAllowedHostsRejectsMisplacedWildcards(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->createProcessedContainer([
            'samsung' => [
                'partnerId' => 'partner-1',
                'privateKeyPath' => '/key.pem',
                'certificateId' => 'YMtt',
                'callback' => ['allowedHosts' => ['*walletsvc.samsung.com']],
            ],
        ]);
    }

    public function testSamsungButtonTrackingIsRegisteredWhenConfigured(): void
    {
        $container = $this->createProcessedContainer([
            'samsung' => [
                'partnerId' => 'partner-1',
                'privateKeyPath' => '/key.pem',
                'certificateId' => 'YMtt',
                'button' => ['partnerCode' => 'code-1', 'rdClickUrl' => 'https://t.example/c', 'rdImpressionUrl' => 'https://t.example/i'],
            ],
        ]);

        $definition = $container->getDefinition('wallet_kit.samsung.button_tracking');
        self::assertSame(SamsungButtonTracking::class, $definition->getClass());
        self::assertSame(['code-1', 'https://t.example/c', 'https://t.example/i'], $definition->getArguments());
        self::assertSame('wallet_kit.samsung.button_tracking', (string) $container->getAlias(SamsungButtonTracking::class));
    }

    public function testSamsungButtonTrackingIsSkippedByDefault(): void
    {
        $container = $this->createProcessedContainer([
            'samsung' => ['partnerId' => 'partner-1', 'privateKeyPath' => '/key.pem', 'certificateId' => 'YMtt'],
        ]);

        self::assertFalse($container->hasDefinition('wallet_kit.samsung.button_tracking'));
    }

    public function testSamsungButtonTrackingRequiresEverySetting(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('must be set together');

        $this->createProcessedContainer([
            'samsung' => [
                'partnerId' => 'partner-1',
                'privateKeyPath' => '/key.pem',
                'certificateId' => 'YMtt',
                'button' => ['partnerCode' => 'code-1', 'rdClickUrl' => 'https://t.example/c'],
            ],
        ]);
    }

    public function testSamsungButtonTrackingRequiresHttps(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('rdImpressionUrl');

        $this->createProcessedContainer([
            'samsung' => [
                'partnerId' => 'partner-1',
                'privateKeyPath' => '/key.pem',
                'certificateId' => 'YMtt',
                'button' => ['partnerCode' => 'code-1', 'rdClickUrl' => 'https://t.example/c', 'rdImpressionUrl' => 'http://t.example/i'],
            ],
        ]);
    }

    public function testSamsungRoutesIncludeRequestAction(): void
    {
        $loader = new \Symfony\Component\Routing\Loader\PhpFileLoader(new FileLocator(\dirname(__DIR__, 3) . '/src/Bundle/Resources/config/routes'));
        $routes = $loader->load('samsung.php');

        $route = $routes->get('wallet_kit_samsung_request_action');
        self::assertNotNull($route);
        self::assertSame('/%wallet_kit.route_prefix%/samsung/cards/{cardId}/{refId}/requestAction', $route->getPath());
        self::assertSame(['POST'], $route->getMethods());
        self::assertSame([SamsungCallbackController::class, 'requestAction'], $route->getDefault('_controller'));
    }

    public function testSamsungCallbackIsConfigurable(): void
    {
        $container = $this->createProcessedContainer([
            'samsung' => [
                'partnerId' => 'partner-1',
                'privateKeyPath' => '/key.pem',
                'certificateId' => 'YMtt',
                'publicKeyPath' => '/samsung.crt',
                'callback' => [
                    'certificateId' => 'samsung-cert',
                    'acceptRelativePath' => true,
                    'maxClockSkew' => 45,
                    'cardDataFormat' => 'cdata',
                ],
            ],
        ]);

        self::assertSame('samsung-cert', $container->getParameter('wallet_kit.samsung.callback.certificate_id'));
        self::assertTrue($container->getParameter('wallet_kit.samsung.callback.accept_relative_path'));
        self::assertSame(45, $container->getParameter('wallet_kit.samsung.callback.max_clock_skew'));
        self::assertSame(90, $container->getParameter('wallet_kit.samsung.callback.replay_window'));
        self::assertSame('cdata', $container->getParameter('wallet_kit.samsung.callback.card_data_format'));
    }

    public function testSamsungCdataFormatRequiresPublicKeyPath(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('publicKeyPath');

        $this->createProcessedContainer([
            'samsung' => [
                'partnerId' => 'partner-1',
                'privateKeyPath' => '/key.pem',
                'certificateId' => 'YMtt',
                'callback' => ['cardDataFormat' => 'cdata'],
            ],
        ]);
    }

    public function testBatchConfigAggregatesPlatformSettings(): void
    {
        $container = new ContainerBuilder();
        $extension = new WalletKitExtension();
        $extension->load([[
            'apple' => [
                'certificatePath' => '/c.p12',
                'certificatePassword' => '',
                'pushBatchSize' => 10,
                'pushBatchInterval' => 5,
            ],
            'google' => [
                'serviceAccountJsonPath' => '/sa.json',
                'apiBatchSize' => 20,
                'apiBatchInterval' => 7,
            ],
        ]], $container);

        $batchConfig = $container->getParameter('wallet_kit.batch_config');

        self::assertSame([
            'apple' => ['pushBatchSize' => 10, 'pushBatchInterval' => 5],
            'google' => ['apiBatchSize' => 20, 'apiBatchInterval' => 7],
        ], $batchConfig);
    }

    /**
     * Guards the DI regression where a partial install (e.g. Messenger present
     * but no Doctrine bundle) made the container compile fail on unresolved
     * references. The throttling stack must simply not be registered.
     */
    public function testThrottlingStackIsSkippedWithoutFullDependencies(): void
    {
        $container = new ContainerBuilder();
        $extension = new WalletKitExtension();
        $extension->load([['samsung' => [
            'partnerId' => 'p',
            'privateKeyPath' => '/k.pem',
            'certificateId' => 'YMtt',
        ]]], $container);

        $messengerAvailable = interface_exists(MessageBusInterface::class);
        $doctrineBundleAvailable = class_exists(\Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class);

        self::assertSame(
            $messengerAvailable && $doctrineBundleAvailable,
            $container->hasDefinition('wallet_kit.messenger.handler.process_pending_operations'),
            'Throttling stack registration must follow Messenger + DoctrineBundle availability.',
        );
    }

    public function testGoogleSecretTokenDefaultsToNull(): void
    {
        $container = $this->createProcessedContainer([
            'google' => ['serviceAccountJsonPath' => '/sa.json'],
        ]);

        self::assertNull($container->getParameter('wallet_kit.google.secret_token'));
        self::assertSame([], $container->getParameter('wallet_kit.google.save_link_origins'));
        self::assertNull($container->getParameter('wallet_kit.google.save_link_ttl'));
    }

    public function testGoogleSaveLinkOptionsAreWiredIntoTheGenerator(): void
    {
        $container = $this->createProcessedContainer([
            'google' => [
                'serviceAccountJsonPath' => '/sa.json',
                'saveLinkOrigins' => ['https://example.com', 'http://localhost:8080'],
                'saveLinkTtl' => 600,
            ],
        ]);

        self::assertSame(['https://example.com', 'http://localhost:8080'], $container->getParameter('wallet_kit.google.save_link_origins'));
        self::assertSame(600, $container->getParameter('wallet_kit.google.save_link_ttl'));

        $definition = $container->getDefinition('wallet_kit.google.save_link_generator');
        self::assertSame('%wallet_kit.google.save_link_origins%', (string) $definition->getArgument(2));
        self::assertSame('%wallet_kit.google.save_link_ttl%', (string) $definition->getArgument(3));
    }

    public function testIssuanceHelperIsAlwaysRegisteredWithOptionalGoogleGenerator(): void
    {
        $container = $this->createProcessedContainer();

        self::assertTrue($container->hasDefinition('wallet_kit.issuance_helper'));
        self::assertSame('wallet_kit.issuance_helper', (string) $container->getAlias(IssuanceHelper::class));

        $generatorArgument = $container->getDefinition('wallet_kit.issuance_helper')->getArgument(0);
        self::assertInstanceOf(Reference::class, $generatorArgument);
        self::assertSame(GoogleSaveLinkGenerator::class, (string) $generatorArgument);
        self::assertSame(ContainerBuilder::NULL_ON_INVALID_REFERENCE, $generatorArgument->getInvalidBehavior());
    }

    public function testControllersAreReachableByTheClassNameUsedInRoutes(): void
    {
        $container = $this->createProcessedContainer([
            'apple' => ['certificatePath' => '/certs/pass.p12', 'certificatePassword' => ''],
            'google' => ['serviceAccountJsonPath' => '/sa.json'],
            'samsung' => ['partnerId' => 'partner-1', 'privateKeyPath' => '/key.pem', 'certificateId' => 'YMtt'],
        ]);

        foreach ([
            AppleWebServiceController::class => 'wallet_kit.controller.apple_web_service',
            GoogleCallbackController::class => 'wallet_kit.controller.google_callback',
            SamsungCallbackController::class => 'wallet_kit.controller.samsung_callback',
        ] as $class => $serviceId) {
            $alias = $container->getAlias($class);
            self::assertSame($serviceId, (string) $alias);
            self::assertTrue($alias->isPublic(), $class);
        }
    }

    public function testApplePassTypesGetOneSigningPackagerEach(): void
    {
        $container = $this->createProcessedContainer([
            'apple' => [
                'certificatePath' => '/certs/event.p12',
                'certificatePassword' => 'secret',
                'passTypeIdentifier' => 'pass.com.example.event',
                'passTypes' => [
                    'pass.com.example.loyalty-card' => ['certificatePath' => '/certs/loyalty.p12', 'certificatePassword' => ''],
                ],
            ],
        ]);

        $credentials = $container->getDefinition('wallet_kit.credentials.apple.pass.com.example.loyalty-card');
        self::assertSame('/certs/loyalty.p12', $credentials->getArgument(0));
        self::assertSame('pass.com.example.loyalty-card', $credentials->getArgument(7));

        $registry = $container->getDefinition('wallet_kit.apple.packager_registry');
        $packagers = $registry->getArgument(0);
        self::assertSame(['pass.com.example.loyalty-card'], array_keys($packagers));
        self::assertSame('wallet_kit.apple.packager.pass.com.example.loyalty-card', (string) $packagers['pass.com.example.loyalty-card']);
        self::assertSame('wallet_kit.apple.packager', (string) $registry->getArgument(1));

        self::assertSame('wallet_kit.apple.packager_registry', (string) $container->getDefinition('wallet_kit.controller.apple_web_service')->getArgument(2));

        // Certificate APNs pushes use the certificate of each pass type (one TLS identity per topic).
        $apnsCredentials = $container->getDefinition('wallet_kit.auth.apple_apns_certificate')->getArgument(1);
        self::assertSame(['pass.com.example.loyalty-card'], array_keys($apnsCredentials));
        self::assertSame('wallet_kit.credentials.apple.pass.com.example.loyalty-card', (string) $apnsCredentials['pass.com.example.loyalty-card']);
        self::assertSame('wallet_kit.credentials.apple', (string) $container->getDefinition('wallet_kit.auth.apple_apns_certificate')->getArgument(0));
    }

    public function testApnsAuthIsJwtWhenTheP8KeyIsConfigured(): void
    {
        $container = $this->createProcessedContainer(['apple' => [
            'certificatePath' => '/c.p12',
            'certificatePassword' => '',
            'apnsKeyPath' => '/k.p8',
            'apnsKeyId' => 'KEY',
            'apnsTeamId' => 'TEAM',
        ]]);

        self::assertSame('wallet_kit.auth.apple_apns_jwt_authenticator', (string) $container->getAlias('wallet_kit.apple.apns_authenticator'));
    }

    public function testApnsAuthCanForceTheCertificate(): void
    {
        $container = $this->createProcessedContainer(['apple' => [
            'certificatePath' => '/c.p12',
            'certificatePassword' => '',
            'apnsKeyPath' => '/k.p8',
            'apnsKeyId' => 'KEY',
            'apnsTeamId' => 'TEAM',
            'apnsAuth' => 'certificate',
            'apnsCertificatePath' => '/push.p12',
            'apnsCertificatePassword' => 'push',
        ]]);

        self::assertSame('wallet_kit.auth.apple_apns_certificate', (string) $container->getAlias('wallet_kit.apple.apns_authenticator'));
        self::assertSame('/push.p12', $container->getParameter('wallet_kit.apple.apns_certificate_path'));
        self::assertSame('push', $container->getParameter('wallet_kit.apple.apns_certificate_password'));
    }

    public function testNullCertificatePasswordsMeanNoPassword(): void
    {
        // YAML "certificatePassword: ~" for an unencrypted P12.
        $container = $this->createProcessedContainer(['apple' => [
            'certificatePath' => '/c.p12',
            'certificatePassword' => null,
            'passTypeIdentifier' => 'pass.com.example.event',
            'passTypes' => [
                'pass.com.example.loyalty-card' => ['certificatePath' => '/loyalty.p12', 'certificatePassword' => null],
            ],
        ]]);

        self::assertSame('', $container->getParameter('wallet_kit.apple.certificate_password'));
        self::assertSame('', $container->getDefinition('wallet_kit.credentials.apple.pass.com.example.loyalty-card')->getArgument(1));
    }

    public function testExplicitNullApnsAuthPicksTheDefault(): void
    {
        // YAML "apnsAuth: ~".
        $container = $this->createProcessedContainer(['apple' => [
            'certificatePath' => '/c.p12',
            'certificatePassword' => '',
            'apnsKeyPath' => '/k.p8',
            'apnsKeyId' => 'KEY',
            'apnsTeamId' => 'TEAM',
            'apnsAuth' => null,
        ]]);

        self::assertSame('wallet_kit.auth.apple_apns_jwt_authenticator', (string) $container->getAlias('wallet_kit.apple.apns_authenticator'));

        $container = $this->createProcessedContainer(['apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => '', 'apnsAuth' => null]]);

        self::assertSame('wallet_kit.auth.apple_apns_certificate', (string) $container->getAlias('wallet_kit.apple.apns_authenticator'));
    }

    public function testApnsAuthJwtRequiresTheP8Key(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('"apnsAuth" "jwt" requires');

        $this->createProcessedContainer(['apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => '', 'apnsKeyPath' => '/k.p8', 'apnsAuth' => 'jwt']]);
    }

    #[IgnoreDeprecations]
    public function testApnsSandboxIsDeprecated(): void
    {
        $this->expectUserDeprecationMessageMatches('/"apnsSandbox" option at path "wallet_kit\.apple" is deprecated/');

        $container = $this->createProcessedContainer(['apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => '', 'apnsSandbox' => true]]);

        self::assertTrue($container->getParameter('wallet_kit.apple.apns_sandbox'));
    }

    public function testStrictImageValidationReachesEveryPackager(): void
    {
        $container = $this->createProcessedContainer(['apple' => [
            'certificatePath' => '/c.p12',
            'certificatePassword' => '',
            'strictImageValidation' => true,
            'passTypes' => ['pass.com.example.other' => ['certificatePath' => '/o.p12', 'certificatePassword' => '']],
        ]]);

        self::assertTrue($container->getParameter('wallet_kit.apple.strict_image_validation'));
        self::assertSame('%wallet_kit.apple.strict_image_validation%', (string) $container->getDefinition('wallet_kit.apple.packager')->getArgument(2));
        self::assertSame('%wallet_kit.apple.strict_image_validation%', $container->getDefinition('wallet_kit.apple.packager.pass.com.example.other')->getArgument(2));
    }

    public function testApplePushDispatcherChunksByPushBatchSize(): void
    {
        $container = $this->createProcessedContainer(['apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => '', 'pushBatchSize' => 42]]);
        $this->loadThrottling($container, $container->getParameter('wallet_kit.batch_config'), false);

        self::assertSame(42, $container->getParameter('wallet_kit.apple.push_batch_size'));
        self::assertSame('%wallet_kit.apple.push_batch_size%', (string) $container->getDefinition('wallet_kit.push.throttled_dispatcher')->getArgument(3));
    }

    public function testEveryServiceUsesTheWalletSerializerNotTheApplicationOne(): void
    {
        $container = $this->createProcessedContainer([
            'apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => '', 'passTypes' => ['pass.com.example.other' => ['certificatePath' => '/o.p12', 'certificatePassword' => '']]],
            'google' => ['serviceAccountJsonPath' => '/sa.json'],
            'samsung' => ['partnerId' => 'p', 'privateKeyPath' => '/k.pem', 'certificateId' => 'YMtt'],
        ]);
        $this->loadThrottling($container, ['apple' => [], 'google' => [], 'samsung' => []], true);

        $serializer = $container->getDefinition('wallet_kit.serializer');
        self::assertSame([WalletSerializerFactory::class, 'create'], $serializer->getFactory());

        $references = [];
        foreach ($container->getDefinitions() as $id => $definition) {
            foreach ($definition->getArguments() as $argument) {
                if ($argument instanceof Reference && \in_array((string) $argument, ['serializer', 'wallet_kit.serializer'], true)) {
                    $references[$id] = (string) $argument;
                }
            }
        }
        ksort($references);

        self::assertSame([
            'wallet_kit.apple.packager' => 'wallet_kit.serializer',
            'wallet_kit.apple.packager.pass.com.example.other' => 'wallet_kit.serializer',
            'wallet_kit.controller.samsung_callback' => 'wallet_kit.serializer',
            'wallet_kit.google.client' => 'wallet_kit.serializer',
            'wallet_kit.google.save_link_generator' => 'wallet_kit.serializer',
            'wallet_kit.google.throttled_dispatcher' => 'wallet_kit.serializer',
            'wallet_kit.processor.google_api' => 'wallet_kit.serializer',
            'wallet_kit.processor.samsung_api' => 'wallet_kit.serializer',
            'wallet_kit.samsung.client' => 'wallet_kit.serializer',
            'wallet_kit.samsung.throttled_dispatcher' => 'wallet_kit.serializer',
        ], $references);
    }

    public function testThrottlingRegistersOnlyTheDispatchersOfConfiguredPlatforms(): void
    {
        $container = $this->createProcessedContainer(['google' => ['serviceAccountJsonPath' => '/sa.json']]);
        $this->loadThrottling($container, $container->getParameter('wallet_kit.batch_config'), false);

        self::assertTrue($container->hasDefinition('wallet_kit.pending_operation_repository'));
        self::assertTrue($container->hasDefinition('wallet_kit.messenger.handler.process_pending_operations'));
        self::assertTrue($container->hasDefinition('wallet_kit.google.throttled_dispatcher'));
        self::assertFalse($container->hasDefinition('wallet_kit.push.throttled_dispatcher'));
        self::assertFalse($container->hasDefinition('wallet_kit.samsung.throttled_dispatcher'));
        self::assertFalse($container->hasDefinition('wallet_kit.command.recover_pending_operations'), 'no console, no command');
    }

    public function testGoogleOnlyThrottlingCompiles(): void
    {
        $container = $this->createProcessedContainer(['google' => ['serviceAccountJsonPath' => '/sa.json']]);
        $this->loadThrottling($container, $container->getParameter('wallet_kit.batch_config'), true);

        // What the application provides once Doctrine + Messenger are installed;
        // no PassRegistrationRepositoryInterface: Apple is not configured.
        foreach (['doctrine.orm.entity_manager', 'messenger.default_bus'] as $serviceId) {
            $container->register($serviceId, \stdClass::class);
        }

        // Every service public: unused private ones would be removed before the
        // invalid-reference check.
        foreach ($container->getDefinitions() as $definition) {
            $definition->setPublic(true);
        }

        $container->compile();

        self::assertTrue($container->has('wallet_kit.google.throttled_dispatcher'));
    }

    public function testThrottlingIsNotLoadedWithoutAnyPlatform(): void
    {
        $container = $this->createProcessedContainer();
        $this->loadThrottling($container, [], true);

        self::assertFalse($container->hasDefinition('wallet_kit.messenger.handler.process_pending_operations'));
        self::assertFalse($container->hasDefinition('wallet_kit.command.recover_pending_operations'));
    }

    public function testRecoverCommandIsRegisteredWithConsole(): void
    {
        $container = $this->createProcessedContainer(['samsung' => ['partnerId' => 'p', 'privateKeyPath' => '/k.pem', 'certificateId' => 'YMtt']]);
        $this->loadThrottling($container, $container->getParameter('wallet_kit.batch_config'), true);

        $definition = $container->getDefinition('wallet_kit.command.recover_pending_operations');
        self::assertSame(RecoverPendingOperationsCommand::class, $definition->getClass());
        self::assertSame([['command' => 'wallet-kit:pending-operations:recover']], $definition->getTag('console.command'));
    }

    public function testFailedOperationCommandsAreRegisteredWithConsole(): void
    {
        $container = $this->createProcessedContainer(['google' => ['serviceAccountJsonPath' => '/sa.json']]);
        $this->loadThrottling($container, $container->getParameter('wallet_kit.batch_config'), true);

        foreach ([
            'wallet_kit.command.list_failed_pending_operations' => [ListFailedPendingOperationsCommand::class, 'wallet-kit:pending-operations:list'],
            'wallet_kit.command.retry_failed_pending_operations' => [RetryFailedPendingOperationsCommand::class, 'wallet-kit:pending-operations:retry'],
            'wallet_kit.command.purge_failed_pending_operations' => [PurgeFailedPendingOperationsCommand::class, 'wallet-kit:pending-operations:purge'],
        ] as $serviceId => [$class, $name]) {
            $definition = $container->getDefinition($serviceId);
            self::assertSame($class, $definition->getClass());
            self::assertSame([['command' => $name]], $definition->getTag('console.command'));
        }
    }

    public function testRestoreDisabledRegistrationsCommandIsRegisteredWithApple(): void
    {
        $container = $this->createProcessedContainer(['apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => '']]);

        $definition = $container->getDefinition('wallet_kit.command.restore_disabled_registrations');
        self::assertSame(RestoreDisabledRegistrationsCommand::class, $definition->getClass());
        self::assertSame([['command' => 'wallet-kit:registrations:restore']], $definition->getTag('console.command'));
    }

    public function testProcessorsAreTaggedWithTheirPlatform(): void
    {
        $container = $this->createProcessedContainer([
            'apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => ''],
            'google' => ['serviceAccountJsonPath' => '/sa.json'],
            'samsung' => ['partnerId' => 'p', 'privateKeyPath' => '/k.pem', 'certificateId' => 'YMtt'],
        ]);

        self::assertSame([['platform' => 'apple']], $container->getDefinition('wallet_kit.processor.apple_push')->getTag('wallet_kit.pending_operation_processor'));
        self::assertSame([['platform' => 'google']], $container->getDefinition('wallet_kit.processor.google_api')->getTag('wallet_kit.pending_operation_processor'));
        self::assertSame([['platform' => 'samsung']], $container->getDefinition('wallet_kit.processor.samsung_api')->getTag('wallet_kit.pending_operation_processor'));
    }

    public function testCompiledHandlerOnlyBuildsTheProcessorOfTheHandledPlatform(): void
    {
        $container = $this->createProcessedContainer(['google' => ['serviceAccountJsonPath' => '/sa.json']]);
        $this->loadThrottling($container, $container->getParameter('wallet_kit.batch_config'), true);
        $container->addCompilerPass(new PendingOperationProcessorPass());
        $container->removeDefinition('logger');

        $container->register('doctrine.orm.entity_manager', EntityManagerInterface::class)->setSynthetic(true);
        $container->register('messenger.default_bus', MessageBusInterface::class)->setSynthetic(true);
        foreach ($container->getDefinitions() as $definition) {
            $definition->setPublic(true);
        }

        $container->compile();
        $container->set('doctrine.orm.entity_manager', $this->createStub(EntityManagerInterface::class));
        $container->set('messenger.default_bus', $this->createStub(MessageBusInterface::class));

        $locator = (new \ReflectionProperty(ProcessPendingOperationsHandler::class, 'processors'))->getValue($container->get('wallet_kit.messenger.handler.process_pending_operations'));
        self::assertInstanceOf(ServiceProviderInterface::class, $locator);
        self::assertSame(['google'], array_keys($locator->getProvidedServices()));
    }

    public function testProcessorTagWithoutPlatformIsRejected(): void
    {
        $container = new ContainerBuilder();
        $container->register('app.processor', \stdClass::class)->addTag('wallet_kit.pending_operation_processor');

        $this->expectException(\Symfony\Component\DependencyInjection\Exception\InvalidArgumentException::class);
        $this->expectExceptionMessage('needs a "platform" attribute');

        (new PendingOperationProcessorPass())->process($container);
    }

    public function testTwoProcessorsForOnePlatformAreRejected(): void
    {
        $container = new ContainerBuilder();
        $container->register('app.processor_a', \stdClass::class)->addTag('wallet_kit.pending_operation_processor', ['platform' => 'google']);
        $container->register('app.processor_b', \stdClass::class)->addTag('wallet_kit.pending_operation_processor', ['platform' => 'google']);

        $this->expectException(\Symfony\Component\DependencyInjection\Exception\InvalidArgumentException::class);
        $this->expectExceptionMessage('only one processor per platform');

        (new PendingOperationProcessorPass())->process($container);
    }

    public function testBundleRegistersTheProcessorPass(): void
    {
        $container = new ContainerBuilder();
        (new WalletKitBundle())->build($container);

        $passes = array_map(static fn (object $pass): string => $pass::class, $container->getCompilerPassConfig()->getBeforeOptimizationPasses());
        self::assertContains(PendingOperationProcessorPass::class, $passes);
    }

    public function testGoogleAndSamsungContextDefaultsAreConfigurable(): void
    {
        $container = $this->createProcessedContainer([
            'google' => ['serviceAccountJsonPath' => '/sa.json', 'issuerName' => 'ACME', 'defaultReviewStatus' => 'APPROVED'],
            'samsung' => ['partnerId' => 'p', 'privateKeyPath' => '/k.pem', 'certificateId' => 'YMtt', 'language' => 'fr', 'appLinkName' => 'ACME'],
        ]);

        self::assertSame(['issuerName' => 'ACME', 'defaultReviewStatus' => 'APPROVED', 'defaultObjectState' => 'ACTIVE'], $container->getParameter('wallet_kit.google.defaults'));
        self::assertSame(['language' => 'fr', 'providerName' => null, 'appLinkLogo' => null, 'appLinkName' => 'ACME', 'appLinkData' => null], $container->getParameter('wallet_kit.samsung.defaults'));

        $arguments = $container->getDefinition('wallet_kit.context_factory')->getArguments();
        self::assertSame('%wallet_kit.google.defaults%', (string) $arguments[6]);
        self::assertSame('%wallet_kit.samsung.defaults%', (string) $arguments[7]);
    }

    public function testContextDefaultsAreNullWithoutTheirPlatform(): void
    {
        $container = $this->createProcessedContainer();

        self::assertNull($container->getParameter('wallet_kit.google.defaults'));
        self::assertNull($container->getParameter('wallet_kit.samsung.defaults'));
    }

    public function testGoogleDefaultReviewStatusMustBeKnown(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->createProcessedContainer(['google' => ['serviceAccountJsonPath' => '/sa.json', 'defaultReviewStatus' => 'MAYBE']]);
    }

    public function testContextFactoryDoesNotRequireARouter(): void
    {
        $container = $this->createProcessedContainer();

        $definition = $container->getDefinition('wallet_kit.context_factory');
        $router = $definition->getArgument(0);
        self::assertInstanceOf(Reference::class, $router);
        self::assertSame('router', (string) $router);
        self::assertSame(ContainerBuilder::NULL_ON_INVALID_REFERENCE, $router->getInvalidBehavior());
        self::assertSame('%wallet_kit.apple.web_service_url%', (string) $definition->getArgument(5));
        self::assertNull($container->getParameter('wallet_kit.apple.web_service_url'));
    }

    public function testAppleWebServiceUrlIsConfigurable(): void
    {
        $container = $this->createProcessedContainer([
            'apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => '', 'webServiceUrl' => 'https://example.com/wallet-kit/apple/'],
        ]);

        self::assertSame('https://example.com/wallet-kit/apple/', $container->getParameter('wallet_kit.apple.web_service_url'));
    }

    public function testAppleWebServiceUrlMustBeHttps(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->createProcessedContainer([
            'apple' => ['certificatePath' => '/c.p12', 'certificatePassword' => '', 'webServiceUrl' => 'http://localhost/wallet-kit/apple/'],
        ]);
    }

    /**
     * Loads the throttling stack as the extension does once Messenger and
     * DoctrineBundle are available (DoctrineBundle is not a dev dependency).
     *
     * @param array<string, array<string, int>> $batchConfig
     */
    private function loadThrottling(ContainerBuilder $container, array $batchConfig, bool $consoleAvailable): void
    {
        $loader = new PhpFileLoader($container, new FileLocator(__DIR__ . '/../../../src/Bundle/Resources/config'));

        (new \ReflectionMethod(WalletKitExtension::class, 'loadThrottling'))->invoke(new WalletKitExtension(), $loader, $batchConfig, $consoleAvailable);
    }
}
