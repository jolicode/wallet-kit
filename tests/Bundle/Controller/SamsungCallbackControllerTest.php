<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Controller\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Bundle\Controller\Samsung\SamsungCallbackController;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCallbackHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCardDataProviderInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungNotificationVerifier;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Tests\Bundle\Samsung\SamsungJwsSigner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class SamsungCallbackControllerTest extends TestCase
{
    private static ?SamsungJwsSigner $signer = null;
    private SpySamsungCallbackHandler $handler;
    private StubSamsungCardDataProvider $provider;
    private SamsungCallbackController $controller;

    protected function setUp(): void
    {
        self::$signer ??= new SamsungJwsSigner();
        $this->handler = new SpySamsungCallbackHandler();
        $this->provider = new StubSamsungCardDataProvider();

        $partnerKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($partnerKey, $partnerPem);
        $partnerKeyPath = sys_get_temp_dir() . '/samsung-partner-' . bin2hex(random_bytes(4)) . '.pem';
        file_put_contents($partnerKeyPath, $partnerPem);

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(['card' => ['type' => 'generic']]);

        $this->controller = new SamsungCallbackController(
            new SamsungNotificationVerifier(self::$signer->certificatePath, SamsungJwsSigner::PARTNER_ID, SamsungJwsSigner::CERTIFICATE_ID),
            $this->handler,
            $this->provider,
            new SamsungCardTokenizer(new SamsungCredentials(
                SamsungJwsSigner::PARTNER_ID,
                $partnerKeyPath,
                SamsungJwsSigner::CERTIFICATE_ID,
                null,
                SamsungRegionEnum::EU,
            )),
            $normalizer,
        );
    }

    private static function request(string $method, string $uri, string $signedPath, ?string $content = null): Request
    {
        return Request::create($uri, $method, server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . self::$signer->token($method, $signedPath),
        ], content: $content);
    }

    public function testCardStateDispatchesToHandler(): void
    {
        $request = self::request(
            'POST',
            '/wallet-kit/samsung/cards/card-1/ref-1?cc2=FR&event=ADDED',
            '/cards/card-1/ref-1?cc2=FR&event=ADDED',
            '{"callback": "https://us-tsapi.walletsvc.samsung.com"}',
        );

        $response = $this->controller->handleCardState($request, 'card-1', 'ref-1');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['card-1', 'ref-1', 'ADDED', 'FR', 'https://us-tsapi.walletsvc.samsung.com']], $this->handler->calls);
    }

    public function testCardStateWithoutBodyHasNullCallback(): void
    {
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=DELETED', '/cards/card-1/ref-1?cc2=FR&event=DELETED');

        self::assertSame(200, $this->controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([['card-1', 'ref-1', 'DELETED', 'FR', null]], $this->handler->calls);
    }

    public function testCardStateMissingCc2OrEventReturns400(): void
    {
        foreach (['?event=ADDED', '?cc2=FR', ''] as $query) {
            $request = self::request('POST', '/x/cards/card-1/ref-1' . $query, '/cards/card-1/ref-1' . $query);

            self::assertSame(400, $this->controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode(), $query);
        }

        self::assertSame([], $this->handler->calls);
    }

    public function testCardStateNonObjectBodyReturns400(): void
    {
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED', '/cards/card-1/ref-1?cc2=FR&event=ADDED', '"x"');

        self::assertSame(400, $this->controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([], $this->handler->calls);
    }

    public function testCardStateWithTokenForAnotherCardReturns401(): void
    {
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED', '/cards/card-1/ref-2?cc2=FR&event=ADDED');

        self::assertSame(401, $this->controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([], $this->handler->calls);
    }

    public function testGetCardDataReturnsCdata(): void
    {
        $this->provider->card = new Card(CardTypeEnum::GENERIC, CardSubTypeEnum::OTHERS, []);

        $request = self::request('GET', '/x/cards/card-1/ref-1?fields=title,logo', '/cards/card-1/ref-1?fields=title,logo');
        $response = $this->controller->getCardData($request, 'card-1', 'ref-1');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['card-1', 'ref-1', ['title', 'logo']]], $this->provider->calls);

        $cdata = json_decode($response->getContent() ?: '', true)['cdata'];
        [$header, $payload] = explode('.', $cdata);
        self::assertSame('CARD', json_decode(Jwt::base64UrlDecode($header), true)['cty']);
        self::assertSame(['card' => ['type' => 'generic']], json_decode(Jwt::base64UrlDecode($payload), true));
    }

    public function testGetCardDataUnknownCardReturns204(): void
    {
        $request = self::request('GET', '/x/cards/card-1/ref-404', '/cards/card-1/ref-404');

        self::assertSame(204, $this->controller->getCardData($request, 'card-1', 'ref-404')->getStatusCode());
        self::assertSame([['card-1', 'ref-404', []]], $this->provider->calls);
    }

    public function testGetCardDataWithBadSignatureReturns401(): void
    {
        $request = self::request('POST', '/x/cards/card-1/ref-1', '/cards/card-1/ref-1');

        self::assertSame(401, $this->controller->getCardData($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([], $this->provider->calls);
    }
}

/**
 * @internal
 */
final class SpySamsungCallbackHandler implements SamsungCallbackHandlerInterface
{
    /** @var list<array{string, string, string, string, string|null}> */
    public array $calls = [];

    public function onCardStateChanged(string $cardId, string $refId, string $event, string $countryCode, ?string $callbackUrl): void
    {
        $this->calls[] = [$cardId, $refId, $event, $countryCode, $callbackUrl];
    }
}

/**
 * @internal
 */
final class StubSamsungCardDataProvider implements SamsungCardDataProviderInterface
{
    public ?Card $card = null;

    /** @var list<array{string, string, list<string>}> */
    public array $calls = [];

    public function getCardData(string $cardId, string $refId, array $fields): ?Card
    {
        $this->calls[] = [$cardId, $refId, $fields];

        return $this->card;
    }
}
