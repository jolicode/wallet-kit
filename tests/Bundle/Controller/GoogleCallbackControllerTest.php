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
        self::assertSame([['saved', ...$pair], ['deleted', ...$pair]], $this->handler->calls);
    }

    public function testDuplicateNonceIsDispatchedOnce(): void
    {
        $controller = $this->controller();
        $body = $this->signer->envelope(['nonce' => 'same-nonce']);

        self::assertSame(200, $controller->handleCallback(self::post($body))->getStatusCode());
        self::assertSame(200, $controller->handleCallback(self::post($body))->getStatusCode());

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
    /** @var list<array{string, string, string}> */
    public array $calls = [];

    public function onPassSaved(string $classId, string $objectId): void
    {
        $this->calls[] = ['saved', $classId, $objectId];
    }

    public function onPassDeleted(string $classId, string $objectId): void
    {
        $this->calls[] = ['deleted', $classId, $objectId];
    }
}
