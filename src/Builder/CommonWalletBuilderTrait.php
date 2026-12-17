<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

use Jolicode\WalletKit\Builder\Internal\BarcodeMapper;
use Jolicode\WalletKit\Builder\Internal\CommonWalletState;
use Jolicode\WalletKit\Builder\Internal\DeepCopy;
use Jolicode\WalletKit\Builder\Internal\SamsungBarcodeMapper;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Exception\ApplePlatformContextRequiredException;
use Jolicode\WalletKit\Exception\GooglePlatformContextRequiredException;
use Jolicode\WalletKit\Exception\InvalidAppleWebServiceException;
use Jolicode\WalletKit\Exception\InvalidDateException;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Exception\MissingRequiredFieldException;
use Jolicode\WalletKit\Exception\SamsungPlatformContextRequiredException;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Shared\AppLinkData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Barcode as GoogleBarcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GoogleDateTime;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GroupingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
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
use Jolicode\WalletKit\Pass\Apple\Model\Barcode as AppleBarcode;
use Jolicode\WalletKit\Pass\Apple\Model\Beacon;
use Jolicode\WalletKit\Pass\Apple\Model\Location;
use Jolicode\WalletKit\Pass\Apple\Model\Nfc;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\CardData;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\FontColorEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungImage;

/**
 * Portable wallet options shared across vertical builders.
 *
 * @property CommonWalletState     $common
 * @property WalletPlatformContext $context
 */
trait CommonWalletBuilderTrait
{
    /** Apple Wallet uses at most 10 locations per pass. */
    private const int APPLE_MAX_LOCATIONS = 10;

    /** Apple Wallet uses at most 10 beacons per pass. */
    private const int APPLE_MAX_BEACONS = 10;

    public function addAppleBarcode(AppleBarcode $barcode): static
    {
        $this->common->appleBarcodes[] = $barcode;

        return $this;
    }

    /**
     * Overrides the Google object barcode instead of deriving it from the first Apple barcode.
     */
    public function withGoogleBarcodeOverride(?GoogleBarcode $barcode): static
    {
        $this->common->googleBarcodeOverride = $barcode;

        return $this;
    }

    public function withBackgroundColor(?Color $color): static
    {
        $this->common->backgroundColor = $color;

        return $this;
    }

    public function withForegroundColor(?Color $color): static
    {
        $this->common->foregroundColor = $color;

        return $this;
    }

    public function withLabelColor(?Color $color): static
    {
        $this->common->labelColor = $color;

        return $this;
    }

    public function withGrouping(?string $groupingIdentifier, ?int $sortIndex = null): static
    {
        $this->common->groupingIdentifier = $groupingIdentifier;
        $this->common->groupingSortIndex = $sortIndex;

        return $this;
    }

    /**
     * Per-pass Web Service settings. Overrides {@see AppleWalletContext::$webServiceURL} / {@see AppleWalletContext::$authenticationToken}.
     * A random token is generated when the URL is set without one. A token without any URL (here or on the
     * context) is ignored: the pass is built without a Web Service and can't be updated.
     */
    public function withAppleWebService(?string $url, ?string $authenticationToken = null): static
    {
        if (null !== $url) {
            self::assertAppleWebServiceUrl($url);

            if (null === $authenticationToken) {
                // Apple needs a 16+ character authentication token; 32 hex chars
                // from CSPRNG comfortably give headroom.
                $authenticationToken = bin2hex(random_bytes(16));
            }
        }
        if (null !== $authenticationToken) {
            self::assertAppleAuthenticationToken($authenticationToken);
        }

        $this->common->webServiceURL = $url;
        $this->common->authenticationToken = $authenticationToken;

        return $this;
    }

    /**
     * Per-pass authentication token, completing a Web Service URL configured on the context (e.g. by the Symfony bundle).
     * When the context has no URL (e.g. the bundle could not generate one from the CLI), the token is ignored and the
     * pass is built without a Web Service.
     */
    public function withAppleAuthenticationToken(?string $authenticationToken): static
    {
        if (null !== $authenticationToken) {
            self::assertAppleAuthenticationToken($authenticationToken);
        }

        $this->common->authenticationToken = $authenticationToken;

        return $this;
    }

    public function withAppleAppLaunchUrl(?string $url): static
    {
        $this->common->appLaunchURL = $url;

        return $this;
    }

    /**
     * @param list<int> $identifiers
     */
    public function withAppleAssociatedStoreIdentifiers(array $identifiers): static
    {
        $this->common->associatedStoreIdentifiers = $identifiers;

        return $this;
    }

