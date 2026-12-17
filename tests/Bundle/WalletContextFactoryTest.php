<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle;

use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Builder\GoogleWalletContext;
use Jolicode\WalletKit\Builder\SamsungWalletContext;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Bundle\WalletContextFactory;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

final class WalletContextFactoryTest extends TestCase
{
    private static function appleCredentials(): AppleCredentials
    {
        return new AppleCredentials('/c.p12', '', teamIdentifier: 'TEAM123', passTypeIdentifier: 'pass.com.example.event');
    }

    /**
     * A URL generator over the bundle's real Apple routes.
     */
    private static function generator(RequestContext $context, bool $withAppleRoutes = true): UrlGenerator
    {
        $routes = new RouteCollection();

        if ($withAppleRoutes) {
            $loader = new PhpFileLoader(new FileLocator(__DIR__ . '/../../src/Bundle/Resources/config/routes'));
            $routes->addCollection($loader->load('apple.php'));

            // Resolved by the framework router from the container parameter.
            foreach ($routes as $route) {
                $route->setPath(str_replace('%wallet_kit.route_prefix%', '/wallet-kit', $route->getPath()));
            }
        }

        return new UrlGenerator($routes, $context);
    }

    public function testExplicitWebServiceUrlWins(): void
    {
        $factory = new WalletContextFactory(null, self::appleCredentials(), appleWebServiceUrl: 'https://passes.example.com/wallet-kit/apple/');

        $apple = $factory->createContext()->appleDefaults;

        self::assertNotNull($apple);
        self::assertSame('https://passes.example.com/wallet-kit/apple/', $apple->webServiceURL);
        self::assertSame('TEAM123', $apple->teamIdentifier);
    }

    public function testWebServiceUrlIsGeneratedFromTheAppleRoutesOverHttps(): void
    {
        $factory = new WalletContextFactory(self::generator(new RequestContext(host: 'passes.example.com', scheme: 'https')), self::appleCredentials());

        self::assertSame('https://passes.example.com/wallet-kit/apple/', $factory->createContext()->appleDefaults?->webServiceURL);
    }

    public function testNonHttpsGeneratedUrlIsDropped(): void
    {
        // Default CLI request context: http://localhost, which Apple refuses.
        $factory = new WalletContextFactory(self::generator(new RequestContext()), self::appleCredentials());

        $apple = $factory->createContext()->appleDefaults;

        self::assertNotNull($apple, 'the Apple defaults still exist');
        self::assertNull($apple->webServiceURL);
    }

    public function testPerPassTokenIsIgnoredWhenNoUrlCouldBeGenerated(): void
    {
        // A pass built from a worker: no HTTPS URL, but the app still sets the per-pass token as documented.
        $factory = new WalletContextFactory(self::generator(new RequestContext()), self::appleCredentials());
        $context = $factory->createContext()->withApple(teamIdentifier: 'TEAM123', passTypeIdentifier: 'pass.com.example.event', serialNumber: 'SN-1', organizationName: 'Example', description: 'Ticket');

        $pass = WalletPass::generic($context)
            ->withAppleAuthenticationToken('vxwxd7J8AlNNFPS8k0a0FfUFtq0ewzFdc')
            ->build()
            ->apple();

        self::assertNull($pass->webServiceURL);
        self::assertNull($pass->authenticationToken);
    }

    public function testMissingAppleRoutesDoNotBreakContextCreation(): void
    {
        $factory = new WalletContextFactory(self::generator(new RequestContext(host: 'passes.example.com', scheme: 'https'), false), self::appleCredentials());

        self::assertNull($factory->createContext()->appleDefaults?->webServiceURL);
    }

    public function testNoRouterAndNoConfiguredUrlLeavesWebServiceOut(): void
    {
        $factory = new WalletContextFactory(null, self::appleCredentials());

        $context = $factory->createContext();

        self::assertFalse($context->hasApple(), 'defaults do not enable Apple');
        self::assertNull($context->appleDefaults?->webServiceURL);
    }

