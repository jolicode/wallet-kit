<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\Beacon;
use Jolicode\WalletKit\Pass\Apple\Model\FeaturedAction;
use Jolicode\WalletKit\Pass\Apple\Model\Location;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformationEntry;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type PassType from Pass
 */
class PassNormalizer implements NormalizerInterface, NormalizerAwareInterface, DenormalizerInterface, DenormalizerAwareInterface
{
    use AppleDenormalizerTrait;
    use NormalizerAwareTrait;

    private const array PLAIN_STRING_KEYS = [
        'changeSeatURL',
        'entertainmentURL',
        'managementURL',
        'orderFoodURL',
        'purchaseAdditionalBaggageURL',
        'purchaseLoungeAccessURL',
        'purchaseWifiURL',
        'registerServiceAnimalURL',
        'reportLostBagURL',
        'requestWheelchairURL',
        'trackBagsURL',
        'transitProviderEmail',
        'transitProviderPhoneNumber',
        'transitProviderWebsiteURL',
        'upgradeURL',
        'eventLogoText',
        'accessibilityURL',
        'addOnURL',
        'bagPolicyURL',
        'contactVenueEmail',
        'contactVenuePhoneNumber',
        'contactVenueWebsite',
        'directionsInformationURL',
        'merchandiseURL',
        'parkingInformationURL',
        'purchaseParkingURL',
        'sellURL',
        'transferURL',
        'transitInformationURL',
    ];

