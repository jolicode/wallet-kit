<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Controller\Apple;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Bundle\Apple\ApplePassProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\AppleRegistrationHandlerInterface;
use Jolicode\WalletKit\Bundle\Controller\Apple\AppleWebServiceController;
use Jolicode\WalletKit\Bundle\Entity\PassRegistration;
use Jolicode\WalletKit\Bundle\Repository\DoctrinePassRegistrationRepository;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class AppleWebServiceControllerTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private PassRegistrationRepositoryInterface $repository;
    private AppleWebServiceController $controller;
    private SpyAppleRegistrationHandler $spy;
    private StubApplePassProvider $provider;
    private string $passTypeId = 'pass.com.example';
    private ?string $certDir = null;

    protected function setUp(): void
    {
        if (!\in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->markTestSkipped('The pdo_sqlite extension is not available.');
        }

        $connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);

        $config = ORMSetup::createAttributeMetadataConfiguration([__DIR__ . '/../../../../src/Bundle/Entity']);

        if (\PHP_VERSION_ID >= 80400) {
            $config->enableNativeLazyObjects(true);
        }

        $this->entityManager = new EntityManager($connection, $config);

        (new SchemaTool($this->entityManager))->createSchema([$this->entityManager->getClassMetadata(PassRegistration::class)]);

        $this->repository = new DoctrinePassRegistrationRepository($this->entityManager);
        $this->spy = new SpyAppleRegistrationHandler();

        $certFile = $this->createCertificates();
        $credentials = new AppleCredentials(
            certificatePath: $certFile['p12'],
            certificatePassword: 'test',
            wwdrCertificatePath: $certFile['wwdr'],
            teamIdentifier: 'TEAM123',
            passTypeIdentifier: $this->passTypeId,
        );
        $packager = new ApplePassPackager(BuilderTestSerializerFactory::create(), $credentials);

        $this->provider = new StubApplePassProvider();
        $this->controller = new AppleWebServiceController(
            $this->repository,
            $this->provider,
            $packager,
            $this->spy,
        );
    }

    protected function tearDown(): void
    {
        if (null !== $this->certDir) {
            foreach (glob($this->certDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->certDir);
        }
    }

    private function createCertificates(): array
    {
        $dir = $this->certDir = sys_get_temp_dir() . '/apple-ws-' . bin2hex(random_bytes(4));
        mkdir($dir);

        return TestKeys::writeAppleCredentialFiles("$dir/cert.p12", "$dir/wwdr.pem", $this->passTypeId);
    }

    private function request(string $method, string $uri, array $headers = [], ?string $content = null): Request
    {
        $request = Request::create($uri, $method, [], [], [], $headers, $content);
        $request->attributes->set('deviceId', 'device-1');
        $request->attributes->set('passTypeId', $this->passTypeId);
        $request->attributes->set('serialNumber', 'SERIAL-001');

        return $request;
    }

    private function authHeader(string $token = 'token-A'): array
    {
        return ['HTTP_AUTHORIZATION' => 'ApplePass ' . $token];
    }

    public function testRegisterDeviceWithoutAuthReturns401(): void
    {
        $response = $this->controller->registerDevice(
            $this->request('POST', '/x', content: '{"pushToken": "pt-1"}'),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(401, $response->getStatusCode());
    }

    public function testRegisterDeviceWithWrongAuthReturns401(): void
    {
        $response = $this->controller->registerDevice(
            $this->request('POST', '/x', $this->authHeader('nope'), '{"pushToken": "pt-1"}'),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(401, $response->getStatusCode());
    }

    public function testRegisterDeviceCreatesThenUpdatesRegistration(): void
    {
        // First registration → 201 created, handler notified once
        $first = $this->controller->registerDevice(
            $this->request('POST', '/x', $this->authHeader(), '{"pushToken": "pt-one"}'),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );
        self::assertSame(201, $first->getStatusCode());
        self::assertSame(
            [['device-1', $this->passTypeId, 'SERIAL-001', 'pt-one']],
            $this->spy->arguments['onDeviceRegistered'] ?? [],
        );

        // iOS re-register with a rotated token → 200, rotation hook with the NEW token
        $second = $this->controller->registerDevice(
            $this->request('POST', '/x', $this->authHeader(), '{"pushToken": "pt-rotated"}'),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );
        self::assertSame(200, $second->getStatusCode());
        self::assertSame(
            [['device-1', $this->passTypeId, 'SERIAL-001', 'pt-one', 'pt-rotated']],
            $this->spy->arguments['onPushTokenRotated'] ?? [],
            'rotation hook carries previous and new token',
        );
        self::assertCount(1, $this->spy->arguments['onDeviceRegistered'] ?? [], 'rotation is not a new registration');

        // The rotated token must have replaced the stale one.
        self::assertSame(['pt-rotated'], $this->repository->findPushTokens(
            $this->passTypeId,
            'SERIAL-001',
        ));
    }

    public function testRegisterDeviceIsIdempotentWhenNothingChanged(): void
    {
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');

        $response = $this->controller->registerDevice(
            $this->request('POST', '/x', $this->authHeader(), '{"pushToken": "pt-1"}'),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $this->spy->calls, 'unchanged registration must not fire the handler');
    }

    public function testRegisterDeviceRejectsMalformedJsonWith400(): void
    {
        $response = $this->controller->registerDevice(
            $this->request('POST', '/x', $this->authHeader(), '{not json'),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(400, $response->getStatusCode());
    }

    public function testGetSerialNumbersNeedsNoAuth(): void
    {
        // Apple sends this request without any Authorization header.
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');

        $response = $this->controller->getSerialNumbers(
            $this->request('GET', '/x'),
            'device-1',
            $this->passTypeId,
        );

        self::assertSame(200, $response->getStatusCode());
        $payload = json_decode($response->getContent() ?: '', true);
        self::assertSame(['SERIAL-001'], $payload['serialNumbers']);
        self::assertSame((string) (new \DateTimeImmutable('2026-01-01 00:00:00 UTC'))->getTimestamp(), $payload['lastUpdated']);
    }

    public function testGetSerialNumbersWithoutRegistrationsReturns204(): void
    {
        $this->repository->register('device-2', $this->passTypeId, 'SERIAL-002', 'pt-2');

        $response = $this->controller->getSerialNumbers($this->request('GET', '/x'), 'device-1', $this->passTypeId);

        self::assertSame(204, $response->getStatusCode());
    }

    public function testGetSerialNumbersUpdatedSinceIsScopedToDeviceRegistrations(): void
    {
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');
        $this->repository->register('device-2', $this->passTypeId, 'SERIAL-002', 'pt-2');
        // The provider answers across all devices: SERIAL-002 must not leak to device-1.
        $this->provider->updatedSerialNumbers = ['SERIAL-001', 'SERIAL-002'];

        // Real query string with a numeric tag, as Apple sends it back.
        $request = $this->request('GET', '/x?passesUpdatedSince=1767225600');

        $response = $this->controller->getSerialNumbers($request, 'device-1', $this->passTypeId);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['SERIAL-001'], json_decode($response->getContent() ?: '', true)['serialNumbers']);
        self::assertSame(1767225600, $this->provider->lastSince?->getTimestamp());
    }

    public function testGetSerialNumbersUpdatedSinceWithNothingUpdatedReturns204(): void
    {
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');
        $this->provider->updatedSerialNumbers = ['SERIAL-002'];

        $request = $this->request('GET', '/x');
        $request->query->set('passesUpdatedSince', '1767225600');

        self::assertSame(204, $this->controller->getSerialNumbers($request, 'device-1', $this->passTypeId)->getStatusCode());
    }

    public function testGetSerialNumbersParsesLegacyAtomTagWithDecodedPlus(): void
    {
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');
        $this->provider->updatedSerialNumbers = ['SERIAL-001'];

        // An ATOM tag sent back unencoded: "+" decodes to a space.
        $request = $this->request('GET', '/x?passesUpdatedSince=2026-01-01T02:00:00+02:00');
        self::assertSame('2026-01-01T02:00:00 02:00', $request->query->get('passesUpdatedSince'));

        $response = $this->controller->getSerialNumbers($request, 'device-1', $this->passTypeId);

        self::assertSame(200, $response->getStatusCode());
        self::assertNotNull($this->provider->lastSince);
        self::assertSame((new \DateTimeImmutable('2026-01-01T00:00:00Z'))->getTimestamp(), $this->provider->lastSince->getTimestamp());
    }

    public function testGetSerialNumbersRejectsInvalidPassesUpdatedSince(): void
    {
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');

        $request = $this->request('GET', '/x');
        $request->query->set('passesUpdatedSince', 'not-a-date');

        $response = $this->controller->getSerialNumbers($request, 'device-1', $this->passTypeId);

        self::assertSame(400, $response->getStatusCode());
    }

    public function testGetSerialNumbersRejectsAnOutOfRangeTimestamp(): void
    {
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');

        $request = $this->request('GET', '/x');
        $request->query->set('passesUpdatedSince', '99999999999999999999999');

        $response = $this->controller->getSerialNumbers($request, 'device-1', $this->passTypeId);

        self::assertSame(400, $response->getStatusCode());
    }

    public function testGetLatestPassHonorsIfModifiedSinceToTheSecond(): void
    {
        // lastModified carries microseconds; the HTTP date only has seconds.
        $this->provider->lastModified = new \DateTimeImmutable('2026-01-01 10:00:00.654321', new \DateTimeZone('UTC'));

        $response = $this->controller->getLatestPass(
            $this->request('GET', '/x', $this->authHeader() + ['HTTP_IF_MODIFIED_SINCE' => 'Thu, 01 Jan 2026 10:00:00 GMT']),
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(304, $response->getStatusCode());
    }

    public function testGetLatestPassEmitsLastModifiedInUtc(): void
    {
        $this->provider->lastModified = new \DateTimeImmutable('2026-01-01 12:00:00', new \DateTimeZone('Europe/Paris'));
        $this->provider->pass = WalletPass::generic(
            (new WalletPlatformContext())->withApple(teamIdentifier: 'TEAM123', passTypeIdentifier: $this->passTypeId, serialNumber: 'SERIAL-001', organizationName: 'Org', description: 'Desc'),
        )->build();
        $icon = sys_get_temp_dir() . '/apple-ws-icon-' . bin2hex(random_bytes(4)) . '.png';
        file_put_contents($icon, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAwS2OUAAAAABJRU5ErkJggg=='));
        $this->provider->images = ['icon.png' => $icon];

        $response = $this->controller->getLatestPass(
            $this->request('GET', '/x', $this->authHeader()),
            $this->passTypeId,
            'SERIAL-001',
        );

        @unlink($icon);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Thu, 01 Jan 2026 11:00:00 GMT', $response->headers->get('Last-Modified'));
    }

    #[DataProvider('unusableRegistrationBodies')]
    public function testRegisterDeviceRejectsUnusableBodyWith400(string $body): void
    {
        $response = $this->controller->registerDevice(
            $this->request('POST', '/x', $this->authHeader(), $body),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $this->repository->findPushTokens($this->passTypeId, 'SERIAL-001'), 'no row created');
        self::assertSame([], $this->spy->calls);
    }

    public static function unusableRegistrationBodies(): iterable
    {
        yield 'non-object string' => ['"x"'];
        yield 'non-object int' => ['1'];
        yield 'null' => ['null'];
        yield 'missing pushToken' => ['{}'];
        yield 'empty pushToken' => ['{"pushToken": ""}'];
        yield 'blank pushToken' => ['{"pushToken": "   "}'];
        yield 'non-string pushToken' => ['{"pushToken": 42}'];
    }

    public function testUnregisterDeviceReturns200AndRemovesRow(): void
    {
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');

        $response = $this->controller->unregisterDevice(
            $this->request('DELETE', '/x', $this->authHeader()),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('', $response->getContent(), 'no body');
        self::assertSame(
            [['device-1', $this->passTypeId, 'SERIAL-001']],
            $this->spy->arguments['onDeviceUnregistered'] ?? [],
            'row removal fires the unregistration hook',
        );
        self::assertSame([], $this->repository->findPushTokens($this->passTypeId, 'SERIAL-001'));
    }

    public function testUnregisterDeviceWithPrunedRegistrationStillReturns200(): void
    {
        // The pass exists (auth passes for SERIAL-002) but no registration row:
        // the row was already removed (or never created). Apple expects 2xx even
        // when nothing matched — a failed answer leaves zombie registrations that
        // keep receiving pushes.
        $response = $this->controller->unregisterDevice(
            $this->request('DELETE', '/x', $this->authHeader('token-B')),
            'device-9',
            $this->passTypeId,
            'SERIAL-002',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $this->spy->calls, 'no hook without an actual removal');
    }

    public function testUnregisterDeviceWithDeviceMismatchStillReturns200ButKeepsRow(): void
    {
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');

        // device-2 asks to unregister device-1's registration: authentication passed
        // (auth token is per-pass, not per-device) but the registration is not its own.
        $response = $this->controller->unregisterDevice(
            $this->request('DELETE', '/x', $this->authHeader()),
            'device-2',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['pt-1'], $this->repository->findPushTokens($this->passTypeId, 'SERIAL-001'), 'other device row untouched');
        self::assertSame([], $this->spy->calls, 'no hook without an actual removal');
    }

    public function testUnregisterDeviceWithHandlerErrorStillReturns200(): void
    {
        $this->spy->throwOn('onDeviceUnregistered');
        $this->repository->register('device-1', $this->passTypeId, 'SERIAL-001', 'pt-1');

        $response = $this->controller->unregisterDevice(
            $this->request('DELETE', '/x', $this->authHeader()),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([], $this->repository->findPushTokens($this->passTypeId, 'SERIAL-001'), 'row still removed');
    }

    public function testRegisterDeviceWithHandlerErrorStillRegisters(): void
    {
        $this->spy->throwOn('onDeviceRegistered');

        $response = $this->controller->registerDevice(
            $this->request('POST', '/x', $this->authHeader(), '{"pushToken": "pt-1"}'),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(['pt-1'], $this->repository->findPushTokens($this->passTypeId, 'SERIAL-001'), 'row registered despite handler failure');
    }

    public function testUnregisterDeviceRequiresAuth(): void
    {
        $response = $this->controller->unregisterDevice(
            $this->request('DELETE', '/x'),
            'device-1',
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(401, $response->getStatusCode());
    }

    public function testGetLatestPassRequiresAuth(): void
    {
        $response = $this->controller->getLatestPass(
            $this->request('GET', '/x'),
            $this->passTypeId,
            'SERIAL-001',
        );

        self::assertSame(401, $response->getStatusCode());
    }

    public function testLogAlwaysReturns200(): void
    {
        $response = $this->controller->log(
            $this->request('POST', '/x', content: '{garbage'),
        );

        self::assertSame(200, $response->getStatusCode());
    }
}

/**
 * Serial → token mapping used by the auth tests; tokens are unique per serial,
 * which is exactly how Apple's auth pairing works in the web service protocol.
 */
final class StubApplePassProvider implements ApplePassProviderInterface
{
    private const TOKENS = [
        'pass.com.example|SERIAL-001' => 'token-A',
        'pass.com.example|SERIAL-002' => 'token-B',
    ];

    /** @var list<string> */
    public array $updatedSerialNumbers = [];
    public ?\DateTimeInterface $lastSince = null;
    public ?\DateTimeImmutable $lastModified = null;
    public ?BuiltWalletPass $pass = null;

    public function getPass(string $passTypeIdentifier, string $serialNumber): BuiltWalletPass
    {
        return $this->pass ?? throw new \RuntimeException('not used in these tests');
    }

    /** @var array<string, string> */
    public array $images = [];

    public function getPassImages(string $passTypeIdentifier, string $serialNumber): array
    {
        return $this->images;
    }

    public function getUpdatedSerialNumbers(string $passTypeIdentifier, \DateTimeInterface $since): array
    {
        $this->lastSince = $since;

        return $this->updatedSerialNumbers;
    }

    public function getAuthenticationToken(string $passTypeIdentifier, string $serialNumber): ?string
    {
        return self::TOKENS[$passTypeIdentifier . '|' . $serialNumber] ?? null;
    }

    public function getLastModified(string $passTypeIdentifier, string $serialNumber): \DateTimeImmutable
    {
        return $this->lastModified ?? new \DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('UTC'));
    }
}

/**
 * Records every handler call; optionally throws to prove the web service
 * contract survives application-handler failures.
 *
 * @internal
 */
final class SpyAppleRegistrationHandler implements AppleRegistrationHandlerInterface
{
    /** @var array<string, int> */
    public array $calls = [];

    /** @var array<string, list<array{string, string, string, string}>> */
    public array $arguments = [];

    private ?string $throwOn = null;

    public function throwOn(?string $method): void
    {
        $this->throwOn = $method;
    }

    public function onDeviceRegistered(string $deviceId, string $passTypeId, string $serialNumber, string $pushToken): void
    {
        $this->record(__FUNCTION__, \func_get_args());
    }

    public function onPushTokenRotated(
        string $deviceId,
        string $passTypeId,
        string $serialNumber,
        string $previousPushToken,
        string $newPushToken,
    ): void {
        $this->record(__FUNCTION__, \func_get_args());
    }

    public function onDeviceUnregistered(string $deviceId, string $passTypeId, string $serialNumber): void
    {
        $this->record(__FUNCTION__, \func_get_args());
    }

    /**
     * @param list<mixed> $arguments
     */
    private function record(string $method, array $arguments): void
    {
        $this->calls[$method] = ($this->calls[$method] ?? 0) + 1;
        $this->arguments[$method][] = $arguments;

        if ($this->throwOn === $method) {
            throw new \RuntimeException(\sprintf('%s failed on purpose', $method));
        }
    }
}
