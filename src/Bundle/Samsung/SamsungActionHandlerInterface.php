<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

/**
 * Answers Samsung "Request Action" calls
 * (POST {partnerUrl}/cards/{cardId}/{refId}/requestAction), e.g. after a user
 * follows a Data Action Link or asks for a transfer, refund or reissuance.
 *
 * Samsung may retry a call: handlers must be idempotent on
 * (refId, actionType, actionInstanceId) and answer a retried action with the
 * outcome of the first one instead of executing it twice.
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/ActionData.html
 */
interface SamsungActionHandlerInterface
{
    public function handleAction(SamsungActionRequest $request): SamsungActionResult;
}
