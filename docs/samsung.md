# Wallet Kit -- Samsung Wallet

> Need to provision a Samsung Wallet Partners account, service ID, or signing key first? See the [Samsung setup guide](setup/samsung.md).

## Contents

- [Authentication](#authentication)
- [Card data tokens](#card-data-tokens)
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
    publicKeyPath: '/path/to/samsung.crt', // Samsung's certificate: encrypts card data tokens
    region: SamsungRegionEnum::EU,        // us | eu | kr
);

$authenticator = new SamsungRequestAuthenticator($credentials);

// Per-request binding (the token is minted fresh for every API call by the client):
$token = $authenticator->createAuthorizationToken('POST', '/partner/v1/card/template');
```

The JWS header carries `cty: "AUTH"`, `ver: 3`, your `certificateId`, `partnerId` and a `utc` timestamp; the payload carries `API: {method, path}`. There is nothing to cache — the token binds to exactly one request. The `openssl` PHP extension is required.

---

## Card data tokens

`cdata`, `ctemplate`, `ntemplate` and `ndata` request bodies follow Samsung's "Card Data Token" spec: a JWS (RS256, signed with your partner key, header `cty`, `ver: 3`, `certificateId`, `partnerId`, `utc`) wrapping a JWE encrypted to **Samsung's** public certificate (`RSA1_5` + `A128GCM`). [`SamsungCardTokenizer`](../src/Api/Samsung/SamsungCardTokenizer.php) builds them; it needs `publicKeyPath` and throws an [`AuthenticationException`](../src/Exception/Api/AuthenticationException.php) without it. The payload is JSON-encoded without escaping `/` or non-ASCII characters, which keeps tokens shorter.

---

## CRUD operations

[`SamsungWalletClient`](../src/Api/Samsung/SamsungWalletClient.php) wraps the Samsung Partner API. All methods return a [`SamsungApiResponse`](../src/Api/Samsung/SamsungApiResponse.php). Partner API calls go to the public service domain `https://tsapi-card.walletsvc.samsung.com` (every region). With `SamsungRegionEnum::KR`, the server-initiated provisioning calls (`addCardForUser()`, `updateCardForUser()`) use the `/KR/atw/v1/…` path instead of `/atw/v1/…`.

### Card templates

Card templates ([Template Management API](https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html)) are modelled by [`CardTemplate`](../src/Pass/Samsung/Model/CardTemplate.php), which is a different object from the per-user card data ([`Card`](../src/Pass/Samsung/Model/Card.php)). Your partner ID travels in the `x-smcs-partner-id` header and, on update, the template `cardId` in the path: neither is part of the template body.

```php
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\CardTemplateLayout;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\CardTemplateStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\HeaderPresetEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutEntry;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutHeader;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutPrimary;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\PrimaryPresetEnum;

$template = new CardTemplate(
    title: 'Example coupon',                // required on creation
    countryCode: 'FR',                      // required on creation
    cardType: CardTypeEnum::COUPON,         // required on creation
    subType: CardSubTypeEnum::OTHERS,       // required on creation
    prtnrCardData: 'https://partner.example.com/cards',        // your "Get Card Data" endpoint
    prtnrCardState: 'https://partner.example.com/cards/state', // your "Send Card State" endpoint
    state: CardTemplateStateEnum::DRAFT,    // DRAFT (default) or VERIFYING
    layout: new CardTemplateLayout(
        // entryName is the preset's slot ({role}_{index}), entryKey the card attribute shown in it
        header: new LayoutHeader(HeaderPresetEnum::LOGO_TEXT, [
            new LayoutEntry('image_01', 'logoImage'),
            new LayoutEntry('field_01', 'providerName'),
            new LayoutEntry('subField_01', 'brandName'),
        ]),
        primary: new LayoutPrimary(PrimaryPresetEnum::TEXT_ONLY, [
            new LayoutEntry('field_01', 'title'),
        ]),
        // auxiliary defaults to an empty section without preset
    ),
);

$response = $client->createCardTemplate($template);   // POST /partner/v1/card/template
$cardId = $response->getCardId();

$template = new CardTemplate(title: 'Renamed coupon', testingModeOff: true); // send only what changes
$client->updateCardTemplate($template, $cardId);      // POST /partner/v1/card/template/{cardId}
```

Each layout preset expects a set of `entryName` slots, named `{role}_{index}`; see the tables in Samsung's [Template Management API page](https://developer.samsung.com/wallet/AdvancedIntegrations/TemplateManagementAPI.html#Layout-Specs):

| Section | Preset | Required `entryName` |
|---|---|---|
| header | `logo` | `image_01`, `subField_01` |
| header | `logoText` | `image_01`, `field_01`, `subField_01` |
| header | `text` | `field_01`, `subField_01` |
| primary | `landscape` | `image_01` |
| primary | `square`, `vertical` | `image_01`, `field_01`, `field_02` |
| primary | `textOnly` | `field_01` |
| primary (boarding pass) | `threeFields`, `fourFields`, `fiveFields` | `field_01` up to `field_03`, `field_04`, `field_05` |
| auxiliary | `twoFields`, `threeFields`, `fourFields` | `field_01` up to `field_02`, `field_03`, `field_04` |

An `entryKey` is resolved from the card's `attributes`, then from its `extendedFields[].entryKey`. The `template` object returned by `getCardTemplate()` can be denormalized back into a `CardTemplate` (response-only keys such as `cardId` are ignored).

### Read templates

```php
$response = $client->getCardTemplate('card-id-123'); // data carries the "template" object

$response = $client->listCardTemplates();                       // full list, no paging metadata
$response = $client->listCardTemplates(offset: 0, limit: 50);   // limit must be within 1–100
```

### Server-initiated provisioning

Add a card to a user's wallet from your server, then push new data to wallet cards already added (matched by `data[].refId`; requires administrator permission on the partner account):

```php
use Jolicode\WalletKit\Api\Samsung\SamsungAccount;
use Jolicode\WalletKit\Api\Samsung\SamsungAccountTypeEnum;

$card = $built->samsung(); // a Jolicode\WalletKit\Pass\Samsung\Model\Card

// POST [/KR]/atw/v1/cards/{cardId}; the account is optional
$response = $client->addCardForUser('card-id-123', $card, new SamsungAccount(SamsungAccountTypeEnum::EMAIL, 'user@example.com'));

// POST [/KR]/atw/v1/cards/{cardId}/updates
$response = $client->updateCardForUser('card-id-123', $card);
```

Both methods also accept arrays: the normalized `{"card": …}` envelope or the bare `card` object (`type`, `subType`, `data[]`); either way the body is wrapped in `card` exactly once. The account may be an array `['type' => 'phoneNumber', 'value' => '…']`; an unknown type throws a `\ValueError`, an empty value or one longer than 64 characters an `\InvalidArgumentException`.

### Card state

The builders fill `state` from the pass lifecycle (see [builder-examples.md](builder-examples.md#samsung-card-state)). A `Card` takes at most 6 `data[]` entries (`CardNormalizer::MAX_DATA`); more throws `InvalidPayloadException` at normalization.

Card state transitions are driven through card data: set [`CardData::$state`](../src/Pass/Samsung/Model/CardData.php) ([`CardStateEnum`](../src/Pass/Samsung/Model/Shared/CardStateEnum.php): `ACTIVE`, `UPDATED`, `EXPIRED`, `REDEEMED`, `HELD`, `DELETED`, `CANCELED`, `PENDING`, `SUSPENDED`, `MIGRATED`) and tell Samsung the card changed with [`updateNotification()` / `cancelNotification()`](#samsung-server-apis-card-lifecycle).

### Response handling

```php
if ($response->isSuccessful()) {
    $data = $response->getData();          // array<string, mixed>
    $cardId = $response->getCardId();      // set when a template is created
} else {
    $statusCode = $response->getStatusCode();
    $resultCode = $response->getResultCode();       // Samsung "resultCode", null when the body has none
    $message = $response->getResultMessage();
}
```

`isSuccessful()` requires a 2xx status **and**, when the body carries one, a `resultCode` of `"0"`. Bodiless answers (add / update card for user) count as successful on 2xx.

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
$endpoint = SamsungServerEndpoint::callback('https://us-tsapi.walletsvc.samsung.com');

// Hosts outside the default allowlist must be allowed explicitly
$endpoint = SamsungServerEndpoint::callback($callbackUrl, ['*.walletsvc.samsung.com', 'wallet.partner-domain.example']);
```

The `callback` URL arrives in the **unsigned** body of Send Card State, and the calls sent to it carry your signed Authorization token. `callback()` therefore only accepts an `https` URL without credentials whose host is in the allowlist, and throws an [`InvalidSamsungCallbackUrlException`](../src/Exception/Api/InvalidSamsungCallbackUrlException.php) (`\InvalidArgumentException`, `WalletKitException`) otherwise. The default, `SamsungServerEndpoint::DEFAULT_ALLOWED_HOSTS`, is `['*.walletsvc.samsung.com']`: the domain of the public endpoint and of the callback Samsung documents (`https://us-tsapi.walletsvc.samsung.com`). Entries are exact host names or `*.domain`, which matches any subdomain of `domain` at any depth but not `domain` itself (nor `evildomain`); hosts are compared case-insensitively. With the bundle, set `samsung.callback.allowedHosts`.

### Update and cancel notifications

`updateNotification()` tells Samsung that card instances changed: Samsung then calls your **Get Card Data** endpoint. `cancelNotification()` expires the matching card instances (`eventId` for `ticket`, `vehicleNumber` for `boardingpass`); `state` defaults to `CANCELED`. Both are rate limited (HTTP 429 → `RateLimitException`).

`updateNotification()` accepts the states Samsung documents for it (`SamsungWalletClient::UPDATE_NOTIFICATION_STATES`): `ACTIVE`, `UPDATED`, `EXPIRED`, `REDEEMED`, `HELD`, `DELETED`, `SUSPENDED` and `MIGRATED`, the last one only with `atwLink` and `oldRefId`. Any other state (`CANCELED`: use `cancelNotification()`; `PENDING`) throws an [`InvalidSamsungCardStateException`](../src/Exception/Api/InvalidSamsungCardStateException.php) before anything is sent.

```php
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

$client->updateNotification($endpoint, 'card-id-123', CardTypeEnum::LOYALTY, [
    ['refId' => 'member-42', 'state' => CardStateEnum::UPDATED],
    ['refId' => 'member-43', 'state' => CardStateEnum::EXPIRED, 'fields' => 'balance'],
    ['refId' => 'member-44-v2', 'state' => CardStateEnum::MIGRATED, 'oldRefId' => 'member-44', 'atwLink' => $atwLink],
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

Samsung cards have a lifecycle driven by card data. Use `updateCardTemplate()` for template changes, set the instance state on `CardData::$state`, and notify Samsung through the Server APIs so devices fetch the new data.

| Scenario | Method | Push behavior |
|----------|--------|---------------|
| Change the card template (title, design, ...) | `updateCardTemplate(template, cardId)` | Implicit push |
| Push new data to added cards | `updateCardForUser(cardId, card)` | Explicit push |
| Card instances changed (data or state) | `updateNotification(endpoint, cardId, type, data)` | Samsung calls Get Card Data |
| Expire / cancel card instances | `cancelNotification(endpoint, cardId, type, data)` | Explicit |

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
| Pay as you go | `payasyougo` | `PayAsYouGoAttributes` (no barcode: the spec defines none) |
| Generic | `generic` | `GenericAttributes` |
| Digital key | `digitalkey` | [`DigitalKeyAttributes`](../src/Pass/Samsung/Model/DigitalKey/DigitalKeyAttributes.php) |
| Reservation | `reservation` | [`ReservationAttributes`](../src/Pass/Samsung/Model/Reservation/ReservationAttributes.php) |
| Transit card | `transitcard` | [`TransitCardAttributes`](../src/Pass/Samsung/Model/TransitCard/TransitCardAttributes.php) |
| Clip | `clip` | [`ClipAttributes`](../src/Pass/Samsung/Model/Clip/ClipAttributes.php) |

Boarding pass dates (`estimatedOrActualStartDate`, `estimatedOrActualEndDate`, `boardingTime`, `gateClosingTime`, epoch milliseconds) each need their UTC offset (`estimatedOrActualStartDateUtcOffset: 'UTC+09:00'`, …), the local time at the departure or arrival point: the normalizer throws `InvalidPayloadException` for a date set without it.

[`CardSubTypeEnum`](../src/Pass/Samsung/Model/Shared/CardSubTypeEnum.php) adds `doors`, `hotels`, `cars`, `rentalcars`, `restaurants`, `accommodations`, `etickets`, `taxis`, `activities`, `businesstrips` and `trips` (valid combinations per type are listed in the [Samsung card specifications](https://developer.samsung.com/wallet/DesignYourCard/CardSpecifications/Common.html)). The Samsung-only types (`idcard`, `payasyougo`, `digitalkey`, `reservation`, `transitcard`, `clip`) have builders, `WalletPass::samsungIdCard()` and so on (see [Samsung-only card types](builder-examples.md#samsung-only-card-types)), or you can build the `Card` directly.

Nested attributes use shared value objects, flattened to dotted keys by the normalizers:

| Value object | Keys | Card types |
|---|---|---|
| [`SamsungProvision`](../src/Pass/Samsung/Model/Shared/SamsungProvision.php) (`$provision`) | `provision.data`, `provision.interval` | `idcard`, `digitalkey`, `ticket`, `loyalty`, `payasyougo` |
| [`SamsungFile`](../src/Pass/Samsung/Model/Shared/SamsungFile.php) (`$idPhoto`, still accepts a Base64 string) | `idPhoto`, `idPhoto.format`, `idPhoto.status` | `idcard`, `ticket`, `loyalty` |
| `SamsungFile` list (`DigitalIdAttributes::$documents`, at most 5) | `document{1-5}`, `document{i}.format`, `document{i}.status` | `idcard` |
| [`SamsungRelatedCoupon`](../src/Pass/Samsung/Model/EventTicket/SamsungRelatedCoupon.php) list (`EventTicketAttributes::$relatedCoupons`, at most 3) | `relCoupon{1-3}.*` | `ticket` |
| [`SamsungDateDetails`](../src/Pass/Samsung/Model/Shared/SamsungDateDetails.php) (`$startDateDetails`, `$endDateDetails`) | `startDate.zoneId`, `.literalValue`, `.address` (and `.relativeNotiTime` on generic cards) | `ticket`, `generic`, `reservation` |
| `SamsungDateDetails` (`ReservationAttributes::$arrival`) | `arrival.time`, `arrival.zoneId`, `arrival.literalValue`, `arrival.address` | `reservation` |
| `SamsungImage` (`GenericAttributes::$image1`, still accepts a URL string) + `$image1Status` | `image1`, `image1.darkUrl`, `image1.lightUrl`, `image1.status` | `generic` |

A detail the card type does not document (e.g. `relativeNotiTime` on a ticket, `time` on a start date) or too many documents or related coupons throw `InvalidPayloadException`. `provision.data` and `barcode.secretKey` are credentials: never log them. `ReservationAttributes::$membership` is sent as a JSON-encoded string (`"[\"M1\",\"M2\"]"`), as in Samsung's examples.

Translations go in `CardData::$localization`, a list of [`Localization`](../src/Pass/Samsung/Model/Localization.php). A localization usually carries only the translated attributes: pass them as an array of Samsung attribute keys with scalar values, sent as is (`new Localization('fr', ['title' => 'Adhésion', 'noticeDesc' => 'Valide'])`). A full attributes object (e.g. `GenericAttributes`) is still accepted. An empty array, non-string keys or non-scalar values throw `InvalidPayloadException`.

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

[`IssuanceHelper`](../src/Api/IssuanceHelper.php) builds the three link types of Samsung's [Add Card Links](https://developer.samsung.com/wallet/AddCardsToSamsungWallet/AddCardLinks.html). In all of them, `cardId` is the card template ID from the Samsung Wallet Partners portal (at most 32 characters).

| Link | Method | Output | Use it when |
|------|--------|--------|-------------|
| Data Transmit | `samsungAddToWalletUrl($cardId, $cdataToken)` | `https://a.swallet.link/atw/v3/{cardId}#Clip?cdata={cdata}` | The card data travels in the link. The token expires about 30 seconds after it is issued: build the link when the user clicks. |
| Data Fetch | `samsungDataFetchUrl($cardId, $refId, $certificateId)` | `https://a.swallet.link/atw/v3/{certificateId}/{cardId}#Clip?pdata={refId}` | Samsung Wallet fetches the card from your "Get Card Data" endpoint (`{partner server}/cards/{cardId}/{refId}`). The link does not expire: suits emails and QR codes. |
| Data Action | `samsungDataActionUrl($cardId, $certificateId, SamsungDataActionEnum::USER_AUTH)` | `https://a.swallet.link/atw/v3/{certificateId}/{cardId}#Clip?adata=user_auth` | Samsung Wallet runs the action (`user_auth`: authenticates the user), then calls your "Request Action" endpoint (`{partner server}/cards/{cardId}[/{refId}]/requestAction`, see [Samsung partner endpoints](bundle.md#samsung-partner-endpoints)). `adata` is at most 16 characters; `user_auth` is the only documented value. |

```php
use Jolicode\WalletKit\Api\IssuanceHelper;
use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;
use Jolicode\WalletKit\Api\Samsung\SamsungDataActionEnum;

$helper = new IssuanceHelper();

// Data Transmit Link — generate on click (e.g. in a controller that redirects).
// $serializer->normalize($card) already returns the {"card": …} envelope: do not wrap it again.
$cdata = (new SamsungCardTokenizer($credentials))->tokenize('CARD', $serializer->normalize($card));
$url = $helper->samsungAddToWalletUrl($cardId, $cdata);

// Data Fetch Link — $refId must be unguessable (max 128 chars): anyone with the link can add the card.
$url = $helper->samsungDataFetchUrl($cardId, $refId, $credentials->certificateId);

// Data Action Link — starts a "Request Action" call to your partner server.
$url = $helper->samsungDataActionUrl($cardId, $credentials->certificateId, SamsungDataActionEnum::USER_AUTH);
```

Notes:

- A Data Transmit Link carries the whole card, encrypted then signed (see [Card data tokens](#card-data-tokens)), so even a minimal coupon yields a `cdata` token of more than 2 KB. Samsung documents no maximum length and `samsungAddToWalletUrl()` enforces none: prefer **Data Fetch Links** by default, especially for large cards, and keep Data Transmit Links for small cards that must not hit your server. `SamsungWalletClient::addCardForUser()` provisions a card without any link.
- Invalid arguments (empty or too-long IDs, a certificate ID that is not 4 alphanumeric characters) throw `InvalidIssuanceArgumentException` (a `\ValueError` implementing `WalletKitException`).
- With the Symfony bundle, the Get Card Data endpoint behind Data Fetch Links is answered by your `SamsungCardDataProviderInterface` implementation (see [Google and Samsung callbacks](bundle.md#google-and-samsung-callbacks)).

### Web and email buttons

Samsung requires partners to send **both impression and click events** for every "Add to Samsung Wallet" entry point. The partner code and both tracking URLs (`RDClickUrl`, `RDImpressionUrl`) come from the Partners Portal and are held by [`SamsungButtonTracking`](../src/Api/Samsung/SamsungButtonTracking.php), which rejects an empty partner code and non-HTTPS URLs. [`SamsungWebButton`](../src/Api/Samsung/SamsungWebButton.php) builds the button settings:

| Method | Output |
|---|---|
| `renderTag($cardId, $cdata, $buttonId, $tracking, $options)` | `<samsung:wallet cardid="…" cdata="…" partnercode="…" buttonid="…" rdclickurl="…" rdimpressionurl="…"></samsung:wallet>`, every value HTML-escaped |
| `tagAttributes(…)` | The same attributes as an array (lowercase names), to render with your template engine |
| `addButtonConfig($cardId, $cdata, $buttonId, $targetId, $tracking, $options)` | The settings of `samsungWallet.addButton({…})`, in camelCase (`cardId`, `partnerCode`, `targetId`, `RDClickUrl`, `RDImpressionUrl`, …) |
| `emailButton($atwUrl, $imageUrl, $tracking)` | `{url, imageUrl, impressionUrl}`: Samsung's `URL`, `IMAGE_URL` and `RD_IMPRESSION_URL` for email buttons |

Options (tag attribute names; `addButtonConfig()` maps them to camelCase): `buttontype` (`btnSW`, `btnATSW` or `qrcode`), `inline` and `showforced` (booleans), `locale`, `mediatheme` (`default`, `inversion`, `lightonly` or `darkonly`), `target`. Unknown options and invalid values throw `InvalidIssuanceArgumentException` (a `\ValueError` implementing `WalletKitException`).

```php
use Jolicode\WalletKit\Api\Samsung\SamsungButtonTracking;
use Jolicode\WalletKit\Api\Samsung\SamsungWebButton;

$tracking = new SamsungButtonTracking($partnerCode, $rdClickUrl, $rdImpressionUrl);
?>
<script src="<?= SamsungWebButton::SCRIPT_URL ?>"></script>
<?= SamsungWebButton::renderTag($cardId, $cdata, 'atw-button', $tracking, ['buttontype' => 'btnSW', 'locale' => 'en']) ?>
```

As with Data Transmit Links, the `cdata` token expires about 30 seconds after it is issued: render the button with a fresh token.

With the Symfony bundle, set all three settings to get a `SamsungButtonTracking` service (`wallet_kit.samsung.button_tracking`). Setting only some of them is a configuration error:

```yaml
wallet_kit:
  samsung:
    button:
      partnerCode: '%env(SAMSUNG_PARTNER_CODE)%'
      rdClickUrl: '%env(SAMSUNG_RD_CLICK_URL)%'
      rdImpressionUrl: '%env(SAMSUNG_RD_IMPRESSION_URL)%'
```

---

## Credentials reference

[`SamsungCredentials`](../src/Api/Credentials/SamsungCredentials.php) holds the partner configuration.

| Property | Type | Required | Description |
|----------|------|----------|-------------|
| `partnerId` | `string` | yes | Samsung partner ID |
| `privateKeyPath` | `string` | yes | Path to the RSA private key (PEM) |
| `certificateId` | `string` | yes | Certificate identifier from the Samsung Partner site (required in every Authorization JWS) |
| `publicKeyPath` | `?string` | for card data tokens | Samsung public certificate (PEM): encrypts `cdata` / `ctemplate` / `ntemplate` / `ndata` tokens and verifies inbound notification signatures |

Bundle configuration (`config/packages/wallet_kit.yaml`):

```yaml
wallet_kit:
    samsung:
        partnerId: '%env(SAMSUNG_PARTNER_ID)%'
        privateKeyPath: '%env(SAMSUNG_PRIVATE_KEY_PATH)%'
        certificateId: '%env(SAMSUNG_CERTIFICATE_ID)%'
        publicKeyPath: ~           # Samsung certificate: encrypts card data tokens, verifies inbound JWS (callbacks get 401 while null)
        apiBatchSize: 100          # default
        apiBatchInterval: 30       # default (seconds)
        callback:                  # Partner server endpoints (see bundle.md)
            certificateId: ~       # expected certificateId of Samsung's JWS header; null = unchecked
            acceptRelativePath: false
            maxClockSkew: 30       # seconds
            cardDataFormat: auto   # auto | cdata | card
            allowedHosts: ['*.walletsvc.samsung.com'] # hosts accepted for the Send Card State "callback" URL
            allowUnverifiedRequests: false # development only: accept unsigned callbacks while publicKeyPath is null
```

The throttled dispatcher (`ThrottledSamsungDispatcher`, see [bundle.md](bundle.md#throttled-bulk-operations)) queues template creations and updates, Update / Cancel / Send Notifications, and server-initiated provisioning for many cards: `dispatchBulkAddCardForUser()` (`addCardForUser()`) and `dispatchBulkUpdateCardForUser()` (`updateCardForUser()`).

---

## Full example

Create a card template, then notify Samsung when a user's card changes.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Symfony\Component\HttpClient\HttpClient;

// 1. Set up the API client
$credentials = new SamsungCredentials(
    partnerId: 'your-partner-id',
    privateKeyPath: '/path/to/private-key.pem',
    certificateId: 'YMtt',                      // Samsung Partner site certificate identifier
    publicKeyPath: '/path/to/samsung.crt',      // encrypts card data tokens
    region: SamsungRegionEnum::EU,
);

$client = new SamsungWalletClient(
    httpClient: HttpClient::create(),
    normalizer: WalletSerializerFactory::create(),
    authenticator: new SamsungRequestAuthenticator($credentials),
    credentials: $credentials,
);

// 2. Create the card template
$response = $client->createCardTemplate(new CardTemplate(
    title: '15% off your next purchase',
    countryCode: 'FR',
    cardType: CardTypeEnum::COUPON,
    subType: CardSubTypeEnum::OTHERS,
));

if (!$response->isSuccessful()) {
    throw new \RuntimeException('Failed to create card template: ' . $response->getStatusCode() . ' / ' . $response->getResultCode());
}

$cardId = $response->getCardId();

// 3. Later, once a user added card "coupon-001" (Send Card State gave cc2 "fr"),
//    notify Samsung that its content changed
$client->updateNotification(SamsungServerEndpoint::publicDomain('fr'), $cardId, CardTypeEnum::COUPON, [
    ['refId' => 'coupon-001', 'state' => CardStateEnum::UPDATED],
]);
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
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Symfony\Component\HttpClient\HttpClient;

$credentials = new SamsungCredentials(
    partnerId: 'your-partner-id',
    privateKeyPath: '/path/to/private-key.pem',
    certificateId: 'YMtt',
    publicKeyPath: '/path/to/samsung.crt',
);

$authenticator = new SamsungRequestAuthenticator($credentials);

$client = new SamsungWalletClient(
    httpClient: HttpClient::create(),
    normalizer: WalletSerializerFactory::create(), // registers the CardTemplate normalizer
    authenticator: $authenticator,
    credentials: $credentials,
);
```

Build the Serializer with [`WalletSerializerFactory::create()`](../src/Builder/WalletSerializerFactory.php) — it registers every normalizer this package ships (including the Samsung ones like [`SamsungImage`](../src/Pass/Samsung/Model/Shared/SamsungImage.php) and [`SamsungBarcode`](../src/Pass/Samsung/Model/Shared/SamsungBarcode.php)).
