<h1 align="center">
  <a href="https://github.com/jolicode/wallet-kit"><img src="https://jolicode.com/media/original/oss/headers/wallet-kit.png" alt="wallet-kit"></a>
  <br />
  WalletKit
  <br />
  <sub><em><h6>One fluent API to model Apple Wallet and Google Wallet payloads in typed PHP.</h6></em></sub>
</h1>

<div align="center">

[![PHP Version Require](http://poser.pugx.org/jolicode/wallet-kit/require/php)](https://packagist.org/packages/jolicode/wallet-kit)
[![Monthly Downloads](http://poser.pugx.org/jolicode/wallet-kit/d/monthly)](https://packagist.org/packages/jolicode/wallet-kit)

</div>

## Overview

Wallet Kit helps you build, package, and manage wallet passes across Apple Wallet, Google Wallet, and Samsung Wallet. It covers **modeling and normalization** (via Symfony Serializer), **`.pkpass` signing and packaging**, **API clients** for Google and Samsung, **push notifications** for Apple, and an optional **Symfony Bundle** for full integration.

- **PHP** 8.3+
- **symfony/serializer** ^7.4 || ^8.0

## 🛠️ Builder

The **`Jolicode\WalletKit\Builder`** namespace provides a fluent API centered on [`WalletPass`](src/Builder/WalletPass.php). Build a [`WalletPlatformContext`](src/Builder/WalletPlatformContext.php) with `->withApple(...)`, `->withGoogle(...)`, and/or `->withSamsung(...)`, then call `build()` to obtain a [`BuiltWalletPass`](src/Builder/BuiltWalletPass.php) (`apple()`, `google()`, `samsung()`). You can then normalize these models using Symfony Serializer along with this package's normalizers.

**Cookbook** (single-store `appleOnly` / `googleOnly`, every vertical, shared options, exceptions): [docs/builder-examples.md](docs/builder-examples.md).

**Designed in Pass Designer?** Load the `.pkpasstemplate` saved by Apple's Mac app, fill in its fields, and get the builder for Apple, Google and Samsung Wallet: [docs/pass-designer.md](docs/pass-designer.md).

### Example — all platforms

```php
$context = (new WalletPlatformContext())
    ->withApple(
        teamIdentifier: 'ABCDE12345',
        passTypeIdentifier: 'pass.com.example.coupon',
        serialNumber: 'COUPON-001',
        organizationName: 'Example Shop',
        description: 'Spring sale coupon',
    )
    ->withGoogle(
        classId: '3388000000012345.example_offer_class',
        objectId: '3388000000012345.example_offer_object',
        defaultReviewStatus: ReviewStatusEnum::UNDER_REVIEW, // the default; DRAFT classes cannot hold objects
        defaultObjectState: StateEnum::ACTIVE,
    )
    ->withSamsung(
        refId: 'coupon-samsung-001',
        appLinkLogo: 'https://example.com/logo.png',
        appLinkName: 'Example Shop',
        appLinkData: 'https://example.com',
        providerName: 'Example Shop', // optional: falls back to the Apple organization name
    );
$built = WalletPass::offer(
    $context,
    title: '15% off',
    provider: 'Example Shop',
    redemptionChannel: RedemptionChannelEnum::BOTH,
)
    ->withBackgroundColor(Color::fromRgbString('rgb(30, 60, 90)'))
    ->addAppleBarcode(new Barcode(
        altText: 'Coupon',
        format: BarcodeFormatEnum::QR,
        message: 'SAVE15-2026',
        messageEncoding: 'utf-8',
    ))
    ->withGoogleValidityWindow('2026-04-01T00:00:00Z', '2026-06-30T23:59:59Z') // also the Samsung expiry
    ->withSamsungMainImage('https://example.com/coupon.png')                  // required by Samsung coupons
    ->build();

// $built->apple()     → Pass (coupon)
// $built->google()    → OfferClass + OfferObject
// $built->samsung()   → Card (coupon)
// Then normalize with Symfony Serializer + this library's normalizers.
```

### 🍏 Apple Wallet

Apple's model maps to a **single** tree: either use the **builder** above or build a `Pass` manually (see `src/Pass/Apple/`) and normalize it to the structure that becomes **`pass.json`** inside a pass package. Images, manifest, and cryptographic signing are still your responsibility.

### 🤖 Google Wallet

Google's API splits each pass type into **two** resources: a **class** (shared template) and an **object** (one per holder). The object references the class through **`classId`**. This library exposes both sides under `src/Pass/Android/` for: EventTicket, Flight, Generic, GiftCard, Loyalty, Offer, and Transit. The **builder** returns that pair from `BuiltWalletPass::google()`.

### 📱 Samsung Wallet

Samsung Wallet uses a **single unified JSON** envelope: a `Card` containing `type`, `subType`, and a `data` array of card entries with `attributes` (type-specific fields). This library models 8 Samsung card types under `src/Pass/Samsung/`: BoardingPass, EventTicket, Coupon, GiftCard, Loyalty, Generic, DigitalId, and PayAsYouGo. The **builder** maps the 7 cross-platform verticals to their Samsung equivalents and returns a `Card` from `BuiltWalletPass::samsung()`. DigitalId and PayAsYouGo are Samsung-only types — build them directly via the model classes.

## Install

```bash
composer require jolicode/wallet-kit
```

## Package layout

- `Jolicode\WalletKit\Pass\Apple` — Apple Wallet `pass.json` payloads
- `Jolicode\WalletKit\Pass\Android` — Google Wallet class and object payloads
- `Jolicode\WalletKit\Pass\Samsung` — Samsung Wallet card payloads
- `Jolicode\WalletKit\Builder` — Fluent builders (`WalletPass`, ...) for Apple, Google, Samsung, or all
- `Jolicode\WalletKit\Builder\PassDesigner` — Apple Pass Designer templates (`.pkpasstemplate`) turned into builders for every platform
- `Jolicode\WalletKit\Api\Apple` — `.pkpass` packaging, APNs push notifications
- `Jolicode\WalletKit\Api\Google` — Google Wallet REST API client, save link generation
- `Jolicode\WalletKit\Api\Samsung` — Samsung Wallet Partner API client
- `Jolicode\WalletKit\Api\Auth` — OAuth2/JWT authenticators for Google, Samsung, Apple APNs
- `Jolicode\WalletKit\Api\Credentials` — Credential value objects for each platform
- `Jolicode\WalletKit\Bundle` — Symfony Bundle with DI, routes, controllers, and throttled dispatchers
- `Jolicode\WalletKit\Exception` — Typed exceptions for builders, API, and packaging

## Beyond payloads

The library also handles the operational side of wallet passes:

- **Apple `.pkpass` packaging** — sign and bundle passes into `.pkpass` files with localization support
- **Google Wallet API** — create, update, and patch classes and objects, generate "Add to Google Wallet" save links
- **Samsung Wallet API** — create, update, and manage card lifecycle via the Partner API
- **Apple push notifications** — trigger pass refreshes via APNs HTTP/2 with batch support
- **Throttled bulk operations** — DB-backed queue with configurable batch size and interval for large-scale operations
- **Symfony Bundle** — auto-configured services, Apple Web Service endpoints, Google/Samsung callbacks, and a context factory that pre-fills infrastructure values

See platform-specific guides: [Apple](docs/apple.md) ([setup](docs/setup/apple.md)) | [Google](docs/google.md) ([setup](docs/setup/google.md)) | [Samsung](docs/samsung.md) ([setup](docs/setup/samsung.md)) | [Symfony Bundle](docs/bundle.md)

## API spec checks (with Castor)

When [Castor](https://github.com/jolicode/castor) is available, you can check the models in this repo against what Google, Apple and Samsung publish. All `check`/`diff` commands hit the network; they exit `1` on actionable drift and `2` when the upstream source can't be fetched or parsed.

**Requirements:** Castor ≥ 1.8 (CI and the docs are tested with **1.9.1**). The QA tasks pull [`castor-php/php-qa`](https://github.com/castor-php/php-qa) `^0.3.4`, pinned in `castor.composer.json`. After upgrading Castor, run `rm -rf .castor/vendor` so it reinstalls the plugin: a stale install fails with an `ArgumentCountError` in `Castor\Import\Remote\ComposerApplication::__construct`.

| Command | Purpose |
| --- | --- |
| `castor spec:check:google` | Fetches the live Wallet Objects discovery and compares its `revision` to [`tools/spec/google-wallet-baseline.json`](tools/spec/google-wallet-baseline.json). |
| `castor spec:diff:google [--properties]` | Diffs discovery enums (and, with `--properties`, schema properties) against `src/Pass/Android/Model`. `--properties` compares every `@phpstan-type <Name>Type array{…}` shape (top-level classes/objects and their sub-models) with the discovery schema `<Name>`. Fails on a discovery value/property the models miss (unless deprecated or listed in [`tools/spec/allowlist/google.php`](tools/spec/allowlist/google.php)), on a model key the schema doesn't have (unless listed in [`tools/spec/allowlist/google-extra.php`](tools/spec/allowlist/google-extra.php)), and on stale allowlist entries. |
| `castor spec:baseline:google` | After you update Android models for a new discovery revision, refreshes that JSON baseline. |
| `castor spec:check:apple` | Fetches Apple's `pass.json` reference (DocC JSON) and fails when a key is missing from the `src/Pass/Apple/Model` `@phpstan-type` shapes (deprecated and [allowlisted](tools/spec/allowlist/apple.php) keys aside), when the key's published metadata disagrees with the shape (required upstream but `key?` in the shape, an allowed value missing from the shape's literal union, a string/number/bool/array/object mismatch), or when upstream keys or metadata changed since [`tools/spec/apple-pass-keyset.json`](tools/spec/apple-pass-keyset.json). |
| `castor spec:baseline:apple` | Snapshots the live Apple keys and their metadata into `apple-pass-keyset.json` (run after reviewing upstream changes). |
| `castor spec:check:samsung` | Same as Apple, against Samsung's card specification pages (`(Required)` / `(Optional)` markers, `String(32)` / `Long(13)` types, "Acceptable values"), `src/Pass/Samsung/Model`, [`tools/spec/allowlist/samsung.php`](tools/spec/allowlist/samsung.php) and [`tools/spec/samsung-wallet-keyset.json`](tools/spec/samsung-wallet-keyset.json). Length limits are informational. |
| `castor spec:baseline:samsung` | Snapshots the live Samsung keys and their metadata into `samsung-wallet-keyset.json`. |

Keys whose metadata differs from upstream on purpose go under `'@meta' => [key => reason]` in the Apple/Samsung allowlists. Scripts live under [`tools/spec/`](tools/spec/) and are also invoked by CI (`spec-check` job); their parsing helpers are covered offline by `tests/Tools/`.

## Next steps

Potential future additions:

- **Operational tooling** — fixtures for integration tests, CLI or Castor tasks for dry-run API calls and local `.pkpass` inspection.

Contributions and design discussion are welcome.

## License

View the [LICENSE](LICENSE) file attached to this project.

<br>
<div align="center">
<a href="https://jolicode.com/"><img src="https://jolicode.com/media/original/oss/footer-github.png?v3" alt="JoliCode is sponsoring this project"></a>
</div>
