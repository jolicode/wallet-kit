# AGENTS.md

Guidance for AI agents in this repo.

## Project

wallet-kit is a PHP 8.3+ library for Apple Wallet, Google Wallet, and Samsung Wallet. It covers the full lifecycle: fluent builder API for modeling payloads (via Symfony Serializer), `.pkpass` signing and packaging, API clients for Google and Samsung, Apple push notifications, and an optional Symfony Bundle for full integration (DI, routes, controllers, throttled bulk operations).

## Commands

```bash
vendor/bin/phpunit                          # tests (PHPUnit 12)
vendor/bin/phpunit --filter=Foo[::test]     # single test

castor qa:phpstan                           # PHPStan level 5
castor qa:cs:check | qa:cs:fix              # PHP-CS-Fixer

castor spec:check:{google|apple|samsung}    # drift vs live upstream spec (network)
castor spec:diff:google [--properties]      # detailed Google enum/property diff
castor spec:baseline:{google|apple|samsung} # refresh upstream snapshot
```

CI: cs-check, spec-check (non-blocking, network), phpstan, tests (PHP 8.3/8.4/8.5/8.6).

Castor ≥ 1.8, tested with 1.9.1 (pinned in `.github/workflows/ci.yml`). `castor-php/php-qa` is pinned to `^0.3.4` in `castor.composer.json`; after a Castor upgrade, `rm -rf .castor/vendor` (a stale plugin install crashes with `ArgumentCountError` in `ComposerApplication::__construct`). Tool versions (php-cs-fixer, phpstan) live in `castor.php`.

Tests generate key material once per process through `tests/Support/TestKeys.php`; don't call `openssl_pkey_new()` in `setUp()` (RSA generation used to dominate the suite's run time). PHPUnit runs in random order.

### Spec checks

- **Google**: `check` compares the discovery `revision` to `google-wallet-baseline.json`; `diff --properties` compares every `@phpstan-type <Name>Type array{…}` shape under `src/Pass/Android/Model` (sub-models included) with the discovery schema `<Name>` (exceptions in `GOOGLE_SCHEMA_ALIAS_OVERRIDES`). Missing keys, keys only in PHP ("Extra in PHP") and stale allowlist entries all exit `1`, as do PHP enum values missing from, or absent in, the discovery enum.
- **Apple / Samsung**: `check` fetches upstream (Apple DocC JSON, Samsung `DesignYourCard/CardSpecifications/*.html`), compares keys **and their metadata** (required, coarse JSON type, allowed values) with the `@phpstan-type` shapes in `src/Pass/{Apple,Samsung}/Model`, and with the snapshot in `tools/spec/*-keyset.json`. `baseline` rewrites that snapshot from upstream, never from the models.
- Exit codes: `0` clean, `1` upstream key missing in the model, upstream required but `key?` in the shape, an upstream allowed value missing from the shape's literals, a type mismatch, or upstream keys/metadata changed since the snapshot; `2` fetch/parse failure. Deprecated upstream keys, Apple/Samsung keys only in the model and Samsung length limits are informational.
- Hand-edited allowlists in `tools/spec/allowlist/`: `{apple,google,samsung}.php` (`entity => [key => reason]`) for upstream keys we don't model, `google-extra.php` for Google model keys absent from discovery, and `'@meta' => [key => reason]` (Apple/Samsung) for keys whose required/type/values differ on purpose. Parsing is shared in `tools/spec/lib/` and tested offline in `tests/Tools/`.

## Agent workflows

Canonical sources in `.agents/`. `.claude/` and `.cursor/` entries are symlinks — edit the source, both tools see it.

```
.agents/
  agents/      # subagent / command prompts
    spec-drift-investigator.md   — report model/spec drift (read-only)
    wallet-payload-reviewer.md   — review builder/Pass serialization changes
  skills/      # slash-command workflows
    refresh-wallet-spec.md       — detect → diff → decide → patch → baseline → verify
  scripts/     # shared hook scripts
    guard-protected-paths.sh
```

Protected paths: `tools/spec/*.json`, `**/.env.local`. Hard block via `.agents/scripts/guard-protected-paths.sh` (Claude Code PreToolUse hook); rule via `.cursor/rules/protected-files.mdc` (Cursor).

## Architecture

### Builder

