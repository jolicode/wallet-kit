<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer;

use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Normalizes a CardTemplate into Samsung's {"cardTemplate": {…}} payload.
 *
 * Context keys:
 * - PARTNER_ID ("prtnrId", injected first);
 * - CARD_ID (template "cardId", injected on update).
 *
 * @phpstan-import-type CardTemplateEnvelopeType from CardTemplate
 */
class CardTemplateNormalizer implements NormalizerInterface, DenormalizerInterface
{
    public const PARTNER_ID = 'samsung_partner_id';
    public const CARD_ID = 'samsung_card_id';

    private const STRING_FIELDS = ['designType', 'desc', 'category', 'appLogoImg', 'prtnrAppPckgName'];
    private const FLAG_FIELDS = ['saveInServerYn', 'noNetworkSupportYn', 'shareButtonExposureYN', 'privacyModeYn', 'preventCaptureYn', 'testingModeOff'];

    /**
     * @param CardTemplate         $object
     * @param array<string, mixed> $context
     *
     * @return CardTemplateEnvelopeType
     */
    public function normalize(mixed $object, ?string $format = null, array $context = []): array|string|int|float|bool|\ArrayObject|null
    {
        $data = [];

        if (\array_key_exists(self::PARTNER_ID, $context) && null !== $context[self::PARTNER_ID]) {
            $data['prtnrId'] = (string) $context[self::PARTNER_ID];
        }
        if (\array_key_exists(self::CARD_ID, $context) && null !== $context[self::CARD_ID]) {
            $data['cardId'] = (string) $context[self::CARD_ID];
        }

        $data['templateRefId'] = $object->templateRefId;
        $data['title'] = $object->title;

        if (null !== $object->countryCode) {
            $data['countryCode'] = $object->countryCode;
        }
        if (null !== $object->cardType) {
            $data['cardType'] = $object->cardType->value;
        }
        if (null !== $object->subType) {
            $data['subType'] = $object->subType->value;
        }

        foreach (self::STRING_FIELDS as $field) {
            if (null !== $object->{$field}) {
                $data[$field] = $object->{$field};
            }
        }
        foreach (self::FLAG_FIELDS as $field) {
            if (null !== $object->{$field}) {
                $data[$field] = $object->{$field} ? 'Y' : 'N';
            }
        }

        /** @var CardTemplateEnvelopeType $envelope */
        $envelope = ['cardTemplate' => $data];

        return $envelope;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof CardTemplate;
    }

    /**
     * Accepts both the {"cardTemplate": {…}} envelope and the bare template object.
     *
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): CardTemplate
    {
        if (!\is_array($data)) {
            throw new \InvalidArgumentException('Samsung card template data must be an array.');
        }
        if (\array_key_exists('cardTemplate', $data) && \is_array($data['cardTemplate'])) {
            $data = $data['cardTemplate'];
        }
        if (!\array_key_exists('templateRefId', $data) || !\array_key_exists('title', $data)) {
            throw new \InvalidArgumentException('Samsung card template data requires "templateRefId" and "title".');
        }

        $template = new CardTemplate(
            templateRefId: (string) $data['templateRefId'],
            title: (string) $data['title'],
            countryCode: \array_key_exists('countryCode', $data) ? (string) $data['countryCode'] : null,
            cardType: \array_key_exists('cardType', $data) ? CardTypeEnum::from((string) $data['cardType']) : null,
            subType: \array_key_exists('subType', $data) ? CardSubTypeEnum::from((string) $data['subType']) : null,
        );

        foreach (self::STRING_FIELDS as $field) {
            if (\array_key_exists($field, $data) && null !== $data[$field]) {
                $template->{$field} = (string) $data[$field];
            }
        }
        foreach (self::FLAG_FIELDS as $field) {
            if (\array_key_exists($field, $data) && null !== $data[$field]) {
                $template->{$field} = true === $data[$field] || 'Y' === $data[$field];
            }
        }

        return $template;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return CardTemplate::class === $type;
    }

    /** @return array<class-string, bool> */
    public function getSupportedTypes(?string $format): array
    {
        return [CardTemplate::class => true];
    }
}
