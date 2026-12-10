<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Processor;

use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;

final class ApplePushProcessor implements PendingOperationProcessorInterface
{
    public function __construct(
        private readonly ApplePushNotifier $pushNotifier,
        private readonly PassRegistrationRepositoryInterface $registrationRepository,
    ) {
    }

    public function supports(): WalletPlatformEnum
    {
        return WalletPlatformEnum::APPLE;
    }

    public function process(array $operations): ProcessResult
    {
        $result = new ProcessResult();

        /** @var array<string, list<PendingOperation>> $tokenToOperations pushToken => operations (duplicates share the APNs outcome) */
        $tokenToOperations = [];
        /** @var array<string, list<string>> $grouped passTypeId => pushTokens */
        $grouped = [];

        foreach ($operations as $operation) {
            $payload = $operation->payload;

            if (!\array_key_exists('pushToken', $payload) || !\array_key_exists('passTypeId', $payload)) {
                $result->addFailure($operation, 'Missing "pushToken" or "passTypeId" in Apple push payload.');

                continue;
            }

            $pushToken = (string) $payload['pushToken'];

            if (\array_key_exists($pushToken, $tokenToOperations)) {
                // Duplicate token in the batch: pushed once, the outcome is shared.
                $tokenToOperations[$pushToken][] = $operation;

                continue;
            }

            $tokenToOperations[$pushToken] = [$operation];
            $grouped[(string) $payload['passTypeId']][] = $pushToken;
        }

        foreach ($grouped as $passTypeId => $pushTokens) {
            try {
                $responses = $this->pushNotifier->sendBatchUpdateNotifications($pushTokens, $passTypeId);
            } catch (\Throwable $e) {
                // e.g. APNs JWT minting failed: no token of this group was pushed.
                self::failTokens($result, $tokenToOperations, $pushTokens, \sprintf('APNs push failed: %s', $e->getMessage()));

                continue;
            }

            $answered = [];

            foreach ($responses as $response) {
                $pushToken = $response->getPushToken();

                if (!\array_key_exists($pushToken, $tokenToOperations) || \array_key_exists($pushToken, $answered)) {
                    continue;
                }

                $answered[$pushToken] = true;

                foreach ($tokenToOperations[$pushToken] as $operation) {
                    if ($response->isDeviceTokenInactive()) {
                        // 410: Apple asks us to stop pushing (the registration is dropped below).
                        $result->addSuccess($operation);
                    } elseif ($response->isRateLimited()) {
                        // APNs throttled this token only: retry it later, without
                        // re-pushing the tokens APNs already accepted.
                        $result->addRateLimited($operation);
                    } elseif ($response->isSuccessful()) {
                        $result->addSuccess($operation);
                    } else {
                        $result->addFailure($operation, \sprintf('APNs rejected push (HTTP %d): %s', $response->getStatusCode(), $response->getErrorReason() ?? 'unknown reason'));
                    }
                }

                if ($response->isDeviceTokenInactive()) {
                    $this->registrationRepository->unregisterByPushToken($pushToken);
                }
            }

            // A token APNs gave no answer for must not stay "processing" forever.
            $unanswered = array_values(array_filter($pushTokens, static fn (string $pushToken): bool => !\array_key_exists($pushToken, $answered)));
            self::failTokens($result, $tokenToOperations, $unanswered, 'APNs returned no response for this push token.');
        }

        return $result;
    }

    /**
     * @param array<string, list<PendingOperation>> $tokenToOperations
     * @param list<string>                          $pushTokens
     */
    private static function failTokens(ProcessResult $result, array $tokenToOperations, array $pushTokens, string $error): void
    {
        foreach ($pushTokens as $pushToken) {
            foreach ($tokenToOperations[$pushToken] as $operation) {
                $result->addFailure($operation, $error);
            }
        }
    }
}
