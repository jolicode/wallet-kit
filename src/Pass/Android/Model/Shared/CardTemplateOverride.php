<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type CardRowTemplateInfoType from CardRowTemplateInfo
 *
 * @phpstan-type CardTemplateOverrideType array{cardRowTemplateInfos?: list<CardRowTemplateInfoType>}
 */
class CardTemplateOverride
{
    /**
     * @param list<CardRowTemplateInfo>|null $cardRowTemplateInfos
     */
    public function __construct(
        public ?array $cardRowTemplateInfos = null,
    ) {
    }
}
