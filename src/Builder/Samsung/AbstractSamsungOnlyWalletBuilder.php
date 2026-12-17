<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Samsung;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Exception\SamsungPlatformContextRequiredException;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;

/**
 * Builders of the Samsung Wallet card types with no Apple or Google counterpart.
 * They require a Samsung context, and the built pass only holds the Samsung card:
 * apple() and google() throw.
 *
 * Shared settings: withSamsungLogo(), withSamsungNotice(), withBackgroundColor(),
 * withForegroundColor() (font color), withSamsungBarcode() (ignored by pay-as-you-go cards, which have no barcode)
 * and mutateSamsung().
 */
abstract class AbstractSamsungOnlyWalletBuilder extends AbstractWalletBuilder
{
    private CardSubTypeEnum $subType = CardSubTypeEnum::OTHERS;

    private ?SamsungBarcode $samsungBarcode = null;

    public function __construct(WalletPlatformContext $context)
    {
        if (!$context->hasSamsung()) {
            throw new SamsungPlatformContextRequiredException(\sprintf('%s builds Samsung Wallet cards only: configure the context with withSamsung().', static::class));
        }

        parent::__construct($context);
    }

    abstract protected static function cardType(): CardTypeEnum;

    /**
     * The card type's attributes, built from the builder state.
     */
    abstract protected function samsungAttributes(): object;

    /**
     * Sub-types Samsung allows for this card type (Common card spec).
     *
     * @return list<CardSubTypeEnum>
     */
    abstract protected static function allowedSubTypes(): array;

    /**
     * Card sub-type; defaults to "others".
     */
    public function withSubType(CardSubTypeEnum $subType): static
    {
        self::assertSubType($subType);
        $this->subType = $subType;

        return $this;
    }

    /**
     * Card barcode. Defaults to the first Apple barcode added with addAppleBarcode().
     */
    public function withSamsungBarcode(?SamsungBarcode $barcode): static
    {
        $this->samsungBarcode = $barcode;

        return $this;
    }

    protected function subType(): CardSubTypeEnum
    {
        return $this->subType;
    }

    protected function resolvedSamsungBarcode(): ?SamsungBarcode
    {
        return $this->samsungBarcode ?? $this->primarySamsungBarcode(static::cardType());
    }

    /**
     * @return array{appLinkLogo: ?string, appLinkName: ?string, appLinkData: ?string}
     */
    protected function samsungAppLink(): array
    {
        $samsung = $this->samsungContext();

        return [
            'appLinkLogo' => $samsung->appLinkLogo,
            'appLinkName' => $samsung->appLinkName,
            'appLinkData' => $samsung->appLinkData,
        ];
    }

    /**
     * Builds the card right away: with no Apple or Google payload to protect, Samsung errors are thrown by build().
     */
    public function build(): BuiltWalletPass
    {
        return new BuiltWalletPass(null, null, $this->buildSamsungCard());
    }

    protected function buildSamsungCard(): Card
    {
        $card = $this->createSamsungCard(static::cardType(), $this->subType, $this->samsungAttributes());

        // mutateSamsung() may have changed the sub-type.
        self::assertSubType($card->subType);

        return $card;
    }

    protected static function millis(\DateTimeInterface|int|null $date): ?int
    {
        return \is_int($date) ? $date : self::epochMillis($date);
    }

    private static function assertSubType(CardSubTypeEnum $subType): void
    {
        if (!\in_array($subType, static::allowedSubTypes(), true)) {
            throw new InvalidPayloadException(\sprintf('Samsung Wallet "%s" cards do not support the "%s" sub-type; allowed: %s.', static::cardType()->value, $subType->value, implode(', ', array_map(static fn (CardSubTypeEnum $allowed): string => $allowed->value, static::allowedSubTypes()))));
        }
    }
}
