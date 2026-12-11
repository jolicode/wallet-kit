<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Samsung;

use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Samsung\Model\PayAsYouGo\PayAsYouGoAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungBarcode;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;

/**
 * Samsung Wallet pay-as-you-go card ("payasyougo"), e.g. EV charging.
 * Requires appLinkLogo / appLinkName / appLinkData in the Samsung context and a notice.
 */
final class PayAsYouGoWalletBuilder extends AbstractSamsungOnlyWalletBuilder
{
    private ?SamsungProvision $provision = null;

    private ?string $identifier = null;

    private ?string $grade = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly string $title,
        private readonly SamsungBarcode $barcode,
    ) {
        parent::__construct($context);
    }

    protected static function cardType(): CardTypeEnum
    {
        return CardTypeEnum::PAY_AS_YOU_GO;
    }

    protected static function allowedSubTypes(): array
    {
        return [CardSubTypeEnum::EV_CHARGES, CardSubTypeEnum::OTHERS];
    }

    public function withProvision(?SamsungProvision $provision): static
    {
        $this->provision = $provision;

        return $this;
    }

    public function withIdentifier(?string $identifier): static
    {
        $this->identifier = $identifier;

        return $this;
    }

    public function withGrade(?string $grade): static
    {
        $this->grade = $grade;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $appLink = $this->samsungAppLink();
        $providerName = $this->resolvedSamsungProviderName();

        return $this->buildSamsungOnly(new PayAsYouGoAttributes(
            title: $this->title,
            noticeDesc: $this->resolvedSamsungNotice() ?? '',
            appLinkLogo: $appLink['appLinkLogo'] ?? '',
            appLinkName: $appLink['appLinkName'] ?? '',
            appLinkData: $appLink['appLinkData'] ?? '',
            barcode: $this->barcode,
            logoImage: $this->resolvedSamsungLogo(),
            providerName: '' !== $providerName ? $providerName : null,
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            identifier: $this->identifier,
            grade: $this->grade,
            provision: $this->provision,
        ));
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['title', 'noticeDesc', 'appLinkLogo', 'appLinkName', 'appLinkData']);
    }
}
