<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder\PassDesigner;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Builder\GiftCard\GiftCardWalletBuilder;
use Jolicode\WalletKit\Builder\PassDesigner\ArrayImageUrlResolver;
use Jolicode\WalletKit\Builder\PassDesigner\Internal\PassStringsParser;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerTemplate;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerVerticalEnum;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Exception\InvalidPassDesignerTemplateException;
use Jolicode\WalletKit\Exception\WalletKitException;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTagType\CurrencyAmount;
use Jolicode\WalletKit\Pass\Samsung\Model\Coupon\CouponAttributes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * Lifetime of extracted images, isolation between builds, layering of semantic tags and pass.json validation.
 */
final class TemplateHardeningTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../Fixtures/PassDesigner/';

    /** @var list<string> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->cleanup) as $path) {
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
    }

    #[RequiresPhpExtension('zip')]
    public function testImagesOutliveTheTemplateThroughTheImageListAndTheBuilder(): void
    {
        $template = PassDesignerTemplate::load($this->zip(self::filesOf(self::FIXTURES . 'PosterGeneric.pkpasstemplate')));
        $images = $template->appleImages();
        $builder = $template->toBuilder($this->context());
        $directory = \dirname($template->images()['icon@2x.png']);

        unset($template);
        gc_collect_cycles();
        foreach ($images->toArray() as $path) {
            self::assertFileExists($path);
        }

        unset($images);
        gc_collect_cycles();
        self::assertDirectoryExists($directory, 'The builder keeps the images too.');

        unset($builder);
        gc_collect_cycles();
        self::assertDirectoryDoesNotExist($directory);
    }

    #[RequiresPhpExtension('zip')]
    public function testUnserializedTemplateOwnsACopyOfTheImages(): void
    {
        $template = PassDesignerTemplate::load($this->zip(self::filesOf(self::FIXTURES . 'PosterGeneric.pkpasstemplate')));
        $copy = unserialize(serialize($template->withFieldValue('DOG_NAME', 'Rex')));
        self::assertInstanceOf(PassDesignerTemplate::class, $copy);

        $original = \dirname($template->images()['icon@2x.png']);
        unset($template);
        gc_collect_cycles();
        self::assertDirectoryDoesNotExist($original);

        self::assertSame(['background@2x.png', 'background@3x.png', 'fr.lproj/background@2x.png', 'icon@2x.png', 'icon@3x.png', 'primaryLogo@2x.png'], array_keys($copy->images()));
        foreach ($copy->images() as $name => $path) {
            self::assertFileEquals(self::FIXTURES . 'PosterGeneric.pkpasstemplate/' . $name, $path);
        }
        self::assertSame('Rex', $copy->field('DOG_NAME')->value);
        self::assertSame(['en', 'fr'], array_keys($copy->localizations()));
    }

    #[RequiresPhpExtension('zip')]
    public function testTheTemporaryDirectoryCannotBeSerializedOnItsOwn(): void
    {
        $template = PassDesignerTemplate::load($this->zip(self::filesOf(self::FIXTURES . 'PosterGeneric.pkpasstemplate')));

        $this->expectException(WalletKitException::class);
        serialize($template->temporaryDirectory());
    }

    public function testBuildsDoNotShareTheTemplateObjects(): void
    {
        $builder = $this->load('StoreCard')->toBuilder($this->context(), $this->urls());

        $first = $builder->build()->apple();
        $first->structure->primaryFields[0]->value = 'changed';
        $first->semantics->membershipProgramName = 'changed';

        $second = $builder->build()->apple();
        self::assertSame(12.5, $second->structure->primaryFields[0]->value);
        self::assertSame('Coffee Rewards', $second->semantics?->membershipProgramName);
    }

    public function testSemanticTagsLayerTemplateThenVerticalThenExplicit(): void
    {
        $builder = $this->load('StoreCard')->toBuilder($this->context(), as: PassDesignerVerticalEnum::GIFT_CARD);
        self::assertInstanceOf(GiftCardWalletBuilder::class, $builder);

        $semantics = $builder->withBalanceMicros(20_000_000, 'EUR')->build()->apple()->semantics;
        self::assertSame('20', $semantics?->balance?->amount, 'Vertical setters override the template.');
        self::assertSame('Coffee Rewards', $semantics->membershipProgramName, 'Other template tags are kept.');

        $semantics = $builder->withAppleSemantics(new SemanticTags(balance: new CurrencyAmount('30', 'EUR')))->build()->apple()->semantics;
        self::assertSame('30', $semantics?->balance?->amount, 'withAppleSemantics() wins over both.');
    }

    public function testBuilderSettersOverrideTemplateAppleKeys(): void
    {
        $built = $this->load('StoreCard')->toBuilder($this->context(), $this->urls())
            ->withAppleLogoText('From the builder')
            ->withAppleSharingProhibited(true)
            ->build();

        self::assertSame('From the builder', $built->apple()->logoText);
        self::assertTrue($built->apple()->sharingProhibited);

        self::assertSame('Coffee Co.', $this->load('StoreCard')->toBuilder($this->context(), $this->urls())->build()->apple()->logoText, 'The template value is the default.');
    }

    public function testWithoutLocaleTheDefaultLocalizationIsShown(): void
    {
        $object = $this->load('PosterGeneric')->toBuilder($this->context())->build()->google()->passObject;
        self::assertInstanceOf(GenericObject::class, $object);

        $headers = [];
        foreach ($object->textModulesData ?? [] as $module) {
            $headers[(string) $module->id] = $module->header;
        }
        self::assertSame('Member ID', $headers['DOG_ID']);
    }

    public function testSamsungMainImageFallsBackToTheLogo(): void
    {
        $built = $this->load('Coupon')->withoutImage(ApplePassImageEnum::STRIP)
            ->toBuilder($this->context(), new ArrayImageUrlResolver(['logo' => 'https://cdn.example.com/logo.png']))
            ->withAppleExpiration('2030-01-01T00:00:00+00:00')
            ->build();

        $attributes = $built->samsung()->data[0]->attributes;
        self::assertInstanceOf(CouponAttributes::class, $attributes);
        self::assertSame('https://cdn.example.com/logo.png', $attributes->mainImg);
    }

    public function testFlightWithoutDepartureNamesTheMissingTag(): void
    {
        $pass = $this->load('BoardingPass')->pass();
        \assert(null !== $pass->semantics);
        $pass->semantics->originalDepartureDate = null;
        $template = PassDesignerTemplate::fromPass($pass, ['logo@2x.png' => self::FIXTURES . 'BoardingPass.pkpasstemplate/logo@2x.png']);

        try {
            $template->toBuilder($this->context(), $this->urls())->build();
            self::fail('Google Wallet needs the departure.');
        } catch (InvalidPassDesignerTemplateException $e) {
            self::assertStringContainsString('originalDepartureDate', $e->getMessage());
            self::assertStringContainsString('withLocalScheduledDepartureDateTime()', $e->getMessage());
        }

        $samsungOnly = (new WalletPlatformContext())->withSamsung(refId: 'ref-1', appLinkLogo: 'https://example.com/app-logo.png', appLinkName: 'App', appLinkData: 'https://example.com/app', providerName: 'Provider');
        $built = $template->toBuilder($samsungOnly, $this->urls())->build();

        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('no departure date for Samsung Wallet');
        $built->samsung();
    }

    public function testTransitWithoutSeatNamesTheSetter(): void
    {
        $pass = $this->load('Train')->pass();
        \assert(null !== $pass->semantics);
        $pass->semantics->seats = null;
        $built = PassDesignerTemplate::fromPass($pass, ['logo@2x.png' => self::FIXTURES . 'Train.pkpasstemplate/logo@2x.png'])->toBuilder($this->context(), $this->urls())->build();

        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('withSeatNumber()');
        $built->samsung();
    }

    public function testTransitCarriageAndPlatformCompleteAValidGoogleTicketLegOnly(): void
    {
        $pass = $this->load('Train')->pass();
        \assert(null !== $pass->semantics);
        $pass->semantics->carNumber = '7';
        $pass->semantics->departurePlatform = '3B';
        $images = ['logo@2x.png' => self::FIXTURES . 'Train.pkpasstemplate/logo@2x.png'];

        $object = PassDesignerTemplate::fromPass($pass, $images)->toBuilder($this->context(), $this->urls())->build()->google()->passObject;
        self::assertInstanceOf(TransitObject::class, $object);
        self::assertSame('7', $object->ticketLeg?->carriage);
        self::assertSame('3B', $object->ticketLeg->platform);

        $pass->semantics->originalDepartureDate = null;
        $object = PassDesignerTemplate::fromPass($pass, $images)->toBuilder($this->context(), $this->urls())->build()->google()->passObject;
        self::assertInstanceOf(TransitObject::class, $object);
        self::assertNull($object->ticketLeg, 'Without a departure time Google rejects the leg, so carriage and platform must not create one.');
    }

    public function testUnknownEnumValuesFromANewerDesignerAreSkipped(): void
    {
        $directory = $this->directory([
            'pass.json' => json_encode([
                'formatVersion' => 1, 'passTypeIdentifier' => 'p', 'teamIdentifier' => 't', 'serialNumber' => 's', 'organizationName' => 'o', 'description' => 'd',
                'generic' => ['primaryFields' => [[
                    'key' => 'name', 'value' => 'Rex', 'textAlignment' => 'PKTextAlignmentFuture',
                    'dataDetectorTypes' => ['PKDataDetectorTypeFuture', 'PKDataDetectorTypeLink'],
                ]]],
            ], \JSON_THROW_ON_ERROR),
        ]);

        $template = PassDesignerTemplate::load($directory);
        $field = $template->field('name');

        self::assertNull($field->textAlignment);
        self::assertCount(1, $field->dataDetectorTypes ?? []);
        self::assertCount(2, $template->warnings());
        self::assertStringContainsString('PKTextAlignmentFuture', $template->warnings()[0]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPassJson(): iterable
    {
        $base = '"passTypeIdentifier":"p","teamIdentifier":"t","serialNumber":"s","organizationName":"o","description":"d"';
        yield 'huge formatVersion' => ['{"formatVersion":1e300,' . $base . ',"generic":{}}', '"formatVersion" must be an integer'];
        yield 'string formatVersion' => ['{"formatVersion":"1",' . $base . ',"generic":{}}', '"formatVersion" must be an integer'];
        yield 'style is not an object' => ['{"formatVersion":1,' . $base . ',"eventTicket":false}', '"eventTicket" must be an object'];
        yield 'style is a list' => ['{"formatVersion":1,' . $base . ',"generic":[]}', '"generic" must be an object'];
        yield 'userInfo is a list' => ['{"formatVersion":1,' . $base . ',"generic":{},"userInfo":[1,2]}', '"userInfo" must be an object'];
        yield 'not an object' => ['[1]', 'must be a JSON object'];
    }

    #[DataProvider('invalidPassJson')]
    public function testInvalidPassJsonShapesAreRejected(string $json, string $message): void
    {
        $directory = $this->directory(['pass.json' => $json]);

        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage($message);

        PassDesignerTemplate::load($directory);
    }

    public function testUtf8BomIsIgnored(): void
    {
        $json = "\xEF\xBB\xBF" . '{"formatVersion":1,"passTypeIdentifier":"p","teamIdentifier":"t","serialNumber":"s","organizationName":"o","description":"d","generic":{},"userInfo":{}}';

        self::assertSame('o', PassDesignerTemplate::load($this->directory(['pass.json' => $json]))->pass()->organizationName);
    }

    public function testOversizedDirectoryImageIsRejected(): void
    {
        $directory = $this->directory([
            'pass.json' => (string) file_get_contents(self::FIXTURES . 'Generic.pkpasstemplate/pass.json'),
            'icon@2x.png' => '',
        ]);
        $handle = fopen($directory . '/icon@2x.png', 'r+');
        self::assertNotFalse($handle);
        ftruncate($handle, 10 * 1024 * 1024 + 1);
        fclose($handle);

        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('"icon@2x.png" is missing or larger than');

        PassDesignerTemplate::load($directory);
    }

    public function testUnknownImageNamesThrowLibraryExceptions(): void
    {
        $this->expectException(InvalidPassDesignerTemplateException::class);

        $this->load('Generic')->withoutImage('banner');
    }

    public function testStringsParserReadsOctalEscapes(): void
    {
        self::assertSame(['key' => "A\0B", 'accent' => 'é'], PassStringsParser::parse('"key" = "\101\0\102"; "accent" = "\351";', 'pass.strings'));
    }

    public function testBackgroundIsLargerOnlyOnPosterPasses(): void
    {
        self::assertSame([180, 220], [ApplePassImageEnum::BACKGROUND->maxWidth(), ApplePassImageEnum::BACKGROUND->maxHeight()]);
        self::assertSame([345, 505], [ApplePassImageEnum::BACKGROUND->maxWidth(posterPass: true), ApplePassImageEnum::BACKGROUND->maxHeight(posterPass: true)]);
    }

    private function load(string $name): PassDesignerTemplate
    {
        return PassDesignerTemplate::load(self::FIXTURES . $name . '.pkpasstemplate');
    }

    private function urls(): ArrayImageUrlResolver
    {
        return new ArrayImageUrlResolver(['logo' => 'https://cdn.example.com/logo.png', 'icon' => 'https://cdn.example.com/icon.png']);
    }

    private function context(): WalletPlatformContext
    {
        return (new WalletPlatformContext())
            ->withApple(teamIdentifier: 'TEAM123456', passTypeIdentifier: 'pass.com.example.context', serialNumber: 'SN-42', organizationName: 'Context Org', description: 'Context description')
            ->withGoogle(classId: '3388000000012345.class', objectId: '3388000000012345.object')
            ->withSamsung(refId: 'ref-1', appLinkLogo: 'https://example.com/app-logo.png', appLinkName: 'Example App', appLinkData: 'https://example.com/app', providerName: 'Example Provider');
    }

    /**
     * @param array<string, string> $files
     */
    private function directory(array $files): string
    {
        $directory = sys_get_temp_dir() . '/wallet_kit_hardening_' . bin2hex(random_bytes(6));
        mkdir($directory);
        $this->cleanup[] = $directory;
        foreach ($files as $name => $content) {
            file_put_contents($directory . '/' . $name, $content);
            $this->cleanup[] = $directory . '/' . $name;
        }

        return $directory;
    }

    /**
     * @return array<string, string>
     */
    private static function filesOf(string $directory): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            \assert($file instanceof \SplFileInfo);
            $files[substr($file->getPathname(), \strlen($directory) + 1)] = (string) file_get_contents($file->getPathname());
        }

        return $files;
    }

    /**
     * @param array<string, string> $files
     */
    private function zip(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wallet_kit_template_');
        self::assertNotFalse($path);
        $this->cleanup[] = $path;
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }
}
