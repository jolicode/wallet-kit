<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

use Jolicode\WalletKit\Builder\Internal\GoogleWalletPairNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\EventTicket\EventDateTimeNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\EventTicket\EventReservationInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\EventTicket\EventSeatNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\EventTicket\EventTicketClassNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\EventTicket\EventTicketObjectNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\EventTicket\EventVenueNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\AirportInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\BoardingAndSeatingInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\BoardingAndSeatingPolicyNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\FlightCarrierNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\FlightClassNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\FlightHeaderNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\FlightObjectNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\FrequentFlyerInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Flight\ReservationInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Generic\ExpiryNotificationNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Generic\GenericClassNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Generic\GenericObjectNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Generic\NotificationsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Generic\UpcomingNotificationNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\GiftCard\GiftCardClassNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\GiftCard\GiftCardObjectNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\AuthenticationKeyNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\IssuerContactInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\IssuerNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\IssuerToUserInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\PermissionNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\PermissionsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\SignUpInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\SmartTapMerchantDataNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Issuer\SmartTapNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty\DiscoverableProgramMerchantSigninInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty\DiscoverableProgramMerchantSignupInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty\DiscoverableProgramNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty\LoyaltyClassNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty\LoyaltyObjectNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty\LoyaltyPointsBalanceNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Loyalty\LoyaltyPointsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Offer\OfferClassNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Offer\OfferObjectNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\AppLinkDataNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\AppLinkInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\AppTargetNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\BarcodeNormalizer as GoogleBarcodeNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\BarcodeSectionDetailNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\CallbackOptionsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\CardBarcodeSectionDetailsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\CardRowOneItemNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\CardRowTemplateInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\CardRowThreeItemsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\CardRowTwoItemsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\CardTemplateOverrideNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\ClassTemplateInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\DetailsItemInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\DetailsTemplateOverrideNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\FieldReferenceNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\FieldSelectorNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\FirstRowOptionNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\GoogleDateTimeNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\GroupingInfoNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\ImageModuleDataNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\ImageNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\ImageUriNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\LatLongPointNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\LinksModuleDataNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\ListTemplateOverrideNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\LocalizedStringNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\MerchantLocationNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\MessageNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\ModuleViewConstraintsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\MoneyNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\PassConstraintsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\ReviewNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\RotatingBarcodeNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\RotatingBarcodeTotpDetailsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\RotatingBarcodeTotpDetailsTotpParametersNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\RotatingBarcodeValuesNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\SaveRestrictionsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\SecurityAnimationNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\TemplateItemNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\TextModuleDataNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\TimeIntervalNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\TranslatedStringNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\UriNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Shared\ValueAddedModuleDataNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\ActivationOptionsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\ActivationStatusNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\DeviceContextNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\PurchaseDetailsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\TicketCostNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\TicketLegNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\TicketRestrictionsNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\TicketSeatNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\TransitClassNormalizer;
use Jolicode\WalletKit\Pass\Android\Normalizer\Transit\TransitObjectNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\BarcodeNormalizer as AppleBarcodeNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\BeaconNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\FieldNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\LocationNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\NfcNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\PassNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\PassStructureNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\PersonalizationNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\RelevantDateNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagsNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\CurrencyAmountNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\EventDateInfoNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\PersonNameComponentsNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\SeatNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\SemanticLocationNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\SemanticTagType\WifiNetworkNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassDateInformationNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassImageNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassImagesNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassImageUrlEntryNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformation\UpcomingPassUrlsNormalizer;
use Jolicode\WalletKit\Pass\Apple\Normalizer\UpcomingPassInformationEntryNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\BoardingPass\BoardingPassAttributesNormalizer as SamsungBoardingPassAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\CardDataNormalizer as SamsungCardDataNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\CardNormalizer as SamsungCardNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\CardTemplateNormalizer as SamsungCardTemplateNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Coupon\CouponAttributesNormalizer as SamsungCouponAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\DigitalId\DigitalIdAttributesNormalizer as SamsungDigitalIdAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\EventTicket\EventTicketAttributesNormalizer as SamsungEventTicketAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\EventTicket\SamsungRelatedCouponNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Generic\GenericAttributesNormalizer as SamsungGenericAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\GiftCard\GiftCardAttributesNormalizer as SamsungGiftCardAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\LocalizationNormalizer as SamsungLocalizationNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Loyalty\LoyaltyAttributesNormalizer as SamsungLoyaltyAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\PayAsYouGo\PayAsYouGoAttributesNormalizer as SamsungPayAsYouGoAttributesNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\LocationNormalizer as SamsungLocationNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungBarcodeNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungDateDetailsNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFileNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungImageNormalizer;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungProvisionNormalizer;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Serializer;

