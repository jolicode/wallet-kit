<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Api\Apple;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Api\Apple\ApplePassImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApplePassImagesTest extends TestCase
{
    public function testBuildsBundleFileNames(): void
    {
        $images = (new ApplePassImages())
            ->add(ApplePassImageEnum::ICON, '/img/icon.png')
            ->add('icon', '/img/icon@2x.png', 2)
            ->add(ApplePassImageEnum::LOGO, '/img/fr/logo@3x.png', 3, 'fr')
            ->add(ApplePassImageEnum::STRIP, '/img/zh/strip.png', locale: 'zh-Hans')
            ->add(ApplePassImageEnum::PERSONALIZATION_LOGO, '/img/perso.png');

        self::assertSame([
            'icon.png' => '/img/icon.png',
            'icon@2x.png' => '/img/icon@2x.png',
            'fr.lproj/logo@3x.png' => '/img/fr/logo@3x.png',
            'zh-Hans.lproj/strip.png' => '/img/zh/strip.png',
            'personalizationLogo.png' => '/img/perso.png',
        ], $images->toArray());
    }

    /**
     * @return iterable<string, array{string, int, ?string}>
     */
    public static function provideInvalidImages(): iterable
    {
        yield 'unknown name' => ['banner', 1, null];
        yield 'scale 4' => ['icon', 4, null];
        yield 'scale 0' => ['icon', 0, null];
        yield 'path in locale' => ['icon', 1, '../fr'];
        yield 'empty locale' => ['icon', 1, ''];
    }

    #[DataProvider('provideInvalidImages')]
    public function testRejectsInvalidImages(string $name, int $scale, ?string $locale): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new ApplePassImages())->add($name, '/img.png', $scale, $locale);
    }

    public function testLocales(): void
    {
        foreach (['fr', 'en-GB', 'zh-Hans', 'pt_BR', 'zh-Hant-TW'] as $locale) {
            self::assertTrue(ApplePassImages::isValidLocale($locale), $locale);
        }

        foreach (['', 'f', 'fr/', 'fr.lproj', '../en', 'en-'] as $locale) {
            self::assertFalse(ApplePassImages::isValidLocale($locale), $locale);
        }
    }
}
