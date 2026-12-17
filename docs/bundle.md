# Symfony Bundle

The `WalletKitBundle` integrates wallet-kit into Symfony with conditional service loading, importable platform routes (see [Routing](#routing)), and throttled bulk operations via Messenger.

## Contents

- [Installation and configuration](#installation-and-configuration)
- [Service registration](#service-registration)
- [WalletContextFactory](#walletcontextfactory)
- [Apple Web Service](#apple-web-service)
- [Google and Samsung callbacks](#google-and-samsung-callbacks)
- [Throttled bulk operations](#throttled-bulk-operations)
- [Issuance helpers](#issuance-helpers)
- [Custom repository implementations](#custom-repository-implementations)
- [Full example](#full-example)

---

## Installation and configuration

```bash
composer require jolicode/wallet-kit
```

Register the bundle if not using Symfony Flex:

```php
// config/bundles.php
return [
    Jolicode\WalletKit\Bundle\WalletKitBundle::class => ['all' => true],
];
```

Create `config/packages/wallet_kit.yaml`. Each platform node (`apple`, `google`, `samsung`) is optional -- only include the platforms you need:

```yaml
# config/packages/wallet_kit.yaml
wallet_kit:
    route_prefix: /wallet-kit # default

    apple:
        certificatePath: '%kernel.project_dir%/var/credentials/pass.p12'
        certificatePassword: '%env(APPLE_CERTIFICATE_PASSWORD)%'
        wwdrCertificatePath: ~       # uses bundled WWDR CA by default
        apnsAuth: ~                  # jwt | certificate; ~ (default): jwt if the three apnsKey* settings are set, certificate otherwise
        apnsKeyPath: '%kernel.project_dir%/var/credentials/AuthKey.p8' # optional: token-based APNs push
        apnsKeyId: '%env(APPLE_APNS_KEY_ID)%'
        apnsTeamId: '%env(APPLE_TEAM_ID)%'
        apnsCertificatePath: ~       # optional: P12 for certificate-based push (default: certificatePath)
        apnsCertificatePassword: ~
        teamIdentifier: '%env(APPLE_TEAM_ID)%'
        passTypeIdentifier: pass.com.example.mypass
        webServiceUrl: ~             # optional https:// base URL of the Apple Web Service, see WalletContextFactory
        strictImageValidation: false # reject unknown image names, non-PNG files and oversized images
        pushBatchSize: 500           # max push notifications per batch
        pushBatchInterval: 300       # seconds between batches
        # Optional: extra pass type identifiers, each signed with its own certificate
        passTypes:
            pass.com.example.events:
                certificatePath: '%kernel.project_dir%/var/credentials/events.p12'
                certificatePassword: '%env(APPLE_EVENTS_CERTIFICATE_PASSWORD)%' # may be empty

    google:
        serviceAccountJsonPath: '%kernel.project_dir%/var/credentials/google-service-account.json'
        issuerId: '%env(GOOGLE_ISSUER_ID)%' # required to accept signed save/delete callbacks
        secretToken: ~                      # optional: extra ?token= guard on the callback URL
        saveLinkOrigins: ['https://www.example.com'] # optional: "origins" claim of save links
        saveLinkTtl: ~                      # optional: seconds, adds an "exp" claim (default: none)
        apiBatchSize: 50
        apiBatchInterval: 60
        issuerName: 'Example Inc.'          # optional: defaults for WalletContextFactory, see below
        defaultReviewStatus: UNDER_REVIEW
        defaultObjectState: ACTIVE

    samsung:
        partnerId: '%env(SAMSUNG_PARTNER_ID)%'
        privateKeyPath: '%kernel.project_dir%/var/credentials/samsung-private.pem'
        certificateId: '%env(SAMSUNG_CERTIFICATE_ID)%'
        publicKeyPath: ~     # Samsung's certificate: required to accept Samsung callbacks (401 while null)
        region: eu           # us | eu | kr
        apiBatchSize: 100
        apiBatchInterval: 30
        language: en         # optional: defaults for WalletContextFactory, see below
        providerName: ~
        appLinkLogo: ~
        appLinkName: ~
        appLinkData: ~
        callback:                        # Send Card State / Get Card Data endpoints
            certificateId: ~             # optional: expected "certificateId" of Samsung's JWS header
            acceptRelativePath: false    # also accept API.path = "/cards/{cardId}/{refId}"
            maxClockSkew: 30             # seconds
            cardDataFormat: auto         # auto | cdata | card
            allowedHosts: ['*.walletsvc.samsung.com'] # hosts accepted for the Send Card State "callback" URL
            allowUnverifiedRequests: false # development only: accept unsigned calls while publicKeyPath is null
```

The same configuration in PHP, as a plain array (keys are identical):

```php
// config/packages/wallet_kit.php
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

return static function (ContainerConfigurator $container): void {
    $container->extension('wallet_kit', [
        'apple' => [
            'certificatePath' => '%kernel.project_dir%/var/credentials/pass.p12',
            'certificatePassword' => '%env(APPLE_CERTIFICATE_PASSWORD)%',
            'passTypeIdentifier' => 'pass.com.example.mypass',
            'passTypes' => [
                'pass.com.example.events' => [
                    'certificatePath' => '%kernel.project_dir%/var/credentials/events.p12',
                    'certificatePassword' => '%env(APPLE_EVENTS_CERTIFICATE_PASSWORD)%',
                ],
            ],
        ],
        'samsung' => [
            'partnerId' => '%env(SAMSUNG_PARTNER_ID)%',
            'privateKeyPath' => '%kernel.project_dir%/var/credentials/samsung-private.pem',
            'certificateId' => '%env(SAMSUNG_CERTIFICATE_ID)%',
            'callback' => ['cardDataFormat' => 'auto'],
        ],
    ]);
};
```

Defaults of the optional keys (batch defaults are listed under [Throttled bulk operations](#configuration)):

| Node | Key | Default |
|---|---|---|
| root | `route_prefix` | `/wallet-kit` |
| `apple` | `wwdrCertificatePath`, `apnsKeyPath`, `apnsKeyId`, `apnsTeamId`, `apnsCertificatePath`, `apnsCertificatePassword`, `teamIdentifier`, `passTypeIdentifier` | `null` |
| `apple` | `apnsAuth` | `null` (`jwt` when `apnsKeyPath`, `apnsKeyId` and `apnsTeamId` are all set, `certificate` otherwise) |
| `apple` | `strictImageValidation` | `false` |
| `apple` | `apnsSandbox` | `false`. **Deprecated**: pass update pushes only work in production. `true` still selects the sandbox host until 2.0 |
| `google` | `issuerId` | `null` (callbacks are rejected) |
| `google` | `callbackKeysUrl` | `https://pay.google.com/gp/m/issuer/keys` |
| `google` | `secretToken` | `null` (no `?token=` check) |
| `google` | `saveLinkOrigins` / `saveLinkTtl` | `[]` / `null` |
| `google` | `issuerName` | `null` (falls back to the Apple organization name) |
| `google` | `defaultReviewStatus` / `defaultObjectState` | `UNDER_REVIEW` / `ACTIVE` |
| `samsung` | `publicKeyPath` | `null` (Samsung callbacks are rejected with `401`) |
| `samsung` | `region` | `eu` (one of `us`, `eu`, `kr`) |
| `samsung` | `language` | `en` |
| `samsung` | `providerName`, `appLinkLogo`, `appLinkName`, `appLinkData` | `null` |
| `samsung.callback` | `certificateId` | `null` (header `certificateId` not checked) |
| `samsung.callback` | `acceptRelativePath` | `false` (the signed path must be the received request path) |
| `samsung.callback` | `maxClockSkew` | `30` seconds |
| `samsung.callback` | `cardDataFormat` | `auto` (`cdata` with `publicKeyPath`, plain `card` without) |
| `samsung.callback` | `allowedHosts` | `['*.walletsvc.samsung.com']` (`*.domain` matches any subdomain, not `domain` itself) |
| `samsung.callback` | `allowUnverifiedRequests` | `false` (development only) |

Source: [`Configuration`](../src/Bundle/DependencyInjection/Configuration.php)

### Several Apple pass type identifiers

The top-level Apple certificate signs `passTypeIdentifier` — or any pass type identifier when `passTypeIdentifier` is null. Each entry of `passTypes` (pass type identifier => `certificatePath` / `certificatePassword`) registers an extra pass type identifier signed with its own certificate; the other Apple settings (WWDR, APNs, team identifier) are shared. All packagers are collected in `wallet_kit.apple.packager_registry` ([`ApplePassPackagerRegistry`](../src/Api/Apple/ApplePassPackagerRegistry.php)), which the Apple Web Service uses to sign each pass with the right certificate.

### APNs authentication

Apple Wallet pass update pushes authenticate with either:

- `certificate`: the pass type certificate, over mutual TLS. This is what Apple documents for passes, and needs nothing beyond the signing P12. Each pass type identifier is pushed with its own certificate: the top-level one for `passTypeIdentifier` (or `apnsCertificatePath` when set), and each `passTypes` entry's certificate for that pass type.
- `jwt`: a P8 key (`apnsKeyPath`, `apnsKeyId`, `apnsTeamId`). One key serves every pass type of the team.

`apnsAuth` picks one explicitly. Without it, the bundle uses `jwt` when the three P8 settings are set and `certificate` otherwise. `apnsAuth: jwt` without the P8 settings is a configuration error.

---

## Service registration

Services are registered explicitly (no autowiring). Each platform node in the config triggers loading of its corresponding service definition file. Routes are **not** registered automatically: import the route file of each platform you configured (see [Routing](#routing)).

Source: [`WalletKitExtension`](../src/Bundle/DependencyInjection/WalletKitExtension.php), [`WalletKitBundle`](../src/Bundle/WalletKitBundle.php)

### Always loaded

| Service ID | Class |
|---|---|
| `wallet_kit.context_factory` | [`WalletContextFactory`](../src/Bundle/WalletContextFactory.php) |
| `wallet_kit.serializer` | `Serializer` built by [`WalletSerializerFactory::create()`](../src/Builder/WalletSerializerFactory.php) |
| `wallet_kit.issuance_helper` | [`IssuanceHelper`](../src/Api/IssuanceHelper.php) (Google save link generator injected when `google` is configured) |

Every bundle service that serializes wallet payloads (packagers, API clients, processors, dispatchers, the Samsung callback controller) uses `wallet_kit.serializer`, never the application's `serializer` service: that one does not carry the wallet-kit normalizers.

### Apple (when `apple` node is present)

| Service ID | Class |
|---|---|
| `wallet_kit.credentials.apple` | `AppleCredentials` |
| `wallet_kit.auth.apple_apns_jwt` | `AppleApnsJwtProvider` |
| `wallet_kit.auth.apple_apns_jwt_authenticator` | `AppleApnsJwtAuthenticator` |
| `wallet_kit.auth.apple_apns_certificate` | `AppleApnsCertificateAuthenticator` (one TLS identity per pass type) |
| `wallet_kit.apple.apns_authenticator` | alias of one of the two above, per `apnsAuth` (also aliased as `ApnsAuthenticatorInterface`) |
| `wallet_kit.apple.bundler` | `ApplePassBundler` (`.pkpasses` bundles) |
| `wallet_kit.apple.packager` | `ApplePassPackager` |
| `wallet_kit.apple.packager_registry` | `ApplePassPackagerRegistry` |
| `wallet_kit.credentials.apple.<passTypeIdentifier>` | `AppleCredentials` (one per `passTypes` entry, no class alias) |
| `wallet_kit.apple.packager.<passTypeIdentifier>` | `ApplePassPackager` (one per `passTypes` entry, no class alias) |
| `wallet_kit.apple.push_notifier` | `ApplePushNotifier` |
| `wallet_kit.processor.apple_push` | `ApplePushProcessor` (tagged `wallet_kit.pending_operation_processor` with `platform: apple`) |
| `wallet_kit.controller.apple_web_service` | `AppleWebServiceController` |

The Apple Web Service controller and the push processor depend on two services the bundle does **not** define: you must register `PassRegistrationRepositoryInterface` and `ApplePassProviderInterface` (see [Apple Web Service](#apple-web-service)).

### Google (when `google` node is present)

| Service ID | Class |
|---|---|
| `wallet_kit.credentials.google` | `GoogleCredentials` |
| `wallet_kit.auth.google_oauth2` | `GoogleOAuth2Authenticator` |
| `wallet_kit.google.client` | `GoogleWalletClient` |
| `wallet_kit.google.save_link_generator` | `GoogleSaveLinkGenerator` |
| `wallet_kit.processor.google_api` | `GoogleApiProcessor` (tagged `wallet_kit.pending_operation_processor` with `platform: google`) |
| `wallet_kit.google.signing_key_provider` | `HttpGoogleSigningKeyProvider` (aliased as `GoogleSigningKeyProviderInterface`) |
| `wallet_kit.google.callback_verifier` | `GoogleCallbackVerifier` (only when `issuerId` is set) |
| `wallet_kit.google.callback_nonce_store` | `GoogleCallbackNonceStore` |
| `wallet_kit.controller.google_callback` | `GoogleCallbackController` |

### Samsung (when `samsung` node is present)

| Service ID | Class |
|---|---|
| `wallet_kit.credentials.samsung` | `SamsungCredentials` |
| `wallet_kit.auth.samsung_request` | `SamsungRequestAuthenticator` |
| `wallet_kit.samsung.client` | `SamsungWalletClient` |
| `wallet_kit.processor.samsung_api` | `SamsungApiProcessor` (tagged `wallet_kit.pending_operation_processor` with `platform: samsung`) |
| `wallet_kit.samsung.card_tokenizer` | `SamsungCardTokenizer` |
| `wallet_kit.samsung.notification_verifier` | `SamsungNotificationVerifier` |
| `wallet_kit.controller.samsung_callback` | `SamsungCallbackController` |

### Throttling (when `symfony/messenger` and `doctrine/doctrine-bundle` are installed and at least one platform is configured)

| Service ID | Class |
|---|---|
| `wallet_kit.pending_operation_repository` | `DoctrinePendingOperationRepository` (aliased as `PendingOperationRepositoryInterface`) |
| `wallet_kit.messenger.handler.process_pending_operations` | `ProcessPendingOperationsHandler` (tagged `messenger.message_handler`) |
| `wallet_kit.push.throttled_dispatcher` | `ThrottledPushDispatcher` (only when `apple` is configured) |
| `wallet_kit.google.throttled_dispatcher` | `ThrottledGoogleDispatcher` (only when `google` is configured) |
| `wallet_kit.samsung.throttled_dispatcher` | `ThrottledSamsungDispatcher` (only when `samsung` is configured) |
| `wallet_kit.command.recover_pending_operations` | `RecoverPendingOperationsCommand` (only when `symfony/console` is installed, see [Recovery](#recovery)) |
| `wallet_kit.command.list_failed_pending_operations` | `ListFailedPendingOperationsCommand` (only when `symfony/console` is installed, see [Failed operations](#failed-operations)) |
| `wallet_kit.command.retry_failed_pending_operations` | `RetryFailedPendingOperationsCommand` (same) |
| `wallet_kit.command.purge_failed_pending_operations` | `PurgeFailedPendingOperationsCommand` (same) |

The handler, the dispatchers and the recover and retry commands use the `messenger.default_bus` service. `ThrottledPushDispatcher` also needs your `PassRegistrationRepositoryInterface` service.

The handler finds processors through a service locator indexed by the `platform` attribute of the `wallet_kit.pending_operation_processor` tag. A processor is only built when a batch of its platform is processed, so a platform whose processor can't be built (an unreadable key file, for example) doesn't stop the others. To use your own processor, tag it with a `platform` (`apple`, `google` or `samsung`) and remove or decorate the bundle's processor for that platform: [`PendingOperationProcessorPass`](../src/Bundle/DependencyInjection/Compiler/PendingOperationProcessorPass.php) rejects a tag without a valid `platform` and two processors for the same platform.

> **Behaviour change:** the handler's third argument is now a PSR container of processors keyed by platform (it was an iterable of processors), and the processor tag requires a `platform` attribute.

The public API services (credentials, authenticators, clients, packagers, push notifier, save link generator, card tokenizer, issuance helper, context factory, dispatchers, repositories) have class or interface aliases, so you can type-hint them directly for injection. The per-pass-type Apple services, processors, callback verifiers, nonce store and Messenger handler are only available by service ID. Controller aliases are public: the routes reference the controllers by class name.

Source: [`context.php`](../src/Bundle/Resources/config/context.php), [`apple.php`](../src/Bundle/Resources/config/apple.php), [`google.php`](../src/Bundle/Resources/config/google.php), [`samsung.php`](../src/Bundle/Resources/config/samsung.php), [`throttling.php`](../src/Bundle/Resources/config/throttling.php) (+ `throttling_{apple,google,samsung,command}.php`)

---

## WalletContextFactory

[`WalletContextFactory`](../src/Bundle/WalletContextFactory.php) creates a `WalletPlatformContext` pre-filled with defaults derived from your bundle configuration:

- **Apple** (when `apple` is configured): team identifier, pass type identifier (optional, for apps with several pass types) and web service URL.
- **Google** (when `google` is configured): `issuerName`, `defaultReviewStatus` and `defaultObjectState`.
- **Samsung** (when `samsung` is configured): `language`, `providerName`, `appLinkLogo`, `appLinkName` and `appLinkData`.

The Apple serial number, organization name and description, Google class and object ids and the Samsung `refId` are per pass, so these defaults don't enable any platform on their own: they are stored in `WalletPlatformContext::$appleDefaults` / `$googleDefaults` / `$samsungDefaults` (see `withAppleDefaults()` / `withGoogleDefaults()` / `withSamsungDefaults()`) and fill every argument you leave out (`null`) of `withApple()` / `withGoogle()` / `withSamsung()`. A Google-only or Samsung-only pass built from the factory's context therefore has no Apple part:

```php
$context = $this->contextFactory->createContext()
    ->withApple(null, null, 'SN-42', 'Example', 'Membership card')              // team, pass type and web service URL from the config
    ->withGoogle('3388000000012345.loyalty_class', '3388000000012345.member_42') // issuer name, review status and state from the config
    ->withSamsung('member-42');                                                   // language, provider name and app link from the config
```

`withApple()` throws an `InvalidWalletPlatformContextException` when the team or pass type identifier is neither given nor configured.

Explicit arguments still win.

> **Behaviour change:** the `defaultReviewStatus` / `defaultObjectState` arguments of `withGoogle()` and the `language` argument of `withSamsung()` are now nullable (`null` = the configured default, then `UNDER_REVIEW` / `ACTIVE` / `en`). Since 2.0, the Apple defaults no longer enable Apple either: call `withApple()` for every Apple pass.

```php
use Jolicode\WalletKit\Bundle\WalletContextFactory;
use Symfony\Component\HttpFoundation\Response;

final class PassController
{
    public function __construct(
        private readonly WalletContextFactory $contextFactory,
    ) {
    }

    public function issue(): Response
    {
        // The Apple defaults hold the configured teamIdentifier, passTypeIdentifier and
        // webServiceURL (see below), or none: withApple() adds the per-pass values.
        $context = $this->contextFactory->createContext()
            ->withApple(null, null, serialNumber: 'SN-42', organizationName: 'Example', description: 'Ticket');

        // Use it with the builder: WalletPass::eventTicket($context, …)->build();

        // ...
    }
}
```

The web service URL is resolved in this order:

1. `apple.webServiceUrl` when configured. It must be an `https://` URL; Apple appends `v1/devices/…` to it, so end it with a slash (for example `https://example.com/wallet-kit/apple/`). Set it when passes are built from the CLI or a worker, where the router has no request to derive the host from.
2. Otherwise the URL generated, as an absolute URL, from the imported [Apple routes](#routing).
3. Otherwise none: the factory needs no router, and when there is none, the Apple routes are not imported, or the generated URL is not HTTPS (typically `http://localhost` in a command without a configured [request context](https://symfony.com/doc/current/routing.html#generating-urls-in-commands)), `webServiceURL` is left out. Such passes are valid but can't be updated.

When a `webServiceURL` is set, it reaches `pass.json`, but the authentication token is per pass, so give it to each builder with `withAppleAuthenticationToken()`. It must be the token your [`ApplePassProviderInterface::getAuthenticationToken()`](../src/Bundle/Apple/ApplePassProviderInterface.php) returns for that serial number. Apple requires the URL and the token together, so `build()` throws an [`InvalidAppleWebServiceException`](../src/Exception/InvalidAppleWebServiceException.php) when the token is missing or shorter than 16 characters. You can call `withAppleAuthenticationToken()` unconditionally: when the context has no URL (case 3 above), the token is ignored and the pass is built without a Web Service.

```php
$built = WalletPass::loyalty($this->contextFactory->createContext()->withApple(null, null, /* serial, organization, description */), 'Rewards')
    ->withAppleAuthenticationToken($tokenStoredForThisSerial)
    ->build();
```

The factory also exposes `getGoogleCredentials()`, `getSamsungCredentials()`, and `getRoutePrefix()` for direct access to platform credentials.

---

## Apple Web Service

The bundle implements the 5 endpoints required by the [Apple Web Service protocol](https://developer.apple.com/documentation/walletpasses/adding-a-web-service-to-update-passes), plus the optional `personalize` endpoint for [personalizable passes](#personalizable-passes). Routes live in `Resources/config/routes/` — apps import the platform files they use (see [Routing](#routing) below).

Source: [`AppleWebServiceController`](../src/Bundle/Controller/Apple/AppleWebServiceController.php)

### Routing

Symfony does not auto-register bundle routes — you import the platform file(s) you
configured. Add to `config/routes.yaml`:

```yaml
wallet_kit_apple:
    resource: '@WalletKitBundle/Resources/config/routes/apple.php'

wallet_kit_google:
    resource: '@WalletKitBundle/Resources/config/routes/google.php'

wallet_kit_samsung:
    resource: '@WalletKitBundle/Resources/config/routes/samsung.php'
```

Only import the files of the platforms you configured. Importing a file whose platform
is not configured makes its routes answer 500 on stray requests.

### Endpoints

All routes use the configured `route_prefix` (default: `/wallet-kit`).

| Method | Path | Route name | Action |
|---|---|---|---|
| `POST` | `{prefix}/apple/v1/devices/{deviceId}/registrations/{passTypeId}/{serialNumber}` | `wallet_kit_apple_register_device` | Register device |
| `DELETE` | `{prefix}/apple/v1/devices/{deviceId}/registrations/{passTypeId}/{serialNumber}` | `wallet_kit_apple_unregister_device` | Unregister device |
| `GET` | `{prefix}/apple/v1/devices/{deviceId}/registrations/{passTypeId}` | `wallet_kit_apple_serial_numbers` | List serial numbers (no auth, per Apple's protocol) |
| `GET` | `{prefix}/apple/v1/passes/{passTypeId}/{serialNumber}` | `wallet_kit_apple_latest_pass` | Download latest pass |
| `POST` | `{prefix}/apple/v1/passes/{passTypeId}/{serialNumber}/personalize` | `wallet_kit_apple_personalize_pass` | Personalize pass (optional, see [below](#personalizable-passes)) |
| `POST` | `{prefix}/apple/v1/log` | `wallet_kit_apple_log` | Device logs |

Source: [`routes/apple.php`](../src/Bundle/Resources/config/routes/apple.php)

The latest pass is signed by the packager matching `{passTypeId}` (see [Several Apple pass type identifiers](#several-apple-pass-type-identifiers)); a pass type identifier with no configured certificate answers `404`.

### ApplePassProviderInterface

You must implement [`ApplePassProviderInterface`](../src/Bundle/Apple/ApplePassProviderInterface.php) and register it as a service. The controller depends on it to serve pass data.

```php
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Bundle\Apple\ApplePassProviderInterface;

final class MyApplePassProvider implements ApplePassProviderInterface
{
    public function getPass(string $passTypeIdentifier, string $serialNumber): BuiltWalletPass
    {
        // Look up the pass by serial number in your database,
        // Build via the fluent entry point, e.g.:
        //   WalletPass::offer($context, title: '10% off', provider: 'Shop', redemptionChannel: RedemptionChannelEnum::BOTH)->with...->build()
    }

    /**
     * @return array<string, string>|ApplePassImages filename => local path
     */
    public function getPassImages(string $passTypeIdentifier, string $serialNumber): array|ApplePassImages
    {
        return [
            'icon.png' => '/path/to/icon.png',
            'icon@2x.png' => '/path/to/icon@2x.png',
            'logo.png' => '/path/to/logo.png',
        ];
    }

    /**
     * @return string[] Serial numbers of passes updated since $since
     */
    public function getUpdatedSerialNumbers(string $passTypeIdentifier, \DateTimeInterface $since): array
    {
        // Query your database for passes with updatedAt >= $since (inclusive, see below)
        return ['serial-001', 'serial-042'];
    }

    public function getAuthenticationToken(string $passTypeIdentifier, string $serialNumber): ?string
    {
        // The authenticationToken embedded in the pass, or null for an unknown pass
    }

    public function getLastModified(string $passTypeIdentifier, string $serialNumber): ?\DateTimeImmutable
    {
        // The pass' updatedAt, or null for an unknown pass
    }
}
```

#### Updatable passes and the `lastUpdated` tag

`GET …/devices/{deviceId}/registrations/{passTypeId}` is sent by Apple **without** an
`Authorization` header, so the bundle does not authenticate it. It only ever answers
serial numbers the device is registered for: the result of `getUpdatedSerialNumbers()`
is intersected with the device's registrations, so the provider may return serials
across all devices.

The `lastUpdated` tag returned to the device is a Unix timestamp (e.g. `"1767225600"`),
which Wallet sends back verbatim as `?passesUpdatedSince=`. It has **second precision**:
implement "updated since" as `>=`, otherwise a pass updated within the same second as
the previous answer would be missed. Tags in the ATOM format issued by earlier versions
are still accepted.

`If-Modified-Since` on the pass download is also compared to the second, and
`Last-Modified` is always emitted in UTC — `getLastModified()` may return any timezone.

Register it in your service configuration:

```php
// config/services.php
$services->set(ApplePassProviderInterface::class, MyApplePassProvider::class)
    ->args([/* your dependencies */]);
```

### PassRegistrationRepositoryInterface

[`PassRegistrationRepositoryInterface`](../src/Bundle/Repository/PassRegistrationRepositoryInterface.php) handles device registration persistence. The bundle provides [`DoctrinePassRegistrationRepository`](../src/Bundle/Repository/DoctrinePassRegistrationRepository.php) as a default implementation -- you must register it yourself:

```php
use Jolicode\WalletKit\Bundle\Repository\DoctrinePassRegistrationRepository;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;

$services->set(PassRegistrationRepositoryInterface::class, DoctrinePassRegistrationRepository::class)
    ->args([service('doctrine.orm.entity_manager')]);
```

### PassRegistration entity

The [`PassRegistration`](../src/Bundle/Entity/PassRegistration.php) Doctrine entity stores device registrations in the `wallet_kit_pass_registration` table with a unique constraint on `(device_id, pass_type_id, serial_number)`.

Columns: `id`, `device_id`, `pass_type_id`, `serial_number`, `push_token`, `registered_at`, `disabled_at`, `disabled_reason`.

#### Disabled registrations

When APNs rejects a push token for good (`400 BadDeviceToken` or `DeviceTokenNotForTopic`), the registrations of that token for the pass type are **disabled**, not deleted: `disabled_at` and `disabled_reason` (the APNs reason) are set, and they are no longer pushed. The device still gets its serial numbers from the web service, and registering again enables the registration. `DeviceTokenNotForTopic` also comes from a misconfigured pass type certificate: once it is fixed, restore the registrations:

```bash
php bin/console wallet-kit:registrations:restore --dry-run                       # count them
php bin/console wallet-kit:registrations:restore --pass-type=pass.com.example.event --reason=DeviceTokenNotForTopic
```

Existing tables need the two columns:

```sql
-- PostgreSQL
ALTER TABLE wallet_kit_pass_registration ADD disabled_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, ADD disabled_reason VARCHAR(64) DEFAULT NULL;
-- MySQL / MariaDB
ALTER TABLE wallet_kit_pass_registration ADD disabled_at DATETIME DEFAULT NULL, ADD disabled_reason VARCHAR(64) DEFAULT NULL;
```

A `410 Unregistered` still deletes the registrations (the device removed the pass).

`registered_at` is stored in UTC, whatever the server's timezone: on an APNs 410, it is compared with the UTC `timestamp` of the answer, and only registrations made before it are removed. The column has no timezone, so `PassRegistration::getRegisteredAt()` on a row read back from the database carries PHP's default timezone: reinterpret its date and time as UTC when the server does not run in UTC.

> **Upgrading:** earlier versions stored `registered_at` in the server's local time. Existing rows stay off by the server's UTC offset until their devices register again (or rotate their push token). On a server ahead of UTC (Europe, Asia), an APNs 410 may then keep a registration made up to that offset before the token went inactive: the next push removes it. On a server behind UTC (the Americas), a 410 may remove a registration made up to that offset after it: the device registers again on its next pass update. To fix them at once, shift the existing rows by the offset with a migration (subtract one hour from `registered_at` for a server in UTC+1; mind daylight saving time). A server running in UTC has nothing to do.

#### Doctrine mapping

The bundle does **not** register a Doctrine mapping for its entities ([`PassRegistration`](../src/Bundle/Entity/PassRegistration.php), [`PendingOperation`](../src/Bundle/Entity/PendingOperation.php) and [`PendingOperationLoopLease`](../src/Bundle/Entity/PendingOperationLoopLease.php)), so add one to your Doctrine configuration. For example, with a regular Composer install:

```yaml
# config/packages/doctrine.yaml
doctrine:
    orm:
        mappings:
            WalletKit:
                type: attribute
                is_bundle: false
                dir: '%kernel.project_dir%/vendor/jolicode/wallet-kit/src/Bundle/Entity'
                prefix: 'Jolicode\WalletKit\Bundle\Entity'
                alias: WalletKit
```

Adjust `dir` if the library is installed somewhere else.

The entities set explicit snake_case column names (`device_id`, `batch_group_id`, `processing_started_at`, ...), which the indexes and the repositories' SQL rely on, so they work with any Doctrine naming strategy.

> **Upgrading:** earlier versions relied on an underscore naming strategy instead. If your app used one (such as `underscore_number_aware`, the DoctrineBundle recipe default), the schema is unchanged, except that the two `wallet_kit_pending_operation` indexes now have explicit names, so a migration diff renames them. If it didn't, generate a migration: the columns are renamed from camelCase to snake_case.

Then create the tables. Generate a migration (`php bin/console doctrine:migrations:diff`) rather than using `doctrine:schema:update` in production.

### Registration lifecycle

The web service is resilient to iOS re-registration behaviors:

- **First registration** answers `201 Created`.
- **Re-registration with a rotated push token** (iOS updates, re-added passes...): the token is updated in place on the existing row — other devices' registrations for the same pass are untouched — and answers `200`. Token rotations are logged, with the raw token *hashed* (first 12 hex chars of its SHA-256), never stored in logs.
- **Re-registration with identical data** is an idempotent no-op: nothing is written, answers `200`.

**Unregistration always answers `200`**, even when no matching registration row exists (device mismatch, row pruned by a previous APNs 410, ...). Apple's protocol expects a 2xx on DELETE: answering an error status leaves zombie registrations — the device keeps retrying while the row keeps receiving pushes. When the pass itself is unknown (or the authentication token does not match the pass' configured token), the controller still answers `401`; the tolerant 2xx applies to authenticated requests whose registration data does not match. A warning is logged whenever a device mismatch or pruned registration is detected.

The default [`DoctrinePassRegistrationRepository`](../src/Bundle/Repository/DoctrinePassRegistrationRepository.php) reports what a `register()` call actually did through a [`RegistrationResult`](../src/Bundle/Repository/RegistrationResult.php): `RegistrationResult::created()`, `RegistrationResult::rotated($previousPushToken)` or `RegistrationResult::unchanged()`. Custom implementations of [`PassRegistrationRepositoryInterface`](../src/Bundle/Repository/PassRegistrationRepositoryInterface.php) must return the same value object (see [Custom repository implementations](#custom-repository-implementations)).

### AppleRegistrationHandlerInterface (optional hook)

If your application manages external push infrastructure keyed by registration state (e.g. SNS platform endpoints and subscriptions, when pushes are fanned out through a service rather than sent to APNs directly), implement [`AppleRegistrationHandlerInterface`](../src/Bundle/Apple/AppleRegistrationHandlerInterface.php) to keep it in sync:

```php
use Jolicode\WalletKit\Bundle\Apple\AppleRegistrationHandlerInterface;

final class MyRegistrationHandler implements AppleRegistrationHandlerInterface
{
    public function onDeviceRegistered(string $deviceId, string $passTypeId, string $serialNumber, string $pushToken): void
    {
        // A device registered for the first time: create your external
        // push resource (e.g. SNS platform endpoint + subscription) here.
    }

    public function onPushTokenRotated(
        string $deviceId,
        string $passTypeId,
        string $serialNumber,
        string $previousPushToken,
        string $newPushToken,
    ): void {
        // Apple rotated the push token: update the external resource's token
        // attribute instead of tearing down and recreating its subscription.
    }

    public function onDeviceUnregistered(string $deviceId, string $passTypeId, string $serialNumber): void
    {
        // The registration row was removed: clean up the external resource.
    }
}
```

Register it and the bundle wires it into the web service automatically:

```php
// config/services.php
$services->set(AppleRegistrationHandlerInterface::class, MyRegistrationHandler::class)
    ->args([/* your dependencies */]);
```

The hook is best-effort: every callback runs inside a try/catch — an exception is logged as a warning and the Apple Web Service contract is preserved (`201`/`200` on register, `200` on unregister). `onDeviceUnregistered` fires only when a registration row was actually removed; the stale-token pruning done by the APNs push processor does not go through this hook.

### Localized passes

Implement [`ApplePassLocalizationProviderInterface`](../src/Bundle/Apple/ApplePassLocalizationProviderInterface.php) **on the same service** as your `ApplePassProviderInterface` to ship `{locale}.lproj/pass.strings` files in the served passes. Strings with non-ASCII characters are written as UTF-16, as Apple asks. Localized images are returned by `getPassImages()`, either under `{locale}.lproj/{image}.png` keys or through [`ApplePassImages`](../src/Api/Apple/ApplePassImages.php):

```php
use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Api\Apple\ApplePassImages;

public function getPassImages(string $passTypeIdentifier, string $serialNumber): ApplePassImages
{
    return (new ApplePassImages())
        ->add(ApplePassImageEnum::ICON, '/path/to/icon.png')
        ->add(ApplePassImageEnum::LOGO, '/path/to/logo@2x.png', scale: 2)
        ->add(ApplePassImageEnum::LOGO, '/path/to/logo-fr@2x.png', scale: 2, locale: 'fr');
}
```

```php
use Jolicode\WalletKit\Bundle\Apple\ApplePassLocalizationProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\ApplePassProviderInterface;

final class MyApplePassProvider implements ApplePassProviderInterface, ApplePassLocalizationProviderInterface
{
    // ... ApplePassProviderInterface methods

    public function getPassLocalizations(string $passTypeIdentifier, string $serialNumber): array
    {
        return [
            'fr' => ['gate_label' => 'Porte'],
            'de' => ['gate_label' => 'Gate'],
        ];
    }
}
```

### Personalizable passes

Reward enrollment passes ask the user for sign-up data (see [apple.md](apple.md#personalizable-passes)). Two optional interfaces wire them:

- [`ApplePassPersonalizationProviderInterface`](../src/Bundle/Apple/ApplePassPersonalizationProviderInterface.php), implemented **on the same service** as your `ApplePassProviderInterface`: `getPassPersonalization()` returns the [`Personalization`](../src/Pass/Apple/Model/Personalization.php) packaged as `personalization.json`, or `null` once the pass has been personalized. The pass then needs an NFC payload and a `personalizationLogo.png` image.
- [`ApplePersonalizationHandlerInterface`](../src/Bundle/Apple/ApplePersonalizationHandlerInterface.php), registered as its own service: receives the sign-up data on `POST {prefix}/apple/v1/passes/{passTypeId}/{serialNumber}/personalize`. The controller answers with the personalization token signed by the pass type certificate.

The endpoint only signs for a pass that exists and still awaits personalization:

- it answers `404` without a handler service, for an unknown pass type identifier, when your pass provider does not implement `ApplePassPersonalizationProviderInterface`, for an unknown serial number (`getAuthenticationToken()` returns `null`), and for a pass that is not personalizable or already personalized (`getPassPersonalization()` returns `null`). These cases share one status so the endpoint does not reveal which serial numbers exist;
- it answers `400` for a malformed body or a token that is not an opaque token (see [apple.md](apple.md#personalizable-passes));
- the handler runs only after the token has been signed, so it is never called for a refused request.

`getPassPersonalization()` must return `null` as soon as your handler has stored the sign-up data: that is what closes the endpoint for this pass. Two concurrent requests may still both reach the handler, so make it idempotent.

```php
use Jolicode\WalletKit\Bundle\Apple\ApplePersonalizationHandlerInterface;

final class MyPersonalizationHandler implements ApplePersonalizationHandlerInterface
{
    public function onPassPersonalized(string $passTypeIdentifier, string $serialNumber, array $requiredPersonalizationInfo): void
    {
        // $requiredPersonalizationInfo: emailAddress, familyName, fullName, givenName,
        // ISOCountryCode, phoneNumber, postalCode (only the keys the user filled in).
        // Store it, update the pass (getPassPersonalization() now returns null)
        // and push the update to the device.
    }
}
```

```php
$services->set(ApplePersonalizationHandlerInterface::class, MyPersonalizationHandler::class);
```

> **Security:** Apple does not authenticate the `personalize` request. Treat the received data as untrusted user input. The pass type certificate also signs `manifest.json`, which is why the endpoint refuses unknown passes and anything but an opaque token: signing arbitrary content would let anyone forge a `.pkpass`.

---

## Google and Samsung callbacks

> **Security:** both callback endpoints accept requests from a public network, so
> both verify signatures before calling your code.
>
> - **Google** signs callbacks (`ECv2SigningOnly`). Set `google.issuerId`: it is the
>   recipient id bound into every signature. Without it, callbacks are **rejected**
>   with `401` (fail closed) whenever a handler is registered.
> - **Samsung** signs its calls with a JWS. Configure `samsung.publicKeyPath`
>   (Samsung's public certificate from the Partner site): the bundle verifies
>   signatures and freshness. Without it, Samsung calls are **rejected** with `401`
>   (fail closed, an error is logged). For local development only,
>   `samsung.callback.allowUnverifiedRequests: true` accepts unsigned calls while no
>   key is configured (a warning is logged for each); it has no effect once the key is set.

### Google callback

Route: `POST {prefix}/google/callback` (route name: `wallet_kit_google_callback`).
Set it as `callbackOptions.url` on your Google Wallet classes.

Google posts an envelope `{protocolVersion, signature, intermediateSigningKey, signedMessage}`.
The bundle ([`GoogleCallbackVerifier`](../src/Bundle/Google/GoogleCallbackVerifier.php)):

1. checks the intermediate signing key is signed by one of Google's root keys, fetched
   from `callbackKeysUrl` (default `https://pay.google.com/gp/m/issuer/keys`) and cached
   in `cache.app` for the duration of the response's `max-age` (never past the expiration
   of the last key). Workers keep them in memory for at most an hour, and fetch them again
   (at most once a minute) when none of the known keys is still valid;
2. rejects an expired intermediate key;
3. checks the message signature, with sender id `GooglePayPasses` and recipient id
   = your `issuerId`;
4. rejects a message whose `expTimeMillis` has passed.

Invalid callbacks get `401`, bodies that are not JSON objects get `400`. Google may
deliver the same callback more than once: the message `nonce` is remembered in
`cache.app` until it expires, and duplicates are acknowledged with `200` without
calling your handler again (without a `cache.app` pool, deduplication is skipped; see
[Deduplication atomicity](#deduplication-atomicity)).
If your handler throws, the nonce is released and the exception surfaces (`500`), so
Google's retry is dispatched to your handler again.

Valid `save`/`del` events are dispatched to your
[`GoogleCallbackHandlerInterface`](../src/Bundle/Google/GoogleCallbackHandlerInterface.php)
implementation, with the callback's `nonce` (`''` when Google omits it) and
`expTimeMillis`. If no handler is registered, the endpoint returns `200 OK` silently.

**`secretToken`** is an optional, additional guard. Google sends no custom header, so
the secret travels in the URL: when set, requests must carry `?token=<secret>` — put
it in `callbackOptions.url` (`https://example.com/wallet-kit/google/callback?token=…`).

```php
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackHandlerInterface;

final class MyGoogleCallbackHandler implements GoogleCallbackHandlerInterface
{
    public function onPassSaved(string $classId, string $objectId, string $nonce, int $expTimeMillis): void
    {
        // A user saved the pass to their Google Wallet.
        // Throwing makes Google retry; keep this idempotent (e.g. keyed on $nonce).
    }

    public function onPassDeleted(string $classId, string $objectId, string $nonce, int $expTimeMillis): void
    {
        // A user deleted the pass from their Google Wallet
    }
}
```

Register it:

```php
$services->set(GoogleCallbackHandlerInterface::class, MyGoogleCallbackHandler::class);
```

Source: [`GoogleCallbackController`](../src/Bundle/Controller/Google/GoogleCallbackController.php)

### Samsung partner endpoints

In the Samsung Wallet Partner Portal, set the **Partner server URL** to
`https://<your-host>{prefix}/samsung` (e.g. `https://example.com/wallet-kit/samsung`).
Samsung then calls:

| Method | Path | Route name | Samsung API |
|---|---|---|---|
| `POST` | `{prefix}/samsung/cards/{cardId}/{refId}?cc2=XX&event=…` | `wallet_kit_samsung_card_state` | Send Card State |
| `GET` | `{prefix}/samsung/cards/{cardId}/{refId}?fields=…` | `wallet_kit_samsung_card_data` | Get Card Data |
| `POST` | `{prefix}/samsung/cards/{cardId}/{refId}/requestAction` | `wallet_kit_samsung_request_action` | Request Action |
| `POST` | `{prefix}/samsung/cards/{cardId}/requestAction` | `wallet_kit_samsung_request_action_no_ref` | Request Action without `refId` |

`requestAction` is never taken for a `refId`: the card state and card data routes
exclude it, so `POST …/cards/{cardId}/requestAction` reaches Request Action.

All requests are verified by
[`SamsungNotificationVerifier`](../src/Bundle/Samsung/SamsungNotificationVerifier.php)
(rejected with `401` while `samsung.publicKeyPath` is not set, see above):

- RS256 signature (base64url) with Samsung's certificate, `cty: AUTH` and your
  `partnerId` in the JWS header;
- a fresh `utc` in the JWS header: within ±`callback.maxClockSkew` seconds (default
  **±30 s**) of the server clock, so keep the host synchronized (NTP);
- `API.method` and `API.path` in the payload bound to the received request. Samsung's
  REST Authorization Token spec defines `API.path` as the HTTP path of the request,
  without scheme, host or query, so by default the signed path must equal the
  **received request path** (e.g. `/wallet-kit/samsung/cards/{cardId}/{refId}`); a
  query string in the signed path is ignored. Samsung's exact convention is not
  confirmed: set `callback.acceptRelativePath: true` to also accept the path relative
  to the Partner server URL (`/cards/{cardId}/{refId}`). Behind a proxy that rewrites
  the path prefix, trust its `X-Forwarded-Prefix` header (`framework.trusted_proxies`
  and `trusted_headers`) or enable `acceptRelativePath`;
- the header `certificateId` only when `callback.certificateId` is set. It identifies
  the certificate **Samsung** signed with, not your own `samsung.certificateId`, so it
  is not checked by default: the RS256 signature is what authenticates the call.

**Replay protection.** After a successful verification, the `x-request-id` header
(a random UUID Samsung sends with each call) is claimed in the `cache.app` pool for
twice `maxClockSkew`. A verified request whose `x-request-id` was already handled is not
processed again: Send Card State answers `200` without calling your handler (a retried
delivery), Get Card Data and Request Action answer `401`. The id is released when your
handler, card data provider or action handler throws (or the response is a 5xx), so a
retry of a failed request is processed again. A request arriving while the same id is still being processed is treated as a
replay. Requests without `x-request-id` are not deduplicated, nor is anything when no
`cache.app` pool exists. See [Deduplication atomicity](#deduplication-atomicity).

**Send Card State** (`event` is `ADDED`, `UPDATED`, `DELETED` or `PROVISIONED`) is
dispatched to your [`SamsungCallbackHandlerInterface`](../src/Bundle/Samsung/SamsungCallbackHandlerInterface.php)
implementation. A missing `cc2` or `event` answers `400`.

```php
use Jolicode\WalletKit\Bundle\Samsung\SamsungCallbackHandlerInterface;

final class MySamsungCallbackHandler implements SamsungCallbackHandlerInterface
{
    public function onCardStateChanged(string $cardId, string $refId, string $event, string $countryCode, ?string $callbackUrl): void
    {
        // e.g. mark $refId as added to Samsung Wallet when $event === 'ADDED'.
        // $callbackUrl is the Samsung server to use for follow-up API calls.
    }
}
```

Store `$countryCode` and `$callbackUrl`: they build the [`SamsungServerEndpoint`](../src/Api/Samsung/SamsungServerEndpoint.php) for later update/cancel notifications (see [samsung.md](samsung.md#samsung-server-apis-card-lifecycle)).

`$callbackUrl` comes from the request body, which the JWS does not sign, while the
Samsung Server API calls sent to it carry your signed Authorization token. It is
therefore only used when its host is in `samsung.callback.allowedHosts` (default
`*.walletsvc.samsung.com`, the domain of the public endpoint and of Samsung's documented
callback `https://us-tsapi.walletsvc.samsung.com`): `ThrottledSamsungDispatcher` refuses
to queue an operation for another host and `SamsungApiProcessor` fails it permanently
(`InvalidSamsungCallbackUrlException`). For the matching rules, see
[samsung.md](samsung.md#samsung-server-apis-card-lifecycle). Add your Samsung-assigned private domain there if it is outside `walletsvc.samsung.com`.

**Get Card Data** is answered by your
[`SamsungCardDataProviderInterface`](../src/Bundle/Samsung/SamsungCardDataProviderInterface.php)
implementation: return the `Card` for `$refId`, or `null` for an unknown card
(`204 No Content`). Without a provider, the endpoint answers `204`. Every card data
entry without a `state` is answered with `state: ACTIVE`; set `CardData::$state` to
send another one. The response format follows `callback.cardDataFormat`:

| `cardDataFormat` | Response |
|---|---|
| `auto` (default) | `cdata` when `samsung.publicKeyPath` is set, `card` otherwise |
| `cdata` | `{"cdata": "<token>"}` (Payload Option1), encrypted to Samsung's certificate. Requires `samsung.publicKeyPath` (checked when the container is built) |
| `card` | `{"card": {…}}` (Payload Option2), the plain card object |

```php
use Jolicode\WalletKit\Bundle\Samsung\SamsungCardDataProviderInterface;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;

final class MySamsungCardDataProvider implements SamsungCardDataProviderInterface
{
    public function getCardData(string $cardId, string $refId, array $fields): ?Card
    {
        // Build the card from your data, e.g. WalletPass::…(…)->build()->samsung()
    }
}
```

**Request Action** (Samsung's "Action Data": transfers, refunds, reissuance, user
validation after a [Data Action Link](samsung.md#add-to-samsung-wallet-links)…) is answered by
your [`SamsungActionHandlerInterface`](../src/Bundle/Samsung/SamsungActionHandlerInterface.php)
implementation. The token must be signed for the received path, `POST …/cards/{cardId}/{refId}/requestAction`
or `POST …/cards/{cardId}/requestAction` (Samsung's spec makes the path `refId`
conditional). Without a `refId` in the path, `SamsungActionRequest::$refId` is
`actionPayload.refId` when the body carries one (`REQ_REISSUANCE`,
`CHECK_REISSUE_STATE`), else `null` (`USER_VALIDATION`, before the card exists); a
`refId` claim in the JWS must match it, and the answer omits `refId` when it is `null`.
The body must carry an `actionType` (1–32 characters) and an `actionPayload` object,
otherwise the endpoint answers `400`; without a handler it answers `204`. The handler
receives a [`SamsungActionRequest`](../src/Bundle/Samsung/SamsungActionRequest.php)
(`actionType`, `actionPayload`, `actionDetails`, `actionInstanceId`, `x-request-id`) and
returns a [`SamsungActionResult`](../src/Bundle/Samsung/SamsungActionResult.php):

| Result | Response |
|---|---|
| `SamsungActionResult::ok($actionPayload)` | `200` `{"actionType", "refId", "actionPayload"}` (`actionType` and `refId` default to the request's) |
| `SamsungActionResult::noContent()` | `204`, empty body |
| `SamsungActionResult::badRequest($code, $message)` | `400`, `code`/`message` in `actionPayload.actionDetails` |
| `SamsungActionResult::conflict('STATE_CONFLICT', $message)` | `409`, same shape |

Samsung may retry failed calls with a new `x-request-id`, so a handler must be idempotent
on `(refId, actionType, actionInstanceId)`: answer a retried action with the outcome of
the first one.

```php
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionRequest;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionResult;

final class MySamsungActionHandler implements SamsungActionHandlerInterface
{
    public function handleAction(SamsungActionRequest $request): SamsungActionResult
    {
        return match ($request->actionType) {
            'GET_REFUND_FEE' => SamsungActionResult::ok([
                'actionDetails' => $request->actionDetails + ['code' => 'SUCCESS'],
                'refundFee' => '1.50',
            ]),
            'REFUND_CARD' => $this->alreadyRefunded($request->refId)
                ? SamsungActionResult::conflict('STATE_CONFLICT', 'Already refunded')
                : $this->refund($request),
            default => SamsungActionResult::badRequest('UNSUPPORTED_ACTION', $request->actionType),
        };
    }
}
```

Register them:

```php
$services->set(SamsungCallbackHandlerInterface::class, MySamsungCallbackHandler::class);
$services->set(SamsungCardDataProviderInterface::class, MySamsungCardDataProvider::class);
$services->set(SamsungActionHandlerInterface::class, MySamsungActionHandler::class);
```

Source: [`SamsungCallbackController`](../src/Bundle/Controller/Samsung/SamsungCallbackController.php)

### Deduplication atomicity

The Google nonce store ([`GoogleCallbackNonceStore`](../src/Bundle/Google/GoogleCallbackNonceStore.php))
and the Samsung `x-request-id` store ([`SamsungRequestIdStore`](../src/Bundle/Samsung/SamsungRequestIdStore.php))
record an id with a set-if-absent, so two concurrent deliveries of the same callback
are not both dispatched. How atomic it is depends on what is available:

| Setup | Guarantee |
|---|---|
| `lock.factory` service (`symfony/lock`, `framework.lock`) on a shared store (Redis, database…) | Atomic across servers: the check and the write run under a per-id lock. A delivery arriving while another one holds the lock is treated as a duplicate. |
| `lock.factory` on a local store (`flock`, `semaphore`) | Atomic per host. |
| No lock factory, `cache.app` is a Symfony cache pool | `CacheInterface::get()` writes only on a miss, under the pool's stampede lock: atomic per host. |
| No lock factory, a bare PSR-6 pool | Best effort: two servers checking at the same moment may both dispatch the callback. |

Both services take `lock.factory` when it exists (`nullOnInvalid`). Even in the atomic
setups, handlers must stay idempotent: an id released after a failure, or remembered by
a cache that evicted it, is dispatched again.

## Throttled bulk operations

The bundle registers three dispatchers that queue operations as [`PendingOperation`](../src/Bundle/Entity/PendingOperation.php) entities in the database and process them in batches through Messenger. This prevents hitting platform API rate limits.

Throttling is loaded only when all of these are true:

- `symfony/messenger` is installed (the dispatchers and the handler use `messenger.default_bus`);
- `doctrine/doctrine-bundle` is installed (`doctrine/orm` alone is not enough), for the `wallet_kit_pending_operation` and `wallet_kit_pending_operation_loop_lease` tables — see [Doctrine mapping](#doctrine-mapping);
- at least one platform is configured.

A dispatcher is registered only for the platforms you configured, next to that platform's processor.

### Configuration

Batch sizes and intervals are configured per platform in your `wallet_kit` config (see [Installation and configuration](#installation-and-configuration)):

| Platform | `batchSize` default | `batchInterval` default (seconds) |
|---|---|---|
| Apple | 500 | 300 |
| Google | 50 | 60 |
| Samsung | 100 | 30 |

### Dispatchers

**ThrottledPushDispatcher** (Apple) -- sends APNs push notifications to tell devices to update their passes:

```php
use Jolicode\WalletKit\Api\Apple\ApnsPushOptions;
use Jolicode\WalletKit\Bundle\Push\ThrottledPushDispatcher;

final class PassUpdateController
{
    public function __construct(
        private readonly ThrottledPushDispatcher $pushDispatcher,
    ) {
    }

    public function notifyUpdate(string $passTypeId, string $serialNumber): void
    {
        // Enqueues push notifications for all registered devices
        $count = $this->pushDispatcher->dispatchUpdateNotifications($passTypeId, $serialNumber);
    }

    /**
     * @param list<string> $serialNumbers
     */
    public function notifyUpdates(string $passTypeId, array $serialNumbers): void
    {
        // Every device registered for any of these passes, each pushed once
        $count = $this->pushDispatcher->dispatchUpdateNotificationsForSerialNumbers($passTypeId, $serialNumbers);
    }

    public function notifyAll(string $passTypeId): void
    {
        // Every device registered for a pass of this type, each pushed once
        $count = $this->pushDispatcher->dispatchUpdateNotificationsForPassType($passTypeId);
    }

    public function notifyOnce(string $passTypeId, string $serialNumber): void
    {
        // APNs delivery options, queued with each push
        $count = $this->pushDispatcher->dispatchUpdateNotifications($passTypeId, $serialNumber, ApnsPushOptions::deliverOnce('balance'));
    }
}
```

Every `dispatch*()` method takes an optional [`ApnsPushOptions`](../src/Api/Apple/ApnsPushOptions.php) (see [Delivery options](apple.md#delivery-options)) as its last argument. It is stored in each queued payload under `apnsOptions` (`ApnsPushOptions::toArray()`: `expiration` as a Unix timestamp, `0` to deliver once, and `collapseId`) and sent with the push. The processor sends one APNs batch per pass type and set of options, so a device token queued with two different options is pushed twice. A payload whose `apnsOptions` can't be read is recorded as a failure, without pushing.

A push only tells a device that something changed for a pass type. The device then asks the web service for every serial number updated since its last sync (`GET /v1/devices/{deviceId}/registrations/{passTypeId}?passesUpdatedSince=…`). So a device is pushed once per dispatch, however many of its passes changed, and `getUpdatedSerialNumbers()` must return every changed serial.

Push tokens are read and queued in chunks of `pushBatchSize`, so pushing a whole pass type never loads every registration at once. All chunks of one dispatch share one batch group, which the handler sends at `pushBatchSize` pushes every `pushBatchInterval` seconds. For a push that covers several passes, the queued payload has no `serialNumber`.

`dispatchUpdateNotificationsForSerialNumbers()` and `dispatchUpdateNotificationsForPassType()` use the bulk lookups of [`PushTokenLookupRepositoryInterface`](../src/Bundle/Repository/PushTokenLookupRepositoryInterface.php), which `DoctrinePassRegistrationRepository` implements. With a custom registration repository that does not implement it, the multi-serial dispatch falls back to one `findPushTokens()` call per serial, and the pass-type dispatch throws a `MissingServiceException` (a `\LogicException`).

Source: [`ThrottledPushDispatcher`](../src/Bundle/Push/ThrottledPushDispatcher.php)

**ThrottledGoogleDispatcher** -- batches Google Wallet API calls:

```php
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Bundle\Google\ThrottledGoogleDispatcher;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;

/** @var GoogleWalletPair[] $pairs */
$batchGroupId = $googleDispatcher->dispatchBulkCreateOrUpdate($pairs);

// Any single operation on many pairs
$batchGroupId = $googleDispatcher->dispatchBulkOperation($pairs, 'patch_object', fields: ['state']); // patch_* need the fields to send

// Same message added to many objects (or classes with target "class"); an empty id list is a no-op
$batchGroupId = $googleDispatcher->dispatchBulkMessage(
    GoogleVerticalEnum::EVENT_TICKET,
    ['3388000000012345.ticket_001', '3388000000012345.ticket_002'],
    new Message(header: 'Doors open at 7pm', body: 'See you soon!'),
    target: 'object',
);
```

Operation types handled by [`GoogleApiProcessor`](../src/Bundle/Processor/GoogleApiProcessor.php): `create_or_update`, `create_class`, `update_class`, `patch_class`, `create_object`, `update_object`, `patch_object`, `add_message`.

Within a batch, the `create_or_update` operations of one class (same vertical and class ID) share a single class call (`GoogleWalletClient::createOrUpdateClass()`, with the class of the first of them), then each operation creates or updates its object (`createOrUpdateObject()`). When the class call fails, every operation of that class fails with the same error, permanent or retryable as usual; a `429` puts it and the rest of the batch back in the queue.

`dispatchBulkOperation()` checks the operation before queuing anything, and throws an `InvalidPendingOperationException` (an `\InvalidArgumentException`) when:

- the type is not one of `ThrottledGoogleDispatcher::OPERATION_TYPES` (`add_message` goes through `dispatchBulkMessage()`);
- a `patch_*` operation has no `fields`, or a field that is not a non-empty string;
- `fields` are given to an operation that is not `patch_*`.

Source: [`ThrottledGoogleDispatcher`](../src/Bundle/Google/ThrottledGoogleDispatcher.php)

**ThrottledSamsungDispatcher** -- batches Samsung Wallet API calls:

```php
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Bundle\Samsung\ThrottledSamsungDispatcher;

/** @var CardTemplate[] $templates */
$batchGroupId = $samsungDispatcher->dispatchBulkCreate($templates);

/** @var array<string, CardTemplate> $updates cardId => CardTemplate */
$batchGroupId = $samsungDispatcher->dispatchBulkUpdate($updates);

// Update Notification (SamsungWalletClient::updateNotification()) for many cards
$batchGroupId = $samsungDispatcher->dispatchBulkPush([
    ['cardId' => 'card-id-123', 'cardType' => 'coupon', 'refId' => 'coupon-001', 'state' => 'UPDATED', 'cc2' => 'fr'],
]);

// Server-initiated "Add to Samsung Wallet" (SamsungWalletClient::addCardForUser()) for many users
$batchGroupId = $samsungDispatcher->dispatchBulkAddCardForUser([
    ['cardId' => 'card-id-123', 'cardData' => $card, 'account' => $account], // a Card, or its {"card": …} array; account is optional
]);

// Pushed Updating Wallet Card (SamsungWalletClient::updateCardForUser()): new data for cards
// already in users' wallets, matched by the data[].refId of cardData
$batchGroupId = $samsungDispatcher->dispatchBulkUpdateCardForUser([
    ['cardId' => 'card-id-123', 'cardData' => $cardData], // the {"card": …} envelope or the bare card object
]);

// Cancel Notification (SamsungWalletClient::cancelNotification()): expires card instances
$batchGroupId = $samsungDispatcher->dispatchBulkCancel([
    ['cardId' => 'card-id-123', 'cardType' => CardTypeEnum::TICKET, 'entries' => [['eventId' => 'concert-2026']], 'cc2' => 'fr'], // state defaults to CANCELED
]);

// Send Notification (SamsungWalletClient::sendNotification()): a notification template to card holders
$batchGroupId = $samsungDispatcher->dispatchBulkSendNotification([
    ['cardId' => 'card-id-123', 'templateId' => 'tpl-1', 'refIds' => ['ticket-001'], 'variables' => ['seat' => 'B12'], 'callback' => $callbackDomain],
]);
```

Operation types handled by [`SamsungApiProcessor`](../src/Bundle/Processor/SamsungApiProcessor.php): `create` → `{cardTemplate}`, `update` → `{cardId, cardTemplate}`, `push` → `{cardId, cardType, refId, state, fields?, cc2? | callback?}` (an [Update Notification](samsung.md#update-and-cancel-notifications), routed with `cc2` on the public domain or the private `callback` domain), `cancel` → `{cardId, cardType, entries, cc2? | callback?}`, `send_notification` → `{cardId, templateId, refIds, variables, cc2? | callback?}`, `add_card_for_user` → `{cardId, cardData, account}` and `update_card_for_user` → `{cardId, cardData}`. Operations queued with the old payloads (`card`, or `eventId` / `type`) are recorded as failures.

`dispatchBulkPush()`, `dispatchBulkCancel()`, `dispatchBulkSendNotification()` and `dispatchBulkUpdateCardForUser()` throw an `\InvalidArgumentException` implementing `WalletKitException`, and queue nothing, when a required key is missing, `entries` / `refIds` is empty, `cardType` is unknown, neither `cc2` nor `callback` is given (`InvalidPendingOperationException`), `cc2` is not a two-letter code (`InvalidSamsungServerEndpointException`), or the `callback` host is not in `samsung.callback.allowedHosts` (`InvalidSamsungCallbackUrlException`).

`dispatchBulkAddCardForUser()` normalizes a [`Card`](../src/Pass/Samsung/Model/Card.php) `cardData` with the bundle serializer, drops the `null` values of every `cardData`, then checks that the card has `type`, `subType` and a non-empty `data` list whose entries have `refId`, `createdAt`, `updatedAt`, `language` and `attributes`. A missing `cardId` or key throws an [`InvalidPayloadException`](../src/Exception/InvalidPayloadException.php) (an `\InvalidArgumentException` implementing `WalletKitException`) and queues nothing.

> **Behaviour change:** `dispatchBulkAddCardForUser()` used to queue `cardData` as given, `null` values included, and accepted incomplete cards that Samsung then refused at processing time.

**Empty lists.** Every `dispatchBulk*()` method of `ThrottledGoogleDispatcher` and `ThrottledSamsungDispatcher` called with an empty list queues nothing and dispatches no message (the returned batch group id matches no operation), like the `ThrottledPushDispatcher` methods, which return `0`.

A push `state` must be one Update Notification accepts: `ACTIVE`, `UPDATED`, `EXPIRED`, `REDEEMED`, `HELD`, `DELETED` or `SUSPENDED` (`InvalidSamsungCardStateException` otherwise). `CANCELED` goes through `dispatchBulkCancel()`; `MIGRATED` needs `atwLink` and `oldRefId`, so send it with `SamsungWalletClient::updateNotification()`. `SamsungApiProcessor` applies the same checks to queued operations (a permanent failure, nothing is sent).

**Rate limiting.** Throttling never uses up an attempt, and operations that the platform already accepted are never sent again:

- When APNs answers `429` for one push token, only that operation goes back to the queue.
- When the Google or Samsung API answers `429` (`RateLimitException`), the operation and the rest of the batch, which has not been sent yet, go back to the queue. The operations sent before keep their outcome.

They are retried after the platform's `Retry-After` when given, otherwise after the batch interval.

Source: [`ThrottledSamsungDispatcher`](../src/Bundle/Samsung/ThrottledSamsungDispatcher.php)

### Failure handling

Each operation is accounted individually: successes are removed, failures go back to pending with their error until the attempts cap (5) marks them failed. A non-2xx Google or Samsung response is recorded as a **failure** (`ApiResponseException`).

**Permanent failures** are marked failed at once, without using up the other attempts, because retrying them can never help:

- Google: HTTP `400` and `404`, and `409` on `create_class` / `create_object` (the resource already exists);
- Samsung: HTTP `400` and `404`;
- Apple: APNs `400` with the reason `BadDeviceToken` or `DeviceTokenNotForTopic` (and a malformed queued token, which [`ApplePushNotifier`](../src/Api/Apple/ApplePushNotifier.php) answers `BadDeviceToken` without sending it): the registrations of that token for the pass type are [disabled](#disabled-registrations) (kept, no longer pushed, restorable);
- corrupt payloads on both: unknown operation type, missing or invalid keys, values the serializer can't read.

`401`, `403`, `5xx` and transport errors stay retryable: fixing credentials or waiting for the platform lets them through. A custom processor reports a permanent failure with `ProcessResult::addFailure($operation, $error, permanent: true)`, or throws [`PermanentOperationFailureException`](../src/Exception/Api/PermanentOperationFailureException.php) to fail its whole batch at once.

**Platform without a processor.** When a processing message arrives for a platform no processor is registered for (the platform was removed from the configuration), its batch group is marked failed with the error `No processor is registered for platform "…"`, so it shows up in [`wallet-kit:pending-operations:list`](#failed-operations). When a processor exists but can't be built (an unreadable key, for example), nothing is claimed and the group is tried again 5 minutes later (or after the batch interval when longer): fixing the configuration loses nothing.

> **Behaviour change:** single Google operations (`create_class`, `update_object`…) and all Samsung operations used to be recorded as successes whatever the HTTP status. Refused calls are now retried and eventually marked failed.

No claimed operation is left in `processing`:

- operations sharing an Apple push token are pushed once and share the outcome;
- when a processor throws unexpectedly (for example the APNs provider token can't be minted), the whole batch counts as a failed attempt and the batch group keeps being processed;
- an operation a processor reports no outcome for is recorded as failed ("Not accounted for by processor").

### Recovery

When a worker crashes mid-batch, or a processing message is lost, its operations stay `processing` (or `pending`) with no message left to drive them. Run the recovery command periodically:

```bash
php bin/console wallet-kit:pending-operations:recover               # operations "processing" for more than 10 minutes
php bin/console wallet-kit:pending-operations:recover --older-than=30
php bin/console wallet-kit:pending-operations:recover --dry-run     # lists the pending batch groups, changes nothing
```

It puts the stale `processing` operations back to `pending` (the interrupted attempt stays counted), then dispatches one `ProcessPendingOperationsMessage` per batch group that still has pending operations **and no active processing loop** (see [Processing loops](#processing-loops)). Running it while a group is being processed dispatches nothing for that group, so running it often never speeds a group up beyond its batch size per interval.

Batch groups of a platform with no processor are **skipped** and reported with a warning, not dispatched: a temporary configuration gap does not fail them. Add `--fail-unconfigured` to mark them failed instead, then list, retry or purge them below.

Schedule it with cron, or with the Symfony Scheduler:

```php
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\RecurringMessage;

RecurringMessage::every('10 minutes', new RunCommandMessage('wallet-kit:pending-operations:recover'));
```

The command is registered only when `symfony/console` is installed. Choose an `--older-than` longer than your longest batch.

### Failed operations

Operations that end up `failed` (attempts exhausted, permanent error, no processor) stay in the table with their last error until you retry or purge them:

```bash
# List them: id, platform, batch group, operation type, attempts, creation date and last error
php bin/console wallet-kit:pending-operations:list
php bin/console wallet-kit:pending-operations:list --platform=google --batch-group=<id> --limit=100 --offset=100

# Put them back to "pending" (attempts reset, error cleared) and dispatch their batch groups
php bin/console wallet-kit:pending-operations:retry --platform=google
php bin/console wallet-kit:pending-operations:retry --id=42 --id=43

# Delete them for good (asks for confirmation unless --force or --no-interaction)
php bin/console wallet-kit:pending-operations:purge --older-than=30   # created more than 30 days ago
php bin/console wallet-kit:pending-operations:purge --batch-group=<id> --dry-run
```

`--platform`, `--batch-group`, `--id` (repeatable) and `--older-than` (days, purge only) combine. `retry` refuses a platform with no processor, and without `--platform` it only retries the platforms that have one. A batch group whose processing loop is still running gets its operations back without a new message: the loop picks them up.

### Processing loops

Each batch group is processed by one **loop**: the handler claims up to `batchSize` operations, processes them, and re-dispatches itself with a delay of `batchInterval` while operations remain. To keep a single loop per group, the handler holds a **loop lease** on the group, a row of the `wallet_kit_pending_operation_loop_lease` table ([`PendingOperationLoopLease`](../src/Bundle/Entity/PendingOperationLoopLease.php)):

- a message that does not carry the token of the loop holding the lease (from a dispatcher, the recover or retry command, or a duplicate) stops at once, without claiming anything, while the lease is valid;
- the loop extends the lease on every turn, until its next turn plus 3 batch intervals (a longer delay after a rate limit or an unavailable processor extends it accordingly);
- the lease is released when the group is drained. A loop that stopped (crashed worker, lost message) lets its lease expire: the recover command then starts a new loop, and the old one, should its message come back, stops at its next turn.

The recover and retry commands only dispatch the groups without a valid lease (`findPendingBatchGroups(onlyWithoutActiveLoop: true)`).

> **Upgrading:** the loop lease needs a new table. With the [Doctrine mapping](#doctrine-mapping) of the bundle's entity directory, `doctrine:migrations:diff` generates it; otherwise create it by hand:
>
> ```sql
> -- PostgreSQL
> CREATE TABLE wallet_kit_pending_operation_loop_lease (batch_group_id VARCHAR(255) NOT NULL, lease_token VARCHAR(64) NOT NULL, lease_until TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, PRIMARY KEY (batch_group_id));
> -- MySQL / MariaDB / SQLite
> CREATE TABLE wallet_kit_pending_operation_loop_lease (batch_group_id VARCHAR(255) NOT NULL, lease_token VARCHAR(64) NOT NULL, lease_until DATETIME NOT NULL, PRIMARY KEY (batch_group_id));
> ```
>
> Messages queued before the upgrade carry no token: each starts a loop only if no other holds the lease, so the chains that piled up before collapse into one per group.

### Database locking

Workers claim operations with `SELECT … FOR UPDATE SKIP LOCKED` on PostgreSQL, MySQL 8.0+ and MariaDB 10.6+. On older MySQL and MariaDB servers, which don't support `SKIP LOCKED`, they use `FOR UPDATE`, so concurrent workers of the same batch group wait for each other instead of skipping rows. SQLite relies on its serialized write transactions. Configure the server version (`serverVersion` in the DSN) so Doctrine picks the right platform.

### Messenger transport setup

Route the `ProcessPendingOperationsMessage` to an **async** transport:

> **Warning:** if the message is routed to a synchronous (or default) transport,
> the `DelayStamp`s are ignored and batches drain in-process in a tight loop —
> the throttling intervals become no-ops. Always route this message async.

```yaml
# config/packages/messenger.yaml
framework:
    messenger:
        transports:
            wallet_kit: '%env(MESSENGER_TRANSPORT_DSN)%'
        routing:
            Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage: wallet_kit
```

Run the consumer:

```bash
php bin/console messenger:consume wallet_kit
```

The handler ([`ProcessPendingOperationsHandler`](../src/Bundle/Messenger/ProcessPendingOperationsHandler.php)) fetches pending operations from the database in batches, processes them via the appropriate platform processor, and re-dispatches itself with a delay if more operations remain, one loop per batch group (see [Processing loops](#processing-loops)).

---

## Issuance helpers

[`IssuanceHelper`](../src/Api/IssuanceHelper.php) generates "Add to Wallet" URLs for each platform. The bundle always registers it as `wallet_kit.issuance_helper` (inject `IssuanceHelper`); the Google save link generator is injected when the `google` node is configured.

```php
use Jolicode\WalletKit\Api\IssuanceHelper;
use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;

// $helper is the injected IssuanceHelper (standalone: new IssuanceHelper($googleSaveLinkGenerator))

// Apple: pass through your own .pkpass download URL
$appleUrl = $helper->appleAddToWalletUrl('https://example.com/passes/download/abc123');

// Google: generates a JWT-based save link (class + object)
$googleUrl = $helper->googleAddToWalletUrl($googleWalletPair);

// Samsung "Data Transmit Link": card data in a short-lived "cdata" token (~30 s) — build it on click
// ($tokenizer is the injected SamsungCardTokenizer, service wallet_kit.samsung.card_tokenizer)
$cdata = $tokenizer->tokenize('CARD', $serializer->normalize($samsungCard)); // already the {"card": …} envelope
$samsungUrl = $helper->samsungAddToWalletUrl($cardTemplateId, $cdata);

// Samsung "Data Fetch Link": Samsung Wallet fetches the card from the bundle's Get Card Data
// endpoint (implement SamsungCardDataProviderInterface)
$samsungUrl = $helper->samsungDataFetchUrl($cardTemplateId, $refId, $samsungCredentials->certificateId);
```

For object-only, ID-only or multi-pass Google links, see [Google save links](google.md#save-links); for the Samsung link types, see [Add to Samsung Wallet links](samsung.md#add-to-samsung-wallet-links).

---

## Custom repository implementations

To replace the default Doctrine implementations, implement the interface and register your service:

```php
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Bundle\Repository\RegistrationResult;

final class RedisPassRegistrationRepository implements PassRegistrationRepositoryInterface
{
    public function register(string $deviceId, string $passTypeId, string $serialNumber, string $pushToken): RegistrationResult
    {
        $existingToken = /* look up the current registration's push token, or null */;

        if (null === $existingToken) {
            // store the new registration
            return RegistrationResult::created();
        }

        if ($existingToken !== $pushToken) {
            // update the push token in place
            return RegistrationResult::rotated($existingToken);
        }

        return RegistrationResult::unchanged();
    }

    public function unregister(string $deviceId, string $passTypeId, string $serialNumber): bool
    {
        // Return true only when a registration was actually removed:
        // AppleRegistrationHandlerInterface::onDeviceUnregistered() fires only then.
    }

    public function findPushTokens(string $passTypeId, string $serialNumber): array
    {
        // ...
    }

    public function findSerialNumbers(string $deviceId, string $passTypeId): array
    {
        // ...
    }

    public function unregisterInactivePushToken(string $pushToken, string $passTypeId, \DateTimeImmutable $inactiveSince): int
    {
        // Called on an APNs 410. Remove only the registrations of this token for
        // this pass type (the APNs topic) registered — or whose token was last
        // rotated — before $inactiveSince, and return how many were removed.
        // $inactiveSince is the UTC timestamp of the 410: compare it with
        // registration dates in the same timezone.
    }
}
```

Register it as the interface:

```php
$services->set(PassRegistrationRepositoryInterface::class, RedisPassRegistrationRepository::class)
    ->args([/* ... */]);
```

To disable registrations instead of leaving them alone when APNs rejects their token for good (`BadDeviceToken`, `DeviceTokenNotForTopic`), also implement [`DisabledRegistrationRepositoryInterface`](../src/Bundle/Repository/DisabledRegistrationRepositoryInterface.php) (`disablePushToken()`, `countDisabled()`, `restoreDisabled()`), and leave disabled registrations out of the push token lookups. Without it, those operations fail permanently and the registrations are kept as they are; `wallet-kit:registrations:restore` then fails.

To push several serial numbers in one query, or a whole pass type, also implement [`PushTokenLookupRepositoryInterface`](../src/Bundle/Repository/PushTokenLookupRepositoryInterface.php) on the same class. It has two methods: `findPushTokensForSerialNumbers()` returns the distinct tokens, and `iteratePushTokensForPassType()` yields the distinct tokens in chunks. See [Dispatchers](#dispatchers).

The same applies to [`PendingOperationRepositoryInterface`](../src/Bundle/Repository/PendingOperationRepositoryInterface.php) if you want to replace the default [`DoctrinePendingOperationRepository`](../src/Bundle/Repository/DoctrinePendingOperationRepository.php). Besides the queue methods (`enqueue`, `dequeue`, `markSuccess`, `markFailed`, `release`, `resetStaleProcessing`, `countPending`, `findPendingBatchGroups`), it needs:

- `acquireLoopLease()` and `releaseLoopLease()`, and the `$onlyWithoutActiveLoop` argument of `findPendingBatchGroups()`, for the [processing loops](#processing-loops): `acquireLoopLease($batchGroupId, $token, $until)` must atomically succeed when the group has no lease, an expired one, or one held by `$token`, and fail otherwise;
- `failPendingBatchGroup()`: fails the `pending` and `processing` operations of a batch group (platform without a processor);
- `findFailed()`, `countFailed()`, `retryFailed()` and `purgeFailed()`, used by the [failed operations](#failed-operations) commands.

`enqueue()` must write only the operations it is given. The Doctrine implementation inserts them with DBAL and sets their `id` (generated beforehand when the entity's id generator is not post-insert, such as a `SEQUENCE` on PostgreSQL or Oracle; read back with `lastInsertId()` for identity / auto-increment columns); it no longer calls `EntityManager::flush()`, so the application's pending changes are not written as a side effect.

> **Behaviour change:** `PendingOperationRepositoryInterface` has two more methods, `acquireLoopLease()` and `releaseLoopLease()`, and `findPendingBatchGroups()` takes an `$onlyWithoutActiveLoop` argument.

> **Behaviour change:** `PendingOperationRepositoryInterface` has five new methods, and the operations passed to `DoctrinePendingOperationRepository::enqueue()` are no longer managed by the entity manager.

---

## Full example

A Symfony controller that issues passes for all three platforms and handles throttled updates:

```php
<?php

declare(strict_types=1);

namespace App\Controller;

use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Bundle\Google\ThrottledGoogleDispatcher;
use Jolicode\WalletKit\Bundle\Push\ThrottledPushDispatcher;
use Jolicode\WalletKit\Bundle\Samsung\ThrottledSamsungDispatcher;
use Jolicode\WalletKit\Bundle\WalletContextFactory;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

final class WalletController
{
    public function __construct(
        private readonly WalletContextFactory $contextFactory,
        private readonly ApplePassPackager $applePackager,
        private readonly GoogleSaveLinkGenerator $googleSaveLink,
        private readonly SamsungWalletClient $samsungClient,
        private readonly ThrottledPushDispatcher $pushDispatcher,
        private readonly ThrottledGoogleDispatcher $googleDispatcher,
        private readonly ThrottledSamsungDispatcher $samsungDispatcher,
    ) {
    }

    public function issueOffer(string $userId): JsonResponse
    {
        $context = $this->contextFactory->createContext()
            ->withApple(null, null, 'offer-' . $userId, 'Example Shop', '10% off next order')
            ->withGoogle('3388000000012345.offer_class', '3388000000012345.offer_' . $userId)
            ->withSamsung('offer-' . $userId);

        $built = WalletPass::offer(
            $context,
            title: '10% off next order',
            provider: 'Example Shop',
            redemptionChannel: RedemptionChannelEnum::BOTH,
        )
            ->withBackgroundColor(Color::fromRgbString('rgb(30, 60, 90)'))
            // ... add fields, images, etc.
            ->build()
        ;

        // Apple: package and return a download URL
        $pkpass = $this->applePackager->package($built->apple(), [
            'icon.png' => '/path/to/icon.png',
        ]);
        // Store $pkpass and generate a download URL...

        // Google: generate a save link
        $googleUrl = $this->googleSaveLink->generateSaveLink($built->google());

        // Samsung: link to the "Add to Samsung Wallet" page with an encrypted card
        // data token (see docs/samsung.md); templates are managed separately
        // through $this->samsungClient->createCardTemplate().

        return new JsonResponse([
            'google_save_url' => $googleUrl,
        ]);
    }

    public function updateAllPasses(string $passTypeId, string $serialNumber): Response
    {
        // Apple: notify all registered devices to re-download the pass
        $this->pushDispatcher->dispatchUpdateNotifications($passTypeId, $serialNumber);

        return new Response('', Response::HTTP_ACCEPTED);
    }
}
```
