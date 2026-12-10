<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer\EventTicket;

use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\EventTicketAttributes;
use Jolicode\WalletKit\Pass\Samsung\Normalizer\Shared\SamsungFlatKeys;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * @phpstan-import-type EventTicketAttributesType from EventTicketAttributes
 */
class EventTicketAttributesNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param EventTicketAttributes $object
     * @param array<string, mixed>  $context
     *
     * @return EventTicketAttributesType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [
            'title' => $object->title,
            'providerName' => $object->providerName,
            'issueDate' => $object->issueDate,
            'reservationNumber' => $object->reservationNumber,
            'startDate' => $object->startDate,
            'noticeDesc' => $object->noticeDesc,
            'appLinkLogo' => $object->appLinkLogo,
            'appLinkName' => $object->appLinkName,
            'appLinkData' => $object->appLinkData,
        ];

        if (null !== $object->mainImg) {
            $data['mainImg'] = $object->mainImg;
        }

        if (null !== $object->logoImage) {
            $data += SamsungFlatKeys::prefix('logoImage', $this->normalizer->normalize($object->logoImage, $format, $context));
        }

        if (null !== $object->endDate) {
            $data['endDate'] = $object->endDate;
        }

        if (null !== $object->holderName) {
            $data['holderName'] = $object->holderName;
        }

        if (null !== $object->grade) {
            $data['grade'] = $object->grade;
        }

        if (null !== $object->seatNumber) {
            $data['seatNumber'] = $object->seatNumber;
        }

        if (null !== $object->entrance) {
            $data['entrance'] = $object->entrance;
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

        if (null !== $object->locations) {
            $locations = [];
            foreach ($object->locations as $location) {
                $locations[] = $this->normalizer->normalize($location, $format, $context);
            }
            $data['locations'] = SamsungFlatKeys::locations($locations);
        }

        if (null !== $object->preventCapture) {
            $data['preventCaptureYn'] = $object->preventCapture ? 'Y' : 'N';
        }

        if (null !== $object->noNetworkSupport) {
            $data['noNetworkSupportYn'] = $object->noNetworkSupport ? 'Y' : 'N';
        }

        if (null !== $object->reactivatable) {
            $data['reactivatableYn'] = $object->reactivatable ? 'Y' : 'N';
        }

        if (null !== $object->eventId) {
            $data['eventId'] = $object->eventId;
        }

        if (null !== $object->groupingId) {
            $data['groupingId'] = $object->groupingId;
        }

        if (null !== $object->orderId) {
            $data['orderId'] = $object->orderId;
        }

        if (null !== $object->subtitle1) {
            $data['subtitle1'] = $object->subtitle1;
        }

        if (null !== $object->wideImage) {
            $data['wideImage'] = $object->wideImage;
        }

        if (null !== $object->classification) {
            $data['classification'] = $object->classification;
        }

        if (null !== $object->idPhoto) {
            $data['idPhoto'] = $object->idPhoto;
        }

        if (null !== $object->seatClass) {
            $data['seatClass'] = $object->seatClass;
        }

        if (null !== $object->seatLayoutImage) {
            $data['seatLayoutImage'] = $object->seatLayoutImage;
        }

        if (null !== $object->user) {
            $data['user'] = $object->user;
        }

        if (null !== $object->certification) {
            $data['certification'] = $object->certification;
        }

        if (null !== $object->displayRedeemButton) {
            $data['displayRedeemButtonYn'] = $object->displayRedeemButton ? 'Y' : 'N';
        }

        if (null !== $object->person1) {
            $data['person1'] = $object->person1;
        }

        if (null !== $object->extendedFields) {
            $data['extendedFields'] = $object->extendedFields;
        }

        if (null !== $object->csInfo) {
            $data['csInfo'] = $object->csInfo;
        }

        if (null !== $object->privacyMode) {
            $data['privacyModeYn'] = $object->privacyMode ? 'Y' : 'N';
        }

        if (null !== $object->blinkColor) {
            $data['blinkColor'] = $object->blinkColor->hex();
        }

        if (null !== $object->providerViewLink) {
            $data['providerViewLink'] = $object->providerViewLink;
        }

        if (null !== $object->selectorId) {
            $data['selectorId'] = $object->selectorId;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof EventTicketAttributes;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [EventTicketAttributes::class => true];
    }
}