```
WalletPass::{vertical}(WalletPlatformContext, ...)
  → ConcreteBuilder (AbstractWalletBuilder + CommonWalletBuilderTrait)
  → .with*() / .add*() → .build() → BuiltWalletPass
    → .apple()   → Pass
    → .google()  → GoogleWalletPair (vertical + issuerClass + passObject)
    → .samsung() → Card
```

Verticals: Generic, Offer, Loyalty, EventTicket, Flight, Transit, GiftCard — each in `src/Builder/{Vertical}/`.

Pass Designer templates: `PassDesignerTemplate::load($path)->withFieldValue(…)->toBuilder($context, $imageUrlResolver)` → the vertical builder for the template's style (generic/posterGeneric → Generic, storeCard → Loyalty, coupon → Offer, eventTicket → EventTicket, air boardingPass → Flight, other boardingPass → Transit; `as:` overrides). The Apple pass is the template overlaid by a first `mutateApple()` hook; `mutate*()` hooks stack in call order.

Samsung-only card types (idcard, payasyougo, digitalkey, reservation, transitcard, clip): `WalletPass::samsung{Type}()` → builders in `src/Builder/Samsung/` (extending `AbstractSamsungOnlyWalletBuilder`); they require a Samsung context and build a `BuiltWalletPass` with only `->samsung()`.

`WalletPlatformContext`: immutable, built via `->withApple|withGoogle|withSamsung`. Unconfigured platforms throw typed exceptions.

### Namespaces

