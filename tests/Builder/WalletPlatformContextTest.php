<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\GoogleWalletContext;
use Jolicode\WalletKit\Builder\SamsungWalletContext;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Exception\InvalidWalletPlatformContextException;
use Jolicode\WalletKit\Exception\WalletKitInvariantViolationException;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use PHPUnit\Framework\TestCase;

final class WalletPlatformContextTest extends TestCase
{
    public function testWithGoogleKeepsTheBuiltInDefaultsWithoutConfiguredOnes(): void
    {
        $context = (new WalletPlatformContext())->withGoogle('c', 'o');

        self::assertEquals(new GoogleWalletContext('c', 'o', ReviewStatusEnum::UNDER_REVIEW, StateEnum::ACTIVE, null), $context->google);
    }

    public function testWithGoogleFallsBackToTheGoogleDefaults(): void
    {
        $context = (new WalletPlatformContext())
            ->withGoogleDefaults('ACME', ReviewStatusEnum::APPROVED, StateEnum::INACTIVE);

        self::assertFalse($context->hasGoogle(), 'defaults do not enable Google');
        self::assertSame('ACME', $context->googleDefaults?->issuerName);

        $google = $context->withGoogle('c', 'o')->google;
        self::assertEquals(new GoogleWalletContext('c', 'o', ReviewStatusEnum::APPROVED, StateEnum::INACTIVE, 'ACME'), $google);

        // Explicit arguments win over the defaults.
        $google = $context->withGoogle('c', 'o', ReviewStatusEnum::DRAFT, StateEnum::ACTIVE, 'Other')->google;
        self::assertEquals(new GoogleWalletContext('c', 'o', ReviewStatusEnum::DRAFT, StateEnum::ACTIVE, 'Other'), $google);
    }

    public function testWithSamsungFallsBackToTheSamsungDefaults(): void
    {
        $context = (new WalletPlatformContext())
            ->withSamsungDefaults('fr', 'ACME', 'https://example.com/logo.png', 'ACME app', 'https://example.com');

        self::assertFalse($context->hasSamsung(), 'defaults do not enable Samsung');

        self::assertEquals(new SamsungWalletContext('ref', 'fr', 'https://example.com/logo.png', 'ACME app', 'https://example.com', 'ACME'), $context->withSamsung('ref')->samsung);
        self::assertEquals(new SamsungWalletContext('ref', 'de', 'https://example.com/logo.png', 'Other', 'https://example.com', 'ACME'), $context->withSamsung('ref', 'de', appLinkName: 'Other')->samsung);
        self::assertEquals(new SamsungWalletContext('ref'), (new WalletPlatformContext())->withSamsung('ref')->samsung);
    }

    public function testDefaultsSurviveEveryOtherWither(): void
    {
        $context = (new WalletPlatformContext())
            ->withGoogleDefaults('ACME')
            ->withSamsungDefaults('fr')
            ->withAppleDefaults('TEAM', 'pass.com.example')
            ->withApple('TEAM', 'pass.com.example', 'S1', 'Org', 'Desc')
            ->withGoogle('c', 'o')
            ->withSamsung('ref');

        self::assertSame('ACME', $context->googleDefaults?->issuerName);
        self::assertSame('fr', $context->samsungDefaults?->language);
        self::assertSame('ACME', $context->google?->issuerName);
        self::assertSame('fr', $context->samsung?->language);
    }

    public function testAppleDefaultsDoNotEnableAppleNorFeedTheGoogleIssuerName(): void
    {
        $context = (new WalletPlatformContext())
            ->withAppleDefaults('TEAM', 'pass.com.example', 'https://example.com/wallet/')
            ->withGoogle('c', 'o');

        self::assertFalse($context->hasApple());
        self::assertSame('TEAM', $context->appleDefaults?->teamIdentifier);

        $this->expectException(WalletKitInvariantViolationException::class);
        $context->googleIssuerName();
    }

    public function testEmptyAppleOrganizationNameIsNotUsedAsGoogleIssuerName(): void
    {
        $context = (new WalletPlatformContext())
            ->withApple('TEAM', 'pass.com.example', 'S1', '', 'Desc')
            ->withGoogle('c', 'o');

        $this->expectException(WalletKitInvariantViolationException::class);
        $context->googleIssuerName();
    }

    public function testWithAppleFallsBackToTheDefaults(): void
    {
        $context = (new WalletPlatformContext())
            ->withAppleDefaults('TEAM', 'pass.com.example', 'https://example.com/wallet/', 'token-token-token-1')
            ->withApple(null, null, 'S1', 'Org', 'Desc');

        self::assertSame('TEAM', $context->apple?->teamIdentifier);
        self::assertSame('pass.com.example', $context->apple->passTypeIdentifier);
        self::assertSame('https://example.com/wallet/', $context->apple->webServiceURL);
        self::assertSame('token-token-token-1', $context->apple->authenticationToken);
    }

    public function testWithAppleWithoutIdentifierThrows(): void
    {
        $this->expectException(InvalidWalletPlatformContextException::class);
        (new WalletPlatformContext())->withApple('TEAM', null, 'S1', 'Org', 'Desc');
    }
}
