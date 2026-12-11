<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Controller\Apple;

use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Apple\ApplePassPackagerRegistry;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Bundle\Apple\ApplePassLocalizationProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\ApplePassPersonalizationProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\ApplePassProviderInterface;
use Jolicode\WalletKit\Bundle\Apple\ApplePersonalizationHandlerInterface;
use Jolicode\WalletKit\Bundle\Controller\Apple\AppleWebServiceController;
use Jolicode\WalletKit\Bundle\Repository\PassRegistrationRepositoryInterface;
use Jolicode\WalletKit\Pass\Apple\Model\Nfc;
use Jolicode\WalletKit\Pass\Apple\Model\Personalization;
use Jolicode\WalletKit\Pass\Apple\Model\PersonalizationFieldEnum;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Pass serving features of the Apple Web Service: localizations, personalization
 * and one signing certificate per pass type identifier.
 */
final class AppleWebServicePassServingTest extends TestCase
{
    private const PASS_TYPE = 'pass.com.example';

    private string $dir;

    private string $iconPath;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/apple-ws-serving-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->iconPath = $this->dir . '/icon.png';
        file_put_contents($this->iconPath, 'icon');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    private function packager(string $passTypeId): ApplePassPackager
    {
        $caKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        $caCert = openssl_csr_sign(openssl_csr_new(['CN' => 'Test WWDR CA'], $caKey), null, $caKey, 365);
        openssl_x509_export($caCert, $caPem);
        $wwdr = $this->dir . '/wwdr-' . $passTypeId . '.pem';
        file_put_contents($wwdr, $caPem);

        $leafKey = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        $leafCert = openssl_csr_sign(openssl_csr_new(['CN' => 'Pass Type ID: ' . $passTypeId], $leafKey), $caCert, $caKey, 365);
        $p12 = $this->dir . '/cert-' . $passTypeId . '.p12';
        openssl_pkcs12_export_to_file($leafCert, $p12, $leafKey, 'test');

        return new ApplePassPackager(BuilderTestSerializerFactory::create(), new AppleCredentials($p12, 'test', $wwdr, passTypeIdentifier: $passTypeId));
    }

    private function controller(ApplePassProviderInterface $provider, ApplePassPackager|ApplePassPackagerRegistry $packager, ?ApplePersonalizationHandlerInterface $handler = null): AppleWebServiceController
    {
        return new AppleWebServiceController(
            $this->createStub(PassRegistrationRepositoryInterface::class),
            $provider,
            $packager,
            personalizationHandler: $handler,
        );
    }

    private static function authorized(): Request
    {
        return Request::create('/x', 'GET', server: ['HTTP_AUTHORIZATION' => 'ApplePass token-A']);
    }

