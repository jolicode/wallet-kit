<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

use Jolicode\WalletKit\Exception\Api\MissingExtensionException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Verifies Google Wallet pass callbacks (save/del events).
 *
 * Google signs callbacks with the "ECv2SigningOnly" protocol (the same scheme as
 * Google Pay payment tokens, see Tink's PaymentMethodTokenRecipient):
 *
 *   1. the intermediate signing key is signed by one of Google's root keys;
 *   2. the message is signed by the intermediate key, bound to the recipient id
 *      (your issuer id).
 *
 * @see https://developers.google.com/wallet/generic/use-cases/use-callbacks-for-saves-and-deletions
 */
final class GoogleCallbackVerifier
{
    public const SENDER_ID = 'GooglePayPasses';
    public const PROTOCOL_VERSION = 'ECv2SigningOnly';

    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly GoogleSigningKeyProviderInterface $keyProvider,
        private readonly string $issuerId,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @return array<string, mixed>|null the decoded signedMessage when the callback is authentic and not expired
     */
    public function verify(string $rawBody): ?array
    {
        if (!\extension_loaded('openssl')) {
            throw new MissingExtensionException('The openssl extension is required to verify Google Wallet callbacks.');
        }

        $envelope = json_decode($rawBody, true);

        if (!\is_array($envelope)
            || !\array_key_exists('protocolVersion', $envelope) || self::PROTOCOL_VERSION !== $envelope['protocolVersion']
            || !\array_key_exists('signature', $envelope) || !\is_string($envelope['signature'])
            || !\array_key_exists('signedMessage', $envelope) || !\is_string($envelope['signedMessage'])
            || !\array_key_exists('intermediateSigningKey', $envelope) || !\is_array($envelope['intermediateSigningKey'])
        ) {
            return null;
        }

        $intermediate = $envelope['intermediateSigningKey'];

        if (!\array_key_exists('signedKey', $intermediate) || !\is_string($intermediate['signedKey'])
            || !\array_key_exists('signatures', $intermediate) || !\is_array($intermediate['signatures'])
        ) {
            return null;
        }

        $signedKey = $intermediate['signedKey'];

        if (!$this->verifyIntermediateKey($signedKey, $intermediate['signatures'])) {
            $this->logger->warning('Google Wallet callback rejected: intermediate signing key not signed by a Google root key.');

            return null;
        }

        $nowMs = (int) (microtime(true) * 1000);
        $key = json_decode($signedKey, true);

        if (!\is_array($key)
            || !\array_key_exists('keyValue', $key) || !\is_string($key['keyValue'])
            || !\array_key_exists('keyExpiration', $key) || !is_numeric($key['keyExpiration'])
            || (int) $key['keyExpiration'] <= $nowMs
        ) {
            $this->logger->warning('Google Wallet callback rejected: intermediate signing key is malformed or expired.');

            return null;
        }

        $intermediatePem = self::toPem($key['keyValue']);
        $signature = base64_decode($envelope['signature'], true);

        if (null === $intermediatePem || false === $signature) {
            return null;
        }

        $signedData = self::lv(self::SENDER_ID)
            . self::lv($this->issuerId)
            . self::lv(self::PROTOCOL_VERSION)
            . self::lv($envelope['signedMessage']);

        if (1 !== @openssl_verify($signedData, $signature, $intermediatePem, \OPENSSL_ALGO_SHA256)) {
            $this->logger->warning('Google Wallet callback rejected: invalid message signature.');

            return null;
        }

        $message = json_decode($envelope['signedMessage'], true);

        if (!\is_array($message)
            || !\array_key_exists('expTimeMillis', $message) || !is_numeric($message['expTimeMillis'])
            || (int) $message['expTimeMillis'] <= $nowMs
        ) {
            $this->logger->warning('Google Wallet callback rejected: message is malformed or expired.');

            return null;
        }

        return $message;
    }

    /**
     * @param array<mixed> $signatures
     */
    private function verifyIntermediateKey(string $signedKey, array $signatures): bool
    {
        $signedData = self::lv(self::SENDER_ID) . self::lv(self::PROTOCOL_VERSION) . self::lv($signedKey);

        foreach ($this->keyProvider->getRootKeys() as $rootKey) {
            $rootPem = self::toPem($rootKey['keyValue']);

            if (null === $rootPem) {
                continue;
            }

            foreach ($signatures as $encoded) {
                if (!\is_string($encoded)) {
                    continue;
                }

                $signature = base64_decode($encoded, true);

                if (false !== $signature && 1 === @openssl_verify($signedData, $signature, $rootPem, \OPENSSL_ALGO_SHA256)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Length-value encoding: 4-byte little-endian length followed by the bytes.
     */
    private static function lv(string $value): string
    {
        return pack('V', \strlen($value)) . $value;
    }

    private static function toPem(string $base64Der): ?string
    {
        $der = base64_decode($base64Der, true);

        if (false === $der || '' === $der) {
            return null;
        }

        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }
}
