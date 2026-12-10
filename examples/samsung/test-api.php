<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Symfony\Component\HttpClient\HttpClient;

require __DIR__ . '/vendor/autoload.php';

(new Symfony\Component\Dotenv\Dotenv())->loadEnv(__DIR__ . '/.env');

$partnerId = $_ENV['SAMSUNG_PARTNER_ID'] ?? throw new RuntimeException('Missing SAMSUNG_PARTNER_ID in .env');
$privateKeyPath = $_ENV['SAMSUNG_PRIVATE_KEY_PATH'] ?? throw new RuntimeException('Missing SAMSUNG_PRIVATE_KEY_PATH in .env');
$certificateId = $_ENV['SAMSUNG_CERTIFICATE_ID'] ?? throw new RuntimeException('Missing SAMSUNG_CERTIFICATE_ID in .env');
$publicKeyPath = $_ENV['SAMSUNG_PUBLIC_KEY_PATH'] ?? throw new RuntimeException('Missing SAMSUNG_PUBLIC_KEY_PATH in .env (Samsung certificate, encrypts the ctemplate token)');
$regionName = $_ENV['SAMSUNG_REGION'] ?? 'EU';
$countryCode = $_ENV['SAMSUNG_COUNTRY_CODE'] ?? 'FR';

foreach ([$privateKeyPath, $publicKeyPath] as $path) {
    if (!is_file($path)) {
        throw new RuntimeException(sprintf('Key file not found at "%s".', $path));
    }
}

$region = SamsungRegionEnum::tryFrom(strtolower($regionName)) ?? SamsungRegionEnum::EU;

// === API client ===
$credentials = new SamsungCredentials(
    partnerId: $partnerId,
    privateKeyPath: $privateKeyPath,
    certificateId: $certificateId,
    publicKeyPath: $publicKeyPath,
    region: $region,
);
$client = new SamsungWalletClient(
    HttpClient::create(),
    WalletSerializerFactory::create(),
    new SamsungRequestAuthenticator($credentials),
    $credentials,
);

// === Card template ===
$template = new CardTemplate(
    templateRefId: (string) random_int(10 ** 17, \PHP_INT_MAX),
    title: 'WalletKit test coupon',
    countryCode: $countryCode,
    cardType: CardTypeEnum::COUPON,
    subType: CardSubTypeEnum::OTHERS,
);

echo "→ Creating Samsung card template...\n";

$response = $client->createCardTemplate($template);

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

echo "✓ Card template created (cardId: {$cardId}).\n\n";
echo "   SAMSUNG_CARD_ID={$cardId}\n";
echo "   (copy this into your .env.local to use test-push.php)\n";
