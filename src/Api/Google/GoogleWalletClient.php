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
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketClass;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketObject;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightObject;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardClass;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardObject;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Issuer;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permission;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permissions;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SmartTap;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyObject;
use Jolicode\WalletKit\Pass\Android\Model\Offer\OfferClass;
use Jolicode\WalletKit\Pass\Android\Model\Offer\OfferObject;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\RotatingBarcodeValues;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class GoogleWalletClient
{
    private const BASE_URL = 'https://walletobjects.googleapis.com/walletobjects/v1/';
    private const UPLOAD_BASE_URL = 'https://walletobjects.googleapis.com/upload/walletobjects/v1/';

    private readonly ?DenormalizerInterface $denormalizer;

    /**
     * @param DenormalizerInterface|null $denormalizer used by the *Model() methods; defaults to $normalizer
     *                                                 when it also denormalizes (as Symfony's Serializer does)
     */
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly NormalizerInterface $normalizer,
        private readonly GoogleOAuth2Authenticator $authenticator,
        ?DenormalizerInterface $denormalizer = null,
    ) {
        $this->denormalizer = $denormalizer ?? ($normalizer instanceof DenormalizerInterface ? $normalizer : null);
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

    /**
     * Reads a class into its vertical's model (GenericClass, OfferClass…). Keys this
     * version does not model are dropped; enum values it does not know are kept as strings.
     *
     * @return GenericClass|OfferClass|LoyaltyClass|EventTicketClass|FlightClass|TransitClass|GiftCardClass
     *
     * @throws ApiResponseException when Google does not answer with a 2xx
     */
    public function getClassModel(GoogleVerticalEnum $vertical, string $classId): object
    {
        return $this->getClass($vertical, $classId)->toModel($this->requireDenormalizer(), match ($vertical) {
            GoogleVerticalEnum::GENERIC => GenericClass::class,
            GoogleVerticalEnum::OFFER => OfferClass::class,
            GoogleVerticalEnum::LOYALTY => LoyaltyClass::class,
            GoogleVerticalEnum::EVENT_TICKET => EventTicketClass::class,
            GoogleVerticalEnum::FLIGHT => FlightClass::class,
            GoogleVerticalEnum::TRANSIT => TransitClass::class,
            GoogleVerticalEnum::GIFT_CARD => GiftCardClass::class,
        });
    }

    /**
     * Reads an object into its vertical's model (GenericObject, OfferObject…). Keys this
     * version does not model are dropped; enum values it does not know are kept as strings.
     *
     * @return GenericObject|OfferObject|LoyaltyObject|EventTicketObject|FlightObject|TransitObject|GiftCardObject
     *
     * @throws ApiResponseException when Google does not answer with a 2xx
     */
    public function getObjectModel(GoogleVerticalEnum $vertical, string $objectId): object
    {
        return $this->getObject($vertical, $objectId)->toModel($this->requireDenormalizer(), match ($vertical) {
            GoogleVerticalEnum::GENERIC => GenericObject::class,
            GoogleVerticalEnum::OFFER => OfferObject::class,
            GoogleVerticalEnum::LOYALTY => LoyaltyObject::class,
            GoogleVerticalEnum::EVENT_TICKET => EventTicketObject::class,
            GoogleVerticalEnum::FLIGHT => FlightObject::class,
            GoogleVerticalEnum::TRANSIT => TransitObject::class,
            GoogleVerticalEnum::GIFT_CARD => GiftCardObject::class,
        });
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
     * Convenience: creates or updates the class (createOrUpdateClass()), then the
     * object (createOrUpdateObject()). To save several passes of one class, call
     * createOrUpdateClass() once and createOrUpdateObject() per pass.
     *
     * @throws ApiResponseException when Google refuses the class or the object
     */
    public function createOrUpdatePass(GoogleWalletPair|NormalizedGoogleWalletPair $pair): void
    {
        $this->createOrUpdateClass($pair);
        $this->createOrUpdateObject($pair);
    }

    /**
     * Creates the class of the pair, or updates it (PUT) when it already exists (409).
     *
     * @throws ApiResponseException when Google refuses the class
     */
    public function createOrUpdateClass(GoogleWalletPair|NormalizedGoogleWalletPair $pair): void
    {
        $response = $this->createClass($pair);
        if (409 === $response->getStatusCode()) {
            $response = $this->updateClass($pair);
        }
        if (!$response->isSuccessful()) {
            throw new ApiResponseException($response->getStatusCode(), $response->getRawBody(), \sprintf('Failed to create or update class for vertical "%s".', $pair->vertical->value));
        }
    }

    /**
     * Creates the object of the pair, or updates it (PUT) when it already exists (409).
     * Its class must exist.
     *
     * @throws ApiResponseException when Google refuses the object
     */
    public function createOrUpdateObject(GoogleWalletPair|NormalizedGoogleWalletPair $pair): void
    {
        $response = $this->createObject($pair);
        if (409 === $response->getStatusCode()) {
            $response = $this->updateObject($pair);
        }
        if (!$response->isSuccessful()) {
            throw new ApiResponseException($response->getStatusCode(), $response->getRawBody(), \sprintf('Failed to create or update object for vertical "%s".', $pair->vertical->value));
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
        return $this->request('PATCH', self::BASE_URL . self::classSegment($vertical) . '/' . self::idSegment($classId), $fields);
    }

    /**
     * Sparse PATCH of an object: only the given (already normalized) fields are sent.
     *
     * @param array<string, mixed> $fields
     */
    public function patchObjectFields(GoogleVerticalEnum $vertical, string $objectId, array $fields): GoogleApiResponse
    {
        return $this->request('PATCH', self::BASE_URL . self::objectSegment($vertical) . '/' . self::idSegment($objectId), $fields);
    }

    /**
     * Adds a message to a class; Google notifies every holder of an object of that class.
     *
     * @param Message|array<string, mixed> $message a Message model, or an already normalized message
     */
    public function addClassMessage(GoogleVerticalEnum $vertical, string $classId, Message|array $message): GoogleApiResponse
    {
        $url = self::BASE_URL . self::classSegment($vertical) . '/' . self::idSegment($classId) . '/addMessage';

        return $this->request('POST', $url, ['message' => \is_array($message) ? $message : $this->normalizeToArray($message)]);
    }

    /**
     * Adds a message to a single object; Google notifies its holder(s).
     *
     * @param Message|array<string, mixed> $message a Message model, or an already normalized message
     */
    public function addObjectMessage(GoogleVerticalEnum $vertical, string $objectId, Message|array $message): GoogleApiResponse
    {
        $url = self::BASE_URL . self::objectSegment($vertical) . '/' . self::idSegment($objectId) . '/addMessage';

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
            throw new InvalidPayloadException(\sprintf('modifyLinkedOfferObjects is only available for the loyalty and event ticket verticals, "%s" given.', $vertical->value));
        }

        $url = self::BASE_URL . self::objectSegment($vertical) . '/' . self::idSegment($objectId) . '/modifyLinkedOfferObjects';
        foreach ([...$addOfferObjectIds, ...$removeOfferObjectIds] as $offerObjectId) {
            self::idSegment($offerObjectId);
        }

        $linked = [];
        if ([] !== $addOfferObjectIds) {
            $linked['addLinkedOfferObjectIds'] = $addOfferObjectIds;
        }
        if ([] !== $removeOfferObjectIds) {
            $linked['removeLinkedOfferObjectIds'] = $removeOfferObjectIds;
        }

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

    /**
     * Validates an unsigned pass (the JSON claims of a "savetowallet" JWT) without inserting anything.
     *
     * @param array<string, mixed>|string $pass the claims as an array, or as an already encoded JSON string
     */
    public function validateJsonPass(array|string $pass): GoogleApiResponse
    {
        $json = \is_string($pass) ? $pass : json_encode($pass, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);

        return $this->request('POST', $this->resourceUrl('jwt', 'validate'), ['jsonResource' => ['json' => $json]]);
    }

    /**
     * Uploads the rotating barcode values of a transit object (multipart media upload).
     *
     * @param RotatingBarcodeValues|array<string, mixed>|string $values a model, an already normalized
     *                                                                  array, or an encoded JSON string
     *
     * @throws \InvalidArgumentException when $objectId is not a valid Google Wallet ID
     */
    public function uploadTransitRotatingBarcodeValues(string $objectId, RotatingBarcodeValues|array|string $values): GoogleApiResponse
    {
        $url = self::UPLOAD_BASE_URL . 'transitObject/' . self::idSegment($objectId) . '/uploadRotatingBarcodeValues';

        if ($values instanceof RotatingBarcodeValues) {
            $values = $this->normalizeToArray($values);
        }
        $media = \is_string($values) ? $values : json_encode($values, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);

        $boundary = 'wallet_kit_' . bin2hex(random_bytes(16));
        $body = "--{$boundary}\r\n"
            . "Content-Type: application/json; charset=UTF-8\r\n\r\n"
            . "{}\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: application/json\r\n\r\n"
            . $media . "\r\n"
            . "--{$boundary}--\r\n";

        [$statusCode, $content] = $this->send('POST', $url, [
            'headers' => ['Content-Type' => 'multipart/related; boundary=' . $boundary],
            'query' => ['uploadType' => 'multipart'],
            'body' => $body,
        ]);

        return new GoogleApiResponse($statusCode, self::decodeJson($statusCode, $content), $content);
    }

    /**
     * Downloads the rotating barcode values of a transit object. The raw media is kept in
     * getRawBody(); getData() holds it decoded only when it is JSON.
     *
     * @throws \InvalidArgumentException when $objectId is not a valid Google Wallet ID
     */
    public function downloadTransitRotatingBarcodeValues(string $objectId): GoogleApiResponse
    {
        $url = self::BASE_URL . 'transitObject/' . self::idSegment($objectId) . '/downloadRotatingBarcodeValues';

        [$statusCode, $content] = $this->send('GET', $url, ['query' => ['alt' => 'media']]);

        try {
            $decoded = '' !== $content ? json_decode($content, true, 512, \JSON_THROW_ON_ERROR) : [];
        } catch (\JsonException) {
            $decoded = [];
        }
        /** @var array<string, mixed> $data */
        $data = \is_array($decoded) ? $decoded : [];

        return new GoogleApiResponse($statusCode, $data, $content);
    }

    public function getIssuer(string $issuerId): GoogleApiResponse
    {
        return $this->request('GET', $this->resourceUrl('issuer', $issuerId));
    }

    /**
     * @throws ApiResponseException when Google does not answer with a 2xx
     */
    public function getIssuerModel(string $issuerId): Issuer
    {
        return $this->getIssuer($issuerId)->toModel($this->requireDenormalizer(), Issuer::class);
    }

    /**
     * Lists the issuers the service account has access to.
     */
    public function listIssuers(): GoogleApiResponse
    {
        return $this->request('GET', $this->resourceUrl('issuer'));
    }

    /**
     * @return list<Issuer>
     *
     * @throws ApiResponseException when Google does not answer with a 2xx
     */
    public function listIssuerModels(): array
    {
        return $this->listIssuers()->toModels($this->requireDenormalizer(), Issuer::class);
    }

    /**
     * @param Issuer|array<string, mixed> $issuer Issuer model, or an Issuer resource array (name, homepageUrl, contactInfo, callbackOptions, smartTapMerchantData…)
     */
    public function insertIssuer(Issuer|array $issuer): GoogleApiResponse
    {
        return $this->request('POST', $this->resourceUrl('issuer'), \is_array($issuer) ? $issuer : $this->normalizeToArray($issuer));
    }

    /**
     * @param Issuer|array<string, mixed> $issuer
     */
    public function updateIssuer(string $issuerId, Issuer|array $issuer): GoogleApiResponse
    {
        return $this->request('PUT', $this->resourceUrl('issuer', $issuerId), \is_array($issuer) ? $issuer : $this->normalizeToArray($issuer));
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function patchIssuer(string $issuerId, array $fields): GoogleApiResponse
    {
        return $this->request('PATCH', $this->resourceUrl('issuer', $issuerId), $fields);
    }

    /**
     * @param SmartTap|array<string, mixed> $smartTap SmartTap model, or a SmartTap resource array ({id, merchantId, infos})
     */
    public function insertSmartTap(SmartTap|array $smartTap): GoogleApiResponse
    {
        return $this->request('POST', $this->resourceUrl('smartTap'), \is_array($smartTap) ? $smartTap : $this->normalizeToArray($smartTap));
    }

    public function getPermissions(string $issuerId): GoogleApiResponse
    {
        return $this->request('GET', $this->resourceUrl('permissions', $issuerId));
    }

    /**
     * @throws ApiResponseException when Google does not answer with a 2xx
     */
    public function getPermissionsModel(string $issuerId): Permissions
    {
        return $this->getPermissions($issuerId)->toModel($this->requireDenormalizer(), Permissions::class);
    }

    /**
     * Replaces the complete permission list of an issuer. The issuerId of a
     * Permissions model is always overwritten with $issuerId.
     *
     * @param Permissions|list<Permission|array{emailAddress: string, role: 'OWNER'|'READER'|'WRITER'}> $permissions
     */
    public function updatePermissions(string $issuerId, Permissions|array $permissions): GoogleApiResponse
    {
        $list = $permissions instanceof Permissions ? ($permissions->permissions ?? []) : $permissions;

        return $this->request('PUT', $this->resourceUrl('permissions', $issuerId), [
            'issuerId' => $issuerId,
            'permissions' => array_map(fn (Permission|array $permission): array => \is_array($permission) ? $permission : $this->normalizeToArray($permission), $list),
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
        $options = ['headers' => ['Content-Type' => 'application/json']];

        if (null !== $body) {
            $options['json'] = $body;
        }

        if ([] !== $query) {
            $options['query'] = $query;
        }

        [$statusCode, $content] = $this->send($method, $url, $options);

        return new GoogleApiResponse($statusCode, self::decodeJson($statusCode, $content), $content);
    }

    /**
     * Sends an authenticated request and returns its status code and raw body.
     *
     * @param array<string, mixed> $options HttpClient options; the bearer token is added to its headers
     *
     * @return array{int, string}
     *
     * @throws RateLimitException   on HTTP 429
     * @throws HttpRequestException on transport failures
     */
    private function send(string $method, string $url, array $options): array
    {
        $token = $this->authenticator->getToken();

        /** @var array<string, string> $headers */
        $headers = $options['headers'] ?? [];
        $options['headers'] = ['Authorization' => 'Bearer ' . $token->getAccessToken()] + $headers;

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

        return [$statusCode, $content];
    }

    /**
     * Some endpoints answer with an empty body on 2xx — tolerate that, and
     * wrap malformed bodies (HTML proxies…) instead of leaking \JsonException.
     *
     * @return array<string, mixed>
     */
    private static function decodeJson(int $statusCode, string $content): array
    {
        try {
            $decoded = '' !== $content ? json_decode($content, true, 512, \JSON_THROW_ON_ERROR) : [];
        } catch (\JsonException $e) {
            throw new HttpRequestException(\sprintf('Google Wallet API returned non-JSON body (HTTP %d): %s', $statusCode, $e->getMessage()), $e);
        }
        /** @var array<string, mixed> $data */
        $data = \is_array($decoded) ? $decoded : [];

        return $data;
    }

    private function requireDenormalizer(): DenormalizerInterface
    {
        if (null === $this->denormalizer) {
            throw new \LogicException(\sprintf('Converting Google Wallet responses to models needs a %s: pass one to the %s constructor.', DenormalizerInterface::class, self::class));
        }

        return $this->denormalizer;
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
        if (1 !== preg_match('/\A[A-Za-z0-9._-]+\z/', $id) || '' === trim($id, '.')) {
            throw new InvalidPayloadException(\sprintf('Invalid Google Wallet ID "%s": only alphanumerics, ".", "_" and "-" are allowed.', $id));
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
