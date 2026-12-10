<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Google;

use Jolicode\WalletKit\Bundle\Google\GoogleSigningKeyProviderInterface;

/**
 * Builds real ECv2SigningOnly envelopes with throwaway P-256 keys, exactly like
 * Google signs Wallet callbacks.
 *
 * @internal
 */
final class GoogleCallbackSigner implements GoogleSigningKeyProviderInterface
{
    public const ISSUER_ID = '3388000000012345678';

    private readonly \OpenSSLAsymmetricKey $rootKey;
    private readonly \OpenSSLAsymmetricKey $intermediateKey;

    public function __construct()
    {
        $this->rootKey = self::newKey();
        $this->intermediateKey = self::newKey();
    }

    public function getRootKeys(): array
    {
        return [['keyValue' => self::publicDer($this->rootKey), 'keyExpiration' => null]];
    }

    /**
     * @param array<string, mixed> $messageOverrides
     * @param array<string, mixed> $options          recipientId, keyExpiration, protocolVersion, tamper
     */
    public function envelope(array $messageOverrides = [], array $options = []): string
    {
        $nowMs = (int) (microtime(true) * 1000);
        $message = json_encode($messageOverrides + [
            'classId' => self::ISSUER_ID . '.class',
            'objectId' => self::ISSUER_ID . '.object',
            'eventType' => 'save',
            'expTimeMillis' => $nowMs + 60_000,
            'count' => 1,
            'nonce' => bin2hex(random_bytes(8)),
        ], \JSON_THROW_ON_ERROR);

        $signedKey = json_encode([
            'keyValue' => self::publicDer($this->intermediateKey),
            'keyExpiration' => (string) ($options['keyExpiration'] ?? $nowMs + 3_600_000),
        ], \JSON_THROW_ON_ERROR);

        openssl_sign(self::lv('GooglePayPasses') . self::lv('ECv2SigningOnly') . self::lv($signedKey), $keySignature, $this->rootKey, \OPENSSL_ALGO_SHA256);

        $recipient = $options['recipientId'] ?? self::ISSUER_ID;
        openssl_sign(
            self::lv('GooglePayPasses') . self::lv($recipient) . self::lv('ECv2SigningOnly') . self::lv($message),
            $messageSignature,
            $this->intermediateKey,
            \OPENSSL_ALGO_SHA256,
        );

        if ($options['tamper'] ?? false) {
            $message = str_replace('"save"', '"del"', $message);
        }

        return json_encode([
            'protocolVersion' => $options['protocolVersion'] ?? 'ECv2SigningOnly',
            'signature' => base64_encode($messageSignature),
            'intermediateSigningKey' => [
                'signedKey' => $signedKey,
                'signatures' => [base64_encode($keySignature)],
            ],
            'signedMessage' => $message,
        ], \JSON_THROW_ON_ERROR);
    }

    private static function newKey(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

        if (false === $key) {
            throw new \RuntimeException('Unable to generate an EC key.');
        }

        return $key;
    }

    private static function publicDer(\OpenSSLAsymmetricKey $key): string
    {
        $pem = openssl_pkey_get_details($key)['key'];

        return preg_replace('/-----[^-]+-----|\s+/', '', $pem);
    }

    private static function lv(string $value): string
    {
        return pack('V', \strlen($value)) . $value;
    }
}
