<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Api\Apple\ApplePassImages;
use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\PassDesigner\Internal\TemplateBuilderMapper;
use Jolicode\WalletKit\Builder\PassDesigner\Internal\TemplateFiles;
use Jolicode\WalletKit\Builder\PassDesigner\Internal\TemporaryDirectory;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Exception\InvalidPassDesignerTemplateException;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Jolicode\WalletKit\Exception\UnknownTemplateFieldException;
use Jolicode\WalletKit\Pass\Apple\Model\Barcode;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Normalizer\AppleDenormalizerContext;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * A pass designed in Apple's Pass Designer (a .pkpasstemplate), personalized per
 * holder and turned into a WalletKit builder for Apple, Google and Samsung Wallet:
 *
 *     $template = PassDesignerTemplate::load('/passes/Membership.pkpasstemplate')
 *         ->withFieldValue('DOG_NAME', 'Rex')
 *         ->withBarcodeMessage('MEMBER-42');
 *     $builder = $template->toBuilder($context, new CallableImageUrlResolver(fn ($image, $path) => $cdn->upload($path)));
 *
 *     $built = $builder->build();
 *     $pkpass = $packager->package($built->apple(), $template->appleImages(), $template->localizations());
 *
 * Instances are immutable: every with*() method returns a modified copy. A serialized template embeds its
 * images, written back to a new temporary directory when it is unserialized.
 */
final class PassDesignerTemplate
{
    /** pass.json keys the Google and Samsung payloads are built from; any other key stays Apple-only. */
    private const array MAPPED_KEYS = [
        'formatVersion', 'passTypeIdentifier', 'serialNumber', 'teamIdentifier', 'organizationName', 'description',
        'barcodes', 'backgroundColor', 'foregroundColor', 'logoText',
        'expirationDate', 'voided', 'groupingIdentifier', 'semantics',
    ];

    private const string UTF8_BOM = "\xEF\xBB\xBF";

    /**
     * @param array<string, string>                $images        bundle file name ("logo@2x.png", "fr.lproj/strip.png") => local path
     * @param array<string, array<string, string>> $localizations locale => pass.strings entries
     * @param array<string, mixed>                 $tooling       tooling.json
     */
    private function __construct(
        private Pass $pass,
        private array $images,
        private array $localizations,
        private array $tooling = [],
        // Keeps the images of a zipped template on disk as long as a copy of the template (or a builder,
        // or the ApplePassImages it returned) is alive.
        private ?TemporaryDirectory $temporaryDirectory = null,
        /** @var list<string> */
        private array $warnings = [],
    ) {
    }

    /**
     * @return array{pass: Pass, images: array<string, string>, localizations: array<string, array<string, string>>, tooling: array<string, mixed>, warnings: list<string>}
     */
    public function __serialize(): array
    {
        $images = [];
        foreach ($this->images as $filename => $path) {
            $content = @file_get_contents($path);
            if (false === $content) {
                throw new InvalidPassDesignerTemplateException(\sprintf('Unable to read the template image "%s" from "%s" to serialize it.', $filename, $path));
            }
            $images[$filename] = $content;
        }

        return ['pass' => $this->pass, 'images' => $images, 'localizations' => $this->localizations, 'tooling' => $this->tooling, 'warnings' => $this->warnings];
    }

    /**
     * @param array{pass: Pass, images: array<string, string>, localizations: array<string, array<string, string>>, tooling: array<string, mixed>, warnings?: list<string>} $data
     */
    public function __unserialize(array $data): void
    {
        $this->pass = $data['pass'];
        $this->localizations = $data['localizations'];
        $this->tooling = $data['tooling'];
        $this->warnings = $data['warnings'] ?? [];
        $this->images = [];
        $this->temporaryDirectory = null;

        // The images go to a new directory, owned by this copy: the original's may be gone already.
        foreach ($data['images'] as $filename => $content) {
            $this->temporaryDirectory ??= new TemporaryDirectory();
            $this->images[$filename] = $this->temporaryDirectory->write($filename, $content);
        }
    }

