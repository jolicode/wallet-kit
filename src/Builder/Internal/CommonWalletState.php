<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Internal;

use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Shared\AppLinkData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Barcode as GoogleBarcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LinksModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\RotatingBarcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SaveRestrictions;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TimeInterval;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ViewUnlockRequirementEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\Beacon;
use Jolicode\WalletKit\Pass\Apple\Model\Location;
use Jolicode\WalletKit\Pass\Apple\Model\Nfc;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;

final class CommonWalletState
{
    /** @var list<Barcode> */
    public array $appleBarcodes = [];

    public ?GoogleBarcode $googleBarcodeOverride = null;

    public ?Color $backgroundColor = null;

    public ?Color $foregroundColor = null;

    public ?Color $labelColor = null;

    public ?string $groupingIdentifier = null;

    public ?int $groupingSortIndex = null;

    public ?string $webServiceURL = null;

    public ?string $authenticationToken = null;

    public ?string $appLaunchURL = null;

    /** @var list<int> */
    public array $associatedStoreIdentifiers = [];

    public ?string $appleExpirationDate = null;

    public ?bool $appleVoided = null;

    /** @var list<RelevantDate> */
    public array $appleRelevantDates = [];

    /** @var list<Location> */
    public array $appleLocations = [];

    public ?float $appleMaxDistance = null;

    public ?SemanticTags $appleSemantics = null;

    /** Lowest-priority semantic tags (e.g. from a Pass Designer template): vertical-derived and explicit tags win. */
    public ?SemanticTags $appleBaseSemantics = null;

    /** Legacy single relevant date (iOS 17 and earlier). */
    public ?string $appleRelevantDate = null;

    /** @var list<Beacon> */
    public array $appleBeacons = [];

    public ?Nfc $appleNfc = null;

    public ?string $appleLogoText = null;

    public ?bool $appleSharingProhibited = null;

    /** @var list<string>|null */
    public ?array $applePreferredStyleSchemes = null;

    /**
     * Objects kept alive as long as the builder (e.g. the temporary directory holding a Pass Designer template's images).
     *
     * @var list<object>
     */
    public array $retainedResources = [];

    public ?TimeInterval $validTimeInterval = null;

    public ?ReviewStatusEnum $googleReviewStatus = null;

    public ?StateEnum $googleObjectState = null;

    public ?AppLinkData $appLinkData = null;

    /** Object links: only this pass holder sees them. */
    public ?LinksModuleData $linksModuleData = null;

    /** Class links: every pass of the class shows them. */
    public ?LinksModuleData $googleClassLinksModuleData = null;

    public ?string $samsungMainImage = null;

    public ?string $samsungLogoUrl = null;

    public ?string $samsungLogoDarkUrl = null;

    public ?string $samsungLogoLightUrl = null;

    public ?string $samsungNotice = null;

    /** @var list<Message> */
    public array $googleObjectMessages = [];

    /** @var list<Message> */
    public array $googleClassMessages = [];

    /** @var list<ImageModuleData> */
    public array $googleObjectImageModules = [];

    /** @var list<ImageModuleData> */
    public array $googleClassImageModules = [];

    /** @var list<TextModuleData> */
    public array $googleObjectTextModules = [];

    /** @var list<TextModuleData> */
    public array $googleClassTextModules = [];

    public ?ClassTemplateInfo $googleClassTemplateInfo = null;

    public ?string $googleSmartTapRedemptionValue = null;

    /** @var list<string> */
    public array $googleRedemptionIssuers = [];

    public ?bool $googleEnableSmartTap = null;

    public ?CallbackOptions $googleCallbackOptions = null;

    public ?SecurityAnimation $googleSecurityAnimation = null;

    public ?ViewUnlockRequirementEnum $googleViewUnlockRequirement = null;

    public ?RotatingBarcode $googleRotatingBarcode = null;

    public ?SaveRestrictions $googleSaveRestrictions = null;

    public ?string $googleHeroImageUri = null;

    public ?string $googleLogoUri = null;

    public ?string $googleWideLogoUri = null;

    /** @var list<callable(Pass): void> run in registration order */
    public array $applePassMutators = [];

    /** @var list<callable(GoogleWalletPair): void> run in registration order */
    public array $googlePairMutators = [];

    /** @var list<callable(Card): void> run in registration order */
    public array $samsungCardMutators = [];

    /**
     * A clone shares no mutable model with the original: every object (barcodes, locations, beacons, relevant dates,
     * NFC, validity interval, links, messages, modules…) is copied. Mutators and retained resources stay shared.
     */
    public function __clone()
    {
        foreach (get_object_vars($this) as $property => $value) {
            if (!\in_array($property, ['retainedResources', 'applePassMutators', 'googlePairMutators', 'samsungCardMutators'], true)) {
                $this->{$property} = DeepCopy::of($value);
            }
        }
    }
}
