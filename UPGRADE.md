# Upgrade guide

## Builder mutators stack (unreleased)

| Before | After |
|--------|-------|
| A second `mutateApple()` / `mutateGoogle()` / `mutateSamsung()` call replaced the first hook | Every hook runs, in the order it was added. Merge your callbacks if you relied on replacing one. |

## Samsung API client and card templates (unreleased)

| Before | After |
|--------|-------|
| `new CardTemplate(templateRefId: '…', title: '…', …)` | Drop `templateRefId`: Samsung no longer documents it. `title` is the first argument, optional on update, required by `createCardTemplate()`. |
| `CardTemplateNormalizer::PARTNER_ID` / `CARD_ID` context keys | Removed: the partner ID is sent in the `x-smcs-partner-id` header and the template `cardId` in the update path. |
| `SamsungApiResponse::isSuccessful()` true on any 2xx | Also requires `resultCode` `"0"` when the body has one. Check `getResultCode()` / `getResultMessage()` on failure. |
| `addCardForUser($cardId, $serializer->normalize($card))` sent `{card: {card: …}}` | Sent once-wrapped. Pass the `Card` object directly. |
| `addCardForUser(…, ['type' => 'anything', …])` | The account type must be a `SamsungAccountTypeEnum` value (`\ValueError` otherwise) and the value 1 to 64 characters. |
| `SamsungRegionEnum::KR` had no effect | `addCardForUser()` / `updateCardForUser()` call `/KR/atw/v1/cards/…`. |
| `samsungAddToWalletUrl()` with a `cdata` token over 2048 characters | Throws `SamsungCdataTooLongException`. Use `samsungDataFetchUrl()` or `addCardForUser()`. |

## Samsung payload and builder mapping fixes (unreleased)

### Builders

