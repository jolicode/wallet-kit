<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Auth\SamsungRequestAuthenticator;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Api\Samsung\SamsungWalletClient;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Symfony\Component\HttpClient\HttpClient;

require __DIR__ . '/vendor/autoload.php';

(new Symfony\Component\Dotenv\Dotenv())->loadEnv(__DIR__ . '/.env');

$partnerId = $_ENV['SAMSUNG_PARTNER_ID'] ?? throw new RuntimeException('Missing SAMSUNG_PARTNER_ID in .env');
$privateKeyPath = $_ENV['SAMSUNG_PRIVATE_KEY_PATH'] ?? throw new RuntimeException('Missing SAMSUNG_PRIVATE_KEY_PATH in .env');
$certificateId = $_ENV['SAMSUNG_CERTIFICATE_ID'] ?? throw new RuntimeException('Missing SAMSUNG_CERTIFICATE_ID in .env');
$regionName = $_ENV['SAMSUNG_REGION'] ?? 'EU';
$cardId = $_ENV['SAMSUNG_CARD_ID'] ?? throw new RuntimeException('Missing SAMSUNG_CARD_ID in .env (use the value printed by test-api.php)');
$cardType = $_ENV['SAMSUNG_CARD_TYPE'] ?? 'coupon';
$refId = $_ENV['SAMSUNG_REF_ID'] ?? throw new RuntimeException('Missing SAMSUNG_REF_ID in .env (the refId of a card a user added)');
// cc2 from the "Send Card State" callback (public domain routing).
$cc2 = $_ENV['SAMSUNG_CC2'] ?? throw new RuntimeException('Missing SAMSUNG_CC2 in .env (the cc2 from the Send Card State callback)');

$region = SamsungRegionEnum::tryFrom(strtolower($regionName)) ?? SamsungRegionEnum::EU;

$credentials = new SamsungCredentials(
    partnerId: $partnerId,
    privateKeyPath: $privateKeyPath,
    certificateId: $certificateId,
    region: $region,
);
$client = new SamsungWalletClient(
    HttpClient::create(),
    WalletSerializerFactory::create(),
    new SamsungRequestAuthenticator($credentials),
    $credentials,
);

echo "→ Sending Samsung Wallet update notification for card {$cardId} / refId {$refId}...\n";

$response = $client->updateNotification(
    SamsungServerEndpoint::publicDomain($cc2),
    $cardId,
    CardTypeEnum::from($cardType),
    [['refId' => $refId, 'state' => 'UPDATED']],
);

if ($response->isSuccessful()) {
    echo "✓ Update notification accepted (HTTP {$response->getStatusCode()}).\n";
    echo "  Samsung Wallet will fetch fresh data from your Get Card Data endpoint.\n";
} else {
    echo "✗ Update notification rejected (HTTP {$response->getStatusCode()}):\n";
    echo "  {$response->getRawBody()}\n";
    exit(1);
}
