<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;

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

    public function __construct()
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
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
}
