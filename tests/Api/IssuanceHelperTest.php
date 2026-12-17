<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api;

use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;
use Jolicode\WalletKit\Api\IssuanceHelper;
use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;
use Jolicode\WalletKit\Api\Samsung\SamsungDataActionEnum;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class IssuanceHelperTest extends TestCase
{
    private string $serviceAccountPath;

    protected function setUp(): void
    {
        $privatePem = TestKeys::rsaPrivateKeyPem();

        $this->serviceAccountPath = tempnam(sys_get_temp_dir(), 'wallet_kit_sa_') ?: '';
        file_put_contents($this->serviceAccountPath, json_encode([
            'type' => 'service_account',
            'client_email' => 'test@test.iam.gserviceaccount.com',
            'private_key' => $privatePem,
        ], \JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        @unlink($this->serviceAccountPath);
    }

    public function testAppleAddToWalletUrlReturnsPassthrough(): void
    {
        $helper = new IssuanceHelper();

        self::assertSame(
            'https://example.com/pass/download/123',
            $helper->appleAddToWalletUrl('https://example.com/pass/download/123'),
        );
    }

    public function testGoogleAddToWalletUrlDelegatesToGenerator(): void
    {
        $pair = new GoogleWalletPair(
            GoogleVerticalEnum::GENERIC,
            new GenericClass(id: 'issuer.genericClass'),
            new GenericObject(id: 'issuer.genericObject', classId: 'issuer.genericClass'),
        );

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'issuer.genericObject']);

        $credentials = new GoogleCredentials($this->serviceAccountPath);
        $generator = new GoogleSaveLinkGenerator($normalizer, $credentials);

        $helper = new IssuanceHelper($generator);

        $url = $helper->googleAddToWalletUrl($pair);
        self::assertStringStartsWith('https://pay.google.com/gp/v/save/', $url);
    }

    public function testGoogleAddToWalletUrlThrowsWithoutGenerator(): void
    {
        $helper = new IssuanceHelper();

        $pair = new GoogleWalletPair(
            GoogleVerticalEnum::GENERIC,
            new GenericClass(id: 'test'),
            new GenericObject(id: 'test', classId: 'test'),
        );

        $this->expectException(\LogicException::class);
        $helper->googleAddToWalletUrl($pair);
    }

    public function testSamsungAddToWalletUrl(): void
    {
        $helper = new IssuanceHelper();

        $cdata = 'eyJhbGciOiJSUzI1NiJ9.eyJjYXJkIjp7fX0.wK_K-signature';
        $url = $helper->samsungAddToWalletUrl('card-123', $cdata);

        // Data Transmit Link: /atw/v3/{cardId}#Clip?cdata={signed card payload}
        self::assertSame('https://a.swallet.link/atw/v3/card-123#Clip?cdata=' . $cdata, $url);
    }

    public function testSamsungAddToWalletUrlEncodesTheToken(): void
    {
        $url = (new IssuanceHelper())->samsungAddToWalletUrl('card-123', 'a+b/c=');

        self::assertSame('https://a.swallet.link/atw/v3/card-123#Clip?cdata=a%2Bb%2Fc%3D', $url);
    }

    public function testSamsungDataFetchUrl(): void
    {
        $url = (new IssuanceHelper())->samsungDataFetchUrl('card-123', 'ref-abc', 'YMtt');

        self::assertSame('https://a.swallet.link/atw/v3/YMtt/card-123#Clip?pdata=ref-abc', $url);
    }

    public function testSamsungDataFetchUrlEncodesTheRefId(): void
    {
        $url = (new IssuanceHelper())->samsungDataFetchUrl('card-123', 'ref id/&#?=', 'AB12');

        self::assertSame('https://a.swallet.link/atw/v3/AB12/card-123#Clip?pdata=ref%20id%2F%26%23%3F%3D', $url);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidSamsungDataFetchArguments(): iterable
    {
        yield 'certificate ID too short' => ['card-123', 'ref', 'abc'];
        yield 'certificate ID too long' => ['card-123', 'ref', 'abcde'];
        yield 'certificate ID not alphanumeric' => ['card-123', 'ref', 'ab-1'];
        yield 'empty refId' => ['card-123', '', 'YMtt'];
        yield 'refId over 128 chars' => ['card-123', str_repeat('r', 129), 'YMtt'];
        yield 'empty card ID' => ['', 'ref', 'YMtt'];
        yield 'card ID over 32 chars' => [str_repeat('c', 33), 'ref', 'YMtt'];
    }

    #[DataProvider('invalidSamsungDataFetchArguments')]
    public function testSamsungDataFetchUrlRejectsInvalidArguments(string $cardId, string $refId, string $certificateId): void
    {
        $this->expectException(\ValueError::class);

        (new IssuanceHelper())->samsungDataFetchUrl($cardId, $refId, $certificateId);
    }

    public function testSamsungDataFetchUrlAcceptsLimitLengths(): void
    {
        $cardId = str_repeat('c', 32);
        $refId = str_repeat('r', 128);

        $url = (new IssuanceHelper())->samsungDataFetchUrl($cardId, $refId, 'YMtt');

        self::assertSame('https://a.swallet.link/atw/v3/YMtt/' . $cardId . '#Clip?pdata=' . $refId, $url);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidSamsungTransmitArguments(): iterable
    {
        yield 'empty card ID' => ['', 'token'];
        yield 'card ID over 32 chars' => [str_repeat('c', 33), 'token'];
        yield 'empty token' => ['card-123', ''];
    }

    #[DataProvider('invalidSamsungTransmitArguments')]
    public function testSamsungAddToWalletUrlRejectsInvalidArguments(string $cardId, string $cdataToken): void
    {
        $this->expectException(\ValueError::class);

        (new IssuanceHelper())->samsungAddToWalletUrl($cardId, $cdataToken);
    }

    public function testSamsungDataActionUrl(): void
    {
        $helper = new IssuanceHelper();

        self::assertSame('https://a.swallet.link/atw/v3/YMtt/card-123#Clip?adata=user_auth', $helper->samsungDataActionUrl('card-123', 'YMtt'));
        self::assertSame('https://a.swallet.link/atw/v3/YMtt/card-123#Clip?adata=user_auth', $helper->samsungDataActionUrl('card-123', 'YMtt', SamsungDataActionEnum::USER_AUTH));
    }

    public function testSamsungDataActionUrlEncodesEveryPart(): void
    {
        $url = (new IssuanceHelper())->samsungDataActionUrl('card 1/#', 'AB12', 'a b&c');

        self::assertSame('https://a.swallet.link/atw/v3/AB12/card%201%2F%23#Clip?adata=a%20b%26c', $url);
    }

    public function testSamsungDataActionUrlAcceptsLimitLengths(): void
    {
        $cardId = str_repeat('c', 32);
        $action = str_repeat('a', 16);

        self::assertSame(
            'https://a.swallet.link/atw/v3/YMtt/' . $cardId . '#Clip?adata=' . $action,
            (new IssuanceHelper())->samsungDataActionUrl($cardId, 'YMtt', $action),
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function invalidSamsungDataActionArguments(): iterable
    {
        yield 'empty card ID' => ['', 'YMtt', 'user_auth'];
        yield 'card ID over 32 chars' => [str_repeat('c', 33), 'YMtt', 'user_auth'];
        yield 'certificate ID too short' => ['card-123', 'abc', 'user_auth'];
        yield 'certificate ID not alphanumeric' => ['card-123', 'ab-1', 'user_auth'];
        yield 'empty action' => ['card-123', 'YMtt', ''];
        yield 'action over 16 chars' => ['card-123', 'YMtt', str_repeat('a', 17)];
    }

    #[DataProvider('invalidSamsungDataActionArguments')]
    public function testSamsungDataActionUrlRejectsInvalidArguments(string $cardId, string $certificateId, string $action): void
    {
        $this->expectException(\ValueError::class);

        (new IssuanceHelper())->samsungDataActionUrl($cardId, $certificateId, $action);
    }

    public function testSamsungAddToWalletUrlAcceptsTheDocumentedMinimalCouponAboveTwoKilobytes(): void
    {
        // The Samsung-only coupon of docs/builder-examples.md.
        $context = (new WalletPlatformContext())->withSamsung(
            refId: 'coupon-samsung-001',
            appLinkLogo: 'https://example.com/logo.png',
            appLinkName: 'Example Shop',
            appLinkData: 'https://example.com',
            providerName: 'Example Shop',
        );
        $card = WalletPass::offer($context, title: '10% off', provider: 'Example Shop', redemptionChannel: RedemptionChannelEnum::INSTORE)
            ->addAppleBarcode(new Barcode(altText: 'Promo', format: BarcodeFormatEnum::QR, message: 'SAVE10', messageEncoding: 'utf-8'))
            ->withGoogleValidityWindow('2026-04-01T00:00:00Z', '2026-06-30T23:59:59Z')
            ->withSamsungMainImage('https://example.com/coupon.png')
            ->build()
            ->samsung();

        $samsungKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_') ?: '';
        $samsungPublicKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_pub_') ?: '';
        file_put_contents($samsungKeyPath, TestKeys::rsaPrivateKeyPem());
        file_put_contents($samsungPublicKeyPath, openssl_pkey_get_details(TestKeys::rsa('second'))['key']);

        try {
            $payload = BuilderTestSerializerFactory::create()->normalize($card);
            self::assertIsArray($payload);
            $cdata = (new SamsungCardTokenizer(new SamsungCredentials('partner-123', $samsungKeyPath, 'YMtt', $samsungPublicKeyPath)))->tokenize('CARD', $payload);
        } finally {
            @unlink($samsungKeyPath);
            @unlink($samsungPublicKeyPath);
        }

        self::assertGreaterThan(2048, \strlen($cdata));
        self::assertSame(
            'https://a.swallet.link/atw/v3/card-123#Clip?cdata=' . $cdata,
            (new IssuanceHelper())->samsungAddToWalletUrl('card-123', $cdata),
        );
    }

    public function testAppleAddToWalletUrlRejectsNonHttps(): void
    {
        $this->expectException(\ValueError::class);

        (new IssuanceHelper())->appleAddToWalletUrl('http://example.com/pass/download/123');
    }
}
