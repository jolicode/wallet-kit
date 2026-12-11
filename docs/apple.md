# Apple Wallet

This page covers Apple-specific APIs: `.pkpass` packaging, APNS push notifications, and credentials setup. For the cross-platform builder that produces Apple `Pass` models, see [builder-examples.md](builder-examples.md).

> Need to provision an Apple Developer account, Pass Type ID, or P12 certificate first? See the [Apple setup guide](setup/apple.md).

## Contents

- [`.pkpass` packaging](#pkpass-packaging)
  - [Personalizable passes](#personalizable-passes)
  - [Several pass type identifiers](#several-pass-type-identifiers)
- [Pass model coverage](#pass-model-coverage)
- [Push notifications](#push-notifications)
- [Credentials reference](#credentials-reference)
- [Full example](#full-example)
- [Without the bundle](#without-the-bundle)

---

## `.pkpass` packaging

[`ApplePassPackager`](../src/Api/Apple/ApplePassPackager.php) takes a `Pass` model, signs it with your P12 certificate, and returns raw `.pkpass` bytes (a ZIP archive containing `pass.json`, images, localization files, `manifest.json`, and `signature`).

### Prerequisites

- PHP extensions: `openssl`, `zip`
- A **P12 certificate** exported from your Apple Developer account (Certificates, Identifiers & Profiles > Pass Type ID certificate)
- The WWDR intermediate CA is bundled (`AppleWWDRCAG4.cer`); override via `AppleCredentials::$wwdrCertificatePath` if needed

### Basic usage

```php
use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;

$credentials = new AppleCredentials(
    certificatePath: '/path/to/pass-certificate.p12',
    certificatePassword: 'p12-password',
);

// $serializer is a Symfony Serializer instance (see "Without the bundle" below)
$packager = new ApplePassPackager($serializer, $credentials);

// $pass is a \Jolicode\WalletKit\Pass\Apple\Model\Pass built via the builder
$pkpass = $packager->package($pass, [
    'icon.png'    => '/absolute/path/to/icon.png',
    'icon@2x.png' => '/absolute/path/to/icon@2x.png',
    'logo.png'    => '/absolute/path/to/logo.png',
]);
```

The `$images` array maps filenames inside the `.pkpass` to local file paths. Remote URLs are intentionally not supported (SSRF safety): download remote assets yourself first. `icon.png` is mandatory.

### Localized resources

The third argument accepts an `array<string, array<string, string>>` of locale to key-value pairs. The packager generates `{locale}.lproj/pass.strings` files automatically.

```php
$pkpass = $packager->package($pass, $images, [
    'fr' => [
        'gate_label' => 'Porte',
        'boarding_time' => 'Heure d\'embarquement',
    ],
    'de' => [
        'gate_label' => 'Gate',
        'boarding_time' => 'Boarding-Zeit',
    ],
]);
```

For localized images (e.g. `fr.lproj/logo.png`), include the `.lproj/` prefix in the images array key:

```php
$images = [
    'icon.png'            => '/path/to/icon.png',
    'logo.png'            => '/path/to/logo-en.png',
    'fr.lproj/logo.png'   => '/path/to/logo-fr.png',
];
```

### Personalizable passes

Reward enrollment passes (store cards with NFC) ask the user for sign-up data when added. Pass a [`Personalization`](../src/Pass/Apple/Model/Personalization.php) as the fourth argument: the packager writes it as `personalization.json`. The pass must carry an `nfc` payload, the images must include `personalizationLogo.png`, and at least one required field must be listed — otherwise a `PackagingException` is thrown.

```php
use Jolicode\WalletKit\Pass\Apple\Model\Personalization;
use Jolicode\WalletKit\Pass\Apple\Model\PersonalizationFieldEnum;

$pkpass = $packager->package($pass, [
    'icon.png'                => '/path/to/icon.png',
    'personalizationLogo.png' => '/path/to/personalization-logo.png',
], [], new Personalization(
    requiredPersonalizationFields: [
        PersonalizationFieldEnum::NAME,
        PersonalizationFieldEnum::EMAIL_ADDRESS,
    ],
    description: 'Join Gold Rewards and earn points on every visit.',
    termsAndConditions: 'https://example.com/terms',
));
```

When the user completes the sign-up, Apple posts the data and a personalization token to your web service (`POST /v1/passes/{passTypeIdentifier}/{serialNumber}/personalize`) and expects the token signed with the pass certificate as the response body:

```php
$signedToken = $packager->signPersonalizationToken($personalizationToken); // DER PKCS#7 signature
```

The same certificate signs `manifest.json`, so `signPersonalizationToken()` only signs opaque tokens: 1 to 1024 characters among `A-Z`, `a-z`, `0-9`, `+`, `/`, `=`, `_`, `.` and `-` (base64, base64url and hex tokens fit). Anything else, such as JSON content, throws `InvalidPersonalizationTokenException`; check a token beforehand with `ApplePassPackager::isValidPersonalizationToken()`. Only sign tokens for a pass you issued that still awaits personalization.

The Symfony bundle serves this endpoint for you, see [bundle.md](bundle.md#personalizable-passes).

### Several pass type identifiers

Each Apple pass type identifier has its own signing certificate. [`ApplePassPackagerRegistry`](../src/Api/Apple/ApplePassPackagerRegistry.php) picks the packager matching a pass type identifier:

```php
use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Apple\ApplePassPackagerRegistry;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;

$registry = new ApplePassPackagerRegistry(
    packagers: [
        'pass.com.example.loyalty' => new ApplePassPackager($serializer, new AppleCredentials('/path/to/loyalty.p12', 'secret')),
        'pass.com.example.events'  => new ApplePassPackager($serializer, new AppleCredentials('/path/to/events.p12', 'secret')),
    ],
    defaultPackager: $defaultPackager,                 // optional fallback
    defaultPassTypeId: 'pass.com.example.app',         // null: the fallback signs any other identifier
);

$registry->has($pass->passTypeIdentifier);                       // bool
$pkpass = $registry->get($pass->passTypeIdentifier)->package($pass, $images);
```

`get()` throws [`UnknownPassTypeIdentifierException`](../src/Exception/Api/UnknownPassTypeIdentifierException.php) when no packager matches.

---

## Pass model coverage

Besides the classic `pass.json` keys, the [`Pass`](../src/Pass/Apple/Model/Pass.php) model covers:

| Area | Keys |
|------|------|
| Poster event tickets (iOS 18+) | `eventLogoText`, `footerBackgroundColor` (`Color`), `suppressHeaderDarkening`, `useAutomaticColors`, `auxiliaryStoreIdentifiers` |
| Event venue / services URLs | `accessibilityURL`, `addOnURL`, `bagPolicyURL`, `contactVenueEmail`, `contactVenuePhoneNumber`, `contactVenueWebsite`, `directionsInformationURL`, `merchandiseURL`, `orderFoodURL`, `parkingInformationURL`, `purchaseParkingURL`, `sellURL`, `transferURL`, `transitInformationURL` |
| Boarding pass services (iOS 26+) | `changeSeatURL`, `entertainmentURL`, `purchaseAdditionalBaggageURL`, `purchaseLoungeAccessURL`, `purchaseWifiURL`, `upgradeURL`, `managementURL`, `registerServiceAnimalURL`, `reportLostBagURL`, `requestWheelchairURL`, `trackBagsURL`, `transitProviderEmail`, `transitProviderPhoneNumber`, `transitProviderWebsiteURL` |
| Upcoming events (iOS 26+) | `upcomingPassInformation`: list of [`UpcomingPassInformationEntry`](../src/Pass/Apple/Model/UpcomingPassInformationEntry.php) (with `UpcomingPassDateInformation`, `UpcomingPassUrls`, `UpcomingPassImages` from [`UpcomingPassInformation/`](../src/Pass/Apple/Model/UpcomingPassInformation/)) |

Other models:

- [`Field`](../src/Pass/Apple/Model/Field.php): `dataDetectorTypes` (list of [`DataDetectorTypeEnum`](../src/Pass/Apple/Model/DataDetectorTypeEnum.php): phone number, link, address, calendar event) and `ignoresTimeZone`.
- [`RelevantDate`](../src/Pass/Apple/Model/RelevantDate.php): a single `date` or a `startDate` / `endDate` interval.
- [`SemanticTags`](../src/Pass/Apple/Model/SemanticTags.php): event ticket tags (`admissionLevelAbbreviation`, `entranceDescription`, `genre`, `venueEntrance*`, `venue*OpenDate`, `tailgatingAllowed`…), boarding pass tags (`confirmationNumber`, `flightCode`, platforms and station names, vehicle details, `securityScreening`, `transitStatus`…), and more.
- Semantic types: [`Seat`](../src/Pass/Apple/Model/SemanticTagType/Seat.php) gains `seatAisle`, `seatLevel`, `seatSectionColor` (`Color`); [`WifiNetwork`](../src/Pass/Apple/Model/SemanticTagType/WifiNetwork.php) gains `captiveToken`, `captiveTokenAuthURL` (its `password` is required, as Apple requires it).
- [`BarcodeFormatEnum`](../src/Pass/Apple/Model/BarcodeFormatEnum.php): QR, PDF417, Aztec, Code 128, Code 39, Codabar, EAN-13 and Interleaved 2 of 5 (`I2OF5`).

The builders set `relevantDates`, `locations`, `maxDistance` and pass-level `semantics` without `mutateApple()`: see `addAppleRelevantDate()`, `addAppleLocation()`, `withAppleMaxDistance()` and `withAppleSemantics()` in [the builder examples](builder-examples.md#portable-options-all-builders).

```php
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Apple\Model\DataDetectorTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassDateInformation;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformationEntry;

$pass->eventLogoText = 'Indie Fest';
$pass->footerBackgroundColor = Color::fromHex('#1a237e');
$pass->useAutomaticColors = true;
$pass->parkingInformationURL = 'https://example.com/parking';

$pass->upcomingPassInformation = [
    new UpcomingPassInformationEntry(
        identifier: 'day-2',
        name: 'Indie Fest — Day 2',
        dateInformation: new UpcomingPassDateInformation(date: '2026-07-12T18:00:00+02:00'),
    ),
];

$contact = new Field(
    key: 'contact',
    value: 'Call +33 1 23 45 67 89',
    label: 'Contact',
    dataDetectorTypes: [DataDetectorTypeEnum::PHONE_NUMBER],
);
```

---

## Push notifications

[`ApplePushNotifier`](../src/Api/Apple/ApplePushNotifier.php) sends empty background pushes via APNs HTTP/2 to tell Apple Wallet to re-fetch the pass from your web service.

### Prerequisites

- A **P8 key** (Apple Developer > Keys > Apple Push Notifications service) with its key ID and your team ID
- An `HttpClientInterface` implementation (Symfony HttpClient)

### Setup

```php
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;

$credentials = new AppleCredentials(
    certificatePath: '/path/to/pass-certificate.p12',
    certificatePassword: 'p12-password',
    apnsKeyPath: '/path/to/AuthKey_XXXXXXXXXX.p8',
    apnsKeyId: 'XXXXXXXXXX',
    apnsTeamId: 'YOUR_TEAM_ID',
);

$jwtProvider = new AppleApnsJwtProvider($credentials);

// $httpClient is a Symfony HttpClientInterface
$notifier = new ApplePushNotifier($httpClient, $jwtProvider, sandbox: false);
```

The JWT provider caches tokens for ~50 minutes (Apple tokens expire after 1 hour).

### Single push

```php
$response = $notifier->sendUpdateNotification($pushToken, 'pass.com.example.app');

if ($response->isSuccessful()) {
    // Apple will contact your web service for the updated pass
}
```

### Batch push

Requests are dispatched concurrently (Symfony HttpClient keeps lazy requests in flight while reading responses one by one).

Every token gets its own response, in input order. A transport error on one token (DNS failure, connection reset, timeout) never stops the batch. That token gets a response with status `0`, `isFailed() === true` and an error reason that starts with `transport error:`. `sendUpdateNotification()` reports transport errors the same way and does not throw.

```php
$responses = $notifier->sendBatchUpdateNotifications($pushTokens, 'pass.com.example.app');

foreach ($responses as $response) {
    if ($response->isDeviceTokenInactive()) {
        // 410 Gone -- remove this token's registrations for this pass type only
        // (the APNs topic), and only those made before APNs saw it go inactive:
        // the device may have registered again since.
        $tokenToRemove = $response->getPushToken();
        $inactiveSince = $response->getUnregisteredAt() ?? new \DateTimeImmutable();
    }

    if ($response->isRateLimited()) {
        // 429 Too Many Requests -- back off
    }

    if (!$response->isSuccessful()) {
        $reason = $response->getErrorReason(); // e.g. "BadDeviceToken"
        $apnsId = $response->getApnsId();
    }
}
```

### `ApnsPushResponse` methods

See [`ApnsPushResponse`](../src/Api/Apple/ApnsPushResponse.php).

| Method                     | Returns  | Description                              |
|----------------------------|----------|------------------------------------------|
| `isSuccessful()`           | `bool`   | `true` when status is 200               |
| `isDeviceTokenInactive()`  | `bool`   | `true` when status is 410 (Gone)        |
| `isRateLimited()`          | `bool`   | `true` when status is 429               |
| `isFailed()`               | `bool`   | `true` on 5xx or a transport error (status 0) |
| `getPushToken()`           | `string` | The device push token from the request   |
| `getStatusCode()`          | `int`    | Raw HTTP status code                     |
| `getErrorReason()`         | `?string`| APNs error reason (e.g. `BadDeviceToken`)|
| `getApnsId()`              | `?string`| APNs notification UUID                   |
| `getUnregisteredAt()`      | `?\DateTimeImmutable` | On a 410: when APNs confirmed the token was no longer valid for the topic (the body's `timestamp`); `null` otherwise |

---

## Credentials reference

See [`AppleCredentials`](../src/Api/Credentials/AppleCredentials.php).

```php
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;

$credentials = new AppleCredentials(
    // Required -- P12 certificate for .pkpass signing
    certificatePath: '/path/to/pass-certificate.p12',
    certificatePassword: 'p12-password',

    // Optional -- WWDR intermediate CA (null uses bundled AppleWWDRCAG4.cer)
    wwdrCertificatePath: null,

    // Optional -- P8 key for APNS push notifications
    apnsKeyPath: '/path/to/AuthKey_XXXXXXXXXX.p8',
    apnsKeyId: 'XXXXXXXXXX',
    apnsTeamId: 'YOUR_TEAM_ID',

    // Optional -- used by the builder context, not directly by packager/notifier
    teamIdentifier: 'YOUR_TEAM_ID',
    passTypeIdentifier: 'pass.com.example.app',
);
```

---

## Full example

Build a loyalty pass, package it as `.pkpass`, serve it as an HTTP response, then push a refresh to registered devices.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;

// 1. Credentials
$credentials = new AppleCredentials(
    certificatePath: '/path/to/pass-certificate.p12',
    certificatePassword: 'p12-password',
    apnsKeyPath: '/path/to/AuthKey_XXXXXXXXXX.p8',
    apnsKeyId: 'XXXXXXXXXX',
    apnsTeamId: 'YOUR_TEAM_ID',
    teamIdentifier: 'YOUR_TEAM_ID',
    passTypeIdentifier: 'pass.com.example.app',
);

// 2. Build the pass model
$context = (new WalletPlatformContext())->withApple(
    teamIdentifier: $credentials->teamIdentifier,
    passTypeIdentifier: $credentials->passTypeIdentifier,
    serialNumber: 'LYL-001',
    organizationName: 'Example Coffee',
    description: 'Loyalty card',
);

$built = WalletPass::loyalty($context, programName: 'Gold Rewards')
    ->withAccount(accountName: 'Jane Doe', accountId: 'GOLD-42')
    ->withAppleWebService(
        url: 'https://api.example.com/v1/passes/',
        authenticationToken: 'shared-secret-token',
    )
    ->build();

$pass = $built->apple();

// 3. Package as .pkpass
$packager = new ApplePassPackager($serializer, $credentials);
$pkpassData = $packager->package($pass, [
    'icon.png'    => '/path/to/icon.png',
    'icon@2x.png' => '/path/to/icon@2x.png',
    'logo.png'    => '/path/to/logo.png',
]);

// 4. Serve as HTTP response (Symfony)
return new \Symfony\Component\HttpFoundation\Response($pkpassData, 200, [
    'Content-Type' => 'application/vnd.apple.pkpass',
    'Content-Disposition' => 'attachment; filename="loyalty.pkpass"',
]);

// 5. Later, push a refresh to registered devices
$jwtProvider = new AppleApnsJwtProvider($credentials);
$notifier = new ApplePushNotifier($httpClient, $jwtProvider);

$responses = $notifier->sendBatchUpdateNotifications(
    $pushTokens,    // tokens from your web service registration endpoint
    'pass.com.example.app',
);

foreach ($responses as $response) {
    if ($response->isDeviceTokenInactive()) {
        // Remove token from database
    }
}
```

---

## Without the bundle

If you are not using the Symfony bundle, build the `Serializer` with [`WalletSerializerFactory::create()`](../src/Builder/WalletSerializerFactory.php) — it registers every normalizer this package ships.

For Apple-only usage, you need at minimum the Apple normalizers:

```php
use Jolicode\WalletKit\Pass\Apple\Normalizer\BarcodeNormalizer;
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
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Serializer;

$serializer = new Serializer([
    new PassNormalizer(),
    new PassStructureNormalizer(),
    new FieldNormalizer(),
    new BarcodeNormalizer(),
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
    new PersonalizationNormalizer(),
    new UpcomingPassInformationEntryNormalizer(),
    new UpcomingPassDateInformationNormalizer(),
    new UpcomingPassUrlsNormalizer(),
    new UpcomingPassImagesNormalizer(),
    new UpcomingPassImageNormalizer(),
    new UpcomingPassImageUrlEntryNormalizer(),
], [
    new JsonEncoder(),
]);
```

For the HttpClient (push notifications), any PSR-18 or Symfony HttpClient implementation works:

```php
use Symfony\Component\HttpClient\HttpClient;

$httpClient = HttpClient::create();
```
