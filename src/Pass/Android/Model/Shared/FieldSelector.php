<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type FieldReferenceType from FieldReference
 *
 * @phpstan-type FieldSelectorType array{fields?: list<FieldReferenceType>}
 */
class FieldSelector
{
    /**
     * @param list<FieldReference>|null $fields
     */
    public function __construct(
        public ?array $fields = null,
    ) {
    }
}
