<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Samsung\SamsungNotificationVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class SamsungNotificationVerifierTest extends TestCase
{
    private const URI = '/wallet-kit/samsung/cards/card-1/ref-1?cc2=FR&event=ADDED';
    private const PATH = '/wallet-kit/samsung/cards/card-1/ref-1';
    private const RELATIVE_PATH = '/cards/card-1/ref-1';

    private static ?SamsungJwsSigner $signer = null;
    private SamsungNotificationVerifier $verifier;

    protected function setUp(): void
    {
        self::$signer ??= new SamsungJwsSigner();
        $this->verifier = new SamsungNotificationVerifier(self::$signer->certificatePath, SamsungJwsSigner::PARTNER_ID);
    }

    private static function request(string $token): Request
    {
        return Request::create(self::URI, 'POST', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token]);
    }

    private static function nowMillis(): int
    {
        return (int) (microtime(true) * 1000);
    }

    public function testValidTokenWithBase64UrlSignatureIsAccepted(): void
    {
        // Find a token whose signature uses the base64url-only alphabet.
        do {
            $token = self::$signer->token('POST', self::PATH);
            $signature = explode('.', $token)[2];
        } while (!str_contains($signature, '-') && !str_contains($signature, '_'));

        self::assertTrue($this->verifier->verify(self::request($token), 'POST', self::RELATIVE_PATH, 'ref-1'));
    }

    public function testUtcIsReadFromHeaderAsString(): void
    {
        $token = self::$signer->token('POST', self::PATH, ['utc' => (string) self::nowMillis()]);

        self::assertTrue($this->verifier->verify(self::request($token), 'POST'));
    }

    public function testStaleUtcIsRejected(): void
    {
        $token = self::$signer->token('POST', self::PATH, ['utc' => self::nowMillis() - 3_600_000]);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST'));
    }

    public function testDefaultClockSkewIs30Seconds(): void
    {
        $within = self::$signer->token('POST', self::PATH, ['utc' => self::nowMillis() - 25_000]);
        $beyond = self::$signer->token('POST', self::PATH, ['utc' => self::nowMillis() - 31_000]);
        $future = self::$signer->token('POST', self::PATH, ['utc' => self::nowMillis() + 31_000]);

        self::assertTrue($this->verifier->verify(self::request($within), 'POST'));
        self::assertFalse($this->verifier->verify(self::request($beyond), 'POST'));
        self::assertFalse($this->verifier->verify(self::request($future), 'POST'));
    }

    public function testCustomClockSkewIsHonored(): void
    {
        $verifier = new SamsungNotificationVerifier(self::$signer->certificatePath, SamsungJwsSigner::PARTNER_ID, maxClockSkewSeconds: 120);
        $token = self::$signer->token('POST', self::PATH, ['utc' => self::nowMillis() - 90_000]);

        self::assertTrue($verifier->verify(self::request($token), 'POST'));
    }

    public function testMissingUtcIsRejected(): void
    {
        // utc in the payload (not the header) does not count.
        $token = self::$signer->token('POST', self::PATH, ['utc' => null], ['utc' => self::nowMillis()]);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST'));
    }

    /**
     * @param array<string, mixed> $header
     */
    #[DataProvider('invalidHeaders')]
    public function testInvalidHeaderIsRejected(array $header): void
    {
        $token = self::$signer->token('POST', self::PATH, $header);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST'));
    }

    public static function invalidHeaders(): iterable
    {
        yield 'partnerId' => [['partnerId' => 'someone-else']];
        yield 'cty' => [['cty' => 'CARD']];
        yield 'alg' => [['alg' => 'none']];
    }

    public function testCertificateIdIsNotCheckedByDefault(): void
    {
        $other = self::$signer->token('POST', self::PATH, ['certificateId' => 'samsung-cert']);
        $missing = self::$signer->token('POST', self::PATH, ['certificateId' => null]);

        self::assertTrue($this->verifier->verify(self::request($other), 'POST'));
        self::assertTrue($this->verifier->verify(self::request($missing), 'POST'));
    }

    public function testExpectedCertificateIdMustMatch(): void
    {
        $verifier = new SamsungNotificationVerifier(self::$signer->certificatePath, SamsungJwsSigner::PARTNER_ID, 'samsung-cert');

        self::assertTrue($verifier->verify(self::request(self::$signer->token('POST', self::PATH, ['certificateId' => 'samsung-cert'])), 'POST'));
        self::assertFalse($verifier->verify(self::request(self::$signer->token('POST', self::PATH, ['certificateId' => 'other'])), 'POST'));
        self::assertFalse($verifier->verify(self::request(self::$signer->token('POST', self::PATH, ['certificateId' => null])), 'POST'));
    }

    public function testMethodMismatchIsRejected(): void
    {
        $token = self::$signer->token('GET', self::PATH);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST'));
    }

    public function testPathMismatchIsRejected(): void
    {
        $token = self::$signer->token('POST', '/wallet-kit/samsung/cards/card-1/ref-2');

        self::assertFalse($this->verifier->verify(self::request($token), 'POST'));
    }

    public function testSignedQueryIsIgnored(): void
    {
        // The spec binds the path only: whatever query the signed path carries is not compared.
        $token = self::$signer->token('POST', self::PATH . '?cc2=FR&event=DELETED');

        self::assertTrue($this->verifier->verify(self::request($token), 'POST'));
    }

    public function testRelativePathIsRejectedByDefault(): void
    {
        $token = self::$signer->token('POST', self::RELATIVE_PATH);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', self::RELATIVE_PATH));
    }

    public function testRelativePathIsAcceptedWhenEnabled(): void
    {
        $verifier = new SamsungNotificationVerifier(self::$signer->certificatePath, SamsungJwsSigner::PARTNER_ID, acceptRelativePath: true);

        self::assertTrue($verifier->verify(self::request(self::$signer->token('POST', self::RELATIVE_PATH)), 'POST', self::RELATIVE_PATH));
        self::assertTrue($verifier->verify(self::request(self::$signer->token('POST', self::PATH)), 'POST', self::RELATIVE_PATH));
        self::assertFalse($verifier->verify(self::request(self::$signer->token('POST', '/cards/card-1/ref-2')), 'POST', self::RELATIVE_PATH));
    }

    public function testForwardedPrefixIsPartOfTheReceivedPath(): void
    {
        Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_PREFIX);

        try {
            $request = Request::create('/samsung/cards/card-1/ref-1', 'POST', server: [
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PREFIX' => '/api',
                'HTTP_AUTHORIZATION' => 'Bearer ' . self::$signer->token('POST', '/api/samsung/cards/card-1/ref-1'),
            ]);

            self::assertTrue($this->verifier->verify($request, 'POST'));
        } finally {
            Request::setTrustedProxies([], 0);
        }
    }

    public function testPayloadRefIdMustMatch(): void
    {
        $token = self::$signer->token('POST', self::PATH, payloadExtra: ['refId' => 'ref-other']);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST', null, 'ref-1'));
    }

    public function testForeignSignatureIsRejected(): void
    {
        $token = (new SamsungJwsSigner('samsung-jws-foreign'))->token('POST', self::PATH);

        self::assertFalse($this->verifier->verify(self::request($token), 'POST'));
    }

    public function testWithoutPublicKeyRequestsAreRejected(): void
    {
        $verifier = new SamsungNotificationVerifier(null, SamsungJwsSigner::PARTNER_ID);

        self::assertFalse($verifier->isVerificationEnabled());
        self::assertFalse($verifier->verify(Request::create(self::URI, 'POST'), 'POST', self::RELATIVE_PATH));
        self::assertFalse($verifier->verify(self::request(self::$signer->token('POST', self::PATH)), 'POST'));
    }

    public function testWithoutPublicKeyUnverifiedRequestsCanBeAllowed(): void
    {
        $verifier = new SamsungNotificationVerifier(null, SamsungJwsSigner::PARTNER_ID, allowUnverified: true);

        self::assertTrue($verifier->verify(Request::create(self::URI, 'POST'), 'POST', self::RELATIVE_PATH));
    }

    public function testAllowUnverifiedDoesNotBypassAConfiguredKey(): void
    {
        $verifier = new SamsungNotificationVerifier(self::$signer->certificatePath, SamsungJwsSigner::PARTNER_ID, allowUnverified: true);

        self::assertFalse($verifier->verify(self::request('x.y.z'), 'POST'));
    }
}
