<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Exception\Api\HttpRequestException;
use Jolicode\WalletKit\Exception\Api\InvalidSamsungCardStateException;
use Jolicode\WalletKit\Exception\Api\RateLimitException;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\CardNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\CardTemplateNormalizer;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Samsung Wallet Partner API client.
 *
 * Endpoints follow the public docs (developer.samsung.com/wallet). Every call carries:
 * - Authorization: a fresh, per-request JWS (bound to the API method + path);
 * - x-smcs-partner-id: the partner identifier;
 * - x-request-id: a random per-request identifier (<= 32 chars).
 *
 * Partner API calls go to the public service domain; "cdata" / "ctemplate" / "ntemplate"
 * / "ndata" bodies are JWS-wrapped JWE tokens, which requires Samsung's public certificate.
 *
 * Partner-hosted endpoints that Samsung calls (Get Card Data, Send Card State, Request
 * Action) are not part of this client: they must be served by the partner application.
 *
 * @see https://developer.samsung.com/wallet/ReferenceAndSupport/APIIndex.html
 *
 * @phpstan-type UpdateNotificationEntry array{refId: string, state: CardStateEnum|string, atwLink?: string, oldRefId?: string, fields?: string}
 * @phpstan-type CancelNotificationEntry array{state?: CardStateEnum|string, eventId?: string, vehicleNumber?: string, estimatedOrActualStartDate?: int}
 */
final class SamsungWalletClient
{
    /**
     * Host of the "Check Service Availability" API (documented as a fixed URL, no JWT).
     */
    public const SERVICE_AVAILABILITY_URL = 'https://api-us3.mpay.samsung.com/wallet/cmn/v2.0/device/available';

    /**
     * States an Update Notification may carry (data[].state); MIGRATED also needs "atwLink" and "oldRefId".
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/CardLifecycleAPIs.html
     */
    public const UPDATE_NOTIFICATION_STATES = [
        CardStateEnum::ACTIVE,
        CardStateEnum::UPDATED,
        CardStateEnum::EXPIRED,
        CardStateEnum::REDEEMED,
        CardStateEnum::HELD,
        CardStateEnum::DELETED,
        CardStateEnum::SUSPENDED,
        CardStateEnum::MIGRATED,
    ];

