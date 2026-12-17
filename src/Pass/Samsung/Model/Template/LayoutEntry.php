<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

/**
 * One slot of a layout section: "entryName" is the preset slot (e.g. "image_01",
 * "field_01", "subField_01", depending on the preset), "entryKey" the card data field displayed in it.
 *
 * @phpstan-type LayoutEntryType array{entryName: string, entryKey: string}
 */
class LayoutEntry
{
    public function __construct(
        public string $entryName,
        public string $entryKey,
    ) {
    }
}