    /**
     * @param ?string $w3cDate ISO 8601 date-time; without a UTC offset it is read as UTC. Stored normalized
     *                         (e.g. "2030-01-01T00:00:00+00:00"), as Apple requires an offset.
     *
     * @throws InvalidDateException when the date can't be parsed
     */
    public function withAppleExpiration(?string $w3cDate, ?bool $voided = null): static
    {
        $this->common->appleExpirationDate = null !== $w3cDate && '' !== $w3cDate
            ? self::parseDate($w3cDate, 'withAppleExpiration()')->format(\DATE_ATOM)
            : null;
        $this->common->appleVoided = $voided;

        return $this;
    }

    /**
     * Adds a date (or date interval) when the pass is relevant (Apple relevantDates, iOS 18+).
     * When none is added, verticals may derive them (event schedule, flight departure).
     */
    public function addAppleRelevantDate(RelevantDate $date): static
    {
        $this->common->appleRelevantDates[] = $date;

        return $this;
    }

    /**
     * Adds a location where the pass is relevant. Apple uses at most 10 locations.
     */
    public function addAppleLocation(Location $location): static
    {
        if (\count($this->common->appleLocations) >= self::APPLE_MAX_LOCATIONS) {
            throw new InvalidPayloadException(\sprintf('Apple Wallet passes take at most %d locations.', self::APPLE_MAX_LOCATIONS));
        }

        $this->common->appleLocations[] = $location;

        return $this;
    }

    /**
     * Maximum distance in meters from a location at which the pass is relevant.
     */
    public function withAppleMaxDistance(?float $meters): static
    {
        $this->common->appleMaxDistance = $meters;

        return $this;
    }

    /**
     * Pass-level Apple semantic tags. Non-null properties override, one by one, the tags the vertical
     * derives from builder data (event, flight, loyalty program); the other derived tags are kept.
     */
    public function withAppleSemantics(?SemanticTags $semantics): static
    {
        $this->common->appleSemantics = $semantics;

        return $this;
    }

    /**
     * Legacy single relevant date (Apple relevantDate, W3C date), read by iOS 17 and earlier. iOS 18+ reads
     * {@see addAppleRelevantDate()}: set both to support every version.
     */
    public function withAppleRelevantDate(?string $w3cDate): static
    {
        $this->common->appleRelevantDate = $w3cDate;

        return $this;
    }

    /**
     * Adds an iBeacon near which the pass is relevant. Apple uses at most 10 beacons.
     */
    public function addAppleBeacon(Beacon $beacon): static
    {
        if (\count($this->common->appleBeacons) >= self::APPLE_MAX_BEACONS) {
            throw new InvalidPayloadException(\sprintf('Apple Wallet passes take at most %d beacons.', self::APPLE_MAX_BEACONS));
        }

        $this->common->appleBeacons[] = $beacon;

        return $this;
    }

    /**
     * NFC payload for Value Added Services (needs an NFC-enabled pass type certificate).
     */
    public function withAppleNfc(?Nfc $nfc): static
    {
        $this->common->appleNfc = $nfc;

        return $this;
    }

    /**
     * Text shown next to the logo on the Apple pass.
     */
    public function withAppleLogoText(?string $logoText): static
    {
        $this->common->appleLogoText = $logoText;

        return $this;
    }

    /**
     * Whether the Apple pass holder may share the pass (Apple sharingProhibited).
     */
    public function withAppleSharingProhibited(?bool $sharingProhibited): static
    {
        $this->common->appleSharingProhibited = $sharingProhibited;

        return $this;
    }

    /**
     * Preferred Apple pass styles, in order (Apple preferredStyleSchemes, iOS 26+), e.g. ['posterEventTicket', 'eventTicket'].
     *
     * @param list<string>|null $schemes
     */
    public function withApplePreferredStyleSchemes(?array $schemes): static
    {
        $this->common->applePreferredStyleSchemes = $schemes;

        return $this;
    }

    /**
     * Lowest-priority semantic tags, overridden key by key by the vertical's derived tags and {@see withAppleSemantics()}.
     *
     * @internal used by Pass Designer templates
     */
    public function withAppleBaseSemantics(?SemanticTags $semantics): static
    {
        $this->common->appleBaseSemantics = $semantics;

        return $this;
    }

    /**
     * Keeps $resource alive as long as this builder (and its Samsung snapshots).
     *
     * @internal used by Pass Designer templates to keep their temporary image files
     */
    public function retainResource(object $resource): static
    {
        $this->common->retainedResources[] = $resource;

        return $this;
    }

    public function withGoogleValidTimeInterval(?TimeInterval $interval): static
    {
        $this->common->validTimeInterval = $interval;

        return $this;
    }

