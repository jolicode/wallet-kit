<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;
use Jolicode\WalletKit\Exception\Api\AuthenticationException;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\TestCase;

final class SamsungCardTokenizerTest extends TestCase
{
    private string $partnerKeyPath;
    private string $partnerPublicPem;
    private string $samsungPublicKeyPath;
    private \OpenSSLAsymmetricKey $samsungPrivateKey;

    protected function setUp(): void
    {
        $partnerKey = TestKeys::rsa();
        openssl_pkey_export($partnerKey, $partnerPem);
        $this->partnerPublicPem = openssl_pkey_get_details($partnerKey)['key'];
        $this->partnerKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_partner_') ?: '';
        file_put_contents($this->partnerKeyPath, $partnerPem);

        $samsungKey = TestKeys::rsa('second');
        $this->samsungPrivateKey = $samsungKey;
        $this->samsungPublicKeyPath = tempnam(sys_get_temp_dir(), 'wallet_kit_samsung_pub_') ?: '';
        file_put_contents($this->samsungPublicKeyPath, openssl_pkey_get_details($samsungKey)['key']);
    }

    protected function tearDown(): void
    {
        @unlink($this->partnerKeyPath);
        @unlink($this->samsungPublicKeyPath);
    }

    private function credentials(?string $publicKeyPath): SamsungCredentials
    {
        return new SamsungCredentials('partner-123', $this->partnerKeyPath, 'YMtt', $publicKeyPath);
    }

    public function testTokenizeProducesSignedJwsWrappingEncryptedJwe(): void
    {
        $before = (int) (microtime(true) * 1000);
        $token = (new SamsungCardTokenizer($this->credentials($this->samsungPublicKeyPath)))->tokenize('card', ['card' => ['type' => 'coupon']]);

        $jws = explode('.', $token);
        self::assertCount(3, $jws);

        $header = json_decode(Jwt::base64UrlDecode($jws[0]), true);
        self::assertIsArray($header);
        self::assertSame('RS256', $header['alg']);
        self::assertSame('CARD', $header['cty']);
        self::assertSame('3', (string) $header['ver']);
        self::assertSame('YMtt', $header['certificateId']);
        self::assertSame('partner-123', $header['partnerId']);
        self::assertIsInt($header['utc']);
        self::assertGreaterThanOrEqual($before, $header['utc']);

        self::assertSame(1, openssl_verify($jws[0] . '.' . $jws[1], Jwt::base64UrlDecode($jws[2]), $this->partnerPublicPem, \OPENSSL_ALGO_SHA256));

        $jwe = explode('.', Jwt::base64UrlDecode($jws[1]));
        self::assertCount(5, $jwe);
        [$protected, $encryptedKey, $iv, $ciphertext, $tag] = $jwe;

        self::assertSame(['alg' => 'RSA1_5', 'enc' => 'A128GCM'], json_decode(Jwt::base64UrlDecode($protected), true));

        self::assertTrue(openssl_private_decrypt(Jwt::base64UrlDecode($encryptedKey), $cek, $this->samsungPrivateKey, \OPENSSL_PKCS1_PADDING));
        self::assertSame(16, \strlen($cek));
        self::assertSame(12, \strlen(Jwt::base64UrlDecode($iv)));

        $plaintext = openssl_decrypt(Jwt::base64UrlDecode($ciphertext), 'aes-128-gcm', $cek, \OPENSSL_RAW_DATA, Jwt::base64UrlDecode($iv), Jwt::base64UrlDecode($tag), $protected);
        self::assertSame('{"card":{"type":"coupon"}}', $plaintext);
    }

    public function testTokenizeDoesNotEscapeSlashesNorUnicode(): void
    {
        $token = (new SamsungCardTokenizer($this->credentials($this->samsungPublicKeyPath)))->tokenize('CARD', ['card' => ['title' => 'Café', 'mainImg' => 'https://example.com/a.png']]);

        self::assertSame('{"card":{"title":"Café","mainImg":"https://example.com/a.png"}}', $this->decryptPayload($token));
    }

    private function decryptPayload(string $token): string
    {
        $jws = explode('.', $token);
        [$protected, $encryptedKey, $iv, $ciphertext, $tag] = explode('.', Jwt::base64UrlDecode($jws[1]));
        self::assertTrue(openssl_private_decrypt(Jwt::base64UrlDecode($encryptedKey), $cek, $this->samsungPrivateKey, \OPENSSL_PKCS1_PADDING));

        $plaintext = openssl_decrypt(Jwt::base64UrlDecode($ciphertext), 'aes-128-gcm', $cek, \OPENSSL_RAW_DATA, Jwt::base64UrlDecode($iv), Jwt::base64UrlDecode($tag), $protected);
        self::assertIsString($plaintext);

        return $plaintext;
    }

    public function testTokenizeWithoutSamsungPublicKeyThrows(): void
    {
        $tokenizer = new SamsungCardTokenizer($this->credentials(null));

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('publicKeyPath');
        $tokenizer->tokenize('CARD', ['card' => []]);
    }

    public function testCanEncryptOnlyWithSamsungPublicKey(): void
    {
        self::assertTrue((new SamsungCardTokenizer($this->credentials($this->samsungPublicKeyPath)))->canEncrypt());
        self::assertFalse((new SamsungCardTokenizer($this->credentials(null)))->canEncrypt());
    }

    public function testUnreadableSamsungPublicKeyThrows(): void
    {
        $this->expectException(AuthenticationException::class);
        new SamsungCardTokenizer($this->credentials('/nonexistent/samsung.crt'));
    }
}
