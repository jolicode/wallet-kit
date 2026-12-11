<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

use Jolicode\WalletKit\Common\Color;

/**
 * @phpstan-import-type PassStructureType from PassStructure
 * @phpstan-import-type BarcodeType from Barcode
 * @phpstan-import-type NfcType from Nfc
 * @phpstan-import-type LocationType from Location
 * @phpstan-import-type BeaconType from Beacon
 * @phpstan-import-type RelevantDateType from RelevantDate
 * @phpstan-import-type SemanticTagsType from SemanticTags
 * @phpstan-import-type UpcomingPassInformationEntryType from UpcomingPassInformationEntry
 * @phpstan-import-type FeaturedActionType from FeaturedAction
 *
 * @phpstan-type PassType array{
 *     formatVersion: int,
 *     passTypeIdentifier: string,
 *     serialNumber: string,
 *     teamIdentifier: string,
 *     organizationName: string,
 *     description: string,
 *     boardingPass?: PassStructureType,
 *     coupon?: PassStructureType,
 *     eventTicket?: PassStructureType,
 *     generic?: PassStructureType,
 *     storeCard?: PassStructureType,
 *     posterGeneric?: PassStructureType,
 *     barcodes?: list<BarcodeType>,
 *     nfc?: NfcType,
 *     webServiceURL?: string,
 *     authenticationToken?: string,
 *     appLaunchURL?: string,
 *     associatedStoreIdentifiers?: list<int>,
 *     backgroundColor?: string,
 *     foregroundColor?: string,
 *     labelColor?: string,
 *     logoText?: string,
 *     suppressStripShine?: bool,
 *     locations?: list<LocationType>,
 *     beacons?: list<BeaconType>,
 *     relevantDate?: string,
 *     relevantDates?: list<RelevantDateType>,
 *     maxDistance?: float,
 *     expirationDate?: string,
 *     voided?: bool,
 *     groupingIdentifier?: string,
 *     sharingProhibited?: bool,
 *     semantics?: SemanticTagsType,
 *     preferredStyleSchemes?: list<string>,
 *     userInfo?: array<string, mixed>,
 *     changeSeatURL?: string,
 *     entertainmentURL?: string,
 *     managementURL?: string,
 *     orderFoodURL?: string,
 *     purchaseAdditionalBaggageURL?: string,
 *     purchaseLoungeAccessURL?: string,
 *     purchaseWifiURL?: string,
 *     registerServiceAnimalURL?: string,
 *     reportLostBagURL?: string,
 *     requestWheelchairURL?: string,
 *     trackBagsURL?: string,
 *     transitProviderEmail?: string,
 *     transitProviderPhoneNumber?: string,
 *     transitProviderWebsiteURL?: string,
 *     upgradeURL?: string,
 *     auxiliaryStoreIdentifiers?: list<int>,
 *     eventLogoText?: string,
 *     footerBackgroundColor?: string,
 *     suppressHeaderDarkening?: bool,
 *     useAutomaticColors?: bool,
 *     accessibilityURL?: string,
 *     addOnURL?: string,
 *     bagPolicyURL?: string,
 *     contactVenueEmail?: string,
 *     contactVenuePhoneNumber?: string,
 *     contactVenueWebsite?: string,
 *     directionsInformationURL?: string,
 *     merchandiseURL?: string,
 *     parkingInformationURL?: string,
 *     purchaseParkingURL?: string,
 *     sellURL?: string,
 *     transferURL?: string,
 *     transitInformationURL?: string,
 *     upcomingPassInformation?: list<UpcomingPassInformationEntryType>,
 *     stripColor?: string,
 *     logoSymbolName?: string,
 *     featuredActions?: list<FeaturedActionType>,
 * }
 */
