<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner\Internal;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\EventTicket\EventTicketWalletBuilder;
use Jolicode\WalletKit\Builder\Flight\FlightWalletBuilder;
use Jolicode\WalletKit\Builder\Generic\GenericWalletBuilder;
use Jolicode\WalletKit\Builder\GiftCard\GiftCardWalletBuilder;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\Internal\LocalizedStringHelper;
use Jolicode\WalletKit\Builder\Loyalty\LoyaltyWalletBuilder;
use Jolicode\WalletKit\Builder\PassDesigner\ImageUrlResolverInterface;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerTemplate;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerVerticalEnum;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Exception\InvalidPassDesignerTemplateException;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightCarrier;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPoints;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPointsBalance;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowOneItem;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowThreeItems;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowTwoItems;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardTemplateOverride;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldReference;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldSelector;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TemplateItem;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum as GoogleTransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\DateStyleEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\NumberStyleEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\CurrencyAmount;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\PersonNameComponents;
use Jolicode\WalletKit\Pass\Apple\Model\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;

/**
 * Fills a vertical builder from a Pass Designer template.
 *
 * @internal
 */
final class TemplateBuilderMapper
{
    /** Pass properties the builder fills (from the context or from the template through setters); the others are copied from the template. */
    private const array BUILDER_MANAGED_PROPERTIES = [
        'description', 'organizationName', 'teamIdentifier', 'passTypeIdentifier', 'formatVersion', 'serialNumber',
        'webServiceURL', 'authenticationToken', 'barcodes', 'associatedStoreIdentifiers', 'appLaunchURL',
        'backgroundColor', 'foregroundColor', 'labelColor', 'groupingIdentifier', 'expirationDate', 'voided',
        'relevantDates', 'locations', 'maxDistance', 'semantics', 'relevantDate', 'beacons', 'nfc', 'logoText',
        'sharingProhibited', 'preferredStyleSchemes',
    ];

    /** Google Wallet shows at most 10 text modules per object. */
    private const int GOOGLE_MAX_TEXT_MODULES = 10;

    private readonly Pass $pass;

    /** @var array<string, string|null> image name => resolved URL */
    private array $urls = [];

    /**
     * Key of the only field of the structure a generic builder holds until withPassStructure() replaces it: while it
     * is there, the template's structure wins. A key, not an object identity: the builder copies its payloads.
     */
    private const string STRUCTURE_PLACEHOLDER_KEY = "\0walletkit.passDesignerTemplateStructure";

    /**
     * @param array<string, string> $strings pass.strings entries of the locale shown on Google and Samsung
     */
    public function __construct(
        private readonly PassDesignerTemplate $template,
        private readonly ?ImageUrlResolverInterface $resolver,
        private readonly array $strings,
    ) {
        $this->pass = $template->pass();
    }

    public function map(WalletPlatformContext $context, PassDesignerVerticalEnum $vertical): AbstractWalletBuilder
    {
        $consumed = [];
        $builder = match ($vertical) {
            PassDesignerVerticalEnum::GENERIC => $this->generic($context, $consumed),
            PassDesignerVerticalEnum::LOYALTY => $this->loyalty($context),
            PassDesignerVerticalEnum::GIFT_CARD => $this->giftCard($context),
            PassDesignerVerticalEnum::OFFER => $this->offer($context, $consumed),
            PassDesignerVerticalEnum::EVENT_TICKET => $this->eventTicket($context, $consumed),
            PassDesignerVerticalEnum::FLIGHT => $this->flight($context),
            PassDesignerVerticalEnum::TRANSIT => $this->transit($context, $consumed),
        };

        $this->applyCommon($builder, $consumed);

        return $builder;
    }

