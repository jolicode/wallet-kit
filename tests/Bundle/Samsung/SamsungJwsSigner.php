<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Tests\Support\TestKeys;

/**
 * Plays Samsung's role: signs inbound Partner API calls with an RSA key whose
 * self-signed certificate is written to $certificatePath.
 *
 * @internal
 */
final class SamsungJwsSigner
{
    public const PARTNER_ID = 'partner-1';
    public const CERTIFICATE_ID = 'YMtt';

    public readonly string $certificatePath;
    private readonly \OpenSSLAsymmetricKey $key;

    /**
     * @param string $keyName TestKeys name of the RSA key: pass another one for a foreign signer
     */
    public function __construct(string $keyName = 'samsung-jws')
    {
        $key = TestKeys::rsa($keyName);
        $csr = openssl_csr_new(['CN' => 'Samsung Wallet Test'], $key);
        openssl_x509_export(openssl_csr_sign($csr, null, $key, 1), $certificate);
        $this->key = $key;

        $this->certificatePath = sys_get_temp_dir() . '/samsung-cert-' . bin2hex(random_bytes(4)) . '.pem';
        file_put_contents($this->certificatePath, $certificate);
    }

    /**
     * @param array<string, mixed> $headerOverrides
     * @param array<string, mixed> $payloadExtra
     */
    public function token(string $method, string $path, array $headerOverrides = [], array $payloadExtra = []): string
    {
        $header = Jwt::base64UrlEncode(json_encode($headerOverrides + [
            'alg' => 'RS256',
            'cty' => 'AUTH',
            'ver' => '3',
            'partnerId' => self::PARTNER_ID,
            'certificateId' => self::CERTIFICATE_ID,
            'utc' => (int) (microtime(true) * 1000),
        ], \JSON_THROW_ON_ERROR));

        $payload = Jwt::base64UrlEncode(json_encode(['API' => ['method' => $method, 'path' => $path]] + $payloadExtra, \JSON_THROW_ON_ERROR));

        openssl_sign($header . '.' . $payload, $signature, $this->key, \OPENSSL_ALGO_SHA256);

        return $header . '.' . $payload . '.' . Jwt::base64UrlEncode($signature);
    }

    /**
     * Server parameters of a request Samsung signs for $uri: the token binds the
     * request path (without query), plus a fresh x-request-id.
     *
     * @param array<string, mixed> $headerOverrides
     * @param array<string, mixed> $payloadExtra
     *
     * @return array<string, string>
     */
    public function server(string $method, string $uri, array $headerOverrides = [], array $payloadExtra = []): array
    {
        return [
            'HTTP_AUTHORIZATION' => 'Bearer ' . $this->token($method, (string) parse_url($uri, \PHP_URL_PATH), $headerOverrides, $payloadExtra),
            'HTTP_X_REQUEST_ID' => bin2hex(random_bytes(16)),
        ];
    }

    /**
     * Opens a partner card data token (JWS wrapping a JWE encrypted to this certificate).
     *
     * @return array<string, mixed>
     */
    public function openCardToken(string $token): array
    {
        $jwe = explode('.', Jwt::base64UrlDecode(explode('.', $token)[1]));
        [$protected, $encryptedKey, $iv, $ciphertext, $tag] = $jwe;

        openssl_private_decrypt(Jwt::base64UrlDecode($encryptedKey), $cek, $this->key, \OPENSSL_PKCS1_PADDING);
        $plaintext = openssl_decrypt(Jwt::base64UrlDecode($ciphertext), 'aes-128-gcm', $cek, \OPENSSL_RAW_DATA, Jwt::base64UrlDecode($iv), Jwt::base64UrlDecode($tag), $protected);

        return json_decode((string) $plaintext, true, 512, \JSON_THROW_ON_ERROR);
    }
}
