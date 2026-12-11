<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Normalizer;

use Jolicode\WalletKit\Pass\Samsung\Model\CardTemplate;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\AuxiliaryPresetEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\CardTemplateLayout;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\CardTemplateStateEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\HeaderPresetEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutAuxiliary;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutEntry;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutHeader;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\LayoutPrimary;
use Jolicode\WalletKit\Pass\Samsung\Model\Template\PrimaryPresetEnum;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Normalizes a CardTemplate into Samsung's {"cardTemplate": {…}} payload, layout included.
 *
 * Denormalization accepts the envelope or the bare object, and ignores keys that only
 * appear in API responses (cardId, provisioningType, …), so the "template" object
 * returned by SamsungWalletClient::getCardTemplate() can be fed back as is.
 *
 * @phpstan-import-type CardTemplateEnvelopeType from CardTemplate
 * @phpstan-import-type LayoutEntryType from LayoutEntry
 */
class CardTemplateNormalizer implements NormalizerInterface, DenormalizerInterface
{
    private const STRING_FIELDS = ['title', 'countryCode', 'designType', 'desc', 'category', 'appLogoImg', 'prtnrAppPckgName', 'prtnrCardData', 'prtnrCardState'];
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

        foreach (self::STRING_FIELDS as $field) {
            if (null !== $object->{$field}) {
                $data[$field] = $object->{$field};
            }
        }
        if (null !== $object->cardType) {
            $data['cardType'] = $object->cardType->value;
        }
        if (null !== $object->subType) {
            $data['subType'] = $object->subType->value;
        }
        if (null !== $object->state) {
            $data['state'] = $object->state->value;
        }
        foreach (self::FLAG_FIELDS as $field) {
            if (null !== $object->{$field}) {
                $data[$field] = $object->{$field} ? 'Y' : 'N';
            }
        }
        if (null !== $object->layout) {
            $data['layout'] = self::normalizeLayout($object->layout);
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

        $template = new CardTemplate(
            cardType: self::has($data, 'cardType') ? CardTypeEnum::from((string) $data['cardType']) : null,
            subType: self::has($data, 'subType') ? CardSubTypeEnum::from((string) $data['subType']) : null,
            // Samsung owns most states: tolerate one this library does not know yet.
            state: self::has($data, 'state') ? CardTemplateStateEnum::tryFrom((string) $data['state']) : null,
        );

        foreach (self::STRING_FIELDS as $field) {
            if (self::has($data, $field)) {
                $template->{$field} = (string) $data[$field];
            }
        }
        foreach (self::FLAG_FIELDS as $field) {
            if (self::has($data, $field)) {
                $template->{$field} = true === $data[$field] || 'Y' === $data[$field];
            }
        }
        if (self::has($data, 'layout')) {
            $template->layout = self::denormalizeLayout(self::section($data, 'layout'));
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

    /**
     * @return array<string, mixed>
     */
    private static function normalizeLayout(CardTemplateLayout $layout): array
    {
        $primary = [
            'preset' => $layout->primary->preset->value,
            'entries' => self::normalizeEntries($layout->primary->entries),
        ];
        if (null !== $layout->primary->useBoardingTime) {
            $primary['useBoardingTime'] = $layout->primary->useBoardingTime;
        }

        $auxiliary = [];
        if (null !== $layout->auxiliary->preset) {
            $auxiliary['preset'] = $layout->auxiliary->preset->value;
        }
        $auxiliary['entries'] = self::normalizeEntries($layout->auxiliary->entries);

        return [
            'header' => [
                'preset' => $layout->header->preset->value,
                'entries' => self::normalizeEntries($layout->header->entries),
            ],
            'primary' => $primary,
            'auxiliary' => $auxiliary,
        ];
    }

    /**
     * @param list<LayoutEntry> $entries
     *
     * @return list<LayoutEntryType>
     */
    private static function normalizeEntries(array $entries): array
    {
        return array_map(static fn (LayoutEntry $entry): array => ['entryName' => $entry->entryName, 'entryKey' => $entry->entryKey], $entries);
    }

    /**
     * @param array<string, mixed> $layout
     */
    private static function denormalizeLayout(array $layout): CardTemplateLayout
    {
        $header = self::section($layout, 'header');
        $primary = self::section($layout, 'primary');
        $auxiliary = self::has($layout, 'auxiliary') ? self::section($layout, 'auxiliary') : [];

        if (!self::has($header, 'preset') || !self::has($primary, 'preset')) {
            throw new \InvalidArgumentException('Samsung card template layout requires "header.preset" and "primary.preset".');
        }

        return new CardTemplateLayout(
            header: new LayoutHeader(
                HeaderPresetEnum::from((string) $header['preset']),
                self::denormalizeEntries($header),
            ),
            primary: new LayoutPrimary(
                PrimaryPresetEnum::from((string) $primary['preset']),
                self::denormalizeEntries($primary),
                self::has($primary, 'useBoardingTime') ? (bool) $primary['useBoardingTime'] : null,
            ),
            auxiliary: new LayoutAuxiliary(
                self::has($auxiliary, 'preset') ? AuxiliaryPresetEnum::from((string) $auxiliary['preset']) : null,
                self::denormalizeEntries($auxiliary),
            ),
        );
    }

    /**
     * @param array<string, mixed> $section
     *
     * @return list<LayoutEntry>
     */
    private static function denormalizeEntries(array $section): array
    {
        if (!self::has($section, 'entries')) {
            return [];
        }
        if (!\is_array($section['entries'])) {
            throw new \InvalidArgumentException('Samsung card template layout "entries" must be a list.');
        }

        $entries = [];
        foreach ($section['entries'] as $entry) {
            if (!\is_array($entry) || !\array_key_exists('entryName', $entry) || !\array_key_exists('entryKey', $entry)) {
                throw new \InvalidArgumentException('Samsung card template layout entries require "entryName" and "entryKey".');
            }
            $entries[] = new LayoutEntry((string) $entry['entryName'], (string) $entry['entryKey']);
        }

        return $entries;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private static function section(array $data, string $key): array
    {
        if (!\array_key_exists($key, $data) || !\is_array($data[$key])) {
            throw new \InvalidArgumentException(\sprintf('Samsung card template "%s" must be an object.', $key));
        }

        return $data[$key];
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function has(array $data, string $key): bool
    {
        return \array_key_exists($key, $data) && null !== $data[$key];
    }
}