    /**
     * @param list<string> $consumed field keys already shown elsewhere on the Google card
     */
    private function generic(WalletPlatformContext $context, array &$consumed): GenericWalletBuilder
    {
        $builder = WalletPass::generic($context)
            ->withPassStructure(new PassStructure(primaryFields: [new Field(key: self::STRUCTURE_PLACEHOLDER_KEY, value: '')]))
            ->withGoogleCardTitle($this->brandName());

        $title = $this->pass->structure->primaryFields[0] ?? null;
        if (null !== $title) {
            $consumed[] = $title->key;
            $builder->withGoogleHeader($this->fieldText($title));
            $subheader = $this->text($title->label);
            if (null !== $subheader) {
                $builder->mutateGoogle(static function (GoogleWalletPair $pair) use ($subheader): void {
                    if ($pair->passObject instanceof GenericObject) {
                        $pair->passObject->subheader ??= LocalizedStringHelper::en($subheader);
                    }
                });
            }
        }

        return $builder;
    }

    private function loyalty(WalletPlatformContext $context): LoyaltyWalletBuilder
    {
        $semantics = $this->pass->semantics;
        $builder = WalletPass::loyalty($context, $semantics->membershipProgramName ?? $this->brandName());

        if (null !== $semantics?->membershipProgramNumber) {
            $builder->withAccount(null, $semantics->membershipProgramNumber);
        }

        $balance = self::money($semantics?->balance);
        if (null !== $balance) {
            $builder->withLoyaltyPoints(new LoyaltyPoints(label: 'Balance', balance: new LoyaltyPointsBalance(money: $balance)));
        }

        return $builder;
    }

    private function giftCard(WalletPlatformContext $context): GiftCardWalletBuilder
    {
        $cardNumber = $this->pass->semantics->membershipProgramNumber ?? $this->barcodeMessage();
        if (null === $cardNumber || '' === $cardNumber) {
            throw new InvalidPassDesignerTemplateException('A gift card needs a card number: set the membershipProgramNumber semantic tag or a barcode (withBarcodeMessage()).');
        }

        $builder = WalletPass::giftCard($context, $cardNumber);
        $builder->withBalance(self::money($this->pass->semantics?->balance));

        return $builder;
    }

    /**
     * @param list<string> $consumed
     */
    private function offer(WalletPlatformContext $context, array &$consumed): AbstractWalletBuilder
    {
        $titleField = $this->pass->structure->primaryFields[0] ?? null;
        if (null !== $titleField) {
            $consumed[] = $titleField->key;
        }

        $builder = WalletPass::offer($context, null !== $titleField ? $this->fieldText($titleField) : $this->localized($this->pass->description), $this->brandName(), RedemptionChannelEnum::BOTH);
        $builder->withDetails($this->backText());

        return $builder;
    }

    /**
     * @param list<string> $consumed
     */
    private function eventTicket(WalletPlatformContext $context, array &$consumed): EventTicketWalletBuilder
    {
        $semantics = $this->pass->semantics;
        $eventName = $semantics?->eventName;
        if (null === $eventName && null !== ($titleField = $this->pass->structure->primaryFields[0] ?? null)) {
            $consumed[] = $titleField->key;
            $eventName = $this->fieldText($titleField);
        }

        // Samsung requires a reservation number: the barcode gives one even without semantic tags.
        $builder = WalletPass::eventTicket($context, $eventName ?? $this->localized($this->pass->description))
            ->withTicketNumber($this->barcodeMessage());
        if (null === $semantics) {
            return $builder;
        }

        $builder
            ->withTicketHolderName($semantics->attendeeName)
            ->withTicketType($semantics->admissionLevel)
            ->withVenue($semantics->venueName, $semantics->venueRegionName)
            ->withEventDateTime(self::date($semantics->eventStartDate, 'eventStartDate'), self::date($semantics->eventEndDate, 'eventEndDate'), self::date($semantics->venueDoorsOpenDate, 'venueDoorsOpenDate'));

        $seat = $semantics->seats[0] ?? null;
        if (null !== $seat) {
            $builder->withSeat($seat->seatNumber, $seat->seatRow, $seat->seatSection, $semantics->venueEntranceGate);
        }

        return $builder;
    }

