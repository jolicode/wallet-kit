<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass;

use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TimeInterval;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use PHPUnit\Framework\TestCase;

/**
 * Models with only optional properties encode as JSON objects ({}), never as lists ([]), when empty.
 */
final class EmptyObjectEncodingTest extends TestCase
{
    public function testEmptyGoogleTimeIntervalEncodesAsAnObject(): void
    {
        $serializer = WalletSerializerFactory::create();

        self::assertSame('{}', json_encode($serializer->normalize(new TimeInterval())));
    }

    public function testEmptyAppleNestedModelEncodesAsAnObject(): void
    {
        $serializer = WalletSerializerFactory::create();

        self::assertSame('{}', json_encode($serializer->normalize(new SemanticTags())));
    }

    public function testEmptyNestedModelsRoundTrip(): void
    {
        $serializer = WalletSerializerFactory::create();

        self::assertEquals(new TimeInterval(), $serializer->denormalize($serializer->normalize(new TimeInterval()), TimeInterval::class));
        self::assertEquals(new SemanticTags(), $serializer->denormalize($serializer->normalize(new SemanticTags()), SemanticTags::class));
    }

    public function testValidityWindowWithoutBoundsIsLeftOut(): void
    {
        $context = (new WalletPlatformContext())->withGoogle('3388000000012345.class', '3388000000012345.object', issuerName: 'ACME');

        $pair = WalletPass::generic($context)
            ->withGoogleValidityWindow('2026-01-01T00:00:00Z', null)
            ->withGoogleValidityWindow(null, null)
            ->build()
            ->google();

        $object = WalletSerializerFactory::create()->normalize($pair->passObject);
        self::assertIsArray($object);
        self::assertArrayNotHasKey('validTimeInterval', $object);
    }
}
