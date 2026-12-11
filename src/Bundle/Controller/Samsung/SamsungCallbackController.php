<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Controller\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionRequest;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionResult;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCallbackHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCardDataProviderInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungNotificationVerifier;
use Jolicode\WalletKit\Bundle\Samsung\SamsungRequestIdStore;
use Jolicode\WalletKit\Exception\Api\AuthenticationException;
use Jolicode\WalletKit\Exception\Api\MissingServiceException;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Partner server endpoints called by Samsung Wallet. Configure
 * "https://<host>{route_prefix}/samsung" as the Partner server URL.
 *
 *  - Send Card State: POST /cards/{cardId}/{refId}?cc2=XX&event=ADDED|UPDATED|DELETED|PROVISIONED
 *  - Get Card Data:   GET  /cards/{cardId}/{refId}?fields=…
 *  - Request Action:  POST /cards/{cardId}/{refId}/requestAction, or
 *                     POST /cards/{cardId}/requestAction (refId is "conditional": it is
 *                     then read from "actionPayload.refId" when present, else null)
 *
 * Every request must be verified (SamsungNotificationVerifier: rejected with 401
 * while no Samsung public key is configured, unless unverified requests are
 * explicitly allowed for development).
 *
 * Verified requests carrying an "x-request-id" already handled within the replay
 * window are not processed again: Send Card State acknowledges them (200, no
 * dispatch, as for a retried delivery), Get Card Data and Request Action reject
 * them (401); see oncePerRequestId() for how failures are retried.
 * Samsung sends a fresh random "x-request-id" on each call, so a retried action
 * reaches the handler again: handlers stay idempotent on
 * (refId, actionType, actionInstanceId).
 *
 * Request Action answers 400 on a body without a valid "actionType" (1–32
 * characters) or "actionPayload" object, 204 when no action handler is
 * configured, and otherwise the handler's SamsungActionResult.
 *
 * Get Card Data answers {"cdata": "<token>"} (Payload Option1) or the plain
 * {"card": {…}} object (Option2), per $cardDataFormat: "cdata", "card", or
 * "auto" (cdata when the tokenizer can encrypt, card otherwise). Every card data
 * entry without a state is answered as ACTIVE.
 */
final class SamsungCallbackController
{
    private readonly LoggerInterface $logger;

