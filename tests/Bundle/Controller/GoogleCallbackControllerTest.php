<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Controller\Google;

use Jolicode\WalletKit\Bundle\Controller\Google\GoogleCallbackController;
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackHandlerInterface;
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackNonceStore;
use Jolicode\WalletKit\Bundle\Google\GoogleCallbackVerifier;
use Jolicode\WalletKit\Tests\Bundle\Google\GoogleCallbackSigner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;

final class GoogleCallbackControllerTest extends TestCase
{
    private GoogleCallbackSigner $signer;
    private SpyGoogleCallbackHandler $handler;

    protected function setUp(): void
    {
        $this->signer = new GoogleCallbackSigner();
        $this->handler = new SpyGoogleCallbackHandler();
    }

    private function controller(?string $secretToken = null, bool $withVerifier = true): GoogleCallbackController
    {
        return new GoogleCallbackController(
            $this->handler,
            $withVerifier ? new GoogleCallbackVerifier($this->signer, GoogleCallbackSigner::ISSUER_ID) : null,
            new GoogleCallbackNonceStore(new ArrayAdapter()),
            $secretToken,
        );
    }

    private static function post(string $body, string $uri = '/google/callback'): Request
    {
        return Request::create($uri, 'POST', content: $body);
    }

    public function testDispatchesSaveAndDel(): void
    {
        $controller = $this->controller();

        self::assertSame(200, $controller->handleCallback(self::post($this->signer->envelope(['eventType' => 'save'])))->getStatusCode());
        self::assertSame(200, $controller->handleCallback(self::post($this->signer->envelope(['eventType' => 'del'])))->getStatusCode());

        $pair = [GoogleCallbackSigner::ISSUER_ID . '.class', GoogleCallbackSigner::ISSUER_ID . '.object'];
        self::assertSame([['saved', ...$pair], ['deleted', ...$pair]], array_map(
            static fn (array $call): array => \array_slice($call, 0, 3),
            $this->handler->calls,
        ));
    }

    public function testHandlerReceivesNonceAndExpTime(): void
    {
        $expTimeMillis = (int) (microtime(true) * 1000) + 120_000;

        $response = $this->controller()->handleCallback(self::post($this->signer->envelope([
            'eventType' => 'del',
            'nonce' => 'nonce-123',
            'expTimeMillis' => $expTimeMillis,
        ])));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([[
            'deleted',
            GoogleCallbackSigner::ISSUER_ID . '.class',
            GoogleCallbackSigner::ISSUER_ID . '.object',
            'nonce-123',
            $expTimeMillis,
        ]], $this->handler->calls);
    }

    public function testHandlerFailureReleasesNonceSoRetryIsDispatched(): void
    {
        $controller = $this->controller();
        $body = $this->signer->envelope(['nonce' => 'retry-nonce']);
        $this->handler->failuresLeft = 1;

        try {
            $controller->handleCallback(self::post($body));
            self::fail('The handler exception should surface.');
        } catch (\RuntimeException $e) {
            self::assertSame('Handler failure', $e->getMessage());
        }

        self::assertSame([], $this->handler->calls);

        // Google retries with the same nonce: it must be dispatched this time.
        self::assertSame(200, $controller->handleCallback(self::post($body))->getStatusCode());
        self::assertCount(1, $this->handler->calls);

        // Once handled successfully, further deliveries are still deduplicated.
        self::assertSame(200, $controller->handleCallback(self::post($body))->getStatusCode());
        self::assertCount(1, $this->handler->calls);
    }

    public function testDuplicateNonceIsDispatchedOnce(): void
    {
        $controller = $this->controller();
        $body = $this->signer->envelope(['nonce' => 'same-nonce']);

        $first = $controller->handleCallback(self::post($body));
        $duplicate = $controller->handleCallback(self::post($body));

        self::assertSame(200, $first->getStatusCode());
        self::assertSame(200, $duplicate->getStatusCode());
        self::assertCount(1, $this->handler->calls);
    }

    public function testBadSignatureReturns401(): void
    {
        $response = $this->controller()->handleCallback(self::post($this->signer->envelope(options: ['tamper' => true])));

        self::assertSame(401, $response->getStatusCode());
        self::assertSame([], $this->handler->calls);
    }

    #[DataProvider('nonObjectBodies')]
    public function testNonObjectBodyReturns400(string $body): void
    {
        self::assertSame(400, $this->controller()->handleCallback(self::post($body))->getStatusCode());
    }

    public static function nonObjectBodies(): iterable
    {
        yield 'string' => ['"x"'];
        yield 'int' => ['1'];
        yield 'malformed' => ['{nope'];
    }

    public function testSecretTokenDoesNotRequireAuthorizationHeader(): void
    {
        $response = $this->controller('s3cret')->handleCallback(
            self::post($this->signer->envelope(), '/google/callback?token=s3cret'),
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(1, $this->handler->calls);
    }

    public function testWrongSecretTokenReturns401(): void
    {
        $response = $this->controller('s3cret')->handleCallback(
            self::post($this->signer->envelope(), '/google/callback?token=wrong'),
        );

        self::assertSame(401, $response->getStatusCode());
        self::assertSame([], $this->handler->calls);
    }

    public function testFailsClosedWithoutVerifier(): void
    {
        $response = $this->controller(withVerifier: false)->handleCallback(self::post($this->signer->envelope()));

        self::assertSame(401, $response->getStatusCode());
        self::assertSame([], $this->handler->calls);
    }
}

/**
 * @internal
 */
final class SpyGoogleCallbackHandler implements GoogleCallbackHandlerInterface
{
    /** @var list<array{string, string, string, string, int}> */
    public array $calls = [];

    /** Number of upcoming calls that throw before succeeding. */
    public int $failuresLeft = 0;

    public function onPassSaved(string $classId, string $objectId, string $nonce, int $expTimeMillis): void
    {
        $this->record('saved', $classId, $objectId, $nonce, $expTimeMillis);
    }

    public function onPassDeleted(string $classId, string $objectId, string $nonce, int $expTimeMillis): void
    {
        $this->record('deleted', $classId, $objectId, $nonce, $expTimeMillis);
    }

    private function record(string $type, string $classId, string $objectId, string $nonce, int $expTimeMillis): void
    {
        if ($this->failuresLeft > 0) {
            --$this->failuresLeft;

            throw new \RuntimeException('Handler failure');
        }

        $this->calls[] = [$type, $classId, $objectId, $nonce, $expTimeMillis];
    }
}
