<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder\PassDesigner;

use Jolicode\WalletKit\Builder\PassDesigner\Internal\PassStringsParser;
use Jolicode\WalletKit\Builder\PassDesigner\PassDesignerTemplate;
use Jolicode\WalletKit\Exception\InvalidPassDesignerTemplateException;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

final class TemplateLoadingTest extends TestCase
{
    private const string POSTER = __DIR__ . '/../../Fixtures/PassDesigner/PosterGeneric.pkpasstemplate';

    /** @var list<string> */
    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $path) {
            @unlink($path);
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function zipLayouts(): iterable
    {
        yield 'files at the root' => [''];
        yield 'inside the template folder' => ['Membership.pkpasstemplate/'];
    }

    #[DataProvider('zipLayouts')]
    #[RequiresPhpExtension('zip')]
    public function testZippedTemplateLoads(string $prefix): void
    {
        $zip = $this->zip(self::filesOf(self::POSTER), $prefix, ['__MACOSX/._pass.json' => 'junk', $prefix . '.DS_Store' => 'junk']);

        $template = PassDesignerTemplate::load($zip);

        self::assertSame(PassTypeEnum::POSTER_GENERIC, $template->style());
        self::assertSame('1.0', $template->designerVersion());
        self::assertSame(['en', 'fr'], array_keys($template->localizations()));
        self::assertCount(6, $template->images());
        foreach ($template->images() as $name => $path) {
            self::assertFileEquals(self::POSTER . '/' . $name, $path);
        }

        // Personalized copies keep the extracted images; the last copy removes them.
        $copy = $template->withFieldValue('DOG_NAME', 'Rex');
        $directory = \dirname($template->images()['icon@2x.png']);
        unset($template);
        self::assertDirectoryExists($directory);
        self::assertFileExists($copy->images()['icon@2x.png']);
        unset($copy);
        self::assertDirectoryDoesNotExist($directory);
    }

    #[RequiresPhpExtension('zip')]
    public function testZipSlipEntryIsRejected(): void
    {
        $zip = $this->zip(self::filesOf(self::POSTER) + ['../../evil.png' => 'x']);

        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('Unsafe file name "../../evil.png"');

        PassDesignerTemplate::load($zip);
    }

    public function testNotAZipIsRejected(): void
    {
        $file = $this->temporaryFile('not a zip');

        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('neither a .pkpasstemplate directory nor a ZIP archive');

        PassDesignerTemplate::load($file);
    }

    public function testMissingPathIsRejected(): void
    {
        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('No Pass Designer template at');

        PassDesignerTemplate::load(__DIR__ . '/missing.pkpasstemplate');
    }

    public function testDirectoryWithoutPassJsonIsRejected(): void
    {
        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('has no pass.json');

        PassDesignerTemplate::load(__DIR__);
    }

    #[RequiresPhpExtension('zip')]
    public function testInvalidPassJsonIsRejected(): void
    {
        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('is not valid JSON');

        PassDesignerTemplate::load($this->zip(['pass.json' => '{"formatVersion":']));
    }

    #[RequiresPhpExtension('zip')]
    public function testInvalidPassContentIsRejected(): void
    {
        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('requires the "serialNumber" key');

        PassDesignerTemplate::load($this->zip(['pass.json' => '{"formatVersion":1,"passTypeIdentifier":"p","teamIdentifier":"t","organizationName":"o","description":"d","generic":{}}']));
    }

    public function testStringsParserReadsAppleSyntax(): void
    {
        $strings = PassStringsParser::parse(<<<'STRINGS'
            /* Multi-line
               comment */
            "greeting" = "Hello \"friend\"\nwelcome"; // trailing comment
            unquoted_key = "Caf\U00e9 \UD83D\UDC36";
            "tab" = "a\tb\\c";
            STRINGS, 'en.lproj/pass.strings');

        self::assertSame([
            'greeting' => "Hello \"friend\"\nwelcome",
            'unquoted_key' => 'Café 🐶',
            'tab' => "a\tb\\c",
        ], $strings);
    }

    public function testStringsParserReadsUtf16(): void
    {
        $content = "\xFF\xFE" . mb_convert_encoding('"key" = "Größe";', 'UTF-16LE', 'UTF-8');

        self::assertSame(['key' => 'Größe'], PassStringsParser::parse($content, 'de.lproj/pass.strings'));
    }

    public function testStringsParserReportsTheLine(): void
    {
        $this->expectException(InvalidPassDesignerTemplateException::class);
        $this->expectExceptionMessage('Syntax error in "fr.lproj/pass.strings" on line 2: expected ";"');

        PassStringsParser::parse("\"a\" = \"b\";\n\"c\" = \"d\"\n", 'fr.lproj/pass.strings');
    }

    /**
     * @return array<string, string> file name in the template => content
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
     * @param array<string, string> $files template file name => content, stored under $prefix
     * @param array<string, string> $extra archive entry name => content
     */
    private function zip(array $files, string $prefix = '', array $extra = []): string
    {
        $path = $this->temporaryFile('');
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::OVERWRITE));
        foreach ($files as $name => $content) {
            $zip->addFromString($prefix . $name, $content);
        }
        foreach ($extra as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    private function temporaryFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'wallet_kit_template_');
        self::assertNotFalse($path);
        file_put_contents($path, $content);
        $this->cleanup[] = $path;

        return $path;
    }
}
