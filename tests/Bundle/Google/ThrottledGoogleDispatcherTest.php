<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Google;

use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Bundle\Google\ThrottledGoogleDispatcher;
use Jolicode\WalletKit\Bundle\Messenger\ProcessPendingOperationsMessage;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use Jolicode\WalletKit\Tests\Bundle\InMemoryPendingOperationRepository;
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

    public function testDispatchBulkMessageRejectsUnknownTarget(): void
    {
        $dispatcher = new ThrottledGoogleDispatcher($this->createStub(MessageBusInterface::class), new InMemoryPendingOperationRepository(), BuilderTestSerializerFactory::create());

        $this->expectException(\InvalidArgumentException::class);

        $dispatcher->dispatchBulkMessage(GoogleVerticalEnum::LOYALTY, ['issuer.a'], new Message(header: 'x'), 'issuer');
    }
}
