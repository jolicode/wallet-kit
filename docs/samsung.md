# Wallet Kit -- Samsung Wallet

> Need to provision a Samsung Wallet Partners account, service ID, or signing key first? See the [Samsung setup guide](setup/samsung.md).

## Contents

- [Authentication](#authentication)
- [CRUD operations](#crud-operations)
- [Samsung Server APIs (card lifecycle)](#samsung-server-apis-card-lifecycle)
- [Notifications](#notifications)
- [Service availability](#service-availability)
- [Card state management](#card-state-management)
- [Card types](#card-types)
- [Add to Samsung Wallet links](#add-to-samsung-wallet-links)
- [Credentials reference](#credentials-reference)
- [Full example](#full-example)
- [Without the bundle](#without-the-bundle)

---

## Authentication

Samsung Wallet uses per-request RS256 JWS "Authorization Tokens" signed with your partner private key, as documented in the [Samsung security guide](https://developer.samsung.com/wallet/securityauthentication/restapiauthorizationtoken.html). [`SamsungRequestAuthenticator`](../src/Api/Auth/SamsungRequestAuthenticator.php) builds one token per API call, bound to the HTTP method and path.

```php
use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;

$credentials = new SamsungCredentials(
    partnerId: 'your-partner-id',
    privateKeyPath: '/path/to/samsung-private-key.pem',
    certificateId: 'YMtt',                // certificate identifier from the Samsung Partner site
    region: SamsungRegionEnum::EU,        // us | eu | kr
);

$authenticator = new SamsungRequestAuthenticator($credentials);

// Per-request binding (the token is minted fresh for every API call by the client):
$token = $authenticator->createAuthorizationToken('POST', '/partner/v1/card/template');
```

The JWS header carries `cty: "AUTH"`, `ver: 3`, your `certificateId`, `partnerId` and a `utc` timestamp; the payload carries `API: {method, path}`. There is nothing to cache — the token binds to exactly one request. The `openssl` PHP extension is required.

---

## CRUD operations

[`SamsungWalletClient`](../src/Api/Samsung/SamsungWalletClient.php) wraps the Samsung Partner API (`v2.1`). All methods return a [`SamsungApiResponse`](../src/Api/Samsung/SamsungApiResponse.php).

### Create a card

```php
$response = $client->createCard($card);
```

### Get a card

```php
$response = $client->getCard('card-id-123');
```

### Update a card

```php
$response = $client->updateCard($card, 'card-id-123');
```

Samsung implicitly pushes updated data to the user's device when you call `updateCard()`.

### Read templates

```php
$response = $client->getCardTemplate('card-id-123'); // data carries the "template" object

$response = $client->listCardTemplates();                       // full list, no paging metadata
$response = $client->listCardTemplates(offset: 0, limit: 50);   // limit must be within 1–100
```

### Server-initiated provisioning

Add a card to a user's wallet from your server, then push new data to wallet cards already added (matched by `data[].refId`; requires administrator permission on the partner account):

```php
$response = $client->addCardForUser('card-id-123', $cardData, $account); // $account is optional
$response = $client->updateCardForUser('card-id-123', [
    'type' => 'loyalty',
    'subType' => 'others',
    'data' => [/* normalized CardData entries */],
]);
```

### Card state

Card state transitions are driven through card data: set [`CardData::$state`](../src/Pass/Samsung/Model/CardData.php) ([`CardStateEnum`](../src/Pass/Samsung/Model/Shared/CardStateEnum.php): `ACTIVE`, `UPDATED`, `EXPIRED`, `REDEEMED`, `HELD`, `DELETED`, `CANCELED`, `PENDING`, `SUSPENDED`, `MIGRATED`) and tell Samsung the card changed with [`updateNotification()` / `cancelNotification()`](#samsung-server-apis-card-lifecycle).

### Push card update

```php
$response = $client->pushCardUpdate('card-id-123', 'event-1', 'CARD_UPDATED');
```

`pushCardUpdate()` (`POST /wltex/cards/{cardId}?eventId=…&type=…`) is kept for backward compatibility, but this route is not listed in the current Samsung Wallet docs: prefer the documented `updateNotification()` / `cancelNotification()` below.

### Response handling

```php
if ($response->isSuccessful()) {
    $data = $response->getData(); // array<string, mixed>
} else {
    $statusCode = $response->getStatusCode();
}
```

A `429` status code throws a [`RateLimitException`](../src/Exception/Api/RateLimitException.php) with the `Retry-After` header value when available. Transport failures throw [`HttpRequestException`](../src/Exception/Api/HttpRequestException.php).

---

## Samsung Server APIs (card lifecycle)

The `/wltex` APIs (update/cancel notifications, send notification…) are routed through a [`SamsungServerEndpoint`](../src/Api/Samsung/SamsungServerEndpoint.php), built from what Samsung sent to your **Send Card State** endpoint (see [bundle.md](bundle.md#samsung-partner-endpoints)):

```php
use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;

// Public domain: https://tsapi-card.walletsvc.samsung.com/{cc2}/wltex/…
// cc2 is the country code from the Send Card State query
$endpoint = SamsungServerEndpoint::publicDomain('FR');

// Private domain: the "callback" URL of the Send Card State (ADDED) payload
// (recommended when you allow-list static IPs)
$endpoint = SamsungServerEndpoint::callback('https://callback.example.samsung.com/some/path');
```

### Update and cancel notifications

`updateNotification()` tells Samsung that card instances changed: Samsung then calls your **Get Card Data** endpoint. `cancelNotification()` expires the matching card instances (`eventId` for `ticket`, `vehicleNumber` for `boardingpass`); `state` defaults to `CANCELED`. Both are rate limited (HTTP 429 → `RateLimitException`).

```php
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

$client->updateNotification($endpoint, 'card-id-123', CardTypeEnum::LOYALTY, [
    ['refId' => 'member-42', 'state' => CardStateEnum::UPDATED],
    ['refId' => 'member-43', 'state' => CardStateEnum::EXPIRED, 'fields' => 'balance'],
]);

$client->cancelNotification($endpoint, 'card-id-123', CardTypeEnum::TICKET, [
    ['eventId' => 'concert-2026-07-12'],
]);
```

---

## Notifications

Notification templates are managed on the card template, then sent to card instances through the Server APIs:

```php
// Templates (Partner API)
$client->createNotificationTemplate('card-id-123', [/* type, messageType, messageDetails[], forceSaveYn */]);
$client->getNotificationTemplates('card-id-123');

// Send to specific card instances; $variables fill the {{ }} template variables
$client->sendNotification($endpoint, 'card-id-123', 'template-id', refIds: ['member-42'], variables: ['points' => 1250]);

// Targeted job (documented without cc2: use SamsungServerEndpoint::publicDomain(null))
$job = $client->createTargetedNotificationJob(
    SamsungServerEndpoint::publicDomain(null),
    'card-id-123',
    'template-id',
    filter: ['eventId' => 'concert-2026-07-12'],
);
$client->getTargetedNotificationJob(SamsungServerEndpoint::publicDomain(null), 'card-id-123', 'template-id', $jobId);

// Statistics: start/end in epoch milliseconds, metric "impression" or "click"
$client->getNotificationStatistics('card-id-123', $startMs, $endMs, 'impression', notificationId: null);
```

---

## Service availability

Checks whether Samsung Wallet is available on a device model (unauthenticated: only the `partnerCode` header is sent). Response data: `resultCode`, `resultMessage`, `available`, `supportKR`.

```php
$response = $client->checkServiceAvailability('SM-S928B'); // serviceType defaults to "WALLET"
```

---

## Card state management

Samsung cards have a lifecycle driven by card data. Use `updateCard()` for template changes, set the instance state on `CardData::$state`, and notify Samsung through the Server APIs so devices fetch the new data.

| Scenario | Method | Push behavior |
|----------|--------|---------------|
| Change the card template (title, design, ...) | `updateCard()` | Implicit push |
| Push new data to added cards | `updateCardForUser(cardId, cardData)` | Explicit push |
| Card instances changed (data or state) | `updateNotification(endpoint, cardId, type, data)` | Samsung calls Get Card Data |
| Expire / cancel card instances | `cancelNotification(endpoint, cardId, type, data)` | Explicit |
| Force refresh (legacy, undocumented route) | `pushCardUpdate(cardId, eventId, type)` | Explicit pull notification |

---

## Card types

[`CardTypeEnum`](../src/Pass/Samsung/Model/Shared/CardTypeEnum.php) covers every Samsung card type; each has its attributes model under [`src/Pass/Samsung/Model/`](../src/Pass/Samsung/Model/):

| Type | Value | Attributes |
|------|-------|------------|
| Boarding pass | `boardingpass` | `BoardingPassAttributes` |
| Ticket | `ticket` | `EventTicketAttributes` |
| Coupon | `coupon` | `CouponAttributes` |
| Gift card | `giftcard` | `GiftCardAttributes` |
| Loyalty | `loyalty` | `LoyaltyAttributes` |
| ID card | `idcard` | `DigitalIdAttributes` |
| Pay as you go | `payasyougo` | `PayAsYouGoAttributes` |
| Generic | `generic` | `GenericAttributes` |
| Digital key | `digitalkey` | [`DigitalKeyAttributes`](../src/Pass/Samsung/Model/DigitalKey/DigitalKeyAttributes.php) |
| Reservation | `reservation` | [`ReservationAttributes`](../src/Pass/Samsung/Model/Reservation/ReservationAttributes.php) |
| Transit card | `transitcard` | [`TransitCardAttributes`](../src/Pass/Samsung/Model/TransitCard/TransitCardAttributes.php) |
| Clip | `clip` | [`ClipAttributes`](../src/Pass/Samsung/Model/Clip/ClipAttributes.php) |

[`CardSubTypeEnum`](../src/Pass/Samsung/Model/Shared/CardSubTypeEnum.php) adds `doors`, `hotels`, `cars`, `rentalcars`, `restaurants`, `accommodations`, `etickets`, `taxis`, `activities`, `businesstrips` and `trips` (valid combinations per type are listed in the [Samsung card specifications](https://developer.samsung.com/wallet/DesignYourCard/CardSpecifications/Common.html)). The new types are not exposed by `WalletPass`: build the `Card` directly.

```php
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\CardData;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalKey\DigitalKeyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

$now = (int) (microtime(true) * 1000);

$card = new Card(CardTypeEnum::DIGITAL_KEY, CardSubTypeEnum::HOTELS, [
    new CardData(
        refId: 'room-1204-guest-42',
        createdAt: $now,
        updatedAt: $now,
        language: 'en',
        attributes: new DigitalKeyAttributes(
            title: 'Room 1204',
            issueDate: $now,
            providerName: 'Example Hotel',
            csInfo: '{"call":"+33 1 23 45 67 89"}',
        ),
        state: CardStateEnum::ACTIVE,
    ),
]);
```

---

## Add to Samsung Wallet links

[`IssuanceHelper`](../src/Api/IssuanceHelper.php) builds the two link types of Samsung's [Add Card Links](https://developer.samsung.com/wallet/AddCardsToSamsungWallet/AddCardLinks.html). In both, `cardId` is the card template ID from the Samsung Wallet Partners portal (at most 32 characters).

| Link | Method | Output | Use it when |
|------|--------|--------|-------------|
| Data Transmit | `samsungAddToWalletUrl($cardId, $cdataToken)` | `https://a.swallet.link/atw/v3/{cardId}#Clip?cdata={cdata}` | The card data travels in the link. The token expires about 30 seconds after it is issued: build the link when the user clicks. |
| Data Fetch | `samsungDataFetchUrl($cardId, $refId, $certificateId)` | `https://a.swallet.link/atw/v3/{certificateId}/{cardId}#Clip?pdata={refId}` | Samsung Wallet fetches the card from your "Get Card Data" endpoint (`{partner server}/cards/{cardId}/{refId}`). The link does not expire: suits emails and QR codes. |

```php
use Jolicode\WalletKit\Api\IssuanceHelper;
use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;

$helper = new IssuanceHelper();

// Data Transmit Link — generate on click (e.g. in a controller that redirects).
$cdata = (new SamsungCardTokenizer($credentials))->tokenize('CARD', ['card' => $normalizedCard]);
$url = $helper->samsungAddToWalletUrl($cardId, $cdata);

// Data Fetch Link — $refId must be unguessable (max 128 chars): anyone with the link can add the card.
$url = $helper->samsungDataFetchUrl($cardId, $refId, $credentials->certificateId);
```

Notes:

- Samsung caps `cdata` at 2048 characters; keep the card payload small for Data Transmit Links.
- `SamsungCardTokenizer` produces a signed (JWS) token, not the JWE-in-JWS form of Samsung's full security spec. See its docblock.
- Invalid arguments (empty or too-long IDs, a certificate ID that is not 4 alphanumeric characters) throw `\ValueError`.
- With the Symfony bundle, the Get Card Data endpoint behind Data Fetch Links is answered by your `SamsungCardDataProviderInterface` implementation (see [Google and Samsung callbacks](bundle.md#google-and-samsung-callbacks)).

---

## Credentials reference

[`SamsungCredentials`](../src/Api/Credentials/SamsungCredentials.php) holds the partner configuration.

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| `partnerId` | `string` | yes | Samsung partner ID |
| `privateKeyPath` | `string` | yes | Path to the RSA private key (PEM) |
| `certificateId` | `string` | yes | Certificate identifier from the Samsung Partner site (required in every Authorization JWS) |
| `publicKeyPath` | `?string` | no | Samsung public certificate (PEM) — verifies inbound notification signatures |

Bundle configuration (`config/packages/wallet_kit.yaml`):

```yaml
wallet_kit:
    samsung:
        partnerId: '%env(SAMSUNG_PARTNER_ID)%'
        privateKeyPath: '%env(SAMSUNG_PRIVATE_KEY_PATH)%'
        certificateId: '%env(SAMSUNG_CERTIFICATE_ID)%'
        publicKeyPath: ~           # optional: verify inbound notification JWS
        apiBatchSize: 100          # default
        apiBatchInterval: 30       # default (seconds)
```

---

## Full example

Build a coupon card with the builder, create it via the API, update its state, and push.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;

// 1. Build a Samsung card using the builder
$context = (new WalletPlatformContext())->withSamsung(
    refId: 'coupon-001',
    appLinkLogo: 'https://example.com/logo.png',
    appLinkName: 'Example Shop',
    appLinkData: 'https://example.com',
    providerName: 'Example Shop',
);

$built = WalletPass::offer(
    $context,
    title: '15% off your next purchase',
    provider: 'Example Shop',
    redemptionChannel: RedemptionChannelEnum::INSTORE,
)->addAppleBarcode(new Barcode(
    altText: 'Coupon',
    format: BarcodeFormatEnum::QR,
    message: 'SAVE15',
    messageEncoding: 'utf-8',
))
    ->withGoogleValidityWindow('2026-04-01T00:00:00Z', '2026-06-30T23:59:59Z') // Samsung expiry (required)
    ->withSamsungMainImage('https://example.com/coupon.png')                  // Samsung mainImg (required)
    ->build();

$card = $built->samsung();

// 2. Set up the API client
$credentials = new SamsungCredentials(
    partnerId: 'your-partner-id',
    privateKeyPath: '/path/to/private-key.pem',
    certificateId: 'YMtt',                      // Samsung Partner site certificate identifier
    publicKeyPath: null,                        // optional: verify inbound notifications
    region: SamsungRegionEnum::EU,
);

$authenticator = new SamsungRequestAuthenticator($credentials);

$client = new SamsungWalletClient(
    httpClient: $httpClient,       // Symfony HttpClientInterface
    normalizer: $normalizer,       // Symfony NormalizerInterface
    authenticator: $authenticator,
    credentials: $credentials,
);

// 3. Create the card
$response = $client->createCard($card);

if (!$response->isSuccessful()) {
    throw new \RuntimeException('Failed to create card: ' . $response->getStatusCode());
}

$cardId = $response->getData()['cardId'];

// 4. Push fresh card data to registered devices
$client->pushCardUpdate($cardId, 'event-' . $cardId, 'CARD_UPDATED');
```

---

## Without the bundle

When not using the Symfony bundle, wire the services manually:

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

$credentials = new SamsungCredentials(
    partnerId: 'your-partner-id',
    privateKeyPath: '/path/to/private-key.pem',
    certificateId: 'YMtt',
);

$authenticator = new SamsungRequestAuthenticator($credentials);

$serializer = new Serializer(
    [new ObjectNormalizer()],
    [new JsonEncoder()],
);

$client = new SamsungWalletClient(
    httpClient: HttpClient::create(),
    normalizer: $serializer,
    authenticator: $authenticator,
    credentials: $credentials,
);
```

For production use, build the Serializer with [`WalletSerializerFactory::create()`](../src/Builder/WalletSerializerFactory.php) — it registers every normalizer this package ships (including the Samsung ones like [`SamsungImage`](../src/Pass/Samsung/Model/Shared/SamsungImage.php) and [`SamsungBarcode`](../src/Pass/Samsung/Model/Shared/SamsungBarcode.php)).
