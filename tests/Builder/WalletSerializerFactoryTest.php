<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

final class WalletSerializerFactoryTest extends TestCase
{
    public function testEveryPassNormalizerIsRegistered(): void
    {
        $serializer = WalletSerializerFactory::create();
        $registered = [];
        foreach ((new \ReflectionProperty($serializer, 'normalizers'))->getValue($serializer) as $normalizer) {
            $registered[$normalizer::class] = true;
        }

        $root = \dirname(__DIR__, 2) . '/src/Pass';
        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!str_ends_with($file->getFilename(), 'Normalizer.php')) {
                continue;
            }
            $relative = substr($file->getPathname(), \strlen($root) + 1, -4);
            $class = 'Jolicode\\WalletKit\\Pass\\' . str_replace('/', '\\', $relative);
            if (!is_subclass_of($class, NormalizerInterface::class)) {
                continue;
            }
            if (!\array_key_exists($class, $registered)) {
                $missing[] = $class;
            }
        }

        self::assertSame([], $missing, 'Normalizers missing from WalletSerializerFactory');
    }
}
