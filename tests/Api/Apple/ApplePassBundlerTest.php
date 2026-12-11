<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Apple;

use Jolicode\WalletKit\Api\Apple\ApplePassBundler;
use Jolicode\WalletKit\Exception\Api\PackagingException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApplePassBundlerTest extends TestCase
{
    public function testListOfPassesIsZippedWithGeneratedNames(): void
    {
        $bundle = (new ApplePassBundler())->bundle([self::pkpass('one'), self::pkpass('two')]);

        self::assertSame(['pass-1.pkpass' => self::pkpass('one'), 'pass-2.pkpass' => self::pkpass('two')], self::unzip($bundle));
    }

    public function testNamedPassesKeepTheirNames(): void
    {
        $bundle = (new ApplePassBundler())->bundle(['ticket-A1.pkpass' => self::pkpass('a1'), 'ticket-A2.pkpass' => self::pkpass('a2')]);

        self::assertSame(['ticket-A1.pkpass', 'ticket-A2.pkpass'], array_keys(self::unzip($bundle)));
    }

    public function testTenPassesAreAccepted(): void
    {
        $bundle = (new ApplePassBundler())->bundle(array_fill(0, 10, self::pkpass('x')));

        self::assertCount(10, self::unzip($bundle));
    }

    /**
     * @return iterable<string, array{array<array-key, string>, string}>
     */
    public static function provideInvalidBundles(): iterable
    {
        yield 'empty' => [[], 'between 1 and 10 passes, 0 given'];
        yield 'eleven passes' => [array_fill(0, 11, self::pkpass('x')), 'between 1 and 10 passes, 11 given'];
        yield 'not a zip' => [['not a pass'], 'is not a .pkpass archive'];
        yield 'wrong extension' => [['ticket.zip' => self::pkpass('x')], 'Invalid pass file name "ticket.zip"'];
        yield 'path' => [['../ticket.pkpass' => self::pkpass('x')], 'Invalid pass file name'];
        yield 'case-insensitive duplicate' => [['A.pkpass' => self::pkpass('x'), 'a.PKPASS' => self::pkpass('y')], 'Duplicate pass file name "a.PKPASS"'];
    }

    /**
     * @param array<array-key, string> $pkpasses
     */
    #[DataProvider('provideInvalidBundles')]
    public function testInvalidBundlesAreRejected(array $pkpasses, string $message): void
    {
        $this->expectException(PackagingException::class);
        $this->expectExceptionMessage($message);

        (new ApplePassBundler())->bundle($pkpasses);
    }

    private static function pkpass(string $marker): string
    {
        // Only the ZIP magic number matters to the bundler.
        return "PK\x03\x04" . $marker;
    }

    /**
     * @return array<string, string>
     */
    private static function unzip(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'wallet_kit_pkpasses_') ?: '';
        file_put_contents($path, $content);

        try {
            $zip = new \ZipArchive();
            self::assertTrue($zip->open($path));

            $files = [];
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
            }
            $zip->close();

            return $files;
        } finally {
            @unlink($path);
        }
    }
}