    /**
     * Convenience helper for Google {@see TimeInterval} using ISO-8601 date strings. Google gets them as given; Samsung
     * reads a date without a UTC offset as UTC. Both null removes the window.
     *
     * @throws InvalidDateException when a date can't be parsed
     */
    public function withGoogleValidityWindow(?string $startIsoDate, ?string $endIsoDate): static
    {
        foreach ([$startIsoDate, $endIsoDate] as $date) {
            if (null !== $date) {
                self::parseDate($date, 'withGoogleValidityWindow()');
            }
        }

        if (null === $startIsoDate && null === $endIsoDate) {
            $this->common->validTimeInterval = null;

            return $this;
        }

        $this->common->validTimeInterval = new TimeInterval(
            null !== $startIsoDate ? new GoogleDateTime($startIsoDate) : null,
            null !== $endIsoDate ? new GoogleDateTime($endIsoDate) : null,
        );

        return $this;
    }

    public function withGoogleReviewStatus(ReviewStatusEnum $status): static
    {
        $this->common->googleReviewStatus = $status;

        return $this;
    }

    public function withGoogleObjectState(StateEnum $state): static
    {
        $this->common->googleObjectState = $state;

        return $this;
    }

    public function withAppLinkData(?AppLinkData $appLinkData): static
    {
        $this->common->appLinkData = $appLinkData;

        return $this;
    }

    /**
     * Links on the Google *object*: only this pass holder sees them. For links every pass of the class shows,
     * use {@see withGoogleClassLinksModuleData()}.
     */
    public function withGoogleLinksModuleData(?LinksModuleData $linksModuleData): static
    {
        $this->common->linksModuleData = $linksModuleData;

        return $this;
    }

    /**
     * Links on the Google *class*: every pass of the class shows them (the class is shared, so keep per-holder
     * links on the object with {@see withGoogleLinksModuleData()}).
     */
    public function withGoogleClassLinksModuleData(?LinksModuleData $linksModuleData): static
    {
        $this->common->googleClassLinksModuleData = $linksModuleData;

        return $this;
    }

    /**
     * Adds a Google message, on the object (default: only this pass holder sees it)
     * or on the class (every pass of the class shows it).
     */
    public function addGoogleMessage(Message $message, bool $onClass = false): static
    {
        if ($onClass) {
            $this->common->googleClassMessages[] = $message;
        } else {
            $this->common->googleObjectMessages[] = $message;
        }

        return $this;
    }

    /**
     * Adds a Google image module, on the object (default) or on the class.
     */
    public function addGoogleImageModule(ImageModuleData $module, bool $onClass = false): static
    {
        if ($onClass) {
            $this->common->googleClassImageModules[] = $module;
        } else {
            $this->common->googleObjectImageModules[] = $module;
        }

        return $this;
    }

    /**
     * Adds a Google text module, on the object (default) or on the class.
     */
    public function addGoogleTextModule(TextModuleData $module, bool $onClass = false): static
    {
        if ($onClass) {
            $this->common->googleClassTextModules[] = $module;
        } else {
            $this->common->googleObjectTextModules[] = $module;
        }

        return $this;
    }

    /**
     * Customizes the layout of the Google pass (card rows, details and list views).
     */
    public function withGoogleClassTemplateInfo(?ClassTemplateInfo $classTemplateInfo): static
    {
        $this->common->googleClassTemplateInfo = $classTemplateInfo;

        return $this;
    }

    /**
     * Configures Google Smart Tap: the value the terminal reads from the object, and the
     * redemption issuers (on the class) allowed to read it. Smart Tap gets enabled on the
     * class when issuers are given, unless $enableSmartTap says otherwise.
     *
     * @param list<string> $redemptionIssuers
     */
    public function withGoogleSmartTap(?string $redemptionValue, array $redemptionIssuers = [], ?bool $enableSmartTap = null): static
    {
        $this->common->googleSmartTapRedemptionValue = $redemptionValue;
        $this->common->googleRedemptionIssuers = $redemptionIssuers;
        $this->common->googleEnableSmartTap = $enableSmartTap ?? ([] !== $redemptionIssuers ? true : null);

        return $this;
    }

    /**
     * Google callback settings (class callbackOptions): Google notifies this URL when a
     * holder saves or deletes a pass of the class.
     */
    public function withGoogleCallbackOptions(?CallbackOptions $callbackOptions): static
    {
        $this->common->googleCallbackOptions = $callbackOptions;

        return $this;
    }