    private function flight(WalletPlatformContext $context): FlightWalletBuilder
    {
        $s = $this->pass->semantics ?? new SemanticTags();
        $passenger = self::personName($s->passengerName) ?? '';

        $missing = array_keys(array_filter([
            'airlineCode' => $s->airlineCode,
            'flightNumber' => $s->flightNumber,
            'departureAirportCode' => $s->departureAirportCode,
            'destinationAirportCode' => $s->destinationAirportCode,
            'passengerName' => '' === $passenger ? null : $passenger,
        ], static fn (mixed $value): bool => null === $value));
        if ([] !== $missing) {
            throw new InvalidPassDesignerTemplateException(\sprintf('A flight needs the %s semantic tag(s) of the boarding pass. Add them in Pass Designer, or map the template with "as: PassDesignerVerticalEnum::TRANSIT".', implode(', ', $missing)));
        }

        $builder = WalletPass::flight(
            $context,
            $passenger,
            new ReservationInfo(confirmationCode: $s->confirmationNumber),
            new FlightHeader(carrier: new FlightCarrier(carrierIataCode: $s->airlineCode), flightNumber: (string) $s->flightNumber),
            new AirportInfo(airportIataCode: $s->departureAirportCode, terminal: $s->departureTerminal, gate: $s->departureGate),
            new AirportInfo(airportIataCode: $s->destinationAirportCode, terminal: $s->destinationTerminal, gate: $s->destinationGate),
        );

        $builder
            ->withLocalScheduledDepartureDateTime(self::date($s->currentDepartureDate ?? $s->originalDepartureDate, 'departure date', $s->departureLocationTimeZone))
            ->withArrivalDateTime(self::date($s->currentArrivalDate ?? $s->originalArrivalDate, 'arrival date', $s->destinationLocationTimeZone))
            ->withBoardingDateTime(self::date($s->currentBoardingDate ?? $s->originalBoardingDate, 'boarding date', $s->departureLocationTimeZone));

        // Google and Samsung need the departure: say which pass.json tag or builder setter provides it.
        $hint = 'Set the originalDepartureDate (or currentDepartureDate) semantic tag in pass.json, or call withLocalScheduledDepartureDateTime() on the builder.';
        $builder
            ->mutateGoogle(static function (GoogleWalletPair $pair) use ($hint): void {
                if ($pair->issuerClass instanceof FlightClass && null === $pair->issuerClass->localScheduledDepartureDateTime) {
                    throw new InvalidPassDesignerTemplateException('The template has no departure date for Google Wallet. ' . $hint);
                }
            })
            ->mutateSamsung(static function (Card $card) use ($hint): void {
                foreach ($card->data as $data) {
                    if ($data->attributes instanceof BoardingPassAttributes && null === $data->attributes->estimatedOrActualStartDate) {
                        throw new InvalidPassDesignerTemplateException('The template has no departure date for Samsung Wallet. ' . $hint);
                    }
                }
            });

        $seat = $s->seats[0] ?? null;
        if (null !== $seat || null !== $s->boardingGroup || null !== $s->boardingSequenceNumber) {
            $builder->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(
                boardingGroup: $s->boardingGroup ?? $s->boardingZone,
                seatNumber: $seat?->seatNumber,
                seatClass: $s->ticketFareClass ?? $seat?->seatType,
                sequenceNumber: $s->boardingSequenceNumber,
            ));
        }