    /**
     * @return array<string, string|false>
     */
    private static function unzip(string $pkpass): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'wallet_kit_ws_zip_');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, $pkpass);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp));

        $files = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $name = (string) $zip->getNameIndex($i);
            $files[$name] = $zip->getFromIndex($i);
        }
        $zip->close();
        @unlink($tmp);

        return $files;
    }

    public function testLatestPassShipsLocalizationsAndPersonalization(): void
    {
        $provider = new ServingPassProvider($this->iconPath);
        $response = $this->controller($provider, $this->packager(self::PASS_TYPE))->getLatestPass(self::authorized(), self::PASS_TYPE, 'SERIAL-001');

        self::assertSame(200, $response->getStatusCode());
        $files = self::unzip((string) $response->getContent());

        self::assertSame("\"title\" = \"Bonjour\";\n", $files['fr.lproj/pass.strings']);
        self::assertArrayHasKey('personalization.json', $files);
        self::assertStringContainsString('PKPassPersonalizationFieldName', (string) $files['personalization.json']);
    }

    public function testLatestPassIsSignedWithTheCertificateOfItsPassType(): void
    {
        $registry = new ApplePassPackagerRegistry(
            ['pass.com.example.loyalty' => $this->packager('pass.com.example.loyalty')],
            $this->packager(self::PASS_TYPE),
            self::PASS_TYPE,
        );
        $provider = new ServingPassProvider($this->iconPath, personalizable: false);

        $response = $this->controller($provider, $registry)->getLatestPass(self::authorized(), 'pass.com.example.loyalty', 'SERIAL-001');
        self::assertSame(200, $response->getStatusCode());

        $signature = self::unzip((string) $response->getContent())['signature'];
        $signatureFile = $this->dir . '/signature.der';
        file_put_contents($signatureFile, (string) $signature);
        exec(\sprintf('openssl pkcs7 -inform DER -in %s -print_certs -noout 2>&1', escapeshellarg($signatureFile)), $output);

        self::assertStringContainsString('Pass Type ID: pass.com.example.loyalty', implode("\n", $output));
    }

    public function testLatestPassOfUnknownPassTypeIsNotFound(): void
    {
        $registry = new ApplePassPackagerRegistry([], $this->packager(self::PASS_TYPE), self::PASS_TYPE);
        $provider = new ServingPassProvider($this->iconPath);

        $response = $this->controller($provider, $registry)->getLatestPass(self::authorized(), 'pass.com.other', 'SERIAL-001');

        self::assertSame(404, $response->getStatusCode());
    }

    public function testPersonalizeForwardsInfoAndAnswersWithSignedToken(): void
    {
        $handler = new SpyPersonalizationHandler();
        $controller = $this->controller(new ServingPassProvider($this->iconPath), $this->packager(self::PASS_TYPE), $handler);

        $request = Request::create('/x', 'POST', content: json_encode([
            'personalizationToken' => 'token-xyz',
            'requiredPersonalizationInfo' => ['fullName' => 'Jane Doe', 'emailAddress' => 'jane@example.com', 'unexpected' => 'dropped'],
        ], \JSON_THROW_ON_ERROR));

        $response = $controller->personalizePass($request, self::PASS_TYPE, 'SERIAL-001');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        self::assertNotSame('', $response->getContent());
        $this->assertSignatureVerifies((string) $response->getContent(), 'token-xyz', self::PASS_TYPE);
        self::assertSame([[self::PASS_TYPE, 'SERIAL-001', ['emailAddress' => 'jane@example.com', 'fullName' => 'Jane Doe']]], $handler->calls);
    }

    public function testPersonalizeOfUnknownSerialIsNotFoundAndSignsNothing(): void
    {
        $handler = new SpyPersonalizationHandler();
        $controller = $this->controller(new ServingPassProvider($this->iconPath), $this->packager(self::PASS_TYPE), $handler);

        $response = $controller->personalizePass(self::personalizeRequest(self::forgedManifest()), self::PASS_TYPE, 'DOES-NOT-EXIST');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        self::assertSame([], $handler->calls);
    }

    public function testPersonalizeRefusesToSignManifestContentForAPersonalizablePass(): void
    {
        $handler = new SpyPersonalizationHandler();
        $controller = $this->controller(new ServingPassProvider($this->iconPath), $this->packager(self::PASS_TYPE), $handler);

        $response = $controller->personalizePass(self::personalizeRequest(self::forgedManifest()), self::PASS_TYPE, 'SERIAL-001');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        self::assertSame([], $handler->calls);
    }

    public function testPersonalizeOfNonPersonalizablePassIsNotFound(): void
    {
        $handler = new SpyPersonalizationHandler();
        $controller = $this->controller(new ServingPassProvider($this->iconPath, personalizable: false), $this->packager(self::PASS_TYPE), $handler);

        $response = $controller->personalizePass(self::personalizeRequest('token-xyz'), self::PASS_TYPE, 'SERIAL-001');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame([], $handler->calls);
    }

    public function testPersonalizeWithoutPersonalizationProviderIsNotFound(): void
    {
        $handler = new SpyPersonalizationHandler();
        $controller = $this->controller(new NonPersonalizingPassProvider(), $this->packager(self::PASS_TYPE), $handler);

        $response = $controller->personalizePass(self::personalizeRequest('token-xyz'), self::PASS_TYPE, 'SERIAL-001');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame([], $handler->calls);
    }

    public function testPersonalizeOfUnknownPassTypeIsNotFound(): void
    {
        $handler = new SpyPersonalizationHandler();
        $registry = new ApplePassPackagerRegistry([], $this->packager(self::PASS_TYPE), self::PASS_TYPE);
        $controller = $this->controller(new ServingPassProvider($this->iconPath), $registry, $handler);

        $response = $controller->personalizePass(self::personalizeRequest('token-xyz'), 'pass.com.other', 'SERIAL-001');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame([], $handler->calls);
    }

    private function assertSignatureVerifies(string $signature, string $content, string $passTypeId): void
    {
        if (!\is_string(shell_exec('command -v openssl'))) {
            return;
        }

        $contentFile = $this->dir . '/content';
        $signatureFile = $this->dir . '/signature';
        file_put_contents($contentFile, $content);
        file_put_contents($signatureFile, $signature);

        exec(\sprintf(
            'openssl cms -verify -binary -inform DER -in %s -content %s -CAfile %s 2>&1',
            escapeshellarg($signatureFile),
            escapeshellarg($contentFile),
            escapeshellarg($this->dir . '/wwdr-' . $passTypeId . '.pem'),
        ), $outLines, $exitCode);

        self::assertSame(0, $exitCode, implode("\n", $outLines));
    }

    private static function personalizeRequest(string $token): Request
    {
        return Request::create('/x', 'POST', content: json_encode([
            'personalizationToken' => $token,
            'requiredPersonalizationInfo' => ['fullName' => 'Mallory'],
        ], \JSON_THROW_ON_ERROR));
    }

    private static function forgedManifest(): string
    {
        return json_encode(['pass.json' => sha1('forged'), 'icon.png' => sha1('icon')], \JSON_THROW_ON_ERROR);
    }

    public function testPersonalizeWithoutHandlerIsNotFound(): void
    {
        $controller = $this->controller(new ServingPassProvider($this->iconPath), $this->packager(self::PASS_TYPE));

        $response = $controller->personalizePass(Request::create('/x', 'POST', content: '{"personalizationToken":"t"}'), self::PASS_TYPE, 'SERIAL-001');

        self::assertSame(404, $response->getStatusCode());
    }

    public function testPersonalizeRejectsMissingToken(): void
    {
        $handler = new SpyPersonalizationHandler();
        $controller = $this->controller(new ServingPassProvider($this->iconPath), $this->packager(self::PASS_TYPE), $handler);

        $response = $controller->personalizePass(Request::create('/x', 'POST', content: '{"requiredPersonalizationInfo":{}}'), self::PASS_TYPE, 'SERIAL-001');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame([], $handler->calls);
    }
}

