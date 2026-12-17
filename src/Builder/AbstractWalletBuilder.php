<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

use Jolicode\WalletKit\Builder\Internal\CommonWalletState;
use Jolicode\WalletKit\Builder\Internal\DeepCopy;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;

abstract class AbstractWalletBuilder
{
    use CommonWalletBuilderTrait;

    protected CommonWalletState $common;

    public function __construct(
        protected readonly WalletPlatformContext $context,
    ) {
        $this->common = new CommonWalletState();
    }

    abstract public function build(): BuiltWalletPass;

    /**
     * Builds the vertical's Samsung card. Called lazily from {@see BuiltWalletPass::samsung()}, on a snapshot of the builder.
     */
    abstract protected function buildSamsungCard(): Card;

    /**
     * A clone (such as the Samsung snapshot taken by {@see build()}) shares no mutable object with the original:
     * the common state and every vertical-specific object property are deep copied.
     */
    public function __clone()
    {
        $this->common = clone $this->common;

        foreach ((new \ReflectionObject($this))->getProperties() as $property) {
            $name = $property->getName();
            if ($property->isStatic() || 'context' === $name || 'common' === $name || !$property->isInitialized($this)) {
                continue;
            }

            // Bound to the declaring class, so private and readonly properties can be re-initialized while cloning.
            \Closure::bind(function () use ($name): void {
                $this->{$name} = DeepCopy::of($this->{$name});
            }, $this, $property->getDeclaringClass()->getName())();
        }
    }
}
