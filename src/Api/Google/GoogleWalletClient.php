<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Google;

use Jolicode\WalletKit\Api\Auth\GoogleOAuth2Authenticator;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\NormalizedGoogleWalletPair;
use Jolicode\WalletKit\Exception\Api\ApiResponseException;
use Jolicode\WalletKit\Exception\Api\HttpRequestException;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class GoogleWalletClient
{
    private const BASE_URL = 'https://walletobjects.googleapis.com/walletobjects/v1/';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly NormalizerInterface $normalizer,
        private readonly GoogleOAuth2Authenticator $authenticator,
    ) {
    }

    /**
     * Every pair-based method also accepts a NormalizedGoogleWalletPair, whose
     * already normalized payloads are sent as they are (queued bulk operations).
     */
    public function createClass(GoogleWalletPair|NormalizedGoogleWalletPair $pair): GoogleApiResponse
    {
        $url = self::BASE_URL . self::classSegment($pair->vertical);
        $body = $this->classBody($pair);

        return $this->request('POST', $url, $body);
    }

    public function getClass(GoogleVerticalEnum $vertical, string $classId): GoogleApiResponse
    {
        $url = self::BASE_URL . self::classSegment($vertical) . '/' . self::idSegment($classId);

        return $this->request('GET', $url);
    }

    public function updateClass(GoogleWalletPair|NormalizedGoogleWalletPair $pair): GoogleApiResponse
    {
        $url = self::BASE_URL . self::classSegment($pair->vertical) . '/' . self::idSegment(self::classId($pair));
        $body = $this->classBody($pair);

        return $this->request('PUT', $url, $body);
    }

    /**
     * Partial update: only "id" and the given top-level $fields are sent, so
     * every other field is left untouched by Google.
     *
     * @param list<string> $fields top-level class fields to patch, e.g. ['hexBackgroundColor']
     *
     * @throws \ValueError when $fields is empty or names a field the normalized class does not carry
     */
    public function patchClass(GoogleWalletPair|NormalizedGoogleWalletPair $pair, array $fields): GoogleApiResponse
    {
        $url = self::BASE_URL . self::classSegment($pair->vertical) . '/' . self::idSegment(self::classId($pair));
        $body = self::onlyFields([] === $fields ? [] : $this->classBody($pair), $fields);

        return $this->request('PATCH', $url, $body);
    }

    public function createObject(GoogleWalletPair|NormalizedGoogleWalletPair $pair): GoogleApiResponse
    {
        $url = self::BASE_URL . self::objectSegment($pair->vertical);
        $body = $this->objectBody($pair);

        return $this->request('POST', $url, $body);
    }

    public function getObject(GoogleVerticalEnum $vertical, string $objectId): GoogleApiResponse
    {
        $url = self::BASE_URL . self::objectSegment($vertical) . '/' . self::idSegment($objectId);

        return $this->request('GET', $url);
    }

    public function updateObject(GoogleWalletPair|NormalizedGoogleWalletPair $pair): GoogleApiResponse
    {
        $url = self::BASE_URL . self::objectSegment($pair->vertical) . '/' . self::idSegment(self::objectId($pair));
        $body = $this->objectBody($pair);

        return $this->request('PUT', $url, $body);
    }

    /**
     * Partial update: only "id" and the given top-level $fields are sent, so
     * every other field is left untouched by Google.
     *
     * @param list<string> $fields top-level object fields to patch, e.g. ['state']
     *
     * @throws \ValueError when $fields is empty or names a field the normalized object does not carry
     */
    public function patchObject(GoogleWalletPair|NormalizedGoogleWalletPair $pair, array $fields): GoogleApiResponse
    {
        $url = self::BASE_URL . self::objectSegment($pair->vertical) . '/' . self::idSegment(self::objectId($pair));
        $body = self::onlyFields([] === $fields ? [] : $this->objectBody($pair), $fields);

        return $this->request('PATCH', $url, $body);
    }

    /**
     * Convenience: creates class (ignoring 409 Conflict), then creates or updates object.
     */
    public function createOrUpdatePass(GoogleWalletPair|NormalizedGoogleWalletPair $pair): void
    {
        $classResponse = $this->createClass($pair);
        if (409 === $classResponse->getStatusCode()) {
            $classResponse = $this->updateClass($pair);
        }
        if (!$classResponse->isSuccessful()) {
            throw new ApiResponseException($classResponse->getStatusCode(), $classResponse->getRawBody(), \sprintf('Failed to create or update class for vertical "%s".', $pair->vertical->value));
        }

        $objectResponse = $this->createObject($pair);
        if (409 === $objectResponse->getStatusCode()) {
            $objectResponse = $this->updateObject($pair);
        }
        if (!$objectResponse->isSuccessful()) {
            throw new ApiResponseException($objectResponse->getStatusCode(), $objectResponse->getRawBody(), \sprintf('Failed to create or update object for vertical "%s".', $pair->vertical->value));
        }
    }

    /**
     * Sparse PATCH of a class: only the given (already normalized) fields are sent,
     * so unrelated properties on Google's side stay untouched.
     *
     * @param array<string, mixed> $fields
     */
    public function patchClassFields(GoogleVerticalEnum $vertical, string $classId, array $fields): GoogleApiResponse
    {
        return $this->request('PATCH', $this->resourceUrl(self::classSegment($vertical), $classId), $fields);
    }

    /**
     * Sparse PATCH of an object: only the given (already normalized) fields are sent.
     *
     * @param array<string, mixed> $fields
     */
    public function patchObjectFields(GoogleVerticalEnum $vertical, string $objectId, array $fields): GoogleApiResponse
    {
        return $this->request('PATCH', $this->resourceUrl(self::objectSegment($vertical), $objectId), $fields);
    }

    /**
     * Adds a message to a class; Google notifies every holder of an object of that class.
     *
     * @param Message|array<string, mixed> $message a Message model, or an already normalized message
     */
    public function addClassMessage(GoogleVerticalEnum $vertical, string $classId, Message|array $message): GoogleApiResponse
    {
        $url = $this->resourceUrl(self::classSegment($vertical), $classId, 'addMessage');

        return $this->request('POST', $url, ['message' => \is_array($message) ? $message : $this->normalizeToArray($message)]);
    }

    /**
     * Adds a message to a single object; Google notifies its holder(s).
     *
     * @param Message|array<string, mixed> $message a Message model, or an already normalized message
     */
    public function addObjectMessage(GoogleVerticalEnum $vertical, string $objectId, Message|array $message): GoogleApiResponse
    {
        $url = $this->resourceUrl(self::objectSegment($vertical), $objectId, 'addMessage');

        return $this->request('POST', $url, ['message' => \is_array($message) ? $message : $this->normalizeToArray($message)]);
    }

    /**
     * Lists the classes of an issuer. Response data: {resources: [...], pagination: {nextPageToken, resultsPerPage}}.
     */
    public function listClasses(GoogleVerticalEnum $vertical, string $issuerId, ?string $token = null, ?int $maxResults = null): GoogleApiResponse
    {
        $query = ['issuerId' => $issuerId] + self::paginationQuery($token, $maxResults);

        return $this->request('GET', $this->resourceUrl(self::classSegment($vertical)), null, $query);
    }

    /**
     * Lists the objects of a class. Response data: {resources: [...], pagination: {nextPageToken, resultsPerPage}}.
     */
    public function listObjects(GoogleVerticalEnum $vertical, string $classId, ?string $token = null, ?int $maxResults = null): GoogleApiResponse
    {
        $query = ['classId' => $classId] + self::paginationQuery($token, $maxResults);

        return $this->request('GET', $this->resourceUrl(self::objectSegment($vertical)), null, $query);
    }

    /**
     * Links/unlinks offer objects to a loyalty or event ticket object.
     *
     * @param list<string> $addOfferObjectIds
     * @param list<string> $removeOfferObjectIds
     */
    public function modifyLinkedOfferObjects(GoogleVerticalEnum $vertical, string $objectId, array $addOfferObjectIds = [], array $removeOfferObjectIds = []): GoogleApiResponse
    {
        if (GoogleVerticalEnum::LOYALTY !== $vertical && GoogleVerticalEnum::EVENT_TICKET !== $vertical) {
            throw new \InvalidArgumentException(\sprintf('modifyLinkedOfferObjects is only available for the loyalty and event ticket verticals, "%s" given.', $vertical->value));
        }

        $linked = [];
        if ([] !== $addOfferObjectIds) {
            $linked['addLinkedOfferObjectIds'] = $addOfferObjectIds;
        }
        if ([] !== $removeOfferObjectIds) {
            $linked['removeLinkedOfferObjectIds'] = $removeOfferObjectIds;
        }

        $url = $this->resourceUrl(self::objectSegment($vertical), $objectId, 'modifyLinkedOfferObjects');

        return $this->request('POST', $url, ['linkedOfferObjectIds' => $linked]);
    }

    /**
     * Inserts the classes and objects of a signed "savetowallet" JWT (see GoogleSaveLinkGenerator::generateJwt()).
     * Response data: {resources: {...}, saveUri: "https://pay.google.com/gp/v/save/..."}.
     */
    public function insertJwt(string $signedJwt): GoogleApiResponse
    {
        return $this->request('POST', $this->resourceUrl('jwt'), ['jwt' => $signedJwt]);
    }

    /**
     * Validates a signed JWT without inserting anything.
     */
    public function validateJwt(string $signedJwt): GoogleApiResponse
    {
        return $this->request('POST', $this->resourceUrl('jwt', 'validate'), ['jwtResource' => ['jwt' => $signedJwt]]);
    }

    public function getIssuer(string $issuerId): GoogleApiResponse
    {
        return $this->request('GET', $this->resourceUrl('issuer', $issuerId));
    }

    /**
     * Lists the issuers the service account has access to.
     */
    public function listIssuers(): GoogleApiResponse
    {
        return $this->request('GET', $this->resourceUrl('issuer'));
    }

    /**
     * @param array<string, mixed> $issuer Issuer resource (name, homepageUrl, contactInfo, callbackOptions, smartTapMerchantData…)
     */
    public function insertIssuer(array $issuer): GoogleApiResponse
    {
        return $this->request('POST', $this->resourceUrl('issuer'), $issuer);
    }

    /**
     * @param array<string, mixed> $issuer
     */
    public function updateIssuer(string $issuerId, array $issuer): GoogleApiResponse
    {
        return $this->request('PUT', $this->resourceUrl('issuer', $issuerId), $issuer);
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function patchIssuer(string $issuerId, array $fields): GoogleApiResponse
    {
        return $this->request('PATCH', $this->resourceUrl('issuer', $issuerId), $fields);
    }

    /**
     * @param array<string, mixed> $smartTap SmartTap resource ({id, merchantId, infos})
     */
    public function insertSmartTap(array $smartTap): GoogleApiResponse
    {
        return $this->request('POST', $this->resourceUrl('smartTap'), $smartTap);
    }

    public function getPermissions(string $issuerId): GoogleApiResponse
    {
        return $this->request('GET', $this->resourceUrl('permissions', $issuerId));
    }

    /**
     * Replaces the complete permission list of an issuer.
     *
     * @param list<array{emailAddress: string, role: 'OWNER'|'READER'|'WRITER'}> $permissions
     */
    public function updatePermissions(string $issuerId, array $permissions): GoogleApiResponse
    {
        return $this->request('PUT', $this->resourceUrl('permissions', $issuerId), [
            'issuerId' => $issuerId,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Notifies Google that a private pass has a pending update, so holding devices prompt the user.
     */
    public function setPassUpdateNotice(string $externalPassId, string $updateUri, string $updatedPassJwtSignature): GoogleApiResponse
    {
        return $this->request('POST', $this->resourceUrl('privateContent', 'setPassUpdateNotice'), [
            'externalPassId' => $externalPassId,
            'updateUri' => $updateUri,
            'updatedPassJwtSignature' => $updatedPassJwtSignature,
        ]);
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string>     $query
     */
    private function request(string $method, string $url, ?array $body = null, array $query = []): GoogleApiResponse
    {
        $token = $this->authenticator->getToken();

        $options = [
            'headers' => [
                'Authorization' => 'Bearer ' . $token->getAccessToken(),
                'Content-Type' => 'application/json',
            ],
        ];

        if (null !== $body) {
            $options['json'] = $body;
        }

        if ([] !== $query) {
            $options['query'] = $query;
        }

        try {
            $response = $this->httpClient->request($method, $url, $options);
            $statusCode = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface $e) {
            throw new HttpRequestException(\sprintf('Google Wallet API request failed: %s', $e->getMessage()), $e);
        }

        // Checked before decoding: throttling answers are often HTML / plain text.
        if (429 === $statusCode) {
            $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? null;

            // Retry-After may be an HTTP-date; only numeric seconds keep meaning here.
            throw new RateLimitException($content, ctype_digit((string) $retryAfter) ? (int) $retryAfter : null);
        }

        // Some endpoints answer with an empty body on 2xx — tolerate that, and
        // wrap malformed bodies (HTML proxies…) instead of leaking \JsonException.
        try {
            $decoded = '' !== $content ? json_decode($content, true, 512, \JSON_THROW_ON_ERROR) : [];
        } catch (\JsonException $e) {
            throw new HttpRequestException(\sprintf('Google Wallet API returned non-JSON body (HTTP %d): %s', $statusCode, $e->getMessage()), $e);
        }
        /** @var array<string, mixed> $data */
        $data = \is_array($decoded) ? $decoded : [];

        return new GoogleApiResponse($statusCode, $data, $content);
    }

    /**
     * Validates a class/object ID before it becomes a URL path segment: Google
     * IDs are "{issuerId}.{identifier}" where the identifier only uses
     * alphanumerics, ".", "_" or "-".
     *
     * @throws \InvalidArgumentException
     */
    private static function idSegment(string $id): string
    {
        if (1 !== preg_match('/^[A-Za-z0-9._-]+$/', $id) || '' === trim($id, '.')) {
            throw new \InvalidArgumentException(\sprintf('Invalid Google Wallet ID "%s": only alphanumerics, ".", "_" and "-" are allowed.', $id));
        }

        return rawurlencode($id);
    }

    /**
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    private static function onlyFields(mixed $normalized, array $fields): array
    {
        if ([] === $fields) {
            throw new \ValueError('A patch needs at least one field; use update*() to replace the whole resource.');
        }
        if (!\is_array($normalized)) {
            throw new \LogicException('The normalizer must return an array for Google Wallet resources.');
        }

        $unknown = array_values(array_filter($fields, static fn (string $field): bool => !\array_key_exists($field, $normalized)));

        if ([] !== $unknown) {
            throw new \ValueError(\sprintf('Cannot patch field(s) "%s": not present in the normalized resource.', implode('", "', $unknown)));
        }

        /** @var array<string, mixed> $body */
        $body = array_intersect_key($normalized, array_flip([...$fields, 'id']));

        return $body;
    }

    /**
     * @return array<string, mixed>
     */
    private function classBody(GoogleWalletPair|NormalizedGoogleWalletPair $pair): array
    {
        return $pair instanceof NormalizedGoogleWalletPair ? $pair->issuerClass : $this->normalizeResource($pair->issuerClass);
    }

    /**
     * @return array<string, mixed>
     */
    private function objectBody(GoogleWalletPair|NormalizedGoogleWalletPair $pair): array
    {
        return $pair instanceof NormalizedGoogleWalletPair ? $pair->passObject : $this->normalizeResource($pair->passObject);
    }

    private static function classId(GoogleWalletPair|NormalizedGoogleWalletPair $pair): string
    {
        return $pair instanceof NormalizedGoogleWalletPair ? $pair->getClassId() : $pair->issuerClass->id;
    }

    private static function objectId(GoogleWalletPair|NormalizedGoogleWalletPair $pair): string
    {
        return $pair instanceof NormalizedGoogleWalletPair ? $pair->getObjectId() : $pair->passObject->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeResource(object $model): array
    {
        $data = $this->normalizer->normalize($model);

        if (!\is_array($data)) {
            throw new \LogicException('The normalizer must return an array for Google Wallet resources.');
        }

        return $data;
    }

    private function resourceUrl(string ...$segments): string
    {
        return self::BASE_URL . implode('/', array_map(rawurlencode(...), $segments));
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeToArray(object $model): array
    {
        $data = $this->normalizer->normalize($model);

        return \is_array($data) ? $data : [];
    }

    /**
     * @return array<string, string>
     */
    private static function paginationQuery(?string $token, ?int $maxResults): array
    {
        $query = [];
        if (null !== $token) {
            $query['token'] = $token;
        }
        if (null !== $maxResults) {
            $query['maxResults'] = (string) $maxResults;
        }

        return $query;
    }

    private static function classSegment(GoogleVerticalEnum $vertical): string
    {
        return self::camelCaseVertical($vertical) . 'Class';
    }

    private static function objectSegment(GoogleVerticalEnum $vertical): string
    {
        return self::camelCaseVertical($vertical) . 'Object';
    }

    private static function camelCaseVertical(GoogleVerticalEnum $vertical): string
    {
        return match ($vertical) {
            GoogleVerticalEnum::FLIGHT => 'flight',
            GoogleVerticalEnum::EVENT_TICKET => 'eventTicket',
            GoogleVerticalEnum::GENERIC => 'generic',
            GoogleVerticalEnum::GIFT_CARD => 'giftCard',
            GoogleVerticalEnum::LOYALTY => 'loyalty',
            GoogleVerticalEnum::OFFER => 'offer',
            GoogleVerticalEnum::TRANSIT => 'transit',
        };
    }
}
