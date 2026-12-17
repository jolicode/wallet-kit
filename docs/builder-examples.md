# Wallet Kit — Builder examples

## Contents

- [Shared context (dual-platform examples)](#shared-context-dual-platform-examples)
- [Apple-only and Google-only snippets](#apple-only-and-google-only-snippets)
- [1. Generic pass](#1-generic-pass)
- [2. Offer / coupon](#2-offer--coupon)
- [3. Loyalty / store card](#3-loyalty--store-card)
- [4. Event ticket](#4-event-ticket)
- [5. Flight (boarding pass)](#5-flight-boarding-pass)
- [6. Transit (bus, rail, ferry, …)](#6-transit-bus-rail-ferry-)
- [7. Gift card](#7-gift-card)
- [Samsung-only card types](#samsung-only-card-types)
- [From a Pass Designer template](#from-a-pass-designer-template)
- [Portable options (all builders)](#portable-options-all-builders)
  - [Google-specific options](#google-specific-options)
- [Limitations](#limitations)

This page shows one **end-to-end example** per vertical supported by [`WalletPass`](../src/Builder/WalletPass.php). Examples below use a **dual-platform** context; you can target any combination by chaining [`->withApple(...)`](../src/Builder/WalletPlatformContext.php), [`->withGoogle(...)`](../src/Builder/WalletPlatformContext.php), and/or [`->withSamsung(...)`](../src/Builder/WalletPlatformContext.php).

After `build()`, you get a [`BuiltWalletPass`](../src/Builder/BuiltWalletPass.php):

- `$built->apple()` → Apple [`Pass`](../src/Pass/Apple/Model/Pass.php) for `pass.json` (throws [`ApplePassNotAvailableException`](../src/Exception/ApplePassNotAvailableException.php) if the context had no Apple slice)
- `$built->google()->issuerClass` / `$built->google()->passObject` → Google class and object (throws [`GoogleWalletPairNotAvailableException`](../src/Exception/GoogleWalletPairNotAvailableException.php) if there was no Google slice)
- `$built->samsung()` → Samsung [`Card`](../src/Pass/Samsung/Model/Card.php) envelope (throws [`SamsungCardNotAvailableException`](../src/Exception/SamsungCardNotAvailableException.php) if there was no Samsung slice). The card is built and validated on this first call, from a snapshot of the builder taken by `build()`: missing Samsung fields don't block `apple()` / `google()`.

Serialize with **Symfony Serializer** — [`WalletSerializerFactory::create()`](../src/Builder/WalletSerializerFactory.php) registers every normalizer this package ships.

---

## Shared context (dual-platform examples)

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;

$context = (new WalletPlatformContext())
    ->withApple(
        teamIdentifier: 'YOUR_TEAM_ID',
        passTypeIdentifier: 'pass.com.example.app',
        serialNumber: 'UNIQUE-SERIAL-001',
        organizationName: 'Example Airlines',
        description: 'Boarding pass SFO → LHR',
    )
    ->withGoogle(
        classId: '3388000000012345.example_flight_class',
        objectId: '3388000000012345.example_flight_object',
        // DRAFT classes cannot hold objects; UNDER_REVIEW (the default) is the only other value accepted on insert.
        defaultReviewStatus: ReviewStatusEnum::UNDER_REVIEW,
        defaultObjectState: StateEnum::ACTIVE,
    );
```

---

## Apple-only and Google-only snippets

**Apple-only** (no Google or Samsung needed). After `build()`, use only `$built->apple()`; `$built->google()` and `$built->samsung()` throw.

```php
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericTypeEnum;

$appleContext = (new WalletPlatformContext())->withApple(
    teamIdentifier: 'YOUR_TEAM_ID',
    passTypeIdentifier: 'pass.com.example.app',
    serialNumber: 'SN-APPLE-ONLY',
    organizationName: 'Example Org',
    description: 'Membership',
);

$built = WalletPass::generic($appleContext)
    ->withPassStructure(new PassStructure(
        primaryFields: [new Field(key: 'member', value: 'Jane', label: 'Member')],
    ))
    ->withGenericType(GenericTypeEnum::GYM_MEMBERSHIP)
    ->build();

$pass = $built->apple();
```

**Google-only** (requires `issuerName` for class payloads when no Apple context provides an organization name). After `build()`, use `$built->google()`; `$built->apple()` throws. You can still call `addAppleBarcode()` to supply a barcode for the Google object.

```php
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;

$googleContext = (new WalletPlatformContext())->withGoogle(
    classId: '3388000000012345.example_offer_class',
    objectId: '3388000000012345.example_offer_object',
    issuerName: 'Example Shop',
);

$built = WalletPass::offer(
    $googleContext,
    title: '10% off',
    provider: 'Example Shop',
    redemptionChannel: RedemptionChannelEnum::INSTORE,
)->addAppleBarcode(new Barcode(
    altText: 'Promo',
    format: BarcodeFormatEnum::QR,
    message: 'SAVE10',
    messageEncoding: 'utf-8',
))->build();

$pair = $built->google();
```

**Samsung-only** (Samsung requires `appLinkLogo`, `appLinkName`, `appLinkData` on every card type except generic, and a non-empty `providerName`: pass it to `withSamsung()` or let it fall back to the Apple organization name / Google issuer name). Coupons also need a main image and an expiry, taken from the validity window end. After `build()`, use `$built->samsung()`; `$built->apple()` and `$built->google()` throw.

```php
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;

$samsungContext = (new WalletPlatformContext())->withSamsung(
    refId: 'coupon-samsung-001',
    appLinkLogo: 'https://example.com/logo.png',
    appLinkName: 'Example Shop',
    appLinkData: 'https://example.com',
    providerName: 'Example Shop',
);

$built = WalletPass::offer(
    $samsungContext,
    title: '10% off',
    provider: 'Example Shop',
    redemptionChannel: RedemptionChannelEnum::INSTORE,
)->addAppleBarcode(new Barcode(
    altText: 'Promo',
    format: BarcodeFormatEnum::QR,
    message: 'SAVE10',
    messageEncoding: 'utf-8',
))
    ->withGoogleValidityWindow('2026-04-01T00:00:00Z', '2026-06-30T23:59:59Z') // Samsung expiry
    ->withSamsungMainImage('https://example.com/coupon.png')
    ->build();

$card = $built->samsung();
```

**All three platforms** — Apple + Google + Samsung in a single build.

```php
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;

$allContext = (new WalletPlatformContext())
    ->withApple(
        teamIdentifier: 'YOUR_TEAM_ID',
        passTypeIdentifier: 'pass.com.example.app',
        serialNumber: 'SN-ALL-001',
        organizationName: 'Example Shop',
        description: 'Promotional offer',
    )
    ->withGoogle(
        classId: '3388000000012345.example_offer_class',
        objectId: '3388000000012345.example_offer_object',
        defaultReviewStatus: ReviewStatusEnum::UNDER_REVIEW,
        defaultObjectState: StateEnum::ACTIVE,
    )
    ->withSamsung(
        refId: 'offer-samsung-001',
        appLinkLogo: 'https://example.com/logo.png',
        appLinkName: 'Example Shop',
        appLinkData: 'https://example.com',
    );

$built = WalletPass::offer($allContext, '20% off', 'Example Shop', RedemptionChannelEnum::BOTH)
    ->withGoogleValidityWindow('2026-04-01T00:00:00Z', '2026-06-30T23:59:59Z')
    ->withSamsungMainImage('https://example.com/coupon.png')
    ->build();

$applePass = $built->apple();
$googlePair = $built->google();
$samsungCard = $built->samsung();
```

---

## 1. Generic pass

**Use case:** membership card, insurance card, or any pass that does not fit a specialized vertical.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;

$built = WalletPass::generic($context)
    ->withPassStructure(new PassStructure(
        primaryFields: [
            new Field(key: 'member', value: 'Jane Doe', label: 'Member'),
        ],
        secondaryFields: [
            new Field(key: 'id', value: 'MEM-8842', label: 'ID'),
        ],
    ))
    ->withGenericType(GenericTypeEnum::GYM_MEMBERSHIP)
    ->withGoogleCardTitle('Gym membership')   // Google cardTitle (defaults to the organization name)
    ->withGoogleHeader('Jane Doe')            // Google header (defaults to the Apple description)
    ->addAppleBarcode(new Barcode(
        altText: 'Member ID',
        format: BarcodeFormatEnum::QR,
        message: 'MEM8842',
        messageEncoding: 'utf-8',
    ))
    ->withBackgroundColor(Color::fromHex('#1a237e'))
    ->withGrouping('membership-2026', 0)
    ->build();
```

---

## 2. Offer / coupon

**Use case:** promotional offer redeemable in store, online, or both.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;

$built = WalletPass::offer(
    $context,
    title: '20% off next visit',
    provider: 'Example Coffee',
    redemptionChannel: RedemptionChannelEnum::INSTORE,
)
    ->withBackgroundColor(Color::fromRgbString('rgb(40, 80, 120)'))
    ->addAppleBarcode(new Barcode(
        altText: 'Promo',
        format: BarcodeFormatEnum::PDF417,
        message: 'PROMO-2026-04',
        messageEncoding: 'iso-8859-1',
    ))
    ->withGoogleValidityWindow('2026-04-01T00:00:00+02:00', '2026-06-30T23:59:59+02:00')
    ->withDetails('Valid on any hot drink.')       // Google class details, Apple secondary field
    ->withFinePrint('One per customer and visit.') // Google class finePrint, Apple back field
    ->build();
```

The Samsung coupon `expiry` is the end of the Google validity window, else the Apple expiration date (`withAppleExpiration()`). Give dates with a UTC offset: Samsung reads a date without one as UTC, and both setters throw an `InvalidDateException` for a date they can't parse. The provider is the first secondary field on Apple, which shows a single primary field (the offer).

---

## 3. Loyalty / store card

**Use case:** points program or store loyalty card (Apple `storeCard`, Google `Loyalty`).

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletPass;

$built = WalletPass::loyalty($context, programName: 'Gold Rewards')
    ->withProgramLogo('https://example.com/gold-logo.png') // required by Google loyalty classes
    ->withAccount(accountName: 'Alex Martin', accountId: 'GLD-991122')
    ->withAppleWebService(
        url: 'https://api.example.com/v1/passes/',
        authenticationToken: 'opaque-shared-secret-at-least-16-chars',
    )
    ->withGrouping('loyalty-tier-gold', 2)
    ->withPoints('Points', 1250)                     // Google loyaltyPoints, Apple header field
    ->build();
```

On Apple, the account ID is a secondary `account` field, the points balance a header `points` field and the secondary points (`withSecondaryLoyaltyPoints()`) a secondary `secondaryPoints` field (with its `currencyCode` for a money balance), and the `membershipProgramName` / `membershipProgramNumber` semantic tags are filled.

---

## 4. Event ticket

**Use case:** concert, match, or venue ticket.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;

$built = WalletPass::eventTicket($context, eventName: 'Indie Fest 2026')
    ->withVenue('Main Hall', '1 Music Street, Paris')                    // Google EventVenue, Apple venue fields + semantics
    ->withEventDateTime(                                                  // Google EventDateTime, Samsung start/end, Apple date field, relevantDates + semantics
        new \DateTimeImmutable('2026-07-20T20:00:00+02:00'),
        new \DateTimeImmutable('2026-07-20T23:30:00+02:00'),
        doorsOpen: new \DateTimeImmutable('2026-07-20T19:00:00+02:00'),
    )
    ->withTicketHolderName('Sam Rivera')
    ->withTicketNumber('EVT-7F3A-9910')                                  // Samsung reservationNumber (required)
    ->withIssueDate(new \DateTimeImmutable('2026-05-02T14:00:00+02:00'))  // Samsung issueDate (default: validity start, then now)
    ->withSamsungSubType(CardSubTypeEnum::PERFORMANCES)                  // performances (default), sports, movies, entrances, others
    ->addAppleBarcode(new Barcode(
        altText: 'Entry',
        format: BarcodeFormatEnum::QR,
        message: 'EVT7F3A9910',
        messageEncoding: 'utf-8',
    ))
    ->build();
```

On Apple, the venue and start date are auxiliary fields, doors open and the venue address are back fields, the pass is relevant from doors open (or the start) to the end, and the `eventName`, `eventStartDate`, `eventEndDate`, `venueName`, `venueDoorsOpenDate` and `attendeeName` semantic tags are filled.

---

## 5. Flight (boarding pass)

**Use case:** airline boarding pass (Apple `boardingPass` with air transit, Google `Flight`).

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Flight\AirportInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\BoardingAndSeatingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightCarrier;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightHeader;
use Jolicode\WalletKit\Pass\Android\Model\Flight\ReservationInfo;

$built = WalletPass::flight(
    $context,
    passengerName: 'Jordan Smith',
    reservationInfo: new ReservationInfo(
        confirmationCode: 'XK4P2Q',
        eticketNumber: '0123456789',
    ),
    flightHeader: new FlightHeader(
        carrier: new FlightCarrier(carrierIataCode: 'ZZ'),
        flightNumber: '412',
    ),
    origin: new AirportInfo(airportIataCode: 'CDG', gate: 'K42'),
    destination: new AirportInfo(airportIataCode: 'JFK', terminal: '4'),
)
    // Required by Google (sent as local airport time, without offset). Apple keeps the offset, so give the
    // origin airport's time zone: it feeds the departure field, relevantDates and semantic tags.
    // Samsung also requires it (estimatedOrActualStartDate + its "UTC+02:00" offset, taken from the date).
    ->withLocalScheduledDepartureDateTime(new \DateTimeImmutable('2026-08-15T10:30:00', new \DateTimeZone('Europe/Paris')))
    // Optional times: Google local times (localScheduledArrivalDateTime, localBoardingDateTime,
    // localGateClosingDateTime), Samsung times with their UTC offset, Apple semantic tags.
    // Give them in the local airport's time zone.
    ->withArrivalDateTime(new \DateTimeImmutable('2026-08-15T12:55:00', new \DateTimeZone('America/New_York')))
    ->withBoardingDateTime(new \DateTimeImmutable('2026-08-15T09:50:00', new \DateTimeZone('Europe/Paris')))
    ->withGateClosingDateTime(new \DateTimeImmutable('2026-08-15T10:10:00', new \DateTimeZone('Europe/Paris')))
    ->withBoardingAndSeatingInfo(new BoardingAndSeatingInfo(
        boardingGroup: '2',
        seatNumber: '14A',          // required by Samsung boarding passes
        seatClass: 'Economy',
        sequenceNumber: '042',
    ))
    ->withForegroundColor(Color::fromHex('#ffffff'))
    ->build();
```

On Apple, origin and destination show the IATA code (or the airport name; the field is left out when neither is known), the header shows the flight number and departure time, the auxiliary fields show gate, boarding group, seat and class, the pass is relevant at departure, and flight semantic tags are filled (`airlineCode`, `flightNumber` when numeric, `flightCode`, `departure*` / `destination*` airport, gate and terminal, `departureLocationTimeZone` / `destinationLocationTimeZone` for a named time zone, `originalDepartureDate`, `originalBoardingDate`, `originalArrivalDate`, `boardingGroup`, `boardingSequenceNumber`, `confirmationNumber`, `seats`).

---

## 6. Transit (bus, rail, ferry, …)

**Use case:** ground or sea transit ticket (Apple `boardingPass` with mapped `transitType`, Google `Transit`).

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\PersonNameComponents;

$built = WalletPass::transit(
    $context,
    transitType: TransitTypeEnum::RAIL,
    tripType: TripTypeEnum::ONE_WAY,
)
    ->withLogo('https://example.com/operator-logo.png') // required by Google transit classes (and Samsung providerLogo)
    ->withTicketNumber('TCK-RAIL-884499')
    ->withTitle('Paris → Lyon')                           // Samsung title
    ->withRoute('Paris Gare de Lyon', 'Lyon Part-Dieu')   // Samsung departName / arriveName
    ->withSeatNumber('12')                                // Samsung seatNumber (required)
    ->withPassengerName('Alex Martin', new PersonNameComponents(familyName: 'Martin', givenName: 'Alex')) // Google passengerNames, Samsung user, Apple field + semantic tag
    ->withDepartureDateTime(new \DateTimeImmutable('2026-08-15T08:04:00', new \DateTimeZone('Europe/Paris'))) // Samsung start date + UTC offset, Apple relevant date
    ->withBoardingDateTime(new \DateTimeImmutable('2026-08-15T07:50:00', new \DateTimeZone('Europe/Paris')))
    ->withArrivalDateTime(new \DateTimeImmutable('2026-08-15T10:00:00', new \DateTimeZone('Europe/Paris')))   // Samsung end date + UTC offset
    ->withGoogleObjectState(StateEnum::ACTIVE)
    ->build();
```

On Apple, the header shows the departure time, the primary fields the origin and destination (the ticket number when no route is set), the secondary field the passenger, the auxiliary fields the seat, boarding and arrival times, and the back the ticket number. The semantic tags `departureStationName`, `destinationStationName`, `original*Date`, `*LocationTimeZone`, `seats`, `passengerName`, `transitProvider` (the Apple organization name) and `confirmationNumber` are filled. On Google, the route, times (local, without offset) and seat fill the object `ticketLeg`. Google requires the leg's origin, and its departure time unless the object has a validity interval. So the leg is sent only when `withRoute()` sets an origin and either `withDepartureDateTime()` or `withGoogleValidityWindow()` / `withGoogleValidTimeInterval()` (with at least one bound) is called. Otherwise it is left out, and the seat, destination and arrival only appear on Apple and Samsung. Use `mutateGoogle()` for a custom leg, for example one with station codes.

Google `TransitTypeEnum` cases (`BUS`, `RAIL`, `TRAM`, `FERRY`, …) are mapped to the closest Apple [`TransitTypeEnum`](../src/Pass/Apple/Model/TransitTypeEnum.php) (for example `RAIL` / `TRAM` → `TRAIN`).

---

## 7. Gift card

**Use case:** Google **Gift card** object. Apple has no dedicated gift-card type: the builder emits a **`storeCard`** with card-oriented fields.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Common\Color;

$built = WalletPass::giftCard($context, cardNumber: '6034932523842700')
    ->withPin('4829')                                // Google pin, Samsung barcode.pin
    ->withBalanceMicros(25_000_000, 'EUR')           // Google balance, Apple header field + balance semantic tag
    ->withBackgroundColor(Color::fromHex('#4e342e')) // Google class color (objects have none)
    ->build();
```

Without an Apple barcode, the Samsung card shows the card number as a serial number (`barcode.serialType: SERIALNUMBER`).

---

## Samsung-only card types

Samsung Wallet card types with no Apple or Google counterpart have their own builders under [`Builder\Samsung`](../src/Builder/Samsung/). They require a context with a Samsung slice (otherwise the constructor throws [`SamsungPlatformContextRequiredException`](../src/Exception/SamsungPlatformContextRequiredException.php)), and the built pass only holds the Samsung card: `$built->apple()` and `$built->google()` throw.

| Entry point | Card type | Required arguments | Main options | Sub-types |
|---|---|---|---|---|
| `WalletPass::samsungIdCard()` | `idcard` | title, holder name, identifier, issue date, `csInfo` | `withIdPhoto()`, `withDocument()` (up to 5), `withProvision()`, `withExpiry()` | employees, nationals, students, drivers, guests, others |
| `WalletPass::samsungPayAsYouGo()` | `payasyougo` | title | `withProvision()`, `withIdentifier()`, `withGrade()` | evcharges, others |
| `WalletPass::samsungDigitalKey()` | `digitalkey` | title, issue date, `csInfo` | `withKeyId()`, `withKeyStatus()`, `withHolderName()`, `withProvision()`, `withExpiry()` | doors, hotels, cars, others |
| `WalletPass::samsungReservation()` | `reservation` | title, reservation number, full/first/last name, phone number, main image | `withStartDateDetails()`, `withEndDateDetails()`, `withArrival()` | rentalcars, restaurants, accommodations, etickets, taxis, activities, others |
| `WalletPass::samsungTransitCard()` | `transitcard` | title | `withTrips()`, `withBalance()`, `withTotpBarcode()` | others |
| `WalletPass::samsungClip()` | `clip` | title, main image, start date, time zone | `withEndDate()`, `withDestination()` | businesstrips, trips, others |

Every Samsung-only builder also has `withSubType()` (default `others`; a sub-type Samsung does not allow for the card type throws `InvalidPayloadException`), `withSamsungBarcode()` (defaults to the first `addAppleBarcode()`; pay-as-you-go cards have no barcode), `withSamsungLogo()`, `withSamsungNotice()`, `withBackgroundColor()`, `withForegroundColor()` (font color) and `mutateSamsung()` for any other attribute. Dates accept a `\DateTimeInterface` or epoch milliseconds. The provider name comes from the Samsung context (`providerName`), then the Apple organization name, then the Google issuer name; `appLinkLogo` / `appLinkName` / `appLinkData` come from the Samsung context (required by pay-as-you-go, reservation, transit and clip cards).

```php
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungDateDetails;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungFile;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;

$context = (new WalletPlatformContext())->withSamsung(
    refId: 'ref-123',
    appLinkLogo: 'https://example.com/app-logo.png',
    appLinkName: 'Example',
    appLinkData: 'https://example.com/app',
    providerName: 'Example Corp',
);

// Employee ID card with a photo and a provisioning payload.
$card = WalletPass::samsungIdCard($context, 'Employee ID', 'Alex Martin', 'EMP-001', new \DateTimeImmutable('2026-01-05'), '{"call":"+33100000000"}')
    ->withSubType(CardSubTypeEnum::EMPLOYEES)
    ->withIdPhoto(new SamsungFile(base64_encode($photo), 'jpeg'))
    ->withProvision(new SamsungProvision($accessData))
    ->withSamsungLogo('https://example.com/logo.png')
    ->build()
    ->samsung();

// Restaurant reservation with local start time and an arrival.
$card = WalletPass::samsungReservation($context, 'Dinner', 'R-42', 'Alex Martin', 'Alex', 'Martin', '+33600000000', 'https://example.com/restaurant.png')
    ->withSubType(CardSubTypeEnum::RESTAURANTS)
    ->withStartDateDetails(new \DateTimeImmutable('2026-12-20 20:00', new \DateTimeZone('Europe/Paris')), new SamsungDateDetails(zoneId: 'Europe/Paris'))
    ->build()
    ->samsung();

// Transit card whose QR code the device regenerates with TOTP.
$card = WalletPass::samsungTransitCard($context, 'City Pass')
    ->withTrips(totalTrips: 10, remainingTrips: 7)
    ->withTotpBarcode($totpSecret, 'BASE32')
    ->build()
    ->samsung();
```

---

## Portable options (all builders)

These methods come from [`CommonWalletBuilderTrait`](../src/Builder/CommonWalletBuilderTrait.php) and are available on every vertical builder:

| Method | Role |
|--------|------|
| `addAppleBarcode` | Adds a barcode on the Apple pass; the **first** one is mirrored on Google and Samsung unless you override. Formats: QR, PDF417, Aztec, Code 128, Code 39, Codabar, EAN-13, Interleaved 2 of 5 (Google only has ITF-14, so an I2of5 message should be 14 digits). |
| `withGoogleBarcodeOverride` | Forces the Google object barcode. |
| `withBackgroundColor` | Single color: `Color::fromRgbString('rgb(40, 80, 120)')` renders Apple RGB, Google class hex and Samsung `bgColor`. |
| `withForegroundColor` | Apple `foregroundColor`; also picks the Samsung `fontColor` (`light` for a light foreground, `dark` otherwise). |
| `withLabelColor` | Apple-only styling. |
| `withGrouping` | Apple `groupingIdentifier` + Google `GroupingInfo`. |
| `withAppleWebService` | Apple pass update web service URL and token (overrides the context's `webServiceURL` / `authenticationToken`). |
| `withAppleAuthenticationToken` | Per-pass token completing a Web Service URL set on the context (e.g. by the Symfony bundle). Apple requires URL and token together, the URL over HTTPS and the token at least 16 characters. A URL without a token throws; a token without a URL (e.g. the bundle could not generate one from the CLI) is ignored and the pass has no Web Service. |
| `addAppleRelevantDate` | Adds a [`RelevantDate`](../src/Pass/Apple/Model/RelevantDate.php) (`RelevantDate::at()` / `::between()`, iOS 18+). Replaces the dates the event ticket and flight builders derive. |
| `addAppleLocation` / `withAppleMaxDistance` | Apple relevant [`Location`](../src/Pass/Apple/Model/Location.php)s (at most 10, more throws `InvalidPayloadException`) and `maxDistance` in meters. |
| `withAppleSemantics` | Pass-level [`SemanticTags`](../src/Pass/Apple/Model/SemanticTags.php). Each non-null tag overrides the one the vertical derives (event, flight, transit, loyalty, gift card balance); the other derived tags stay. |
| `withAppleRelevantDate` | Legacy single `relevantDate` (W3C date), read by iOS 17 and earlier; set it next to `addAppleRelevantDate()` to support every version. |
| `addAppleBeacon` | Apple relevant [`Beacon`](../src/Pass/Apple/Model/Beacon.php)s (at most 10, more throws `InvalidPayloadException`). |
| `withAppleNfc` | Apple [`Nfc`](../src/Pass/Apple/Model/Nfc.php) payload (Value Added Services; needs an NFC-enabled certificate). |
| `withAppleLogoText` / `withAppleSharingProhibited` | Apple `logoText` and `sharingProhibited`. |
| `withApplePreferredStyleSchemes` | Apple `preferredStyleSchemes` (iOS 26+), e.g. `['posterEventTicket', 'eventTicket']` for a poster event ticket with a classic fallback. |
| `withAppleAppLaunchUrl` / `withAppleAssociatedStoreIdentifiers` | Associated app hints (Apple). |
| `withAppleExpiration` | Apple expiration / voided. Also sets the Samsung card `state` (see below). A date without a UTC offset is read as UTC; an unparsable one throws `InvalidDateException`. |
| `withGoogleValidTimeInterval` / `withGoogleValidityWindow` | Google validity window (`withGoogleValidityWindow(null, null)` removes it; an unparsable date throws `InvalidDateException`). |
| `withGoogleReviewStatus` / `withGoogleObjectState` | Overrides context defaults for Google class/object lifecycle. |
| `withAppLinkData` / `withGoogleLinksModuleData` | App deep links, and links on the Google **object** (only this holder sees them). |
| `withGoogleClassLinksModuleData` | Links on the Google **class**, shown on every pass of the class (FAQ, terms…). |
| `withSamsungMainImage` / `withSamsungLogo` / `withSamsungNotice` | Samsung `mainImg`, `logoImage`/`providerLogo` (dark/light variants default to the main URL) and `noticeDesc` (defaults to the Apple description). |
| `addGoogleMessage` / `addGoogleImageModule` / `addGoogleTextModule` | Google messages and modules, on the object (default) or on the class (`onClass: true`). |
| `withGoogleSmartTap` | Google Smart Tap redemption value (object) and redemption issuers (class). |
| `withGoogleClassTemplateInfo` | Google card/details/list layout (`ClassTemplateInfo`). |
| `mutateApple(callable)` | Escape hatch to tweak the Apple `Pass` before `build()` returns. |
| `withGoogleCallbackOptions` / `withGoogleSecurityAnimation` / `withGoogleViewUnlockRequirement` | Google class `callbackOptions`, `securityAnimation` and `viewUnlockRequirement`. |
| `withGoogleRotatingBarcode` / `withGoogleSaveRestrictions` | Google object `rotatingBarcode` and `saveRestrictions`. |
| `withGoogleHeroImage` | Google `heroImage` on the class (not on Generic, whose class has none) and on the object. |
| `withGoogleLogo(uri, wideUri)` | Google logo and wide logo, mapped per vertical (see below). |
| `mutateGoogle(callable)` | Escape hatch to tweak the Google class/object pair before `build()` returns, for fields no setter covers. It runs after every setter, so it wins. |
| `mutateSamsung(callable)` | Escape hatch to tweak the Samsung `Card` before the first `$built->samsung()` call returns it. |

### Required inputs

Each platform rejects payloads with missing required fields, so the builder throws a [`MissingRequiredFieldException`](../src/Exception/MissingRequiredFieldException.php) (naming the field and the setter to call) instead of returning one: `build()` for Apple and Google, `$built->samsung()` for Samsung. The checks run **after** `mutateGoogle()` / `mutateSamsung()`, so a mutator can also supply a field.

| Platform | Vertical | Required input |
|----------|----------|----------------|
| Google | Loyalty | `withProgramLogo()` or `withGoogleLogo()` |
| Google | Transit | `withLogo()` or `withGoogleLogo()` |
| Google | Flight | `withLocalScheduledDepartureDateTime()` or a validity window start |
| Samsung | all but generic | `appLinkLogo`, `appLinkName`, `appLinkData` on `withSamsung()`; a provider name |
| Samsung | Offer (coupon) | `withSamsungMainImage()`, validity window end or `withAppleExpiration()` (expiry) |
| Samsung | Event ticket | `withSamsungMainImage()`, `withSamsungLogo()`, `withTicketNumber()`, `withEventDateTime()` or validity start, a notice, and `withSamsungSubType()` only takes the ticket sub-types (`InvalidPayloadException` otherwise) |
| Samsung | Generic | `withSamsungMainImage()`, a notice |
| Samsung | Flight | `withSamsungLogo()`, a seat number and class (`BoardingAndSeatingInfo::$seatNumber` / `$seatClass`), a confirmation code, a flight number, `withLocalScheduledDepartureDateTime()` or a validity window start, `withArrivalDateTime()` or a validity window end, origin and destination names (airport name override or IATA code), origin and destination IATA codes and the origin terminal |
| Samsung | Transit | `withLogo()` or `withSamsungLogo()`, `withSeatNumber()`, `withTicketNumber()` |

### Samsung barcodes

The Samsung barcode is the first Apple barcode (`addAppleBarcode()`). Event tickets, generic cards and reservations only render `CODE_128` and `QR_CODE`, boarding passes `CODE_128`, `AZTEC`, `DATA_MATRIX`, `PDF_417` and `QR_CODE`: another format becomes a QR code holding the same message. The Samsung event ticket also gets the seat (`Section 104, Row K, Seat 12` from `withSeat()`), the gate (`entrance`) and the venue (`locations`); gift cards and loyalty cards get their `balance` (`12.5 EUR`, `120`). Flights are titled with the carrier code and flight number (`Flight AF412`, also the `vehicleNumber`).

### Samsung card state

The Samsung `data[].state` follows the pass lifecycle, first match wins: an explicit `withGoogleObjectState()` (`COMPLETED` → `REDEEMED`, `EXPIRED` → `EXPIRED`, `INACTIVE` → `CANCELED`, `ACTIVE` → no state), then `withAppleExpiration(voided: true)` → `CANCELED`, then an Apple expiration date in the past → `EXPIRED`. An active card sends no state. The Google context's `defaultObjectState` is not used. Set `CardData::$state` in `mutateSamsung()` for anything else.

### Google-specific options

The Google options apply to whatever vertical you build. Messages and modules are appended to those the vertical builder already sets; `onClass: true` targets the class, shared by every pass of that class.

`withGoogleSmartTap()` sets `smartTapRedemptionValue` on the object and `redemptionIssuers` on the class; Smart Tap is enabled on the class when issuers are given, unless `$enableSmartTap` says otherwise.

`withGoogleLogo($uri, $wideUri)` lands on the field each vertical uses for its logo:

| Vertical | Logo / wide logo |
|----------|------------------|
| Event ticket, Transit | class `logo` / `wideLogo` |
| Loyalty, Gift card | class `programLogo` / `wideProgramLogo` |
| Offer | class `titleImage` / `wideTitleImage` |
| Generic | object `logo` / `wideLogo` |
| Flight | class `flightHeader.carrier.airlineLogo` / `wideAirlineLogo`, set on a copy of the `FlightHeader` you passed (yours is not modified) |

Transit `withLogo()` and Loyalty `withProgramLogo()` are aliases that keep working (and still feed the Samsung logo fallback).

Google-only setters of a single vertical:

| Builder | Setter | Google field |
|---------|--------|--------------|
| Loyalty | `withLoyaltyPoints(?LoyaltyPoints)` / `withSecondaryLoyaltyPoints(?LoyaltyPoints)` | object `loyaltyPoints` / `secondaryLoyaltyPoints` |
| Loyalty | `withPoints(string $label, int\|float\|string\|Money $balance)` | object `loyaltyPoints` (balance `int`, `double`, `string` or `money`) |
| Gift card | `withBalance(?Money, ?\DateTimeInterface $updatedAt)` / `withBalanceMicros(int, string $currency, ?\DateTimeInterface)` | object `balance` / `balanceUpdateTime` |
| Event ticket | `withSeat(?seat, ?row, ?section, ?gate)` / `withTicketType(?string)` | object `seatInfo` / `ticketType` |
| Offer | `withDetails(?string)` / `withFinePrint(?string)` | class `details` / `finePrint` |
| Generic | `withGoogleNotifications(?Notifications)` | object `notifications` |

On `build()`, these options are applied first, then the `mutateGoogle()` callback runs on the resulting pair, so it sees (and can override) everything above. Keep `mutateGoogle()` as an escape hatch for fields no setter covers.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MessageTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ViewUnlockRequirementEnum;

$built = WalletPass::loyalty($context, programName: 'Gold Rewards')
    ->withAccount(accountName: 'Alex Martin', accountId: 'GLD-991122')
    ->withGoogleLogo('https://example.com/logo.png', 'https://example.com/wide-logo.png')
    ->withGoogleHeroImage('https://example.com/hero.png')
    ->withGoogleViewUnlockRequirement(ViewUnlockRequirementEnum::UNLOCK_REQUIRED_TO_VIEW)
    ->withPoints('Points', 1250)
    ->addGoogleMessage(new Message(
        header: 'Double points',
        body: 'Earn 2x points all weekend.',
        id: 'double-points',
        messageType: MessageTypeEnum::TEXT_AND_NOTIFY,
    ), onClass: true)
    ->addGoogleTextModule(new TextModuleData(header: 'Points', body: '1250', id: 'points'))
    ->addGoogleImageModule(new ImageModuleData(
        mainImage: new Image(sourceUri: new ImageUri('https://example.com/banner.png')),
        id: 'banner',
    ), onClass: true)
    ->withGoogleSmartTap('GLD-991122', redemptionIssuers: ['3388000000012345'])
    ->withGoogleClassTemplateInfo($templateInfo) // see docs/google.md#model-coverage
    ->mutateGoogle(static function (GoogleWalletPair $pair): void {
        /** @var LoyaltyClass $class */
        $class = $pair->issuerClass;
        $class->rewardsTier = 'Gold';
        $class->rewardsTierLabel = 'Tier';
    })
    ->build();
```

---

## From a Pass Designer template

A pass designed in Apple's Pass Designer app (a `.pkpasstemplate`) gives you one of the builders above, already filled in from the template:

```php
$builder = PassDesignerTemplate::load('/passes/Membership.pkpasstemplate')
    ->withFieldValue('MEMBER_NAME', 'Jane Doe')
    ->toBuilder($context, new ArrayImageUrlResolver(['logo' => 'https://cdn.example.com/logo.png']));
```

See [pass-designer.md](pass-designer.md).

## Limitations

- The builder only produces models: signing `.pkpass` bundles, calling the Google Wallet REST API, and tokenizing Samsung payloads are done by the API layer (see [apple.md](apple.md), [google.md](google.md), [samsung.md](samsung.md)).
- Apple, Google, and Samsung models differ: not every field exists on all sides. The Google-only setters above cover the common Google fields; use `mutateApple`, `mutateGoogle`, or `mutateSamsung` as an escape hatch for the remaining platform-specific details.
- A [`WalletPlatformContext`](../src/Builder/WalletPlatformContext.php) with **no** platform slice will produce a `BuiltWalletPass` where all accessors throw. Google contexts without an `issuerName` must have an Apple context to fall back on (via `organizationName`).
- Samsung **Digital ID**, **Pay As You Go**, **Digital Key**, **Reservation**, **Transit Card** and **Clip** card types have no Apple/Google equivalent: they are built by the Samsung-only builders (see [Samsung-only card types](#samsung-only-card-types)) and cannot be combined with an Apple or Google pass.
