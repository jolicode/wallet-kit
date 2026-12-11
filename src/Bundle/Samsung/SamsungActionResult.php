<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Samsung;

/**
 * The answer to a Samsung "Request Action" call: 200 with
 * {actionType, refId, actionPayload}, 204 (no content), 400 or 409 (STATE_CONFLICT).
 *
 * The error constructors put "code" and "message" in "actionPayload.actionDetails".
 */
final class SamsungActionResult
{
    /**
     * @param array<string, mixed> $actionPayload
     */
    private function __construct(
        public readonly int $status,
        public readonly array $actionPayload = [],
        public readonly ?string $actionType = null,
        public readonly ?string $refId = null,
    ) {
    }

    /**
     * @param array<string, mixed> $actionPayload e.g. ['actionDetails' => [..., 'code' => 'SUCCESS'], 'refundFee' => …]
     * @param string|null          $actionType    defaults to the request's action type
     * @param string|null          $refId         defaults to the request's refId
     */
    public static function ok(array $actionPayload = [], ?string $actionType = null, ?string $refId = null): self
    {
        return new self(200, $actionPayload, $actionType, $refId);
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    /**
     * @param array<string, mixed> $actionPayload extra payload; "actionDetails.code"/"message" are set from $code/$message
     */
    public static function badRequest(string $code, string $message, array $actionPayload = []): self
    {
        return new self(400, self::withError($actionPayload, $code, $message));
    }

    /**
     * 409, e.g. code "STATE_CONFLICT" when the card is not in a state allowing the action.
     *
     * @param array<string, mixed> $actionPayload extra payload; "actionDetails.code"/"message" are set from $code/$message
     */
    public static function conflict(string $code, string $message, array $actionPayload = []): self
    {
        return new self(409, self::withError($actionPayload, $code, $message));
    }

    /**
     * @param array<string, mixed> $actionPayload
     *
     * @return array<string, mixed>
     */
    private static function withError(array $actionPayload, string $code, string $message): array
    {
        $details = \array_key_exists('actionDetails', $actionPayload) && \is_array($actionPayload['actionDetails'])
            ? $actionPayload['actionDetails']
            : [];
        $details['code'] = $code;
        $details['message'] = $message;
        $actionPayload['actionDetails'] = $details;

        return $actionPayload;
    }
}
