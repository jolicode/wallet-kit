<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Model\Shared;

/**
 * @phpstan-import-type AppLinkInfoType from AppLinkInfo
 * @phpstan-import-type LocalizedStringType from LocalizedString
 *
 * @phpstan-type AppLinkDataType array{androidAppLinkInfo?: AppLinkInfoType, iosAppLinkInfo?: AppLinkInfoType, webAppLinkInfo?: AppLinkInfoType, displayText?: LocalizedStringType}
 */
class AppLinkData
{
    public function __construct(
        public ?AppLinkInfo $androidAppLinkInfo = null,
        public ?AppLinkInfo $iosAppLinkInfo = null,
        public ?AppLinkInfo $webAppLinkInfo = null,
        public ?LocalizedString $displayText = null,
    ) {
    }
}
