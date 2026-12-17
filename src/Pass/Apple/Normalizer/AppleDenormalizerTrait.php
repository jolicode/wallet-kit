<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Normalizer;

use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Exception\InvalidPayloadException;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;

/**
 * Reads a pass.json dictionary back into an Apple model by matching its keys to
 * the model's constructor parameters (same names unless mapped), converting each
 * value to the declared type: scalars, {@see Color}, backed enums and nested models.
 *
 * Unknown keys are ignored, so a pass.json from a newer Wallet version still loads.
 */
trait AppleDenormalizerTrait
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
     * JSON key of the constructor parameters whose name differs.
     *
     * @return array<string, string>
     */
    protected function denormalizationKeys(): array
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
            // An empty dictionary, as the normalizers produce it.
            $data = $data->getArrayCopy();
        }
        if (!\is_array($data)) {
            throw new InvalidPayloadException(\sprintf('Apple Wallet "%s" data must be a dictionary, %s given.', $name, get_debug_type($data)));
        }

        $constructor = (new \ReflectionClass($class))->getConstructor();
        if (null === $constructor) {
            return new $class();
        }

        $listTypes = $this->denormalizationListTypes();
        $keys = $this->denormalizationKeys();
        $args = [];
        foreach ($constructor->getParameters() as $parameter) {
            $property = $parameter->getName();
            $key = $keys[$property] ?? $property;

            if (!\array_key_exists($key, $data) || null === $data[$key]) {
                if ($parameter->isDefaultValueAvailable()) {
                    continue;
                }
                if ($parameter->allowsNull()) {
                    $args[$property] = null;

                    continue;
                }

                throw new InvalidPayloadException(\sprintf('Apple Wallet "%s" requires the "%s" key.', $name, $key));
            }

            $args[$property] = $this->denormalizeValue($data[$key], $parameter->getType(), $listTypes[$property] ?? null, $name . '.' . $key, $format, $context);
        }

        return new $class(...$args);
    }

    /**
     * @param class-string|null    $listType
     * @param array<string, mixed> $context
     */
    private function denormalizeValue(mixed $value, ?\ReflectionType $type, ?string $listType, string $path, ?string $format, array $context): mixed
    {
        if (!$type instanceof \ReflectionNamedType) {
            // Union types (string|int|float, int|float) only hold scalars.
            if (!\is_scalar($value)) {
                throw new InvalidPayloadException(\sprintf('Apple Wallet "%s" must be a scalar, %s given.', $path, get_debug_type($value)));
            }

            return $value;
        }

        $typeName = $type->getName();

        return match (true) {
            'string' === $typeName => \is_scalar($value) && !\is_bool($value) ? (string) $value : throw self::invalidType($path, 'a string', $value),
            'int' === $typeName => \is_int($value) || (\is_string($value) && 1 === preg_match('/^-?\d+$/D', $value)) || (\is_float($value) && floor($value) === $value) ? (int) $value : throw self::invalidType($path, 'an integer', $value),
            'float' === $typeName => \is_int($value) || \is_float($value) || (\is_string($value) && is_numeric($value)) ? (float) $value : throw self::invalidType($path, 'a number', $value),
            'bool' === $typeName => \is_bool($value) ? $value : throw self::invalidType($path, 'a boolean', $value),
            'array' === $typeName => $this->denormalizeArray($value, $listType, $path, $format, $context),
            Color::class === $typeName => \is_string($value) ? self::denormalizeColor($value, $path) : throw self::invalidType($path, 'a color string', $value),
            is_subclass_of($typeName, \BackedEnum::class) => self::denormalizeEnum($value, $typeName, $path, $type->allowsNull() ? $context : []),
            default => $this->denormalizer->denormalize($value, $typeName, $format, $context),
        };
    }

    /**
     * @param class-string|null    $listType
     * @param array<string, mixed> $context
     *
     * @return array<mixed>
     */
    private function denormalizeArray(mixed $value, ?string $listType, string $path, ?string $format, array $context): array
    {
        if (!\is_array($value)) {
            throw self::invalidType($path, 'an array', $value);
        }

        if (null === $listType) {
            return $value;
        }

        $items = [];
        foreach (array_values($value) as $i => $item) {
            $item = is_subclass_of($listType, \BackedEnum::class)
                ? self::denormalizeEnum($item, $listType, $path . '[' . $i . ']', $context)
                : $this->denormalizer->denormalize($item, $listType, $format, $context);
            if (null !== $item) {
                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * @param class-string<\BackedEnum> $enum
     * @param array<string, mixed>      $context lenient mode ({@see AppleDenormalizerContext::LENIENT_ENUMS}) returns null for an unknown value
     */
    private static function denormalizeEnum(mixed $value, string $enum, string $path, array $context = []): ?\BackedEnum
    {
        if (!\is_string($value) && !\is_int($value)) {
            throw self::invalidType($path, 'a string', $value);
        }

        $case = $enum::tryFrom($value);
        if (null === $case && true === ($context[AppleDenormalizerContext::LENIENT_ENUMS] ?? false)) {
            $warnings = $context[AppleDenormalizerContext::WARNINGS] ?? null;
            if ($warnings instanceof \ArrayObject) {
                $warnings[] = \sprintf('Apple Wallet "%s" has an unknown value "%s": ignored.', $path, $value);
            }

            return null;
        }

        return $case ?? throw new InvalidPayloadException(\sprintf('Apple Wallet "%s" has an unknown value "%s". Expected one of: %s.', $path, $value, implode(', ', array_map(static fn (\BackedEnum $case): string => (string) $case->value, $enum::cases()))));
    }

    /**
     * Accepts "rgb(r, g, b)" (spaces optional), "#rrggbb" and "#rgb", as Wallet does.
     */
    private static function denormalizeColor(string $value, string $path): Color
    {
        $value = trim($value);

        try {
            if (1 === preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/iD', $value, $m)) {
                return Color::fromHex('#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3]);
            }

            return str_starts_with($value, '#') ? Color::fromHex($value) : Color::fromRgbString($value);
        } catch (\InvalidArgumentException $e) {
            throw new InvalidPayloadException(\sprintf('Apple Wallet "%s": %s', $path, $e->getMessage()), 0, $e);
        }
    }

    private static function invalidType(string $path, string $expected, mixed $value): InvalidPayloadException
    {
        return new InvalidPayloadException(\sprintf('Apple Wallet "%s" must be %s, %s given.', $path, $expected, get_debug_type($value)));
    }
}