    private readonly SamsungCardTokenizer $cardTokenizer;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly NormalizerInterface $normalizer,
        private readonly SamsungRequestAuthenticator $authenticator,
        private readonly SamsungCredentials $credentials,
    ) {
        $this->cardTokenizer = new SamsungCardTokenizer($credentials);
    }

    /**
     * Create a card template: POST /partner/v1/card/template with "ctemplate".
     *
     * The new template "cardId" is returned in the response (SamsungApiResponse::getCardId()).
     *
     * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
     */
    public function createCardTemplate(CardTemplate $template): SamsungApiResponse
    {
        if (null === $template->title || null === $template->countryCode || null === $template->cardType || null === $template->subType) {
            throw new \InvalidArgumentException('Creating a Samsung card template requires "title", "countryCode", "cardType" and "subType".');
        }

        return $this->request('POST', '/partner/v1/card/template', 'CARD', 'ctemplate', $this->normalizeTemplate($template));
    }

    /**
     * Update a card template: POST /partner/v1/card/template/{cardId} with "ctemplate".
     *
     * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
     */
    public function updateCardTemplate(CardTemplate $template, string $cardId): SamsungApiResponse
    {
        return $this->request(
            'POST',
            \sprintf('/partner/v1/card/template/%s', rawurlencode($cardId)),
            'CARD',
            'ctemplate',
            $this->normalizeTemplate($template),
        );
    }

    /**
     * Server-initiated "Add to Samsung Wallet": POST [/KR]/atw/v1/cards/{cardId} with "cdata".
     *
     * @param Card|array<string, mixed>                $card    a Card, its normalized {"card": …} envelope, or the bare "card" object
     * @param SamsungAccount|array<string, mixed>|null $account target account; an array is {type, value}, an unknown type throws \ValueError
     *
     * @see https://developer.samsung.com/wallet/AdvancedIntegrations/ServerInitiatedCardProvisioning.html
     */
    public function addCardForUser(string $cardId, Card|array $card, SamsungAccount|array|null $account = null): SamsungApiResponse
    {
        $cdata = $this->cardEnvelope($card);

        if (null !== $account) {
            $cdata['account'] = ($account instanceof SamsungAccount ? $account : SamsungAccount::fromArray($account))->toArray();
        }

        return $this->request('POST', $this->atwPath(\sprintf('/atw/v1/cards/%s', rawurlencode($cardId))), 'CARD', 'cdata', $cdata);
    }

    /**
     * Get Wallet Card Template: GET /partner/v1/card/template/{cardId}.
     *
     * The response data carries the "template" object.
     *
     * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
     */
    public function getCardTemplate(string $cardId): SamsungApiResponse
    {
        return $this->send('GET', \sprintf('/partner/v1/card/template/%s', rawurlencode($cardId)));
    }

    /**
     * Get Wallet Card Templates: GET /partner/v1/card/templates[?offset=…&limit=…].
     *
     * Without offset/limit the full list is returned (no paging metadata); limit must be within 1–100.
     *
     * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
     */
    public function listCardTemplates(?int $offset = null, ?int $limit = null): SamsungApiResponse
    {
        if (null !== $offset && $offset < 0) {
            throw new \InvalidArgumentException('The Samsung template list offset must not be negative.');
        }

        if (null !== $limit && ($limit < 1 || $limit > 100)) {
            throw new \InvalidArgumentException('The Samsung template list limit must be between 1 and 100.');
        }

        $query = array_filter(['offset' => $offset, 'limit' => $limit], static fn (?int $value): bool => null !== $value);

        return $this->send('GET', '/partner/v1/card/templates', query: $query);
    }

    /**
     * Pushed Updating Wallet Card: POST [/KR]/atw/v1/cards/{cardId}/updates with "cdata".
     *
     * Pushes new card data to wallet cards already added (matched by data[].refId).
     * Requires administrator permission on the partner account.
     *
     * @param Card|array<string, mixed> $card a Card, its normalized {"card": …} envelope, or the bare "card" object (type, subType, data[])
     *
     * @see https://developer.samsung.com/wallet/AdvancedIntegrations/ServerInitiatedCardProvisioning.html
     */
    public function updateCardForUser(string $cardId, Card|array $card): SamsungApiResponse
    {
        return $this->request('POST', $this->atwPath(\sprintf('/atw/v1/cards/%s/updates', rawurlencode($cardId))), 'CARD', 'cdata', $this->cardEnvelope($card));
    }

    /**
     * Update Notification: POST {cc2}/wltex/cards/{cardId}/updates.
     *
     * Tells Samsung Wallet that card instances changed; Samsung then calls the partner
     * Get Card Data endpoint. Rate limited (HTTP 429 + Retry-After, surfaced as RateLimitException).
     *
     * Each state must be one of UPDATE_NOTIFICATION_STATES (expire with cancelNotification() for
     * CANCELED); a MIGRATED entry must carry "atwLink" and "oldRefId".
     *
     * @param list<UpdateNotificationEntry> $data
     *
     * @throws InvalidSamsungCardStateException when an entry has a state Update Notification does not accept (nothing is sent)
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/CardLifecycleAPIs.html
     */
    public function updateNotification(SamsungServerEndpoint $endpoint, string $cardId, CardTypeEnum $type, array $data): SamsungApiResponse
    {
        /** @var array<string, mixed> $entry checked at runtime: the phpdoc shape is not enforced */
        foreach ($data as $index => $entry) {
            $rawState = \array_key_exists('state', $entry) ? $entry['state'] : null;
            $rawState = $rawState instanceof CardStateEnum ? $rawState->value : (\is_string($rawState) ? $rawState : '');
            $state = CardStateEnum::tryFrom($rawState);

            if (null === $state || !\in_array($state, self::UPDATE_NOTIFICATION_STATES, true)) {
                throw new InvalidSamsungCardStateException(\sprintf('Samsung Update Notification entry #%d: state "%s" is not accepted (expected one of %s).', $index, $rawState, implode(', ', array_map(static fn (CardStateEnum $s): string => $s->value, self::UPDATE_NOTIFICATION_STATES))));
            }

            if (CardStateEnum::MIGRATED === $state
                && (!\array_key_exists('atwLink', $entry) || '' === $entry['atwLink'] || !\array_key_exists('oldRefId', $entry) || '' === $entry['oldRefId'])
            ) {
                throw new InvalidSamsungCardStateException(\sprintf('Samsung Update Notification entry #%d: a MIGRATED entry requires "atwLink" and "oldRefId".', $index));
            }
        }

        return $this->sendCardNotification($endpoint, \sprintf('/wltex/cards/%s/updates', rawurlencode($cardId)), $type, $data);
    }

    /**
     * Cancel Notification: POST {cc2}/wltex/cards/{cardId}/cancels.
     *
     * Expires the card instances matching each entry (eventId for "ticket", vehicleNumber for
     * "boardingpass"); state defaults to CANCELED.
     *
     * @param list<CancelNotificationEntry> $data
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/CardLifecycleAPIs.html
     */
    public function cancelNotification(SamsungServerEndpoint $endpoint, string $cardId, CardTypeEnum $type, array $data): SamsungApiResponse
    {
        $data = array_map(static fn (array $entry): array => $entry + ['state' => CardStateEnum::CANCELED], $data);

        return $this->sendCardNotification($endpoint, \sprintf('/wltex/cards/%s/cancels', rawurlencode($cardId)), $type, $data);
    }

    /**
     * Send Notification: POST /{cc2}/wltex/cards/{cardId}/notifications/{templateId}/send with "ndata".
     *
     * @param list<string>         $refIds    card instances to notify
     * @param array<string, mixed> $variables name-value pairs for the {{ }} template variables
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/Notifications.html
     */
    public function sendNotification(SamsungServerEndpoint $endpoint, string $cardId, string $templateId, array $refIds, array $variables = []): SamsungApiResponse
    {
        return $this->sendToServer(
            $endpoint,
            'POST',
            \sprintf('/wltex/cards/%s/notifications/%s/send', rawurlencode($cardId), rawurlencode($templateId)),
            ['ndata' => $this->cardTokenizer->tokenize('NOTIFICATION', [
                'refIds' => $refIds,
                'data' => (object) $variables,
            ])],
        );
    }

    /**
     * Create Targeted Notification Job: POST /wltex/cards/{cardId}/notifications/{templateId}/jobs.
     *
     * The documented path has no cc2 prefix: use SamsungServerEndpoint::publicDomain(null) unless
     * Samsung instructs otherwise.
     *
     * @param array<string, mixed>      $filter    targeting conditions (documented key: eventId)
     * @param array<string, mixed>|null $variables name-value pairs for the template variables
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/Notifications.html
     */
    public function createTargetedNotificationJob(SamsungServerEndpoint $endpoint, string $cardId, string $templateId, array $filter, ?array $variables = null): SamsungApiResponse
    {
        $body = ['filter' => (object) $filter];

        if (null !== $variables) {
            $body['data'] = (object) $variables;
        }

        return $this->sendToServer(
            $endpoint,
            'POST',
            \sprintf('/wltex/cards/%s/notifications/%s/jobs', rawurlencode($cardId), rawurlencode($templateId)),
            $body,
        );
    }

    /**
     * Get Targeted Notification Job: GET /wltex/cards/{cardId}/notifications/{templateId}/jobs/{jobId}.
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/Notifications.html
     */
    public function getTargetedNotificationJob(SamsungServerEndpoint $endpoint, string $cardId, string $templateId, string $jobId): SamsungApiResponse
    {
        return $this->sendToServer(
            $endpoint,
            'GET',
            \sprintf('/wltex/cards/%s/notifications/%s/jobs/%s', rawurlencode($cardId), rawurlencode($templateId), rawurlencode($jobId)),
        );
    }

    /**
     * Adding Notification Templates: POST /partner/v1/card/template/{cardId}/notification with "ntemplate".
     *
     * @param array<string, mixed> $template notification template object (type, messageType, messageDetails[], forceSaveYn)
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/Notifications.html
     */
    public function createNotificationTemplate(string $cardId, array $template): SamsungApiResponse
    {
        return $this->request('POST', \sprintf('/partner/v1/card/template/%s/notification', rawurlencode($cardId)), 'CARD', 'ntemplate', $template);
    }

    /**
     * Get Notification Templates: GET /partner/v1/card/template/{cardId}/notification.
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/Notifications.html
     */
    public function getNotificationTemplates(string $cardId): SamsungApiResponse
    {
        return $this->send('GET', \sprintf('/partner/v1/card/template/%s/notification', rawurlencode($cardId)));
    }

    /**
     * Get Notification Statistics: GET /partner/v1/card/template/{cardId}/stats/notifications.
     *
     * @param int    $start  start date, epoch milliseconds
     * @param int    $end    end date, epoch milliseconds
     * @param string $metric "impression" or "click"
     *
     * @see https://developer.samsung.com/wallet/ManageCardLifecycle/Notifications.html
     */
    public function getNotificationStatistics(string $cardId, int $start, int $end, string $metric, ?string $notificationId = null): SamsungApiResponse
    {
        $query = [];

        if (null !== $notificationId) {
            $query['notificationId'] = $notificationId;
        }

        $query += ['start' => $start, 'end' => $end, 'metric' => $metric];

        return $this->send('GET', \sprintf('/partner/v1/card/template/%s/stats/notifications', rawurlencode($cardId)), query: $query);
    }

    /**
     * Check Service Availability: GET https://api-us3.mpay.samsung.com/wallet/cmn/v2.0/device/available.
     *
     * Unauthenticated (only the "partnerCode" header). Response: resultCode, resultMessage, available, supportKR.
     *
     * @see https://developer.samsung.com/wallet/TestAndGoLive/CheckServiceAvailability.html
     */
    public function checkServiceAvailability(string $modelName, string $serviceType = 'WALLET'): SamsungApiResponse
    {
        return $this->execute('GET', self::SERVICE_AVAILABILITY_URL . '?' . http_build_query(['modelName' => $modelName, 'serviceType' => $serviceType]), [
            'headers' => ['partnerCode' => $this->credentials->partnerId],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeTemplate(CardTemplate $template): array
    {
        $normalized = $this->normalizer->normalize($template);

        if (!\is_array($normalized) || !\array_key_exists('cardTemplate', $normalized)) {
            throw new \LogicException(\sprintf('The normalizer must turn %s into a {"cardTemplate": …} payload; register %s.', CardTemplate::class, CardTemplateNormalizer::class));
        }

        /** @var array<string, mixed> $payload */
        $payload = $normalized;

        return $payload;
    }

    /**
     * {"card": …} body of the add / update card calls, wrapped exactly once.
     *
     * @param Card|array<string, mixed> $card
     *
     * @return array{card: mixed}
     */
    private function cardEnvelope(Card|array $card): array
    {
        if ($card instanceof Card) {
            $card = $this->normalizer->normalize($card);

            if (!\is_array($card) || !\array_key_exists('card', $card)) {
                throw new \LogicException(\sprintf('The normalizer must turn %s into a {"card": …} payload; register %s.', Card::class, CardNormalizer::class));
            }
        }

        return ['card' => ['card'] === array_keys($card) ? $card['card'] : $card];
    }

    /**
     * Prefixes a server-initiated provisioning path with the region prefix ("/KR" for Korea).
     */
    private function atwPath(string $path): string
    {
        return $this->credentials->region->getAtwPathPrefix() . $path;
    }

    /**
     * Builds a security token around $payload and sends the request.
     *
     * @param array<string, mixed> $payload
     */
    private function request(
        string $method,
        string $path,
        string $contentType,
        string $bodyKey,
        array $payload,
    ): SamsungApiResponse {
        $token = $this->authenticator->createAuthorizationToken($method, $path);
        $body = [
            $bodyKey => $this->cardTokenizer->tokenize($contentType, $payload),
        ];

        return $this->doRequest(
            $method,
            $this->credentials->region->getBaseUrl() . $path,
            $token,
            bodyKeys: $body,
        );
    }

    /**
     * Samsung Server API (/wltex) call routed through the public or private domain.
     *
     * @param array<string, mixed>|null $body
     */
    private function sendToServer(SamsungServerEndpoint $endpoint, string $method, string $apiPath, ?array $body = null): SamsungApiResponse
    {
        $path = $endpoint->path($apiPath);

        return $this->doRequest(
            $method,
            $endpoint->baseUrl . $path,
            $this->authenticator->createAuthorizationToken($method, $path),
            bodyKeys: $body,
        );
    }

    /**
     * Update/Cancel Notification body: {card: {type, data[]}} with CardStateEnum states serialized.
     *
     * @param list<array<string, mixed>> $entries
     */
    private function sendCardNotification(SamsungServerEndpoint $endpoint, string $apiPath, CardTypeEnum $type, array $entries): SamsungApiResponse
    {
        $data = [];
        foreach ($entries as $entry) {
            if (\array_key_exists('state', $entry) && $entry['state'] instanceof CardStateEnum) {
                $entry['state'] = $entry['state']->value;
            }
            $data[] = $entry;
        }

        return $this->sendToServer($endpoint, 'POST', $apiPath, ['card' => ['type' => $type->value, 'data' => $data]]);
    }

    /**
     * Authenticated Partner API request without tokenized body. The Authorization token binds the path only.
     *
     * @param array<string, scalar> $query
     */
    private function send(string $method, string $path, array $query = []): SamsungApiResponse
    {
        return $this->doRequest(
            $method,
            $this->credentials->region->getBaseUrl() . $path . ([] !== $query ? '?' . http_build_query($query) : ''),
            $this->authenticator->createAuthorizationToken($method, $path),
        );
    }

    /**
     * @param array<string, mixed>|null $bodyKeys
     * @param array<string, string>     $extraHeaders
     */
    private function doRequest(string $method, string $url, string $authorizationToken, ?array $bodyKeys = null, array $extraHeaders = []): SamsungApiResponse
    {
        $options = [
            'headers' => $extraHeaders + [
                'Authorization' => 'Bearer ' . $authorizationToken,
                'Content-Type' => 'application/json',
                'x-smcs-partner-id' => $this->credentials->partnerId,
                'x-request-id' => bin2hex(random_bytes(12)), // identifier per API docs, <= 32 chars
            ],
        ];

        if (null !== $bodyKeys) {
            $options['json'] = $bodyKeys;
        }

        return $this->execute($method, $url, $options);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function execute(string $method, string $url, array $options): SamsungApiResponse
    {
        try {
            $response = $this->httpClient->request($method, $url, $options);
            $statusCode = $response->getStatusCode();
            $content = $response->getContent(false);
        } catch (TransportExceptionInterface $e) {
            throw new HttpRequestException(\sprintf('Samsung Wallet API request failed: %s', $e->getMessage()), $e);
        }

        if (429 === $statusCode) {
            $retryAfter = $response->getHeaders(false)['retry-after'][0] ?? null;

            throw new RateLimitException($content, ctype_digit((string) $retryAfter) ? (int) $retryAfter : null);
        }

        // Some endpoints answer with an empty body on 2xx — tolerate that, and wrap
        // malformed bodies (HTML proxies…) instead of leaking a raw \JsonException.
        try {
            $decoded = '' !== $content ? json_decode($content, true, 512, \JSON_THROW_ON_ERROR) : [];
        } catch (\JsonException $e) {
            throw new HttpRequestException(\sprintf('Samsung Wallet API returned non-JSON body (HTTP %d): %s', $statusCode, $e->getMessage()), $e);
        }
        /** @var array<string, mixed> $data */
        $data = \is_array($decoded) ? $decoded : [];

        return new SamsungApiResponse($statusCode, $data, $content);
    }
}
