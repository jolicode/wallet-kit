<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\Samsung;

use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Samsung\Model\DigitalId\DigitalIdAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungFile;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\SamsungProvision;

/**
 * Samsung Wallet ID card ("idcard"): employee, national, student, driver or guest IDs.
 */
final class IdCardWalletBuilder extends AbstractSamsungOnlyWalletBuilder
{
    private string|SamsungFile|null $idPhoto = null;

    /** @var list<SamsungFile> */
    private array $documents = [];

    private ?SamsungProvision $provision = null;

    private ?int $expiry = null;

    /**
     * @param string $csInfo provider customer service information, as an escaped JSON string
     */
    public function __construct(
        WalletPlatformContext $context,
        private readonly string $title,
        private readonly string $holderName,
        private readonly string $identifier,
        private readonly \DateTimeInterface|int $issueDate,
        private readonly string $csInfo,
    ) {
        parent::__construct($context);
    }

    protected static function cardType(): CardTypeEnum
    {
        return CardTypeEnum::ID_CARD;
    }

    protected static function allowedSubTypes(): array
    {
        return [CardSubTypeEnum::EMPLOYEES, CardSubTypeEnum::NATIONALS, CardSubTypeEnum::STUDENTS, CardSubTypeEnum::DRIVERS, CardSubTypeEnum::GUESTS, CardSubTypeEnum::OTHERS];
    }

    /**
     * Holder photo: Base64 data, or a SamsungFile carrying its format/status.
     */
    public function withIdPhoto(string|SamsungFile|null $photo): static
    {
        $this->idPhoto = $photo;

        return $this;
    }

    /**
     * Adds an identity document ("document1" to "document5").
     */
    public function withDocument(SamsungFile $document): static
    {
        $this->documents[] = $document;

        return $this;
    }

    public function withProvision(?SamsungProvision $provision): static
    {
        $this->provision = $provision;

        return $this;
    }

    public function withExpiry(\DateTimeInterface|int|null $expiry): static
    {
        $this->expiry = self::millis($expiry);

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $appLink = $this->samsungAppLink();

        return $this->buildSamsungOnly(new DigitalIdAttributes(
            title: $this->title,
            holderName: $this->holderName,
            identifier: $this->identifier,
            issueDate: (int) self::millis($this->issueDate),
            providerName: $this->resolvedSamsungProviderName(),
            csInfo: $this->csInfo,
            logoImage: $this->resolvedSamsungLogo(),
            expiry: $this->expiry,
            noticeDesc: $this->resolvedSamsungNotice(),
            barcode: $this->resolvedSamsungBarcode(),
            bgColor: $this->resolvedBackgroundColor(),
            fontColor: $this->resolvedSamsungFontColor(),
            appLinkLogo: $appLink['appLinkLogo'],
            appLinkName: $appLink['appLinkName'],
            appLinkData: $appLink['appLinkData'],
            idPhoto: $this->idPhoto,
            documents: [] !== $this->documents ? $this->documents : null,
            provision: $this->provision,
        ));
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['title', 'holderName', 'identifier', 'issueDate', 'providerName', 'csInfo']);
    }
}