    public function testAppleDefaultsDoNotEnableAppleForAGoogleOnlyPass(): void
    {
        $factory = new WalletContextFactory(null, self::appleCredentials(), new GoogleCredentials('/sa.json'), appleWebServiceUrl: 'https://passes.example.com/wallet-kit/apple/', googleDefaults: []);

        $context = $factory->createContext()->withGoogle('issuer.class', 'issuer.object', issuerName: 'ACME');

        self::assertFalse($context->hasApple());
        self::assertSame('ACME', $context->googleIssuerName());

        // No InvalidAppleWebServiceException: the Apple URL is not part of a Google-only pass.
        $pair = WalletPass::generic($context)->build()->google();
        self::assertSame('issuer.object', $pair->passObject->id);
    }

    public function testExplicitWebServiceUrlIsKeptWithoutPassTypeIdentifier(): void
    {
        $factory = new WalletContextFactory(null, new AppleCredentials('/c.p12', '', teamIdentifier: 'TEAM123'), appleWebServiceUrl: 'https://passes.example.com/wallet-kit/apple/');

        $context = $factory->createContext()->withApple(null, 'pass.com.example.other', 'SN-1', 'Example', 'Ticket');

        self::assertSame('TEAM123', $context->apple?->teamIdentifier);
        self::assertSame('pass.com.example.other', $context->apple->passTypeIdentifier);
        self::assertSame('https://passes.example.com/wallet-kit/apple/', $context->apple->webServiceURL);
    }

    public function testWithAppleAfterTheDefaultsKeepsTheUrl(): void
    {
        $factory = new WalletContextFactory(null, self::appleCredentials(), appleWebServiceUrl: 'https://passes.example.com/wallet-kit/apple/');

        $context = $factory->createContext()->withApple(null, null, 'SN-1', 'Example', 'Ticket');

        self::assertTrue($context->hasApple());
        self::assertSame('pass.com.example.event', $context->apple?->passTypeIdentifier);
        self::assertSame('https://passes.example.com/wallet-kit/apple/', $context->apple->webServiceURL);
    }

    public function testGoogleAndSamsungDefaultsComeFromTheConfiguration(): void
    {
        $factory = new WalletContextFactory(
            null,
            null,
            new GoogleCredentials('/sa.json'),
            new SamsungCredentials('partner', '/key.pem', 'cert'),
            googleDefaults: ['issuerName' => 'ACME', 'defaultReviewStatus' => 'APPROVED', 'defaultObjectState' => 'INACTIVE'],
            samsungDefaults: ['language' => 'fr', 'providerName' => 'ACME', 'appLinkLogo' => 'https://example.com/logo.png', 'appLinkName' => 'ACME', 'appLinkData' => 'https://example.com'],
        );

        $context = $factory->createContext();

        // Defaults alone do not enable a platform: ids are per pass.
        self::assertFalse($context->hasGoogle());
        self::assertFalse($context->hasSamsung());

        $context = $context->withGoogle('issuer.class', 'issuer.object')->withSamsung('ref-1');

        self::assertEquals(new GoogleWalletContext('issuer.class', 'issuer.object', ReviewStatusEnum::APPROVED, StateEnum::INACTIVE, 'ACME'), $context->google);
        self::assertEquals(new SamsungWalletContext('ref-1', 'fr', 'https://example.com/logo.png', 'ACME', 'https://example.com', 'ACME'), $context->samsung);
    }

    public function testDefaultsOfUnconfiguredPlatformsAreIgnored(): void
    {
        $factory = new WalletContextFactory(null, null, googleDefaults: ['issuerName' => 'ACME'], samsungDefaults: ['language' => 'fr']);

        $context = $factory->createContext();

        self::assertNull($context->googleDefaults);
        self::assertNull($context->samsungDefaults);
    }
}
