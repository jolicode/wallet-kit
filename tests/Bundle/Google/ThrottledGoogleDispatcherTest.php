<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Google;

use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Bundle\Google\ThrottledGoogleDispatcher;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use Jolicode\WalletKit\Tests\Bundle\InMemoryPendingOperationRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class ThrottledGoogleDispatcherTest extends TestCase
{
    public function testDispatchBulkMessageEnqueuesOneAddMessagePerResource(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->with(self::isInstanceOf(ProcessPendingOperationsMessage::class))
            ->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $dispatcher = new ThrottledGoogleDispatcher($bus, $repository, BuilderTestSerializerFactory::create());
        $batchId = $dispatcher->dispatchBulkMessage(GoogleVerticalEnum::LOYALTY, ['issuer.a', 'issuer.b'], new Message(header: 'Hi', body: 'Double points'));

        self::assertCount(2, $repository->enqueued);
        self::assertSame($batchId, $repository->enqueued[0]->batchGroupId);
        self::assertSame([
            'operationType' => 'add_message',
            'vertical' => 'loyalty',
            'target' => 'object',
            'resourceId' => 'issuer.b',
            'message' => ['header' => 'Hi', 'body' => 'Double points'],
        ], $repository->enqueued[1]->payload);
    }

    public function testEmptyBulkCallsQueueAndDispatchNothing(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        $dispatcher = new ThrottledGoogleDispatcher($bus, $repository, BuilderTestSerializerFactory::create());

        $dispatcher->dispatchBulkMessage(GoogleVerticalEnum::LOYALTY, [], new Message(header: 'Hi'));
        $dispatcher->dispatchBulkCreateOrUpdate([]);
        $dispatcher->dispatchBulkOperation([], 'patch_object', ['state']);

        self::assertSame([], $repository->enqueueCallSizes);
    }

    public function testDispatchBulkMessageRejectsUnknownTarget(): void
    {
        $dispatcher = new ThrottledGoogleDispatcher($this->createStub(MessageBusInterface::class), new InMemoryPendingOperationRepository(), BuilderTestSerializerFactory::create());

        $this->expectException(\InvalidArgumentException::class);

        $dispatcher->dispatchBulkMessage(GoogleVerticalEnum::LOYALTY, ['issuer.a'], new Message(header: 'x'), 'issuer');
    }

    private static function pair(): GoogleWalletPair
    {
        return new GoogleWalletPair(
            GoogleVerticalEnum::GENERIC,
            new GenericClass(id: 'issuer.genericClass'),
            new GenericObject(id: 'issuer.genericObject', classId: 'issuer.genericClass'),
        );
    }

    public function testDispatchBulkPatchStoresTheFields(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        (new ThrottledGoogleDispatcher($bus, $repository, BuilderTestSerializerFactory::create()))->dispatchBulkOperation([self::pair()], 'patch_object', ['state']);

        self::assertCount(1, $repository->enqueued);
        self::assertSame('patch_object', $repository->enqueued[0]->payload['operationType']);
        self::assertSame(['state'], $repository->enqueued[0]->payload['fields']);
    }

    /**
     * @return iterable<string, array{string, list<mixed>|null, string}>
     */
    public static function provideInvalidOperations(): iterable
    {
        yield 'unknown type' => ['delete_class', null, 'Unknown Google operation type "delete_class"'];
        yield 'add_message is not a pair operation' => ['add_message', null, 'Unknown Google operation type "add_message"'];
        yield 'patch without fields' => ['patch_class', null, 'requires a non-empty list'];
        yield 'patch with empty fields' => ['patch_object', [], 'requires a non-empty list'];
        yield 'patch with an empty field name' => ['patch_object', ['state', ''], 'must be non-empty strings'];
        yield 'patch with a non-string field' => ['patch_object', [42], 'must be non-empty strings'];
        yield 'fields on a non-patch operation' => ['update_object', ['state'], 'only applies to patch_class and patch_object'];
    }

    /**
     * @param list<mixed>|null $fields
     */
    #[DataProvider('provideInvalidOperations')]
    public function testInvalidOperationsAreRejectedBeforeAnythingIsQueued(string $operationType, ?array $fields, string $expectedMessage): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        $dispatcher = new ThrottledGoogleDispatcher($bus, $repository, BuilderTestSerializerFactory::create());

        try {
            $dispatcher->dispatchBulkOperation([self::pair()], $operationType, $fields);
            self::fail('An InvalidArgumentException was expected.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString($expectedMessage, $e->getMessage());
        }

        self::assertSame([], $repository->enqueued);
    }
}
