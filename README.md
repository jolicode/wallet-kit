<h1 align="center">
  <a href="https://github.com/jolicode/wallet-kit"><img src="https://jolicode.com/media/original/oss/headers/wallet-kit.png" alt="wallet-kit"></a>
  <br />
  WalletKit
  <br />
  <sub><em><h6>One fluent API to model Apple Wallet, Google Wallet and Samsung Wallet passes in typed PHP.</h6></em></sub>
</h1>

<div align="center">

[![PHP Version Require](http://poser.pugx.org/jolicode/wallet-kit/require/php)](https://packagist.org/packages/jolicode/wallet-kit)
[![Monthly Downloads](http://poser.pugx.org/jolicode/wallet-kit/d/monthly)](https://packagist.org/packages/jolicode/wallet-kit)

</div>

## Overview

Wallet Kit builds, packages and manages wallet passes for Apple Wallet, Google Wallet and Samsung Wallet. Describe a pass once with the fluent builder, then issue it on every wallet; each payload is a typed PHP model, normalized with Symfony Serializer and checked against the platform's published spec.

Requirements: **PHP** 8.3+ and **symfony/serializer** ^7.4 || ^8.0.

## Features

One builder covers seven verticals on the three wallets: generic, offer, loyalty, event ticket, flight, transit and gift card.

### 🍏 Apple Wallet

- `pass.json` models for every pass style, including semantic tags, and denormalizers to read an existing `pass.json` back.
- `.pkpass` signing and packaging, `.pkpasses` bundles, images, localization and personalization.
- APNs update pushes, authenticated with a p8 key (JWT) or the pass type certificate.

Guide: [docs/apple.md](docs/apple.md) ([setup](docs/setup/apple.md))

### 🤖 Google Wallet

- Class + object models for the seven verticals.
- REST API client: classes, objects, issuers, messages, Smart Tap and permissions.
- "Add to Google Wallet" save links, generated offline.

Guide: [docs/google.md](docs/google.md) ([setup](docs/setup/google.md))

### 📱 Samsung Wallet

- Card models for the seven verticals, plus builders for the Samsung-only card types: ID card, pay-as-you-go, digital key, reservation, transit card and clip.
- Partner API client: card templates, update and cancel notifications, cards added for a user.
- Encrypted card data tokens, Add to Wallet links and buttons.

Guide: [docs/samsung.md](docs/samsung.md) ([setup](docs/setup/samsung.md))

### 🎨 Import from Apple Pass Designer

Design the pass in Apple's [Pass Designer](https://developer.apple.com/pass-designer/), then load the `.pkpasstemplate` (folder or ZIP) it saves. Personalize the fields, barcode and images per holder, and get the builder matching the pass style. The Apple pass is your template; the Google and Samsung payloads are derived from it, localizations included.

```php
$built = PassDesignerTemplate::load('/passes/Membership.pkpasstemplate')
    ->withFieldValues(['MEMBER_NAME' => 'Jane Doe'])
    ->withBarcodeMessage('MEMBER-42')
    ->toBuilder($context, $imageUrlResolver) // image URLs for Google and Samsung
    ->build();
```

Guide: [docs/pass-designer.md](docs/pass-designer.md)

### 🧩 Symfony Bundle (optional)

Configuration and DI, the Apple Web Service, Google and Samsung callbacks, and a throttled queue for bulk pushes and API calls, with console commands to recover and retry failed operations. Guide: [docs/bundle.md](docs/bundle.md)

## Install

```bash
composer require jolicode/wallet-kit
```

## Quick start

Describe the pass once, then get the payload of each platform: `apple()` returns a `Pass` (`pass.json`), `google()` a class + object pair, `samsung()` a `Card`.

```php
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\BarcodeFormatEnum;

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

$serializer = WalletSerializerFactory::create();
$passJson = $serializer->serialize($built->apple(), 'json'); // pass.json

// Next step on each platform (see the guides below for the setup):
// Apple:   $pkpass = (new ApplePassPackager($serializer, $credentials))->package($built->apple(), ['icon.png' => '/path/to/icon.png']);
// Google:  $saveLink = (new GoogleSaveLinkGenerator($serializer, $credentials))->generateSaveLink($built->google());
// Samsung: $url = (new IssuanceHelper())->samsungAddToWalletUrl($cardId, (new SamsungCardTokenizer($credentials))->tokenize('CARD', $serializer->normalize($built->samsung())));
```

The other verticals work the same way (`WalletPass::generic()`, `loyalty()`, `eventTicket()`, `flight()`, `transit()`, `giftCard()`). Samsung-only card types (ID card, pay-as-you-go, digital key, reservation, transit card, clip) have their own `WalletPass::samsung*()` builders: see [Samsung-only card types](docs/builder-examples.md#samsung-only-card-types).

## Documentation

| Guide | Covers |
| --- | --- |
| [Builder cookbook](docs/builder-examples.md) | Every vertical, single-platform builds, shared options, exceptions |
| [Pass Designer templates](docs/pass-designer.md) | Loading, personalization, style → vertical mapping, images, localization |
| [Apple Wallet](docs/apple.md) ([setup](docs/setup/apple.md)) | `.pkpass` signing and packaging, images, localization, APNs push |
| [Google Wallet](docs/google.md) ([setup](docs/setup/google.md)) | REST API client, save links, callbacks |
| [Samsung Wallet](docs/samsung.md) ([setup](docs/setup/samsung.md)) | Partner API client, card templates, Add to Wallet links, card states |
| [Symfony Bundle](docs/bundle.md) | Configuration, DI, Apple Web Service, Google / Samsung callbacks, throttled bulk operations |
| [Changelog](CHANGELOG.md) | Changes and migration notes per version |

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the development setup, the QA commands and the API spec checks.

## License

View the [LICENSE](LICENSE) file attached to this project.

<br>
<div align="center">
<a href="https://jolicode.com/"><img src="https://jolicode.com/media/original/oss/footer-github.png?v3" alt="JoliCode is sponsoring this project"></a>
</div>
