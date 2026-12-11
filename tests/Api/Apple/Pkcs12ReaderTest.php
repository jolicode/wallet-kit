<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Apple;

use Jolicode\WalletKit\Api\Apple\Pkcs12Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class Pkcs12ReaderTest extends TestCase
{
    /**
     * @return iterable<string, array{string, list<string>, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'PEM instead of P12' => ["-----BEGIN CERTIFICATE-----\n", [], 'is PEM-encoded'];
        yield 'wrong password' => ["\x30\x82", ['error:11800071:PKCS12 routines::mac verify failure'], 'wrong password (OpenSSL: error:11800071'];
        yield 'legacy algorithm (OpenSSL 3)' => ["\x30\x82", ['error:0308010C:digital envelope routines::unsupported'], 'uses a legacy algorithm'];
        yield 'RC2 cipher' => ["\x30\x82", ['error:...:RC2-40-CBC unsupported'], 'enable the OpenSSL legacy provider'];
        yield 'corrupt' => ["\x30\x82", ['error:0680007B:asn1 encoding routines::header too long'], 'invalid or corrupt PKCS#12 file, or wrong password (OpenSSL: error:0680007B'];
        yield 'no OpenSSL details' => ['garbage', [], 'invalid or corrupt PKCS#12 file, or wrong password.'];
    }

    /**
     * @param list<string> $opensslErrors
     */
    #[DataProvider('provideErrors')]
    public function testDescribesTheCause(string $content, array $opensslErrors, string $expected): void
    {
        $message = Pkcs12Reader::describeError('/certs/pass.p12', $content, $opensslErrors);

        self::assertStringContainsString('"/certs/pass.p12"', $message);
        self::assertStringContainsString($expected, $message);
        self::assertStringNotContainsString('Check the password', $message);
    }

    public function testUnreadableFile(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unable to read P12 certificate at "/nonexistent/pass.p12".');

        Pkcs12Reader::read('/nonexistent/pass.p12', '', static fn (string $message): \RuntimeException => new \RuntimeException($message));
    }
}
