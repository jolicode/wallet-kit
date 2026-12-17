<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\GiftCard;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\Internal\MoneyHelper;
use Jolicode\WalletKit\Builder\Internal\SamsungBarcodeMapper;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardClass;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardObject;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GoogleDateTime;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\GiftCard\GiftCardAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

/**
 * Google Wallet gift cards map to Apple {@see PassTypeEnum::STORE_CARD} payloads; Apple has no dedicated gift-card pass type.
 */
final class GiftCardWalletBuilder extends AbstractWalletBuilder
{
    private ?string $pin = null;

    private ?Money $balance = null;

    private ?\DateTimeImmutable $balanceUpdatedAt = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly string $cardNumber,
    ) {
        parent::__construct($context);
    }

    public function withPin(?string $pin): self
    {
        $this->pin = $pin;

        return $this;
    }

    /**
     * Gift card balance: Google object balance (and balanceUpdateTime), Apple header field and balance semantic tag.
     */
    public function withBalance(?Money $balance, ?\DateTimeInterface $updatedAt = null): self
    {
        $this->balance = $balance;
        $this->balanceUpdatedAt = null !== $updatedAt ? \DateTimeImmutable::createFromInterface($updatedAt) : null;

        return $this;
    }

    /**
     * Shortcut for {@see withBalance()} from an amount in micros (1 unit = 1 000 000 micros).
     */
    public function withBalanceMicros(int $micros, string $currencyCode, ?\DateTimeInterface $updatedAt = null): self
    {
        return $this->withBalance(new Money((string) $micros, $currencyCode), $updatedAt);
    }

    public function build(): BuiltWalletPass
    {
        $secondaryFields = [];
        if (null !== $this->pin && '' !== $this->pin) {
            $secondaryFields[] = new Field(key: 'pin', value: $this->pin, label: 'PIN');
        }

        $headerFields = [];
        $balance = MoneyHelper::fieldValue($this->balance);
        if (null !== $balance) {
            $headerFields[] = new Field(key: 'balance', value: $balance, label: 'Balance', currencyCode: self::nonEmpty($this->balance->currencyCode));
        }

        $structure = new PassStructure(
            headerFields: $headerFields,
            primaryFields: [
                new Field(key: 'card', value: $this->cardNumber, label: 'Card'),
            ],
            secondaryFields: $secondaryFields,
        );

        $balanceAmount = MoneyHelper::currencyAmount($this->balance);
        $applePass = $this->context->hasApple()
            ? $this->createApplePass(PassTypeEnum::STORE_CARD, $structure, null !== $balanceAmount ? new SemanticTags(balance: $balanceAmount) : null)
            : null;

        $googlePair = null;
        if ($this->context->hasGoogle()) {
            $g = $this->context->google;

            $giftClass = new GiftCardClass(
                id: $g->classId,
                issuerName: $this->context->googleIssuerName(),
                reviewStatus: $this->resolvedGoogleReviewStatus(),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                linksModuleData: $this->common->googleClassLinksModuleData,
                appLinkData: $this->common->appLinkData,
                programLogo: self::googleImage($this->common->googleLogoUri),
                wideProgramLogo: self::googleImage($this->common->googleWideLogoUri),
            );

            $giftObject = new GiftCardObject(
                id: $g->objectId,
                classId: $g->classId,
                state: $this->resolvedGoogleObjectState(),
                cardNumber: $this->cardNumber,
                pin: $this->pin,
                balance: $this->balance,
                balanceUpdateTime: null !== $this->balanceUpdatedAt ? new GoogleDateTime($this->balanceUpdatedAt->format(\DATE_ATOM)) : null,
                barcode: $this->primaryGoogleBarcode(),
                validTimeInterval: $this->common->validTimeInterval,
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
                groupingInfo: $this->resolvedGoogleGrouping(),
            );

            $googlePair = $this->finishGooglePair(new GoogleWalletPair(GoogleVerticalEnum::GIFT_CARD, $giftClass, $giftObject));
        }

        return new BuiltWalletPass($applePass, $googlePair, $this->samsungCardFactory());
    }

    protected function buildSamsungCard(): Card
    {
        $s = $this->samsungContext();
        $providerName = $this->resolvedSamsungProviderName();
        $barcode = $this->primarySamsungBarcode(CardTypeEnum::GIFT_CARD) ?? SamsungBarcodeMapper::serialNumber($this->cardNumber);
        $barcode->pin = $this->pin;

        $attributes = new GiftCardAttributes(
            title: $providerName,
            providerName: $providerName,
            appLinkLogo: $s->appLinkLogo ?? '',
            appLinkName: $s->appLinkName ?? '',
            appLinkData: $s->appLinkData ?? '',
            logoImage: $this->resolvedSamsungLogo(),
            startDate: $this->validityStartMillis(),
            endDate: $this->validityEndMillis(),
            barcode: $barcode,
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            mainImg: $this->resolvedSamsungMainImage(),
            noticeDesc: $this->resolvedSamsungNotice(),
            balance: MoneyHelper::text($this->balance),
        );

        return $this->createSamsungCard(CardTypeEnum::GIFT_CARD, CardSubTypeEnum::OTHERS, $attributes);
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['providerName', 'title', 'appLinkLogo', 'appLinkName', 'appLinkData']);
    }
}
