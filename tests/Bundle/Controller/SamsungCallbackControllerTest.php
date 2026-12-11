<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Controller\Samsung;

use Jolicode\WalletKit\Api\Auth\Jwt;
use Jolicode\WalletKit\Api\Credentials\SamsungCredentials;
use Jolicode\WalletKit\Api\Samsung\SamsungCardTokenizer;
use Jolicode\WalletKit\Api\Samsung\SamsungRegionEnum;
use Jolicode\WalletKit\Bundle\Controller\Samsung\SamsungCallbackController;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionRequest;
use Jolicode\WalletKit\Bundle\Samsung\SamsungActionResult;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCallbackHandlerInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungCardDataProviderInterface;
use Jolicode\WalletKit\Bundle\Samsung\SamsungNotificationVerifier;
use Jolicode\WalletKit\Bundle\Samsung\SamsungRequestIdStore;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Tests\Bundle\Samsung\SamsungJwsSigner;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class SamsungCallbackControllerTest extends TestCase
{
    private const NORMALIZED_CARD = ['card' => ['type' => 'generic', 'data' => [['refId' => 'ref-1'], ['refId' => 'ref-2', 'state' => 'EXPIRED']]]];
    // A missing data[].state defaults to ACTIVE; a state set by the provider is kept.
    private const EXPECTED_CARD = ['card' => ['type' => 'generic', 'data' => [['refId' => 'ref-1', 'state' => 'ACTIVE'], ['refId' => 'ref-2', 'state' => 'EXPIRED']]]];
    private const ACTION_URI = '/x/cards/card-1/ref-1/requestAction';
    private const ACTION_BODY = '{"actionType":"GET_REFUND_FEE","actionPayload":{"actionDetails":{"timestamp":1765400000000,"event":"REFUND","reason":"USER","level":"CARD","source":"WALLET","actionInstanceId":"inst-1"},"ticketCount":2}}';

    private static ?SamsungJwsSigner $signer = null;
    private static ?string $partnerKeyPath = null;
    private SpySamsungCallbackHandler $handler;
    private StubSamsungCardDataProvider $provider;
    private NormalizerInterface $normalizer;
    private SamsungCallbackController $controller;

    protected function setUp(): void
    {
        self::$signer ??= new SamsungJwsSigner();
        $this->handler = new SpySamsungCallbackHandler();
        $this->provider = new StubSamsungCardDataProvider();

        if (null === self::$partnerKeyPath) {
            $partnerKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($partnerKey, $partnerPem);
            self::$partnerKeyPath = sys_get_temp_dir() . '/samsung-partner-' . bin2hex(random_bytes(4)) . '.pem';
            file_put_contents(self::$partnerKeyPath, $partnerPem);
        }

        $normalizer = $this->createStub(NormalizerInterface::class);
        $normalizer->method('normalize')->willReturn(self::NORMALIZED_CARD);
        $this->normalizer = $normalizer;

        $this->controller = $this->controller();
    }

    private function controller(
        bool $acceptRelativePath = false,
        ?SamsungRequestIdStore $requestIdStore = null,
        string $cardDataFormat = 'auto',
        bool $tokenizerCanEncrypt = true,
        ?SamsungActionHandlerInterface $actionHandler = null,
    ): SamsungCallbackController {
        return new SamsungCallbackController(
            new SamsungNotificationVerifier(self::$signer->certificatePath, SamsungJwsSigner::PARTNER_ID, acceptRelativePath: $acceptRelativePath),
            $this->handler,
            $this->provider,
            new SamsungCardTokenizer(new SamsungCredentials(
                SamsungJwsSigner::PARTNER_ID,
                self::$partnerKeyPath,
                SamsungJwsSigner::CERTIFICATE_ID,
                $tokenizerCanEncrypt ? self::$signer->certificatePath : null,
                SamsungRegionEnum::EU,
            )),
            $this->normalizer,
            $requestIdStore,
            $cardDataFormat,
            actionHandler: $actionHandler,
        );
    }

    /**
     * @param array<string, string> $server
     */
    private static function request(string $method, string $uri, ?string $content = null, array $server = []): Request
    {
        return Request::create($uri, $method, server: $server + self::$signer->server($method, $uri), content: $content);
    }

    public function testCardStateDispatchesToHandler(): void
    {
        $request = self::request(
            'POST',
            '/wallet-kit/samsung/cards/card-1/ref-1?cc2=FR&event=ADDED',
            '{"callback": "https://us-tsapi.walletsvc.samsung.com"}',
        );

        $response = $this->controller->handleCardState($request, 'card-1', 'ref-1');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['card-1', 'ref-1', 'ADDED', 'FR', 'https://us-tsapi.walletsvc.samsung.com']], $this->handler->calls);
    }

    public function testCardStateWithoutBodyHasNullCallback(): void
    {
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=DELETED');

        self::assertSame(200, $this->controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([['card-1', 'ref-1', 'DELETED', 'FR', null]], $this->handler->calls);
    }

    public function testCardStateMissingCc2OrEventReturns400(): void
    {
        foreach (['?event=ADDED', '?cc2=FR', ''] as $query) {
            $request = self::request('POST', '/x/cards/card-1/ref-1' . $query);

            self::assertSame(400, $this->controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode(), $query);
        }

        self::assertSame([], $this->handler->calls);
    }

    public function testCardStateNonObjectBodyReturns400(): void
    {
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED', '"x"');

        self::assertSame(400, $this->controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([], $this->handler->calls);
    }

    public function testCardStateWithTokenForAnotherCardReturns401(): void
    {
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED', server: self::$signer->server('POST', '/x/cards/card-1/ref-2'));

        self::assertSame(401, $this->controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([], $this->handler->calls);
    }

    public function testRelativePathIsAcceptedWhenEnabled(): void
    {
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED', server: self::$signer->server('POST', '/cards/card-1/ref-1?cc2=FR&event=ADDED'));

        self::assertSame(200, $this->controller(acceptRelativePath: true)->handleCardState($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([['card-1', 'ref-1', 'ADDED', 'FR', null]], $this->handler->calls);
    }

    public function testDuplicateCardStateRequestIdIsAcknowledgedOnce(): void
    {
        $controller = $this->controller(requestIdStore: new SamsungRequestIdStore(new ArrayAdapter()));
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED');

        self::assertSame(200, $controller->handleCardState($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame(200, $controller->handleCardState(clone $request, 'card-1', 'ref-1')->getStatusCode());
        self::assertCount(1, $this->handler->calls);
    }

    public function testCardStateWithoutRequestIdIsNotDeduplicated(): void
    {
        $controller = $this->controller(requestIdStore: new SamsungRequestIdStore(new ArrayAdapter()));
        $request = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED');
        $request->headers->remove('x-request-id');

        $controller->handleCardState($request, 'card-1', 'ref-1');
        $controller->handleCardState(clone $request, 'card-1', 'ref-1');

        self::assertCount(2, $this->handler->calls);
    }

    public function testUnverifiedRequestIdIsNotRemembered(): void
    {
        $controller = $this->controller(requestIdStore: new SamsungRequestIdStore(new ArrayAdapter()));
        $valid = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED');
        $forged = self::request('POST', '/x/cards/card-1/ref-1?cc2=FR&event=ADDED', server: [
            'HTTP_AUTHORIZATION' => 'Bearer x.y.z',
            'HTTP_X_REQUEST_ID' => (string) $valid->headers->get('x-request-id'),
        ]);

        self::assertSame(401, $controller->handleCardState($forged, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame(200, $controller->handleCardState($valid, 'card-1', 'ref-1')->getStatusCode());
        self::assertCount(1, $this->handler->calls);
    }

    public function testGetCardDataReturnsCdata(): void
    {
        $this->provider->card = new Card(CardTypeEnum::GENERIC, CardSubTypeEnum::OTHERS, []);

        $request = self::request('GET', '/x/cards/card-1/ref-1?fields=title,logo');
        $response = $this->controller->getCardData($request, 'card-1', 'ref-1');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['card-1', 'ref-1', ['title', 'logo']]], $this->provider->calls);

        $cdata = json_decode($response->getContent() ?: '', true)['cdata'];
        self::assertSame('CARD', json_decode(Jwt::base64UrlDecode(explode('.', $cdata)[0]), true)['cty']);
        self::assertSame(self::EXPECTED_CARD, self::$signer->openCardToken($cdata));
    }

    public function testGetCardDataCardFormatReturnsPlainCard(): void
    {
        $this->provider->card = new Card(CardTypeEnum::GENERIC, CardSubTypeEnum::OTHERS, []);

        $response = $this->controller(cardDataFormat: 'card')->getCardData(self::request('GET', '/x/cards/card-1/ref-1'), 'card-1', 'ref-1');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(self::EXPECTED_CARD, json_decode($response->getContent() ?: '', true));
    }

    public function testGetCardDataAutoWithoutPublicKeyReturnsPlainCard(): void
    {
        $this->provider->card = new Card(CardTypeEnum::GENERIC, CardSubTypeEnum::OTHERS, []);

        $response = $this->controller(tokenizerCanEncrypt: false)->getCardData(self::request('GET', '/x/cards/card-1/ref-1'), 'card-1', 'ref-1');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(self::EXPECTED_CARD, json_decode($response->getContent() ?: '', true));
    }

    public function testDuplicateCardDataRequestIdReturns401(): void
    {
        $this->provider->card = new Card(CardTypeEnum::GENERIC, CardSubTypeEnum::OTHERS, []);
        $controller = $this->controller(requestIdStore: new SamsungRequestIdStore(new ArrayAdapter()), cardDataFormat: 'card');
        $request = self::request('GET', '/x/cards/card-1/ref-1');

        self::assertSame(200, $controller->getCardData($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame(401, $controller->getCardData(clone $request, 'card-1', 'ref-1')->getStatusCode());
        self::assertCount(1, $this->provider->calls);
    }

    public function testGetCardDataUnknownCardReturns204(): void
    {
        $request = self::request('GET', '/x/cards/card-1/ref-404');

        self::assertSame(204, $this->controller->getCardData($request, 'card-1', 'ref-404')->getStatusCode());
        self::assertSame([['card-1', 'ref-404', []]], $this->provider->calls);
    }

    public function testGetCardDataWithBadSignatureReturns401(): void
    {
        $request = self::request('GET', '/x/cards/card-1/ref-1', server: self::$signer->server('POST', '/x/cards/card-1/ref-1'));

        self::assertSame(401, $this->controller->getCardData($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame([], $this->provider->calls);
    }

    public function testRequestActionDispatchesToHandler(): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::ok(['actionDetails' => ['code' => 'SUCCESS', 'message' => 'ok'], 'refundFee' => '1.50']));
        $request = self::request('POST', self::ACTION_URI, self::ACTION_BODY);

        $response = $this->controller(actionHandler: $handler)->requestAction($request, 'card-1', 'ref-1');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'actionType' => 'GET_REFUND_FEE',
            'refId' => 'ref-1',
            'actionPayload' => ['actionDetails' => ['code' => 'SUCCESS', 'message' => 'ok'], 'refundFee' => '1.50'],
        ], json_decode($response->getContent() ?: '', true));

        self::assertCount(1, $handler->requests);
        $received = $handler->requests[0];
        self::assertSame('card-1', $received->cardId);
        self::assertSame('ref-1', $received->refId);
        self::assertSame('GET_REFUND_FEE', $received->actionType);
        self::assertSame(2, $received->actionPayload['ticketCount']);
        self::assertSame('REFUND', $received->actionDetails['event']);
        self::assertSame('inst-1', $received->actionInstanceId);
        self::assertSame($request->headers->get('x-request-id'), $received->requestId);
    }

    public function testRequestActionWithoutHandlerReturns204(): void
    {
        $response = $this->controller->requestAction(self::request('POST', self::ACTION_URI, self::ACTION_BODY), 'card-1', 'ref-1');

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', $response->getContent());
    }

    public function testRequestActionNoContentResultHasEmptyBody(): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::noContent());
        $response = $this->controller(actionHandler: $handler)->requestAction(self::request('POST', self::ACTION_URI, self::ACTION_BODY), 'card-1', 'ref-1');

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('', $response->getContent());
    }

    public function testRequestActionConflictIsPassedThrough(): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::conflict('STATE_CONFLICT', 'Already refunded'));
        $response = $this->controller(actionHandler: $handler)->requestAction(self::request('POST', self::ACTION_URI, self::ACTION_BODY), 'card-1', 'ref-1');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame([
            'actionType' => 'GET_REFUND_FEE',
            'refId' => 'ref-1',
            'actionPayload' => ['actionDetails' => ['code' => 'STATE_CONFLICT', 'message' => 'Already refunded']],
        ], json_decode($response->getContent() ?: '', true));
    }

    public function testRequestActionBadRequestResult(): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::badRequest('INVALID', 'Unknown ticket', ['actionDetails' => ['event' => 'REFUND']]));
        $response = $this->controller(actionHandler: $handler)->requestAction(self::request('POST', self::ACTION_URI, self::ACTION_BODY), 'card-1', 'ref-1');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(
            ['actionDetails' => ['event' => 'REFUND', 'code' => 'INVALID', 'message' => 'Unknown ticket']],
            json_decode($response->getContent() ?: '', true)['actionPayload'],
        );
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function invalidActionBodies(): iterable
    {
        yield 'missing body' => [null];
        yield 'not json' => ['{'];
        yield 'not an object' => ['"x"'];
        yield 'missing actionType' => ['{"actionPayload":{}}'];
        yield 'empty actionType' => ['{"actionType":"","actionPayload":{}}'];
        yield 'non-string actionType' => ['{"actionType":12,"actionPayload":{}}'];
        yield 'too long actionType' => ['{"actionType":"' . str_repeat('A', 33) . '","actionPayload":{}}'];
        yield 'missing actionPayload' => ['{"actionType":"REFUND_CARD"}'];
        yield 'list actionPayload' => ['{"actionType":"REFUND_CARD","actionPayload":[1]}'];
        yield 'scalar actionPayload' => ['{"actionType":"REFUND_CARD","actionPayload":"x"}'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidActionBodies')]
    public function testRequestActionInvalidBodyReturns400(?string $body): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::ok());
        $response = $this->controller(actionHandler: $handler)->requestAction(self::request('POST', self::ACTION_URI, $body), 'card-1', 'ref-1');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $handler->requests);
    }

    public function testRequestActionEmptyPayloadObjectIsAccepted(): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::ok());
        $response = $this->controller(actionHandler: $handler)->requestAction(
            self::request('POST', self::ACTION_URI, '{"actionType":"CHECK_ELIGIBILITY","actionPayload":{}}'),
            'card-1',
            'ref-1',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"actionType":"CHECK_ELIGIBILITY","refId":"ref-1","actionPayload":{}}', $response->getContent());
        self::assertNull($handler->requests[0]->actionInstanceId);
    }

    public function testRequestActionWithBadSignatureReturns401(): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::ok());
        $controller = $this->controller(actionHandler: $handler);

        foreach ([
            'forged' => ['HTTP_AUTHORIZATION' => 'Bearer x.y.z'],
            'card state path' => self::$signer->server('POST', '/x/cards/card-1/ref-1'),
            'other refId path' => self::$signer->server('POST', '/x/cards/card-1/ref-2/requestAction'),
            'other method' => self::$signer->server('GET', self::ACTION_URI),
            'other refId claim' => self::$signer->server('POST', self::ACTION_URI, payloadExtra: ['refId' => 'ref-2']),
        ] as $case => $server) {
            $request = self::request('POST', self::ACTION_URI, self::ACTION_BODY, $server);

            self::assertSame(401, $controller->requestAction($request, 'card-1', 'ref-1')->getStatusCode(), $case);
        }

        self::assertSame([], $handler->requests);
    }

    public function testRequestActionRelativePathIsAcceptedWhenEnabled(): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::ok());
        $request = self::request('POST', self::ACTION_URI, self::ACTION_BODY, self::$signer->server('POST', '/cards/card-1/ref-1/requestAction'));

        self::assertSame(200, $this->controller(acceptRelativePath: true, actionHandler: $handler)->requestAction($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertCount(1, $handler->requests);
    }

    public function testDuplicateRequestActionRequestIdReturns401(): void
    {
        $handler = new StubSamsungActionHandler(SamsungActionResult::ok());
        $controller = $this->controller(requestIdStore: new SamsungRequestIdStore(new ArrayAdapter()), actionHandler: $handler);
        $request = self::request('POST', self::ACTION_URI, self::ACTION_BODY);

        self::assertSame(200, $controller->requestAction($request, 'card-1', 'ref-1')->getStatusCode());
        self::assertSame(401, $controller->requestAction(clone $request, 'card-1', 'ref-1')->getStatusCode());
        self::assertCount(1, $handler->requests);
    }
}

/**
 * @internal
 */
final class StubSamsungActionHandler implements SamsungActionHandlerInterface
{
    /** @var list<SamsungActionRequest> */
    public array $requests = [];

    public function __construct(private readonly SamsungActionResult $result)
    {
    }

    public function handleAction(SamsungActionRequest $request): SamsungActionResult
    {
        $this->requests[] = $request;

        return $this->result;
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
