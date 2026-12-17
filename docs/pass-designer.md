# Pass Designer templates

[Pass Designer](https://developer.apple.com/pass-designer/) is Apple's Mac app (macOS 27+) for designing Wallet passes. It saves a **`.pkpasstemplate`**: a folder holding `pass.json`, `tooling.json`, the PNG images (`icon@2x.png`, `logo@3x.png`, …) and, when the pass is localized, `{locale}.lproj/pass.strings`.

WalletKit loads that template, lets you personalize it per holder (field values, barcode, images), and turns it into the matching [builder](builder-examples.md). The builder then produces the **Apple** pass and the **Google** and **Samsung** payloads.

```php
use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Builder\PassDesigner\CallableImageUrlResolver;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerTemplate;

$template = PassDesignerTemplate::load('/passes/Membership.pkpasstemplate') // the folder, or a ZIP of it
    ->withFieldValues(['DOG_NAME' => $dog->name, 'LOVES' => $dog->favoriteToy])
    ->withBarcodeMessage($dog->memberId)
    ->withImage(ApplePassImageEnum::BACKGROUND, $dog->photoPath, scale: 2);

$context = $template->appleContext($baseContext, serialNumber: $dog->memberId); // team, pass type, organization from the template
$images = new CallableImageUrlResolver(fn (ApplePassImageEnum $image, string $path) => $cdn->upload($path));

$built = $template->toBuilder($context, $images)
    ->withSamsungNotice('Show this card at the front desk.') // every builder setter still works
    ->build();

$pkpass = $packager->package($built->apple(), $template->appleImages(), $template->localizations());
$googlePair = $built->google();
$samsungCard = $built->samsung();
```

`load()` reads the template once. Templates are **immutable**: every `with*()` call returns a copy, so you can keep one loaded template and personalize it for each holder. `withFieldValue()` also removes the field's `attributedValue` (rich text such as a link), which Apple Wallet would otherwise show instead of the new value.

## Pass styles and builders

| Pass Designer style | Builder returned by `toBuilder()` | Where its required values come from |
|---|---|---|
| `generic`, `posterGeneric` | `GenericWalletBuilder` | Google card title: `logoText`, else `organizationName`; header: the first primary field |
| `storeCard` | `LoyaltyWalletBuilder` | program: `membershipProgramName` tag, else `logoText` / `organizationName`; account: `membershipProgramNumber`; points: the `balance` tag |
| `coupon` | `OfferWalletBuilder` | title: the first primary field, else `description`; provider: `logoText` / `organizationName`; redemption channel `BOTH` |
| `eventTicket` | `EventTicketWalletBuilder` | event name: the `eventName` tag, else the first primary field; venue, dates, holder, seat, admission level: semantic tags |
| `boardingPass` with `PKTransitTypeAir` | `FlightWalletBuilder` | semantic tags `airlineCode`, `flightNumber`, `departureAirportCode`, `destinationAirportCode`, `passengerName` (required), plus dates, gates, seat, confirmation number |
| other `boardingPass` (train, bus, boat, generic) | `TransitWalletBuilder` | route: station or city semantic tags, else the first two primary fields; transit type `RAIL` / `BUS` / `FERRY` / `OTHER` |

To get another builder, pass `as:`. For example, a store card can become a gift card, whose card number comes from the `membershipProgramNumber` tag or the barcode message:

```php
$builder = $template->toBuilder($context, $images, as: PassDesignerVerticalEnum::GIFT_CARD);
```

A flight that lacks the required semantic tags throws `InvalidPassDesignerTemplateException`. The message names the missing tags; either add them in Pass Designer or map the template `as: PassDesignerVerticalEnum::TRANSIT`. `$template->vertical()` tells which builder `toBuilder()` picks by default.

## What each platform gets

**Apple** — the pass *is* the template: the same style, fields, colors, images, and every other `pass.json` key, including the iOS 27 ones (`posterGeneric`, `footerFields`, `featuredActions`, `stripColor`, `logoSymbolName`). Three things come from elsewhere:

- From the context: the identity (`teamIdentifier`, `passTypeIdentifier`, `serialNumber`, `organizationName`, `description`), the web service URL and the authentication token.
- From the builder: whatever you set on it after `toBuilder()`, e.g. `withBackgroundColor()`, `addAppleBarcode()` or `mutateApple()`. On a generic template, `withPassStructure()` replaces the template's fields (the style stays the template's).
- The fields are the template's: the vertical setters (`withTicketHolderName()`, `withSeat()`, `withRoute()`…) fill the Google and Samsung payloads and the Apple semantic tags, not the Apple fields. To change what Apple shows, set the field on the template (`withFieldValue()`, `withFieldLabel()`) or edit it in `mutateApple()`.
- Barcodes, colors, dates, locations, beacons, `nfc`, `logoText`, `relevantDate`, `sharingProhibited` and `preferredStyleSchemes` are seeded on the builder from the template, so the builder's own setters (`withAppleLogoText()`, `addAppleBeacon()`…) override them.
- Semantic tags are layered key by key: the template's tags, then the tags the vertical derives from its setters (e.g. `withBalance()` on a gift card sets `balance`), then `withAppleSemantics()`.

Each `build()` gets its own copy of the template's objects: changing one built pass never changes the next one.

