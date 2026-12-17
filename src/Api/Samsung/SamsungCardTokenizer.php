<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Exception\Api\AuthenticationException;
use Jolicode\WalletKit\Exception\Api\MissingExtensionException;

/**
 * Secure-tokens card payloads for Samsung Wallet (the "cdata" / "ctemplate" values).
 *
 * Samsung's "Card Data Token" spec is a JWS wrapping a JWE:
 * - JWE (compact): the JSON payload encrypted to Samsung's public certificate,
 *   protected header {"alg":"RSA1_5","enc":"A128GCM"} — a random 128-bit CEK is
 *   RSA PKCS#1 v1.5-encrypted, the payload is AES-128-GCM encrypted with the
 *   protected header as additional authenticated data;
 * - JWS (RS256, signed with the partner private key) whose payload is the JWE
 *   compact serialization, header {cty, ver: 3, certificateId, partnerId, utc}.
 *
 * Samsung's public certificate (SamsungCredentials::$publicKeyPath) is therefore
 * required to tokenize anything.
 *
 * @see https://developer.samsung.com/wallet/api_new/references/security.html
 */
final class SamsungCardTokenizer
{
    private const TOKEN_VERSION = '3';
    private const JWE_HEADER = ['alg' => 'RSA1_5', 'enc' => 'A128GCM'];

    private readonly \OpenSSLAsymmetricKey $privateKey;
    private readonly ?\OpenSSLAsymmetricKey $samsungPublicKey;

    public function __construct(
        private readonly SamsungCredentials $credentials,
    ) {
        if (!\extension_loaded('openssl')) {
            throw new MissingExtensionException('The "openssl" PHP extension is required for Samsung card data tokens.');
        }

        $key = @file_get_contents($credentials->privateKeyPath);

        if (false === $key) {
            throw new AuthenticationException(\sprintf('Unable to read Samsung private key at "%s".', $credentials->privateKeyPath));
        }

        $privateKey = openssl_pkey_get_private($key);

        if (false === $privateKey) {
            throw new AuthenticationException('Unable to parse Samsung private key.');
        }
        $this->privateKey = $privateKey;

        $this->samsungPublicKey = null === $credentials->publicKeyPath ? null : self::loadPublicKey($credentials->publicKeyPath);
    }

    /**
     * Whether Samsung's public certificate is configured, which tokenize() requires.
     */
    public function canEncrypt(): bool
    {
        return null !== $this->samsungPublicKey;
    }

    /**
     * Encrypts then signs a complete payload. Callers choose the wrapping keys
     * exactly as their card flow expects (e.g. {"card": …}, {"cardTemplate": …}).
     *
     * @param string               $contentType JWS header "cty" value, e.g. "CARD" or "NOTIFICATION".
     * @param array<string, mixed> $payload     the full payload to encrypt
     */
    public function tokenize(string $contentType, array $payload): string
    {
        if (null === $this->samsungPublicKey) {
            throw new AuthenticationException('Samsung card data tokens are encrypted to Samsung\'s public certificate: configure SamsungCredentials::$publicKeyPath.');
        }

        $jwe = $this->encrypt(json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE), $this->samsungPublicKey);

        $header = Jwt::base64UrlEncode(json_encode([
            'alg' => 'RS256',
            'cty' => strtoupper($contentType),
            'ver' => self::TOKEN_VERSION,
            'certificateId' => $this->credentials->certificateId,
            'partnerId' => $this->credentials->partnerId,
            'utc' => (int) (microtime(true) * 1000),
        ], \JSON_THROW_ON_ERROR));

        $signingInput = $header . '.' . Jwt::base64UrlEncode($jwe);
        $signature = '';

        if (!openssl_sign($signingInput, $signature, $this->privateKey, \OPENSSL_ALGO_SHA256)) {
            throw new AuthenticationException(\sprintf('Failed to sign Samsung card data token: %s', openssl_error_string() ?: 'unknown error'));
        }

        return $signingInput . '.' . Jwt::base64UrlEncode($signature);
    }

    /**
     * JWE compact serialization (RSA1_5 + A128GCM).
     */
    private function encrypt(string $plaintext, \OpenSSLAsymmetricKey $publicKey): string
    {
        $protectedHeader = Jwt::base64UrlEncode(json_encode(self::JWE_HEADER, \JSON_THROW_ON_ERROR));
        $cek = random_bytes(16);
        $iv = random_bytes(12);

        if (!openssl_public_encrypt($cek, $encryptedKey, $publicKey, \OPENSSL_PKCS1_PADDING)) {
            throw new AuthenticationException(\sprintf('Failed to encrypt Samsung card data key: %s', openssl_error_string() ?: 'unknown error'));
        }

        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-128-gcm', $cek, \OPENSSL_RAW_DATA, $iv, $tag, $protectedHeader);

        if (false === $ciphertext) {
            throw new AuthenticationException(\sprintf('Failed to encrypt Samsung card data: %s', openssl_error_string() ?: 'unknown error'));
        }

        return implode('.', [
            $protectedHeader,
            Jwt::base64UrlEncode($encryptedKey),
            Jwt::base64UrlEncode($iv),
            Jwt::base64UrlEncode($ciphertext),
            Jwt::base64UrlEncode($tag),
        ]);
    }

    private static function loadPublicKey(string $path): \OpenSSLAsymmetricKey
    {
        $content = @file_get_contents($path);

        if (false === $content) {
            throw new AuthenticationException(\sprintf('Unable to read Samsung public certificate at "%s".', $path));
        }

        $key = openssl_pkey_get_public($content);

        if (false === $key) {
            throw new AuthenticationException(\sprintf('Unable to parse Samsung public certificate at "%s".', $path));
        }

        return $key;
    }
}
