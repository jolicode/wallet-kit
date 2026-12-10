<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\EventTicket;

/**
 * @phpstan-type SectionLabel 'SECTION_LABEL_UNSPECIFIED'|'SECTION'|'THEATER'
 */
enum SectionLabelEnum: string
{
    case UNSPECIFIED = 'SECTION_LABEL_UNSPECIFIED';
    case SECTION = 'SECTION';
    case THEATER = 'THEATER';
}
