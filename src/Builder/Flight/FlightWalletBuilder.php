<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Flight;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightCarrier;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightObject;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;
use Jolicode\WalletKit\Pass\Apple\Model\DateStyleEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\Seat;
use Jolicode\WalletKit\Pass\Apple\Model\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\BoardingPass\BoardingPassAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

final class FlightWalletBuilder extends AbstractWalletBuilder
{
    /** Google flight times are local airport times, without offset. */
    private const string LOCAL_DATE_TIME_FORMAT = 'Y-m-d\\TH:i:s';

    private ?BoardingAndSeatingInfo $boardingAndSeatingInfo = null;

    private ?\DateTimeImmutable $scheduledDeparture = null;

    private ?\DateTimeImmutable $arrival = null;

    private ?\DateTimeImmutable $boarding = null;

    private ?\DateTimeImmutable $gateClosing = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly string $passengerName,
        private readonly ReservationInfo $reservationInfo,
        private readonly FlightHeader $flightHeader,
        private readonly AirportInfo $origin,
        private readonly AirportInfo $destination,
    ) {
        parent::__construct($context);
    }

    public function withBoardingAndSeatingInfo(?BoardingAndSeatingInfo $info): self
    {
        $this->boardingAndSeatingInfo = $info;

        return $this;
    }

    /**
     * Scheduled departure in the origin airport's local time (Google requires it without offset).
     * Defaults to the start of the Google validity window when not set.
     *
     * Apple dates (departure field, relevant date, semantic tags) keep the offset, so pass a date in the
     * origin airport's time zone (e.g. new \DateTimeImmutable('2026-06-01 10:30', new \DateTimeZone('Europe/Paris')));
     * a named time zone also fills the departureLocationTimeZone semantic tag.
     */
    public function withLocalScheduledDepartureDateTime(?\DateTimeInterface $departure): self
    {
        $this->scheduledDeparture = null !== $departure ? \DateTimeImmutable::createFromInterface($departure) : null;

        return $this;
    }

    /**
     * Arrival time (Samsung estimatedOrActualEndDate). Pass it in the destination airport's time zone:
     * Samsung takes its UTC offset from the date.
     */
    public function withArrivalDateTime(?\DateTimeInterface $arrival): self
    {
        $this->arrival = null !== $arrival ? \DateTimeImmutable::createFromInterface($arrival) : null;

        return $this;
    }

    /**
     * Boarding time (Samsung boardingTime), in the origin airport's time zone.
     */
    public function withBoardingDateTime(?\DateTimeInterface $boarding): self
    {
        $this->boarding = null !== $boarding ? \DateTimeImmutable::createFromInterface($boarding) : null;

        return $this;
    }

    /**
     * Boarding gate closing time (Samsung gateClosingTime), in the origin airport's time zone.
     */
    public function withGateClosingDateTime(?\DateTimeInterface $gateClosing): self
    {
        $this->gateClosing = null !== $gateClosing ? \DateTimeImmutable::createFromInterface($gateClosing) : null;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $applePass = $this->context->hasApple()
            ? $this->createApplePass(
                PassTypeEnum::BOARDING_PASS,
                $this->applePassStructure(),
                $this->appleSemantics(),
                null !== $this->scheduledDeparture ? [RelevantDate::at($this->scheduledDeparture->format(\DateTimeInterface::ATOM))] : [],
            )
            : null;

        $googlePair = null;
        if ($this->context->hasGoogle()) {
            $g = $this->context->google;
            $flightClass = new FlightClass(
                id: $g->classId,
                issuerName: $this->context->googleIssuerName(),
                reviewStatus: $this->resolvedGoogleReviewStatus(),
                origin: $this->origin,
                destination: $this->destination,
                flightHeader: $this->googleFlightHeader(),
                localScheduledDepartureDateTime: $this->resolvedLocalScheduledDepartureDateTime(),
                localBoardingDateTime: $this->boarding?->format(self::LOCAL_DATE_TIME_FORMAT),
                localScheduledArrivalDateTime: $this->arrival?->format(self::LOCAL_DATE_TIME_FORMAT),
                localGateClosingDateTime: $this->gateClosing?->format(self::LOCAL_DATE_TIME_FORMAT),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                linksModuleData: $this->common->googleClassLinksModuleData,
                appLinkData: $this->common->appLinkData,
            );

            $flightObject = new FlightObject(
                id: $g->objectId,
                classId: $g->classId,
                state: $this->resolvedGoogleObjectState(),
                passengerName: $this->passengerName,
                reservationInfo: $this->reservationInfo,
                boardingAndSeatingInfo: $this->boardingAndSeatingInfo,
                barcode: $this->primaryGoogleBarcode(),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                validTimeInterval: $this->common->validTimeInterval,
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
                groupingInfo: $this->resolvedGoogleGrouping(),
            );

            $googlePair = $this->finishGooglePair(new GoogleWalletPair(GoogleVerticalEnum::FLIGHT, $flightClass, $flightObject));
        }

        return new BuiltWalletPass($applePass, $googlePair, $this->samsungCardFactory());
    }

    protected function buildSamsungCard(): Card
    {
        $s = $this->samsungContext();
        $seating = $this->boardingAndSeatingInfo;
        $departure = $this->resolvedDeparture();
        $arrival = $this->resolvedSamsungArrival();
        $attributes = new BoardingPassAttributes(
            title: 'Flight ' . $this->flightCode(),
            providerName: $this->resolvedSamsungProviderName(),
            bgColor: $this->resolvedBackgroundColor() ?? Color::fromHex('#000000'),
            appLinkLogo: $s->appLinkLogo ?? '',
            appLinkName: $s->appLinkName ?? '',
            appLinkData: $s->appLinkData ?? '',
            providerLogo: $this->resolvedSamsungLogoOrPlaceholder(),
            seatNumber: $seating->seatNumber ?? '',
            reservationNumber: $this->reservationInfo->confirmationCode ?? '',
            user: $this->passengerName,
            vehicleNumber: self::nonEmpty($this->flightCode()),
            seatClass: $seating?->seatClass,
            departName: self::airportName($this->origin),
            departCode: $this->origin->airportIataCode,
            departTerminal: $this->origin->terminal,
            arriveName: self::airportName($this->destination),
            arriveCode: $this->destination->airportIataCode,
            arriveTerminal: $this->destination->terminal,
            estimatedOrActualStartDate: self::epochMillis($departure),
            estimatedOrActualEndDate: self::epochMillis($arrival),
            boardingTime: self::epochMillis($this->boarding),
            gateClosingTime: self::epochMillis($this->gateClosing),
            estimatedOrActualStartDateUtcOffset: self::samsungUtcOffset($departure),
            estimatedOrActualEndDateUtcOffset: self::samsungUtcOffset($arrival),
            boardingTimeUtcOffset: self::samsungUtcOffset($this->boarding),
            gateClosingTimeUtcOffset: self::samsungUtcOffset($this->gateClosing),
            departGate: $this->origin->gate,
            boardingGroup: $seating?->boardingGroup,
            boardingSeqNo: $seating?->sequenceNumber,
            barcode: $this->primarySamsungBarcode(CardTypeEnum::BOARDING_PASS),
            noticeDesc: $this->resolvedSamsungNotice(),
            arriveGate: $this->destination->gate,
            fontColor: $this->resolvedSamsungFontColor(),
        );

        return $this->createSamsungCard(CardTypeEnum::BOARDING_PASS, CardSubTypeEnum::AIRLINES, $attributes);
    }

    /**
     * The caller's header, or a copy carrying the {@see withGoogleLogo()} airline logos
     * (the caller's FlightHeader and FlightCarrier are never modified).
     */
    private function googleFlightHeader(): FlightHeader
    {
        if (null === $this->common->googleLogoUri && null === $this->common->googleWideLogoUri) {
            return $this->flightHeader;
        }

        $header = clone $this->flightHeader;
        $header->carrier = null !== $header->carrier ? clone $header->carrier : new FlightCarrier();
        if (null !== $this->common->googleLogoUri) {
            $header->carrier->airlineLogo = self::googleImage($this->common->googleLogoUri);
        }
        if (null !== $this->common->googleWideLogoUri) {
            $header->carrier->wideAirlineLogo = self::googleImage($this->common->googleWideLogoUri);
        }

        return $header;
    }

    protected function validateGooglePair(GoogleWalletPair $pair): void
    {
        \assert($pair->issuerClass instanceof FlightClass);
        self::requireGoogleField(
            $pair->issuerClass->localScheduledDepartureDateTime,
            'FlightClass',
            'localScheduledDepartureDateTime',
            'Call withLocalScheduledDepartureDateTime() or set a validity window start.',
        );
    }

    private function resolvedLocalScheduledDepartureDateTime(): ?string
    {
        // Keep the wall-clock time as given and drop the offset: Google expects local airport time.
        return $this->resolvedDeparture()?->format(self::LOCAL_DATE_TIME_FORMAT);
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        // The "conditional" attributes of the Card Specifications are required for airlines.
        self::requireSamsungFields($attributes, [
            'providerName', 'title', 'providerLogo', 'seatNumber', 'reservationNumber', 'estimatedOrActualStartDate',
            'departName', 'arriveName', 'appLinkLogo', 'appLinkName', 'appLinkData',
            'seatClass', 'vehicleNumber', 'estimatedOrActualEndDate', 'departCode', 'departTerminal', 'arriveCode',
        ]);
    }

    /**
     * Flight code as passengers know it: carrier IATA code and flight number ("AF412").
     */
    private function flightCode(): string
    {
        return ($this->flightHeader->carrier->carrierIataCode ?? '') . ($this->flightHeader->flightNumber ?? '');
    }

    /**
     * Scheduled departure with its offset, else the validity window start (parsed with its offset).
     */
    private function resolvedDeparture(): ?\DateTimeImmutable
    {
        if (null !== $this->scheduledDeparture) {
            return $this->scheduledDeparture;
        }

        $start = $this->common->validTimeInterval?->start?->date;

        return null !== $start && '' !== $start ? new \DateTimeImmutable($start, new \DateTimeZone('UTC')) : null;
    }

    /**
     * Arrival with its offset, else the validity window end (parsed with its offset). Samsung only: Google and Apple
     * keep the arrival as given.
     */
    private function resolvedSamsungArrival(): ?\DateTimeImmutable
    {
        if (null !== $this->arrival) {
            return $this->arrival;
        }

        $end = $this->common->validTimeInterval?->end?->date;

        return null !== $end && '' !== $end ? new \DateTimeImmutable($end, new \DateTimeZone('UTC')) : null;
    }

    private function applePassStructure(): PassStructure
    {
        $headerFields = [];
        $flightNumber = $this->flightHeader->flightNumber;
        if (null !== $flightNumber && '' !== $flightNumber) {
            $headerFields[] = new Field(key: 'flight', value: $flightNumber, label: 'Flight');
        }
        if (null !== $this->scheduledDeparture) {
            $headerFields[] = new Field(
                key: 'depart',
                value: $this->scheduledDeparture->format(\DateTimeInterface::ATOM),
                label: 'Departs',
                dateStyle: DateStyleEnum::NONE,
                timeStyle: DateStyleEnum::SHORT,
                // Show the origin airport's local time, not the device's.
                ignoresTimeZone: true,
            );
        }

        // A field with an empty value is invalid: skip the airport when neither its code nor its name is known.
        $primaryFields = [];
        foreach (['origin' => [$this->origin, 'From'], 'destination' => [$this->destination, 'To']] as $key => [$airport, $label]) {
            $value = $airport->airportIataCode ?? self::airportName($airport);
            if (null !== $value && '' !== $value) {
                $primaryFields[] = new Field(key: $key, value: $value, label: $label);
            }
        }

        $seating = $this->boardingAndSeatingInfo;
        $auxiliaryFields = [];
        foreach ([
            'gate' => [$this->origin->gate, 'Gate'],
            'group' => [$seating?->boardingGroup, 'Group'],
            'seat' => [$seating?->seatNumber, 'Seat'],
            'class' => [$seating?->seatClass, 'Class'],
        ] as $key => [$value, $label]) {
            if (null !== $value && '' !== $value) {
                $auxiliaryFields[] = new Field(key: $key, value: $value, label: $label);
            }
        }

        return new PassStructure(
            headerFields: $headerFields,
            primaryFields: $primaryFields,
            secondaryFields: [
                new Field(key: 'passenger', value: $this->passengerName, label: 'Passenger'),
            ],
            auxiliaryFields: $auxiliaryFields,
            transitType: TransitTypeEnum::AIR,
        );
    }

    private function appleSemantics(): SemanticTags
    {
        $seating = $this->boardingAndSeatingInfo;
        $airlineCode = self::nonEmpty($this->flightHeader->carrier?->carrierIataCode);
        $flightNumber = self::nonEmpty($this->flightHeader->flightNumber);

        $seatNumber = self::nonEmpty($seating?->seatNumber);
        $seatClass = self::nonEmpty($seating?->seatClass);

        $departureTimeZone = self::namedTimeZone($this->scheduledDeparture);
        $destinationTimeZone = self::namedTimeZone($this->arrival);

        return new SemanticTags(
            seats: null !== $seatNumber || null !== $seatClass ? [new Seat(seatNumber: $seatNumber, seatType: $seatClass)] : null,
            airlineCode: $airlineCode,
            flightNumber: null !== $flightNumber && ctype_digit($flightNumber) ? (int) $flightNumber : null,
            departureAirportCode: self::nonEmpty($this->origin->airportIataCode),
            departureAirportName: self::nonEmpty($this->origin->airportNameOverride?->defaultValue?->value),
            departureLocationTimeZone: $departureTimeZone,
            departureGate: self::nonEmpty($this->origin->gate),
            departureTerminal: self::nonEmpty($this->origin->terminal),
            destinationAirportCode: self::nonEmpty($this->destination->airportIataCode),
            destinationAirportName: self::nonEmpty($this->destination->airportNameOverride?->defaultValue?->value),
            destinationLocationTimeZone: $destinationTimeZone,
            destinationGate: self::nonEmpty($this->destination->gate),
            destinationTerminal: self::nonEmpty($this->destination->terminal),
            originalArrivalDate: $this->arrival?->format(\DateTimeInterface::ATOM),
            originalBoardingDate: $this->boarding?->format(\DateTimeInterface::ATOM),
            originalDepartureDate: $this->scheduledDeparture?->format(\DateTimeInterface::ATOM),
            boardingGroup: self::nonEmpty($seating?->boardingGroup),
            boardingSequenceNumber: self::nonEmpty($seating?->sequenceNumber),
            confirmationNumber: self::nonEmpty($this->reservationInfo->confirmationCode),
            flightCode: null !== $airlineCode && null !== $flightNumber ? $airlineCode . $flightNumber : null,
        );
    }

    private static function airportName(AirportInfo $airport): ?string
    {
        return $airport->airportNameOverride->defaultValue->value ?? $airport->airportIataCode;
    }
}
