<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Samsung\SamsungNotificationVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SamsungNotificationVerifierTest extends TestCase
{
    private const PATH = '/cards/card-1/ref-1?cc2=FR&event=ADDED';

    private static ?SamsungJwsSigner $signer = null;
    private SamsungNotificationVerifier $verifier;

    protected function setUp(): void
    {
        self::$signer ??= new SamsungJwsSigner();
        $this->verifier = new SamsungNotificationVerifier(
            self::$signer->certificatePath,
            SamsungJwsSigner::PARTNER_ID,
            SamsungJwsSigner::CERTIFICATE_ID,
        );
    }

    private static function request(string $token): Request
    {
        return Request::create('/x', 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    }

    public function testValidTokenWithBase64UrlSignatureIsAccepted(): void
    {
        // Find a token whose signature uses the base64url-only alphabet.
        do {
            $token = self::$signer->token('POST', self::PATH);
            $signature = explode('.', $token)[2];
        } while (!str_contains($signature, '-') && !str_contains($signature, '_'));

        self::assertTrue($this->verifier->verify(self::request($token), 'POST', self::PATH, 'ref-1'));
    }

    public function testUtcIsReadFromHeaderAsString(): void
    {
        $token = self::$signer->token('POST', self::PATH, ['utc' => (string) (int) (microtime(true) * 1000)]);

        self::assertTrue($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public function testStaleUtcIsRejected(): void
    {
        $token = self::$signer->token('POST', self::PATH, ['utc' => (int) (microtime(true) * 1000) - 3_600_000]);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public function testMissingUtcIsRejected(): void
    {
        // utc in the payload (not the header) does not count.
        $token = self::$signer->token('POST', self::PATH, ['utc' => null], ['utc' => (int) (microtime(true) * 1000)]);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    /**
     * @param array<string, mixed> $header
     */
    #[DataProvider('invalidHeaders')]
    public function testInvalidHeaderIsRejected(array $header): void
    {
        $token = self::$signer->token('POST', self::PATH, $header);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public static function invalidHeaders(): iterable
    {
        yield 'partnerId' => [['partnerId' => 'someone-else']];
        yield 'certificateId' => [['certificateId' => 'other']];
        yield 'cty' => [['cty' => 'CARD']];
        yield 'alg' => [['alg' => 'none']];
    }

    public function testMethodMismatchIsRejected(): void
    {
        $token = self::$signer->token('GET', self::PATH);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public function testPathMismatchIsRejected(): void
    {
        $token = self::$signer->token('POST', '/cards/card-1/ref-2?cc2=FR&event=ADDED');

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public function testQueryMismatchIsRejected(): void
    {
        $token = self::$signer->token('POST', '/cards/card-1/ref-1?cc2=FR&event=DELETED');

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public function testQueryOrderIsIgnored(): void
    {
        $token = self::$signer->token('POST', '/cards/card-1/ref-1?event=ADDED&cc2=FR');

        self::assertTrue($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public function testPathOnlyBindingIsAccepted(): void
    {
        $token = self::$signer->token('POST', '/cards/card-1/ref-1');

        self::assertTrue($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public function testPayloadRefIdMustMatch(): void
    {
        $token = self::$signer->token('POST', self::PATH, payloadExtra: ['refId' => 'ref-other']);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::PATH, 'ref-1'));
    }

    public function testForeignSignatureIsRejected(): void
    {
        $token = (new SamsungJwsSigner())->token('POST', self::PATH);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::PATH));
    }

    public function testWithoutPublicKeyVerificationIsSkipped(): void
    {
        $verifier = new SamsungNotificationVerifier(null, SamsungJwsSigner::PARTNER_ID, SamsungJwsSigner::CERTIFICATE_ID);

        self::assertTrue($verifier->verify(Request::create('/x', 'POST'), 'POST', self::PATH));
    }
}
