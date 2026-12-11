<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Base64-encoded file attached to a card ("idPhoto", "document{i}").
 * Normalized to flat keys: "idPhoto" (data), "idPhoto.format", "idPhoto.status".
 *
 * @phpstan-type SamsungFileType array{data: string, format?: string, status?: string}
 */
class SamsungFile
{
    /**
     * @param string      $data   Base64-encoded file content
     * @param string|null $format file format, e.g. jpeg, png, pdf (max 32 chars)
     * @param string|null $status data status; Samsung only allows "UNCHANGED" (keep the file already on the device)
     */
    public function __construct(
        public string $data,
        public ?string $format = null,
        public ?string $status = null,
    ) {
    }
}
