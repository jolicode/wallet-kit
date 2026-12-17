<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Transit;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\Internal\LocalizedStringHelper;
use Jolicode\WalletKit\Builder\Internal\SamsungBoardingPassSubTypeMapper;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TicketLeg;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TicketSeat;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum as GoogleTransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\DateStyleEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\PersonNameComponents;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\Seat;
use Jolicode\WalletKit\Pass\Apple\Model\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

final class TransitWalletBuilder extends AbstractWalletBuilder
{
    /** Google transit times are local times, without offset. */
    private const string LOCAL_DATE_TIME_FORMAT = 'Y-m-d\\TH:i:s';

    private ?string $ticketNumber = null;

    private ?string $title = null;

    private ?string $originName = null;

    private ?string $destinationName = null;

    private ?string $seatNumber = null;

    private ?\DateTimeImmutable $departure = null;

    private ?\DateTimeImmutable $arrival = null;

    private ?\DateTimeImmutable $boarding = null;

    private ?string $passengerName = null;

    private ?PersonNameComponents $passengerNameComponents = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly GoogleTransitTypeEnum $googleTransitType,
        private readonly TripTypeEnum $tripType,
    ) {
        parent::__construct($context);
    }

    public function withTicketNumber(?string $ticketNumber): self
    {
        $this->ticketNumber = $ticketNumber;

        return $this;
    }

    /**
     * Operator logo image URL, required by Google Wallet transit classes (also the
     * Samsung provider logo fallback). Alias of {@see withGoogleLogo()} without a wide logo.
     */
    public function withLogo(?string $uri): self
    {
        return $this->withGoogleLogo($uri, $this->common->googleWideLogoUri);
    }

    /**
     * Card title (Samsung title). Defaults to the Apple pass description, then the provider name.
     */
    public function withTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function withRoute(?string $originName, ?string $destinationName): self
    {
        $this->originName = $originName;
        $this->destinationName = $destinationName;

        return $this;
    }

    /**
     * Seat number, required by Samsung boarding passes (e.g. "12", or "Free" for unreserved seating).
     */
    public function withSeatNumber(?string $seatNumber): self
    {
        $this->seatNumber = $seatNumber;

        return $this;
    }

    /**
     * Departure time (Samsung estimatedOrActualStartDate, Apple relevant date). Pass it in the departure point's
     * time zone: Samsung takes its UTC offset from the date.
     */
    public function withDepartureDateTime(?\DateTimeInterface $departure): self
    {
        $this->departure = null !== $departure ? \DateTimeImmutable::createFromInterface($departure) : null;

        return $this;
    }

    /**
     * Arrival time (Samsung estimatedOrActualEndDate), in the arrival point's time zone.
     */
    public function withArrivalDateTime(?\DateTimeInterface $arrival): self
    {
        $this->arrival = null !== $arrival ? \DateTimeImmutable::createFromInterface($arrival) : null;

        return $this;
    }

    /**
     * Boarding time (Samsung boardingTime), in the departure point's time zone.
     */
    public function withBoardingDateTime(?\DateTimeInterface $boarding): self
    {
        $this->boarding = null !== $boarding ? \DateTimeImmutable::createFromInterface($boarding) : null;

        return $this;
    }

    /**
     * Passenger name: Google passengerNames, Samsung user and the Apple passenger field. $components also fills the
     * Apple passengerName semantic tag (Apple wants the name split into its parts).
     */
    public function withPassengerName(?string $passengerName, ?PersonNameComponents $components = null): self
    {
        $this->passengerName = $passengerName;
        $this->passengerNameComponents = $components;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $applePass = $this->context->hasApple()
            ? $this->createApplePass(
                PassTypeEnum::BOARDING_PASS,
                $this->applePassStructure(),
                $this->appleSemantics(),
                null !== $this->departure ? [RelevantDate::at($this->departure->format(\DateTimeInterface::ATOM))] : [],
            )
            : null;

        $googlePair = null;
        if ($this->context->hasGoogle()) {
            $g = $this->context->google;

            $transitClass = new TransitClass(
                id: $g->classId,
                issuerName: $this->context->googleIssuerName(),
                reviewStatus: $this->resolvedGoogleReviewStatus(),
                transitType: $this->googleTransitType,
                logo: self::googleImage($this->common->googleLogoUri),
                wideLogo: self::googleImage($this->common->googleWideLogoUri),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                linksModuleData: $this->common->googleClassLinksModuleData,
                appLinkData: $this->common->appLinkData,
            );

            $transitObject = new TransitObject(
                id: $g->objectId,
                classId: $g->classId,
                state: $this->resolvedGoogleObjectState(),
                tripType: $this->tripType,
                ticketNumber: $this->ticketNumber,
                passengerNames: self::nonEmpty($this->passengerName),
                ticketLeg: $this->googleTicketLeg(),
                barcode: $this->primaryGoogleBarcode(),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                validTimeInterval: $this->common->validTimeInterval,
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
                groupingInfo: $this->resolvedGoogleGrouping(),
            );

            $googlePair = $this->finishGooglePair(new GoogleWalletPair(GoogleVerticalEnum::TRANSIT, $transitClass, $transitObject));
        }

        return new BuiltWalletPass($applePass, $googlePair, $this->samsungCardFactory());
    }

    protected function buildSamsungCard(): Card
    {
        $s = $this->samsungContext();
        $samsungSubType = SamsungBoardingPassSubTypeMapper::fromTransitType($this->googleTransitType);
        $providerName = $this->resolvedSamsungProviderName();
        $description = $this->context->apple?->description;
        $attributes = new BoardingPassAttributes(
            title: $this->title ?? (null !== $description && '' !== $description ? $description : $providerName),
            providerName: $providerName,
            bgColor: $this->resolvedBackgroundColor() ?? Color::fromHex('#000000'),
            appLinkLogo: $s->appLinkLogo ?? '',
            appLinkName: $s->appLinkName ?? '',
            appLinkData: $s->appLinkData ?? '',
            providerLogo: $this->resolvedSamsungLogoOrPlaceholder($this->common->googleLogoUri),
            seatNumber: $this->seatNumber ?? '',
            reservationNumber: $this->ticketNumber ?? '',
            user: self::nonEmpty($this->passengerName),
            departName: $this->originName,
            arriveName: $this->destinationName,
            estimatedOrActualStartDate: self::epochMillis($this->departure),
            estimatedOrActualEndDate: self::epochMillis($this->arrival),
            boardingTime: self::epochMillis($this->boarding),
            estimatedOrActualStartDateUtcOffset: self::samsungUtcOffset($this->departure),
            estimatedOrActualEndDateUtcOffset: self::samsungUtcOffset($this->arrival),
            boardingTimeUtcOffset: self::samsungUtcOffset($this->boarding),
            barcode: $this->primarySamsungBarcode(CardTypeEnum::BOARDING_PASS),
            noticeDesc: $this->resolvedSamsungNotice(),
            fontColor: $this->resolvedSamsungFontColor(),
        );

        return $this->createSamsungCard(CardTypeEnum::BOARDING_PASS, $samsungSubType, $attributes);
    }

    protected function validateGooglePair(GoogleWalletPair $pair): void
    {
        \assert($pair->issuerClass instanceof TransitClass);
        self::requireGoogleField($pair->issuerClass->logo, 'TransitClass', 'logo', 'Call withLogo() or withGoogleLogo().');
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['providerName', 'title', 'providerLogo', 'seatNumber', 'reservationNumber', 'appLinkLogo', 'appLinkName', 'appLinkData']);
    }

    /**
     * Header: departure time. Primary: origin and destination (the ticket number when no route is set).
     * Secondary: passenger. Auxiliary: seat, boarding and arrival times. Back: ticket number.
     */
    private function applePassStructure(): PassStructure
    {
        $headerFields = [];
        if (null !== $this->departure) {
            $headerFields[] = self::appleTimeField('depart', $this->departure, 'Departs');
        }

        $ticketNumber = self::nonEmpty($this->ticketNumber);
        $origin = self::nonEmpty($this->originName);
        $destination = self::nonEmpty($this->destinationName);

        $primaryFields = [];
        if (null !== $origin) {
            $primaryFields[] = new Field(key: 'origin', value: $origin, label: 'From');
        }
        if (null !== $destination) {
            $primaryFields[] = new Field(key: 'destination', value: $destination, label: 'To');
        }

        $backFields = [];
        if (null !== $ticketNumber) {
            if ([] === $primaryFields) {
                $primaryFields[] = new Field(key: 'ticket', value: $ticketNumber, label: 'Ticket');
            } else {
                $backFields[] = new Field(key: 'ticket', value: $ticketNumber, label: 'Ticket');
            }
        }

        $secondaryFields = [];
        $passenger = $this->resolvedPassengerName();
        if (null !== $passenger) {
            $secondaryFields[] = new Field(key: 'passenger', value: $passenger, label: 'Passenger');
        }

        $auxiliaryFields = [];
        $seat = self::nonEmpty($this->seatNumber);
        if (null !== $seat) {
            $auxiliaryFields[] = new Field(key: 'seat', value: $seat, label: 'Seat');
        }
        if (null !== $this->boarding) {
            $auxiliaryFields[] = self::appleTimeField('boarding', $this->boarding, 'Boarding');
        }
        if (null !== $this->arrival) {
            $auxiliaryFields[] = self::appleTimeField('arrive', $this->arrival, 'Arrives');
        }

        return new PassStructure(
            headerFields: $headerFields,
            primaryFields: $primaryFields,
            secondaryFields: $secondaryFields,
            auxiliaryFields: $auxiliaryFields,
            backFields: $backFields,
            transitType: $this->appleTransitType(),
        );
    }

    private function appleSemantics(): ?SemanticTags
    {
        $seat = self::nonEmpty($this->seatNumber);
        $provider = self::nonEmpty($this->context->apple?->organizationName);

        $semantics = new SemanticTags(
            seats: null !== $seat ? [new Seat(seatNumber: $seat)] : null,
            departureLocationTimeZone: self::namedTimeZone($this->departure),
            destinationLocationTimeZone: self::namedTimeZone($this->arrival),
            originalArrivalDate: $this->arrival?->format(\DateTimeInterface::ATOM),
            originalBoardingDate: $this->boarding?->format(\DateTimeInterface::ATOM),
            originalDepartureDate: $this->departure?->format(\DateTimeInterface::ATOM),
            passengerName: $this->passengerNameComponents,
            transitProvider: $provider,
            confirmationNumber: self::nonEmpty($this->ticketNumber),
            departureStationName: self::nonEmpty($this->originName),
            destinationStationName: self::nonEmpty($this->destinationName),
        );

        return new SemanticTags() == $semantics ? null : $semantics;
    }

    /**
     * Google requires a leg's originName (the builder sets no station code) and its departureDateTime unless the
     * object has a validity interval. When either is missing the leg is left out, so Google does not reject the
     * object: destination, arrival and seat then only reach Apple and Samsung. Add a custom leg with mutateGoogle().
     */
    private function googleTicketLeg(): ?TicketLeg
    {
        $origin = self::nonEmpty($this->originName);
        $destination = self::nonEmpty($this->destinationName);
        $seat = self::nonEmpty($this->seatNumber);

        $interval = $this->common->validTimeInterval;
        $hasInterval = null !== $interval && (null !== $interval->start || null !== $interval->end);
        if (null === $origin || (null === $this->departure && !$hasInterval)) {
            return null;
        }

        return new TicketLeg(
            originName: LocalizedStringHelper::en($origin),
            destinationName: null !== $destination ? LocalizedStringHelper::en($destination) : null,
            departureDateTime: $this->departure?->format(self::LOCAL_DATE_TIME_FORMAT),
            arrivalDateTime: $this->arrival?->format(self::LOCAL_DATE_TIME_FORMAT),
            ticketSeat: null !== $seat ? new TicketSeat(seat: $seat) : null,
        );
    }

    private function resolvedPassengerName(): ?string
    {
        $name = self::nonEmpty($this->passengerName);
        if (null !== $name || null === $this->passengerNameComponents) {
            return $name;
        }

        $parts = array_filter(
            [$this->passengerNameComponents->givenName, $this->passengerNameComponents->familyName],
            static fn (?string $part): bool => null !== $part && '' !== $part,
        );

        return [] !== $parts ? implode(' ', $parts) : null;
    }

    private static function appleTimeField(string $key, \DateTimeImmutable $date, string $label): Field
    {
        return new Field(
            key: $key,
            value: $date->format(\DateTimeInterface::ATOM),
            label: $label,
            dateStyle: DateStyleEnum::NONE,
            timeStyle: DateStyleEnum::SHORT,
            // Show the station's local time, not the device's.
            ignoresTimeZone: true,
        );
    }

    private function appleTransitType(): TransitTypeEnum
    {
        return match ($this->googleTransitType) {
            GoogleTransitTypeEnum::BUS => TransitTypeEnum::BUS,
            GoogleTransitTypeEnum::RAIL => TransitTypeEnum::TRAIN,
            GoogleTransitTypeEnum::TRAM => TransitTypeEnum::TRAIN,
            GoogleTransitTypeEnum::FERRY => TransitTypeEnum::BOAT,
            GoogleTransitTypeEnum::OTHER, GoogleTransitTypeEnum::UNSPECIFIED => TransitTypeEnum::GENERIC,
        };
    }
}
