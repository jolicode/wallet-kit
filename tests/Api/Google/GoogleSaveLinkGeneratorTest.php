<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Google;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkPayload;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Exception\Api\SaveLinkTooLongException;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyObject;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class GoogleSaveLinkGeneratorTest extends TestCase
{
    private const URL_PREFIX = 'https://pay.google.com/gp/v/save/';

    private string $serviceAccountPath;
    private string $publicKeyPem;

    protected function setUp(): void
    {
        $privatePem = TestKeys::rsaPrivateKeyPem();
        $this->publicKeyPem = TestKeys::rsaPublicKeyPem();

        $this->serviceAccountPath = tempnam(sys_get_temp_dir(), 'wallet_kit_sa_') ?: '';
        file_put_contents($this->serviceAccountPath, json_encode([
            'type' => 'service_account',
            'client_email' => 'test@test-project.iam.gserviceaccount.com',
            'private_key' => $privatePem,
        ], \JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        @unlink($this->serviceAccountPath);
    }

    public function testGenerateSaveLinkEmbedsClassAndObject(): void
    {
        $link = $this->createGenerator()->generateSaveLink($this->genericPair());

        self::assertStringStartsWith(self::URL_PREFIX, $link);

        $header = $this->decodeSegment($link, 0);
        self::assertSame('RS256', $header['alg']);
        self::assertSame('JWT', $header['typ']);

        $claims = $this->decodeVerifiedClaims($link);
        self::assertSame('test@test-project.iam.gserviceaccount.com', $claims['iss']);
        self::assertSame('google', $claims['aud']);
        self::assertSame('savetowallet', $claims['typ']);
        self::assertIsInt($claims['iat']);
        self::assertSame([], $claims['origins']);
        self::assertSame([
            'genericClasses' => [['id' => 'issuer.genericClass']],
            'genericObjects' => [['id' => 'issuer.genericObject']],
        ], $claims['payload']);
    }

    public function testNoExpClaimByDefault(): void
    {
        $claims = $this->decodeVerifiedClaims($this->createGenerator()->generateSaveLink($this->genericPair()));

        self::assertArrayNotHasKey('exp', $claims);
    }

    public function testExpClaimFollowsConfiguredTtl(): void
    {
        $generator = $this->createGenerator(linkTtlSeconds: 900);
        $claims = $this->decodeVerifiedClaims($generator->generateSaveLink($this->genericPair()));

        self::assertSame(900, $claims['exp'] - $claims['iat']);
    }

    public function testOriginsClaim(): void
    {
        $generator = $this->createGenerator(origins: ['https://example.com', 'http://localhost:8080']);
        $claims = $this->decodeVerifiedClaims($generator->generateSaveLink($this->genericPair()));

        self::assertSame(['https://example.com', 'http://localhost:8080'], $claims['origins']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidOrigins(): iterable
    {
        yield 'no scheme' => ['example.com'];
        yield 'with path' => ['https://example.com/path'];
        yield 'trailing slash' => ['https://example.com/'];
        yield 'other scheme' => ['ftp://example.com'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidOrigins')]
    public function testInvalidOriginIsRejected(string $origin): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createGenerator(origins: [$origin]);
    }

    public function testInvalidTtlIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createGenerator(linkTtlSeconds: 0);
    }

    public function testObjectOnlySaveLinkOmitsClasses(): void
    {
        $claims = $this->decodeVerifiedClaims($this->createGenerator()->generateObjectOnlySaveLink($this->genericPair()));

        self::assertSame(['genericObjects' => [['id' => 'issuer.genericObject']]], $claims['payload']);
    }

    public function testSaveLinkForObjectIdsOnlyCarriesReferences(): void
    {
        $normalizer = $this->createMock(NormalizerInterface::class);
        $normalizer->expects(self::never())->method('normalize');
        $generator = new GoogleSaveLinkGenerator($normalizer, new GoogleCredentials($this->serviceAccountPath));

        $claims = $this->decodeVerifiedClaims($generator->generateSaveLinkForObjectIds(GoogleVerticalEnum::LOYALTY, 'issuer.a', 'issuer.b'));

        self::assertSame(['loyaltyObjects' => [['id' => 'issuer.a'], ['id' => 'issuer.b']]], $claims['payload']);
    }

    public function testSeveralPassesAcrossVerticalsInOneLink(): void
    {
        $sharedClass = new GenericClass(id: 'issuer.genericClass');
        $payload = (new GoogleSaveLinkPayload())
            ->addPair(new GoogleWalletPair(GoogleVerticalEnum::GENERIC, $sharedClass, new GenericObject(id: 'issuer.o1', classId: 'issuer.genericClass')))
            ->addPair(new GoogleWalletPair(GoogleVerticalEnum::GENERIC, new GenericClass(id: 'issuer.genericClass'), new GenericObject(id: 'issuer.o2', classId: 'issuer.genericClass')))
            ->addPair($this->loyaltyPair())
            ->addObjectReference(GoogleVerticalEnum::GENERIC, 'issuer.o3')
        ;

        $claims = $this->decodeVerifiedClaims($this->createGenerator()->generate($payload));

        self::assertSame([
            'genericClasses' => [['id' => 'issuer.genericClass']],
            'genericObjects' => [['id' => 'issuer.o1'], ['id' => 'issuer.o2'], ['id' => 'issuer.o3']],
            'loyaltyClasses' => [['id' => 'issuer.loyaltyClass']],
            'loyaltyObjects' => [['id' => 'issuer.loyaltyObject']],
        ], $claims['payload']);
    }

    public function testTooLongLinkThrows(): void
    {
        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['id' => 'issuer.big', 'notes' => str_repeat('x', 2000)]);
        $generator = new GoogleSaveLinkGenerator($normalizer, new GoogleCredentials($this->serviceAccountPath));

        try {
            $generator->generateSaveLink($this->genericPair());
            self::fail('Expected a SaveLinkTooLongException.');
        } catch (SaveLinkTooLongException $e) {
            self::assertSame(GoogleSaveLinkGenerator::MAX_URL_LENGTH, $e->limit);
            self::assertGreaterThan(GoogleSaveLinkGenerator::MAX_URL_LENGTH, $e->length);
            self::assertStringContainsString('generateSaveLinkForObjectIds', $e->getMessage());
        }
    }

    public function testGenerateJwtIsTheSaveLinkToken(): void
    {
        $generator = $this->createGenerator();
        $jwt = $generator->generateJwt($this->loyaltyPair());

        $claims = $this->decodeVerifiedClaims(self::URL_PREFIX . $jwt);
        self::assertSame([
            'loyaltyClasses' => [['id' => 'issuer.loyaltyClass']],
            'loyaltyObjects' => [['id' => 'issuer.loyaltyObject']],
        ], $claims['payload']);
    }

    public function testSignJwtOriginsOverrideTheConfiguredOnes(): void
    {
        $generator = $this->createGenerator(origins: ['https://configured.test']);

        $claims = $this->decodeVerifiedClaims(self::URL_PREFIX . $generator->signJwt(['loyaltyObjects' => [['id' => 'issuer.a']]], ['https://acme.test']));
        self::assertSame(['https://acme.test'], $claims['origins']);

        $claims = $this->decodeVerifiedClaims(self::URL_PREFIX . $generator->signJwt(['loyaltyObjects' => [['id' => 'issuer.a']]]));
        self::assertSame(['https://configured.test'], $claims['origins']);
    }

    public function testClaimsKeepSlashesAndUnicodeUnescaped(): void
    {
        // Escaped "\/" and "\u00e9" lengthen every link, which Google caps in size.
        $jwt = $this->createGenerator(origins: ['https://acme.test'])->signJwt(['loyaltyObjects' => [['id' => 'issuer.a', 'header' => 'Café']]]);

        $claims = Jwt::base64UrlDecode(explode('.', $jwt)[1]);

        self::assertStringContainsString('"origins":["https://acme.test"]', $claims);
        self::assertStringContainsString('"header":"Café"', $claims);
    }

    public function testSignJwtRejectsInvalidOrigins(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createGenerator()->signJwt(['loyaltyObjects' => [['id' => 'issuer.a']]], ['acme.test']);
    }

    public function testEmptyPayloadThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createGenerator()->generate(new GoogleSaveLinkPayload());
    }

    public function testEmptyObjectReferenceIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new GoogleSaveLinkPayload())->addObjectReference(GoogleVerticalEnum::GENERIC, '');
    }

    /**
     * @param list<string> $origins
     */
    private function createGenerator(array $origins = [], ?int $linkTtlSeconds = null): GoogleSaveLinkGenerator
    {
        // Normalizes every model to its ID, enough to assert the payload layout.
        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturnCallback(static fn (object $model): array => ['id' => $model->id]);

        return new GoogleSaveLinkGenerator($normalizer, new GoogleCredentials($this->serviceAccountPath), $origins, $linkTtlSeconds);
    }

    private function genericPair(): GoogleWalletPair
    {
        return new GoogleWalletPair(
            GoogleVerticalEnum::GENERIC,
            new GenericClass(id: 'issuer.genericClass'),
            new GenericObject(id: 'issuer.genericObject', classId: 'issuer.genericClass'),
        );
    }

    private function loyaltyPair(): GoogleWalletPair
    {
        return new GoogleWalletPair(
            GoogleVerticalEnum::LOYALTY,
            new LoyaltyClass(id: 'issuer.loyaltyClass', issuerName: 'Test Issuer', reviewStatus: ReviewStatusEnum::DRAFT),
            new LoyaltyObject(id: 'issuer.loyaltyObject', classId: 'issuer.loyaltyClass', state: StateEnum::ACTIVE),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeVerifiedClaims(string $link): array
    {
        $jwt = substr($link, \strlen(self::URL_PREFIX));
        $parts = explode('.', $jwt);
        self::assertCount(3, $parts);

        $verified = openssl_verify($parts[0] . '.' . $parts[1], Jwt::base64UrlDecode($parts[2]), $this->publicKeyPem, \OPENSSL_ALGO_SHA256);
        self::assertSame(1, $verified, 'The save link JWT signature must verify against the service-account key.');

        return $this->decodeSegment($link, 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeSegment(string $link, int $index): array
    {
        $parts = explode('.', substr($link, \strlen(self::URL_PREFIX)));
        $decoded = json_decode(Jwt::base64UrlDecode($parts[$index]), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }
}
