<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\Coupon;

use Jolicode\WalletKit\Pass\Samsung\Model\Coupon\CouponAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type CouponAttributesType from CouponAttributes
 */
class CouponAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param CouponAttributes     $object
     * @param array<string, mixed> $context
     *
     * @return CouponAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'appLinkLogo' => $object->appLinkLogo,
            'appLinkName' => $object->appLinkName,
            'appLinkData' => $object->appLinkData,
            'issueDate' => $object->issueDate,
            'expiry' => $object->expiry,
        ];

        if (null !== $object->mainImg) {
            $data['mainImg'] = $object->mainImg;
        }

        if (null !== $object->logoImage) {
            $data += SamsungFlatKeys::prefix('logoImage', $this->normalizer->normalize($object->logoImage, $format, $context));
        }

        if (null !== $object->brandName) {
            $data['brandName'] = $object->brandName;
        }

        if (null !== $object->noticeDesc) {
            $data['noticeDesc'] = $object->noticeDesc;
        }

        if (null !== $object->barcode) {
            $data += SamsungFlatKeys::prefix('barcode', $this->normalizer->normalize($object->barcode, $format, $context));
        }

        if (null !== $object->bgColor) {
            $data['bgColor'] = $object->bgColor->hex();
        }

        if (null !== $object->fontColor) {
            $data['fontColor'] = $object->fontColor->value;
        }

        if (null !== $object->balance) {
            $data['balance'] = $object->balance;
        }

        if (null !== $object->summaryUrl) {
            $data['summaryUrl'] = $object->summaryUrl;
        }

        if (null !== $object->editable) {
            $data['editableYn'] = $object->editable ? 'Y' : 'N';
        }

        if (null !== $object->deletable) {
            $data['deletableYn'] = $object->deletable ? 'Y' : 'N';
        }

        if (null !== $object->displayRedeemButton) {
            $data['displayRedeemButtonYn'] = $object->displayRedeemButton ? 'Y' : 'N';
        }

        if (null !== $object->notification) {
            $data['notificationYn'] = $object->notification ? 'Y' : 'N';
        }

        if (null !== $object->preventCapture) {
            $data['preventCaptureYn'] = $object->preventCapture ? 'Y' : 'N';
        }

        if (null !== $object->subtitle) {
            $data['subtitle'] = $object->subtitle;
        }

        if (null !== $object->orderId) {
            $data['orderId'] = $object->orderId;
        }

        if (null !== $object->addressInputDeadline) {
            $data['addressInputDeadline'] = $object->addressInputDeadline;
        }

        if (null !== $object->redeemDate) {
            $data['redeemDate'] = $object->redeemDate;
        }

        if (null !== $object->redeem) {
            $data['redeemYn'] = $object->redeem ? 'Y' : 'N';
        }

        if (null !== $object->extendedFields) {
            $data['extendedFields'] = $object->extendedFields;
        }

        if (null !== $object->storeInfo) {
            $data['storeInfo'] = $object->storeInfo;
        }

        if (null !== $object->providerName) {
            $data['providerName'] = $object->providerName;
        }

        if (null !== $object->lastUpdatedAt) {
            $data['lastUpdatedAt'] = $object->lastUpdatedAt;
        }

        if (null !== $object->userMessage) {
            $data['userMessage'] = $object->userMessage;
        }

        if (null !== $object->sender) {
            $data['sender'] = $object->sender;
        }

        if (null !== $object->redeemUrl) {
            $data['redeemUrl'] = $object->redeemUrl;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CouponAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [CouponAttributes::class => true];
    }
}
