<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\CurrencyAmount;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\EventDateInfo;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\PersonNameComponents;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\Seat;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\SemanticLocation;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\WifiNetwork;

/**
 * @phpstan-import-type SeatType from Seat
 * @phpstan-import-type PersonNameComponentsType from PersonNameComponents
 * @phpstan-import-type CurrencyAmountType from CurrencyAmount
 * @phpstan-import-type SemanticLocationType from SemanticLocation
 * @phpstan-import-type EventDateInfoType from EventDateInfo
 * @phpstan-import-type WifiNetworkType from WifiNetwork
 * @phpstan-import-type EventType from EventTypeEnum
 *
 * @phpstan-type SemanticTagsType array{
 *     eventName?: string,
 *     eventType?: EventType,
 *     eventStartDate?: string,
 *     eventEndDate?: string,
 *     eventStartDateInfo?: EventDateInfoType,
 *     venueName?: string,
 *     venueRegionName?: string,
 *     venueRoom?: string,
 *     venueLocation?: SemanticLocationType,
 *     admissionLevel?: string,
 *     attendeeName?: string,
 *     performerNames?: list<string>,
 *     artistIDs?: list<string>,
 *     seats?: list<SeatType>,
 *     totalPrice?: CurrencyAmountType,
 *     awayTeamAbbreviation?: string,
 *     awayTeamName?: string,
 *     homeTeamAbbreviation?: string,
 *     homeTeamLocation?: string,
 *     homeTeamName?: string,
 *     leagueAbbreviation?: string,
 *     leagueName?: string,
 *     sportName?: string,
 *     airlineCode?: string,
 *     flightNumber?: int,
 *     departureAirportCode?: string,
 *     departureAirportName?: string,
 *     departureCityName?: string,
 *     departureLocation?: SemanticLocationType,
 *     departureLocationTimeZone?: string,
 *     departureGate?: string,
 *     departureTerminal?: string,
 *     destinationAirportCode?: string,
 *     destinationAirportName?: string,
 *     destinationCityName?: string,
 *     destinationLocation?: SemanticLocationType,
 *     destinationLocationTimeZone?: string,
 *     destinationGate?: string,
 *     destinationTerminal?: string,
 *     originalArrivalDate?: string,
 *     originalBoardingDate?: string,
 *     originalDepartureDate?: string,
 *     currentArrivalDate?: string,
 *     currentBoardingDate?: string,
 *     currentDepartureDate?: string,
 *     passengerName?: PersonNameComponentsType,
 *     boardingGroup?: string,
 *     boardingSequenceNumber?: string,
 *     boardingZone?: string,
 *     transitProvider?: string,
 *     membershipProgramName?: string,
 *     membershipProgramNumber?: string,
 *     membershipProgramStatus?: string,
 *     priorityStatus?: string,
 *     ticketFareClass?: string,
 *     departureLocationSecurityPrograms?: list<string>,
 *     destinationLocationSecurityPrograms?: list<string>,
 *     passengerEligibleSecurityPrograms?: list<string>,
 *     passengerAirlineSSRs?: list<string>,
 *     passengerCapabilities?: list<string>,
 *     passengerInformationSSRs?: list<string>,
 *     passengerServiceSSRs?: list<string>,
 *     internationalDocumentsAreVerified?: bool,
 *     internationalDocumentsVerifiedDeclarationName?: string,
 *     loungePlaceIDs?: list<string>,
 *     balance?: CurrencyAmountType,
 *     wifiAccess?: list<WifiNetworkType>,
 *     additionalTicketAttributes?: string,
 *     admissionLevelAbbreviation?: string,
 *     albumIDs?: list<string>,
 *     playlistIDs?: list<string>,
 *     awayTeamLocation?: string,
 *     entranceDescription?: string,
 *     genre?: string,
 *     tailgatingAllowed?: bool,
 *     silenceRequested?: bool,
 *     duration?: int|float,
 *     venueEntrance?: string,
 *     venueEntranceDoor?: string,
 *     venueEntranceGate?: string,
 *     venueEntrancePortal?: string,
 *     venuePhoneNumber?: string,
 *     venueOpenDate?: string,
 *     venueCloseDate?: string,
 *     venueDoorsOpenDate?: string,
 *     venueGatesOpenDate?: string,
 *     venueParkingLotsOpenDate?: string,
 *     venueFanZoneOpenDate?: string,
 *     venueBoxOfficeOpenDate?: string,
 *     confirmationNumber?: string,
 *     flightCode?: string,
 *     departureLocationDescription?: string,
 *     destinationLocationDescription?: string,
 *     departurePlatform?: string,
 *     departureStationName?: string,
 *     destinationPlatform?: string,
 *     destinationStationName?: string,
 *     carNumber?: string,
 *     vehicleName?: string,
 *     vehicleNumber?: string,
 *     vehicleType?: string,
 *     securityScreening?: string,
 *     transitStatus?: string,
 *     transitStatusReason?: string,
 * }
 */