    /**
     * Animated security effect shown on the Google pass (class securityAnimation).
     */
    public function withGoogleSecurityAnimation(?SecurityAnimation $securityAnimation): static
    {
        $this->common->googleSecurityAnimation = $securityAnimation;

        return $this;
    }

    /**
     * Whether the device must be unlocked to show the Google pass (class viewUnlockRequirement).
     */
    public function withGoogleViewUnlockRequirement(?ViewUnlockRequirementEnum $requirement): static
    {
        $this->common->googleViewUnlockRequirement = $requirement;

        return $this;
    }

    /**
     * Rotating (TOTP or uploaded values) barcode on the Google object (object rotatingBarcode).
     */
    public function withGoogleRotatingBarcode(?RotatingBarcode $rotatingBarcode): static
    {
        $this->common->googleRotatingBarcode = $rotatingBarcode;

        return $this;
    }

    /**
     * Restrictions on who can save the Google object (object saveRestrictions), e.g. the
     * SHA-256 of the only email address allowed to save it (normalized as Google documents).
     */
    public function withGoogleSaveRestrictions(?SaveRestrictions $saveRestrictions): static
    {
        $this->common->googleSaveRestrictions = $saveRestrictions;

        return $this;
    }

    /**
     * Banner image shown on the front of the Google pass. Set on the class (when the
     * vertical's class supports it, i.e. not Generic) and on the object.
     */
    public function withGoogleHeroImage(?string $uri): static
    {
        $this->common->googleHeroImageUri = $uri;

        return $this;
    }

    /**
     * Google logo and its wide variant, mapped per vertical: logo/wideLogo (event ticket,
     * transit, generic object), programLogo/wideProgramLogo (loyalty, gift card),
     * titleImage/wideTitleImage (offer) and the carrier airlineLogo/wideAirlineLogo (flight).
     */
    public function withGoogleLogo(?string $uri, ?string $wideUri = null): static
    {
        $this->common->googleLogoUri = $uri;
        $this->common->googleWideLogoUri = $wideUri;

        return $this;
    }

    /**
     * Post-build hook on the Apple pass. Each call adds a hook; hooks run in the order they were added.
     *
     * @param callable(Pass): void $mutator
     */
    public function mutateApple(callable $mutator): static
    {
        $this->common->applePassMutators[] = $mutator;

        return $this;
    }

    /**
     * Main card image (Samsung mainImg), required by Samsung coupons, event tickets and generic cards.
     */
    public function withSamsungMainImage(?string $url): static
    {
        $this->common->samsungMainImage = $url;

        return $this;
    }

    /**
     * Samsung logo (logoImage / providerLogo). Dark and light variants default to $url.
     */
    public function withSamsungLogo(?string $url, ?string $darkUrl = null, ?string $lightUrl = null): static
    {
        $this->common->samsungLogoUrl = $url;
        $this->common->samsungLogoDarkUrl = $darkUrl;
        $this->common->samsungLogoLightUrl = $lightUrl;

        return $this;
    }

    /**
     * Samsung notice text (noticeDesc). Defaults to the Apple pass description.
     */
    public function withSamsungNotice(?string $notice): static
    {
        $this->common->samsungNotice = $notice;

        return $this;
    }

    /**
     * Post-build hook on the Google class/object pair. Runs before required-field validation,
     * so it can also supply fields the builder has no setter for. Each call adds a hook; hooks run
     * in the order they were added.
     *
     * @param callable(GoogleWalletPair): void $mutator
     */
    public function mutateGoogle(callable $mutator): static
    {
        $this->common->googlePairMutators[] = $mutator;

        return $this;
    }

    /**
     * Post-build hook on the Samsung card, before required-field validation. Each call adds a hook;
     * hooks run in the order they were added.
     *
     * @param callable(Card): void $mutator
     */
    public function mutateSamsung(callable $mutator): static
    {
        $this->common->samsungCardMutators[] = $mutator;

        return $this;
    }

    protected function primaryGoogleBarcode(): ?GoogleBarcode
    {
        if (null !== $this->common->googleBarcodeOverride) {
            return $this->common->googleBarcodeOverride;
        }

        return BarcodeMapper::fromFirstAppleBarcode($this->common->appleBarcodes);
    }

    protected function resolvedBackgroundColor(): ?Color
    {
        return $this->common->backgroundColor;
    }

    protected function resolvedGoogleReviewStatus(): ReviewStatusEnum
    {
        $google = $this->context->google;
        if (null === $google) {
            throw new GooglePlatformContextRequiredException('resolvedGoogleReviewStatus() requires a Google context.');
        }

        return $this->common->googleReviewStatus ?? $google->defaultReviewStatus;
    }

