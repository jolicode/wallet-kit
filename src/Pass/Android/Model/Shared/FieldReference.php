<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type DateFormat from DateFormatEnum
 *
 * @phpstan-type FieldReferenceType array{fieldPath?: string, dateFormat?: DateFormat}
 */
class FieldReference
{
    public function __construct(
        public ?string $fieldPath = null,
        public DateFormatEnum|string|null $dateFormat = null,
    ) {
    }
}
