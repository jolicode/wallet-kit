<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Generic;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\Internal\LocalizedStringHelper;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Generic\Notifications;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Generic\GenericAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

final class GenericWalletBuilder extends AbstractWalletBuilder
{
    private PassStructure $passStructure;

    private ?GenericTypeEnum $genericType = null;

    private ?string $googleCardTitle = null;

    private ?string $googleHeader = null;

    private ?Notifications $googleNotifications = null;

    public function __construct(WalletPlatformContext $context)
    {
        parent::__construct($context);
        $this->passStructure = new PassStructure();
    }

    public function withPassStructure(PassStructure $structure): self
    {
        $this->passStructure = $structure;

        return $this;
    }

    public function withGenericType(?GenericTypeEnum $genericType): self
    {
        $this->genericType = $genericType;

        return $this;
    }

    /**
     * Sets the Google generic object card title (localized EN).
     */
    public function withGoogleCardTitle(?string $title): self
    {
        $this->googleCardTitle = $title;

        return $this;
    }

    /**
     * Sets the Google generic object header (localized EN), usually the holder or main title.
     * Defaults to the Apple pass description, then to the card title.
     */
    public function withGoogleHeader(?string $header): self
    {
        $this->googleHeader = $header;

        return $this;
    }

    /**
     * Expiry / upcoming notifications of the Google generic object (object notifications).
     */
    public function withGoogleNotifications(?Notifications $notifications): self
    {
        $this->googleNotifications = $notifications;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $applePass = $this->context->hasApple()
            ? $this->createApplePass(PassTypeEnum::GENERIC, $this->passStructure)
            : null;

        $googlePair = null;
        if ($this->context->hasGoogle()) {
            $g = $this->context->google;

            $googleClass = new GenericClass(
                id: $g->classId,
                appLinkData: $this->common->appLinkData,
                linksModuleData: $this->common->googleClassLinksModuleData,
            );

            $cardTitle = $this->googleCardTitle ?? $this->organizationName();
            $header = $this->googleHeader ?? $this->nonEmpty($this->context->apple?->description) ?? $cardTitle;

            $googleObject = new GenericObject(
                id: $g->objectId,
                classId: $g->classId,
                genericType: $this->genericType,
                cardTitle: LocalizedStringHelper::en($cardTitle),
                header: LocalizedStringHelper::en($header),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                barcode: $this->primaryGoogleBarcode(),
                validTimeInterval: $this->common->validTimeInterval,
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
                groupingInfo: $this->resolvedGoogleGrouping(),
                state: $this->resolvedGoogleObjectState(),
                logo: self::googleImage($this->common->googleLogoUri),
                wideLogo: self::googleImage($this->common->googleWideLogoUri),
                notifications: $this->googleNotifications,
            );

            $googlePair = $this->finishGooglePair(new GoogleWalletPair(GoogleVerticalEnum::GENERIC, $googleClass, $googleObject));
        }

        return new BuiltWalletPass($applePass, $googlePair, $this->samsungCardFactory());
    }

    protected function buildSamsungCard(): Card
    {
        $s = $this->samsungContext();
        $providerName = $this->resolvedSamsungProviderName();
        $attributes = new GenericAttributes(
            title: $this->googleCardTitle ?? $providerName,
            providerName: $providerName,
            startDate: $this->validityStartMillis() ?? (int) (microtime(true) * 1000),
            noticeDesc: $this->resolvedSamsungNotice() ?? '',
            mainImg: $this->resolvedSamsungMainImage() ?? '',
            appLinkLogo: $s->appLinkLogo,
            appLinkName: $s->appLinkName,
            appLinkData: $s->appLinkData,
            groupingId: $this->common->groupingIdentifier,
            endDate: $this->validityEndMillis(),
            logoImage: $this->resolvedSamsungLogo(),
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            serial1: $this->primarySamsungBarcode(CardTypeEnum::GENERIC),
        );

        return $this->createSamsungCard(CardTypeEnum::GENERIC, CardSubTypeEnum::OTHERS, $attributes);
    }

    private function organizationName(): string
    {
        return self::nonEmpty($this->context->apple?->organizationName) ?? $this->context->googleIssuerName();
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['providerName', 'title', 'mainImg', 'startDate', 'noticeDesc']);
    }
}