    protected function resolvedGoogleObjectState(): StateEnum
    {
        $google = $this->context->google;
        if (null === $google) {
            throw new GooglePlatformContextRequiredException('resolvedGoogleObjectState() requires a Google context.');
        }

        return $this->common->googleObjectState ?? $google->defaultObjectState;
    }

    protected function resolvedGoogleGrouping(): ?GroupingInfo
    {
        if (null === $this->common->groupingIdentifier) {
            return null;
        }

        return new GroupingInfo($this->common->groupingIdentifier, $this->common->groupingSortIndex);
    }

    /**
     * Applies the portable Google options (messages, modules, Smart Tap, callback,
     * security animation, unlock requirement, rotating barcode, save restrictions,
     * hero image) to the
     * vertical's class and object, then the {@see mutateGoogle()} callback.
     */
    protected function finishGooglePair(GoogleWalletPair $pair): GoogleWalletPair
    {
        // Detach the payload from the builder: later builder calls, or another build(), must not change it.
        $pair = DeepCopy::of($pair);
        $class = $pair->issuerClass;
        $object = $pair->passObject;

        $class->messages = self::appendGoogleItems($class->messages, $this->common->googleClassMessages);
        $object->messages = self::appendGoogleItems($object->messages, $this->common->googleObjectMessages);
        $class->imageModulesData = self::appendGoogleItems($class->imageModulesData, $this->common->googleClassImageModules);
        $object->imageModulesData = self::appendGoogleItems($object->imageModulesData, $this->common->googleObjectImageModules);
        $class->textModulesData = self::appendGoogleItems($class->textModulesData, $this->common->googleClassTextModules);
        $object->textModulesData = self::appendGoogleItems($object->textModulesData, $this->common->googleObjectTextModules);

        if (null !== $this->common->googleClassTemplateInfo) {
            $class->classTemplateInfo = $this->common->googleClassTemplateInfo;
        }

        if (null !== $this->common->googleSmartTapRedemptionValue) {
            $object->smartTapRedemptionValue = $this->common->googleSmartTapRedemptionValue;
        }
        if ([] !== $this->common->googleRedemptionIssuers) {
            $class->redemptionIssuers = $this->common->googleRedemptionIssuers;
        }
        if (null !== $this->common->googleEnableSmartTap) {
            $class->enableSmartTap = $this->common->googleEnableSmartTap;
        }

        if (null !== $this->common->googleCallbackOptions) {
            $class->callbackOptions = $this->common->googleCallbackOptions;
        }
        if (null !== $this->common->googleSecurityAnimation) {
            $class->securityAnimation = $this->common->googleSecurityAnimation;
        }
        if (null !== $this->common->googleViewUnlockRequirement) {
            $class->viewUnlockRequirement = $this->common->googleViewUnlockRequirement;
        }
        if (null !== $this->common->googleRotatingBarcode) {
            $object->rotatingBarcode = $this->common->googleRotatingBarcode;
        }
        if (null !== $this->common->googleSaveRestrictions) {
            $object->saveRestrictions = $this->common->googleSaveRestrictions;
        }
        if (null !== $this->common->googleHeroImageUri) {
            // GenericClass has no heroImage: Google only reads it on the generic object.
            if (!$class instanceof GenericClass) {
                $class->heroImage = self::googleImage($this->common->googleHeroImageUri);
            }
            $object->heroImage = self::googleImage($this->common->googleHeroImageUri);
        }

        foreach ($this->common->googlePairMutators as $mutator) {
            $mutator($pair);
        }

        $this->validateGooglePair($pair);

        return $pair;
    }

    /**
     * Checks fields Google requires but the models keep nullable. Verticals override this.
     */
    protected function validateGooglePair(GoogleWalletPair $pair): void
    {
    }

    protected static function requireGoogleField(mixed $value, string $payload, string $field, string $hint): void
    {
        if (null === $value || '' === $value) {
            throw MissingRequiredFieldException::forPlatform('Google Wallet', $payload, $field, $hint);
        }
    }

    protected static function nonEmpty(?string $value): ?string
    {
        return null !== $value && '' !== $value ? $value : null;
    }

    /**
     * IANA name of a date's time zone (e.g. "Europe/Paris"), null without a date or for a bare offset.
     */
    protected static function namedTimeZone(?\DateTimeInterface $date): ?string
    {
        if (null === $date || false === $date->getTimezone()->getLocation()) {
            return null;
        }

        return $date->getTimezone()->getName();
    }

    protected static function googleImage(?string $uri): ?Image
    {
        return null !== $uri ? new Image(new ImageUri($uri)) : null;
    }

