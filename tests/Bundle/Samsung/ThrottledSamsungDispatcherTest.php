<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Samsung;

use Jolicode\WalletKit\Api\Samsung\SamsungServerEndpoint;
use Jolicode\WalletKit\Bundle\Samsung\ThrottledSamsungDispatcher;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Exception\WalletKitException;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\CardData;
use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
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

    /**
     * @return array<string, mixed>
     */
    private static function bareCard(): array
    {
        return ['type' => 'generic', 'subType' => 'others', 'data' => [['refId' => 'ref-1', 'createdAt' => 1, 'updatedAt' => 1, 'language' => 'en', 'attributes' => ['title' => 'T']]]];
    }

    private static function card(): Card
    {
        return new Card(CardTypeEnum::GENERIC, CardSubTypeEnum::OTHERS, [
            new CardData('ref-1', 1, 1, 'en', new GenericAttributes('T', 'P', 1700000000000, 'N', 'https://example.com/main.png')),
        ]);
    }

    public function testDispatchBulkAddCardForUser(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $this->createDispatcher($repository)->dispatchBulkAddCardForUser([
            ['cardId' => 'card-1', 'cardData' => ['card' => self::bareCard()], 'account' => ['type' => 'phoneNumber', 'value' => '+33600000000']],
            ['cardId' => 'card-1', 'cardData' => self::bareCard()],
        ]);

        self::assertSame([
            'operationType' => 'add_card_for_user',
            'cardId' => 'card-1',
            'cardData' => ['card' => self::bareCard()],
            'account' => ['type' => 'phoneNumber', 'value' => '+33600000000'],
        ], $repository->enqueued[0]->payload);
        self::assertSame(self::bareCard(), $repository->enqueued[1]->payload['cardData']);
        self::assertNull($repository->enqueued[1]->payload['account']);
    }

    public function testDispatchBulkAddCardForUserNormalizesCardsWithoutNulls(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $withNulls = self::bareCard();
        $withNulls['data'][0]['attributes']['subtitle'] = null;
        $withNulls['data'][0]['localization'] = null;

        $this->createDispatcher($repository)->dispatchBulkAddCardForUser([
            ['cardId' => 'card-1', 'cardData' => self::card()],
            ['cardId' => 'card-2', 'cardData' => $withNulls],
        ]);

        $cardData = $repository->enqueued[0]->payload['cardData'];
        self::assertSame(['card' => [
            'type' => 'generic',
            'subType' => 'others',
            'data' => [['refId' => 'ref-1', 'createdAt' => 1, 'updatedAt' => 1, 'language' => 'en', 'attributes' => [
                'title' => 'T',
                'providerName' => 'P',
                'startDate' => 1700000000000,
                'noticeDesc' => 'N',
                'mainImg' => 'https://example.com/main.png',
            ]]],
        ]], $cardData);
        self::assertSame(self::bareCard(), $repository->enqueued[1]->payload['cardData'], 'null values are dropped from arrays too');

        self::assertStringNotContainsString('null', json_encode($repository->enqueued[0]->payload['cardData'], \JSON_THROW_ON_ERROR));
    }

    public function testEmptyBulkCallsQueueAndDispatchNothing(): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        $dispatcher = new ThrottledSamsungDispatcher($bus, $repository, BuilderTestSerializerFactory::create());

        $dispatcher->dispatchBulkCreate([]);
        $dispatcher->dispatchBulkUpdate([]);
        $dispatcher->dispatchBulkAddCardForUser([]);
        $dispatcher->dispatchBulkUpdateCardForUser([]);
        $dispatcher->dispatchBulkPush([]);
        $dispatcher->dispatchBulkCancel([]);
        $dispatcher->dispatchBulkSendNotification([]);

        self::assertSame([], $repository->enqueued);
        self::assertSame([], $repository->enqueueCallSizes);
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function provideInvalidCardData(): iterable
    {
        $card = self::bareCard();

        yield 'not an array' => ['x', '"cardData" of Samsung card addition #0 must be a Card or an array'];
        yield 'empty' => [[], 'Missing "type"'];
        yield 'missing type' => [array_diff_key($card, ['type' => true]), 'Missing "type"'];
        yield 'null subType' => [['subType' => null] + $card, 'Missing "subType"'];
        yield 'no data' => [['data' => []] + $card, 'Missing "data"'];
        yield 'data not a list' => [['data' => ['x' => $card['data'][0]]] + $card, '"data" of Samsung card addition #0 must be a non-empty list'];
        yield 'data entry without refId' => [['data' => [array_diff_key($card['data'][0], ['refId' => true])]] + $card, 'Missing "refId" in data[0]'];
        yield 'data entry without attributes' => [['data' => [array_diff_key($card['data'][0], ['attributes' => true])]] + $card, 'Missing "attributes" in data[0]'];
        yield 'enveloped, missing type' => [['card' => array_diff_key($card, ['type' => true])], 'Missing "type"'];
    }

    #[DataProvider('provideInvalidCardData')]
    public function testInvalidCardDataIsRejectedBeforeAnythingIsQueued(mixed $cardData, string $expectedMessage): void
    {
        $repository = new InMemoryPendingOperationRepository();
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');
        $dispatcher = new ThrottledSamsungDispatcher($bus, $repository, BuilderTestSerializerFactory::create());

        try {
            $dispatcher->dispatchBulkAddCardForUser([['cardId' => 'card-1', 'cardData' => $cardData]]);
            self::fail('An InvalidPayloadException was expected.');
        } catch (InvalidPayloadException $e) {
            self::assertStringContainsString($expectedMessage, $e->getMessage());
        }

        self::assertSame([], $repository->enqueued);
    }

    public function testAddCardForUserRequiresACardId(): void
    {
        $dispatcher = new ThrottledSamsungDispatcher($this->createStub(MessageBusInterface::class), new InMemoryPendingOperationRepository(), BuilderTestSerializerFactory::create());

        $this->expectException(InvalidPayloadException::class);
        $this->expectExceptionMessage('Missing "cardId"');

        $dispatcher->dispatchBulkAddCardForUser([['cardData' => self::bareCard()]]);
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
        yield 'notification without template' => ['dispatchBulkSendNotification', [['cardId' => 'c', 'refIds' => ['r'], 'cc2' => 'fr']], 'Missing "templateId"'];
        yield 'notification with empty refIds' => ['dispatchBulkSendNotification', [['cardId' => 'c', 'templateId' => 't', 'refIds' => [], 'cc2' => 'fr']], '"refIds" of Samsung notification #0 must be a non-empty list'];
        yield 'notification without server endpoint' => ['dispatchBulkSendNotification', [['cardId' => 'c', 'templateId' => 't', 'refIds' => ['r']]], 'needs "cc2" or "callback"'];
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