class Pass
{
    /**
     * @param Barcode[]                           $barcodes
     * @param list<int>                           $associatedStoreIdentifiers
     * @param Location[]|null                     $locations
     * @param Beacon[]|null                       $beacons
     * @param RelevantDate[]|null                 $relevantDates
     * @param string[]|null                       $preferredStyleSchemes
     * @param array<string, mixed>|null           $userInfo
     * @param list<int>|null                      $auxiliaryStoreIdentifiers
     * @param UpcomingPassInformationEntry[]|null $upcomingPassInformation
     * @param FeaturedAction[]|null               $featuredActions
     */
    public function __construct(
        // -- Required --
        public string $description,
        public string $organizationName,
        public string $teamIdentifier,
        public string $passTypeIdentifier,
        public int $formatVersion,
        public string $serialNumber,
        public PassTypeEnum $passType,
        public PassStructure $structure,

        // -- Barcodes --
        public array $barcodes = [],

        // -- Associated apps --
        public array $associatedStoreIdentifiers = [],
        public ?string $appLaunchURL = null,

        // -- Web service --
        public ?string $webServiceURL = null,
        public ?string $authenticationToken = null,

        // -- NFC --
        public ?Nfc $nfc = null,

        // -- Visual appearance --
        public ?Color $backgroundColor = null,
        public ?Color $foregroundColor = null,
        public ?Color $labelColor = null,
        public ?string $logoText = null,
        public ?bool $suppressStripShine = null,

        // -- Relevance --
        public ?array $locations = null,
        public ?array $beacons = null,
        public ?string $relevantDate = null,
        public ?array $relevantDates = null,
        public ?float $maxDistance = null,

        // -- Expiration --
        public ?string $expirationDate = null,
        public ?bool $voided = null,

        // -- Grouping --
        public ?string $groupingIdentifier = null,

        // -- Sharing --
        public ?bool $sharingProhibited = null,

        // -- Semantic tags --
        public ?SemanticTags $semantics = null,

        // -- Style schemes (iOS 26+) --
        public ?array $preferredStyleSchemes = null,

        // -- Developer payload --
        public ?array $userInfo = null,

        // -- Service URLs and transit provider contact (top-level keys, iOS 26+) --
        public ?string $changeSeatURL = null,
        public ?string $entertainmentURL = null,
        public ?string $managementURL = null,
        public ?string $orderFoodURL = null,
        public ?string $purchaseAdditionalBaggageURL = null,
        public ?string $purchaseLoungeAccessURL = null,
        public ?string $purchaseWifiURL = null,
        public ?string $registerServiceAnimalURL = null,
        public ?string $reportLostBagURL = null,
        public ?string $requestWheelchairURL = null,
        public ?string $trackBagsURL = null,
        public ?string $transitProviderEmail = null,
        public ?string $transitProviderPhoneNumber = null,
        public ?string $transitProviderWebsiteURL = null,
        public ?string $upgradeURL = null,

        // -- Poster event tickets (iOS 18+) --
        public ?array $auxiliaryStoreIdentifiers = null,
        public ?string $eventLogoText = null,
        public ?Color $footerBackgroundColor = null,
        public ?bool $suppressHeaderDarkening = null,
        public ?bool $useAutomaticColors = null,
        public ?string $accessibilityURL = null,
        public ?string $addOnURL = null,
        public ?string $bagPolicyURL = null,
        public ?string $contactVenueEmail = null,
        public ?string $contactVenuePhoneNumber = null,
        public ?string $contactVenueWebsite = null,
        public ?string $directionsInformationURL = null,
        public ?string $merchandiseURL = null,
        public ?string $parkingInformationURL = null,
        public ?string $purchaseParkingURL = null,
        public ?string $sellURL = null,
        public ?string $transferURL = null,
        public ?string $transitInformationURL = null,

        // -- Upcoming pass information (iOS 26+) --
        public ?array $upcomingPassInformation = null,

        // -- Pass Designer additions (iOS 27+) --
        public ?Color $stripColor = null,
        public ?string $logoSymbolName = null,
        public ?array $featuredActions = null,
    ) {
    }
}
