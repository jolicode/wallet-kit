# Changelog

## Unreleased

### Added

- **Apple Pass Designer templates** — `PassDesignerTemplate::load()` reads a `.pkpasstemplate` saved by Pass Designer (folder, or ZIP with ext-zip: zip-slip and size limits enforced). `withFieldValue()` / `withFieldValues()`, `withFieldLabel()`, `withBarcodeMessage()` / `withBarcodes()` and `withImage()` / `withoutImage()` personalize it. `toBuilder($context, $imageUrlResolver, as:, locale:)` returns the matching vertical builder for Apple, Google and Samsung. The Apple pass is the template with the context's identity; Google and Samsung get text modules, card rows, images, barcode, colors and dates derived from it. `appleImages()`, `localizations()` and `appleContext()` feed the packager and the context, and `unmappedKeys()` lists Apple-only keys. Image URLs for Google and Samsung come from an `ImageUrlResolverInterface` (`ArrayImageUrlResolver`, `CallableImageUrlResolver`). See [docs/pass-designer.md](docs/pass-designer.md).
- **Apple denormalizers** — every Apple normalizer now also denormalizes (`AppleDenormalizerTrait`), so `pass.json` (and `personalization.json`) can be read back into the models: `$serializer->deserialize($json, Pass::class, 'json')`. Unknown keys are ignored, a legacy single `barcode` is read, and colors may be `rgb()`, `#rrggbb` or `#rgb`.
- **Apple iOS 27 keys (Pass Designer)** — `PassTypeEnum::POSTER_GENERIC`, `PassStructure::$footerFields`, `Pass::$featuredActions` (`FeaturedAction`), `Pass::$stripColor`, `Pass::$logoSymbolName`, and the `primaryLogo`, `secondaryLogo` and `artwork` images in `ApplePassImageEnum`.
- **Apple APNs certificate authentication** — `ApplePushNotifier` takes an `ApnsAuthenticatorInterface`: `AppleApnsCertificateAuthenticator` pushes with the pass type certificate over mutual TLS (one identity per pass type, optional `AppleCredentials::$apnsCertificatePath`), `AppleApnsJwtAuthenticator` wraps the p8 JWT (an `AppleApnsJwtProvider` is still accepted). Bundle: `apple.apnsAuth` (`jwt` / `certificate`, auto-detected by default) and `apple.apnsCertificatePath` / `apnsCertificatePassword`.
- **APNs delivery options** — `ApnsPushOptions` (`apns-expiration`, `ApnsPushOptions::deliverOnce()`, `apns-collapse-id` up to 64 bytes) as an optional argument of `sendUpdateNotification()` / `sendBatchUpdateNotifications()`.
- **Apple bulk pushes (bundle)** — `ThrottledPushDispatcher::dispatchUpdateNotificationsForSerialNumbers()` and `dispatchUpdateNotificationsForPassType()` push each device once, reading and queuing tokens in chunks of `pushBatchSize` within one throttled batch group. Bulk lookups come from the new optional `PushTokenLookupRepositoryInterface`, implemented by `DoctrinePassRegistrationRepository`.
- **Apple `.pkpasses` bundles** — `ApplePassBundler` (1 to 10 passes, 150 MB at most), `ApplePassPackager::MIME_TYPE_PKPASS` / `MIME_TYPE_PKPASSES`.
- **Apple images** — `ApplePassImages` builder (`add($image, $path, $scale, $locale)`, accepted by `package()` and `ApplePassProviderInterface::getPassImages()`), `ApplePassImageEnum`, and opt-in strict validation (`ApplePassPackager` third argument, bundle `apple.strictImageValidation`): known names only, PNG content, Apple's maximum sizes.
- **Apple semantic tag enums** — `TransitSecurityProgramEnum` for the three `*SecurityPrograms` tags and `PassengerCapabilityEnum` for `passengerCapabilities`.
- **Samsung Wallet support** — 8 card types (BoardingPass, EventTicket, Coupon, GiftCard, Loyalty, Generic, DigitalId, PayAsYouGo) with unified JSON envelope model, normalizers, and builder integration for all 7 cross-platform verticals.
- **`Color` value object** — unified color handling with `Color::fromRgb()`, `Color::fromHex()`, `Color::fromRgbString()` factory methods and `->rgb()` / `->hex()` output, replacing raw string color values across all platforms.
- **Apple registration lifecycle hardening (bundle)** — idempotent re-registrations on the Apple Web Service (unchanged device + token writes nothing), in-place push token rotation with hashed-token logging (`PassRegistrationOutcome` + `RegistrationResult` on `PassRegistrationRepositoryInterface::register()`), tolerant unregister that always answers `200` on authenticated requests (Apple's contract — error answers leave zombie registrations), and an optional `AppleRegistrationHandlerInterface` hook for application-side cleanup of external push resources on register / rotation / unregister (best-effort: handler failures are logged and never break the device contract).
- **Google Wallet API coverage** — `GoogleWalletClient` gains `addClassMessage()` / `addObjectMessage()`, `listClasses()` / `listObjects()`, sparse `patchClassFields()` / `patchObjectFields()`, `modifyLinkedOfferObjects()`, `insertJwt()` / `validateJwt()`, issuer CRUD, `insertSmartTap()`, `getPermissions()` / `updatePermissions()` and `setPassUpdateNotice()`. `GoogleSaveLinkGenerator` exposes `generateJwt()` and `signJwt()`.
- **Google Wallet models** — `classTemplateInfo` on every class, loyalty rewards tiers and account labels, transit `custom*Label` fields, `activationOptions`, `watermark` and object `deviceContext`, flight `carrierIcaoCode` and class `homepageUri`, loyalty `discoverableProgram`.
- **Builder** — `addGoogleMessage()`, `addGoogleImageModule()`, `addGoogleTextModule()` (object or class), `withGoogleSmartTap()` and `withGoogleClassTemplateInfo()`.
- **Google-only builder setters** — on every vertical: `withGoogleCallbackOptions()`, `withGoogleSecurityAnimation()`, `withGoogleViewUnlockRequirement()`, `withGoogleRotatingBarcode()`, `withGoogleSaveRestrictions()`, `withGoogleHeroImage()` and `withGoogleLogo()` (mapped to each vertical's logo field; Transit `withLogo()` and Loyalty `withProgramLogo()` become aliases). Per vertical: loyalty `withLoyaltyPoints()` / `withSecondaryLoyaltyPoints()` / `withPoints()`, gift card `withBalance()` / `withBalanceMicros()`, event ticket `withSeat()` / `withTicketType()`, offer `withDetails()` / `withFinePrint()`, generic `withGoogleNotifications()`. `mutateGoogle()` is now only needed for the remaining fields.
- **Google rotating barcode values** — `GoogleWalletClient::uploadTransitRotatingBarcodeValues()` (multipart media upload) and `downloadTransitRotatingBarcodeValues()` (`alt=media`, raw body kept).
- **Google `jwt.validate` with a JSON pass** — `GoogleWalletClient::validateJsonPass()` sends unsigned claims as `jsonResource`.
- **Typed Google issuer, Smart Tap and permissions** — models in `Pass\Android\Model\Issuer` with normalizers and denormalizers; `insertIssuer()`, `updateIssuer()`, `insertSmartTap()` and `updatePermissions()` accept them besides arrays. `GoogleApiResponse::toModel()` / `toModels()` and `GoogleWalletClient::getIssuerModel()`, `listIssuerModels()`, `getPermissionsModel()` convert responses on demand (new optional `DenormalizerInterface` constructor argument, defaulting to the normalizer).
- **Apple Wallet models** — iOS 17/18 pass keys (poster event tickets: `eventLogoText`, `footerBackgroundColor`, `useAutomaticColors`, venue URLs and contacts, `upcomingPassInformation`…), field `dataDetectorTypes` / `ignoresTimeZone`, new seat and semantic tags.
- **Apple personalization** — `Personalization` model packaged as `personalization.json`, `ApplePassPackager::signPersonalizationToken()`, and a bundle `personalize` web service endpoint with `ApplePersonalizationHandlerInterface`.
- **Apple bundle** — optional `ApplePassLocalizationProviderInterface` / `ApplePassPersonalizationProviderInterface`; several pass type identifiers, each with its own certificate (`wallet_kit.apple.passTypes`, `ApplePassPackagerRegistry`).
- **Samsung Wallet** — card types `digitalkey`, `reservation`, `transitcard`, `clip`, new sub-types, missing attributes on existing card types, `CardData::$state`; `SamsungWalletClient` template, update/cancel notification, notification and service availability endpoints (`SamsungServerEndpoint`).
- **Bundle** — `IssuanceHelper` service, Samsung bulk push / add-card-for-user dispatch, Google bulk messages.
- **Samsung Data Fetch Link** — `IssuanceHelper::samsungDataFetchUrl($cardId, $refId, $certificateId)` builds `https://a.swallet.link/atw/v3/{certificateId}/{cardId}#Clip?pdata={refId}`.
- **Google save link modes** — `GoogleSaveLinkPayload` plus `generate()`, `generateObjectOnlySaveLink()` and `generateSaveLinkForObjectIds()` on `GoogleSaveLinkGenerator`: object-only and ID-only ("skinny") payloads, several passes per link across verticals, shared classes sent once.
- **Google save link `origins` claim** — new `origins` constructor argument (bundle: `google.saveLinkOrigins`); the claim is always sent.
- **Google save link length check** — links above 1800 characters throw `SaveLinkTooLongException`.
- **Failed pending operations (bundle)** — `wallet-kit:pending-operations:list`, `:retry` and `:purge` commands to inspect, re-queue and delete failed operations; `recover --fail-unconfigured`.
- **Samsung bulk cancel and send notifications (bundle)** — `ThrottledSamsungDispatcher::dispatchBulkCancel()` / `dispatchBulkSendNotification()` (`cancel` / `send_notification` operations).
- **Google and Samsung context defaults** — `WalletPlatformContext::withGoogleDefaults()` / `withSamsungDefaults()`, filled by `WalletContextFactory` from the new `google.issuerName` / `defaultReviewStatus` / `defaultObjectState` and `samsung.language` / `providerName` / `appLink*` config keys.

- **Apple builder relevance and semantics** — `addAppleRelevantDate()`, `addAppleLocation()` (at most 10), `withAppleMaxDistance()` and `withAppleSemantics()` on every builder, no `mutateApple()` needed. Explicit semantic tags override the derived ones key by key.
- **Apple barcode formats** — `BarcodeFormatEnum::CODE_39`, `CODABAR`, `EAN_13` and `I2OF5`, mapped to Google (`CODE_39`, `CODABAR`, `EAN_13`, `ITF_14`) and Samsung (`CODE_39`, `CODABAR`, `EAN_13`, `ITF`).
- **Samsung "Request Action" endpoint (bundle)** — `POST {prefix}/samsung/cards/{cardId}/{refId}/requestAction` (`wallet_kit_samsung_request_action`), signature-verified and deduplicated like the other Samsung callbacks, answered by an optional `SamsungActionHandlerInterface` (`SamsungActionRequest` → `SamsungActionResult`: 200, 204, 400 or 409).
- **Samsung Data Action Link** — `IssuanceHelper::samsungDataActionUrl($cardId, $certificateId, SamsungDataActionEnum::USER_AUTH)` builds `https://a.swallet.link/atw/v3/{certificateId}/{cardId}#Clip?adata=user_auth`.
- **Samsung Add to Wallet buttons** — `SamsungWebButton` (`<samsung:wallet>` tag, `samsungWallet.addButton()` settings, email button) and `SamsungButtonTracking` (partner code, click and impression tracking URLs); bundle `samsung.button.*` config registers the tracking service.
- **Samsung-only builders** — `WalletPass::samsungIdCard()`, `samsungPayAsYouGo()`, `samsungDigitalKey()`, `samsungReservation()`, `samsungTransitCard()` and `samsungClip()`, with sub-type validation.
- **Samsung models** — `provision.*` (`SamsungProvision`), `idPhoto.format/status` and `document{i}` (`SamsungFile`), event ticket related coupons (`SamsungRelatedCoupon`), date details and reservation `arrival.*` (`SamsungDateDetails`), generic `image1` variants and status, and the barcode keys of boarding pass, digital key, reservation, ticket and transit card shapes.

### Deprecated

- **APNs sandbox** — the `$sandbox` argument of `ApplePushNotifier` and the bundle `apple.apnsSandbox` option: pass update pushes only work in the production environment. `true` still selects the sandbox host until 2.0.
- **String semantic tag values** — strings in `SemanticTags::$departureLocationSecurityPrograms`, `$destinationLocationSecurityPrograms`, `$passengerEligibleSecurityPrograms` and `$passengerCapabilities`; use the enum cases.

### Security

- **Apple `personalize` endpoint no longer signs arbitrary content (behaviour change)** — the unauthenticated `POST …/personalize` route signed any token for any serial number with the pass type certificate, which also signs `manifest.json`: sending a manifest as the "token" returned a valid signature, enough to forge a `.pkpass`. The endpoint now answers `404` unless the pass exists and still awaits personalization (`getAuthenticationToken()` and `getPassPersonalization()` both non-null), `400` for anything but an opaque token, and calls `ApplePersonalizationHandlerInterface::onPassPersonalized()` only after signing. `ApplePassPackager::signPersonalizationToken()` itself rejects non-opaque tokens with `InvalidPersonalizationTokenException` (new `isValidPersonalizationToken()` helper). Applications whose pass provider does not implement `ApplePassPersonalizationProviderInterface` now get `404` on this route.

### Changed

- **`mutateApple()` / `mutateGoogle()` / `mutateSamsung()` stack (behaviour change)** — each call adds a hook, run in the order they were added, instead of replacing the previous one.
- **Apple icon** — the packager accepts `icon@2x.png` or `icon@3x.png` without `icon.png`, as Pass Designer templates ship them.
- **Apple background image** — strict image validation allows backgrounds up to 345×505 points (poster passes) instead of 180×220.
- **Apple `pass.strings` encoding** — strings with non-ASCII characters are written as UTF-16LE with a byte order mark, as Apple asks (ASCII-only files are unchanged); invalid UTF-8 and locales containing `/` are rejected.
- **Apple `.p12` errors** — the packager (and the APNs certificate authenticator) tells a PEM file, a wrong password, a legacy RC2/3DES P12 refused by OpenSSL 3 and a corrupt file apart, with the OpenSSL errors, instead of always saying "Check the password".
- **Apple bundle push authentication** — without the three p8 settings, the push notifier now uses the pass type certificate instead of failing to mint a JWT.
- **Tooling** — `castor-php/php-qa` is pinned to `^0.3.4` (was `dev-main`) and CI pins Castor 1.9.1 (Castor ≥ 1.8 required; after upgrading Castor, remove `.castor/vendor`). PHPStan bumped to 2.4.0.
- **Stricter spec checks** — `spec:diff:google --properties` now compares every `@phpstan-type <Name>Type` shape under `src/Pass/Android/Model` (sub-models included, not only the 14 class/object files) and fails on model keys the discovery schema doesn't have ("Extra in PHP", allowlist: `tools/spec/allowlist/google-extra.php`) and on stale allowlist entries. `spec:check:apple` / `spec:check:samsung` also compare what upstream publishes per key — required (Apple `required`, Samsung `(Required)`), coarse JSON type and allowed values (Apple barcode formats, Samsung "Acceptable values") — with the shapes, and record that metadata in the snapshots. Deliberate differences go under `'@meta'` in the allowlists.
- **Faster tests** — key material is generated once per PHPUnit process (`tests/Support/TestKeys.php`) instead of in every `setUp()`: the suite went from ~51 s to ~2 s locally. PHPUnit now runs in random order and fails on risky tests and warnings.
- **Spec checks** — `spec:check:apple` and `spec:check:samsung` now compare the models with Apple's and Samsung's published specs (the JSON keysets become upstream snapshots, plus hand-curated allowlists in `tools/spec/allowlist/`) instead of with a file generated from the models themselves. `spec:diff:google --properties` parses multi-line phpstan shapes correctly and fails on missing non-deprecated properties. CI runs all spec commands, and `cs-check` / `phpstan` go through `castor qa:*` again (`castor-php/php-qa` bumped for Castor ≥ 1.8).
- **Samsung partner endpoints (behaviour change)** — the inbound JWS `API.path` is checked against the received request path without query (relative `/cards/{cardId}/{refId}` only with `samsung.callback.acceptRelativePath`), the `utc` skew is ±30 s (`callback.maxClockSkew`), the header `certificateId` is only checked when `callback.certificateId` is set, and verified requests with an already-seen `x-request-id` are deduplicated through `cache.app`. Get Card Data answers the plain `{"card": …}` object when no `publicKeyPath` is set instead of a 500 (`callback.cardDataFormat`: `auto` / `cdata` / `card`) and defaults `data[].state` to `ACTIVE`.
- **Google client ID validation** — `patchClassFields()`, `patchObjectFields()`, `addClassMessage()`, `addObjectMessage()` and `modifyLinkedOfferObjects()` (including the linked offer IDs) now reject IDs outside `[A-Za-z0-9._-]` with `\InvalidArgumentException` before any request, like the CRUD methods.
- **Throttled operations** — Google and Samsung processors now record a non-2xx API response as a failure (it was silently counted as a success). Google adds `patch_class`, `patch_object` and `add_message` operations; Samsung adds `add_card_for_user`.
- **Bundle controllers** — public aliases by class name, so the shipped route files resolve them.
- **Pending-operation queue hardening (behaviour change)** — permanent Google / Samsung errors (`400`, `404`, `409` on Google creations, corrupt payloads) fail at once; operations of a platform with no processor are failed instead of staying `pending` forever; processors are built lazily (one broken platform no longer breaks the others; the processor tag needs a `platform` attribute); `DoctrinePendingOperationRepository::enqueue()` no longer flushes the caller's unit of work; `ThrottledGoogleDispatcher::dispatchBulkOperation()` validates the operation type and `fields` before queuing. See [UPGRADE.md](UPGRADE.md).
- **Samsung API client and card templates (BC break)** — aligned with the current Samsung Wallet docs. `CardTemplate` drops `templateRefId` (`title` moves first and becomes optional, still required by `createCardTemplate()`) and gains `prtnrCardData`, `prtnrCardState`, `state` (`CardTemplateStateEnum`) and `layout` (`CardTemplateLayout` with header / primary / auxiliary presets, `Pass\Samsung\Model\Template\`); the template body no longer carries `prtnrId` / `cardId` and `CardTemplateNormalizer::PARTNER_ID` / `CARD_ID` are removed (stored payloads with `templateRefId` still denormalize). The `KR` region now calls `/KR/atw/v1/cards/…` for `addCardForUser()` / `updateCardForUser()`. `SamsungApiResponse::isSuccessful()` also requires a `resultCode` of `"0"` when the body has one (bundle operations answering HTTP 200 with another code now fail), with new `getResultCode()`, `getResultMessage()` and `getCardId()`. `addCardForUser()` / `updateCardForUser()` accept a `Card` and no longer double-wrap an already normalized `{"card": …}` envelope; the account is a `SamsungAccount` (`SamsungAccountTypeEnum`) or a `{type, value}` array, validated. `IssuanceHelper::samsungAddToWalletUrl()` throws `SamsungCdataTooLongException` above 2048 characters.
- **Samsung Add to Wallet link (BC break)** — `IssuanceHelper::samsungAddToWalletUrl()` now builds the documented Data Transmit Link `https://a.swallet.link/atw/v3/{cardId}#Clip?cdata={cdata}` (the former `a.wallet.samsung.com` host is dead) and URL-encodes the token. Invalid card IDs (empty or over 32 characters) and empty tokens throw `\ValueError`.
- **Samsung reservation `membership` (behaviour change)** is now sent as a JSON-encoded string (`"[\"M1\"]"`), as in Samsung's examples, instead of a JSON array.
- **Google save links no longer expire by default (behaviour change)** — the hard-coded `exp = iat + 3600` claim is gone from save links, `generateJwt()` and `signJwt()`, matching Google's JWT spec, so links in emails and QR codes keep working. Opt in with the `linkTtlSeconds` constructor argument (bundle: `google.saveLinkTtl`).

### Fixed — payloads now match what Apple, Google and Samsung accept

- **Samsung payloads and builder mapping (BC break)** — Pay-As-You-Go cards no longer send a barcode; required boarding pass, event ticket, coupon and generic keys are required in the models, generic app links are optional; boarding pass dates carry their `*.utcOffset`; flights map departure / arrival / boarding / gate closing times and require the departure, transit gets `withDepartureDateTime()` / `withArrivalDateTime()` / `withBoardingDateTime()`; event tickets get `withIssueDate()` and `withSamsungSubType()`; the card `state` follows the Google object state and the Apple voided / expiration; `data[]` is capped at 6 entries. Samsung validation moves from `build()` to `$built->samsung()`, so Apple / Google callers are no longer blocked by Samsung data. See [UPGRADE.md](UPGRADE.md).

Builder and normalizer output is now checked against each platform's reference: a pinned copy of the Google Wallet discovery document (rev 20261209), Apple's Wallet Passes key lists, and Samsung's Card Specifications (`tests/Fixtures/`). See [UPGRADE.md](UPGRADE.md) for the migration.

- **Google** — class/object pairs in all 7 verticals were rejected by the API. `EventTicketClass.eventName` / `finePrint` are `LocalizedString`; `venue` / `dateTime` are `EventVenue` / `EventDateTime`; `confirmationCodeLabel` is an enum; Flight policies live in `boardingAndSeatingPolicy`; `ValueAddedModuleData`, `SaveRestrictions`, `RotatingBarcode` (`initialRotatingBarcodeValues`) and TOTP details (`parameters`, `algorithm`) follow the spec; keys Google doesn't know are gone (`hexBackgroundColor` on GiftCard/Loyalty/Offer objects, `notifyPreference` on Generic, `localizedTransitOperatorName`, `customTransitTypeLabel`, `MerchantLocation.merchantName`). Required fields are now set or enforced: Generic `header`/`cardTitle`, Flight `localScheduledDepartureDateTime`, Loyalty `programLogo`/`programName`, Transit `logo`.
- **Google** — the default review status is `UNDER_REVIEW` instead of `DRAFT` (a draft class cannot hold objects).
- **Google** — `MerchantLocation`, `ValueAddedModuleData`, `SaveRestrictions`, `Review` and rotating-barcode normalizers were missing from `WalletSerializerFactory`, so any payload using them failed to serialize.
- **Apple** — `webServiceURL` / `authenticationToken` from the context (`withAppleDefaults()`, Symfony bundle) now reach `pass.json`, validated as a pair (HTTPS, token ≥ 16 chars).
- **Apple** — the 14 service URLs (`changeSeatURL`, `managementURL`, …, `registerServiceAnimalURL`, `requestWheelchairURL`) and `orderFoodURL` are top-level `Pass` keys instead of semantic tags; `businessChatIdentifier` is removed. `EventDateInfo` uses `date`, `ignoreTimeComponents`, `timeZone`, `unannounced`, `undetermined`. `Barcode.altText` is omitted when null, an empty `userInfo` is omitted instead of encoding as `[]`, and `RelevantDate` supports the single `date` form.
- **Samsung** — images and barcodes are flat dotted keys (`logoImage.darkUrl`, `barcode.value`, `serial1.serialType`); `locations` is a JSON string (≤ 10 entries, ≤ 1024 chars) whose entries require `address` and `name`; `serialType` / `ptFormat` / `ptSubFormat` use the documented values and are always set by the barcode mapper; `fontColor` is `dark`/`light`.
- **Samsung builders** — gift card number and PIN go to the barcode (not `amount`), titles are no longer hard-coded, `providerName` is never empty, event/coupon/generic dates come from the event schedule or validity window, coupons emit the required `editableYn`/`deletableYn`/`displayRedeemButtonYn`/`notificationYn`, flights map seat, class, boarding group/sequence, airport names and gates (`departGate`/`arriveGate`), loyalty maps the member name (`user`) and account id.

### Added (alongside the payload fixes)

- `mutateGoogle(callable)` on every builder. Required-field checks run after `mutateGoogle()` / `mutateSamsung()`, so mutators can supply fields too.
- Builder setters: `withGoogleHeader()` (Generic), `withLocalScheduledDepartureDateTime()` (Flight), `withProgramLogo()` (Loyalty), `withLogo()`, `withTitle()`, `withRoute()`, `withSeatNumber()` (Transit), `withVenue()`, `withEventDateTime()` (EventTicket), `withAppleAuthenticationToken()`, `withSamsungMainImage()`, `withSamsungLogo()`, `withSamsungNotice()` (all).
- `SamsungWalletContext::$providerName` (`withSamsung(providerName: …)`).
- `MissingRequiredFieldException`, `InvalidAppleWebServiceException`, `InvalidPayloadException` (all `WalletKitException`).
- Conformance tests: every Google, Apple and Samsung model is instantiated fully populated and its output validated against the pinned platform references.

### Fixed

- **Samsung API host** — Partner API calls (templates, `/atw`, notification templates) now go to the public service domain `https://tsapi-card.walletsvc.samsung.com`. The previous `api-{us1,eu1,kr}.mpay.samsung.com` hosts don't exist (the EU default didn't even resolve).
- **Samsung card data tokens** — `cdata` / `ctemplate` / `ntemplate` / `ndata` are now a JWS wrapping a JWE encrypted to Samsung's certificate (`RSA1_5` + `A128GCM`), as Samsung's security spec requires. Before, they were only signed.
- **Samsung card templates** — the template calls now send `{"cardTemplate":{…}}` with `prtnrId` (plus `cardId` on update), built from the new `CardTemplate` model. Before, they sent a double-wrapped per-user `Card`.
- **Samsung / Google path IDs** — IDs in URLs are now percent-encoded. Google class/object IDs outside `[A-Za-z0-9._-]` are rejected before any request.
- **Google 429** — a rate-limit response with a non-JSON body (HTML, plain text) now raises `RateLimitException` instead of `HttpRequestException`.
- **APNs batches** — a transport error on one token (an eager request failure, a response failure, or a failure on the `ExpiredProviderToken` retry) is now reported for that token only. It no longer stops the whole batch.
- **APNs 429 in the bundle** — only the throttled operations are re-queued, and they don't use up an attempt. Pushes that APNs already accepted are no longer sent again (`ProcessResult::addRateLimited()`).

### Changed (breaking)

- `SamsungWalletClient::createCard()` / `updateCard()` are replaced by `createCardTemplate(CardTemplate)` / `updateCardTemplate(CardTemplate, string $cardId)`.
- `SamsungWalletClient::pushCardUpdate()` (undocumented `/wltex/cards/{cardId}?eventId=…` route) is removed: use the documented `updateNotification(SamsungServerEndpoint, …)`.
- `SamsungCredentials::$publicKeyPath` (Samsung's certificate) is required to build `cdata` / `ctemplate` / `ntemplate` / `ndata` tokens.
- `GoogleWalletClient::patchClass()` / `patchObject()` now take a required `array $fields` and only send `id` plus those fields. Bundle `patch_class` / `patch_object` operations need a `fields` list (`ThrottledGoogleDispatcher::dispatchBulkOperation(…, fields: […])`).
- Bundle: Samsung pending-operation payloads are now `create` → `{cardTemplate}`, `update` → `{cardId, cardTemplate}` and `push` → `{cardId, cardType, refId, state, fields?, cc2? | callback?}` (an Update Notification). `ThrottledSamsungDispatcher` takes `CardTemplate` objects. Operations already queued with the old payloads will fail.

### Fixed — Apple payloads and builder mapping

- **Empty pass structure** — a pass without fields encoded `"generic":[]`; it is now `"generic":{}`, as Wallet expects a dictionary.
- **Event ticket** — venue, event dates and doors open now reach the Apple pass: venue and date fields, back fields, `relevantDates` and semantic tags (`eventName`, `eventStartDate`, `eventEndDate`, `venueName`, `venueDoorsOpenDate`, `attendeeName`).
- **Flight** — seating (gate, group, seat, class) and departure time reach the Apple pass, with `relevantDates` and flight semantic tags. Origin and destination fall back to the airport name and are left out when unknown, instead of being written with an empty value.
- **Loyalty** — the account ID reaches the Apple pass (`account` field, `membershipProgramNumber` semantic tag).
- **Bundle Web Service without URL** — when no Web Service URL could be generated (CLI, worker), a per-pass token set with `withAppleAuthenticationToken()` made `build()` throw. A token without a URL is now ignored and the pass has no Web Service, as the configuration promises. A URL without a token still throws.
- **`WifiNetwork::$password` is required (BC break)** — Apple requires it; it is always written.

### Fixed — Symfony bundle queue and DI wiring

- **Wallet serializer** — bundle services now use a dedicated `wallet_kit.serializer` (`WalletSerializerFactory::create()`) instead of the application's `serializer`, which doesn't carry the wallet-kit normalizers and produced payloads the platforms rejected.
- **Google bulk operations** — `GoogleWalletPair` had no normalizer, so queued Google pairs could neither be stored nor read back. The new `GoogleWalletPairNormalizer` stores `{vertical, issuerClass, passObject}`; the processor reads it back as a `NormalizedGoogleWalletPair`, sent as is (`GoogleWalletClient` pair methods accept both).
- **Throttled dispatchers** — only registered for configured platforms (a Google-only app no longer gets an Apple dispatcher referencing missing services).
- **`WalletContextFactory`** — the router is optional, a missing Apple route or a non-HTTPS generated URL (`http://localhost` in CLI) no longer breaks context creation, and `apple.webServiceUrl` sets the URL explicitly.
- **Entities** — explicit snake_case column names and named indexes: no underscore naming strategy required anymore.
- **Rate limits** — Google and Samsung `RateLimitException` no longer become failures: the current and unsent operations of the batch are re-queued, earlier ones keep their outcome. Re-queuing after throttling no longer uses up an attempt (`PendingOperationRepositoryInterface::release()`).
- **No orphaned operations** — duplicate Apple push tokens (same pass type) share the outcome of their push, an unexpected processor exception counts as a failed attempt instead of leaving the batch `processing`, and operations without an outcome are marked failed.
- **Pending-operation repository** — `dequeue()` no longer clears the whole entity manager (it refreshes the claimed rows only), and `SKIP LOCKED` is only used where supported (PostgreSQL, MySQL 8.0+, MariaDB 10.6+; `FOR UPDATE` on older MySQL/MariaDB).

### Added — Symfony bundle

- `wallet-kit:pending-operations:recover` command: resets stale `processing` operations and re-dispatches every pending batch group (run it from cron or the Scheduler).
- `apple.webServiceUrl` bundle option.
- `PendingOperationRepositoryInterface::release()` and `findPendingBatchGroups()` (**BC break** for custom implementations).

### Fixed — Google Wallet callbacks

- **Lost events on handler failure** — the callback nonce was stored before the handler ran, so when the handler threw, Google's retry was acknowledged as a duplicate and never dispatched. The nonce is now released when the handler throws (`GoogleCallbackNonceStore::release()`); the exception still surfaces (`500`), so Google retries and the retry reaches the handler.
- **Callbacks rejected after Google's root keys expire** — `HttpGoogleSigningKeyProvider` kept root keys in memory for the life of the worker and trusted cache entries whose keys had all expired, so every callback got `401` until a restart. Keys are now fetched again when none is still valid (at most once a minute), kept in memory for at most an hour (`memoryTtlSeconds`), and never cached past the expiration of the last key.

### Changed (breaking) — Google Wallet callbacks

- `GoogleCallbackHandlerInterface::onPassSaved()` / `onPassDeleted()` also receive the callback's `string $nonce` (`''` when Google omits it) and `int $expTimeMillis`. See [UPGRADE.md](UPGRADE.md#google-wallet-callback-fixes-unreleased).

### Fixed — Apple push and registrations (bundle)

- **Same token under several pass types** — the Apple push processor deduplicated push tokens across the whole batch, so a token registered for two pass types (two APNs topics) was only pushed to the first one, and the other operation was recorded with that push's outcome. Tokens are now pushed once per (pass type, token), each operation getting its own topic's outcome.
- **APNs 410 scope** — a 410 removed the device's registrations for every pass type. It now removes only the registrations of the pass type that got the 410, made before the APNs `timestamp` (now `ApnsPushResponse::getUnregisteredAt()`; "now" when APNs omits it). A push token rotation refreshes `PassRegistration::$registeredAt`, so a stale 410 never removes a rotated token.
- **Concurrent registrations** — two registrations of the same pass racing on the unique constraint answered `500` (`EntityManagerClosed`): the failed ORM flush closed the EntityManager. The insert now goes through DBAL in a savepoint, so the EntityManager stays open and the loser rotates the token as expected. The race path no longer calls `clear()` on the caller's EntityManager.

### Changed (breaking) — Apple push and registrations (bundle)

- `PassRegistrationRepositoryInterface::unregisterByPushToken(string $pushToken): void` is replaced by `unregisterInactivePushToken(string $pushToken, string $passTypeId, \DateTimeImmutable $inactiveSince): int`. See [UPGRADE.md](UPGRADE.md#apple-push-and-registration-fixes-unreleased).

### Deprecated — final audit

- `SamsungRequestIdStore::markSeen()`: use `claim()`, and `release()` when processing fails.

### Added — final audit

- **Builder parity** — Apple transit passes show the route, departure / boarding / arrival times, seat, passenger and ticket number, with derived semantic tags (station names, `original*Date`, time zones, `seats`, `passengerName`, `transitProvider`, `confirmationNumber`). Transit `withPassengerName()` (Google `passengerNames`, Samsung `user`, Apple field and tag) and a Google `ticketLeg` (route, local times, seat). Google flight classes get `localScheduledArrivalDateTime`, `localBoardingDateTime` and `localGateClosingDateTime`; Apple flights `originalBoardingDate`, `originalArrivalDate` and `destinationLocationTimeZone`. Apple gift cards show the balance (header field with `currencyCode`, `balance` tag), loyalty cards the points and secondary points, offers the details (secondary field) and fine print (back field).
- **Apple builder setters** — `withAppleRelevantDate()` (iOS 17 and earlier), `addAppleBeacon()` (at most 10), `withAppleNfc()`, `withAppleLogoText()`, `withAppleSharingProhibited()` and `withApplePreferredStyleSchemes()` on every builder; Pass Designer templates seed them, so builder calls override the template.
- **APNs provider token refresh (Apple)** — `ApplePushNotifier::sendBatchUpdateNotifications()` refreshes an expired provider token once per batch (instead of once per token) and sends every `ExpiredProviderToken` retry concurrently; results keep input order. `sendUpdateNotification()` goes through the same path.
- **APNs delivery options in the queue (bundle)** — every `ThrottledPushDispatcher::dispatch*()` method takes an optional `ApnsPushOptions`, stored as `apnsOptions` in the queued payload and sent by `ApplePushProcessor` (one APNs batch per pass type and options). New `ApnsPushOptions::toArray()` / `fromArray()`.
- **One class call per class (Google)** — new `GoogleWalletClient::createOrUpdateClass()` and `createOrUpdateObject()` (`createOrUpdatePass()` now calls both). `GoogleApiProcessor` creates or updates each class once per batch for its `create_or_update` operations; a class failure fails every operation of that class.
- **Google class and object models from responses** — the class and object resources of all 7 verticals (and their sub-models) denormalize: `GoogleApiResponse::toModel()` / `toModels()` work with e.g. `LoyaltyObject::class`, unknown keys are ignored. New `GoogleWalletClient::getClassModel()` / `getObjectModel()`.
- **Samsung queued card updates** — `ThrottledSamsungDispatcher::dispatchBulkUpdateCardForUser()` and the `update_card_for_user` operation (`SamsungWalletClient::updateCardForUser()`).
- **Samsung Request Action without refId** — route `wallet_kit_samsung_request_action_no_ref` (`POST {prefix}/samsung/cards/{cardId}/requestAction`); the refId then comes from `actionPayload.refId` (or is null).
- **Atomic callback deduplication** — the Google nonce and Samsung `x-request-id` stores claim ids atomically (optional `LockFactory`, else `CacheInterface::get()`; plain PSR-6 stays best effort); the bundle injects `lock.factory` when available. `SamsungRequestIdStore::claim()` / `release()`.
- **Pass Designer** — templates are serializable (the images are embedded and written back to a new temporary directory); `warnings()` lists the enum values from a newer Pass Designer that `load()` skipped (`AppleDenormalizerContext::LENIENT_ENUMS` for your own denormalization).

### Security — final audit

- **Samsung callbacks fail closed** — without `samsung.publicKeyPath`, Samsung callbacks are rejected (401) instead of being processed unauthenticated. `samsung.callback.allowUnverifiedRequests: true` (development only) restores the old behavior.
- **Samsung callback host allowlist** — the `callback` URL of Send Card State arrives unsigned and receives signed Server API calls: `SamsungServerEndpoint::callback($url, $allowedHosts)` only accepts hosts in the allowlist (default `['*.walletsvc.samsung.com']`, bundle `samsung.callback.allowedHosts`), checked when dispatching and when processing; others throw `InvalidSamsungCallbackUrlException` (permanent failure in the queue).

### Fixed — final audit

- **Samsung replay protection** — an `x-request-id` is only kept once the handler, card data provider or action handler succeeded: when it throws or answers 5xx, Samsung's retry is processed again.
- **Samsung routing** — `POST …/cards/{cardId}/requestAction` is no longer matched by the card state route as a `refId`.
- **Samsung push states** — `SamsungWalletClient::updateNotification()` rejects states Update Notification does not accept (and `MIGRATED` without `atwLink` / `oldRefId`) with `InvalidSamsungCardStateException`; `dispatchBulkPush()` validates the operations (keys, card type, state, `cc2` or callback host) before queuing, and the processor fails invalid ones permanently.

- **UTC registration dates (bundle)** — `PassRegistration` dates are created in UTC, and `DoctrinePassRegistrationRepository::unregisterInactivePushToken()` converts the APNs 410 timestamp to UTC, so a registration made after the 410 is never removed because of the server's time zone. `ApnsPushResponse::getUnregisteredAt()` is in UTC.
- **Unknown Google enum values** — values this version does not know (e.g. a new `role` or `state`) are kept as the raw string instead of becoming `null`, and are normalized back unchanged.
- **Samsung coupon expiry** — falls back to the Apple expiration date (`withAppleExpiration()`) before `0`.
- **Apple background image size** — strict image validation allows 180 × 220 points again, and 345 × 505 only on poster passes: poster event tickets and `posterGeneric` passes (`maxWidth()` / `maxHeight()` take `$posterPass`).
- **Pass Designer templates**
  - The extracted images of a zipped template stay on disk as long as a builder or the `ApplePassImages` from `appleImages()` uses them, not only the template.
  - Each `build()` gets its own copy of the template's objects: changing a built pass no longer leaks into the next build.
  - What vertical setters derive (e.g. a gift card `withBalance()`) overrides the template's semantic tags; `withAppleSemantics()` still wins over both.
  - Without `locale:`, Google and Samsung get the texts of the default localization (`tooling.json` development region, else `en`, else the first one) instead of raw `pass.strings` keys.
  - `pass.json` validation: `formatVersion` must be an integer of at least 1, style keys and `userInfo` must be objects; a UTF-8 BOM is ignored. Folder images are size-checked like ZIP entries. `\101` octal escapes in `pass.strings` are decoded. `unmappedKeys()` reports `relevantDate`, `relevantDates` and `labelColor`. The Samsung main image falls back to the logo. A flight without a departure date, or a transit pass without seat or reservation number, fails with an `InvalidPassDesignerTemplateException` naming the `pass.json` tag and the builder setter to use.
- **Exception contract** — `IssuanceHelper`, `SamsungWebButton` and `SamsungButtonTracking` throw `InvalidIssuanceArgumentException` (a `\ValueError`); `ApplePassImages`, `ArrayImageUrlResolver`, `ApnsPushOptions`, the Google save link generator and payload, `GoogleWalletClient` argument checks, Google normalizers and `NormalizedGoogleWalletPair` throw `InvalidPayloadException` (an `\InvalidArgumentException`); `PassDesignerTemplate` throws `InvalidPassDesignerTemplateException` for unknown image names; bundle dispatchers and processors throw `InvalidPendingOperationException`, invalid `cc2` `InvalidSamsungServerEndpointException`, missing openssl in callback verifiers `MissingExtensionException` and missing optional services `MissingServiceException`, each with the same SPL parent as before. All implement `WalletKitException`, and a test keeps it that way.

## [1.0.0](https://github.com/jolicode/wallet-kit/releases/tag/v1.0.0)

### Added

- **Apple Wallet support** — typed PHP models for `pass.json` payloads covering all Apple pass types (boarding pass, coupon, event ticket, generic, store card) with full Symfony Serializer normalizers.
- **Google Wallet support** — class and object models for all Google Wallet verticals (EventTicket, Flight, Generic, GiftCard, Loyalty, Offer, Transit) with normalizers.
- **Fluent builder API** — `WalletPass` factory with 7 verticals (`generic`, `offer`, `loyalty`, `eventTicket`, `flight`, `transit`, `giftCard`), `WalletPlatformContext` with `->withApple()`, `->withGoogle()` for single or multi-platform builds.
- **Spec check tooling** — Castor tasks to verify Apple and Google models against their respective baselines (`spec:check:apple`, `spec:check:google`) with baseline refresh commands.
- **Google Wallet API baseline tracking** — discovery document revision tracking (current: `20260409`) with automated drift detection.