/**
 * @internal
 */
final class ServingPassProvider implements ApplePassProviderInterface, ApplePassLocalizationProviderInterface, ApplePassPersonalizationProviderInterface
{
    /**
     * @param list<string> $knownSerials
     */
    public function __construct(
        private readonly string $iconPath,
        private readonly bool $personalizable = true,
        private readonly array $knownSerials = ['SERIAL-001'],
    ) {
    }

    public function getPass(string $passTypeIdentifier, string $serialNumber): BuiltWalletPass
    {
        $context = (new WalletPlatformContext())->withApple(
            teamIdentifier: 'TEAM1',
            passTypeIdentifier: $passTypeIdentifier,
            serialNumber: $serialNumber,
            organizationName: 'Example Org',
            description: 'Test pass',
        );

        return WalletPass::loyalty($context, 'Rewards')
            ->mutateApple(static function ($pass): void {
                $pass->nfc = new Nfc('member-42', 'MDkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDIgAC');
            })
            ->build();
    }

    public function getPassImages(string $passTypeIdentifier, string $serialNumber): array
    {
        return ['icon.png' => $this->iconPath, 'personalizationLogo.png' => $this->iconPath];
    }

    public function getUpdatedSerialNumbers(string $passTypeIdentifier, \DateTimeInterface $since): array
    {
        return [];
    }

    public function getAuthenticationToken(string $passTypeIdentifier, string $serialNumber): ?string
    {
        return \in_array($serialNumber, $this->knownSerials, true) ? 'token-A' : null;
    }

    public function getLastModified(string $passTypeIdentifier, string $serialNumber): ?\DateTimeImmutable
    {
        return null;
    }

    public function getPassLocalizations(string $passTypeIdentifier, string $serialNumber): array
    {
        return ['fr' => ['title' => 'Bonjour']];
    }

    public function getPassPersonalization(string $passTypeIdentifier, string $serialNumber): ?Personalization
    {
        if (!\in_array($serialNumber, $this->knownSerials, true)) {
            return null;
        }

        return $this->personalizable ? new Personalization([PersonalizationFieldEnum::NAME], 'Join the club') : null;
    }
}

/**
 * @internal
 */
final class SpyPersonalizationHandler implements ApplePersonalizationHandlerInterface
{
    /** @var list<array{string, string, array<string, string>}> */
    public array $calls = [];

    public function onPassPersonalized(string $passTypeIdentifier, string $serialNumber, array $requiredPersonalizationInfo): void
    {
        $this->calls[] = [$passTypeIdentifier, $serialNumber, $requiredPersonalizationInfo];
    }
}

/**
 * Provider without ApplePassPersonalizationProviderInterface: its passes are never personalizable.
 *
 * @internal
 */
final class NonPersonalizingPassProvider implements ApplePassProviderInterface
{
    public function getPass(string $passTypeIdentifier, string $serialNumber): BuiltWalletPass
    {
        throw new \LogicException('Not used.');
    }

    public function getPassImages(string $passTypeIdentifier, string $serialNumber): array
    {
        return [];
    }

    public function getUpdatedSerialNumbers(string $passTypeIdentifier, \DateTimeInterface $since): array
    {
        return [];
    }

    public function getAuthenticationToken(string $passTypeIdentifier, string $serialNumber): string
    {
        return 'token-A';
    }

    public function getLastModified(string $passTypeIdentifier, string $serialNumber): ?\DateTimeImmutable
    {
        return null;
    }
}
