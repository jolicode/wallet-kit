<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Android\Normalizer\Issuer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Issuer;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfoActionEnum;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permission;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\PermissionRoleEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class IssuerNormalizerTest extends TestCase
{
    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testIssuerDenormalizationIgnoresUnknownKeysAndCastsInt64(): void
    {
        $issuer = $this->serializer->denormalize(['issuerId' => 3388000000012345, 'kind' => 'walletobjects#issuer', 'smartTapMerchantData' => ['smartTapMerchantId' => 987]], Issuer::class);

        self::assertSame('3388000000012345', $issuer->issuerId);
        self::assertSame('987', $issuer->smartTapMerchantData?->smartTapMerchantId);
    }

    public function testDeprecatedEnumAliasesAndUnknownValuesDenormalize(): void
    {
        $signUp = $this->serializer->denormalize(['action' => 'signUp'], IssuerToUserInfo::class);
        $s2ap = $this->serializer->denormalize(['action' => 's2ap'], IssuerToUserInfo::class);
        $unknown = $this->serializer->denormalize(['action' => 'SOMETHING_NEW'], IssuerToUserInfo::class);
        $writer = $this->serializer->denormalize(['role' => 'writer'], Permission::class);

        self::assertSame(IssuerToUserInfoActionEnum::SIGN_UP, $signUp->action);
        self::assertSame(IssuerToUserInfoActionEnum::S2AP, $s2ap->action);
        self::assertSame('SOMETHING_NEW', $unknown->action, 'values added upstream later are kept as raw strings');
        self::assertSame(PermissionRoleEnum::WRITER, $writer->role);
    }

    public function testUnknownEnumValuesRoundTrip(): void
    {
        $permission = $this->serializer->denormalize(['emailAddress' => 'a@acme.test', 'role' => 'FUTURE_ROLE'], Permission::class);

        self::assertSame('FUTURE_ROLE', $permission->role);
        self::assertSame(['emailAddress' => 'a@acme.test', 'role' => 'FUTURE_ROLE'], $this->serializer->normalize($permission));
        self::assertSame(['action' => 'FUTURE_ACTION'], $this->serializer->normalize(new IssuerToUserInfo(action: 'FUTURE_ACTION')));
    }

    public function testDenormalizingANonArrayThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->serializer->denormalize('nope', Issuer::class);
    }
}
