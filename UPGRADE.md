# Upgrading from 1.x to 2.0

Each section below lists the BC breaks and behaviour changes of one area, with the code to change. Sections marked "(unreleased)" are part of 2.0. Start with [Pre-release fixes](#pre-release-fixes-unreleased), the most recent.

## Pre-release fixes (unreleased)

### Platform context

| Before | After |
|--------|-------|
| `withAppleDefaults()` (and `WalletContextFactory::createContext()` with Apple configured) enabled Apple with an empty serial number, organization name and description: `hasApple()` was true and Google-only passes failed with `InvalidAppleWebServiceException` | The defaults go to the new `WalletPlatformContext::$appleDefaults` and never enable Apple. Call `withApple()` for every Apple pass. |
| `withApple(string $teamIdentifier, string $passTypeIdentifier, …)` | Both are `?string`: `null` takes the value from `withAppleDefaults()` (the bundle configuration). Neither given nor configured throws `InvalidWalletPlatformContextException`. |
| `withApple()` dropped the defaults' `webServiceURL` / `authenticationToken` when called on the factory's context | Kept. |
| `withAppleDefaults(string $teamIdentifier, string $passTypeIdentifier, …)` | Both optional. The bundle fills the defaults (and keeps an explicit `apple.webServiceUrl`) without a configured `passTypeIdentifier`, for apps with several pass types. |
| `googleIssuerName()` fell back to an empty Apple organization name | An empty name is skipped: set `issuerName` on the Google context. |
| `new WalletPlatformContext($apple, $google, $samsung, $googleDefaults, $samsungDefaults)` | A sixth argument, `$appleDefaults`. |

```php
// Before
$context = $factory->createContext(); // Apple enabled with an empty serial number

// After
$context = $factory->createContext()->withApple(null, null, $serialNumber, 'Example', 'Ticket');
```

### Builders

| Before | After |
|--------|-------|
| `withGoogleLinksModuleData()` set the links on the Google class **and** the object | Object only: per-holder links no longer leak to every holder of the class. Use the new `withGoogleClassLinksModuleData()` for class links. |
| Built payloads shared objects with the builder: a second `build()`, `mutateApple()` or a builder call after `build()` could change an earlier payload (or the Google/Samsung one) | Each `apple()`, `google()` and `samsung()` payload is a deep copy. Code that relied on mutating a builder input (e.g. a `FlightHeader`) after `build()` must call the setter and build again. |
| Offer: `offer` and `provider` were both Apple primary fields | `provider` is the first secondary field (Apple shows one primary field). |
| Loyalty: `program` and `name` were both Apple primary fields | `program` stays primary, `name` moves to the first secondary field (primary when there is no program). |
| `withAppleExpiration()` / `withGoogleValidityWindow()` accepted any string; Samsung failed (or used the server time zone) later | An unparsable date throws the new `InvalidDateException` when set. A date without a UTC offset is read as UTC for Samsung; `withAppleExpiration()` stores it normalized (`2030-01-01T00:00:00+00:00`). |
| `withGoogleValidityWindow(null, null)` sent an empty `validTimeInterval` | Removes the window. |
| Samsung barcode in any Apple format | Event tickets, generic cards and reservations take `CODE_128` / `QR_CODE`, boarding passes `CODE_128` / `AZTEC` / `DATA_MATRIX` / `PDF_417` / `QR_CODE`; another format becomes a QR code. `SamsungBarcodeMapper::fromAppleBarcode()` / `fromFirstAppleBarcode()` (internal) take the `CardTypeEnum`. Custom builders: `primarySamsungBarcode(CardTypeEnum $cardType)`. |
| Samsung flight title `Flight 412`, `vehicleNumber` `412` | `Flight AF412` / `AF412` (carrier IATA code + flight number). |
| Samsung flights required a seat, a confirmation code, a departure and the airport names | Also a seat class, a flight number, an arrival (`withArrivalDateTime()` or a validity window end), the origin and destination IATA codes and the origin terminal, as Samsung requires for airlines (`MissingRequiredFieldException` from `$built->samsung()`). Pass Designer boarding passes read the seat class from `ticketFareClass`, else `seats[0].seatType`. |
| Samsung event tickets, gift cards and loyalty cards left out the seat, venue, balance and points | Sent: `seatNumber`, `entrance`, `locations`, `balance`. Use `mutateSamsung()` to change them. |

### Serialization

| Before | After |
|--------|-------|
| An empty nested model (e.g. `new TimeInterval()`, `new ClassTemplateInfo()`, `new SemanticTags()`) normalized to `[]`, JSON-encoded as a list that Google and Apple reject | Normalized to an empty `\ArrayObject` (`{}` in JSON). Code reading the normalized array must accept `\ArrayObject` for an empty object; the denormalizers accept both. |

### Samsung

| Before | After |
|--------|-------|
| `IssuanceHelper::samsungAddToWalletUrl()` threw `SamsungCdataTooLongException` above 2048 characters (`IssuanceHelper::SAMSUNG_CDATA_MAX_LENGTH`) | No limit: Samsung documents none. The exception and the constant are removed; remove your `catch`. Prefer Data Fetch Links (`samsungDataFetchUrl()`) for large cards. |
| Card tokens JSON-encoded with escaped slashes and Unicode (`\/`, `\u00e9`) | Unescaped: shorter tokens. |
| `Localization` required a full attributes object | Also accepts an array of Samsung attribute keys (`['title' => 'Adhésion']`). |

### Symfony bundle

- **Loop lease table** — create `wallet_kit_pending_operation_loop_lease` (the new `PendingOperationLoopLease` entity; `doctrine:migrations:diff` picks it up when the bundle entities are mapped):

  ```sql
  -- PostgreSQL
  CREATE TABLE wallet_kit_pending_operation_loop_lease (batch_group_id VARCHAR(255) NOT NULL, lease_token VARCHAR(64) NOT NULL, lease_until TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (batch_group_id));
  -- MySQL / MariaDB / SQLite
  CREATE TABLE wallet_kit_pending_operation_loop_lease (batch_group_id VARCHAR(255) NOT NULL, lease_token VARCHAR(64) NOT NULL, lease_until DATETIME NOT NULL, PRIMARY KEY (batch_group_id));
  ```

- **Custom `PendingOperationRepositoryInterface`** — implement `acquireLoopLease(string $batchGroupId, string $token, \DateTimeImmutable $until): bool` and `releaseLoopLease(string $batchGroupId, string $token): void`, and accept `bool $onlyWithoutActiveLoop = false` in `findPendingBatchGroups()` (see [docs/bundle.md](docs/bundle.md#custom-repository-implementations)).
- **Recover and retry** — no longer start a second loop for a group being processed: a group gets a new loop once its lease expires (3 intervals after its last turn).
- **APNs `BadDeviceToken` / `DeviceTokenNotForTopic`** — fail at once and disable the token's registrations for that pass type: kept, no longer pushed, restored by a new registration or `bin/console wallet-kit:registrations:restore [--pass-type=…] [--reason=…] [--dry-run]`. `ApplePushNotifier` answers `400 BadDeviceToken` for a malformed token without sending it. Add the two columns of `PassRegistration`:

  ```sql
  -- PostgreSQL
  ALTER TABLE wallet_kit_pass_registration ADD disabled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, ADD disabled_reason VARCHAR(64) DEFAULT NULL;
  -- MySQL / MariaDB
  ALTER TABLE wallet_kit_pass_registration ADD disabled_at DATETIME DEFAULT NULL, ADD disabled_reason VARCHAR(64) DEFAULT NULL;
  ```

  A custom registration repository keeps its registrations untouched unless it implements the new optional `DisabledRegistrationRepositoryInterface` (then leave disabled registrations out of `findPushTokens()` and the `PushTokenLookupRepositoryInterface` lookups).
- **`dispatchBulkAddCardForUser()`** — takes a `Card` or an array; incomplete card data throws `InvalidPayloadException`, and `null` values are dropped from the queued payload.
- **Empty bulk calls** — every Google and Samsung `dispatchBulk*()` method called with an empty list does nothing (no row, no message). Those that threw an `InvalidPendingOperationException` for an empty list (Samsung push, cancel, send notification and update-card-for-user, Google `dispatchBulkOperation()` / `dispatchBulkCreateOrUpdate()`) no longer do: drop any `catch` written for it.

### Pass Designer

| Before | After |
|--------|-------|
| Flight and transit dates without a UTC offset were read in the server time zone | Read in the template's `departureLocationTimeZone` (departure, boarding) / `destinationLocationTimeZone` (arrival). |
| `organizationName`, `description` and the barcode `altText` reached Google and Samsung as `pass.strings` keys | Translated. |
| `withFieldValue()` kept the field's `attributedValue`, so Apple showed the template's value | `attributedValue` is removed; set it again in `mutateApple()` for rich text. |
| `withPassStructure()` on a generic template builder was overwritten by the template | The given structure wins. Other vertical setters still don't change the Apple fields of the template: use `withFieldValue()` or `mutateApple()`. |
| Event templates without semantic tags could not build for Samsung | The barcode message is the ticket number. |

## Final audit (unreleased)

Behaviour changes that need no code change in most applications, but may surprise you:

- **Apple `personalize` endpoint** — answers `404` unless the pass exists and still awaits personalization, `400` for anything but an opaque token. `ApplePassPackager::signPersonalizationToken()` rejects non-opaque tokens with `InvalidPersonalizationTokenException`.
- **Samsung callbacks fail closed** — without `samsung.publicKeyPath`, Samsung callbacks answer `401`. `samsung.callback.allowUnverifiedRequests: true` (development only) restores the old behaviour.
- **Samsung callback host allowlist** — Send Card State `callback` URLs outside `samsung.callback.allowedHosts` (default `['*.walletsvc.samsung.com']`) throw `InvalidSamsungCallbackUrlException`.
- **Samsung push states** — `updateNotification()` and `dispatchBulkPush()` reject states Update Notification does not accept (`InvalidSamsungCardStateException`).
- **Samsung Add to Wallet link** — `samsungAddToWalletUrl()` builds `https://a.swallet.link/atw/v3/{cardId}#Clip?cdata=…`; invalid card IDs and empty tokens throw `\ValueError`.
- **Samsung reservation `membership`** — sent as a JSON-encoded string.
- **Google save links** — no `exp` claim by default; set `linkTtlSeconds` (bundle `google.saveLinkTtl`) to keep an expiry.
- **Exception contract** — every exception implements `WalletKitException` with the same SPL parent as before; code catching the SPL type keeps working, code matching exact classes may need the new ones (`InvalidIssuanceArgumentException`, `InvalidPendingOperationException`, …, see the CHANGELOG).
- **Deprecations** — `ApplePushNotifier`'s `$sandbox` argument, the bundle `apple.apnsSandbox` option, `SamsungRequestIdStore::markSeen()` (use `claim()` / `release()`) and string values in the `*SecurityPrograms` / `passengerCapabilities` semantic tags still work in 2.0 and will be removed later.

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
