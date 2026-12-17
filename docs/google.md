# Google Wallet

This page covers authentication, CRUD operations, and save-link generation for Google Wallet passes using the library's API layer.

> Need to provision a Google Cloud project, Issuer ID, or service-account key first? See the [Google setup guide](setup/google.md).

---

## Authentication

Google Wallet uses OAuth2 with a service account. Download a service-account JSON key file from the Google Cloud console and point [`GoogleCredentials`](../src/Api/Credentials/GoogleCredentials.php) at it.

[`GoogleOAuth2Authenticator`](../src/Api/Auth/GoogleOAuth2Authenticator.php) builds an RS256 JWT assertion from the service-account key and exchanges it for an access token via `https://oauth2.googleapis.com/token`. Tokens are cached in memory and refreshed automatically (with a 60-second safety margin before expiry).

```php
use Jolicode\WalletKit\Api\Auth\GoogleOAuth2Authenticator;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Symfony\Component\HttpClient\HttpClient;

$credentials    = new GoogleCredentials('/path/to/service-account.json');
$httpClient     = HttpClient::create();
$authenticator  = new GoogleOAuth2Authenticator($httpClient, $credentials);

$token = $authenticator->getToken(); // TokenInterface
$token->getAccessToken(); // string — Bearer token
$token->isExpired();      // bool
```

You never need to call `getToken()` yourself when using `GoogleWalletClient` -- it handles token acquisition internally on every request.

Requires the `openssl` PHP extension.

---

## CRUD operations

[`GoogleWalletClient`](../src/Api/Google/GoogleWalletClient.php) wraps the Google Wallet REST API (`https://walletobjects.googleapis.com/walletobjects/v1/`).

```php
use Jolicode\WalletKit\Api\Google\GoogleWalletClient;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/** @var NormalizerInterface $normalizer */
$client = new GoogleWalletClient($httpClient, $normalizer, $authenticator);
```

All mutating methods accept a [`GoogleWalletPair`](../src/Builder/GoogleWalletPair.php) that bundles the vertical, issuer class, and pass object. Read methods take a [`GoogleVerticalEnum`](../src/Builder/GoogleVerticalEnum.php) and an ID string.

### Classes

```php
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;

// Create
$response = $client->createClass($pair);

// Read
$response = $client->getClass(GoogleVerticalEnum::GENERIC, '3388000000012345.my_class');

// Full update (PUT)
$response = $client->updateClass($pair);

// Partial update (PATCH): only "id" + the listed top-level fields are sent
$response = $client->patchClass($pair, ['hexBackgroundColor']);
```

`patchClass()` / `patchObject()` throw `\ValueError` when the field list is empty or names a field that the normalized resource does not have. A field left at `null` is not normalized, so it can't be patched this way. Use `update*()` to replace the whole resource.

