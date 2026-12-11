<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Loyalty;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\Internal\SamsungBarcodeMapper;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyObject;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Samsung\Model\Loyalty\LoyaltyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

final class LoyaltyWalletBuilder extends AbstractWalletBuilder
{
    private ?string $accountName = null;

    private ?string $accountId = null;

    private ?string $programLogoUri = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly ?string $programName = null,
    ) {
        parent::__construct($context);
    }

    public function withAccount(?string $accountName, ?string $accountId = null): self
    {
        $this->accountName = $accountName;
        $this->accountId = $accountId;

        return $this;
    }

    /**
     * Program logo image URL, required by Google Wallet loyalty classes.
     */
    public function withProgramLogo(?string $uri): self
    {
        $this->programLogoUri = $uri;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $primaryFields = [];
        if (null !== $this->programName && '' !== $this->programName) {
            $primaryFields[] = new Field(key: 'program', value: $this->programName, label: 'Program');
        }
        if (null !== $this->accountName && '' !== $this->accountName) {
            $primaryFields[] = new Field(key: 'name', value: $this->accountName, label: 'Member');
        }

        $programName = self::nonEmpty($this->programName);
        $accountId = self::nonEmpty($this->accountId);

        $secondaryFields = [];
        if (null !== $accountId) {
            $secondaryFields[] = new Field(key: 'account', value: $accountId, label: 'Account');
        }

        $structure = new PassStructure(primaryFields: $primaryFields, secondaryFields: $secondaryFields);
        $semantics = null !== $programName || null !== $accountId
            ? new SemanticTags(membershipProgramName: $programName, membershipProgramNumber: $accountId)
            : null;
        $applePass = $this->context->hasApple()
            ? $this->createApplePass(PassTypeEnum::STORE_CARD, $structure, $semantics)
            : null;

        $googlePair = null;
        if ($this->context->hasGoogle()) {
            $g = $this->context->google;

            $loyaltyClass = new LoyaltyClass(
                id: $g->classId,
                issuerName: $this->context->googleIssuerName(),
                reviewStatus: $this->resolvedGoogleReviewStatus(),
                programName: $this->programName ?? $this->context->googleIssuerName(),
                programLogo: self::googleImage($this->programLogoUri),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
            );

            $loyaltyObject = new LoyaltyObject(
                id: $g->objectId,
                classId: $g->classId,
                state: $this->resolvedGoogleObjectState(),
                accountName: $this->accountName,
                accountId: $this->accountId,
                barcode: $this->primaryGoogleBarcode(),
                validTimeInterval: $this->common->validTimeInterval,
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
                groupingInfo: $this->resolvedGoogleGrouping(),
            );

            $googlePair = $this->finishGooglePair(new GoogleWalletPair(GoogleVerticalEnum::LOYALTY, $loyaltyClass, $loyaltyObject));
        }

        $samsungCard = null;
        if ($this->context->hasSamsung()) {
            $s = $this->samsungContext();
            $barcode = $this->primarySamsungBarcode()
                ?? (null !== $this->accountId && '' !== $this->accountId ? SamsungBarcodeMapper::serialNumber($this->accountId) : null);

            $attributes = new LoyaltyAttributes(
                title: $this->programName ?? $this->resolvedSamsungProviderName(),
                providerName: $this->resolvedSamsungProviderName(),
                appLinkLogo: $s->appLinkLogo ?? '',
                appLinkName: $s->appLinkName ?? '',
                appLinkData: $s->appLinkData ?? '',
                logoImage: $this->resolvedSamsungLogo($this->programLogoUri),
                startDate: $this->validityStartMillis(),
                endDate: $this->validityEndMillis(),
                barcode: $barcode,
                bgColor: $this->resolvedBackgroundColor(),
                fontColor: $this->resolvedSamsungFontColor(),
                noticeDesc: $this->resolvedSamsungNotice(),
                merchantName: $this->programName,
                user: $this->accountName,
            );
            $samsungCard = $this->createSamsungCard(CardTypeEnum::LOYALTY, CardSubTypeEnum::OTHERS, $attributes);
        }

        return new BuiltWalletPass($applePass, $googlePair, $samsungCard);
    }

    protected function validateGooglePair(GoogleWalletPair $pair): void
    {
        \assert($pair->issuerClass instanceof LoyaltyClass);
        self::requireGoogleField($pair->issuerClass->programLogo, 'LoyaltyClass', 'programLogo', 'Call withProgramLogo().');
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['providerName', 'title', 'appLinkLogo', 'appLinkName', 'appLinkData']);
    }
}
