<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Bundle\Samsung\ThrottledSamsungDispatcher;
use Jolicode\WalletKit\Exception\WalletKitException;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Tests\Builder\BuilderTestSerializerFactory;
use Jolicode\WalletKit\Tests\Bundle\InMemoryPendingOperationRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

final class ThrottledSamsungDispatcherTest extends TestCase
{
    /**
     * @param list<string> $allowedCallbackHosts
     */
    private function createDispatcher(InMemoryPendingOperationRepository $repository, array $allowedCallbackHosts = SamsungServerEndpoint::DEFAULT_ALLOWED_HOSTS): ThrottledSamsungDispatcher
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        return new ThrottledSamsungDispatcher($bus, $repository, BuilderTestSerializerFactory::create(), $allowedCallbackHosts);
    }

    public function testDispatchBulkPush(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $this->createDispatcher($repository)->dispatchBulkPush([
            ['cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => 'UPDATED', 'cc2' => 'fr'],
            ['cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-2', 'state' => 'EXPIRED', 'callback' => 'https://us-tsapi.walletsvc.samsung.com'],
        ]);

        self::assertCount(2, $repository->enqueued);
        self::assertSame(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-2', 'state' => 'EXPIRED', 'callback' => 'https://us-tsapi.walletsvc.samsung.com'], $repository->enqueued[1]->payload);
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

    public function testDispatchBulkPushNormalizesEnums(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $this->createDispatcher($repository)->dispatchBulkPush([
            ['cardId' => 'card-1', 'cardType' => CardTypeEnum::COUPON, 'refId' => 'ref-1', 'state' => CardStateEnum::UPDATED, 'fields' => ['balance'], 'cc2' => 'fr'],
        ]);

        self::assertSame(['operationType' => 'push', 'cardId' => 'card-1', 'cardType' => 'coupon', 'refId' => 'ref-1', 'state' => 'UPDATED', 'fields' => ['balance'], 'cc2' => 'fr'], $repository->enqueued[0]->payload);
    }

    public function testDispatchBulkUpdateCardForUser(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $this->createDispatcher($repository)->dispatchBulkUpdateCardForUser([
            ['cardId' => 'card-1', 'cardData' => ['card' => ['type' => 'loyalty', 'data' => [['refId' => 'ref-1']]]]],
            ['cardId' => 'card-2', 'cardData' => ['type' => 'loyalty']],
        ]);

        self::assertCount(2, $repository->enqueued);
        self::assertSame([
            'operationType' => 'update_card_for_user',
            'cardId' => 'card-1',
            'cardData' => ['card' => ['type' => 'loyalty', 'data' => [['refId' => 'ref-1']]]],
        ], $repository->enqueued[0]->payload);
        self::assertSame($repository->enqueued[0]->batchGroupId, $repository->enqueued[1]->batchGroupId);
    }

    public function testCallbackHostsCanBeConfigured(): void
    {
        $repository = new InMemoryPendingOperationRepository();

        $this->createDispatcher($repository, ['wallet.example.com'])->dispatchBulkPush([['cardId' => 'c', 'cardType' => 'coupon', 'refId' => 'r', 'state' => 'UPDATED', 'callback' => 'https://wallet.example.com']]);

        self::assertCount(1, $repository->enqueued);
    }

    public function testDispatchBulkCancel(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $this->createDispatcher($repository)->dispatchBulkCancel([
            ['cardId' => 'card-1', 'cardType' => CardTypeEnum::TICKET, 'entries' => [['eventId' => 'event-1', 'state' => CardStateEnum::EXPIRED]], 'cc2' => 'fr'],
        ]);

        self::assertCount(1, $repository->enqueued);
        self::assertSame([
            'operationType' => 'cancel',
            'cardId' => 'card-1',
            'cardType' => 'ticket',
            'entries' => [['eventId' => 'event-1', 'state' => 'EXPIRED']],
            'cc2' => 'fr',
        ], $repository->enqueued[0]->payload);
    }

    public function testDispatchBulkSendNotification(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $this->createDispatcher($repository)->dispatchBulkSendNotification([
            ['cardId' => 'card-1', 'templateId' => 'tpl-1', 'refIds' => ['ref-1'], 'callback' => 'https://us-tsapi.walletsvc.samsung.com'],
        ]);

        self::assertSame([
            'operationType' => 'send_notification',
            'cardId' => 'card-1',
            'templateId' => 'tpl-1',
            'refIds' => ['ref-1'],
            'variables' => [],
            'callback' => 'https://us-tsapi.walletsvc.samsung.com',
        ], $repository->enqueued[0]->payload);
    }

    /**
     * @return iterable<string, array{string, list<array<string, mixed>>, string}>
     */
    public static function provideInvalidBulkOperations(): iterable
    {
        yield 'cancel without server endpoint' => ['dispatchBulkCancel', [['cardId' => 'c', 'cardType' => 'ticket', 'entries' => [['eventId' => 'e']]]], 'needs "cc2" or "callback"'];
        yield 'cancel without entries' => ['dispatchBulkCancel', [['cardId' => 'c', 'cardType' => 'ticket', 'cc2' => 'fr']], 'Missing "entries"'];
        yield 'cancel with empty entries' => ['dispatchBulkCancel', [['cardId' => 'c', 'cardType' => 'ticket', 'entries' => [], 'cc2' => 'fr']], '"entries" of Samsung cancellation #0 must be a non-empty list'];
        yield 'cancel nothing' => ['dispatchBulkCancel', [], 'At least one Samsung cancellation'];
        yield 'notification without template' => ['dispatchBulkSendNotification', [['cardId' => 'c', 'refIds' => ['r'], 'cc2' => 'fr']], 'Missing "templateId"'];
        yield 'notification with empty refIds' => ['dispatchBulkSendNotification', [['cardId' => 'c', 'templateId' => 't', 'refIds' => [], 'cc2' => 'fr']], '"refIds" of Samsung notification #0 must be a non-empty list'];
        yield 'notification without server endpoint' => ['dispatchBulkSendNotification', [['cardId' => 'c', 'templateId' => 't', 'refIds' => ['r']]], 'needs "cc2" or "callback"'];
        yield 'push nothing' => ['dispatchBulkPush', [], 'At least one Samsung update'];
        yield 'push without refId' => ['dispatchBulkPush', [['cardId' => 'c', 'cardType' => 'coupon', 'state' => 'UPDATED', 'cc2' => 'fr']], 'Missing "refId"'];
        yield 'push without server endpoint' => ['dispatchBulkPush', [['cardId' => 'c', 'cardType' => 'coupon', 'refId' => 'r', 'state' => 'UPDATED']], 'needs "cc2" or "callback"'];
        yield 'push MIGRATED' => ['dispatchBulkPush', [['cardId' => 'c', 'cardType' => 'coupon', 'refId' => 'r', 'state' => CardStateEnum::MIGRATED, 'cc2' => 'fr']], 'state "MIGRATED"'];
        yield 'push CANCELED' => ['dispatchBulkPush', [['cardId' => 'c', 'cardType' => 'coupon', 'refId' => 'r', 'state' => 'CANCELED', 'cc2' => 'fr']], 'state "CANCELED"'];
        yield 'push unknown state' => ['dispatchBulkPush', [['cardId' => 'c', 'cardType' => 'coupon', 'refId' => 'r', 'state' => 'GONE', 'cc2' => 'fr']], 'state "GONE"'];
        yield 'push unknown card type' => ['dispatchBulkPush', [['cardId' => 'c', 'cardType' => 'nope', 'refId' => 'r', 'state' => 'UPDATED', 'cc2' => 'fr']], 'card type "nope"'];
        yield 'push to attacker callback' => ['dispatchBulkPush', [['cardId' => 'c', 'cardType' => 'coupon', 'refId' => 'r', 'state' => 'UPDATED', 'callback' => 'https://attacker.example']], 'host "attacker.example" is not allowed'];
        yield 'push with invalid cc2' => ['dispatchBulkPush', [['cardId' => 'c', 'cardType' => 'coupon', 'refId' => 'r', 'state' => 'UPDATED', 'cc2' => 'fr/../x']], 'cc2'];
        yield 'cancel to attacker callback' => ['dispatchBulkCancel', [['cardId' => 'c', 'cardType' => 'ticket', 'entries' => [['eventId' => 'e']], 'callback' => 'https://walletsvc.samsung.com.attacker.example']], 'is not allowed'];
        yield 'notification to attacker callback' => ['dispatchBulkSendNotification', [['cardId' => 'c', 'templateId' => 't', 'refIds' => ['r'], 'callback' => 'https://evilwalletsvc.samsung.com']], 'is not allowed'];
        yield 'update for user nothing' => ['dispatchBulkUpdateCardForUser', [], 'At least one Samsung card update'];
        yield 'update for user without cardData' => ['dispatchBulkUpdateCardForUser', [['cardId' => 'c']], 'Missing "cardData"'];
        yield 'update for user with scalar cardData' => ['dispatchBulkUpdateCardForUser', [['cardId' => 'c', 'cardData' => 'x']], '"cardData" of Samsung card update #0 must be an array'];
    }

    /**
     * @param list<array<string, mixed>> $items
     */
    #[DataProvider('provideInvalidBulkOperations')]
    public function testInvalidBulkOperationsAreRejectedBeforeAnythingIsQueued(string $method, array $items, string $expectedMessage): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        $dispatcher = new ThrottledSamsungDispatcher($bus, $repository, BuilderTestSerializerFactory::create());

        try {
            $dispatcher->{$method}($items);
            self::fail('An InvalidArgumentException was expected.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString($expectedMessage, $e->getMessage());
            self::assertInstanceOf(WalletKitException::class, $e);
        }

        self::assertSame([], $repository->enqueued);
    }
}
