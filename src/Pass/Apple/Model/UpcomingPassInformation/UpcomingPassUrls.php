<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation;

/**
 * @phpstan-type UpcomingPassUrlsType array{
 *     accessibilityURL?: string,
 *     addOnURL?: string,
 *     bagPolicyURL?: string,
 *     contactVenueEmail?: string,
 *     contactVenuePhoneNumber?: string,
 *     contactVenueWebsite?: string,
 *     directionsInformationURL?: string,
 *     merchandiseURL?: string,
 *     orderFoodURL?: string,
 *     parkingInformationURL?: string,
 *     purchaseParkingURL?: string,
 *     sellURL?: string,
 *     transferURL?: string,
 *     transitInformationURL?: string,
 * }
 */
class UpcomingPassUrls
{
    public function __construct(
        public ?string $accessibilityURL = null,
        public ?string $addOnURL = null,
        public ?string $bagPolicyURL = null,
        public ?string $contactVenueEmail = null,
        public ?string $contactVenuePhoneNumber = null,
        public ?string $contactVenueWebsite = null,
        public ?string $directionsInformationURL = null,
        public ?string $merchandiseURL = null,
        public ?string $orderFoodURL = null,
        public ?string $parkingInformationURL = null,
        public ?string $purchaseParkingURL = null,
        public ?string $sellURL = null,
        public ?string $transferURL = null,
        public ?string $transitInformationURL = null,
    ) {
    }
}
