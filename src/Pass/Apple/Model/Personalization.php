<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

/**
 * Content of personalization.json, for reward enrollment passes (store cards with NFC).
 *
 * @phpstan-import-type PersonalizationField from PersonalizationFieldEnum
 *
 * @phpstan-type PersonalizationType array{requiredPersonalizationFields: list<PersonalizationField>, description: string, termsAndConditions?: string}
 */
class Personalization
{
    /**
     * @param list<PersonalizationFieldEnum> $requiredPersonalizationFields at least one field
     */
    public function __construct(
        public array $requiredPersonalizationFields,
        public string $description,
        public ?string $termsAndConditions = null,
    ) {
    }
}
