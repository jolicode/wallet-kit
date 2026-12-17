<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Android\Normalizer;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;

/**
 * Reads a Google Wallet resource (as returned by the REST API) back into a model by
 * matching its JSON keys to the model's constructor parameters, which share their names.
 * Each value is converted to the declared type: scalars (int64 numbers given as strings
 * and the other way round are accepted), {@see Color}, backed enums and nested models,
 * the latter through the serializer so their own normalizer reads them.
 *
 * Unknown keys ("kind", "version", "hasUsers"…) are ignored. Enum properties are typed
 * `XEnum|string`: a value this version does not know is kept as the raw string (see
 * {@see GoogleEnumValue::from()}), so a resource read from Google can be written back.
 *
 * Using classes list the element type of their list-typed parameters in
 * {@see denormalizationListTypes()}; scalar lists need no entry.
 */
trait GoogleDenormalizerTrait
{
    use DenormalizerAwareTrait;

    /**
     * @param array<string, mixed> $context
     */
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        return $this->denormalizeModel($data, $type, $format, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return \array_key_exists($type, $this->getSupportedTypes($format));
    }

    /**
     * Element type of the list-typed constructor parameters (a model class or a backed enum).
     *
     * @return array<string, class-string>
     */
    protected function denormalizationListTypes(): array
    {
        return [];
    }

    /**
     * @template T of object
     *
     * @param class-string<T>      $class
     * @param array<string, mixed> $context
     *
     * @return T
     */
    protected function denormalizeModel(mixed $data, string $class, ?string $format, array $context): object
    {
        $name = substr(strrchr('\\' . $class, '\\') ?: $class, 1);
        if ($data instanceof \ArrayObject) {
            // An empty object, as the normalizers produce it.
            $data = $data->getArrayCopy();
        }
        if (!\is_array($data)) {
            throw new InvalidPayloadException(\sprintf('Google Wallet "%s" data must be an object, %s given.', $name, get_debug_type($data)));
        }

        $constructor = (new \ReflectionClass($class))->getConstructor();
        if (null === $constructor) {
            return new $class();
        }

        $listTypes = $this->denormalizationListTypes();
        $args = [];
        foreach ($constructor->getParameters() as $parameter) {
            $key = $parameter->getName();

            if (!\array_key_exists($key, $data) || null === $data[$key]) {
                if ($parameter->isDefaultValueAvailable()) {
                    continue;
                }
                if ($parameter->allowsNull()) {
                    $args[$key] = null;

                    continue;
                }

                throw new InvalidPayloadException(\sprintf('Google Wallet "%s" requires the "%s" key.', $name, $key));
            }

            $args[$key] = $this->denormalizeGoogleValue($data[$key], $parameter->getType(), $listTypes[$key] ?? null, $name . '.' . $key, $format, $context);
        }

        return new $class(...$args);
    }

    /**
     * @param class-string|null    $listType
     * @param array<string, mixed> $context
     */
    private function denormalizeGoogleValue(mixed $value, ?\ReflectionType $type, ?string $listType, string $path, ?string $format, array $context): mixed
    {
        if ($type instanceof \ReflectionUnionType) {
            // XEnum|string|null: Google may answer with values added after this version.
            foreach ($type->getTypes() as $member) {
                if ($member instanceof \ReflectionNamedType && is_subclass_of($member->getName(), \BackedEnum::class)) {
                    return self::denormalizeGoogleEnum($value, $member->getName(), $path);
                }
            }
        }

        if (!$type instanceof \ReflectionNamedType) {
            throw new \LogicException(\sprintf('Google Wallet "%s" has a type the denormalizer does not handle.', $path));
        }

        $typeName = $type->getName();

        return match (true) {
            'string' === $typeName => \is_string($value) || \is_int($value) || \is_float($value) ? (string) $value : throw self::invalidGoogleType($path, 'a string', $value),
            'int' === $typeName => \is_int($value) || (\is_string($value) && 1 === preg_match('/^-?\d+$/D', $value)) || (\is_float($value) && floor($value) === $value) ? (int) $value : throw self::invalidGoogleType($path, 'an integer', $value),
            'float' === $typeName => \is_int($value) || \is_float($value) || (\is_string($value) && is_numeric($value)) ? (float) $value : throw self::invalidGoogleType($path, 'a number', $value),
            'bool' === $typeName => \is_bool($value) ? $value : throw self::invalidGoogleType($path, 'a boolean', $value),
            'array' === $typeName => $this->denormalizeGoogleList($value, $listType, $path, $format, $context),
            Color::class === $typeName => \is_string($value) ? self::denormalizeGoogleColor($value, $path) : throw self::invalidGoogleType($path, 'a color string', $value),
            is_subclass_of($typeName, \BackedEnum::class) => self::denormalizeGoogleEnum($value, $typeName, $path),
            default => $this->denormalizer->denormalize($value, $typeName, $format, $context),
        };
    }

    /**
     * @param class-string|null    $listType
     * @param array<string, mixed> $context
     *
     * @return list<mixed>
     */
    private function denormalizeGoogleList(mixed $value, ?string $listType, string $path, ?string $format, array $context): array
    {
        if (!\is_array($value)) {
            throw self::invalidGoogleType($path, 'a list', $value);
        }

        $items = [];
        foreach (array_values($value) as $i => $item) {
            $items[] = match (true) {
                null === $listType => \is_scalar($item) && !\is_bool($item) ? (string) $item : throw self::invalidGoogleType($path . '[' . $i . ']', 'a string', $item),
                is_subclass_of($listType, \BackedEnum::class) => self::denormalizeGoogleEnum($item, $listType, $path . '[' . $i . ']'),
                default => $this->denormalizer->denormalize($item, $listType, $format, $context),
            };
        }

        return $items;
    }

    /**
     * @param class-string<\BackedEnum> $enum
     */
    private static function denormalizeGoogleEnum(mixed $value, string $enum, string $path): \BackedEnum|string
    {
        return GoogleEnumValue::from($enum, $value) ?? throw self::invalidGoogleType($path, 'a string', $value);
    }

    /**
     * Accepts "#rrggbb" and "#rgb", in any case.
     */
    private static function denormalizeGoogleColor(string $value, string $path): Color
    {
        $value = trim($value);
        if (1 === preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/iD', $value, $m)) {
            $value = '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
        }

        try {
            return Color::fromHex($value);
        } catch (\InvalidArgumentException $e) {
            throw new InvalidPayloadException(\sprintf('Google Wallet "%s": %s', $path, $e->getMessage()), 0, $e);
        }
    }

    private static function invalidGoogleType(string $path, string $expected, mixed $value): InvalidPayloadException
    {
        return new InvalidPayloadException(\sprintf('Google Wallet "%s" must be %s, %s given.', $path, $expected, get_debug_type($value)));
    }
}
