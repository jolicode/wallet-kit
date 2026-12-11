<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;

/**
 * Image URLs computed by a callable, e.g. one that uploads the file:
 *
 *     new CallableImageUrlResolver(fn (ApplePassImageEnum $image, string $path) => $cdn->upload($path));
 */
final class CallableImageUrlResolver implements ImageUrlResolverInterface
{
    /** @var \Closure(ApplePassImageEnum, string): ?string */
    private readonly \Closure $resolver;

    /**
     * @param callable(ApplePassImageEnum, string): ?string $resolver
     */
    public function __construct(callable $resolver)
    {
        $this->resolver = $resolver(...);
    }

    public function resolve(ApplePassImageEnum $image, string $path): ?string
    {
        return ($this->resolver)($image, $path);
    }
}
