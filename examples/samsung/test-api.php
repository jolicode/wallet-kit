<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\SamsungJwtAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\IssuanceHelper;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Offer\RedemptionChannelEnum;
use Symfony\Component\HttpClient\HttpClient;

require __DIR__ . '/vendor/autoload.php';

(new Symfony\Component\Dotenv\Dotenv())->loadEnv(__DIR__ . '/.env');

$partnerId = $_ENV['SAMSUNG_PARTNER_ID'] ?? throw new RuntimeException('Missing SAMSUNG_PARTNER_ID in .env');
$privateKeyPath = $_ENV['SAMSUNG_PRIVATE_KEY_PATH'] ?? throw new RuntimeException('Missing SAMSUNG_PRIVATE_KEY_PATH in .env');
$certificateId = $_ENV['SAMSUNG_CERTIFICATE_ID'] ?? throw new RuntimeException('Missing SAMSUNG_CERTIFICATE_ID in .env');
$regionName = $_ENV['SAMSUNG_REGION'] ?? 'EU';

if (!is_file($privateKeyPath)) {
    throw new RuntimeException(sprintf('Private key not found at "%s".', $privateKeyPath));
}

$region = SamsungRegionEnum::tryFrom(strtolower($regionName)) ?? SamsungRegionEnum::EU;

$refId = 'samsung-offer-' . date('Ymd-His');

// === Build the pass ===
$context = (new WalletPlatformContext())
    ->withSamsung(
        refId: $refId,
        language: 'en',
        appLinkLogo: 'https://www.gstatic.com/images/branding/product/1x/googleg_48dp.png',
        appLinkName: 'WalletKit Test Shop',
        appLinkData: 'https://example.com',
        providerName: 'WalletKit Test Shop',
    );

$built = WalletPass::offer(
    $context,
    title: '15% off spring sale',
    provider: 'WalletKit Test Shop',
    redemptionChannel: RedemptionChannelEnum::BOTH,
)
    ->withBackgroundColor(Color::fromRgbString('rgb(200, 50, 80)'))
    ->withGoogleValidityWindow(date('c'), date('c', strtotime('+30 days'))) // Samsung coupon expiry (required)
    ->withSamsungMainImage('https://www.gstatic.com/images/branding/product/1x/googleg_48dp.png') // Samsung mainImg (required)
    ->build();

// === API client ===
$credentials = new SamsungCredentials(
    partnerId: $partnerId,
    privateKeyPath: $privateKeyPath,
    certificateId: $certificateId,
    region: $region,
);
$serializer = WalletSerializerFactory::create();
$authenticator = new SamsungJwtAuthenticator($credentials);
$client = new SamsungWalletClient(HttpClient::create(), $serializer, $authenticator, $credentials);

echo "→ Creating Samsung card in region {$region->name}...\n";

$response = $client->createCard($built->samsung());

if (!$response->isSuccessful()) {
    echo "✗ API call failed: HTTP {$response->getStatusCode()}\n";
    echo "  Body: {$response->getRawBody()}\n";
    exit(1);
}

$cardId = $response->getData()['cardId'] ?? null;

if (!is_string($cardId) || '' === $cardId) {
    echo "✗ API returned HTTP {$response->getStatusCode()} but no cardId was found in the body:\n";
    echo "  {$response->getRawBody()}\n";
    exit(1);
}

echo "✓ Card created (cardId: {$cardId}).\n\n";
echo "   SAMSUNG_CARD_ID={$cardId}\n";
echo "   (copy this into your .env.local to use test-push.php)\n\n";

// === Add-to-Wallet URL ===
// "Data Fetch Link": carries only the refId; Samsung Wallet then calls your
// "Get Card Data" endpoint to fetch the card. Unlike the "Data Transmit Link"
// (samsungAddToWalletUrl() with a SamsungCardTokenizer "cdata" token), it does
// not expire after ~30 seconds, so it survives a QR code or an email.
$helper = new IssuanceHelper();
$url = $helper->samsungDataFetchUrl($cardId, $refId, $certificateId);

echo "=== Add-to-Wallet URL ===\n";
echo $url . "\n";
