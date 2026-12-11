<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Template;

/**
 * Card template "layout": maps card data fields onto the header, primary and
 * auxiliary display presets.
 *
 * @phpstan-import-type LayoutEntryType from LayoutEntry
 * @phpstan-import-type HeaderPreset from HeaderPresetEnum
 * @phpstan-import-type PrimaryPreset from PrimaryPresetEnum
 * @phpstan-import-type AuxiliaryPreset from AuxiliaryPresetEnum
 *
 * @phpstan-type CardTemplateLayoutType array{
 *     header: array{preset: HeaderPreset, entries: list<LayoutEntryType>},
 *     primary: array{preset: PrimaryPreset, entries: list<LayoutEntryType>, useBoardingTime?: bool},
 *     auxiliary: array{preset?: AuxiliaryPreset, entries: list<LayoutEntryType>},
 * }
 *
 * @see https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html
 */
class CardTemplateLayout
{
    public function __construct(
        public LayoutHeader $header,
        public LayoutPrimary $primary,
        public LayoutAuxiliary $auxiliary = new LayoutAuxiliary(),
    ) {
    }
}