final class WalletSerializerFactory
{
    public static function create(): Serializer
    {
        return new Serializer([
            new PassNormalizer(),
            new PersonalizationNormalizer(),
            new PassStructureNormalizer(),
            new FieldNormalizer(),
            new AppleBarcodeNormalizer(),
            new NfcNormalizer(),
            new LocationNormalizer(),
            new BeaconNormalizer(),
            new RelevantDateNormalizer(),
            new SemanticTagsNormalizer(),
            new SeatNormalizer(),
            new PersonNameComponentsNormalizer(),
            new CurrencyAmountNormalizer(),
            new SemanticLocationNormalizer(),
            new EventDateInfoNormalizer(),
            new WifiNetworkNormalizer(),
            new UpcomingPassInformationEntryNormalizer(),
            new UpcomingPassDateInformationNormalizer(),
            new UpcomingPassUrlsNormalizer(),
            new UpcomingPassImagesNormalizer(),
            new UpcomingPassImageNormalizer(),
            new UpcomingPassImageUrlEntryNormalizer(),
            new TranslatedStringNormalizer(),
            new LocalizedStringNormalizer(),
            new ImageUriNormalizer(),
            new ImageNormalizer(),
            new GoogleBarcodeNormalizer(),
            new RotatingBarcodeNormalizer(),
            new RotatingBarcodeTotpDetailsNormalizer(),
            new RotatingBarcodeTotpDetailsTotpParametersNormalizer(),
            new RotatingBarcodeValuesNormalizer(),
            new MoneyNormalizer(),
            new GoogleDateTimeNormalizer(),
            new TimeIntervalNormalizer(),
            new MessageNormalizer(),
            new LatLongPointNormalizer(),
            new TextModuleDataNormalizer(),
            new UriNormalizer(),
            new LinksModuleDataNormalizer(),
            new ImageModuleDataNormalizer(),
            new GroupingInfoNormalizer(),
            new PassConstraintsNormalizer(),
            new MerchantLocationNormalizer(),
            new ModuleViewConstraintsNormalizer(),
            new ValueAddedModuleDataNormalizer(),
            new SaveRestrictionsNormalizer(),
            new ReviewNormalizer(),
            new CallbackOptionsNormalizer(),
            new SecurityAnimationNormalizer(),
            new AppTargetNormalizer(),
            new AppLinkInfoNormalizer(),
            new AppLinkDataNormalizer(),
            new ExpiryNotificationNormalizer(),
            new UpcomingNotificationNormalizer(),
            new NotificationsNormalizer(),
            new GenericClassNormalizer(),
            new GenericObjectNormalizer(),
            new LoyaltyPointsBalanceNormalizer(),
            new LoyaltyPointsNormalizer(),
            new LoyaltyClassNormalizer(),
            new LoyaltyObjectNormalizer(),
            new OfferClassNormalizer(),
            new OfferObjectNormalizer(),
            new GiftCardClassNormalizer(),
            new GiftCardObjectNormalizer(),
            new EventSeatNormalizer(),
            new EventReservationInfoNormalizer(),
            new EventVenueNormalizer(),
            new EventDateTimeNormalizer(),
            new EventTicketClassNormalizer(),
            new EventTicketObjectNormalizer(),
            new AirportInfoNormalizer(),
            new FlightCarrierNormalizer(),
            new FlightHeaderNormalizer(),
            new FrequentFlyerInfoNormalizer(),
            new ReservationInfoNormalizer(),
            new BoardingAndSeatingInfoNormalizer(),
            new BoardingAndSeatingPolicyNormalizer(),
            new FlightClassNormalizer(),
            new FlightObjectNormalizer(),
            new TicketSeatNormalizer(),
            new TicketLegNormalizer(),
            new TicketRestrictionsNormalizer(),
            new TicketCostNormalizer(),
            new PurchaseDetailsNormalizer(),
            new ActivationStatusNormalizer(),
            new TransitClassNormalizer(),
            new TransitObjectNormalizer(),
            new ActivationOptionsNormalizer(),
            new DeviceContextNormalizer(),
            new DiscoverableProgramNormalizer(),
            new DiscoverableProgramMerchantSignupInfoNormalizer(),
            new DiscoverableProgramMerchantSigninInfoNormalizer(),
            new ClassTemplateInfoNormalizer(),
            new CardBarcodeSectionDetailsNormalizer(),
            new BarcodeSectionDetailNormalizer(),
            new CardTemplateOverrideNormalizer(),
            new CardRowTemplateInfoNormalizer(),
            new CardRowOneItemNormalizer(),
            new CardRowTwoItemsNormalizer(),
            new CardRowThreeItemsNormalizer(),
            new TemplateItemNormalizer(),
            new FieldSelectorNormalizer(),
            new FieldReferenceNormalizer(),
            new DetailsTemplateOverrideNormalizer(),
            new DetailsItemInfoNormalizer(),
            new ListTemplateOverrideNormalizer(),
            new FirstRowOptionNormalizer(),
            new SamsungImageNormalizer(),
            new SamsungBarcodeNormalizer(),
            new SamsungLocationNormalizer(),
            new SamsungProvisionNormalizer(),
            new SamsungFileNormalizer(),
            new SamsungDateDetailsNormalizer(),
            new SamsungRelatedCouponNormalizer(),
            new SamsungBoardingPassAttributesNormalizer(),
            new SamsungEventTicketAttributesNormalizer(),
            new SamsungCouponAttributesNormalizer(),
            new SamsungGiftCardAttributesNormalizer(),
            new SamsungLoyaltyAttributesNormalizer(),
            new SamsungGenericAttributesNormalizer(),
            new SamsungDigitalIdAttributesNormalizer(),
            new SamsungPayAsYouGoAttributesNormalizer(),
            new \Jolicode\WalletKit\Pass\Samsung\Normalizer\DigitalKey\DigitalKeyAttributesNormalizer(),
            new \Jolicode\WalletKit\Pass\Samsung\Normalizer\Reservation\ReservationAttributesNormalizer(),
            new \Jolicode\WalletKit\Pass\Samsung\Normalizer\TransitCard\TransitCardAttributesNormalizer(),
            new \Jolicode\WalletKit\Pass\Samsung\Normalizer\Clip\ClipAttributesNormalizer(),
            new SamsungLocalizationNormalizer(),
            new SamsungCardDataNormalizer(),
            new SamsungCardNormalizer(),
            new SamsungCardTemplateNormalizer(),
            new IssuerNormalizer(),
            new IssuerContactInfoNormalizer(),
            new SmartTapMerchantDataNormalizer(),
            new AuthenticationKeyNormalizer(),
            new SmartTapNormalizer(),
            new IssuerToUserInfoNormalizer(),
            new SignUpInfoNormalizer(),
            new PermissionsNormalizer(),
            new PermissionNormalizer(),
            new GoogleWalletPairNormalizer(),
        ], [
            new JsonEncoder(),
        ]);
    }
}