    /**
     * @param Pass                 $object
     * @param array<string, mixed> $context
     *
     * @return PassType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'formatVersion' => $object->formatVersion,
            'passTypeIdentifier' => $object->passTypeIdentifier,
            'serialNumber' => $object->serialNumber,
            'teamIdentifier' => $object->teamIdentifier,
            'organizationName' => $object->organizationName,
            'description' => $object->description,
        ];

        $data[$object->passType->value] = $this->normalizer->normalize($object->structure, $format, $context);

        if ([] !== $object->barcodes) {
            $barcodes = [];
            foreach ($object->barcodes as $barcode) {
                $barcodes[] = $this->normalizer->normalize($barcode, $format, $context);
            }
            $data['barcodes'] = $barcodes;
        }

        if (null !== $object->nfc) {
            $data['nfc'] = $this->normalizer->normalize($object->nfc, $format, $context);
        }

        if (null !== $object->webServiceURL) {
            $data['webServiceURL'] = $object->webServiceURL;
        }

        if (null !== $object->authenticationToken) {
            $data['authenticationToken'] = $object->authenticationToken;
        }

        if (null !== $object->appLaunchURL) {
            $data['appLaunchURL'] = $object->appLaunchURL;
        }

        if ([] !== $object->associatedStoreIdentifiers) {
            $data['associatedStoreIdentifiers'] = $object->associatedStoreIdentifiers;
        }

        if (null !== $object->backgroundColor) {
            $data['backgroundColor'] = $object->backgroundColor->rgb();
        }

        if (null !== $object->foregroundColor) {
            $data['foregroundColor'] = $object->foregroundColor->rgb();
        }

        if (null !== $object->labelColor) {
            $data['labelColor'] = $object->labelColor->rgb();
        }

        if (null !== $object->logoText) {
            $data['logoText'] = $object->logoText;
        }

        if (null !== $object->suppressStripShine) {
            $data['suppressStripShine'] = $object->suppressStripShine;
        }

        if (null !== $object->locations) {
            $locations = [];
            foreach ($object->locations as $location) {
                $locations[] = $this->normalizer->normalize($location, $format, $context);
            }
            $data['locations'] = $locations;
        }

        if (null !== $object->beacons) {
            $beacons = [];
            foreach ($object->beacons as $beacon) {
                $beacons[] = $this->normalizer->normalize($beacon, $format, $context);
            }
            $data['beacons'] = $beacons;
        }

        if (null !== $object->relevantDate) {
            $data['relevantDate'] = $object->relevantDate;
        }

        if (null !== $object->relevantDates) {
            $relevantDates = [];
            foreach ($object->relevantDates as $relevantDate) {
                $relevantDates[] = $this->normalizer->normalize($relevantDate, $format, $context);
            }
            $data['relevantDates'] = $relevantDates;
        }

        if (null !== $object->maxDistance) {
            $data['maxDistance'] = $object->maxDistance;
        }

        if (null !== $object->expirationDate) {
            $data['expirationDate'] = $object->expirationDate;
        }

        if (null !== $object->voided) {
            $data['voided'] = $object->voided;
        }

        if (null !== $object->groupingIdentifier) {
            $data['groupingIdentifier'] = $object->groupingIdentifier;
        }

        if (null !== $object->sharingProhibited) {
            $data['sharingProhibited'] = $object->sharingProhibited;
        }

        if (null !== $object->semantics) {
            $data['semantics'] = $this->normalizer->normalize($object->semantics, $format, $context);
        }

        if (null !== $object->preferredStyleSchemes) {
            $data['preferredStyleSchemes'] = $object->preferredStyleSchemes;
        }

        // An empty PHP array would encode as a JSON array ("[]"), not the intended empty dictionary.
        if (null !== $object->userInfo && [] !== $object->userInfo) {
            $data['userInfo'] = $object->userInfo;
        }

        foreach (self::PLAIN_STRING_KEYS as $key) {
            if (null !== $object->{$key}) {
                $data[$key] = $object->{$key};
            }
        }

        if (null !== $object->auxiliaryStoreIdentifiers) {
            $data['auxiliaryStoreIdentifiers'] = $object->auxiliaryStoreIdentifiers;
        }

        if (null !== $object->footerBackgroundColor) {
            $data['footerBackgroundColor'] = $object->footerBackgroundColor->rgb();
        }

        if (null !== $object->suppressHeaderDarkening) {
            $data['suppressHeaderDarkening'] = $object->suppressHeaderDarkening;
        }

        if (null !== $object->useAutomaticColors) {
            $data['useAutomaticColors'] = $object->useAutomaticColors;
        }

        if (null !== $object->upcomingPassInformation) {
            $entries = [];
            foreach ($object->upcomingPassInformation as $entry) {
                $entries[] = $this->normalizer->normalize($entry, $format, $context);
            }
            $data['upcomingPassInformation'] = $entries;
        }

        if (null !== $object->stripColor) {
            $data['stripColor'] = $object->stripColor->rgb();
        }

        if (null !== $object->logoSymbolName) {
            $data['logoSymbolName'] = $object->logoSymbolName;
        }

        if (null !== $object->featuredActions) {
            $actions = [];
            foreach ($object->featuredActions as $action) {
                $actions[] = $this->normalizer->normalize($action, $format, $context);
            }
            $data['featuredActions'] = $actions;
        }

        return $data;
    }

    /**
     * Reads a pass.json: the style key (generic, storeCard, …) becomes the pass type and
     * structure, and a lone legacy "barcode" dictionary is used when "barcodes" is absent.
     *
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): Pass
    {
        if (!\is_array($data)) {
            throw new InvalidPayloadException(\sprintf('Apple Wallet pass data must be a dictionary, %s given.', get_debug_type($data)));
        }

        $styles = array_values(array_filter(PassTypeEnum::cases(), static fn (PassTypeEnum $style): bool => \array_key_exists($style->value, $data)));
        if (1 !== \count($styles)) {
            throw new InvalidPayloadException(\sprintf('An Apple Wallet pass needs exactly one style key (%s), %s found.', implode(', ', array_map(static fn (PassTypeEnum $style): string => $style->value, PassTypeEnum::cases())), [] === $styles ? 'none' : implode(' and ', array_map(static fn (PassTypeEnum $style): string => $style->value, $styles))));
        }

        $data['passType'] = $styles[0]->value;
        // A style without fields is an empty dictionary, decoded by json_decode() as an empty list.
        $data['structure'] = $data[$styles[0]->value] ?: [];

        if (!\array_key_exists('barcodes', $data) && \array_key_exists('barcode', $data) && \is_array($data['barcode'])) {
            $data['barcodes'] = [$data['barcode']];
        }

        return $this->denormalizeModel($data, Pass::class, $format, $context);
    }

    protected function denormalizationListTypes(): array
    {
        return [
            'barcodes' => Barcode::class,
            'locations' => Location::class,
            'beacons' => Beacon::class,
            'relevantDates' => RelevantDate::class,
            'upcomingPassInformation' => UpcomingPassInformationEntry::class,
            'featuredActions' => FeaturedAction::class,
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Pass;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [Pass::class => true];
    }
}
