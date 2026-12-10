<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Apple;

use Jolicode\WalletKit\Api\Apple\ApplePassPackager;
use Jolicode\WalletKit\Api\Apple\ApplePassPackagerRegistry;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Exception\Api\UnknownPassTypeIdentifierException;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use PHPUnit\Framework\TestCase;

final class ApplePassPackagerRegistryTest extends TestCase
{
    private static function packager(): ApplePassPackager
    {
        // The certificate is only read when signing: a fake path is fine here.
        return new ApplePassPackager(BuilderTestSerializerFactory::create(), new AppleCredentials('/nonexistent.p12', ''));
    }

    public function testExplicitPassTypeWinsOverDefault(): void
    {
        $default = self::packager();
        $loyalty = self::packager();
        $registry = new ApplePassPackagerRegistry(['pass.com.example.loyalty' => $loyalty], $default, 'pass.com.example.event');

        self::assertSame($loyalty, $registry->get('pass.com.example.loyalty'));
        self::assertSame($default, $registry->get('pass.com.example.event'));
        self::assertTrue($registry->has('pass.com.example.loyalty'));
        self::assertFalse($registry->has('pass.com.example.other'));
    }

    public function testUnknownPassTypeThrows(): void
    {
        $registry = new ApplePassPackagerRegistry([], self::packager(), 'pass.com.example.event');

        $this->expectException(UnknownPassTypeIdentifierException::class);

        $registry->get('pass.com.example.other');
    }

    public function testDefaultWithoutIdentifierSignsAnyPassType(): void
    {
        $default = self::packager();
        $registry = new ApplePassPackagerRegistry([], $default);

        self::assertSame($default, $registry->get('pass.anything'));
        self::assertTrue($registry->has('pass.anything'));
    }

    public function testEmptyRegistryKnowsNothing(): void
    {
        $registry = new ApplePassPackagerRegistry();

        self::assertFalse($registry->has('pass.anything'));
        $this->expectException(UnknownPassTypeIdentifierException::class);
        $registry->get('pass.anything');
    }
}
