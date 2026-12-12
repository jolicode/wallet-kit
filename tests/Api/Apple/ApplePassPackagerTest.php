<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Apple;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Api\Apple\ApplePassImages;
use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerTemplate;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Exception\Api\InvalidPersonalizationTokenException;
use Jolicode\WalletKit\Exception\Api\PackagingException;
use Jolicode\WalletKit\Pass\Apple\Model\Nfc;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Personalization;
use Jolicode\WalletKit\Pass\Apple\Model\PersonalizationFieldEnum;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use Jolicode\WalletKit\Tests\Support\TestKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApplePassPackagerTest extends TestCase
{
    private string $p12Path;
    private string $wwdrPath;

    protected function setUp(): void
    {
        // A self-signed CA (acting as WWDR) and a leaf certificate it signed, exported to P12.
        $this->wwdrPath = tempnam(sys_get_temp_dir(), 'wallet_kit_wwdr_') ?: '';
        $this->p12Path = tempnam(sys_get_temp_dir(), 'wallet_kit_p12_') ?: '';
        TestKeys::writeAppleCredentialFiles($this->p12Path, $this->wwdrPath);
    }

    protected function tearDown(): void
    {
        @unlink($this->p12Path);
        @unlink($this->wwdrPath);
    }

    /**
     * @param list<string>|null $preferredStyleSchemes
     */
    private function createPass(PassTypeEnum $type = PassTypeEnum::GENERIC, ?array $preferredStyleSchemes = null): Pass
    {
        return new Pass(
            description: 'Test Pass',
            organizationName: 'Test Org',
            teamIdentifier: 'TEAM123',
            passTypeIdentifier: 'pass.com.example',
            formatVersion: 1,
            serialNumber: 'SERIAL-001',
            passType: $type,
            structure: new PassStructure(),
            preferredStyleSchemes: $preferredStyleSchemes,
        );
    }

    private function createPackager(?string $wwdrPath = null, bool $strictImageValidation = false): ApplePassPackager
    {
        $serializer = BuilderTestSerializerFactory::create();
        $credentials = new AppleCredentials(
            certificatePath: $this->p12Path,
            certificatePassword: 'test',
            wwdrCertificatePath: $wwdrPath ?? $this->wwdrPath,
        );

        return new ApplePassPackager($serializer, $credentials, $strictImageValidation);
    }

    public function testPackageProducesValidZip(): void
    {
        $packager = $this->createPackager();
        $pass = $this->createPass();

        $iconPath = $this->createTempImage('icon-content');

        try {
            $pkpass = $packager->package($pass, ['icon.png' => $iconPath]);

            self::assertNotEmpty($pkpass);

            // Verify it's a valid ZIP
            $tmpZip = tempnam(sys_get_temp_dir(), 'wallet_kit_test_zip_');
            self::assertNotFalse($tmpZip);
            file_put_contents($tmpZip, $pkpass);

            $zip = new \ZipArchive();
            self::assertTrue($zip->open($tmpZip));

            // Check expected files exist
            self::assertNotFalse($zip->locateName('pass.json'));
            self::assertNotFalse($zip->locateName('manifest.json'));
            self::assertNotFalse($zip->locateName('signature'));
            self::assertNotFalse($zip->locateName('icon.png'));

            // Verify pass.json is valid JSON
            $passJson = $zip->getFromName('pass.json');
            self::assertNotFalse($passJson);
            $passData = json_decode($passJson, true, 512, \JSON_THROW_ON_ERROR);
            self::assertSame('Test Pass', $passData['description']);
            self::assertSame('SERIAL-001', $passData['serialNumber']);

            // Verify manifest.json contains SHA1 hashes
            $manifestJson = $zip->getFromName('manifest.json');
            self::assertNotFalse($manifestJson);
            $manifest = json_decode($manifestJson, true, 512, \JSON_THROW_ON_ERROR);
            self::assertArrayHasKey('pass.json', $manifest);
            self::assertArrayHasKey('icon.png', $manifest);
            self::assertSame(sha1($passJson), $manifest['pass.json']);

            // Verify icon content
            $iconContent = $zip->getFromName('icon.png');
            self::assertSame('icon-content', $iconContent);

            $zip->close();
            @unlink($tmpZip);
        } finally {
            @unlink($iconPath);
        }
    }

    public function testPackageWithLocalizations(): void
    {
        $packager = $this->createPackager();
        $pass = $this->createPass();

        $iconPath = $this->createTempImage('icon');

        try {
            $pkpass = $packager->package($pass, ['icon.png' => $iconPath], [
                'en' => ['greeting' => 'Hello', 'store_name' => 'My Store'],
                'fr' => ['greeting' => 'Bonjour', 'store_name' => 'Mon Magasin'],
            ]);

            $tmpZip = tempnam(sys_get_temp_dir(), 'wallet_kit_test_zip_');
            self::assertNotFalse($tmpZip);
            file_put_contents($tmpZip, $pkpass);

            $zip = new \ZipArchive();
            self::assertTrue($zip->open($tmpZip));

            // Check localization files exist
            self::assertNotFalse($zip->locateName('en.lproj/pass.strings'));
            self::assertNotFalse($zip->locateName('fr.lproj/pass.strings'));

            // Verify pass.strings format
            $enStrings = $zip->getFromName('en.lproj/pass.strings');
            self::assertNotFalse($enStrings);
            self::assertStringContainsString('"greeting" = "Hello";', $enStrings);
            self::assertStringContainsString('"store_name" = "My Store";', $enStrings);

            $frStrings = $zip->getFromName('fr.lproj/pass.strings');
            self::assertNotFalse($frStrings);
            self::assertStringContainsString('"greeting" = "Bonjour";', $frStrings);
            self::assertStringContainsString('"store_name" = "Mon Magasin";', $frStrings);

            // Verify localization files are in the manifest
            $manifestJson = $zip->getFromName('manifest.json');
            self::assertNotFalse($manifestJson);
            $manifest = json_decode($manifestJson, true, 512, \JSON_THROW_ON_ERROR);
            self::assertArrayHasKey('en.lproj/pass.strings', $manifest);
            self::assertArrayHasKey('fr.lproj/pass.strings', $manifest);

            $zip->close();
            @unlink($tmpZip);
        } finally {
            @unlink($iconPath);
        }
    }

    public function testPackageWithLocalizedImages(): void
    {
        $packager = $this->createPackager();
        $pass = $this->createPass();

        $iconPath = $this->createTempImage('icon');
        $frLogoPath = $this->createTempImage('fr-logo');

        try {
            $pkpass = $packager->package($pass, [
                'icon.png' => $iconPath,
                'fr.lproj/logo.png' => $frLogoPath,
            ]);

            $tmpZip = tempnam(sys_get_temp_dir(), 'wallet_kit_test_zip_');
            self::assertNotFalse($tmpZip);
            file_put_contents($tmpZip, $pkpass);

            $zip = new \ZipArchive();
            self::assertTrue($zip->open($tmpZip));

            self::assertNotFalse($zip->locateName('fr.lproj/logo.png'));
            self::assertSame('fr-logo', $zip->getFromName('fr.lproj/logo.png'));

            // Verify localized image is in manifest
            $manifestJson = $zip->getFromName('manifest.json');
            self::assertNotFalse($manifestJson);
            $manifest = json_decode($manifestJson, true, 512, \JSON_THROW_ON_ERROR);
            self::assertArrayHasKey('fr.lproj/logo.png', $manifest);

            $zip->close();
            @unlink($tmpZip);
        } finally {
            @unlink($iconPath);
            @unlink($frLogoPath);
        }
    }

    public function testPackageThrowsOnInvalidCertificate(): void
    {
        $serializer = BuilderTestSerializerFactory::create();
        $badP12Path = tempnam(sys_get_temp_dir(), 'wallet_kit_bad_p12_');
        self::assertNotFalse($badP12Path);
        file_put_contents($badP12Path, 'not-a-valid-p12');

        $credentials = new AppleCredentials(
            certificatePath: $badP12Path,
            certificatePassword: 'wrong',
            wwdrCertificatePath: $this->wwdrPath,
        );

        $packager = new ApplePassPackager($serializer, $credentials);

        try {
            $this->expectException(PackagingException::class);
            $this->expectExceptionMessage('Unable to parse P12 certificate');

            $iconPath = $this->createTempImage('icon');

            try {
                $packager->package($this->createPass(), ['icon.png' => $iconPath]);
            } finally {
                @unlink($iconPath);
            }
        } finally {
            @unlink($badP12Path);
        }
    }

    public function testPackageThrowsWhenIconMissing(): void
    {
        $packager = $this->createPackager();

        $this->expectException(PackagingException::class);
        $this->expectExceptionMessage('icon.png');

        $packager->package($this->createPass(), []);
    }

    public function testPackageAcceptsAHighResolutionIconAlone(): void
    {
        $packager = $this->createPackager();
        $iconPath = $this->createTempImage('icon');

        try {
            $zipPath = tempnam(sys_get_temp_dir(), 'wallet_kit_zip_');
            self::assertNotFalse($zipPath);
            file_put_contents($zipPath, $packager->package($this->createPass(), ['icon@2x.png' => $iconPath]));

            $zip = new \ZipArchive();
            self::assertTrue($zip->open($zipPath));
            self::assertNotFalse($zip->locateName('icon@2x.png'));
            $zip->close();
            unlink($zipPath);
        } finally {
            unlink($iconPath);
        }
    }

    /**
     * @return iterable<string, array{0: PassTypeEnum, 1: list<string>|null, 2: int, 3: int, 4: string|null, 5?: string}>
     */
    public static function provideBackgroundLimits(): iterable
    {
        yield 'posterGeneric at max' => [PassTypeEnum::POSTER_GENERIC, null, 690, 1010, null];
        yield 'posterGeneric too large' => [PassTypeEnum::POSTER_GENERIC, null, 691, 1010, 'larger than the 690x1010 maximum'];
        yield 'posterGeneric @3x at max' => [PassTypeEnum::POSTER_GENERIC, null, 1035, 1515, null, 'background@3x.png'];
        yield 'posterGeneric @3x too large' => [PassTypeEnum::POSTER_GENERIC, null, 1036, 1515, 'larger than the 1035x1515 maximum', 'background@3x.png'];
        yield 'posterEventTicket at max' => [PassTypeEnum::EVENT_TICKET, ['posterEventTicket', 'eventTicket'], 690, 1010, null];
        yield 'posterEventTicket @3x at max' => [PassTypeEnum::EVENT_TICKET, ['posterEventTicket', 'eventTicket'], 1035, 1515, null, 'background@3x.png'];
        yield 'classic eventTicket too large' => [PassTypeEnum::EVENT_TICKET, null, 690, 1010, 'larger than the 360x440 maximum'];
        yield 'classic eventTicket at max' => [PassTypeEnum::EVENT_TICKET, null, 360, 440, null];
        yield 'generic too large' => [PassTypeEnum::GENERIC, null, 690, 1010, 'larger than the 360x440 maximum'];
        yield 'generic @3x at max' => [PassTypeEnum::GENERIC, null, 540, 660, null, 'background@3x.png'];
        yield 'generic @3x too large' => [PassTypeEnum::GENERIC, null, 1035, 1515, 'larger than the 540x660 maximum', 'background@3x.png'];
    }

    /**
     * @param list<string>|null $schemes
     */
    #[DataProvider('provideBackgroundLimits')]
    public function testStrictValidationAppliesTheBackgroundLimitOfThePassStyle(PassTypeEnum $type, ?array $schemes, int $width, int $height, ?string $expectedError, string $filename = 'background@2x.png'): void
    {
        $iconPath = $this->createTempImage(self::png(38, 38));
        $backgroundPath = $this->createTempImage(self::png($width, $height));

        try {
            if (null !== $expectedError) {
                $this->expectException(PackagingException::class);
                $this->expectExceptionMessage($expectedError);
            }

            $files = self::unzip($this->createPackager(strictImageValidation: true)->package(
                $this->createPass($type, $schemes),
                ['icon.png' => $iconPath, $filename => $backgroundPath],
            ));

            self::assertArrayHasKey($filename, $files);
        } finally {
            @unlink($iconPath);
            @unlink($backgroundPath);
        }
    }

    public function testPassDesignerTemplatePackagesWithStrictValidation(): void
    {
        $backgroundPath = $this->createTempImage(self::png(1035, 1515));
        $template = PassDesignerTemplate::load(__DIR__ . '/../../Fixtures/PassDesigner/PosterGeneric.pkpasstemplate')
            ->withFieldValue('DOG_NAME', 'Rex')
            ->withImage(ApplePassImageEnum::BACKGROUND, $backgroundPath, scale: 3);
        $context = $template->appleContext(new WalletPlatformContext(), 'SERIAL-1');
        $pass = $template->toBuilder($context)->build()->apple();

        $zipPath = tempnam(sys_get_temp_dir(), 'wallet_kit_zip_');
        self::assertNotFalse($zipPath);

        try {
            file_put_contents($zipPath, $this->createPackager(strictImageValidation: true)->package($pass, $template->appleImages(), $template->localizations()));
        } finally {
            @unlink($backgroundPath);
        }

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($zipPath));
        $passJson = json_decode((string) $zip->getFromName('pass.json'), true);
        self::assertSame('Rex', $passJson['posterGeneric']['primaryFields'][0]['value'] ?? null);
        self::assertSame('SERIAL-1', $passJson['serialNumber']);
        foreach (['icon@2x.png', 'icon@3x.png', 'primaryLogo@2x.png', 'background@3x.png', 'fr.lproj/background@2x.png', 'fr.lproj/pass.strings', 'en.lproj/pass.strings'] as $file) {
            self::assertNotFalse($zip->locateName($file), $file);
        }
        self::assertSame(self::png(1035, 1515), $zip->getFromName('background@3x.png'));
        $zip->close();
        unlink($zipPath);
    }

    public function testPassStringsEscapesSpecialCharacters(): void
    {
        $packager = $this->createPackager();
        $iconPath = $this->createTempImage('icon');

        try {
            $pkpass = $packager->package($this->createPass(), ['icon.png' => $iconPath], [
                'en' => [
                    'quote' => 'He said "hi"',
                    'back\\slash' => 'value\\with\\backslashes',
                    'newline' => "line1\nline2",
                    'tab' => "a\tb",
                    'cr' => "x\ry",
                ],
            ]);

            $tmpZip = tempnam(sys_get_temp_dir(), 'wallet_kit_test_zip_');
            self::assertNotFalse($tmpZip);
            file_put_contents($tmpZip, $pkpass);

            $zip = new \ZipArchive();
            self::assertTrue($zip->open($tmpZip));
            $strings = $zip->getFromName('en.lproj/pass.strings');
            self::assertNotFalse($strings);

            self::assertStringContainsString('"quote" = "He said \\"hi\\"";', $strings);
            self::assertStringContainsString('"back\\\\slash" = "value\\\\with\\\\backslashes";', $strings);
            self::assertStringContainsString('"newline" = "line1\\nline2";', $strings);
            self::assertStringContainsString('"tab" = "a\\tb";', $strings);
            self::assertStringContainsString('"cr" = "x\\ry";', $strings);
            self::assertStringEndsWith("\n", $strings);

            $zip->close();
            @unlink($tmpZip);
        } finally {
            @unlink($iconPath);
        }
    }

    public function testPackageThrowsOnUnreadableImage(): void
    {
        $packager = $this->createPackager();

        $this->expectException(PackagingException::class);
        $this->expectExceptionMessage('Unable to read image');

        $packager->package($this->createPass(), ['icon.png' => '/nonexistent/path/icon.png']);
    }

    public function testManifestContainsSha1Hashes(): void
    {
        $packager = $this->createPackager();
        $pass = $this->createPass();

        $iconPath = $this->createTempImage('test-icon-content');

        try {
            $pkpass = $packager->package($pass, ['icon.png' => $iconPath]);

            $tmpZip = tempnam(sys_get_temp_dir(), 'wallet_kit_test_zip_');
            self::assertNotFalse($tmpZip);
            file_put_contents($tmpZip, $pkpass);

            $zip = new \ZipArchive();
            self::assertTrue($zip->open($tmpZip));

            $manifestJson = $zip->getFromName('manifest.json');
            self::assertNotFalse($manifestJson);
            $manifest = json_decode($manifestJson, true, 512, \JSON_THROW_ON_ERROR);

            // Verify icon SHA1 matches the actual content
            $iconContent = $zip->getFromName('icon.png');
            self::assertNotFalse($iconContent);
            self::assertSame(sha1($iconContent), $manifest['icon.png']);

            // Verify pass.json SHA1 matches
            $passJson = $zip->getFromName('pass.json');
            self::assertNotFalse($passJson);
            self::assertSame(sha1($passJson), $manifest['pass.json']);

            $zip->close();
            @unlink($tmpZip);
        } finally {
            @unlink($iconPath);
        }
    }

    private function createTempImage(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wallet_kit_img_');
        self::assertNotFalse($path);
        file_put_contents($path, $content);

        return $path;
    }

    /**
     * The critical end-to-end guarantee: the "signature" ZIP entry is a detached
     * CMS that verifies against manifest.json, using the real certificates from
     * the packaging flow (leaf from the P12, CA passed as trust anchor).
     */
    public function testPackageSignatureIsVerifiableOverManifest(): void
    {
        $packager = $this->createPackager();
        $pass = $this->createPass();

        $iconPath = $this->createTempImage('roundtrip-icon');

        try {
            $pkpass = $packager->package($pass, ['icon.png' => $iconPath]);

            $tmpZip = tempnam(sys_get_temp_dir(), 'wallet_kit_rt_zip_');
            self::assertNotFalse($tmpZip);
            file_put_contents($tmpZip, $pkpass);

            $zip = new \ZipArchive();
            self::assertTrue($zip->open($tmpZip));

            $manifestFile = tempnam(sys_get_temp_dir(), 'wallet_kit_rt_manifest_');
            $signatureFile = tempnam(sys_get_temp_dir(), 'wallet_kit_rt_sig_');
            self::assertNotFalse($manifestFile);
            self::assertNotFalse($signatureFile);

            file_put_contents($manifestFile, $zip->getFromName('manifest.json'));
            file_put_contents($signatureFile, $zip->getFromName('signature'));
            $zip->close();

            // === Round-trip: verify the PKCS#7 signature against the manifest ===
            // PHP's openssl_cms_verify() mishandles detached DER input on some
            // builds (content bytes get EOL-normalized), so use the openssl CLI —
            // the exact same binary the packaging pipeline relies on.
            if (false === shell_exec('command -v openssl')) {
                self::markTestSkipped('openssl CLI not available.');
            }

            /*
             * Full PKI check: chain verification against the CA used as WWDR.
             * (PKCS#7_DETACHED was requested in the packager, DER-in form.)
             */
            $cmd = \sprintf(
                'openssl cms -verify -binary -inform DER -in %s -content %s -CAfile %s 2>&1',
                escapeshellarg($signatureFile),
                escapeshellarg($manifestFile),
                escapeshellarg($this->wwdrPath),
            );
            exec($cmd, $outLines, $exitCode);

            self::assertSame(
                0,
                $exitCode,
                'PKCS#7 signature must verify against manifest.json (openssl output: ' . implode("\n", $outLines) . ')',
            );

            @unlink($manifestFile);
            @unlink($signatureFile);
            @unlink($tmpZip);
        } finally {
            @unlink($iconPath);
        }
    }

    public function testRejectsReservedImageFilename(): void
    {
        $packager = $this->createPackager();
        $iconPath = $this->createTempImage('icon');
        $evilPath = $this->createTempImage('evil');

        try {
            $this->expectException(PackagingException::class);
            $this->expectExceptionMessage('Reserved or unsafe file name');

            $packager->package($this->createPass(), [
                'icon.png' => $iconPath,
                'pass.json' => $evilPath,
            ]);
        } finally {
            @unlink($iconPath);
            @unlink($evilPath);
        }
    }

    public function testRejectsPathTraversalInImageFilename(): void
    {
        $packager = $this->createPackager();
        $iconPath = $this->createTempImage('icon');
        $evilPath = $this->createTempImage('evil');

        try {
            $this->expectException(PackagingException::class);
            $this->expectExceptionMessage('Reserved or unsafe file name');

            $packager->package($this->createPass(), [
                'icon.png' => $iconPath,
                '../escape.png' => $evilPath,
            ]);
        } finally {
            @unlink($iconPath);
            @unlink($evilPath);
        }
    }

    /**
     * The shipped default resource (DER .cer) must convert to PEM and sign fine,
     * and no temporary file may be left behind after the packager is destroyed.
     */
    public function testBuiltInWwdrResourceConvertsAndCleansUp(): void
    {
        $tmpDir = sys_get_temp_dir();
        $expectedLeftovers = glob($tmpDir . '/wallet_kit_wwdr_pem_*') ?: [];

        $serializer = BuilderTestSerializerFactory::create();
        $credentials = new AppleCredentials(
            certificatePath: $this->p12Path,
            certificatePassword: 'test',
            wwdrCertificatePath: null, // use built-in AppleWWDRCAG4.cer resource
        );

        $packager = new ApplePassPackager($serializer, $credentials);
        $iconPath = $this->createTempImage('icon');

        try {
            $pkpass = $packager->package($this->createPass(), ['icon.png' => $iconPath]);
            self::assertNotEmpty($pkpass);
        } finally {
            @unlink($iconPath);
        }

        unset($packager); // trigger __destruct: temp PEM files must be cleaned up

        $leftovers = array_diff(glob($tmpDir . '/wallet_kit_wwdr_pem_*') ?: [], $expectedLeftovers);
        self::assertEmpty($leftovers, 'WWDR temp PEM file was not cleaned up: ' . print_r($leftovers, true));
    }

    public function testPackageWithPersonalizationWritesPersonalizationJson(): void
    {
        $packager = $this->createPackager();
        $pass = $this->createPass();
        $pass->nfc = new Nfc('member-42', 'MDkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDIgAC');

        $iconPath = $this->createTempImage('icon');
        $logoPath = $this->createTempImage('logo');

        try {
            $pkpass = $packager->package(
                $pass,
                ['icon.png' => $iconPath, 'personalizationLogo.png' => $logoPath],
                [],
                new Personalization([PersonalizationFieldEnum::NAME, PersonalizationFieldEnum::EMAIL_ADDRESS], 'Join the club', 'Terms apply'),
            );

            $tmpZip = tempnam(sys_get_temp_dir(), 'wallet_kit_test_zip_');
            self::assertNotFalse($tmpZip);
            file_put_contents($tmpZip, $pkpass);
            $zip = new \ZipArchive();
            self::assertTrue($zip->open($tmpZip));

            $personalizationJson = $zip->getFromName('personalization.json');
            self::assertNotFalse($personalizationJson);
            self::assertSame([
                'requiredPersonalizationFields' => ['PKPassPersonalizationFieldName', 'PKPassPersonalizationFieldEmailAddress'],
                'description' => 'Join the club',
                'termsAndConditions' => 'Terms apply',
            ], json_decode($personalizationJson, true, 512, \JSON_THROW_ON_ERROR));

            $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, 512, \JSON_THROW_ON_ERROR);
            self::assertSame(sha1($personalizationJson), $manifest['personalization.json']);
            self::assertArrayHasKey('personalizationLogo.png', $manifest);

            $zip->close();
            @unlink($tmpZip);
        } finally {
            @unlink($iconPath);
            @unlink($logoPath);
        }
    }

    public function testPersonalizationRequiresNfc(): void
    {
        $iconPath = $this->createTempImage('icon');

        try {
            $this->expectException(PackagingException::class);
            $this->expectExceptionMessage('"nfc"');

            $this->createPackager()->package(
                $this->createPass(),
                ['icon.png' => $iconPath, 'personalizationLogo.png' => $iconPath],
                [],
                new Personalization([PersonalizationFieldEnum::NAME], 'Join'),
            );
        } finally {
            @unlink($iconPath);
        }
    }

    public function testPersonalizationRequiresLogo(): void
    {
        $pass = $this->createPass();
        $pass->nfc = new Nfc('member-42', 'key');
        $iconPath = $this->createTempImage('icon');

        try {
            $this->expectException(PackagingException::class);
            $this->expectExceptionMessage('personalizationLogo.png');

            $this->createPackager()->package($pass, ['icon.png' => $iconPath], [], new Personalization([PersonalizationFieldEnum::NAME], 'Join'));
        } finally {
            @unlink($iconPath);
        }
    }

    public function testPersonalizationJsonCannotBeSmuggledAsImage(): void
    {
        $iconPath = $this->createTempImage('icon');

        try {
            $this->expectException(PackagingException::class);

            $this->createPackager()->package($this->createPass(), ['icon.png' => $iconPath, 'personalization.json' => $iconPath]);
        } finally {
            @unlink($iconPath);
        }
    }

    public function testSignPersonalizationTokenIsVerifiable(): void
    {
        if (false === shell_exec('command -v openssl')) {
            self::markTestSkipped('openssl CLI not available.');
        }

        $signature = $this->createPackager()->signPersonalizationToken('personalization-token-123');

        $contentFile = tempnam(sys_get_temp_dir(), 'wallet_kit_token_');
        $signatureFile = tempnam(sys_get_temp_dir(), 'wallet_kit_token_sig_');
        self::assertNotFalse($contentFile);
        self::assertNotFalse($signatureFile);
        file_put_contents($contentFile, 'personalization-token-123');
        file_put_contents($signatureFile, $signature);

        try {
            exec(\sprintf(
                'openssl cms -verify -binary -inform DER -in %s -content %s -CAfile %s 2>&1',
                escapeshellarg($signatureFile),
                escapeshellarg($contentFile),
                escapeshellarg($this->wwdrPath),
            ), $outLines, $exitCode);

            self::assertSame(0, $exitCode, implode("\n", $outLines));
        } finally {
            @unlink($contentFile);
            @unlink($signatureFile);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideNonOpaqueTokens(): iterable
    {
        yield 'forged manifest' => [json_encode(['pass.json' => sha1('forged'), 'icon.png' => sha1('icon')], \JSON_THROW_ON_ERROR)];
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 1025)];
        yield 'whitespace' => ['token with spaces'];
        yield 'trailing newline' => ["token\n"];
        yield 'colon' => ['a:b'];
    }

    #[DataProvider('provideNonOpaqueTokens')]
    public function testSignPersonalizationTokenRejectsNonOpaqueContent(string $token): void
    {
        self::assertFalse(ApplePassPackager::isValidPersonalizationToken($token));

        $this->expectException(InvalidPersonalizationTokenException::class);

        $this->createPackager()->signPersonalizationToken($token);
    }

    public function testOpaqueTokenFormatsAreAccepted(): void
    {
        self::assertTrue(ApplePassPackager::isValidPersonalizationToken(base64_encode(random_bytes(48))));
        self::assertTrue(ApplePassPackager::isValidPersonalizationToken(rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=')));
        self::assertTrue(ApplePassPackager::isValidPersonalizationToken(bin2hex(random_bytes(32))));
        self::assertTrue(ApplePassPackager::isValidPersonalizationToken(str_repeat('a', 1024)));
    }

    public function testNonAsciiPassStringsAreUtf16WithByteOrderMark(): void
    {
        $iconPath = $this->createTempImage('icon');

        try {
            $files = self::unzip($this->createPackager()->package($this->createPass(), ['icon.png' => $iconPath], [
                'fr' => ['greeting' => 'Café crème'],
                'en' => ['greeting' => 'Coffee'],
            ]));
        } finally {
            @unlink($iconPath);
        }

        $fr = $files['fr.lproj/pass.strings'];
        self::assertStringStartsWith("\xFF\xFE", $fr, 'UTF-16LE byte order mark');
        self::assertSame("\"greeting\" = \"Café crème\";\n", mb_convert_encoding(substr($fr, 2), 'UTF-8', 'UTF-16LE'));

        // ASCII-only files stay as they are.
        self::assertSame("\"greeting\" = \"Coffee\";\n", $files['en.lproj/pass.strings']);
    }

    public function testPassStringsRejectInvalidUtf8(): void
    {
        $iconPath = $this->createTempImage('icon');

        $this->expectException(PackagingException::class);
        $this->expectExceptionMessage('valid UTF-8');

        try {
            $this->createPackager()->package($this->createPass(), ['icon.png' => $iconPath], ['fr' => ['k' => "\xC3\x28"]]);
        } finally {
            @unlink($iconPath);
        }
    }

    public function testLocaleWithSlashIsRejected(): void
    {
        $iconPath = $this->createTempImage('icon');

        $this->expectException(PackagingException::class);
        $this->expectExceptionMessage('Invalid localization locale');

        try {
            $this->createPackager()->package($this->createPass(), ['icon.png' => $iconPath], ['en/US' => ['k' => 'v']]);
        } finally {
            @unlink($iconPath);
        }
    }

    public function testPackageAcceptsApplePassImages(): void
    {
        $iconPath = $this->createTempImage('icon');
        $logoPath = $this->createTempImage('logo-zh');

        try {
            $images = (new ApplePassImages())
                ->add(ApplePassImageEnum::ICON, $iconPath)
                ->add(ApplePassImageEnum::LOGO, $logoPath, scale: 2, locale: 'zh-Hans');

            $files = self::unzip($this->createPackager()->package($this->createPass(), $images));
        } finally {
            @unlink($iconPath);
            @unlink($logoPath);
        }

        self::assertSame('icon', $files['icon.png']);
        self::assertSame('logo-zh', $files['zh-Hans.lproj/logo@2x.png']);
    }

    public function testStrictValidationAcceptsWellFormedImages(): void
    {
        $paths = [
            'icon.png' => $this->createTempImage(self::png(38, 38)),
            'icon@2x.png' => $this->createTempImage(self::png(76, 76)),
            'zh-Hans.lproj/logo@3x.png' => $this->createTempImage(self::png(480, 150)),
            'strip@2x.png' => $this->createTempImage(self::png(750, 196)),
        ];

        try {
            $files = self::unzip($this->createPackager(strictImageValidation: true)->package($this->createPass(), $paths, ['zh-Hans' => ['k' => 'v']]));
        } finally {
            array_map(unlink(...), $paths);
        }

        self::assertArrayHasKey('zh-Hans.lproj/logo@3x.png', $files);
        self::assertArrayHasKey('zh-Hans.lproj/pass.strings', $files);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideInvalidStrictImages(): iterable
    {
        yield 'unknown image name' => ['banner.png', 'png:10x10', 'Unexpected image file name'];
        yield 'unsupported scale' => ['icon@4x.png', 'png:10x10', 'Unexpected image file name'];
        yield 'not a png file name' => ['icon.jpg', 'png:10x10', 'Unexpected image file name'];
        yield 'malformed locale' => ['english!.lproj/logo.png', 'png:10x10', 'Unexpected image file name'];
        yield 'not png content' => ['logo.png', 'GIF89a not really', 'is not a PNG file'];
        yield 'too wide at @1x' => ['logo.png', 'png:161x50', 'larger than the 160x50 maximum'];
        yield 'too tall at @2x' => ['footer@2x.png', 'png:572x31', 'larger than the 572x30 maximum'];
    }

    #[DataProvider('provideInvalidStrictImages')]
    public function testStrictValidationRejectsInvalidImages(string $filename, string $content, string $message): void
    {
        if (str_starts_with($content, 'png:')) {
            [$width, $height] = array_map(intval(...), explode('x', substr($content, 4)));
            $content = self::png($width, $height);
        }

        $iconPath = $this->createTempImage(self::png(38, 38));
        $imagePath = $this->createTempImage($content);

        $this->expectException(PackagingException::class);
        $this->expectExceptionMessage($message);

        try {
            $this->createPackager(strictImageValidation: true)->package($this->createPass(), ['icon.png' => $iconPath, $filename => $imagePath]);
        } finally {
            @unlink($iconPath);
            @unlink($imagePath);
        }
    }

    public function testStrictValidationRejectsMalformedLocalizationLocale(): void
    {
        $iconPath = $this->createTempImage(self::png(38, 38));

        $this->expectException(PackagingException::class);
        $this->expectExceptionMessage('Invalid .lproj locale');

        try {
            $this->createPackager(strictImageValidation: true)->package($this->createPass(), ['icon.png' => $iconPath], ['english!' => ['k' => 'v']]);
        } finally {
            @unlink($iconPath);
        }
    }

    public function testLenientModeKeepsArbitraryImages(): void
    {
        $iconPath = $this->createTempImage('not a png');
        $extraPath = $this->createTempImage('extra');

        try {
            $files = self::unzip($this->createPackager()->package($this->createPass(), ['icon.png' => $iconPath, 'banner.png' => $extraPath]));
        } finally {
            @unlink($iconPath);
            @unlink($extraPath);
        }

        self::assertSame('extra', $files['banner.png']);
    }

    public function testPemCertificateGivenInsteadOfP12IsExplained(): void
    {
        $pemPath = $this->createTempImage("-----BEGIN CERTIFICATE-----\nMIIB\n-----END CERTIFICATE-----\n");

        try {
            $this->assertSigningFailsWith($pemPath, 'test', 'is PEM-encoded, a PKCS#12 (.p12) file is expected');
        } finally {
            @unlink($pemPath);
        }
    }

    public function testCorruptP12IsExplained(): void
    {
        $corruptPath = $this->createTempImage(random_bytes(256));

        try {
            $this->assertSigningFailsWith($corruptPath, 'test', 'invalid or corrupt PKCS#12 file');
        } finally {
            @unlink($corruptPath);
        }
    }

    public function testWrongP12PasswordIsExplained(): void
    {
        $this->assertSigningFailsWith($this->p12Path, 'not-the-password', 'wrong password');
    }

    private function assertSigningFailsWith(string $p12Path, string $password, string $message): void
    {
        $packager = new ApplePassPackager(BuilderTestSerializerFactory::create(), new AppleCredentials(
            certificatePath: $p12Path,
            certificatePassword: $password,
            wwdrCertificatePath: $this->wwdrPath,
        ));

        $iconPath = $this->createTempImage('icon');

        try {
            $packager->package($this->createPass(), ['icon.png' => $iconPath]);
            self::fail('Expected a PackagingException.');
        } catch (PackagingException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        } finally {
            @unlink($iconPath);
        }
    }

    /**
     * @return array<string, string> file name => content
     */
    private static function unzip(string $zipContent): array
    {
        $tmpZip = tempnam(sys_get_temp_dir(), 'wallet_kit_test_zip_');
        self::assertNotFalse($tmpZip);
        file_put_contents($tmpZip, $zipContent);

        try {
            $zip = new \ZipArchive();
            self::assertTrue($zip->open($tmpZip));

            $files = [];
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $name = (string) $zip->getNameIndex($i);
                $files[$name] = (string) $zip->getFromIndex($i);
            }
            $zip->close();

            return $files;
        } finally {
            @unlink($tmpZip);
        }
    }

    /**
     * A valid, blank RGBA PNG without the GD extension.
     */
    private static function png(int $width, int $height): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', \strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $rows = str_repeat("\x00" . str_repeat("\x00", $width * 4), $height);

        return "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0))
            . $chunk('IDAT', (string) gzcompress($rows))
            . $chunk('IEND', '');
    }
}