| Namespace | Purpose |
|-----------|---------|
| `Builder\` | WalletPass entry point, platform contexts, BuiltWalletPass |
| `Builder\Internal\` | CommonWalletState, barcode mappers, helpers |
| `Builder\{Vertical}\` | Vertical-specific builders |
| `Builder\Samsung\` | Samsung-only builders (IdCard, PayAsYouGo, DigitalKey, Reservation, TransitCard, Clip) |
| `Builder\PassDesigner\` | `PassDesignerTemplate` (Apple Pass Designer `.pkpasstemplate` → personalized vertical builder), `PassDesignerVerticalEnum`, image URL resolvers; `Internal\` reader, `.strings` parser, mapper |
| `Pass\Apple\Model\` | Apple Pass models (Pass, PassStructure, Field, Barcode, enums) |
| `Pass\Apple\Normalizer\` | Symfony Serializer normalizers and denormalizers for Apple (`AppleDenormalizerTrait`: constructor-based, unknown keys ignored) |
| `Pass\Android\Model\` | Google Wallet class/object models by vertical |
| `Pass\Android\Model\Issuer\` | Google issuer, Smart Tap and permissions resources (with denormalizers, for `GoogleApiResponse::toModel()`) |
| `Pass\Android\Normalizer\` | Google normalizers |
| `Pass\Samsung\Model\` | Samsung Card envelope + 8 card type attributes, CardTemplate |
| `Pass\Samsung\Model\Template\` | Card template layout (header/primary/auxiliary presets), CardTemplateStateEnum |
| `Pass\Samsung\Normalizer\` | Samsung normalizers |
| `Api\Credentials\` | Credential value objects (AppleCredentials, GoogleCredentials, SamsungCredentials) |
| `Api\Auth\` | TokenInterface, CachedToken, OAuth2/JWT authenticators (Google, Samsung, Apple APNS), ApnsAuthenticatorInterface + Apple APNs JWT / certificate (mTLS) authenticators |
| `Api\Apple\` | ApplePassPackager (.pkpass signing+ZIP), ApplePassBundler (.pkpasses), ApplePassImages / ApplePassImageEnum, ApplePushNotifier (APNs HTTP/2), ApnsPushOptions, ApnsPushResponse |
| `Api\Google\` | GoogleWalletClient (REST CRUD, transit rotating barcode media upload/download), GoogleSaveLinkGenerator (offline save links), GoogleApiResponse (`toModel()` / `toModels()`) |
| `Api\Samsung\` | SamsungWalletClient (Partner API CRUD+push), SamsungApiResponse, SamsungAccount (+ SamsungAccountTypeEnum), SamsungWebButton + SamsungButtonTracking (Add to Wallet button settings) |
| `Api\` | IssuanceHelper (Add to Wallet URLs for all 3 platforms, Samsung Data Transmit / Fetch / Action links) |
| `Bundle\` | WalletKitBundle, WalletContextFactory, DI configuration |
| `Bundle\Controller\` | Apple Web Service, Google/Samsung callback controllers |
| `Bundle\Repository\` | PassRegistration and PendingOperation repository interfaces (+ optional PushTokenLookupRepositoryInterface, DisabledRegistrationRepositoryInterface) + Doctrine implementations |
| `Bundle\Entity\` | PassRegistration, PendingOperation, PendingOperationLoopLease (one processing loop per batch group) Doctrine entities |
| `Bundle\Messenger\` | ProcessPendingOperationsMessage + Handler (Symfony Messenger) |
| `Bundle\Processor\` | PendingOperationProcessorInterface + Apple/Google/Samsung processors (looked up lazily by the `platform` tag attribute) |
| `Bundle\Command\` | Pending-operation console commands (recover, list / retry / purge failed), restore disabled Apple registrations |
| `Bundle\DependencyInjection\Compiler\` | PendingOperationProcessorPass (validates processor tags) |
| `Bundle\Push\` | ThrottledPushDispatcher (Apple) |
| `Bundle\Google\` | ThrottledGoogleDispatcher, GoogleCallbackHandlerInterface |
| `Bundle\Samsung\` | ThrottledSamsungDispatcher, SamsungCallbackHandlerInterface, SamsungCardDataProviderInterface, SamsungActionHandlerInterface (Request Action) |
| `Common\` | Shared value objects (Color) |
| `Exception\` | Typed exceptions implementing WalletKitException |
| `Exception\Api\` | API/packaging exceptions (AuthenticationException, HttpRequestException, ApiResponseException, RateLimitException, PackagingException, MissingExtensionException) |

### Serialization

All JSON via Symfony Serializer normalizers (100+). Tests wire the stack via `BuilderTestSerializerFactory` in `tests/Builder/`.

### Platform shapes

- **Apple Wallet:** Single `Pass` object → one `pass.json`. Packaged into `.pkpass` via `ApplePassPackager`. Push updates via APNs HTTP/2.
- **Google Wallet:** Class + Object pairs per vertical (e.g., `EventTicketClass` + `EventTicketObject`), wrapped in `GoogleWalletPair`. CRUD via `GoogleWalletClient`. Save links via `GoogleSaveLinkGenerator`.
- **Samsung Wallet:** Unified `Card` envelope with type-specific attributes, 8 card types (7 cross-platform + DigitalId and PayAsYouGo are Samsung-only). CRUD + push via `SamsungWalletClient`.

### API Layer

- **No new required dependencies** — all API features are optional (ext-openssl, ext-zip, symfony/http-client in `suggest`)
- **Auth**: each platform has its own authenticator with in-memory token caching via `CachedToken`
- **Exceptions**: all implement `WalletKitException`. `RateLimitException` extends `ApiResponseException` for 429 with `retryAfterSeconds`
- **Symfony Bundle**: no autowiring — all services explicitly defined in PHP config files, conditionally loaded per platform

### Conventions

- PHPStan level 5 with extensive `@phpstan-type` shape annotations for validation
- Enums used throughout (CardTypeEnum, PassTypeEnum, GoogleVerticalEnum, ReviewStatusEnum, WalletPlatformEnum, etc.)
- `mutateApple()` and `mutateSamsung()` callbacks allow post-build platform-specific customization
- Color value object supports `rgb()`, `hex()`, and `googleColor()` output formats
- Use `\array_key_exists()` instead of `isset()` or `empty()` in all PHP code
- All Api/Bundle service classes are `final class` — **but not the `Pass\` model layer** (the builder mutates model instances post-build, so models stay non-final)

### Documentation

- `docs/apple.md` — `.pkpass` packaging, push notifications, standalone usage
- `docs/google.md` — API client, save links, standalone usage
- `docs/samsung.md` — API client, card state management, standalone usage
- `docs/bundle.md` — Symfony Bundle: config, DI, Apple Web Service, callbacks, throttled operations
- `docs/builder-examples.md` — Builder cookbook with examples for all 7 verticals
- `docs/pass-designer.md` — Pass Designer templates: loading, personalization, style → vertical mapping, images, localization
