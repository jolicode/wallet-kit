<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Google;

use Jolicode\WalletKit\Bundle\Google\GoogleCallbackVerifier;
use PHPUnit\Framework\TestCase;

final class GoogleCallbackVerifierTest extends TestCase
{
    private GoogleCallbackSigner $signer;
    private GoogleCallbackVerifier $verifier;

    protected function setUp(): void
    {
        $this->signer = new GoogleCallbackSigner();
        $this->verifier = new GoogleCallbackVerifier($this->signer, GoogleCallbackSigner::ISSUER_ID);
    }

    public function testValidEnvelopeReturnsSignedMessage(): void
    {
        $message = $this->verifier->verify($this->signer->envelope(['eventType' => 'del', 'nonce' => 'n-1']));

        self::assertIsArray($message);
        self::assertSame('del', $message['eventType']);
        self::assertSame('n-1', $message['nonce']);
        self::assertSame(GoogleCallbackSigner::ISSUER_ID . '.object', $message['objectId']);
    }

    public function testTamperedMessageIsRejected(): void
    {
        self::assertNull($this->verifier->verify($this->signer->envelope(options: ['tamper' => true])));
    }

    public function testWrongRecipientIdIsRejected(): void
    {
        self::assertNull($this->verifier->verify($this->signer->envelope(options: ['recipientId' => 'another-issuer'])));
    }

    public function testExpiredIntermediateKeyIsRejected(): void
    {
        $expired = (int) (microtime(true) * 1000) - 1000;

        self::assertNull($this->verifier->verify($this->signer->envelope(options: ['keyExpiration' => $expired])));
    }

    public function testExpiredMessageIsRejected(): void
    {
        $expired = (int) (microtime(true) * 1000) - 1000;

        self::assertNull($this->verifier->verify($this->signer->envelope(['expTimeMillis' => $expired])));
    }

    public function testWrongProtocolIsRejected(): void
    {
        self::assertNull($this->verifier->verify($this->signer->envelope(options: ['protocolVersion' => 'ECv2'])));
    }

    public function testKeyNotSignedByRootIsRejected(): void
    {
        // Envelope signed by another "Google": its root key is unknown to the verifier.
        self::assertNull($this->verifier->verify((new GoogleCallbackSigner())->envelope()));
    }

    public function testNonObjectBodyIsRejected(): void
    {
        self::assertNull($this->verifier->verify('"x"'));
        self::assertNull($this->verifier->verify('{garbage'));
    }
}
