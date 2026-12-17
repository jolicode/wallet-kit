<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Processor;

use Jolicode\WalletKit\Api\Apple\ApnsPushOptions;
use Jolicode\WalletKit\Api\Apple\ApnsPushResponse;
use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Bundle\Entity\PendingOperation;
use Jolicode\WalletKit\Bundle\Repository\DisabledRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\WalletPlatformEnum;
use Jolicode\WalletKit\Exception\InvalidPayloadException;

final class ApplePushProcessor implements PendingOperationProcessorInterface
{
    private const TOKEN_REJECTED_REASONS = ['BadDeviceToken', 'DeviceTokenNotForTopic'];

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

        /**
         * One group per passTypeId (APNs topic) and push options, then pushToken =>
         * operations. A token is pushed once per group; duplicates within a group
         * share that push's outcome.
         *
         * @var array<string, array{passTypeId: string, options: ApnsPushOptions|null, tokens: array<string, list<PendingOperation>>}> $groups
         */
        $groups = [];

        foreach ($operations as $operation) {
            $payload = $operation->payload;

            if (!\array_key_exists('pushToken', $payload) || !\array_key_exists('passTypeId', $payload)) {
                $result->addFailure($operation, 'Missing "pushToken" or "passTypeId" in Apple push payload.');

                continue;
            }

            try {
                $options = self::pushOptions($payload);
            } catch (InvalidPayloadException $e) {
                $result->addFailure($operation, \sprintf('Invalid "apnsOptions" in Apple push payload: %s', $e->getMessage()));

                continue;
            }

            $passTypeId = (string) $payload['passTypeId'];
            // toArray() is canonical: equal options always share a group.
            $groupKey = $passTypeId . "\0" . json_encode($options?->toArray(), \JSON_THROW_ON_ERROR);
            $groups[$groupKey] ??= ['passTypeId' => $passTypeId, 'options' => $options, 'tokens' => []];
            $groups[$groupKey]['tokens'][(string) $payload['pushToken']][] = $operation;
        }

        foreach ($groups as ['passTypeId' => $passTypeId, 'options' => $options, 'tokens' => $tokenToOperations]) {
            $pushTokens = array_map(strval(...), array_keys($tokenToOperations));

            try {
                $responses = $this->pushNotifier->sendBatchUpdateNotifications($pushTokens, $passTypeId, $options);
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
                        $result->addFailure(
                            $operation,
                            \sprintf('APNs rejected push (HTTP %d): %s', $response->getStatusCode(), $response->getErrorReason() ?? 'unknown reason'),
                            permanent: self::isTokenRejectedForGood($response),
                        );
                    }
                }

                if (self::isTokenRejectedForGood($response)) {
                    // The token is malformed or belongs to another topic: no push to it can
                    // succeed. Its registrations are disabled, not deleted: a misconfigured
                    // pass type gives DeviceTokenNotForTopic too, and they can be restored.
                    if ($this->registrationRepository instanceof DisabledRegistrationRepositoryInterface) {
                        $this->registrationRepository->disablePushToken($pushToken, $passTypeId, (string) $response->getErrorReason());
                    }
                } elseif ($response->isDeviceTokenInactive()) {
                    // A device that re-registered after the 410 timestamp keeps its registration.
                    $this->registrationRepository->unregisterInactivePushToken(
                        $pushToken,
                        $passTypeId,
                        $response->getUnregisteredAt() ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
                    );
                }
            }

            // A token APNs gave no answer for must not stay "processing" forever.
            $unanswered = array_values(array_filter($pushTokens, static fn (string $pushToken): bool => !\array_key_exists($pushToken, $answered)));
            self::failTokens($result, $tokenToOperations, $unanswered, 'APNs returned no response for this push token.');
        }

        return $result;
    }

    /**
     * APNs 400 reasons that retrying can never fix.
     */
    private static function isTokenRejectedForGood(ApnsPushResponse $response): bool
    {
        return 400 === $response->getStatusCode()
            && \in_array($response->getErrorReason(), self::TOKEN_REJECTED_REASONS, true);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @throws InvalidPayloadException
     */
    private static function pushOptions(array $payload): ?ApnsPushOptions
    {
        $data = \array_key_exists('apnsOptions', $payload) ? $payload['apnsOptions'] : null;

        if (null === $data) {
            return null;
        }

        if (!\is_array($data)) {
            throw new InvalidPayloadException('expected an array');
        }

        return ApnsPushOptions::fromArray($data);
    }

    /**
     * @param array<string, list<PendingOperation>> $tokenToOperations pushToken => operations of one pass type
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