    /**
     * @param 'auto'|'cdata'|'card' $cardDataFormat
     */
    public function __construct(
        private readonly SamsungNotificationVerifier $verifier,
        private readonly ?SamsungCallbackHandlerInterface $handler = null,
        private readonly ?SamsungCardDataProviderInterface $cardDataProvider = null,
        private readonly ?SamsungCardTokenizer $cardTokenizer = null,
        private readonly ?NormalizerInterface $normalizer = null,
        private readonly ?SamsungRequestIdStore $requestIdStore = null,
        private readonly string $cardDataFormat = 'auto',
        private readonly int $replayWindowSeconds = 60,
        ?LoggerInterface $logger = null,
        private readonly ?SamsungActionHandlerInterface $actionHandler = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function handleCardState(Request $request, string $cardId, string $refId): Response
    {
        $countryCode = $request->query->get('cc2');
        $event = $request->query->get('event');

        if (!\is_string($countryCode) || '' === $countryCode || !\is_string($event) || '' === $event) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        if (!$this->verifier->verify($request, 'POST', self::relativePath($cardId, $refId), $refId)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        // A replay (already processed) is acknowledged without dispatching again.
        return $this->oncePerRequestId($request, new Response('', Response::HTTP_OK), function () use ($request, $cardId, $refId, $countryCode, $event): Response {
            $callbackUrl = null;
            $content = $request->getContent();

            if ('' !== trim($content)) {
                try {
                    $body = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    return new Response('', Response::HTTP_BAD_REQUEST);
                }

                if (!\is_array($body)) {
                    return new Response('', Response::HTTP_BAD_REQUEST);
                }

                if (\array_key_exists('callback', $body) && \is_string($body['callback']) && '' !== $body['callback']) {
                    $callbackUrl = $body['callback'];
                }
            }

            $this->handler?->onCardStateChanged($cardId, $refId, $event, $countryCode, $callbackUrl);

            return new Response('', Response::HTTP_OK);
        });
    }

    public function getCardData(Request $request, string $cardId, string $refId): Response
    {
        if (!$this->verifier->verify($request, 'GET', self::relativePath($cardId, $refId), $refId)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        return $this->oncePerRequestId($request, new Response('', Response::HTTP_UNAUTHORIZED), fn (): Response => $this->answerCardData($request, $cardId, $refId));
    }

    private function answerCardData(Request $request, string $cardId, string $refId): Response
    {
        if (null === $this->cardDataProvider) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $fields = [];
        $rawFields = $request->query->get('fields');

        if (\is_string($rawFields) && '' !== $rawFields) {
            $fields = array_values(array_filter(array_map('trim', explode(',', $rawFields)), static fn (string $f): bool => '' !== $f));
        }

        $card = $this->cardDataProvider->getCardData($cardId, $refId, $fields);

        if (null === $card) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        if (null === $this->normalizer) {
            throw new MissingServiceException('Answering Samsung "Get Card Data" requires a normalizer.');
        }

        // The Card normalizer already yields the {"card": {…}} envelope.
        /** @var array<string, mixed> $envelope */
        $envelope = $this->normalizer->normalize($card);
        $envelope = self::withDefaultState($envelope);

        if ('card' === $this->cardDataFormat
            || ('auto' === $this->cardDataFormat && true !== $this->cardTokenizer?->canEncrypt())
        ) {
            return new JsonResponse($envelope);
        }

        if (null === $this->cardTokenizer) {
            throw new MissingServiceException('Answering Samsung "Get Card Data" with cdata requires the card tokenizer.');
        }

        try {
            $cdata = $this->cardTokenizer->tokenize('CARD', $envelope);
        } catch (AuthenticationException $e) {
            $this->logger->error('Samsung "Get Card Data": could not tokenize the card, answering the plain card object instead.', ['exception' => $e]);

            return new JsonResponse($envelope);
        }

        return new JsonResponse(['cdata' => $cdata]);
    }

    /**
     * @param string|null $refId null on the route without refId: then "actionPayload.refId", when sent
     */
    public function requestAction(Request $request, string $cardId, ?string $refId = null): Response
    {
        $pathRefId = $refId;
        $refId ??= self::payloadRefId($request->getContent());

        if (!$this->verifier->verify($request, 'POST', self::relativePath($cardId, $pathRefId) . '/requestAction', $refId)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        return $this->oncePerRequestId($request, new Response('', Response::HTTP_UNAUTHORIZED), fn (): Response => $this->answerAction($request, $cardId, $refId));
    }

    private function answerAction(Request $request, string $cardId, ?string $refId): Response
    {
        try {
            $body = json_decode($request->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        if (!\is_array($body)
            || !\array_key_exists('actionType', $body) || !\is_string($body['actionType'])
            || '' === $body['actionType'] || mb_strlen($body['actionType']) > 32
            || !\array_key_exists('actionPayload', $body) || !\is_array($body['actionPayload'])
            || (array_is_list($body['actionPayload']) && [] !== $body['actionPayload'])
        ) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        if (null === $this->actionHandler) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        /** @var array<string, mixed> $actionPayload */
        $actionPayload = $body['actionPayload'];
        /** @var array<string, mixed> $actionDetails */
        $actionDetails = \array_key_exists('actionDetails', $actionPayload) && \is_array($actionPayload['actionDetails'])
            ? $actionPayload['actionDetails']
            : [];
        $actionInstanceId = \array_key_exists('actionInstanceId', $actionDetails) && \is_scalar($actionDetails['actionInstanceId'])
            ? (string) $actionDetails['actionInstanceId']
            : null;
        $requestId = $request->headers->get('x-request-id');

        $result = $this->actionHandler->handleAction(new SamsungActionRequest(
            $cardId,
            $refId,
            $body['actionType'],
            $actionPayload,
            $actionDetails,
            '' === $actionInstanceId ? null : $actionInstanceId,
            '' === $requestId ? null : $requestId,
        ));

        if (Response::HTTP_NO_CONTENT === $result->status) {
            return new Response('', Response::HTTP_NO_CONTENT);
        }

        $answer = ['actionType' => $result->actionType ?? $body['actionType']];
        $answerRefId = $result->refId ?? $refId;

        if (null !== $answerRefId) {
            $answer['refId'] = $answerRefId;
        }

        $answer['actionPayload'] = [] === $result->actionPayload ? new \stdClass() : $result->actionPayload;

        return new JsonResponse($answer, $result->status);
    }

    /**
     * Runs $process once per "x-request-id": the id is claimed first ($replay is
     * answered when it already was), and released when $process throws or answers
     * 5xx, so that Samsung's retry of a failed request is processed again. A request
     * arriving while the same id is being processed counts as a replay.
     *
     * @param \Closure(): Response $process
     */
    private function oncePerRequestId(Request $request, Response $replay, \Closure $process): Response
    {
        $requestId = $request->headers->get('x-request-id');

        if (null === $requestId || '' === $requestId || null === $this->requestIdStore) {
            return $process();
        }

        if (!$this->requestIdStore->claim($requestId, $this->replayWindowSeconds)) {
            return $replay;
        }

        try {
            $response = $process();
        } catch (\Throwable $e) {
            $this->requestIdStore->release($requestId);

            throw $e;
        }

        if ($response->getStatusCode() >= 500) {
            $this->requestIdStore->release($requestId);
        }

        return $response;
    }

    /**
     * "actionPayload.refId" of a Request Action body without refId in its path
     * (e.g. REQ_REISSUANCE, CHECK_REISSUE_STATE); null when absent or malformed.
     */
    private static function payloadRefId(string $content): ?string
    {
        $body = json_decode($content, true);

        if (!\is_array($body) || !\array_key_exists('actionPayload', $body) || !\is_array($body['actionPayload'])
            || !\array_key_exists('refId', $body['actionPayload'])
            || !\is_string($body['actionPayload']['refId']) || '' === $body['actionPayload']['refId']
        ) {
            return null;
        }

        return $body['actionPayload']['refId'];
    }

    /**
     * @param array<string, mixed> $envelope
     *
     * @return array<string, mixed>
     */
    private static function withDefaultState(array $envelope): array
    {
        if (!\array_key_exists('card', $envelope) || !\is_array($envelope['card'])
            || !\array_key_exists('data', $envelope['card']) || !\is_array($envelope['card']['data'])
        ) {
            return $envelope;
        }

        foreach ($envelope['card']['data'] as $index => $entry) {
            if (\is_array($entry) && !\array_key_exists('state', $entry)) {
                $envelope['card']['data'][$index]['state'] = CardStateEnum::ACTIVE->value;
            }
        }

        return $envelope;
    }

    /**
     * The path relative to the Partner server URL (accepted as signed path only
     * when the verifier allows it).
     */
    private static function relativePath(string $cardId, ?string $refId): string
    {
        return '/cards/' . $cardId . (null === $refId ? '' : '/' . $refId);
    }
}
