<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Controller\Google;

use Jolicode\WalletKit\Bundle\Google\GoogleCallbackHandlerInterface;
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackNonceStore;
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackVerifier;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Receives Google Wallet save/delete callbacks (callbackOptions.url).
 *
 * Google posts an ECv2SigningOnly envelope whose signedMessage carries
 * classId, objectId, eventType ("save"/"del"), expTimeMillis and nonce.
 */
final class GoogleCallbackController
{
    private readonly LoggerInterface $logger;

    public function __construct(
        private readonly ?GoogleCallbackHandlerInterface $handler = null,
        private readonly ?GoogleCallbackVerifier $verifier = null,
        private readonly ?GoogleCallbackNonceStore $nonceStore = null,
        private readonly ?string $secretToken = null,
        ?LoggerInterface $logger = null,
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    public function handleCallback(Request $request): Response
    {
        // Optional extra guard: Google sends no custom header, so the secret travels
        // in the callback URL itself (callbackOptions.url = ".../google/callback?token=…").
        if (null !== $this->secretToken && !$this->hasValidSecret($request)) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        $content = $request->getContent();

        try {
            $body = json_decode($content, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        if (!\is_array($body)) {
            return new Response('', Response::HTTP_BAD_REQUEST);
        }

        if (null === $this->handler) {
            return new Response('', Response::HTTP_OK);
        }

        if (null === $this->verifier) {
            // Fail closed: dispatching unverified events would let anyone fake saves/deletions.
            $this->logger->error('Google Wallet callback rejected: signature verification is not configured. Set wallet_kit.google.issuerId.');

            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        $message = $this->verifier->verify($content);

        if (null === $message) {
            return new Response('', Response::HTTP_UNAUTHORIZED);
        }

        $nonce = self::stringField($message, 'nonce');
        // The verifier guarantees expTimeMillis is numeric and not expired.
        $expTimeMillis = (int) $message['expTimeMillis'];
        $claimed = false;

        if ('' !== $nonce && null !== $this->nonceStore) {
            if (!$this->nonceStore->markSeen($nonce, $expTimeMillis)) {
                // Duplicate delivery: acknowledge without dispatching again.
                return new Response('', Response::HTTP_OK);
            }

            $claimed = true;
        }

        $classId = self::stringField($message, 'classId');
        $objectId = self::stringField($message, 'objectId');
        $eventType = self::stringField($message, 'eventType');

        try {
            match ($eventType) {
                'save' => $this->handler->onPassSaved($classId, $objectId, $nonce, $expTimeMillis),
                'del' => $this->handler->onPassDeleted($classId, $objectId, $nonce, $expTimeMillis),
                default => null,
            };
        } catch (\Throwable $e) {
            $this->logger->warning('Google Wallet callback handler failed; the callback will be dispatched again when Google retries it.', [
                'classId' => $classId,
                'objectId' => $objectId,
                'eventType' => $eventType,
                'exception' => $e,
            ]);

            if ($claimed) {
                $this->releaseNonce($nonce);
            }

            throw $e;
        }

        return new Response('', Response::HTTP_OK);
    }

    private function releaseNonce(string $nonce): void
    {
        try {
            $this->nonceStore?->release($nonce);
        } catch (\Throwable $e) {
            // Keep the handler's exception as the one that surfaces.
            $this->logger->error('Unable to release a Google Wallet callback nonce; Google\'s retry will be ignored as a duplicate.', [
                'exception' => $e,
            ]);
        }
    }

    /**
     * @param array<mixed> $data
     */
    private static function stringField(array $data, string $key): string
    {
        if (!\array_key_exists($key, $data) || !\is_scalar($data[$key])) {
            return '';
        }

        return (string) $data[$key];
    }

    private function hasValidSecret(Request $request): bool
    {
        $provided = $request->query->get('token');

        return \is_string($provided) && hash_equals($this->secretToken ?? '', $provided);
    }
}
