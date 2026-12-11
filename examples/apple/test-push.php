<?php

declare(strict_types=1);

use Jolicode\WalletKit\Api\Apple\ApplePushNotifier;
use Jolicode\WalletKit\Api\Auth\AppleApnsJwtProvider;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Symfony\Component\HttpClient\HttpClient;

require __DIR__ . '/vendor/autoload.php';

(new Symfony\Component\Dotenv\Dotenv())->loadEnv(__DIR__ . '/.env');

$teamId = $_ENV['APPLE_TEAM_IDENTIFIER'] ?? throw new RuntimeException('Missing APPLE_TEAM_IDENTIFIER in .env');
$passTypeId = $_ENV['APPLE_PASS_TYPE_IDENTIFIER'] ?? throw new RuntimeException('Missing APPLE_PASS_TYPE_IDENTIFIER in .env');
$apnsKey = $_ENV['APPLE_APNS_KEY_PATH'] ?? throw new RuntimeException('Missing APPLE_APNS_KEY_PATH in .env');
$apnsKeyId = $_ENV['APPLE_APNS_KEY_ID'] ?? throw new RuntimeException('Missing APPLE_APNS_KEY_ID in .env');
$pushToken = $_ENV['APPLE_PUSH_TOKEN'] ?? throw new RuntimeException('Missing APPLE_PUSH_TOKEN in .env — this comes from your Web Service registration endpoint when a device adds the pass.');

$credentials = new AppleCredentials(
    certificatePath: '', // not needed for APNS
    certificatePassword: '',
    apnsKeyPath: $apnsKey,
    apnsKeyId: $apnsKeyId,
    apnsTeamId: $teamId,
    teamIdentifier: $teamId,
    passTypeIdentifier: $passTypeId,
);

// Pass update pushes only work in the production APNs environment.
// Without a .p8 key, push with the pass type certificate instead:
// new AppleApnsCertificateAuthenticator(new AppleCredentials('/path/to/pass.p12', 'password'))
$notifier = new ApplePushNotifier(
    httpClient: HttpClient::create(),
    authenticator: new AppleApnsJwtProvider($credentials),
);

echo '→ Sending APNS update notification to token ' . substr($pushToken, 0, 12) . "...\n";

$response = $notifier->sendUpdateNotification($pushToken, $passTypeId);

if ($response->isSuccessful()) {
    echo "✓ APNS accepted the notification (HTTP {$response->getStatusCode()}).\n";
    echo "  The device will call back to your Web Service GET /v1/passes/{passTypeId}/{serial} for the updated .pkpass.\n";
} else {
    echo "✗ APNS rejected the notification (HTTP {$response->getStatusCode()}): {$response->getErrorReason()}\n";
    exit(1);
}
