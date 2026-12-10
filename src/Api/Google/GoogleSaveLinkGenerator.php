<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Google;

use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Exception\Api\AuthenticationException;
use Jolicode\WalletKit\Exception\Api\MissingExtensionException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class GoogleSaveLinkGenerator
{
    /**
     * Bounded lifetime for save-link JWTs, so a leaked link stops working after
     * the TTL instead of minting pass additions forever (Google recommends an exp).
     */
    private const LINK_TTL_SECONDS = 3600;

    public function __construct(
        private readonly NormalizerInterface $normalizer,
        private readonly GoogleCredentials $credentials,
    ) {
        if (!\extension_loaded('openssl')) {
            throw new MissingExtensionException('The "openssl" PHP extension is required for Google Save Link generation.');
        }
    }

    /**
     * @return string https://pay.google.com/gp/v/save/{jwt}
     */
    public function generateSaveLink(GoogleWalletPair $pair): string
    {
        return 'https://pay.google.com/gp/v/save/' . $this->generateJwt($pair);
    }

    /**
     * Signed "savetowallet" JWT embedding the pair's class and object. Can be
     * used in a save link or sent through GoogleWalletClient::insertJwt().
     */
    public function generateJwt(GoogleWalletPair $pair): string
    {
        return $this->signJwt([
            self::classesPayloadKey($pair->vertical) => [$this->normalizer->normalize($pair->issuerClass)],
            self::objectsPayloadKey($pair->vertical) => [$this->normalizer->normalize($pair->passObject)],
        ]);
    }

    /**
     * Signs an arbitrary "savetowallet" payload (e.g. several objects, or objects
     * referencing already-inserted classes) with the service account key.
     *
     * @param array<string, mixed> $payload the JWT "payload" claim (genericObjects, loyaltyClasses…)
     * @param list<string>         $origins domains allowed to render the save button (JS button only)
     */
    public function signJwt(array $payload, array $origins = []): string
    {
        $serviceAccount = $this->credentials->getServiceAccountData();

        $clientEmail = $serviceAccount['client_email'] ?? null;
        $privateKey = $serviceAccount['private_key'] ?? null;

        if (!\is_string($clientEmail) || !\is_string($privateKey)) {
            throw new AuthenticationException('Service account JSON must contain "client_email" and "private_key" fields.');
        }

        $now = time();

        $claims = [
            'iss' => $clientEmail,
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => $now,
            'exp' => $now + self::LINK_TTL_SECONDS,
            'payload' => $payload,
        ];

        if ([] !== $origins) {
            $claims['origins'] = $origins;
        }

        $header = self::base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], \JSON_THROW_ON_ERROR));
        $signingInput = $header . '.' . self::base64UrlEncode(json_encode($claims, \JSON_THROW_ON_ERROR));

        $key = openssl_pkey_get_private($privateKey);

        if (false === $key) {
            throw new AuthenticationException('Unable to read private key from Google service account.');
        }

        $signature = '';

        if (!openssl_sign($signingInput, $signature, $key, \OPENSSL_ALGO_SHA256)) {
            throw new AuthenticationException(\sprintf('Failed to sign save link JWT: %s', openssl_error_string() ?: 'unknown error'));
        }

        return $signingInput . '.' . self::base64UrlEncode($signature);
    }

    private static function objectsPayloadKey(GoogleVerticalEnum $vertical): string
    {
        return match ($vertical) {
            GoogleVerticalEnum::FLIGHT => 'flightObjects',
            GoogleVerticalEnum::EVENT_TICKET => 'eventTicketObjects',
            GoogleVerticalEnum::GENERIC => 'genericObjects',
            GoogleVerticalEnum::GIFT_CARD => 'giftCardObjects',
            GoogleVerticalEnum::LOYALTY => 'loyaltyObjects',
            GoogleVerticalEnum::OFFER => 'offerObjects',
            GoogleVerticalEnum::TRANSIT => 'transitObjects',
        };
    }

    private static function classesPayloadKey(GoogleVerticalEnum $vertical): string
    {
        return match ($vertical) {
            GoogleVerticalEnum::FLIGHT => 'flightClasses',
            GoogleVerticalEnum::EVENT_TICKET => 'eventTicketClasses',
            GoogleVerticalEnum::GENERIC => 'genericClasses',
            GoogleVerticalEnum::GIFT_CARD => 'giftCardClasses',
            GoogleVerticalEnum::LOYALTY => 'loyaltyClasses',
            GoogleVerticalEnum::OFFER => 'offerClasses',
            GoogleVerticalEnum::TRANSIT => 'transitClasses',
        };
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
