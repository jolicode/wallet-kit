<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder;

use Jolicode\WalletKit\Builder\Internal\CommonWalletState;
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

    public function __clone()
    {
        $this->common = clone $this->common;
    }
}
