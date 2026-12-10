<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Exception\InvalidAppleWebServiceException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class AppleBuilderPayloadTest extends TestCase
{
    use PayloadAssertTrait;

    private const string TOKEN = 'vxwxd7J8AlNNFPS8k0a0FfUFtq0ewzFdc';

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    private function context(?string $webServiceURL = null, ?string $token = null): WalletPlatformContext
    {
        return (new WalletPlatformContext())
            ->withAppleDefaults(
                teamIdentifier: 'TEAM1',
                passTypeIdentifier: 'pass.com.example',
                webServiceURL: $webServiceURL,
                authenticationToken: $token,
            )
            ->withApple(
                teamIdentifier: 'TEAM1',
                passTypeIdentifier: 'pass.com.example',
                serialNumber: 'SN-1',
                organizationName: 'Example Org',
                description: 'Example pass',
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function passJson(WalletPlatformContext $ctx): array
    {
        $data = $this->serializer->normalize(WalletPass::generic($ctx)->build()->apple());
        self::assertIsArray($data);
        self::assertAppleConforms($data);

        return $data;
    }

    public function testAppleWebServiceFromContextReachesPassJson(): void
    {
        $data = $this->passJson($this->context('https://example.com/wallet/', self::TOKEN));

        self::assertSame('https://example.com/wallet/', $data['webServiceURL']);
        self::assertSame(self::TOKEN, $data['authenticationToken']);
    }

    public function testBuilderWebServiceOverridesContext(): void
    {
        $built = WalletPass::generic($this->context('https://example.com/wallet/', self::TOKEN))
            ->withAppleWebService('https://override.example.com/', 'override-token-1234567890')
            ->build();

        $data = $this->serializer->normalize($built->apple());
        self::assertSame('https://override.example.com/', $data['webServiceURL']);
        self::assertSame('override-token-1234567890', $data['authenticationToken']);
    }

    public function testPerPassTokenCompletesContextUrl(): void
    {
        $built = WalletPass::generic($this->context('https://example.com/wallet/'))
            ->withAppleAuthenticationToken(self::TOKEN)
            ->build();

        $data = $this->serializer->normalize($built->apple());
        self::assertSame('https://example.com/wallet/', $data['webServiceURL']);
        self::assertSame(self::TOKEN, $data['authenticationToken']);
    }

    public function testContextUrlWithoutTokenThrows(): void
    {
        $this->expectException(InvalidAppleWebServiceException::class);

        WalletPass::generic($this->context('https://example.com/wallet/'))->build();
    }

    public function testInsecureContextUrlThrows(): void
    {
        $this->expectException(InvalidAppleWebServiceException::class);

        WalletPass::generic($this->context('http://example.com/wallet/', self::TOKEN))->build();
    }

    public function testShortContextTokenThrows(): void
    {
        $this->expectException(InvalidAppleWebServiceException::class);

        WalletPass::generic($this->context('https://example.com/wallet/', 'short'))->build();
    }

    public function testInsecureBuilderUrlThrowsTypedException(): void
    {
        $this->expectException(InvalidAppleWebServiceException::class);

        WalletPass::generic($this->context())->withAppleWebService('http://example.com/');
    }

    public function testNoWebServiceIsOmitted(): void
    {
        $data = $this->passJson($this->context());

        self::assertArrayNotHasKey('webServiceURL', $data);
        self::assertArrayNotHasKey('authenticationToken', $data);
    }
}
