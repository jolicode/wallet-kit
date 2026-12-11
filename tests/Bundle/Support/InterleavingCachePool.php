<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Bundle\Support;

use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * A bare PSR-6 pool (no Symfony CacheInterface) that runs $onGetItem once, right
 * after the first getItem() read: it simulates another server handling the same id
 * between this caller's check and its save.
 */
final class InterleavingCachePool implements CacheItemPoolInterface
{
    /** @var (\Closure(): void)|null */
    public ?\Closure $onGetItem = null;

    public function __construct(private readonly CacheItemPoolInterface $inner)
    {
    }

    public function getItem(string $key): CacheItemInterface
    {
        $item = $this->inner->getItem($key);

        if (null !== $this->onGetItem) {
            $hook = $this->onGetItem;
            $this->onGetItem = null;
            $hook();
        }

        return $item;
    }

    public function getItems(array $keys = []): iterable
    {
        return $this->inner->getItems($keys);
    }

    public function hasItem(string $key): bool
    {
        return $this->inner->hasItem($key);
    }

    public function clear(): bool
    {
        return $this->inner->clear();
    }

    public function deleteItem(string $key): bool
    {
        return $this->inner->deleteItem($key);
    }

    public function deleteItems(array $keys): bool
    {
        return $this->inner->deleteItems($keys);
    }

    public function save(CacheItemInterface $item): bool
    {
        return $this->inner->save($item);
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        return $this->inner->saveDeferred($item);
    }

    public function commit(): bool
    {
        return $this->inner->commit();
    }
}
