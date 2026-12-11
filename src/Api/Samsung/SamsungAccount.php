<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

/**
 * Samsung account the card is provisioned to (server-initiated "Add to Samsung Wallet").
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/ServerInitiatedCardProvisioning.html
 */
final readonly class SamsungAccount
{
    public const VALUE_MAX_LENGTH = 64;

    public function __construct(
        public SamsungAccountTypeEnum $type,
        public string $value,
    ) {
        if ('' === $value || \strlen($value) > self::VALUE_MAX_LENGTH) {
            throw new \InvalidArgumentException(\sprintf('The Samsung account value must be between 1 and %d characters.', self::VALUE_MAX_LENGTH));
        }
    }

    /**
     * @param array<string, mixed> $account {type, value}; an unknown type throws a \ValueError
     */
    public static function fromArray(array $account): self
    {
        if (!\array_key_exists('type', $account) || !\array_key_exists('value', $account)) {
            throw new \InvalidArgumentException('A Samsung account requires "type" and "value".');
        }

        $type = $account['type'] instanceof SamsungAccountTypeEnum ? $account['type'] : SamsungAccountTypeEnum::from((string) $account['type']);

        return new self($type, (string) $account['value']);
    }

    /**
     * @return array{type: string, value: string}
     */
    public function toArray(): array
    {
        return ['type' => $this->type->value, 'value' => $this->value];
    }
}
