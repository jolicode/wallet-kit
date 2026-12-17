<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Loyalty;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\Internal\MoneyHelper;
use Jolicode\WalletKit\Builder\Internal\SamsungBarcodeMapper;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyObject;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPoints;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPointsBalance;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Money;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Samsung\Model\Card;
use Jolicode\WalletKit\Pass\Samsung\Model\Loyalty\LoyaltyAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

final class LoyaltyWalletBuilder extends AbstractWalletBuilder
{
    private ?string $accountName = null;

    private ?string $accountId = null;

    private ?LoyaltyPoints $loyaltyPoints = null;

    private ?LoyaltyPoints $secondaryLoyaltyPoints = null;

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
     * Program logo image URL, required by Google Wallet loyalty classes (also the
     * Samsung logo fallback). Alias of {@see withGoogleLogo()} without a wide logo.
     */
    public function withProgramLogo(?string $uri): self
    {
        return $this->withGoogleLogo($uri, $this->common->googleWideLogoUri);
    }

    /**
     * Loyalty points balance: Google object loyaltyPoints and an Apple header field.
     */
    public function withLoyaltyPoints(?LoyaltyPoints $points): self
    {
        $this->loyaltyPoints = $points;

        return $this;
    }

    /**
     * Second loyalty balance, e.g. rewards next to points: Google object secondaryLoyaltyPoints and an Apple secondary field.
     */
    public function withSecondaryLoyaltyPoints(?LoyaltyPoints $points): self
    {
        $this->secondaryLoyaltyPoints = $points;

        return $this;
    }

    /**
     * Shortcut for {@see withLoyaltyPoints()}: an int, a float, a string or a Money balance.
     */
    public function withPoints(string $label, int|float|string|Money $balance): self
    {
        return $this->withLoyaltyPoints(new LoyaltyPoints(label: $label, balance: match (true) {
            $balance instanceof Money => new LoyaltyPointsBalance(money: $balance),
            \is_int($balance) => new LoyaltyPointsBalance(int: $balance),
            \is_float($balance) => new LoyaltyPointsBalance(double: $balance),
            default => new LoyaltyPointsBalance(string: $balance),
        }));
    }

    public function build(): BuiltWalletPass
    {
        $programName = self::nonEmpty($this->programName);
        $accountName = self::nonEmpty($this->accountName);
        $accountId = self::nonEmpty($this->accountId);

        // Apple shows a single primary field on a store card: the program, else the member name.
        $primaryFields = [];
        $secondaryFields = [];
        if (null !== $programName) {
            $primaryFields[] = new Field(key: 'program', value: $programName, label: 'Program');
        }
        if (null !== $accountName) {
            $field = new Field(key: 'name', value: $accountName, label: 'Member');
            if ([] === $primaryFields) {
                $primaryFields[] = $field;
            } else {
                $secondaryFields[] = $field;
            }
        }

        if (null !== $accountId) {
            $secondaryFields[] = new Field(key: 'account', value: $accountId, label: 'Account');
        }

        $headerFields = [];
        $points = self::applePointsField('points', $this->loyaltyPoints, 'Points');
        if (null !== $points) {
            $headerFields[] = $points;
        }
        $secondaryPoints = self::applePointsField('secondaryPoints', $this->secondaryLoyaltyPoints, 'Rewards');
        if (null !== $secondaryPoints) {
            $secondaryFields[] = $secondaryPoints;
        }

        $structure = new PassStructure(headerFields: $headerFields, primaryFields: $primaryFields, secondaryFields: $secondaryFields);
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
                programLogo: self::googleImage($this->common->googleLogoUri),
                wideProgramLogo: self::googleImage($this->common->googleWideLogoUri),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                linksModuleData: $this->common->googleClassLinksModuleData,
                appLinkData: $this->common->appLinkData,
            );

            $loyaltyObject = new LoyaltyObject(
                id: $g->objectId,
                classId: $g->classId,
                state: $this->resolvedGoogleObjectState(),
                accountName: $this->accountName,
                accountId: $this->accountId,
                loyaltyPoints: $this->loyaltyPoints,
                secondaryLoyaltyPoints: $this->secondaryLoyaltyPoints,
                barcode: $this->primaryGoogleBarcode(),
                validTimeInterval: $this->common->validTimeInterval,
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
                groupingInfo: $this->resolvedGoogleGrouping(),
            );

            $googlePair = $this->finishGooglePair(new GoogleWalletPair(GoogleVerticalEnum::LOYALTY, $loyaltyClass, $loyaltyObject));
        }

        return new BuiltWalletPass($applePass, $googlePair, $this->samsungCardFactory());
    }

    protected function buildSamsungCard(): Card
    {
        $s = $this->samsungContext();
        $barcode = $this->primarySamsungBarcode(CardTypeEnum::LOYALTY)
            ?? (null !== $this->accountId && '' !== $this->accountId ? SamsungBarcodeMapper::serialNumber($this->accountId) : null);

        $attributes = new LoyaltyAttributes(
            title: $this->programName ?? $this->resolvedSamsungProviderName(),
            providerName: $this->resolvedSamsungProviderName(),
            appLinkLogo: $s->appLinkLogo ?? '',
            appLinkName: $s->appLinkName ?? '',
            appLinkData: $s->appLinkData ?? '',
            logoImage: $this->resolvedSamsungLogo($this->common->googleLogoUri),
            startDate: $this->validityStartMillis(),
            endDate: $this->validityEndMillis(),
            barcode: $barcode,
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            noticeDesc: $this->resolvedSamsungNotice(),
            merchantName: $this->programName,
            user: $this->accountName,
            balance: self::samsungBalance($this->loyaltyPoints),
        );

        return $this->createSamsungCard(CardTypeEnum::LOYALTY, CardSubTypeEnum::OTHERS, $attributes);
    }

    /**
     * Samsung balance text: the points ("120") or the amount with its currency ("12.5 EUR").
     */
    private static function samsungBalance(?LoyaltyPoints $points): ?string
    {
        $balance = $points?->balance;
        if (null === $balance) {
            return null;
        }

        return match (true) {
            null !== $balance->int => (string) $balance->int,
            null !== $balance->double => (string) $balance->double,
            null !== $balance->money => MoneyHelper::text($balance->money),
            default => self::nonEmpty($balance->string),
        };
    }

    /**
     * Apple field for a points balance: its label (else $defaultLabel) and value; money balances get their currency code.
     */
    private static function applePointsField(string $key, ?LoyaltyPoints $points, string $defaultLabel): ?Field
    {
        $balance = $points?->balance;
        if (null === $balance) {
            return null;
        }

        [$value, $currencyCode] = match (true) {
            null !== $balance->int => [$balance->int, null],
            null !== $balance->double => [$balance->double, null],
            null !== $balance->money => [MoneyHelper::fieldValue($balance->money), self::nonEmpty($balance->money->currencyCode)],
            default => [self::nonEmpty($balance->string), null],
        };
        if (null === $value) {
            return null;
        }

        $label = self::nonEmpty($points->label) ?? self::nonEmpty($points->localizedLabel?->defaultValue?->value) ?? $defaultLabel;

        return new Field(key: $key, value: $value, label: $label, currencyCode: $currencyCode);
    }

    protected function validateGooglePair(GoogleWalletPair $pair): void
    {
        \assert($pair->issuerClass instanceof LoyaltyClass);
        self::requireGoogleField($pair->issuerClass->programLogo, 'LoyaltyClass', 'programLogo', 'Call withProgramLogo() or withGoogleLogo().');
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['providerName', 'title', 'appLinkLogo', 'appLinkName', 'appLinkData']);
    }
}
