<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Common\Color;

/**
 * Instantiates a payload model with *every* constructor argument populated (recursively),
 * so conformance tests see every key a normalizer can emit.
 */
final class ModelPopulator
{
    /**
     * @param array<class-string, \Closure(): object> $factories explicit instances for models whose constructors validate combinations
     */
    public function __construct(
        private readonly array $factories = [],
    ) {
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function populate(string $class, int $depth = 0): object
    {
        if (\array_key_exists($class, $this->factories)) {
            return ($this->factories[$class])();
        }

        if (Color::class === $class) {
            return Color::fromHex('#112233');
        }

        $reflection = new \ReflectionClass($class);
        if ($reflection->isEnum()) {
            $cases = (new \ReflectionEnum($class))->getCases();

            return $cases[\count($cases) - 1]->getValue();
        }

        $constructor = $reflection->getConstructor();
        if (null === $constructor) {
            return $reflection->newInstance();
        }

        $listTypes = self::listParamTypes($constructor);
        $args = [];
        foreach ($constructor->getParameters() as $parameter) {
            $args[$parameter->getName()] = $this->valueFor($reflection, $parameter, $listTypes, $depth);
        }

        return $reflection->newInstanceArgs($args);
    }

    /**
     * @param \ReflectionClass<object> $owner
     * @param array<string, string>    $listTypes
     */
    private function valueFor(\ReflectionClass $owner, \ReflectionParameter $parameter, array $listTypes, int $depth): mixed
    {
        $type = $parameter->getType();
        if ($type instanceof \ReflectionUnionType) {
            $type = $type->getTypes()[0];
        }
        if (!$type instanceof \ReflectionNamedType) {
            throw new \LogicException(\sprintf('%s::$%s has no simple type', $owner->getName(), $parameter->getName()));
        }

        $name = $type->getName();
        if ($depth > 6) {
            return $parameter->allowsNull() ? null : self::scalar($name);
        }

        if ('array' === $name) {
            $item = $listTypes[$parameter->getName()] ?? null;
            if (null === $item) {
                // Free-form developer payload such as Apple's userInfo.
                return ['key' => 'value'];
            }
            if ('array' === $item) {
                return [['key' => 'value']];
            }

            return [$this->scalarOrObject(self::resolveClass($owner, $item), $depth + 1)];
        }

        return $this->scalarOrObject($name, $depth + 1);
    }

    private function scalarOrObject(string $type, int $depth): mixed
    {
        if (\in_array($type, ['string', 'int', 'float', 'bool'], true)) {
            return self::scalar($type);
        }

        /* @var class-string $type */
        return $this->populate($type, $depth);
    }

    private static function scalar(string $type): mixed
    {
        return match ($type) {
            'string' => 'x',
            'int' => 1,
            'float' => 1.5,
            'bool' => true,
            default => throw new \LogicException('Unsupported scalar ' . $type),
        };
    }

    /**
     * @return array<string, string>
     */
    private static function listParamTypes(\ReflectionMethod $constructor): array
    {
        $doc = $constructor->getDocComment();
        if (false === $doc) {
            return [];
        }

        $types = [];
        preg_match_all('/@param\s+list<([\\\\\w]+)(?:\|string)?>(?:\|null)?\s+\$(\w+)/', $doc, $matches, \PREG_SET_ORDER);
        foreach ($matches as $match) {
            $types[$match[2]] = $match[1];
        }
        preg_match_all('/@param\s+list<array(?:<[^>]*>)?>(?:\|null)?\s+\$(\w+)/', $doc, $matches, \PREG_SET_ORDER);
        foreach ($matches as $match) {
            $types[$match[1]] = 'array';
        }
        preg_match_all('/@param\s+([\\\\\w]+)\[\](?:\|null)?\s+\$(\w+)/', $doc, $matches, \PREG_SET_ORDER);
        foreach ($matches as $match) {
            $types[$match[2]] = $match[1];
        }

        return $types;
    }

    /**
     * @param \ReflectionClass<object> $owner
     */
    private static function resolveClass(\ReflectionClass $owner, string $short): string
    {
        if (\in_array($short, ['string', 'int', 'float', 'bool'], true)) {
            return $short;
        }

        $source = (string) file_get_contents((string) $owner->getFileName());
        if (1 === preg_match('/^use\s+([\\\\\w]+\\\\' . preg_quote($short, '/') . ');/m', $source, $m)) {
            return $m[1];
        }

        return $owner->getNamespaceName() . '\\' . $short;
    }
}