Class and object IDs must match `[A-Za-z0-9._-]+` (Google's `{issuerId}.{identifier}` format). Any other ID throws `InvalidPayloadException` (an `\InvalidArgumentException`) before a request is sent.

### Objects

```php
$response = $client->createObject($pair);

$response = $client->getObject(GoogleVerticalEnum::GENERIC, '3388000000012345.my_object');

$response = $client->updateObject($pair);

$response = $client->patchObject($pair, ['state']);
```

### Sparse updates

To patch from an already normalized array instead of a pair, use `patchClassFields()` / `patchObjectFields()`:

```php
$response = $client->patchObjectFields(GoogleVerticalEnum::LOYALTY, '3388000000012345.member_42', [
    'loyaltyPoints' => ['balance' => ['int' => 1250]],
]);

$response = $client->patchClassFields(GoogleVerticalEnum::LOYALTY, '3388000000012345.gold', [
    'hexBackgroundColor' => '#1a237e',
]);
```

### Messages

Add a message to a single object (its holder is notified) or to a class (every holder of an object of that class is notified). Pass a [`Message`](../src/Pass/Android/Model/Shared/Message.php) model or an already normalized array:

```php
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MessageTypeEnum;

$message = new Message(
    header: 'Gate change',
    body: 'Your gate is now B12.',
    id: 'gate-change-1',
    messageType: MessageTypeEnum::TEXT_AND_NOTIFY,
);

$client->addObjectMessage(GoogleVerticalEnum::FLIGHT, '3388000000012345.boarding_001', $message);
$client->addClassMessage(GoogleVerticalEnum::FLIGHT, '3388000000012345.af123_2026_05_01', $message);
```

### Listing classes and objects

Both list methods are paginated: pass the `nextPageToken` of the previous page as `$token`, and optionally `$maxResults`. The response data is `{resources: [...], pagination: {nextPageToken, resultsPerPage}}`.

```php
$token = null;

do {
    $response = $client->listObjects(GoogleVerticalEnum::GENERIC, '3388000000012345.my_class', $token, maxResults: 100);
    $data = $response->getData();

    foreach ($data['resources'] ?? [] as $object) {
        // ...
    }

    $token = $data['pagination']['nextPageToken'] ?? null;
} while (null !== $token);

$response = $client->listClasses(GoogleVerticalEnum::GENERIC, issuerId: '3388000000012345');
```

### Linked offers

Link or unlink offer objects to a loyalty or event ticket object (any other vertical throws `InvalidPayloadException`, an `\InvalidArgumentException`):

```php
$client->modifyLinkedOfferObjects(
    GoogleVerticalEnum::LOYALTY,
    '3388000000012345.member_42',
    addOfferObjectIds: ['3388000000012345.offer_summer'],
    removeOfferObjectIds: ['3388000000012345.offer_spring'],
);
```

### JWT insertion

`insertJwt()` inserts every class and object of a signed "savetowallet" JWT in one call (response data: `{resources: {...}, saveUri: "https://pay.google.com/gp/v/save/..."}`); `validateJwt()` checks it without inserting anything. Sign the JWT with [`GoogleSaveLinkGenerator`](#save-links):

```php
$jwt = $generator->generateJwt($pair);

if ($client->validateJwt($jwt)->isSuccessful()) {
    $saveUri = $client->insertJwt($jwt)->getData()['saveUri'] ?? null;
}
```

`validateJsonPass()` runs the same check on an **unsigned** pass: the JWT claims (`{iss, aud, typ, payload…}`) as an array, or as an already encoded JSON string. It is sent as `jsonResource.json`:

```php
$client->validateJsonPass([
    'aud' => 'google',
    'typ' => 'savetowallet',
    'payload' => ['genericObjects' => [$serializer->normalize($pair->passObject)]],
]);
```

### Issuers, Smart Tap and permissions

These endpoints take either a model from [`Pass\Android\Model\Issuer`](../src/Pass/Android/Model/Issuer/) (`Issuer`, `SmartTap`, `Permissions` / `Permission` and their nested types) or the plain Google REST array:

```php
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Issuer;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerContactInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfoActionEnum;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permission;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\PermissionRoleEnum;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SmartTap;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;

$client->listIssuers();                       // issuers the service account can access
$client->getIssuer('3388000000012345');
$client->insertIssuer(new Issuer(
    name: 'Example Gym',
    contactInfo: new IssuerContactInfo(email: 'wallet@example.com'),
    callbackOptions: new CallbackOptions(url: 'https://example.com/google/callback'),
));
$client->updateIssuer('3388000000012345', $issuer); // full replace (PUT), model or array
$client->patchIssuer('3388000000012345', ['homepageUrl' => 'https://example.com']);

$client->insertSmartTap(new SmartTap(id: '3388000000012345.tap', merchantId: '...', infos: [
    new IssuerToUserInfo(action: IssuerToUserInfoActionEnum::S2AP, value: $s2apJwt),
]));

$client->getPermissions('3388000000012345');
// Replaces the complete permission list (models and arrays can be mixed)
$client->updatePermissions('3388000000012345', [
    new Permission('owner@example.com', PermissionRoleEnum::OWNER),
    ['emailAddress' => 'ops@example.com', 'role' => 'WRITER'],
]);
```

Responses stay raw arrays unless you ask for a model. `getClassModel()`, `getObjectModel()`, `getIssuerModel()`, `listIssuerModels()` and `getPermissionsModel()` do it for you; they throw `ApiResponseException` on a non-2xx answer:

```php
$class = $client->getClassModel(GoogleVerticalEnum::LOYALTY, '3388000000012345.gold');     // LoyaltyClass
$object = $client->getObjectModel(GoogleVerticalEnum::LOYALTY, '3388000000012345.member'); // LoyaltyObject
$issuer = $client->getIssuerModel('3388000000012345');      // Issuer
$issuers = $client->listIssuerModels();                      // list<Issuer>
$permissions = $client->getPermissionsModel('3388000000012345'); // Permissions
```

They need a Symfony `DenormalizerInterface`: the client's fourth constructor argument, or the normalizer itself when it also denormalizes (the `Serializer` from `WalletSerializerFactory::create()` and the bundle's `wallet_kit.serializer` do). [`GoogleApiResponse`](../src/Api/Google/GoogleApiResponse.php) also exposes the conversion directly: `toModel($denormalizer, Issuer::class)` and `toModels($denormalizer, Issuer::class, 'resources')`. `toModels($denormalizer, LoyaltyObject::class)` reads a `listObjects()` page.

Keys the models do not carry (`kind`, `version`, `hasUsers`…) are dropped. An enum value this version does not know yet (a new `state`, `role`…) is kept as the raw string, so enum properties are typed `XEnum|string`: compare with `===` against a case, or check `instanceof` before reading `->value`. A model read this way normalizes back to the same payload, unknown values included.

### Transit ticket leg

The transit builder sends `TransitObject.ticketLeg` only when it has an origin and either a departure time or a validity interval, because Google rejects a leg without them. See [builder-examples.md](builder-examples.md#6-transit-bus-rail-ferry-).

### Rotating barcode values (transit)

Upload the values a transit object's rotating barcode cycles through, or download the current ones. Both validate the object ID like the CRUD methods:

```php
use Jolicode\WalletKit\Pass\Android\Model\Shared\RotatingBarcodeValues;

$client->uploadTransitRotatingBarcodeValues('3388000000012345.ticket_42', new RotatingBarcodeValues(
    startDateTime: '2026-12-11T10:00:00Z',
    values: ['code-1', 'code-2', 'code-3'],
    periodMillis: '30000',
));

$response = $client->downloadTransitRotatingBarcodeValues('3388000000012345.ticket_42');
$response->getRawBody(); // the media as Google sent it
$response->getData();    // decoded only when the media is JSON, [] otherwise
```

The upload is a `multipart/related` request to `https://walletobjects.googleapis.com/upload/walletobjects/v1/…?uploadType=multipart` with empty JSON metadata and the values as a JSON part; it also takes an already normalized array or an encoded JSON string. The download sends `alt=media`.

### Private pass update notice

Notify Google that a private pass has a pending update, so holding devices prompt the user:

```php
$client->setPassUpdateNotice($externalPassId, $updateUri, $updatedPassJwtSignature);
```

### Response handling

Every method returns a [`GoogleApiResponse`](../src/Api/Google/GoogleApiResponse.php):

```php
$response->isSuccessful();  // true when 2xx
$response->getStatusCode(); // int
$response->getData();       // array — decoded JSON body
$response->getRawBody();    // string — body as received
```

Rate-limited responses (HTTP 429) throw `RateLimitException` with the `Retry-After` value when present. Transport failures throw `HttpRequestException`.

---

## Save links

[`GoogleSaveLinkGenerator`](../src/Api/Google/GoogleSaveLinkGenerator.php) produces an "Add to Google Wallet" URL entirely offline -- no HTTP call is made. The passes are embedded in a signed [savetowallet JWT](https://developers.google.com/wallet/reference/rest/v1/Jwt) appended to `https://pay.google.com/gp/v/save/`. The JWT is signed with the service-account private key using RS256.

```php
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;

$generator = new GoogleSaveLinkGenerator(
    $normalizer,
    $credentials,
    origins: ['https://www.example.com'], // optional, see below
    linkTtlSeconds: null,                 // optional, see below
);
```

Requires the `openssl` PHP extension.

### Payload modes

| Method | Payload | Use it when |
|--------|---------|-------------|
| `generateSaveLink($pair)` | full class + full object | Nothing exists on Google's side yet. Longest link. |
| `generateObjectOnlySaveLink(...$pairs)` | full objects only | The class already exists on Google's side. |
| `generateSaveLinkForObjectIds($vertical, ...$objectIds)` | `{"id": …}` only ("skinny" JWT) | The objects were inserted through the REST API first (`createOrUpdatePass()`). Shortest link, and you can still update or disable the objects. |

To put several passes in one link — possibly across verticals, and mixing the forms above — build a [`GoogleSaveLinkPayload`](../src/Api/Google/GoogleSaveLinkPayload.php):

```php
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkPayload;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;

$payload = (new GoogleSaveLinkPayload())
    ->addPair($ticketPair)                                    // class + object
    ->addPair($secondTicketPair)                              // a class shared by several objects is sent once
    ->addPair($loyaltyPair, includeClass: false)              // object only
    ->addObjectReference(GoogleVerticalEnum::OFFER, 'issuer.offer-42'); // ID only

$url = $generator->generate($payload);
```

An empty payload throws `InvalidPayloadException` (an `\InvalidArgumentException`).

### Raw JWTs

`generateJwt($pair)` returns the signed JWT on its own (the save link is `https://pay.google.com/gp/v/save/` + this JWT), e.g. to send it through `GoogleWalletClient::insertJwt()`. A JWT sent that way travels in a request body, so the URL length limit does not apply.

`signJwt($payload, $origins)` signs an already-normalized "savetowallet" payload. Keys follow the Google naming: `{vertical}Classes` / `{vertical}Objects` (`genericObjects`, `loyaltyClasses`…). `$origins` replaces the origins given to the constructor for this JWT; leave it empty to use them:

```php
$jwt = $generator->signJwt([
    'eventTicketObjects' => [
        $normalizer->normalize($firstTicket),
        $normalizer->normalize($secondTicket),
    ],
], origins: ['https://tickets.example.com']);
```

Prefer `generate()` with a `GoogleSaveLinkPayload` for save links: it normalizes the models, sends shared classes once and checks the URL length.

### Length limit

Google documents that save links longer than about 1800 characters may fail. When the full URL is longer than `GoogleSaveLinkGenerator::MAX_URL_LENGTH` (1800), the generator throws [`SaveLinkTooLongException`](../src/Exception/Api/SaveLinkTooLongException.php) (with `$length` and `$limit`). To recover, insert the class and object through the REST API and link to the object IDs only:

```php
$client->createOrUpdatePass($pair);
$url = $generator->generateSaveLinkForObjectIds($pair->vertical, $pair->passObject->id);
```

### `origins`

The `origins` claim lists the domains allowed to show the "Add to Google Wallet" button for this JWT (used by the JavaScript web button). Each entry must look like `scheme://host[:port]`, otherwise the constructor (or `signJwt()`) throws `InvalidPayloadException` (an `\InvalidArgumentException`). The claim is always sent; it is an empty list by default.

### Link lifetime (`exp`)

By default the JWT has **no `exp` claim**, as in Google's spec and samples: links keep working in emails and QR codes. Pass `linkTtlSeconds` to add `exp = iat + ttl`. Without `exp`, a leaked link with a full payload stays usable; prefer ID-only links when you need to revoke passes (disable the object through the API).

---

## `createOrUpdatePass()`

A convenience method on `GoogleWalletClient` that handles the typical "ensure class exists, then upsert object" flow:

1. Calls `createClass()`. If the class already exists (HTTP 409), falls back to `updateClass()`.
2. Calls `createObject()`. If the object already exists (HTTP 409), falls back to `updateObject()`.
3. Throws `ApiResponseException` on any other non-successful status.

```php
$client->createOrUpdatePass($pair); // void — throws on failure
```

Each half is also available on its own: `createOrUpdateClass($pair)` (create, `updateClass()` on 409) and `createOrUpdateObject($pair)` (create, `updateObject()` on 409). Both throw `ApiResponseException` on failure. To save many passes of one class, update the class once and then each object:

```php
$client->createOrUpdateClass($pairs[0]);

foreach ($pairs as $pair) {
    $client->createOrUpdateObject($pair);
}
```

---

## Model coverage

Besides the base fields, the Google models cover:

| Model | Fields |
|-------|--------|
| Every `*Class` | `classTemplateInfo` ([`ClassTemplateInfo`](../src/Pass/Android/Model/Shared/ClassTemplateInfo.php)): card rows, details and list layout |
| [`LoyaltyClass`](../src/Pass/Android/Model/Loyalty/LoyaltyClass.php) | `rewardsTier` / `rewardsTierLabel`, `secondaryRewardsTier` / `secondaryRewardsTierLabel` (+ `localized*` variants), `accountIdLabel` / `accountNameLabel`, `discoverableProgram` |
| [`EventTicketClass`](../src/Pass/Android/Model/EventTicket/EventTicketClass.php) | `seatLabel`, `rowLabel`, `sectionLabel`, `gateLabel` |
| [`TransitClass`](../src/Pass/Android/Model/Transit/TransitClass.php) | `custom*Label` (`customSeatLabel`, `customPlatformLabel`, `customZoneLabel`…), `watermark`, `activationOptions` ([`ActivationOptions`](../src/Pass/Android/Model/Transit/ActivationOptions.php)) |
| [`TransitObject`](../src/Pass/Android/Model/Transit/TransitObject.php) | `deviceContext` ([`DeviceContext`](../src/Pass/Android/Model/Transit/DeviceContext.php)) |
| [`FlightCarrier`](../src/Pass/Android/Model/Flight/FlightCarrier.php) | `carrierIcaoCode` |
| [`FlightClass`](../src/Pass/Android/Model/Flight/FlightClass.php) | `homepageUri` |

A class template shows object fields in the card rows by field path:

```php
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardRowTwoItems;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CardTemplateOverride;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldReference;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldSelector;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TemplateItem;

$templateInfo = new ClassTemplateInfo(
    cardTemplateOverride: new CardTemplateOverride(cardRowTemplateInfos: [
        new CardRowTemplateInfo(twoItems: new CardRowTwoItems(
            startItem: new TemplateItem(firstValue: new FieldSelector([
                new FieldReference("object.textModulesData['points']"),
            ])),
            endItem: new TemplateItem(firstValue: new FieldSelector([
                new FieldReference("object.textModulesData['tier']"),
            ])),
        )),
    ]),
);
```

With the builder, use `withGoogleClassTemplateInfo($templateInfo)` (see [builder-examples.md](builder-examples.md#google-specific-options)).

---

## Credentials

[`GoogleCredentials`](../src/Api/Credentials/GoogleCredentials.php) reads and caches the service-account JSON file.

```php
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;

$credentials = new GoogleCredentials('/path/to/service-account.json');

$data = $credentials->getServiceAccountData(); // array — parsed JSON
// Keys used by the library: 'client_email', 'private_key'
```

The file is read once and kept in memory for the lifetime of the object. Throws `GoogleServiceAccountException` if the file is unreadable or contains invalid JSON.

---

## Full example

Build a generic pass with the builder, push it to Google, and generate a save link.

```php
<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\GoogleOAuth2Authenticator;
use Jolicode\WalletKit\Api\Credentials\GoogleCredentials;
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;
use Jolicode\WalletKit\Api\Google\GoogleWalletClient;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TranslatedString;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

// 1. Setup
$credentials   = new GoogleCredentials('/path/to/service-account.json');
$httpClient    = HttpClient::create();
$authenticator = new GoogleOAuth2Authenticator($httpClient, $credentials);

/** @var NormalizerInterface $normalizer */
$client    = new GoogleWalletClient($httpClient, $normalizer, $authenticator);
$generator = new GoogleSaveLinkGenerator($normalizer, $credentials);

// 2. Build the pass
$context = (new WalletPlatformContext())->withGoogle(
    classId: '3388000000012345.membership_class',
    objectId: '3388000000012345.membership_obj_001',
    issuerName: 'Example Gym',
    defaultReviewStatus: ReviewStatusEnum::UNDER_REVIEW,
    defaultObjectState: StateEnum::ACTIVE,
);

$built = WalletPass::generic($context)
    ->withPassStructure(new PassStructure(
        primaryFields: [new Field(key: 'member', value: 'Jane Doe', label: 'Member')],
    ))
    ->withGenericType(GenericTypeEnum::GYM_MEMBERSHIP)
    ->withGoogleCardTitle('Gym membership')
    ->addAppleBarcode(new Barcode(
        altText: 'Member ID',
        format: BarcodeFormatEnum::QR,
        message: 'MEM8842',
        messageEncoding: 'utf-8',
    ))
    ->build();

$pair = $built->google();

// 3. Create class + object (upsert)
$client->createOrUpdatePass($pair);

// 4. Generate a save link (offline)
$saveLink = $generator->generateSaveLink($pair);
// https://pay.google.com/gp/v/save/{jwt}

// 5. Later: update the object's header only (other fields stay untouched on Google's side)
$pair->passObject->header = new LocalizedString(new TranslatedString('en', 'Gym membership — Gold'));
$response = $client->patchObject($pair, ['header']);

if ($response->isSuccessful()) {
    // updated
}
```

---

## Without the bundle

When not using the Symfony bundle, wire the services manually as shown above. The key dependencies are:

| Service | Dependencies |
|---------|-------------|
| `GoogleCredentials` | Path to service-account JSON file |
| `GoogleOAuth2Authenticator` | `HttpClientInterface`, `GoogleCredentials` |
| `GoogleWalletClient` | `HttpClientInterface`, `NormalizerInterface`, `GoogleOAuth2Authenticator` |
| `GoogleSaveLinkGenerator` | `NormalizerInterface`, `GoogleCredentials`, optional `origins` and `linkTtlSeconds` |

With the Symfony bundle, add the `google` key to your configuration:

```yaml
# config/packages/wallet_kit.yaml
wallet_kit:
    google:
        serviceAccountJsonPath: '%kernel.project_dir%/config/google-service-account.json'
        saveLinkOrigins: ['https://www.example.com'] # optional, "origins" claim
        saveLinkTtl: ~                               # optional, seconds; adds an "exp" claim
```

The bundle registers all four services and their class aliases automatically. Inject them by type-hinting `GoogleWalletClient`, `GoogleSaveLinkGenerator`, `GoogleOAuth2Authenticator`, or `GoogleCredentials`.