**Google** — the class and object of the vertical:

- Front fields become `textModulesData` (the field key is the module id) and are laid out on the card in up to three rows (`classTemplateInfo`).
- Back fields become more text modules, which Google shows in the details.
- Other mappings: the first barcode, the colors, `expirationDate` (end of the validity window), `voided` (object state `INACTIVE`) and the images.

**Samsung** — the card of the vertical:

- Back fields become the notice.
- The images (logo, main image), the barcode, the colors and the dates are mapped too.

A flight or transit date of the semantic tags without a UTC offset (`2027-05-10T10:30:00`) is read in the time zone of its `departureLocationTimeZone` (departure and boarding) or `destinationLocationTimeZone` (arrival) tag; an offset in the date wins. This gives the right Samsung timestamps and UTC offsets.

Field values are formatted roughly as Wallet shows them: an amount with its `currencyCode`, `PKNumberStylePercent` as a percentage, and dates according to their `dateStyle` / `timeStyle`.

`$template->unmappedKeys()` lists the template's `pass.json` keys that only reach Apple Wallet, such as `nfc`, `beacons`, `locations`, `relevantDates`, `labelColor` and `featuredActions`.

## Images

Apple reads the PNG files from the `.pkpass`. Google Wallet and Samsung Wallet download images from **public HTTPS URLs**. An `ImageUrlResolverInterface` provides these URLs. It receives the image and the local path of its largest unlocalized version, and is called once per image:

```php
// Upload on the fly…
$images = new CallableImageUrlResolver(fn (ApplePassImageEnum $image, string $path): ?string => $storage->publicUrl($path));
// …or give URLs you already host.
$images = new ArrayImageUrlResolver(['logo' => 'https://cdn.example.com/logo.png', 'strip' => 'https://cdn.example.com/strip.png']);
```

| Target | Template image used (first one present) |
|---|---|
| Google logo, Samsung logo | `logo`, `primaryLogo`, `icon` |
| Google hero image | `strip`, `artwork`, `background` |
| Samsung main image | `strip`, `artwork`, `background`, `thumbnail`, then the logo |

Without a resolver, no image URL is set. Google loyalty and transit classes require a logo, and Samsung requires a main image for coupons, tickets and generic cards. Set these with the builder (`withGoogleLogo()`, `withSamsungMainImage()`), or the build stops with `MissingRequiredFieldException`.

`withImage($image, $path, $scale, $locale)` adds or replaces an image (e.g. a per-holder photo), and `withoutImage($image)` removes every version of one. `appleImages()` returns them for the packager. Pass Designer only saves `@2x` and `@3x` images, which the packager accepts: it needs one of `icon.png`, `icon@2x.png` or `icon@3x.png`.

The images of a zipped template are extracted to a private temporary directory. It is removed once nothing uses it anymore: the template and its copies, the builders `toBuilder()` returned and the `ApplePassImages` from `appleImages()` all keep it. A template can be serialized (e.g. cached): it then embeds its images, and the unserialized copy writes them to a directory of its own.

Images read from a folder are checked against the same size limits as ZIP entries (10 MB per file, 50 MB in total).

## Localization

`localizations()` returns the `pass.strings` of each locale, which you pass to the packager. Apple then translates the pass on the device.

Google and Samsung payloads are built in one language. Pass `locale:` to show the texts of a `pass.strings` (labels and values that are keys of that file, and the `organizationName`, `description` and barcode `altText` when they are keys). Without `locale:`, the template's development region (from `tooling.json`) is used, else `en`, else the first localization, so localization keys are never shown as is. Texts without a translation stay as they are:

```php
$built = $template->toBuilder($context, $images, locale: 'fr')->build();
```

## Errors

| Exception | When |
|---|---|
| `InvalidPassDesignerTemplateException` | No template at the path, no `pass.json`, invalid JSON or pass content (`formatVersion` not an integer of at least 1, a style key or `userInfo` that is not an object), unsafe or oversized ZIP entries or images, an invalid `pass.strings`, an unknown locale or image name, or missing data for the vertical. For data Google or Samsung need (a flight's departure, a transit seat or reservation number), it is thrown by `build()` or `samsung()` and names the `pass.json` tag and the builder setter that provide it |
| `UnknownTemplateFieldException` | `withFieldValue()` / `withFieldLabel()` / `field()` with a key the template doesn't have (the message lists the known keys) |
| `MissingExtensionException` | Loading a ZIP without ext-zip |

All of them implement `WalletKitException`.

A UTF-8 byte order mark at the start of `pass.json`, `tooling.json` or a `pass.strings` is ignored. Enum values this version doesn't know (from a newer Pass Designer) are skipped instead of failing the load: an optional value becomes `null`, a list loses that item, and `$template->warnings()` lists what was skipped.

## Reading any pass.json

The template importer relies on the Apple denormalizers, which you can use directly to read a `pass.json`, e.g. one extracted from an existing `.pkpass`:

```php
$pass = WalletSerializerFactory::create()->deserialize($json, Pass::class, 'json');
```

Unknown keys are ignored. A legacy single `barcode` dictionary is read when `barcodes` is absent. Colors may be `rgb(r, g, b)`, `#rrggbb` or `#rgb`.
