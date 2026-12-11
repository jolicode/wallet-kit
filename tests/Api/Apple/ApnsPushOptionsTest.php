<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Apple;

use Jolicode\WalletKit\Api\Apple\ApnsPushOptions;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApnsPushOptionsTest extends TestCase
{
    public function testToArrayUsesAUnixTimestamp(): void
    {
        $options = new ApnsPushOptions(new \DateTimeImmutable('2026-12-11 10:00:00', new \DateTimeZone('Europe/Paris')), 'balance');

        self::assertSame(['expiration' => 1796979600, 'collapseId' => 'balance'], $options->toArray());
        self::assertSame([], (new ApnsPushOptions())->toArray());
    }

    /**
     * @return iterable<string, array{ApnsPushOptions}>
     */
    public static function provideOptions(): iterable
    {
        yield 'empty' => [new ApnsPushOptions()];
        yield 'expiration' => [new ApnsPushOptions(new \DateTimeImmutable('@1765400000'))];
        yield 'collapse ID' => [new ApnsPushOptions(collapseId: 'balance')];
        yield 'deliver once' => [ApnsPushOptions::deliverOnce()];
        yield 'deliver once with a collapse ID' => [ApnsPushOptions::deliverOnce('balance')];
    }

    #[DataProvider('provideOptions')]
    public function testRoundTrip(ApnsPushOptions $options): void
    {
        $restored = ApnsPushOptions::fromArray(json_decode(json_encode($options->toArray(), \JSON_THROW_ON_ERROR), true, 512, \JSON_THROW_ON_ERROR));

        self::assertSame($options->toHeaders(), $restored->toHeaders());
        self::assertSame($options->toArray(), $restored->toArray());
    }

    /**
     * @return iterable<string, array{array<mixed>}>
     */
    public static function provideInvalidArrays(): iterable
    {
        yield 'expiration not an integer' => [['expiration' => '2026-12-11']];
        yield 'collapse ID not a string' => [['collapseId' => 12]];
        yield 'empty collapse ID' => [['collapseId' => '']];
        yield 'collapse ID too long' => [['collapseId' => str_repeat('a', 65)]];
        yield 'negative expiration' => [['expiration' => -1]];
    }

    /**
     * @param array<mixed> $data
     */
    #[DataProvider('provideInvalidArrays')]
    public function testFromArrayRejectsInvalidValues(array $data): void
    {
        $this->expectException(InvalidPayloadException::class);

        ApnsPushOptions::fromArray($data);
    }
}