        return $builder;
    }

    /**
     * @param list<string> $consumed
     */
    private function transit(WalletPlatformContext $context, array &$consumed): AbstractWalletBuilder
    {
        $s = $this->pass->semantics ?? new SemanticTags();
        $type = match ($this->pass->structure->transitType) {
            TransitTypeEnum::TRAIN => GoogleTransitTypeEnum::RAIL,
            TransitTypeEnum::BUS => GoogleTransitTypeEnum::BUS,
            TransitTypeEnum::BOAT => GoogleTransitTypeEnum::FERRY,
            default => GoogleTransitTypeEnum::OTHER,
        };

        // Boarding passes conventionally show the origin and destination as their two primary fields.
        $primary = $this->pass->structure->primaryFields;
        $origin = $s->departureStationName ?? $s->departureCityName ?? $s->departureAirportCode ?? $s->departureLocationDescription;
        $destination = $s->destinationStationName ?? $s->destinationCityName ?? $s->destinationAirportCode ?? $s->destinationLocationDescription;
        if (null === $origin && null !== ($primary[0] ?? null)) {
            $origin = $this->fieldText($primary[0]);
            $consumed[] = $primary[0]->key;
        }
        if (null === $destination && null !== ($primary[1] ?? null)) {
            $destination = $this->fieldText($primary[1]);
            $consumed[] = $primary[1]->key;
        }

        $builder = WalletPass::transit($context, $type, TripTypeEnum::ONE_WAY)
            ->withTitle($this->localized($this->pass->description))
            ->withTicketNumber($s->confirmationNumber ?? $this->barcodeMessage())
            ->withRoute($origin, $destination)
            ->withSeatNumber(($s->seats[0] ?? null)?->seatNumber)
            ->withDepartureDateTime(self::date($s->currentDepartureDate ?? $s->originalDepartureDate, 'departure date', $s->departureLocationTimeZone))
            ->withArrivalDateTime(self::date($s->currentArrivalDate ?? $s->originalArrivalDate, 'arrival date', $s->destinationLocationTimeZone))
            ->withBoardingDateTime(self::date($s->currentBoardingDate ?? $s->originalBoardingDate, 'boarding date', $s->departureLocationTimeZone))
            ->withPassengerName(self::personName($s->passengerName), $s->passengerName);

        // Samsung boarding passes need a seat and a reservation number: say where they come from.
        $builder->mutateSamsung(static function (Card $card): void {
            foreach ($card->data as $data) {
                $attributes = $data->attributes;
                if (!$attributes instanceof BoardingPassAttributes) {
                    continue;
                }
                if ('' === $attributes->seatNumber) {
                    throw new InvalidPassDesignerTemplateException('Samsung Wallet needs a seat number: set the seats semantic tag in pass.json, or call withSeatNumber() on the builder (e.g. "Free" for unreserved seating).');
                }
                if ('' === $attributes->reservationNumber) {
                    throw new InvalidPassDesignerTemplateException('Samsung Wallet needs a reservation number: set the confirmationNumber semantic tag or a barcode in pass.json, or call withTicketNumber() on the builder.');
                }
            }
        });

        $carriage = $s->carNumber;
        $platform = $s->departurePlatform;
        if (null !== $carriage || null !== $platform) {
            // The builder fills the ticket leg (route, times, seat) when Google accepts it: complete that leg with the
            // carriage and platform, but never create one, since a leg holding only them would be rejected.
            $builder->mutateGoogle(static function (GoogleWalletPair $pair) use ($carriage, $platform): void {
                if (!$pair->passObject instanceof TransitObject || null !== $pair->passObject->ticketLegs || null === $pair->passObject->ticketLeg) {
                    return;
                }
                $leg = $pair->passObject->ticketLeg;
                $leg->carriage ??= $carriage;
                $leg->platform ??= $platform;
            });
        }

        return $builder;
    }

    private static function personName(?PersonNameComponents $name): ?string
    {
        if (null === $name) {
            return null;
        }

        $full = trim(implode(' ', array_filter([$name->givenName, $name->familyName], static fn (?string $part): bool => null !== $part && '' !== $part)));

        return '' !== $full ? $full : null;
    }

    /**
     * The first barcode's message, which identifies the ticket or card when nothing more specific does.
     */
    private function barcodeMessage(): ?string
    {
        $message = $this->pass->barcodes[0]->message ?? null;

        return null !== $message && '' !== $message ? $message : null;
    }

    /**
     * Settings shared by every vertical: barcodes, colors, dates, images, text modules and the Apple overlay.
     *
     * @param list<string> $consumed
     */
    private function applyCommon(AbstractWalletBuilder $builder, array $consumed): void
    {
        $pass = $this->pass;

        foreach ($pass->barcodes as $barcode) {
            $builder->addAppleBarcode($barcode);
        }
        foreach ($pass->relevantDates ?? [] as $relevantDate) {
            $builder->addAppleRelevantDate($relevantDate);
        }
        foreach ($pass->locations ?? [] as $location) {
            $builder->addAppleLocation($location);
        }
        foreach ($pass->beacons ?? [] as $beacon) {
            $builder->addAppleBeacon($beacon);
        }

        $builder
            ->withBackgroundColor($pass->backgroundColor)
            ->withForegroundColor($pass->foregroundColor)
            ->withLabelColor($pass->labelColor)
            ->withGrouping($pass->groupingIdentifier)
            ->withAppleAppLaunchUrl($pass->appLaunchURL)
            ->withAppleAssociatedStoreIdentifiers($pass->associatedStoreIdentifiers)
            ->withAppleExpiration($pass->expirationDate, $pass->voided)
            ->withAppleMaxDistance($pass->maxDistance)
            ->withAppleRelevantDate($pass->relevantDate)
            ->withAppleNfc($pass->nfc)
            ->withAppleLogoText($pass->logoText)
            ->withAppleSharingProhibited($pass->sharingProhibited)
            ->withApplePreferredStyleSchemes($pass->preferredStyleSchemes)
            // The template's tags are the base layer: what vertical setters derive and withAppleSemantics() win.
            ->withAppleBaseSemantics($pass->semantics);

        $temporaryDirectory = $this->template->temporaryDirectory();
        if (null !== $temporaryDirectory) {
            $builder->retainResource($temporaryDirectory);
        }

        if (null !== $pass->expirationDate) {
            $builder->withGoogleValidityWindow(null, $pass->expirationDate);
        }
        if (true === $pass->voided) {
            $builder->withGoogleObjectState(StateEnum::INACTIVE);
        }

        $this->applyImages($builder);
        $this->applyTexts($builder, $consumed);
        $this->applyLocalizedKeys($builder);

        // The Apple pass is the template: its style, fields and Apple-only keys replace what the vertical builds,
        // except a structure given explicitly with withPassStructure() on a generic builder (one that no longer holds
        // the placeholder set by generic()).
        $template = $this->template;
        $keepBuiltStructure = $builder instanceof GenericWalletBuilder;
        $builder->mutateApple(static function (Pass $built) use ($template, $keepBuiltStructure): void {
            $keepStructure = $keepBuiltStructure && self::STRUCTURE_PLACEHOLDER_KEY !== ($built->structure->primaryFields[0]->key ?? null);
            // pass() returns a fresh copy: builds must not share (and leak changes through) the template's objects.
            foreach (get_object_vars($template->pass()) as $property => $value) {
                if (\in_array($property, self::BUILDER_MANAGED_PROPERTIES, true) || ($keepStructure && 'structure' === $property)) {
                    continue;
                }
                $built->{$property} = $value;
            }
        });
    }

    /**
     * Apple Wallet localizes the organization name and the barcode caption through pass.strings itself; Google and
     * Samsung get them translated. The organization name may reach them through the context ({@see PassDesignerTemplate::appleContext()}).
     */
    private function applyLocalizedKeys(AbstractWalletBuilder $builder): void
    {
        $organization = $this->pass->organizationName;
        $organizationText = $this->localized($organization);
        $caption = $this->pass->barcodes[0]->altText ?? null;
        $captionText = null !== $caption ? $this->localized($caption) : null;

        if ($organizationText !== $organization || $captionText !== $caption) {
            $builder->mutateGoogle(static function (GoogleWalletPair $pair) use ($organization, $organizationText, $caption, $captionText): void {
                if ('' !== $organization && property_exists($pair->issuerClass, 'issuerName') && $pair->issuerClass->issuerName === $organization) {
                    $pair->issuerClass->issuerName = $organizationText;
                }
                $barcode = $pair->passObject->barcode;
                if (null !== $caption && null !== $barcode && $barcode->alternateText === $caption) {
                    $barcode->alternateText = $captionText;
                }
            });
        }

        if ('' !== $organization && $organizationText !== $organization) {
            $builder->mutateSamsung(static function (Card $card) use ($organization, $organizationText): void {
                foreach ($card->data as $data) {
                    if (property_exists($data->attributes, 'providerName') && $data->attributes->providerName === $organization) {
                        $data->attributes->providerName = $organizationText;
                    }
                }
            });
        }
    }

    private function applyImages(AbstractWalletBuilder $builder): void
    {
        $logo = $this->url(ApplePassImageEnum::LOGO) ?? $this->url(ApplePassImageEnum::PRIMARY_LOGO) ?? $this->url(ApplePassImageEnum::ICON);
        $hero = $this->url(ApplePassImageEnum::STRIP) ?? $this->url(ApplePassImageEnum::ARTWORK) ?? $this->url(ApplePassImageEnum::BACKGROUND);

        if (null !== $logo) {
            $builder->withGoogleLogo($logo)->withSamsungLogo($logo, $logo, $logo);
        }
        if (null !== $hero) {
            $builder->withGoogleHeroImage($hero);
        }

        // Samsung requires a main image on coupons, event tickets and generic cards: the logo beats none.
        $main = $hero ?? $this->url(ApplePassImageEnum::THUMBNAIL) ?? $logo;
        if (null !== $main) {
            $builder->withSamsungMainImage($main);
        }
    }

    /**
     * Front fields become Google text modules laid out in card rows, back fields more text modules
     * (shown in the details) and the Samsung notice.
     *
     * @param list<string> $consumed
     */
    private function applyTexts(AbstractWalletBuilder $builder, array $consumed): void
    {
        $s = $this->pass->structure;
        $front = array_values(array_filter([...$s->headerFields, ...$s->primaryFields, ...$s->secondaryFields, ...$s->auxiliaryFields, ...$s->footerFields], static fn (Field $field): bool => !\in_array($field->key, $consumed, true)));
        $back = [...$s->backFields, ...$s->additionalInfoFields];

        $ids = [];
        $rowFields = [];
        foreach ([...$front, ...$back] as $i => $field) {
            if (\count($ids) >= self::GOOGLE_MAX_TEXT_MODULES) {
                break;
            }

            $id = self::moduleId($field->key, $ids);
            $ids[] = $id;
            $builder->addGoogleTextModule(new TextModuleData(header: $this->text($field->label), body: $this->fieldText($field), id: $id));
            if ($i < \count($front)) {
                $rowFields[] = $id;
            }
        }

        if ([] !== $rowFields) {
            $rows = array_map(self::cardRow(...), \array_slice(array_chunk($rowFields, 3), 0, 3));
            $builder->withGoogleClassTemplateInfo(new ClassTemplateInfo(cardTemplateOverride: new CardTemplateOverride($rows)));
        }

        $notice = $this->backText();
        if (null !== $notice) {
            $builder->withSamsungNotice($notice);
        }
    }

    /**
     * @param list<string> $ids
     */
    private static function cardRow(array $ids): CardRowTemplateInfo
    {
        $items = array_map(static fn (string $id): TemplateItem => new TemplateItem(firstValue: new FieldSelector([new FieldReference(\sprintf("object.textModulesData['%s']", $id))])), $ids);

        return match (\count($items)) {
            1 => new CardRowTemplateInfo(oneItem: new CardRowOneItem($items[0])),
            2 => new CardRowTemplateInfo(twoItems: new CardRowTwoItems($items[0], $items[1])),
            default => new CardRowTemplateInfo(threeItems: new CardRowThreeItems($items[0], $items[1], $items[2])),
        };
    }

    /**
     * Google text module ids are referenced from field paths: keep them to letters, digits and underscores, unique.
     *
     * @param list<string> $taken
     */
    private static function moduleId(string $key, array $taken): string
    {
        $base = preg_replace('/[^A-Za-z0-9_]/', '_', $key) ?: 'field';
        $id = $base;
        for ($n = 2; \in_array($id, $taken, true); ++$n) {
            $id = $base . '_' . $n;
        }

        return $id;
    }

    private function backText(): ?string
    {
        $lines = [];
        foreach ([...$this->pass->structure->backFields, ...$this->pass->structure->additionalInfoFields] as $field) {
            $label = $this->text($field->label);
            $value = $this->fieldText($field);
            $lines[] = null !== $label && '' !== $label ? $label . ': ' . $value : $value;
        }

        $text = trim(implode("\n", $lines));

        return '' === $text ? null : $text;
    }

    private function brandName(): string
    {
        $logoText = $this->text($this->pass->logoText);

        return null !== $logoText && '' !== $logoText ? $logoText : $this->localized($this->pass->organizationName);
    }

    private function url(ApplePassImageEnum $image): ?string
    {
        if (null === $this->resolver) {
            return null;
        }

        if (!\array_key_exists($image->value, $this->urls)) {
            $path = $this->template->imagePath($image);
            $this->urls[$image->value] = null !== $path ? $this->resolver->resolve($image, $path) : null;
        }

        return $this->urls[$image->value];
    }

    private function text(?string $text): ?string
    {
        return null === $text ? null : $this->localized($text);
    }

    /**
     * The text in the locale shown on Google and Samsung: a pass.strings key is translated, other texts stay as they are.
     */
    private function localized(string $text): string
    {
        return $this->strings[$text] ?? $text;
    }

    /**
     * The field value as Wallet would display it, approximately: localized, with its currency, percent or date style.
     */
    private function fieldText(Field $field): string
    {
        $value = $field->value;
        if (\is_string($value)) {
            $value = $this->strings[$value] ?? $value;
        }

        if (is_numeric($value) && null !== $field->currencyCode) {
            return number_format((float) $value, 2, '.', ' ') . ' ' . $field->currencyCode;
        }
        if (is_numeric($value) && NumberStyleEnum::PERCENT === $field->numberStyle) {
            return rtrim(rtrim(number_format((float) $value * 100, 2, '.', ''), '0'), '.') . ' %';
        }

        if (\is_string($value) && (null !== $field->dateStyle || null !== $field->timeStyle)) {
            try {
                $date = new \DateTimeImmutable($value);
            } catch (\Exception) {
                return $value;
            }

            $formats = array_filter([
                match ($field->dateStyle) {
                    DateStyleEnum::SHORT => 'Y-m-d',
                    DateStyleEnum::MEDIUM => 'M j, Y',
                    DateStyleEnum::LONG, DateStyleEnum::FULL => 'F j, Y',
                    default => null,
                },
                null !== $field->timeStyle && DateStyleEnum::NONE !== $field->timeStyle ? 'H:i' : null,
            ]);

            return [] === $formats ? $value : $date->format(implode(' ', $formats));
        }

        return (string) $value;
    }

    private static function money(?CurrencyAmount $amount): ?Money
    {
        if (null === $amount?->amount || null === $amount->currencyCode || !is_numeric($amount->amount)) {
            return null;
        }

        return new Money((string) (int) round((float) $amount->amount * 1_000_000), $amount->currencyCode);
    }

    /**
     * @param string|null $timeZone the template's time zone tag for this date (e.g. departureLocationTimeZone): a
     *                              date without an offset is in it; an offset in the date wins
     */
    private static function date(?string $value, string $name, ?string $timeZone = null): ?\DateTimeImmutable
    {
        if (null === $value) {
            return null;
        }

        $zone = null;
        if (null !== $timeZone && '' !== $timeZone) {
            try {
                $zone = new \DateTimeZone($timeZone);
            } catch (\Exception $e) {
                throw new InvalidPassDesignerTemplateException(\sprintf('The time zone "%s" of the template\'s %s is not a valid time zone.', $timeZone, $name), 0, $e);
            }
        }

        try {
            // The time zone argument is ignored when the date has an offset of its own.
            return new \DateTimeImmutable($value, $zone);
        } catch (\Exception $e) {
            throw new InvalidPassDesignerTemplateException(\sprintf('The %s "%s" of the template is not a valid date.', $name, $value), 0, $e);
        }
    }
}