class SemanticTags
{
    /**
     * @param Seat[]|null                                  $seats
     * @param string[]|null                                $performerNames
     * @param string[]|null                                $artistIDs
     * @param list<TransitSecurityProgramEnum|string>|null $departureLocationSecurityPrograms   strings are deprecated, use TransitSecurityProgramEnum
     * @param list<TransitSecurityProgramEnum|string>|null $destinationLocationSecurityPrograms strings are deprecated, use TransitSecurityProgramEnum
     * @param list<TransitSecurityProgramEnum|string>|null $passengerEligibleSecurityPrograms   strings are deprecated, use TransitSecurityProgramEnum
     * @param string[]|null                                $passengerAirlineSSRs
     * @param list<PassengerCapabilityEnum|string>|null    $passengerCapabilities               strings are deprecated, use PassengerCapabilityEnum
     * @param string[]|null                                $passengerInformationSSRs
     * @param string[]|null                                $passengerServiceSSRs
     * @param string[]|null                                $loungePlaceIDs
     * @param WifiNetwork[]|null                           $wifiAccess
     * @param string[]|null                                $albumIDs
     * @param string[]|null                                $playlistIDs
     */
    public function __construct(
        // -- General / Event --
        public ?string $eventName = null,
        public ?EventTypeEnum $eventType = null,
        public ?string $eventStartDate = null,
        public ?string $eventEndDate = null,
        public ?EventDateInfo $eventStartDateInfo = null,
        public ?string $venueName = null,
        public ?string $venueRegionName = null,
        public ?string $venueRoom = null,
        public ?SemanticLocation $venueLocation = null,
        public ?string $admissionLevel = null,
        public ?string $attendeeName = null,
        public ?array $performerNames = null,
        public ?array $artistIDs = null,
        public ?array $seats = null,
        public ?CurrencyAmount $totalPrice = null,

        // -- Sport events --
        public ?string $awayTeamAbbreviation = null,
        public ?string $awayTeamName = null,
        public ?string $homeTeamAbbreviation = null,
        public ?string $homeTeamLocation = null,
        public ?string $homeTeamName = null,
        public ?string $leagueAbbreviation = null,
        public ?string $leagueName = null,
        public ?string $sportName = null,

        // -- Boarding pass: flight identification --
        public ?string $airlineCode = null,
        public ?int $flightNumber = null,
        public ?string $departureAirportCode = null,
        public ?string $departureAirportName = null,
        public ?string $departureCityName = null,
        public ?SemanticLocation $departureLocation = null,
        public ?string $departureLocationTimeZone = null,
        public ?string $departureGate = null,
        public ?string $departureTerminal = null,
        public ?string $destinationAirportCode = null,
        public ?string $destinationAirportName = null,
        public ?string $destinationCityName = null,
        public ?SemanticLocation $destinationLocation = null,
        public ?string $destinationLocationTimeZone = null,
        public ?string $destinationGate = null,
        public ?string $destinationTerminal = null,

        // -- Boarding pass: dates --
        public ?string $originalArrivalDate = null,
        public ?string $originalBoardingDate = null,
        public ?string $originalDepartureDate = null,
        public ?string $currentArrivalDate = null,
        public ?string $currentBoardingDate = null,
        public ?string $currentDepartureDate = null,

        // -- Boarding pass: passenger --
        public ?PersonNameComponents $passengerName = null,
        public ?string $boardingGroup = null,
        public ?string $boardingSequenceNumber = null,
        public ?string $boardingZone = null,
        public ?string $transitProvider = null,
        public ?string $membershipProgramName = null,
        public ?string $membershipProgramNumber = null,
        public ?string $membershipProgramStatus = null,
        public ?string $priorityStatus = null,
        public ?string $ticketFareClass = null,

        // -- Boarding pass: security / SSR --
        public ?array $departureLocationSecurityPrograms = null,
        public ?array $destinationLocationSecurityPrograms = null,
        public ?array $passengerEligibleSecurityPrograms = null,
        public ?array $passengerAirlineSSRs = null,
        public ?array $passengerCapabilities = null,
        public ?array $passengerInformationSSRs = null,
        public ?array $passengerServiceSSRs = null,
        public ?bool $internationalDocumentsAreVerified = null,
        public ?string $internationalDocumentsVerifiedDeclarationName = null,

        public ?array $loungePlaceIDs = null,

        // -- Store card / Coupon --
        public ?CurrencyAmount $balance = null,
        public ?array $wifiAccess = null,

        // -- Event tickets (iOS 12 / iOS 18+) --
        public ?string $additionalTicketAttributes = null,
        public ?string $admissionLevelAbbreviation = null,
        public ?array $albumIDs = null,
        public ?array $playlistIDs = null,
        public ?string $awayTeamLocation = null,
        public ?string $entranceDescription = null,
        public ?string $genre = null,
        public ?bool $tailgatingAllowed = null,
        public ?bool $silenceRequested = null,
        public int|float|null $duration = null,

        // -- Venue entrance and opening dates --
        public ?string $venueEntrance = null,
        public ?string $venueEntranceDoor = null,
        public ?string $venueEntranceGate = null,
        public ?string $venueEntrancePortal = null,
        public ?string $venuePhoneNumber = null,
        public ?string $venueOpenDate = null,
        public ?string $venueCloseDate = null,
        public ?string $venueDoorsOpenDate = null,
        public ?string $venueGatesOpenDate = null,
        public ?string $venueParkingLotsOpenDate = null,
        public ?string $venueFanZoneOpenDate = null,
        public ?string $venueBoxOfficeOpenDate = null,

        // -- Boarding pass: identification / rail & vehicle --
        public ?string $confirmationNumber = null,
        public ?string $flightCode = null,
        public ?string $departureLocationDescription = null,
        public ?string $destinationLocationDescription = null,
        public ?string $departurePlatform = null,
        public ?string $departureStationName = null,
        public ?string $destinationPlatform = null,
        public ?string $destinationStationName = null,
        public ?string $carNumber = null,
        public ?string $vehicleName = null,
        public ?string $vehicleNumber = null,
        public ?string $vehicleType = null,

        // -- Boarding pass: status --
        public ?string $securityScreening = null,
        public ?string $transitStatus = null,
        public ?string $transitStatusReason = null,
    ) {
    }
}
