<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

/**
 * A verified Samsung "Request Action" call
 * (POST {partnerUrl}/cards/{cardId}[/{refId}]/requestAction).
 *
 * $refId is the path refId, else "actionPayload.refId" (REQ_REISSUANCE, CHECK_REISSUE_STATE…),
 * else null (e.g. USER_VALIDATION, before the card exists).
 *
 * @see https://developer.samsung.com/wallet/ManageCardLifecycle/CardLifecycleAPIs.html
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/ActionData.html
 */
final readonly class SamsungActionRequest
{
    /**
     * @param string               $actionType       e.g. TRANSFER_CARD, RETRIEVE_CARD, GET_REFUND_FEE, REFUND_CARD,
     *                                               USER_VALIDATION, REQ_REISSUANCE, CHECK_REISSUE_STATE, CHECK_ELIGIBILITY
     * @param array<string, mixed> $actionPayload    the whole "actionPayload" object
     * @param array<string, mixed> $actionDetails    "actionPayload.actionDetails" (timestamp, event, reason, level, source, …)
     * @param string|null          $actionInstanceId "actionPayload.actionDetails.actionInstanceId", when sent
     * @param string|null          $requestId        the "x-request-id" header, when sent
     */
    public function __construct(
        public string $cardId,
        public ?string $refId,
        public string $actionType,
        public array $actionPayload,
        public array $actionDetails = [],
        public ?string $actionInstanceId = null,
        public ?string $requestId = null,
    ) {
    }
}
