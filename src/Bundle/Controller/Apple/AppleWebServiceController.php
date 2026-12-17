<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Controller\Apple;

use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Apple\ApplePassPackagerRegistry;
use Jolicode\WalletKit\Bundle\Apple\ApplePassLocalizationProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\ApplePassPersonalizationProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\ApplePassProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\ApplePersonalizationHandlerInterface;
use Jolicode\WalletKit\Bundle\Apple\AppleRegistrationHandlerInterface;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationOutcome;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Exception\Api\InvalidPersonalizationTokenException;
use Jolicode\WalletKit\Exception\Api\UnknownPassTypeIdentifierException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class AppleWebServiceController
{
    /**
     * IMF-fixdate (RFC 7231). Same as \DateTimeInterface::RFC7231, which is deprecated
     * since PHP 8.5; the literal "GMT" means dates must be converted to UTC first.
     */
    private const HTTP_DATE_FORMAT = 'D, d M Y H:i:s \G\M\T';

    private readonly LoggerInterface $logger;

    private readonly ApplePassPackagerRegistry $packagers;

    /**
     * @param ApplePassPackager|ApplePassPackagerRegistry $passPackager a registry when several pass type identifiers
     *                                                                  (hence signing certificates) are served
     */
    public function __construct(
        private readonly PassRegistrationRepositoryInterface $registrationRepository,
        private readonly ApplePassProviderInterface $passProvider,
        ApplePassPackager|ApplePassPackagerRegistry $passPackager,
        private readonly ?AppleRegistrationHandlerInterface $registrationHandler = null,
        ?LoggerInterface $logger = null,
        private readonly ?ApplePersonalizationHandlerInterface $personalizationHandler = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
        $this->packagers = $passPackager instanceof ApplePassPackagerRegistry ? $passPackager : new ApplePassPackagerRegistry([], $passPackager);
    }

    public function registerDevice(Request $request, string $deviceId, string $passTypeId, string $serialNumber): Response
    {
        if (!$this->authenticatePassRequest($request, $passTypeId, $serialNumber)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        try {
            $body = json_decode($request->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Malformed payloads must not surface as 500 — Apple (or anything else) may send garbage.
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        if (!\is_array($body)
            || !\array_key_exists('pushToken', $body)
            || !\is_string($body['pushToken'])
            || '' === trim($body['pushToken'])
        ) {
            // A registration without a usable push token could never be notified.
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $pushToken = trim($body['pushToken']);

        $result = $this->registrationRepository->register($deviceId, $passTypeId, $serialNumber, $pushToken);

        if (PassRegistrationOutcome::Created === $result->outcome) {
            $this->notifyRegistrationHandler(
                'onDeviceRegistered',
                fn (AppleRegistrationHandlerInterface $registrationHandler) => $registrationHandler->onDeviceRegistered($deviceId, $passTypeId, $serialNumber, $pushToken),
            );
        } elseif (PassRegistrationOutcome::TokenUpdated === $result->outcome) {
            $this->logPushTokenRotation($deviceId, $passTypeId, $serialNumber, $pushToken);

            $this->notifyRegistrationHandler(
                'onPushTokenRotated',
                fn (AppleRegistrationHandlerInterface $registrationHandler) => $registrationHandler->onPushTokenRotated(
                    $deviceId,
                    $passTypeId,
                    $serialNumber,
                    (string) $result->previousPushToken,
                    $pushToken,
                ),
            );
        }
        // Unchanged: idempotent no-op — nothing logged, no hook called.

        return new Response('', PassRegistrationOutcome::Created === $result->outcome ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function unregisterDevice(Request $request, string $deviceId, string $passTypeId, string $serialNumber): Response
    {
        if (!$this->authenticatePassRequest($request, $passTypeId, $serialNumber)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        $removed = $this->registrationRepository->unregister($deviceId, $passTypeId, $serialNumber);

        if (false === $removed) {
            // Apple expects a 2xx on unregister even when registration data does not
            // match the stored row (device mismatch, pruned rows...): a failure answer
            // leaves zombie registrations that keep receiving pushes. Replying 2xx
            // indiscriminately is safe — the authentication token already proved the
            // caller owns this pass.
            $this->logger->warning('Apple Wallet pass unregistration without matching device', [
                'deviceId' => $deviceId,
                'passTypeId' => $passTypeId,
                'serialNumber' => $serialNumber,
            ]);

            return new Response('', Response::HTTP_OK);
        }

        $this->notifyRegistrationHandler(
            'onDeviceUnregistered',
            fn (AppleRegistrationHandlerInterface $registrationHandler) => $registrationHandler->onDeviceUnregistered($deviceId, $passTypeId, $serialNumber),
        );

        return new Response('', Response::HTTP_OK);
    }

    /**
     * "Get the list of updatable passes": Apple sends this request WITHOUT any
     * Authorization header, so it is not authenticated. The answer is scoped to
     * the passes this device is registered for, so nothing leaks beyond what the
     * device already holds.
     */
    public function getSerialNumbers(Request $request, string $deviceId, string $passTypeId): Response
    {
        $registered = $this->registrationRepository->findSerialNumbers($deviceId, $passTypeId);

        if ([] === $registered) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $serialNumbers = $registered;
        $passesUpdatedSince = $request->query->get('passesUpdatedSince');

        if (\is_string($passesUpdatedSince) && '' !== $passesUpdatedSince) {
            $since = self::parseUpdatedSinceTag($passesUpdatedSince);

            if (null === $since) {
                return new Response('', Response::HTTP_BAD_REQUEST);
            }

            $serialNumbers = array_values(array_intersect(
                $registered,
                $this->passProvider->getUpdatedSerialNumbers($passTypeId, $since),
            ));
        }

        if ([] === $serialNumbers) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $lastUpdated = $this->computeLastUpdated($passTypeId, $serialNumbers);

        return new JsonResponse([
            'serialNumbers' => $serialNumbers,
            // Opaque tag echoed back by the device as ?passesUpdatedSince=: a Unix
            // timestamp is URL-safe (an ATOM date's "+" would decode to a space).
            'lastUpdated' => (string) $lastUpdated->getTimestamp(),
        ]);
    }

    public function getLatestPass(Request $request, string $passTypeId, string $serialNumber): Response
    {
        if (!$this->authenticatePassRequest($request, $passTypeId, $serialNumber)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        $lastModified = $this->passProvider->getLastModified($passTypeId, $serialNumber);

        $ifModifiedSinceHeader = $request->headers->get('If-Modified-Since');
        if (null !== $lastModified && null !== $ifModifiedSinceHeader) {
            $ifModifiedSince = self::parseHttpDate($ifModifiedSinceHeader);

            // HTTP dates have second precision: compare whole seconds, otherwise a
            // lastModified carrying microseconds would never match.
            if (null !== $ifModifiedSince && $lastModified->getTimestamp() <= $ifModifiedSince->getTimestamp()) {
                return new Response('', Response::HTTP_NOT_MODIFIED);
            }
        }

        try {
            $packager = $this->packagers->get($passTypeId);
        } catch (UnknownPassTypeIdentifierException) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        $builtPass = $this->passProvider->getPass($passTypeId, $serialNumber);
        $images = $this->passProvider->getPassImages($passTypeId, $serialNumber);

        $localizations = $this->passProvider instanceof ApplePassLocalizationProviderInterface
            ? $this->passProvider->getPassLocalizations($passTypeId, $serialNumber)
            : [];

        $personalization = $this->passProvider instanceof ApplePassPersonalizationProviderInterface
            ? $this->passProvider->getPassPersonalization($passTypeId, $serialNumber)
            : null;

        $pkpassContent = $packager->package($builtPass->apple(), $images, $localizations, $personalization);

        $headers = ['Content-Type' => ApplePassPackager::MIME_TYPE_PKPASS];
        if (null !== $lastModified) {
            $headers['Last-Modified'] = $lastModified->setTimezone(new \DateTimeZone('UTC'))->format(self::HTTP_DATE_FORMAT);
        }

        return new Response($pkpassContent, Response::HTTP_OK, $headers);
    }

    /**
     * Receives the sign-up data of a personalizable pass and answers with the signed
     * personalization token. Apple does not authenticate this request, so the pass
     * type certificate (which also signs manifest.json) must never act as a signing
     * oracle: only an existing pass that still awaits personalization is accepted,
     * and only an opaque token is signed.
     */
    public function personalizePass(Request $request, string $passTypeId, string $serialNumber): Response
    {
        if (null === $this->personalizationHandler
            || !$this->packagers->has($passTypeId)
            || !$this->passProvider instanceof ApplePassPersonalizationProviderInterface
        ) {
            return new Response('', Response::HTTP_NOT_FOUND);
        }

        // Unknown pass, not personalizable, or already personalized: one answer for
        // all three, so the endpoint does not reveal which serial numbers exist.
        if (null === $this->passProvider->getAuthenticationToken($passTypeId, $serialNumber)
            || null === $this->passProvider->getPassPersonalization($passTypeId, $serialNumber)
        ) {
            $this->logger->warning('Apple Wallet personalization refused: unknown or non-personalizable pass', [
                'passTypeId' => $passTypeId,
                'serialNumber' => $serialNumber,
            ]);

            return new Response('', Response::HTTP_NOT_FOUND);
        }

        try {
            $body = json_decode($request->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        if (!\is_array($body) || !\array_key_exists('personalizationToken', $body) || !\is_string($body['personalizationToken'])) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        // Sign first: the handler must never run for a request we refuse to answer.
        try {
            $signedToken = $this->packagers->get($passTypeId)->signPersonalizationToken($body['personalizationToken']);
        } catch (InvalidPersonalizationTokenException) {
            // Never log the token itself: it may be an attempt to get forged content signed.
            $this->logger->warning('Apple Wallet personalization refused: malformed personalization token', [
                'passTypeId' => $passTypeId,
                'serialNumber' => $serialNumber,
            ]);

            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $info = [];
        if (\array_key_exists('requiredPersonalizationInfo', $body) && \is_array($body['requiredPersonalizationInfo'])) {
            foreach (['emailAddress', 'familyName', 'fullName', 'givenName', 'ISOCountryCode', 'phoneNumber', 'postalCode'] as $key) {
                if (\array_key_exists($key, $body['requiredPersonalizationInfo']) && \is_string($body['requiredPersonalizationInfo'][$key])) {
                    $info[$key] = $body['requiredPersonalizationInfo'][$key];
                }
            }
        }

        $this->personalizationHandler->onPassPersonalized($passTypeId, $serialNumber, $info);

        return new Response($signedToken, Response::HTTP_OK, ['Content-Type' => 'application/octet-stream']);
    }

    public function log(Request $request): Response
    {
        $content = $request->getContent();

        if ('' !== $content) {
            try {
                $body = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
                if (\is_array($body) && \array_key_exists('logs', $body) && \is_array($body['logs'])) {
                    foreach ($body['logs'] as $entry) {
                        $this->logger->debug('Apple PassKit device log: {entry}', ['entry' => $entry]);
                    }
                }
            } catch (\JsonException) {
                // Ignore malformed log payloads — Apple spec does not require us to act on them.
            }
        }

        return new Response('', Response::HTTP_OK);
    }

    private function logPushTokenRotation(string $deviceId, string $passTypeId, string $serialNumber, string $newPushToken): void
    {
        $this->logger->info('Apple Wallet pass push token rotated', [
            'deviceId' => $deviceId,
            'passTypeId' => $passTypeId,
            'serialNumber' => $serialNumber,
            // Hashed: the raw push token must not end up in logs.
            'pushTokenHash' => substr(hash('sha256', $newPushToken), 0, 12),
        ]);
    }

    /**
     * @param \Closure(AppleRegistrationHandlerInterface): void $call
     */
    private function notifyRegistrationHandler(string $lifecycleStep, \Closure $call): void
    {
        if (null === $this->registrationHandler) {
            return;
        }

        try {
            $call($this->registrationHandler);
        } catch (\Throwable $exception) {
            // Best-effort: an application handler failure must never break the
            // Apple Web Service contract with the device.
            $this->logger->warning(\sprintf('Apple Wallet registration handler %s failed: %s', $lifecycleStep, $exception->getMessage()), [
                'exception' => $exception::class,
            ]);
        }
    }

    private function authenticatePassRequest(Request $request, string $passTypeId, string $serialNumber): bool
    {
        $expected = $this->passProvider->getAuthenticationToken($passTypeId, $serialNumber);

        if (null === $expected) {
            return false;
        }

        $token = $this->extractApplePassToken($request);

        return null !== $token && hash_equals($expected, $token);
    }

    private function extractApplePassToken(Request $request): ?string
    {
        $header = $request->headers->get('Authorization') ?? '';

        if (1 !== preg_match('/^ApplePass\s+(.+)$/', $header, $m)) {
            return null;
        }

        return trim($m[1]);
    }

    /**
     * @param string[] $serialNumbers
     */
    private function computeLastUpdated(string $passTypeId, array $serialNumbers): \DateTimeImmutable
    {
        $latest = null;
        foreach ($serialNumbers as $serialNumber) {
            $modified = $this->passProvider->getLastModified($passTypeId, $serialNumber);
            if (null !== $modified && (null === $latest || $modified > $latest)) {
                $latest = $modified;
            }
        }

        return $latest ?? new \DateTimeImmutable();
    }

    /**
     * Parses the tag previously returned as "lastUpdated": a Unix timestamp, or
     * (tags issued by earlier versions) an ATOM date whose "+" was decoded to a space.
     */
    private static function parseUpdatedSinceTag(string $tag): ?\DateTimeImmutable
    {
        try {
            // A timestamp too large for the date parser throws too.
            return new \DateTimeImmutable(ctype_digit($tag) ? '@' . $tag : str_replace(' ', '+', $tag));
        } catch (\Exception) {
            return null;
        }
    }

    private static function parseHttpDate(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat(self::HTTP_DATE_FORMAT, $value, new \DateTimeZone('UTC'));

        if (false !== $date) {
            return $date;
        }

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception) {
            return null;
        }
    }
}