    public function __clone()
    {
        $this->pass = self::copy($this->pass);
    }

    /**
     * Reads a template saved by Pass Designer: the .pkpasstemplate directory, or a ZIP of it (requires ext-zip).
     *
     * @throws InvalidPassDesignerTemplateException when the template can't be read or its pass.json is invalid
     */
    public static function load(string $path, ?DenormalizerInterface $denormalizer = null): self
    {
        $files = TemplateFiles::read($path);

        $json = self::stripBom($files->passJson);
        try {
            $data = json_decode($json, false, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidPassDesignerTemplateException(\sprintf('The pass.json of "%s" is not valid JSON: %s.', $path, $e->getMessage()), 0, $e);
        }
        // Decoded as objects first, so that a list where an object is expected ([] vs {}) can be told apart.
        self::assertPassJsonShape($data, $path);
        $data = json_decode($json, true, 64, \JSON_THROW_ON_ERROR);

        // A template saved by a newer Pass Designer may use enum values this version doesn't know: skip them.
        /** @var \ArrayObject<int, string> $warnings */
        $warnings = new \ArrayObject();
        try {
            $pass = ($denormalizer ?? WalletSerializerFactory::create())->denormalize($data, Pass::class, null, [
                AppleDenormalizerContext::LENIENT_ENUMS => true,
                AppleDenormalizerContext::WARNINGS => $warnings,
            ]);
        } catch (InvalidPayloadException $e) {
            throw new InvalidPassDesignerTemplateException(\sprintf('The pass.json of "%s" is invalid: %s', $path, $e->getMessage()), 0, $e);
        }

        $tooling = [];
        if (null !== $files->toolingJson) {
            $decoded = json_decode(self::stripBom($files->toolingJson), true);
            $tooling = \is_array($decoded) ? $decoded : [];
        }

        return new self($pass, $files->images, $files->localizations, $tooling, $files->temporaryDirectory, array_values($warnings->getArrayCopy()));
    }

    /**
     * A template from a pass model built in code, e.g. read from a pass.json with the serializer.
     *
     * @param array<string, string>                $images        bundle file name ("logo@2x.png") => local path
     * @param array<string, array<string, string>> $localizations locale => pass.strings entries
     */
    public static function fromPass(Pass $pass, array $images = [], array $localizations = []): self
    {
        foreach (array_keys($images) as $filename) {
            self::parseImageFilename($filename);
        }

        return new self(self::copy($pass), $images, $localizations);
    }

    /**
     * A copy of the personalized Apple pass.
     */
    public function pass(): Pass
    {
        return self::copy($this->pass);
    }

    /**
     * What {@see load()} skipped from pass.json, e.g. enum values unknown to this version.
     *
     * @return list<string>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    public function style(): PassTypeEnum
    {
        return $this->pass->passType;
    }

    /**
     * The builder {@see toBuilder()} returns when no vertical is forced.
     */
    public function vertical(): PassDesignerVerticalEnum
    {
        return PassDesignerVerticalEnum::forPass($this->pass);
    }

    /**
     * Pass Designer version that saved the template (tooling.json), if known.
     */
    public function designerVersion(): ?string
    {
        $version = $this->tooling['designerVersion'] ?? null;

        return \is_string($version) ? $version : null;
    }

    /**
     * Keys of every field of the pass (header, primary, secondary, auxiliary, back, additional info, footer).
     *
     * @return list<string>
     */
    public function fieldKeys(): array
    {
        return array_map(static fn (Field $field): string => $field->key, $this->fields());
    }

    /**
     * A copy of the field with this key.
     *
     * @throws UnknownTemplateFieldException
     */
    public function field(string $key): Field
    {
        return clone $this->findField($key);
    }

    /**
     * Sets the value of a field, e.g. a placeholder like "DOG_NAME". Dates are written in ISO 8601,
     * as Wallet expects for fields with a dateStyle. The field's attributedValue (rich text, e.g. a link),
     * which Apple Wallet shows instead of the value, is removed: it would still show the template's text.
     *
     * @throws UnknownTemplateFieldException
     */
    public function withFieldValue(string $key, string|int|float|\DateTimeInterface $value, ?string $changeMessage = null): self
    {
        $copy = clone $this;
        $field = $copy->findField($key);
        $field->value = $value instanceof \DateTimeInterface ? $value->format(\DATE_ATOM) : $value;
        $field->attributedValue = null;
        if (null !== $changeMessage) {
            $field->changeMessage = $changeMessage;
        }

        return $copy;
    }

    /**
     * Sets several field values at once (key => value).
     *
     * @param array<string, string|int|float|\DateTimeInterface> $values
     *
     * @throws UnknownTemplateFieldException
     */
    public function withFieldValues(array $values): self
    {
        $copy = $this;
        foreach ($values as $key => $value) {
            $copy = $copy->withFieldValue((string) $key, $value);
        }

        return $copy;
    }

    /**
     * @throws UnknownTemplateFieldException
     */
    public function withFieldLabel(string $key, ?string $label): self
    {
        $copy = clone $this;
        $copy->findField($key)->label = $label;

        return $copy;
    }

    /**
     * Replaces the message of the template's barcodes, keeping their formats. The text shown under a barcode
     * becomes $altText when given, else the new message when it repeated the old one.
     *
     * @throws InvalidPassDesignerTemplateException when the template has no barcode
     */
    public function withBarcodeMessage(string $message, ?string $altText = null): self
    {
        if ([] === $this->pass->barcodes) {
            throw new InvalidPassDesignerTemplateException('The template has no barcode: call withBarcodes(), or addAppleBarcode() on the builder.');
        }

        $copy = clone $this;
        foreach ($copy->pass->barcodes as $barcode) {
            // A placeholder text that repeated the placeholder message repeats the new one.
            $barcode->altText = $altText ?? ($barcode->altText === $barcode->message ? $message : $barcode->altText);
            $barcode->message = $message;
        }

        return $copy;
    }

    /**
     * Replaces the template's barcodes. The first one is also the Google and Samsung barcode.
     *
     * @param list<Barcode> $barcodes
     */
    public function withBarcodes(array $barcodes): self
    {
        $copy = clone $this;
        $copy->pass->barcodes = array_map(static fn (Barcode $barcode): Barcode => clone $barcode, $barcodes);

        return $copy;
    }

    /**
     * Adds or replaces an image, e.g. a per-holder background or thumbnail.
     *
     * @param int $scale 1, 2 or 3
     */
    public function withImage(ApplePassImageEnum|string $image, string $path, int $scale = 1, ?string $locale = null): self
    {
        $copy = clone $this;
        $copy->images[ApplePassImages::filename($image, $scale, $locale)] = $path;
        ksort($copy->images);

        return $copy;
    }

    /**
     * Removes every scale and localized version of an image.
     */
    public function withoutImage(ApplePassImageEnum|string $image): self
    {
        if (\is_string($image)) {
            $image = ApplePassImageEnum::tryFrom($image) ?? throw new InvalidPassDesignerTemplateException(\sprintf('Unknown Apple pass image "%s".', $image));
        }
        $copy = clone $this;
        $copy->images = array_filter($copy->images, static fn (string $filename): bool => self::parseImageFilename($filename)[0] !== $image, \ARRAY_FILTER_USE_KEY);

        return $copy;
    }

    /**
     * @return array<string, string> bundle file name => local path
     */
    public function images(): array
    {
        return $this->images;
    }

    /**
     * The template's images, for {@see \Jolicode\WalletKit\Api\Apple\ApplePassPackager::package()}.
     */
    public function appleImages(): ApplePassImages
    {
        // The images of a zipped template live in a temporary directory: keep it as long as the image list.
        $images = new ApplePassImages($this->temporaryDirectory);
        foreach ($this->images as $filename => $path) {
            [$image, $scale, $locale] = self::parseImageFilename($filename);
            $images->add($image, $path, $scale, $locale);
        }

        return $images;
    }

    /**
     * Local path of the largest unlocalized version of an image, if the template has it.
     */
    public function imagePath(ApplePassImageEnum $image): ?string
    {
        foreach ([3, 2, 1] as $scale) {
            $filename = ApplePassImages::filename($image, $scale);
            if (\array_key_exists($filename, $this->images)) {
                return $this->images[$filename];
            }
        }

        return null;
    }

    /**
     * The template's pass.strings entries by locale, for {@see \Jolicode\WalletKit\Api\Apple\ApplePassPackager::package()}.
     *
     * @return array<string, array<string, string>>
     */
    public function localizations(): array
    {
        return $this->localizations;
    }

    /**
     * pass.json keys of the template that only reach Apple Wallet: Google and Samsung have no equivalent
     * the builders fill from them (NFC, beacons, locations, featured actions, service URLs, …).
     *
     * @return list<string>
     */
    public function unmappedKeys(?NormalizerInterface $normalizer = null): array
    {
        $data = ($normalizer ?? WalletSerializerFactory::create())->normalize($this->pass);
        \assert(\is_array($data));

        $mapped = [...self::MAPPED_KEYS, $this->pass->passType->value];

        return array_values(array_filter(array_keys($data), static fn (string $key): bool => !\in_array($key, $mapped, true)));
    }

    /**
     * Returns the context with an Apple slice taken from the template's identity (team, pass type
     * identifier, organization, description) and this pass's serial number. The web service URL
     * and token already configured on the context are kept.
     */
    public function appleContext(WalletPlatformContext $context, string $serialNumber): WalletPlatformContext
    {
        return $context->withApple(
            teamIdentifier: $this->pass->teamIdentifier,
            passTypeIdentifier: $this->pass->passTypeIdentifier,
            serialNumber: $serialNumber,
            organizationName: $this->pass->organizationName,
            description: $this->pass->description,
            formatVersion: $this->pass->formatVersion,
        );
    }

    /**
     * The vertical builder for this template, already filled from it, for every platform of the context.
     *
     * The Apple pass is the template itself (style, fields, images, colors, every pass.json key), with the
     * identity, web service and serial number of the context, and what you then set on the builder.
     * Google and Samsung payloads are derived from the template; their images come from $images.
     *
     * @param ImageUrlResolverInterface|null $images public URLs of the images for Google and Samsung
     * @param PassDesignerVerticalEnum|null  $as     another vertical than {@see vertical()}, e.g. GIFT_CARD for a store card
     * @param string|null                    $locale the pass.strings locale whose texts Google and Samsung show; untranslated texts stay
     *                                               as they are. Defaults to the template's development region (tooling.json),
     *                                               else "en", else the first localization, so that localization keys are not shown
     *
     * @throws InvalidPassDesignerTemplateException when the template lacks what the vertical needs (e.g. semantic tags for a flight)
     */
    public function toBuilder(WalletPlatformContext $context, ?ImageUrlResolverInterface $images = null, ?PassDesignerVerticalEnum $as = null, ?string $locale = null): AbstractWalletBuilder
    {
        if (null !== $locale && !\array_key_exists($locale, $this->localizations)) {
            throw new InvalidPassDesignerTemplateException(\sprintf('The template has no "%s" localization. Available: %s.', $locale, [] === $this->localizations ? 'none' : implode(', ', array_keys($this->localizations))));
        }

        $locale ??= $this->defaultLocale();
        $strings = null !== $locale ? $this->localizations[$locale] : [];

        return (new TemplateBuilderMapper($this, $images, $strings))->map($context, $as ?? $this->vertical());
    }

    /**
     * The temporary directory holding the images of a zipped (or unserialized) template.
     *
     * @internal
     */
    public function temporaryDirectory(): ?TemporaryDirectory
    {
        return $this->temporaryDirectory;
    }

    /**
     * The locale whose strings Google and Samsung show when none is given: the development region of
     * tooling.json, else English, else the first localization.
     */
    private function defaultLocale(): ?string
    {
        if ([] === $this->localizations) {
            return null;
        }

        $candidates = [];
        foreach (['developmentRegion', 'defaultLocale', 'defaultLanguage', 'locale'] as $key) {
            $value = $this->tooling[$key] ?? null;
            if (\is_string($value) && '' !== $value) {
                $candidates[] = $value;
            }
        }
        $candidates[] = 'en';

        foreach ($candidates as $candidate) {
            foreach ([$candidate, explode('-', str_replace('_', '-', $candidate))[0]] as $locale) {
                if (\array_key_exists($locale, $this->localizations)) {
                    return $locale;
                }
            }
        }

        return array_key_first($this->localizations);
    }

    private static function stripBom(string $content): string
    {
        return str_starts_with($content, self::UTF8_BOM) ? substr($content, \strlen(self::UTF8_BOM)) : $content;
    }

    /**
     * Rejects shapes the denormalizers would accept or turn into a crash: a non-integer, infinite or
     * out-of-range formatVersion, a style key that is not an object, a userInfo list.
     */
    private static function assertPassJsonShape(mixed $data, string $path): void
    {
        if (!$data instanceof \stdClass) {
            throw new InvalidPassDesignerTemplateException(\sprintf('The pass.json of "%s" must be a JSON object.', $path));
        }

        if (property_exists($data, 'formatVersion')) {
            $version = $data->formatVersion;
            if (!\is_int($version) || $version < 1) {
                throw new InvalidPassDesignerTemplateException(\sprintf('The pass.json of "%s" is invalid: "formatVersion" must be an integer of at least 1, %s given.', $path, json_encode($version)));
            }
        }

        foreach (PassTypeEnum::cases() as $style) {
            if (property_exists($data, $style->value) && !$data->{$style->value} instanceof \stdClass) {
                throw new InvalidPassDesignerTemplateException(\sprintf('The pass.json of "%s" is invalid: "%s" must be an object.', $path, $style->value));
            }
        }

        if (property_exists($data, 'userInfo') && !$data->userInfo instanceof \stdClass) {
            throw new InvalidPassDesignerTemplateException(\sprintf('The pass.json of "%s" is invalid: "userInfo" must be an object.', $path));
        }
    }

    /**
     * @return list<Field>
     */
    private function fields(): array
    {
        $s = $this->pass->structure;

        return [...$s->headerFields, ...$s->primaryFields, ...$s->secondaryFields, ...$s->auxiliaryFields, ...$s->backFields, ...$s->additionalInfoFields, ...$s->footerFields];
    }

    private function findField(string $key): Field
    {
        foreach ($this->fields() as $field) {
            if ($field->key === $key) {
                return $field;
            }
        }

        throw UnknownTemplateFieldException::forKey($key, $this->fieldKeys());
    }

    /**
     * @return array{0: ApplePassImageEnum, 1: int, 2: string|null} image, scale and locale
     */
    private static function parseImageFilename(string $filename): array
    {
        if (1 !== preg_match('#^(?:([^/]+)\.lproj/)?([A-Za-z]+)(?:@([23])x)?\.png$#D', $filename, $m) || null === ($image = ApplePassImageEnum::tryFrom($m[2]))) {
            throw new InvalidPassDesignerTemplateException(\sprintf('Unexpected image file name "%s": expected "[{locale}.lproj/]{image}[@2x|@3x].png".', $filename));
        }

        return [$image, '' === ($m[3] ?? '') ? 1 : (int) $m[3], '' === $m[1] ? null : $m[1]];
    }

    private static function copy(Pass $pass): Pass
    {
        $copy = unserialize(serialize($pass));
        \assert($copy instanceof Pass);

        return $copy;
    }
}