| Before | After |
|--------|-------|
| `build()` threw `MissingRequiredFieldException` for missing Samsung fields | `build()` succeeds; `$built->samsung()` builds the card on its first call and throws there. `apple()` / `google()` are no longer blocked by Samsung data. The card is a snapshot of the builder at `build()` time, and `mutateSamsung()` runs on that first call. |
| Samsung flight cards built without a departure | `estimatedOrActualStartDate`, `departName` and `arriveName` are required for airlines: call `withLocalScheduledDepartureDateTime()` (or set a validity window start). |
| Event ticket `issueDate` was always "now" | `withIssueDate()`, else the validity window start, else now. |
| Event ticket sub-type was always `performances` | `withSamsungSubType()` (performances, sports, movies, entrances, others). |
| No Samsung `data[].state` | Set from `withGoogleObjectState()`, then the Apple voided flag and expiration date (see [docs/builder-examples.md](docs/builder-examples.md#samsung-card-state)). |
| Custom builders extending `AbstractWalletBuilder` | Implement `protected function buildSamsungCard(): Card` and pass `$this->samsungCardFactory()` to `BuiltWalletPass`. |
| `WalletPass::samsungPayAsYouGo($context, $title, $barcode)` | `samsungPayAsYouGo($context, $title)`: the card type has no barcode. |
| Custom builders extending `AbstractSamsungOnlyWalletBuilder` (`build()` calling `buildSamsungOnly($attributes)`) | Implement `protected function samsungAttributes(): object` instead; the base class builds the card (eagerly: Samsung-only builders still throw from `build()`). |

New setters: `FlightWalletBuilder::withArrivalDateTime()`, `withBoardingDateTime()`, `withGateClosingDateTime()`; `TransitWalletBuilder::withDepartureDateTime()`, `withArrivalDateTime()`, `withBoardingDateTime()`. Samsung dates are sent with the UTC offset of the given date, so pass dates in the local time zone of the station or airport.

### Samsung models

| Before | After |
|--------|-------|
| `PayAsYouGoAttributes(..., barcode: …)` | `barcode` removed: the Pay-As-You-Go spec has no barcode. |
| `BoardingPassAttributes(providerLogo: ?SamsungImage, seatNumber: ?string, reservationNumber: ?string)` | Required (`SamsungImage`, `string`, `string`), right after `appLinkData`. |
| `BoardingPassAttributes` dates without offsets | New `estimatedOrActualStartDateUtcOffset`, `estimatedOrActualEndDateUtcOffset`, `boardingTimeUtcOffset`, `gateClosingTimeUtcOffset` (`'UTC+09:00'`). A date without its offset throws `InvalidPayloadException` at normalization. |
| `EventTicketAttributes(mainImg: ?string, logoImage: ?SamsungImage)` | Required (`string`, `SamsungImage`). |
| `CouponAttributes(mainImg: ?string, editable/deletable/displayRedeemButton/notification: ?bool)` | Required (`string`, `bool`), right after `expiry`. |
| `GenericAttributes(appLinkLogo: string, appLinkName: string, appLinkData: string, mainImg: ?string)` | `mainImg: string` is required (after `noticeDesc`); the app links are optional `?string = null` and omitted when null. |
| `Card` with any number of `data[]` entries | At most 6 (`CardNormalizer::MAX_DATA`), else `InvalidPayloadException`. |

## Apple Wallet feature gaps (unreleased)

| Before | After |
|--------|-------|
| `new ApplePushNotifier($httpClient, $jwtProvider, sandbox: false)` | Drop `sandbox`: the argument is deprecated (pass update pushes are production only). `true` still uses the sandbox host until 2.0. |
| `new ApplePushNotifier(jwtProvider: $provider)` (named argument) | The second argument is now `authenticator`: an `AppleApnsJwtProvider` or any `ApnsAuthenticatorInterface`. Positional calls are unchanged. |
| Bundle `apple.apnsSandbox` | Deprecated, remove it. |
| Bundle without `apnsKeyPath` / `apnsKeyId` / `apnsTeamId`: pushes failed with an `AuthenticationException` | Pushes use the pass type certificate (`apnsAuth: certificate`). Set `apnsAuth: jwt` to require the p8 key. |
| `SemanticTags(passengerCapabilities: ['PKPassengerCapabilityPreboarding'])` | `[PassengerCapabilityEnum::PREBOARDING]`; same for the `*SecurityPrograms` tags with `TransitSecurityProgramEnum`. Strings still work but trigger a deprecation. |
| Non-ASCII `pass.strings` written as UTF-8 | Written as UTF-16LE with a BOM. Code that reads the generated files back must decode UTF-16. |
| `ApplePassPackager` "Unable to parse P12 certificate … Check the password." | The message names the cause (PEM file, wrong password, legacy algorithm, corrupt file). Update any code matching the old text. |
| `ThrottledPushDispatcher::dispatchForTokens($tokens, $passTypeId, $serialNumber)` | `$serialNumber` is optional; operations without it have no `serialNumber` payload key. |

Custom `PassRegistrationRepositoryInterface` implementations keep working. Implement the new optional `PushTokenLookupRepositoryInterface` to use `dispatchUpdateNotificationsForPassType()` (it throws a `\LogicException` without it) and to look up several serial numbers in one query.

## Contributors: Castor tooling (unreleased)

`castor-php/php-qa` is now pinned to `^0.3.4` and needs Castor ≥ 1.8 (CI uses 1.9.1). If `castor qa:phpstan` or `qa:cs:check` crashes with `ArgumentCountError` in `Castor\Import\Remote\ComposerApplication::__construct`, your `.castor/vendor` predates the pin: run `rm -rf .castor/vendor` and any `castor` command reinstalls it.

## Apple payload and builder mapping fixes (unreleased)

| Before | After |
|--------|-------|
| `new WifiNetwork('ssid')` (no password) | `password` is required: `new WifiNetwork('ssid', 'password')`. Apple rejects Wi-Fi tags without it. |
| `withAppleAuthenticationToken()` / `withAppleWebService(null, $token)` without any URL threw `InvalidAppleWebServiceException` | The token is ignored and the pass has no Web Service. A URL without a token still throws. |
| `createApplePass(PassTypeEnum, PassStructure)` in custom builders | Takes optional `?SemanticTags $derivedSemantics` and `list<RelevantDate> $derivedRelevantDates`. |

Event ticket, flight and loyalty Apple passes now carry more fields, `relevantDates` and `semantics`. If `mutateApple()` set them, it still runs last and wins; the new `addAppleRelevantDate()`, `addAppleLocation()`, `withAppleMaxDistance()` and `withAppleSemantics()` cover the usual cases.

## Payload conformance fixes (unreleased)

These changes make the generated payloads match what Apple, Google and Samsung actually accept. Most of them change public model constructors or enum values. Payloads built with the old shapes were already rejected by the platforms, so code that "worked" was producing invalid passes.

### Builders

| Before | After |
|--------|-------|
| Google classes defaulted to `ReviewStatusEnum::DRAFT` | Default is `UNDER_REVIEW`. Pass `defaultReviewStatus: ReviewStatusEnum::DRAFT` to `withGoogle()` to keep drafts. |
| Loyalty / Transit / Flight Google payloads built without a logo or departure time | `build()` throws `MissingRequiredFieldException`. Call `withProgramLogo()`, `withLogo()`, `withLocalScheduledDepartureDateTime()` (or set a validity window start). |
| Apple `webServiceURL` set on the context was silently dropped | It now reaches `pass.json` and must come with a token: put it on the context or call `withAppleAuthenticationToken()`. URL over HTTPS, token ≥ 16 chars, else `InvalidAppleWebServiceException`. |
| `withAppleWebService('http://…')` threw `\ValueError` | Throws `InvalidAppleWebServiceException`. |
| Samsung payloads with empty `providerName`, app links, dates or notice | `build()` throws `MissingRequiredFieldException` for fields the card type requires. Pass `providerName` (or rely on the Apple organization / Google issuer name) and the app links to `withSamsung()`, and see the "Required inputs" table in [docs/builder-examples.md](docs/builder-examples.md#required-inputs). |
| Samsung coupon `expiry` defaulted to now + 365 days | Taken from the validity window end (`withGoogleValidityWindow()`); required. |

Required-field validation runs after `mutateGoogle()` / `mutateSamsung()`, so a mutator can still provide any field the builder has no setter for.

### Google models

| Before | After |
|--------|-------|
| `EventTicketClass(eventName: 'x', localizedEventName: …)` | `eventName: LocalizedString` (required); `localizedEventName` removed |
| `EventTicketClass(finePrint: 'x', localizedFinePrint: …)` | `finePrint: LocalizedString`; `localizedFinePrint` removed |
| `EventTicketClass(venue: LocalizedString, dateTime: LocalizedString)` | `venue: EventVenue(name, address)`, `dateTime: EventDateTime(start, end, doorsOpen, doorsOpenLabel, customDoorsOpenLabel)` |
| `EventTicketClass(confirmationCodeLabel: LocalizedString)` | `confirmationCodeLabel: ConfirmationCodeLabelEnum`; free text goes to `customConfirmationCodeLabel` |
| `FlightClass(boardingPolicy: …, seatClassPolicy: …)` | `boardingAndSeatingPolicy: new BoardingAndSeatingPolicy(boardingPolicy: …, seatClassPolicy: …)` |
| `GiftCardObject` / `LoyaltyObject` / `OfferObject` `hexBackgroundColor` | Removed (set it on the class) |
| `GenericClass` / `GenericObject` `notifyPreference` | Removed |
| `TransitClass` `localizedTransitOperatorName`, `customTransitTypeLabel` | Removed (use `transitOperatorName`) |
| `MerchantLocation(merchantName: …, latitude, longitude)` | `MerchantLocation(latitude, longitude)` |
| `ValueAddedModuleData(id, totalValue, fields: list<ValueAddedField>)` | `ValueAddedModuleData(header, body, image, uri, sortIndex, viewConstraints: ModuleViewConstraints)`; `ValueAddedField` removed |
| `SaveRestrictions(restrictionStatus: SaveRestrictionStatusEnum)` | `SaveRestrictions(restrictToEmailSha256: string)`; `SaveRestrictionStatusEnum` removed |
| `RotatingBarcode(values: …)` | `RotatingBarcode(initialRotatingBarcodeValues: …)` |
| `RotatingBarcodeTotpDetails(totpParameters: …)` | `RotatingBarcodeTotpDetails(parameters: …, algorithm: TotpAlgorithmEnum)` |

### Apple models

| Before | After |
|--------|-------|
| `SemanticTags(changeSeatURL: …, managementURL: …, …)` (12 URL / contact keys) | Same named arguments on `Pass` (top-level keys), plus `registerServiceAnimalURL`, `requestWheelchairURL` |
| `SemanticTags(orderFoodURL: …)` | `Pass(orderFoodURL: …)` |
| `SemanticTags(businessChatIdentifier: …)` | Removed (not an Apple key) |
| `EventDateInfo(startDate, endDate, timeZone)` | `EventDateInfo(date, ignoreTimeComponents, timeZone, unannounced, undetermined)` |
| `RelevantDate(startDate, endDate)` | Unchanged, plus `RelevantDate::at($date)` for the single-date form; mixing both forms throws `InvalidPayloadException` |
| `barcodes[].altText: null` in output | Key omitted |

### Samsung models

| Before | After |
|--------|-------|
| Nested `"barcode": {"value": …}`, `"logoImage": {"darkUrl": …}` | Flat keys: `"barcode.value"`, `"logoImage.darkUrl"`, `"serial1.serialType"` (consumers of the normalized arrays must read the dotted keys) |
| `"locations": [ … ]` | JSON string; at most 10 entries / 1024 characters (`InvalidPayloadException` otherwise) |
| `new Location(lat, lng, address, name)` | `new Location(address, name, lat, lng)`: `address` and `name` are required |
| `SerialTypeEnum::SERIAL`, `DUAL_BARCODE`, `NONE` | `SERIAL_NUMBER`, `BARCODE`, `QRCODE`, `SHIPPING`, `CALL_ORDER`, `URL` |
| `SamsungBarcode(ptFormat: 'qrcode', ptSubFormat: '…')` | `ptFormat: PtFormatEnum`, `ptSubFormat: PtSubFormatEnum`; new `errorCorrectionLevel`, `value2`, `generationType`, `interval` |
| `fontColor: Color` | `fontColor: FontColorEnum` (`DARK` / `LIGHT`); builders derive it from `withForegroundColor()` |
| `BoardingPassAttributes(gate: …)` | `departGate`; new `arriveGate`, `fontColor`, `blinkColor`, `locations` |
| `SamsungImage(darkUrl, lightUrl)` | New optional `url` (bare `logoImage` / `providerLogo` key) |
| `LoyaltyAttributes` | New `user` |

### Spec baselines

`tools/spec/apple-pass-keyset.json` and `tools/spec/samsung-wallet-keyset.json` must be regenerated (`castor spec:baseline:apple`, `castor spec:baseline:samsung`).

## Wallet API client fixes (unreleased)

### Samsung

- `createCard(Card)` / `updateCard(Card, $cardId)` → `createCardTemplate(CardTemplate)` / `updateCardTemplate(CardTemplate, $cardId)`. Templates are modelled by `Pass\Samsung\Model\CardTemplate`, not the per-user `Card`.
- `pushCardUpdate($cardId, $eventId, $type)` is removed → `updateNotification(SamsungServerEndpoint::publicDomain($cc2), $cardId, $cardType, [['refId' => …, 'state' => …]])`.
- Configure `SamsungCredentials::$publicKeyPath` (bundle: `samsung.publicKeyPath`) with Samsung's certificate: `cdata` / `ctemplate` / `ntemplate` / `ndata` tokens are now encrypted to it.
- Bundle: Samsung pending operations use `create` → `{cardTemplate}`, `update` → `{cardId, cardTemplate}`, `push` → `{cardId, cardType, refId, state, fields?, cc2? | callback?}`. Drain the queue before upgrading: operations with the old payloads fail.

### Google

- `patchClass($pair)` / `patchObject($pair)` → `patchClass($pair, $fields)` / `patchObject($pair, $fields)`: only `id` and the listed top-level fields are sent.
- Bundle: `patch_class` / `patch_object` operations need `fields`: `dispatchBulkOperation($pairs, 'patch_object', fields: ['state'])`.

## Symfony bundle queue and DI fixes (unreleased)

- **Doctrine schema** — `PassRegistration` and `PendingOperation` now declare their column names. With an underscore naming strategy (the DoctrineBundle recipe default) only the two `wallet_kit_pending_operation` index names change; without one, the columns are renamed from camelCase to snake_case. Generate a migration (`doctrine:migrations:diff`) either way. The `naming_strategy` setting is no longer needed for wallet-kit.
- **Custom `PendingOperationRepositoryInterface`** — implement `release(array $operations)` (back to `pending`, attempt not counted) and `findPendingBatchGroups()` (`list<array{platform: WalletPlatformEnum, batchGroupId: string}>`).
- **Queued Google operations** — the `pair` payload is now `{vertical, issuerClass, passObject}` (normalized by `GoogleWalletPairNormalizer`). Operations queued before the upgrade were stored in an unusable shape and fail: re-dispatch them.
- **Bundle serializer** — the bundle no longer uses your `serializer` service. If you decorated it to customize wallet payloads, decorate `wallet_kit.serializer` instead.
- **Apple web service URL** — when the generated URL isn't HTTPS (for example `http://localhost` from a command), passes are now built without `webServiceURL` instead of with an unusable one. Set `apple.webServiceUrl` to issue updatable passes from the CLI or workers.
- **Recovery** — schedule `bin/console wallet-kit:pending-operations:recover` (see [docs/bundle.md](docs/bundle.md#recovery)).

## Pending-operation queue hardening (unreleased)

- **Custom `PendingOperationRepositoryInterface`** — implement `failPendingBatchGroup()`, `findFailed()`, `countFailed()`, `retryFailed()` and `purgeFailed()` (see [docs/bundle.md](docs/bundle.md#custom-repository-implementations)). `enqueue()` must only write the given operations.
- **`DoctrinePendingOperationRepository::enqueue()`** — inserts the rows with DBAL and no longer flushes the entity manager. If you relied on it to flush your own entities, flush them yourself. The enqueued `PendingOperation` instances are no longer managed.
- **Custom processors** — the `wallet_kit.pending_operation_processor` tag needs a `platform` attribute (`apple`, `google` or `samsung`), and only one processor per platform is allowed: decorate or remove the bundle's processor to replace it. `ProcessPendingOperationsHandler` now takes a PSR container of processors keyed by platform instead of an iterable.
- **Google dispatcher** — `dispatchBulkOperation()` throws `\InvalidArgumentException` for an unknown operation type, an empty `$pairs`, a `patch_*` without valid `fields`, or `fields` on another operation type.
- **Permanent failures** — Google `400` / `404` (and `409` on `create_class` / `create_object`), Samsung `400` / `404` and corrupt payloads are failed at once instead of after 5 attempts.
- **Platform without a processor** — its queued operations are now failed by the Messenger handler and skipped by `wallet-kit:pending-operations:recover` (add `--fail-unconfigured` to fail them). Inspect them with `wallet-kit:pending-operations:list`, then `retry` or `purge` them.
- **Context defaults** — `withGoogle()`'s `$defaultReviewStatus` / `$defaultObjectState` and `withSamsung()`'s `$language` are now nullable; `null` means the `withGoogleDefaults()` / `withSamsungDefaults()` value, then the former default.

## Google Wallet callback fixes (unreleased)

`GoogleCallbackHandlerInterface` methods take two more arguments: the callback's `nonce` (`''` when Google omits it) and `expTimeMillis`. Update your handler:

```php
// Before
public function onPassSaved(string $classId, string $objectId): void;
public function onPassDeleted(string $classId, string $objectId): void;

// After
public function onPassSaved(string $classId, string $objectId, string $nonce, int $expTimeMillis): void;
public function onPassDeleted(string $classId, string $objectId, string $nonce, int $expTimeMillis): void;
```

A handler that throws now gets the same callback again when Google retries it (the nonce is released instead of marking the retry as a duplicate). Make handlers idempotent, for example by keying on `$nonce`.

Root keys cached by earlier versions may outlive the keys themselves; they are now detected and fetched again, so no action is needed. Clearing `cache.app` on deploy is harmless.

## Apple push and registration fixes (unreleased)

Custom `PassRegistrationRepositoryInterface` implementations must replace `unregisterByPushToken()`, which removed the token's registrations for every pass type:

```php
// Before
public function unregisterByPushToken(string $pushToken): void;

// After
public function unregisterInactivePushToken(string $pushToken, string $passTypeId, \DateTimeImmutable $inactiveSince): int;
```

Remove only the registrations with this push token **and** this pass type whose registration date (or last token rotation) is strictly before `$inactiveSince`, and return how many were removed. Refresh that date when the push token of a registration changes.

## Samsung partner endpoints (unreleased)

- **Signed path** — the Send Card State / Get Card Data JWS `API.path` is now compared with the received request path without query string (e.g. `/wallet-kit/samsung/cards/{cardId}/{refId}`), as Samsung's REST Authorization Token spec defines it. A path relative to the Partner server URL (`/cards/{cardId}/{refId}`) is rejected unless `samsung.callback.acceptRelativePath` is `true`.
- **Clock skew** — the JWS header `utc` must be within ±30 seconds (was ±5 minutes). Tune it with `samsung.callback.maxClockSkew`.
- **`certificateId`** — the inbound header `certificateId` is no longer compared with your own `samsung.certificateId`. Set `samsung.callback.certificateId` to Samsung's certificate id to check it.
- **Replay** — a verified request whose `x-request-id` was already seen is not processed again (Send Card State: `200` without calling the handler; Get Card Data: `401`).
- **Get Card Data** — answers the plain `{"card": …}` object when `samsung.publicKeyPath` is not set (it failed with a `500`), and fills a missing `data[].state` with `ACTIVE`. `samsung.callback.cardDataFormat: cdata` without `publicKeyPath` is a configuration error.
- **`SamsungNotificationVerifier`** — constructor is now `(?string $publicKeyPath, string $partnerId, ?string $expectedCertificateId = null, int $maxClockSkewSeconds = 30, bool $acceptRelativePath = false, ?LoggerInterface $logger = null)`; `verify(Request $request, string $expectedMethod, ?string $relativePath = null, ?string $expectedRefId = null)` derives the received path from the request. Update direct instantiations.
- **`SamsungCallbackController`** — new constructor arguments after `$normalizer`: `?SamsungRequestIdStore $requestIdStore`, `string $cardDataFormat = 'auto'`, `int $replayWindowSeconds = 60`, `?LoggerInterface $logger`.
