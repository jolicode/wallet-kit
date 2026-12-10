<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Controller\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCallbackHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCardDataProviderInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungNotificationVerifier;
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
 */
final class SamsungCallbackController
{
    public function __construct(
        private readonly SamsungNotificationVerifier $verifier,
        private readonly ?SamsungCallbackHandlerInterface $handler = null,
        private readonly ?SamsungCardDataProviderInterface $cardDataProvider = null,
        private readonly ?SamsungCardTokenizer $cardTokenizer = null,
        private readonly ?NormalizerInterface $normalizer = null,
    ) {
    }

    public function handleCardState(Request $request, string $cardId, string $refId): Response
    {
        $countryCode = $request->query->get('cc2');
        $event = $request->query->get('event');

        if (!\is_string($countryCode) || '' === $countryCode || !\is_string($event) || '' === $event) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        $apiPath = self::apiPath($cardId, $refId, $request->getQueryString());

        if (!$this->verifier->verify($request, 'POST', $apiPath, $refId)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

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
    }

    public function getCardData(Request $request, string $cardId, string $refId): Response
    {
        if (!$this->verifier->verify($request, 'GET', self::apiPath($cardId, $refId, $request->getQueryString()), $refId)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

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

        if (null === $this->cardTokenizer || null === $this->normalizer) {
            throw new \LogicException('Answering Samsung "Get Card Data" requires the card tokenizer and a normalizer.');
        }

        // The Card normalizer already yields the {"card": {…}} envelope.
        /** @var array<string, mixed> $envelope */
        $envelope = $this->normalizer->normalize($card);

        return new JsonResponse([
            'cdata' => $this->cardTokenizer->tokenize('CARD', $envelope),
        ]);
    }

    /**
     * The path Samsung signs, relative to the Partner server URL (the route
     * prefix and "/samsung" are part of that URL, not of the signed path).
     */
    private static function apiPath(string $cardId, string $refId, ?string $queryString): string
    {
        $path = '/cards/' . $cardId . '/' . $refId;

        return null === $queryString || '' === $queryString ? $path : $path . '?' . $queryString;
    }
}
