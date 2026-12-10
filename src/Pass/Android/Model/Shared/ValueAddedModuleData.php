<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type LocalizedStringType from LocalizedString
 * @phpstan-import-type ImageType from Image
 * @phpstan-import-type ModuleViewConstraintsType from ModuleViewConstraints
 *
 * @phpstan-type ValueAddedModuleDataType array{header?: LocalizedStringType, body?: LocalizedStringType, image?: ImageType, uri?: string, sortIndex?: int, viewConstraints?: ModuleViewConstraintsType}
 */
class ValueAddedModuleData
{
    public function __construct(
        public ?LocalizedString $header = null,
        public ?LocalizedString $body = null,
        public ?Image $image = null,
        public ?string $uri = null,
        public ?int $sortIndex = null,
        public ?ModuleViewConstraints $viewConstraints = null,
    ) {
    }
}