    /**
     * @template T
     *
     * @param list<T>|null $current
     * @param list<T>      $added
     *
     * @return list<T>|null
     */
    private static function appendGoogleItems(?array $current, array $added): ?array
    {
        return [] === $added ? $current : [...$current ?? [], ...$added];
    }

    protected function finishApplePass(Pass $pass): Pass
    {
        foreach ($this->common->applePassMutators as $mutator) {
            $mutator($pass);
        }

        return $pass;
    }

    /**
     * Builds the Apple {@see Pass} shell shared by all verticals (structure and type are supplied by the caller).
     *
     * @param list<RelevantDate> $derivedRelevantDates used when no date was added with {@see addAppleRelevantDate()}
     */
    protected function createApplePass(PassTypeEnum $passType, PassStructure $structure, ?SemanticTags $derivedSemantics = null, array $derivedRelevantDates = []): Pass
    {
        $apple = $this->context->apple;
        if (null === $apple) {
            throw new ApplePlatformContextRequiredException('createApplePass() requires an Apple context.');
        }

        [$webServiceURL, $authenticationToken] = $this->resolvedAppleWebService($apple);

        $pass = new Pass(
            description: $apple->description,
            organizationName: $apple->organizationName,
            teamIdentifier: $apple->teamIdentifier,
            passTypeIdentifier: $apple->passTypeIdentifier,
            formatVersion: $apple->formatVersion,
            serialNumber: $apple->serialNumber,
            passType: $passType,
            structure: $structure,
            barcodes: $this->common->appleBarcodes,
            associatedStoreIdentifiers: $this->common->associatedStoreIdentifiers,
            appLaunchURL: $this->common->appLaunchURL,
            webServiceURL: $webServiceURL,
            authenticationToken: $authenticationToken,
            backgroundColor: $this->common->backgroundColor,
            foregroundColor: $this->common->foregroundColor,
            labelColor: $this->common->labelColor,
            groupingIdentifier: $this->common->groupingIdentifier,
            expirationDate: $this->common->appleExpirationDate,
            voided: $this->common->appleVoided,
        );

        $relevantDates = [] !== $this->common->appleRelevantDates ? $this->common->appleRelevantDates : $derivedRelevantDates;
        $pass->relevantDates = [] !== $relevantDates ? $relevantDates : null;
        $pass->relevantDate = $this->common->appleRelevantDate;
        $pass->locations = [] !== $this->common->appleLocations ? $this->common->appleLocations : null;
        $pass->beacons = [] !== $this->common->appleBeacons ? $this->common->appleBeacons : null;
        $pass->maxDistance = $this->common->appleMaxDistance;
        $pass->nfc = $this->common->appleNfc;
        $pass->logoText = $this->common->appleLogoText;
        $pass->sharingProhibited = $this->common->appleSharingProhibited;
        $pass->preferredStyleSchemes = $this->common->applePreferredStyleSchemes;
        $pass->semantics = self::mergeAppleSemantics($this->common->appleBaseSemantics, $derivedSemantics, $this->common->appleSemantics);

        // Detach the payload from the builder (barcodes, locations, structure…): later builder calls, another
        // build() or the Google and Samsung payloads must not change it.
        return $this->finishApplePass(DeepCopy::of($pass));
    }

    /**
     * Merges semantic tags key by key, later layers winning: base (template) < derived (vertical setters) < explicit
     * ({@see withAppleSemantics()}). Returns a new object: the layers are never modified.
     */
    private static function mergeAppleSemantics(?SemanticTags ...$layers): ?SemanticTags
    {
        $merged = null;
        foreach ($layers as $layer) {
            if (null === $layer) {
                continue;
            }

            $merged ??= new SemanticTags();
            foreach (get_object_vars($layer) as $property => $value) {
                if (null !== $value) {
                    $merged->{$property} = $value;
                }
            }
        }

        // Deep copy: nested tags (seats, locations…) must not be shared with the builder state or between builds.
        return null !== $merged ? unserialize(serialize($merged)) : null;
    }

    /**
     * Builder values win over context defaults, field by field. Apple requires both or neither: a URL without a
     * token throws, a token without a URL is ignored (no URL could be generated, e.g. from the CLI with the bundle).
     *
     * @return array{?string, ?string}
     */
    private function resolvedAppleWebService(AppleWalletContext $apple): array
    {
        $url = $this->common->webServiceURL ?? $apple->webServiceURL;
        $token = $this->common->authenticationToken ?? $apple->authenticationToken;

        if (null === $url) {
            return [null, null];
        }
        if (null === $token) {
            throw InvalidAppleWebServiceException::incompletePair();
        }

        self::assertAppleWebServiceUrl($url);
        self::assertAppleAuthenticationToken($token);

        return [$url, $token];
    }

