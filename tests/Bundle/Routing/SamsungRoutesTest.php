<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Routing;

use Jolicode\WalletKit\Bundle\Controller\Samsung\SamsungCallbackController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Loader\PhpFileLoader;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;

final class SamsungRoutesTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function match(string $method, string $path): array
    {
        $loader = new PhpFileLoader(new FileLocator(__DIR__ . '/../../../src/Bundle/Resources/config/routes'));
        $routes = $loader->load('samsung.php');

        foreach ($routes as $route) {
            $route->setPath(str_replace('%wallet_kit.route_prefix%', '/wallet-kit', $route->getPath()));
        }

        return (new UrlMatcher($routes, new RequestContext(method: $method)))->match($path);
    }

    /**
     * @return iterable<string, array{string, string, string, string, array<string, string>}>
     */
    public static function provideRoutes(): iterable
    {
        yield 'send card state' => ['POST', '/wallet-kit/samsung/cards/card-1/ref-1', 'wallet_kit_samsung_card_state', 'handleCardState', ['cardId' => 'card-1', 'refId' => 'ref-1']];
        yield 'get card data' => ['GET', '/wallet-kit/samsung/cards/card-1/ref-1', 'wallet_kit_samsung_card_data', 'getCardData', ['cardId' => 'card-1', 'refId' => 'ref-1']];
        yield 'request action' => ['POST', '/wallet-kit/samsung/cards/card-1/ref-1/requestAction', 'wallet_kit_samsung_request_action', 'requestAction', ['cardId' => 'card-1', 'refId' => 'ref-1']];
        yield 'request action without refId' => ['POST', '/wallet-kit/samsung/cards/card-1/requestAction', 'wallet_kit_samsung_request_action_no_ref', 'requestAction', ['cardId' => 'card-1']];
        yield 'refId starting like requestAction' => ['POST', '/wallet-kit/samsung/cards/card-1/requestActions', 'wallet_kit_samsung_card_state', 'handleCardState', ['cardId' => 'card-1', 'refId' => 'requestActions']];
    }

    /**
     * @param array<string, string> $parameters
     */
    #[DataProvider('provideRoutes')]
    public function testRoutes(string $method, string $path, string $route, string $action, array $parameters): void
    {
        $match = self::match($method, $path);

        self::assertSame($route, $match['_route']);
        self::assertSame([SamsungCallbackController::class, $action], $match['_controller']);

        foreach ($parameters as $name => $value) {
            self::assertSame($value, $match[$name]);
        }

        if (!\array_key_exists('refId', $parameters)) {
            self::assertArrayNotHasKey('refId', $match);
        }
    }

    public function testRequestActionIsNotACardDataRefId(): void
    {
        $this->expectException(MethodNotAllowedException::class);

        self::match('GET', '/wallet-kit/samsung/cards/card-1/requestAction');
    }
}
