<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Bundle\Samsung\ThrottledSamsungDispatcher;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use Jolicode\WalletKit\Tests\Bundle\InMemoryPendingOperationRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class ThrottledSamsungDispatcherTest extends TestCase
{
    private function createDispatcher(InMemoryPendingOperationRepository $repository): ThrottledSamsungDispatcher
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        return new ThrottledSamsungDispatcher($bus, $repository, BuilderTestSerializerFactory::create());
    }

    public function testDispatchBulkPush(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $this->createDispatcher($repository)->dispatchBulkPush([
            ['cardId' => 'card-1', 'eventId' => 'evt-1', 'type' => 'UPDATED'],
            ['cardId' => 'card-1', 'eventId' => 'evt-2', 'type' => 'UPDATED'],
        ]);

        self::assertCount(2, $repository->enqueued);
        self::assertSame(['operationType' => 'push', 'cardId' => 'card-1', 'eventId' => 'evt-2', 'type' => 'UPDATED'], $repository->enqueued[1]->payload);
        self::assertSame($repository->enqueued[0]->batchGroupId, $repository->enqueued[1]->batchGroupId);
    }

    public function testDispatchBulkAddCardForUser(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $this->createDispatcher($repository)->dispatchBulkAddCardForUser([
            ['cardId' => 'card-1', 'cardData' => ['type' => 'loyalty'], 'account' => ['type' => 'phoneNumber', 'value' => '+33600000000']],
            ['cardId' => 'card-1', 'cardData' => ['type' => 'loyalty']],
        ]);

        self::assertSame([
            'operationType' => 'add_card_for_user',
            'cardId' => 'card-1',
            'cardData' => ['type' => 'loyalty'],
            'account' => ['type' => 'phoneNumber', 'value' => '+33600000000'],
        ], $repository->enqueued[0]->payload);
        self::assertNull($repository->enqueued[1]->payload['account']);
    }
}