    private static function assertAppleWebServiceUrl(string $url): void
    {
        if (!str_starts_with($url, 'https://')) {
            throw InvalidAppleWebServiceException::insecureUrl($url);
        }
    }

    private static function assertAppleAuthenticationToken(string $token): void
    {
        if (\strlen($token) < 16) {
            throw InvalidAppleWebServiceException::tokenTooShort();
        }
    }

    /**
     * The first Apple barcode, in a format the Samsung card type renders (else a QR code).
     */
    protected function primarySamsungBarcode(CardTypeEnum $cardType): ?SamsungBarcode
    {
        return SamsungBarcodeMapper::fromFirstAppleBarcode($this->common->appleBarcodes, $cardType);
    }

    protected function samsungContext(): SamsungWalletContext
    {
        $samsung = $this->context->samsung;
        if (null === $samsung) {
            throw new SamsungPlatformContextRequiredException('This operation requires a Samsung context.');
        }

        return $samsung;
    }

    /**
     * Context providerName, then Apple organization name, then Google issuer name. Empty when none is available.
     */
    protected function resolvedSamsungProviderName(): string
    {
        $candidates = [
            $this->context->samsung?->providerName,
            $this->context->apple?->organizationName,
            $this->context->google?->issuerName,
        ];
        foreach ($candidates as $candidate) {
            if (null !== $candidate && '' !== $candidate) {
                return $candidate;
            }
        }

        return '';
    }

    protected function resolvedSamsungFontColor(): ?FontColorEnum
    {
        return null !== $this->common->foregroundColor ? FontColorEnum::fromForeground($this->common->foregroundColor) : null;
    }

    protected function resolvedSamsungLogo(?string $fallbackUrl = null): ?SamsungImage
    {
        $url = $this->common->samsungLogoUrl ?? $fallbackUrl;
        if (null === $url) {
            return null;
        }

        return new SamsungImage(
            darkUrl: $this->common->samsungLogoDarkUrl ?? $url,
            lightUrl: $this->common->samsungLogoLightUrl ?? $url,
            url: $url,
        );
    }

    /**
     * Like {@see resolvedSamsungLogo()}, with an empty image when no logo is set: the Samsung models require one,
     * and {@see requireSamsungFields()} rejects it unless mutateSamsung() replaces it.
     */
    protected function resolvedSamsungLogoOrPlaceholder(?string $fallbackUrl = null): SamsungImage
    {
        return $this->resolvedSamsungLogo($fallbackUrl) ?? new SamsungImage('', '', '');
    }

    /**
     * Samsung UTC offset of a local date, e.g. "UTC+09:00"; null without a date.
     */
    protected static function samsungUtcOffset(?\DateTimeInterface $date): ?string
    {
        return null !== $date ? 'UTC' . $date->format('P') : null;
    }

    /**
     * Samsung card state, from the explicit Google object state, then the Apple voided flag and expiration date.
     * Null (no state sent) for an active card.
     */
    protected function resolvedSamsungCardState(): ?CardStateEnum
    {
        if (null !== $this->common->googleObjectState) {
            return match ($this->common->googleObjectState) {
                StateEnum::COMPLETED => CardStateEnum::REDEEMED,
                StateEnum::EXPIRED => CardStateEnum::EXPIRED,
                StateEnum::INACTIVE => CardStateEnum::CANCELED,
                StateEnum::ACTIVE, StateEnum::UNSPECIFIED => null,
            };
        }

        if (true === $this->common->appleVoided) {
            return CardStateEnum::CANCELED;
        }

        $expiration = self::epochMillis($this->common->appleExpirationDate);
        if (null !== $expiration && $expiration <= (int) (microtime(true) * 1000)) {
            return CardStateEnum::EXPIRED;
        }

        return null;
    }

    protected function resolvedSamsungNotice(): ?string
    {
        $notice = $this->common->samsungNotice ?? $this->context->apple->description ?? '';

        return '' !== $notice ? $notice : null;
    }

    protected function resolvedSamsungMainImage(): ?string
    {
        return $this->common->samsungMainImage;
    }

    protected function validityStartMillis(): ?int
    {
        return self::epochMillis($this->common->validTimeInterval?->start?->date);
    }

    protected function validityEndMillis(): ?int
    {
        return self::epochMillis($this->common->validTimeInterval?->end?->date);
    }

