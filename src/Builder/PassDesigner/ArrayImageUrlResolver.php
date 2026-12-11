<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Exception\InvalidPayloadException;

/**
 * Image URLs given up front, by image name: ['logo' => 'https://cdn.example.com/logo.png', 'strip' => …].
 */
final class ArrayImageUrlResolver implements ImageUrlResolverInterface
{
    /**
     * @param array<string, string> $urls image name ({@see ApplePassImageEnum} value) => public URL
     */
    public function __construct(
        private readonly array $urls,
    ) {
        foreach (array_keys($urls) as $name) {
            if (null === ApplePassImageEnum::tryFrom($name)) {
                throw new InvalidPayloadException(\sprintf('Unknown Apple pass image "%s". Expected one of: %s.', $name, implode(', ', array_map(static fn (ApplePassImageEnum $image): string => $image->value, ApplePassImageEnum::cases()))));
            }
        }
    }

    public function resolve(ApplePassImageEnum $image, string $path): ?string
    {
        return $this->urls[$image->value] ?? null;
    }
}
