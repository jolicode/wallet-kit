<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Google;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Exception\Api\AuthenticationException;
use Jolicode\WalletKit\Exception\Api\MissingExtensionException;
use Jolicode\WalletKit\Exception\Api\SaveLinkTooLongException;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Builds "Add to Google Wallet" links offline: a savetowallet JWT signed with the
 * service-account key, appended to https://pay.google.com/gp/v/save/.
 *
 * @see https://developers.google.com/wallet/reference/rest/v1/Jwt
 */
final class GoogleSaveLinkGenerator
{
    private const SAVE_URL_PREFIX = 'https://pay.google.com/gp/v/save/';

    /**
     * Google documents that save links longer than ~1800 characters may fail
     * (browser URL limits). Measured on the full URL.
     */
    public const MAX_URL_LENGTH = 1800;

    /**
     * @param list<string> $origins        domains allowed to embed the save button
     *                                     ("origins" claim), as scheme://host[:port]
     * @param int|null     $linkTtlSeconds when set, adds an "exp" claim (not part of Google's
     *                                     documented spec); null keeps links valid indefinitely,
     *                                     which suits emails and QR codes
     */
    public function __construct(
        private readonly NormalizerInterface $normalizer,
        private readonly GoogleCredentials $credentials,
        private readonly array $origins = [],
        private readonly ?int $linkTtlSeconds = null,
    ) {
        if (!\extension_loaded('openssl')) {
            throw new MissingExtensionException('The "openssl" PHP extension is required for Google Save Link generation.');
        }

        self::assertValidOrigins($origins);

        if (null !== $linkTtlSeconds && $linkTtlSeconds < 1) {
            throw new InvalidPayloadException('The Google save link TTL must be at least 1 second.');
        }
    }

    /**
     * Full class + full object: works even when nothing exists on Google's side yet.
     *
     * @return string https://pay.google.com/gp/v/save/{jwt}
     */
    public function generateSaveLink(GoogleWalletPair $pair): string
    {
        return $this->generate((new GoogleSaveLinkPayload())->addPair($pair));
    }

    /**
     * Full objects only, for classes that already exist on Google's side.
     *
     * @return string https://pay.google.com/gp/v/save/{jwt}
     */
    public function generateObjectOnlySaveLink(GoogleWalletPair ...$pairs): string
    {
        $payload = new GoogleSaveLinkPayload();

        foreach ($pairs as $pair) {
            $payload->addPair($pair, includeClass: false);
        }

        return $this->generate($payload);
    }

    /**
     * Object IDs only ("skinny" JWT), for objects already inserted through the REST API.
     * The shortest link, and the issuer can still disable or update the objects.
     *
     * @return string https://pay.google.com/gp/v/save/{jwt}
     */
    public function generateSaveLinkForObjectIds(GoogleVerticalEnum $vertical, string ...$objectIds): string
    {
        $payload = new GoogleSaveLinkPayload();

        foreach ($objectIds as $objectId) {
            $payload->addObjectReference($vertical, $objectId);
        }

        return $this->generate($payload);
    }

    /**
     * @return string https://pay.google.com/gp/v/save/{jwt}
     *
     * @throws SaveLinkTooLongException when the URL exceeds MAX_URL_LENGTH characters
     */
    public function generate(GoogleSaveLinkPayload $payload): string
    {
        $url = self::SAVE_URL_PREFIX . $this->signJwt($this->normalizePayload($payload));

        if (\strlen($url) > self::MAX_URL_LENGTH) {
            throw new SaveLinkTooLongException(\strlen($url), self::MAX_URL_LENGTH);
        }

        return $url;
    }

    /**
     * Signed "savetowallet" JWT embedding the pair's class and object. Can be
     * used in a save link or sent through GoogleWalletClient::insertJwt(), which
     * has no URL length limit.
     */
    public function generateJwt(GoogleWalletPair $pair): string
    {
        return $this->signJwt($this->normalizePayload((new GoogleSaveLinkPayload())->addPair($pair)));
    }

    /**
     * Signs an already-normalized "savetowallet" payload with the service account key.
     *
     * @param array<string, mixed> $payload the JWT "payload" claim (genericObjects, loyaltyClasses…)
     * @param list<string>         $origins domains allowed to render the save button; defaults
     *                                      to the origins given to the constructor
     */
    public function signJwt(array $payload, array $origins = []): string
    {
        if ([] === $payload) {
            throw new InvalidPayloadException('A Google save link needs at least one class or object.');
        }

        self::assertValidOrigins($origins);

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
            'origins' => [] === $origins ? $this->origins : $origins,
            'payload' => $payload,
        ];

        if (null !== $this->linkTtlSeconds) {
            $claims['exp'] = $now + $this->linkTtlSeconds;
        }

        $header = Jwt::base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], \JSON_THROW_ON_ERROR));
        $signingInput = $header . '.' . Jwt::base64UrlEncode(json_encode($claims, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));

        $key = openssl_pkey_get_private($privateKey);

        if (false === $key) {
            throw new AuthenticationException('Unable to read private key from Google service account.');
        }

        $signature = '';

        if (!openssl_sign($signingInput, $signature, $key, \OPENSSL_ALGO_SHA256)) {
            throw new AuthenticationException(\sprintf('Failed to sign save link JWT: %s', openssl_error_string() ?: 'unknown error'));
        }

        return $signingInput . '.' . Jwt::base64UrlEncode($signature);
    }

    /**
     * @param list<string> $origins
     */
    private static function assertValidOrigins(array $origins): void
    {
        foreach ($origins as $origin) {
            if (1 !== preg_match('#^https?://[^/\s?\#:@]+(:\d{1,5})?$#i', $origin)) {
                throw new InvalidPayloadException(\sprintf('Invalid Google save link origin "%s": expected "scheme://host[:port]".', $origin));
            }
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function normalizePayload(GoogleSaveLinkPayload $payload): array
    {
        $normalized = [];

        foreach ($payload->getEntries() as $key => $entries) {
            $isClasses = str_ends_with($key, 'Classes');
            $seenIds = [];
            $items = [];

            foreach ($entries as $entry) {
                $item = \is_array($entry) ? $entry : $this->normalizer->normalize($entry);

                // Several objects sharing a class must not repeat it.
                if ($isClasses && \is_array($item) && \array_key_exists('id', $item) && \is_string($item['id'])) {
                    if (\array_key_exists($item['id'], $seenIds)) {
                        continue;
                    }

                    $seenIds[$item['id']] = true;
                }

                $items[] = $item;
            }

            $normalized[$key] = $items;
        }

        return $normalized;
    }
}