    /**
     * A string without a UTC offset is read as UTC, whatever the server's default time zone.
     *
     * @throws InvalidDateException when the date can't be parsed
     */
    protected static function epochMillis(\DateTimeInterface|string|null $date): ?int
    {
        if (null === $date || '' === $date) {
            return null;
        }
        if (\is_string($date)) {
            $date = self::parseDate($date, 'Date');
        }

        return (int) $date->format('Uv');
    }

    /**
     * @throws InvalidDateException
     */
    private static function parseDate(string $date, string $where): \DateTimeImmutable
    {
        try {
            return new \DateTimeImmutable($date, new \DateTimeZone('UTC'));
        } catch (\Exception $e) {
            throw InvalidDateException::unparsable($date, $where, $e);
        }
    }

    /**
     * Lazy Samsung card for {@see BuiltWalletPass}: built (and validated) from a snapshot of the builder
     * the first time the caller asks for it, so later builder calls don't change it.
     *
     * @return (\Closure(): Card)|null
     */
    protected function samsungCardFactory(): ?\Closure
    {
        if (!$this->context->hasSamsung()) {
            return null;
        }

        $snapshot = clone $this;

        return static fn (): Card => $snapshot->buildSamsungCard();
    }

    /**
     * Builds the Samsung {@see Card} envelope shared by all verticals.
     */
    protected function createSamsungCard(CardTypeEnum $type, CardSubTypeEnum $subType, object $attributes): Card
    {
        $samsung = $this->samsungContext();

        $now = (int) (microtime(true) * 1000);

        $card = new Card(
            type: $type,
            subType: $subType,
            data: [
                new CardData(
                    refId: $samsung->refId,
                    createdAt: $now,
                    updatedAt: $now,
                    language: $samsung->language,
                    attributes: $attributes,
                    state: $this->resolvedSamsungCardState(),
                ),
            ],
        );

        return $this->finishSamsungCard($card);
    }

    protected function finishSamsungCard(Card $card): Card
    {
        foreach ($this->common->samsungCardMutators as $mutator) {
            $mutator($card);
        }

        foreach ($card->data as $data) {
            $this->validateSamsungAttributes($data->attributes);
        }

        return $card;
    }

    /**
     * Checks fields Samsung requires but the models keep nullable or default to empty. Verticals override this.
     */
    protected function validateSamsungAttributes(object $attributes): void
    {
    }

    /**
     * @param list<string> $properties attribute properties that must be non-empty; "logoImage" / "providerLogo" also require their dark and light URLs
     */
    protected static function requireSamsungFields(object $attributes, array $properties): void
    {
        $hints = [
            'providerName' => 'Pass providerName to withSamsung(), or configure an Apple organization name or Google issuer name.',
            'appLinkLogo' => 'Pass appLinkLogo, appLinkName and appLinkData to withSamsung().',
            'appLinkName' => 'Pass appLinkLogo, appLinkName and appLinkData to withSamsung().',
            'appLinkData' => 'Pass appLinkLogo, appLinkName and appLinkData to withSamsung().',
            'mainImg' => 'Call withSamsungMainImage().',
            'logoImage' => 'Call withSamsungLogo().',
            'providerLogo' => 'Call withSamsungLogo().',
            'noticeDesc' => 'Call withSamsungNotice() or set an Apple pass description.',
            'estimatedOrActualStartDate' => 'Call withLocalScheduledDepartureDateTime() (flights) or withDepartureDateTime() (transit), or set a validity window start.',
            'departName' => 'Set the origin name (airport name override or IATA code for flights, withRoute() for transit).',
            'arriveName' => 'Set the destination name (airport name override or IATA code for flights, withRoute() for transit).',
            'estimatedOrActualEndDate' => 'Call withArrivalDateTime(), or set a validity window end.',
            'seatClass' => 'Pass a seatClass in withBoardingAndSeatingInfo().',
            'departCode' => 'Set the origin airportIataCode.',
            'arriveCode' => 'Set the destination airportIataCode.',
            'departTerminal' => 'Set the origin terminal (AirportInfo terminal).',
            'vehicleNumber' => 'Set the flight number (and carrier IATA code) of the FlightHeader.',
        ];
        $payload = (new \ReflectionClass($attributes))->getShortName();

        foreach ($properties as $property) {
            $value = $attributes->{$property};
            if ($value instanceof SamsungImage) {
                $value = null !== $value->darkUrl && '' !== $value->darkUrl && null !== $value->lightUrl && '' !== $value->lightUrl ? $value : null;
            }
            if (null === $value || '' === $value || 0 === $value) {
                throw MissingRequiredFieldException::forPlatform('Samsung Wallet', $payload, $property, $hints[$property] ?? 'Set it through the builder or mutateSamsung().');
            }
        }
    }
}
