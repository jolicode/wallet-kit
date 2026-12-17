<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use PHPUnit\Framework\Assert;

/**
 * Structural assertions on normalized wallet payloads.
 *
 * Google payloads are checked against a pinned, trimmed copy of the Google Wallet
 * discovery document (tests/Fixtures/google-wallet-discovery-subset.json), so
 * unknown keys, wrong JSON types, invalid enum values and missing required fields
 * all fail. Apple and Samsung payloads are checked against key lists pinned from their docs.
 */
trait PayloadAssertTrait
{
    /** @var array<string, array<string, array<string, mixed>>>|null */
    private static ?array $googleSchemas = null;

    /**
     * @param array<string, mixed> $data
     */
    public static function assertGoogleConformsTo(string $schema, array $data): void
    {
        $errors = [];
        self::validateGoogleSchema($schema, $data, $schema, $errors);

        Assert::assertSame([], $errors, "Payload does not conform to Google Wallet discovery schema:\n" . implode("\n", $errors));
    }

    /**
     * Checks a normalized pass.json against the key lists of Apple's Wallet Passes reference
     * (tests/Fixtures/apple-pass-keys.json). Also rejects null values and list-encoded objects.
     *
     * @param array<string, mixed> $pass
     */
    public static function assertAppleConforms(array $pass): void
    {
        $errors = [];
        self::validateApple('Pass', $pass, '$', $errors);

        Assert::assertSame([], $errors, "pass.json does not conform to Apple's Wallet Passes reference:\n" . implode("\n", $errors));
    }

    /**
     * Checks normalized Samsung card attributes against the Card Specifications pages
     * (tests/Fixtures/samsung-wallet-attributes.json): flat dotted keys only, scalar values,
     * JSON types, max lengths and the documented enum values.
     *
     * @param array<string, mixed> $attributes
     */
    public static function assertSamsungConforms(string $cardType, array $attributes, bool $checkRequired = true): void
    {
        static $spec = null;
        if (null === $spec) {
            $json = file_get_contents(__DIR__ . '/../Fixtures/samsung-wallet-attributes.json');
            Assert::assertIsString($json);
            $spec = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        }
        Assert::assertArrayHasKey($cardType, $spec, 'Unknown Samsung card type ' . $cardType);
        $keys = $spec[$cardType];

        $enums = [
            'fontColor' => ['dark', 'light'],
            'barcode.serialType' => ['SERIALNUMBER', 'BARCODE', 'QRCODE', 'SHIPPING', 'CALLORDER', 'URL'],
            'barcode.ptFormat' => ['BARCODE', 'BARCODESERIAL', 'SERIAL', 'DUALSERIAL', 'DUALBARCODE', 'DUALBARCODESERIAL', 'BARCODEPIN', 'QRCODE', 'QRCODESERIAL'],
            'barcode.ptSubFormat' => ['CODABAR', 'CODE_39', 'CODE_93', 'CODE_128', 'EAN_8', 'EAN_13', 'ITF', 'RSS_14', 'RSS_EXPANDED', 'UPC_A', 'UPC_E', 'UPC_EAN_EXTENSION', 'QR_CODE', 'AZTEC', 'DATA_MATRIX', 'MAXICODE', 'PDF_417'],
            'barcode.errorCorrectionLevel' => ['L', 'M', 'Q', 'H'],
            'barcode.generationType' => ['STATIC', 'TOTP', 'INTERVAL'],
        ];

        $errors = [];
        foreach ($attributes as $key => $value) {
            if (!\array_key_exists($key, $keys)) {
                $errors[] = \sprintf('%s.%s: unknown key', $cardType, $key);

                continue;
            }
            $type = $keys[$key]['type'];
            if (str_contains($type, 'Object') && \is_array($value)) {
                // Documented as JSON objects (reservation "itineraryInformationList"), not as a flat key.
                continue;
            }
            if (!\is_scalar($value)) {
                $errors[] = \sprintf('%s.%s: expected a flat scalar, got %s', $cardType, $key, get_debug_type($value));

                continue;
            }
            if (\in_array($type, ['Long', 'Integer'], true) && !\is_int($value)) {
                $errors[] = \sprintf('%s.%s: expected Long (int), got %s', $cardType, $key, get_debug_type($value));
            }
            if ('Double' === $type && !\is_float($value) && !\is_int($value)) {
                $errors[] = \sprintf('%s.%s: expected Double (float), got %s', $cardType, $key, get_debug_type($value));
            }
            if ('String' === $type) {
                if (!\is_string($value)) {
                    $errors[] = \sprintf('%s.%s: expected String, got %s', $cardType, $key, get_debug_type($value));

                    continue;
                }
                $max = $keys[$key]['maxLength'] ?? null;
                // Samsung documents "*.utcOffset" as String(8), but its own examples send "UTC+09:00" (9 characters).
                if (str_ends_with($key, '.utcOffset')) {
                    $max = 9;
                }
                if (null !== $max && mb_strlen($value) > $max) {
                    $errors[] = \sprintf('%s.%s: longer than %d characters', $cardType, $key, $max);
                }
            }
            if (\array_key_exists($key, $enums) && !\in_array($value, $enums[$key], true)) {
                $errors[] = \sprintf('%s.%s: "%s" not in [%s]', $cardType, $key, (string) $value, implode(', ', $enums[$key]));
            }
        }

        if ($checkRequired) {
            foreach ($keys as $key => $definition) {
                if (true !== $definition['required']) {
                    continue;
                }
                if (!\array_key_exists($key, $attributes) || '' === $attributes[$key]) {
                    $errors[] = \sprintf('%s.%s: required key missing or empty', $cardType, $key);
                }
            }
        }

        Assert::assertSame([], $errors, "Samsung attributes do not conform to the Card Specifications:\n" . implode("\n", $errors));
    }

    /**
     * Nested dictionaries per Apple dictionary: key => [dictionary, isList].
     *
     * @var array<string, array<string, array{string, bool}>>
     */
    private const array APPLE_CHILDREN = [
        'Pass' => [
            'barcodes' => ['Barcode', true],
            'beacons' => ['Beacon', true],
            'locations' => ['Location', true],
            'nfc' => ['Nfc', false],
            'relevantDates' => ['RelevantDate', true],
            'semantics' => ['SemanticTags', false],
            'boardingPass' => ['PassStructure', false],
            'coupon' => ['PassStructure', false],
            'eventTicket' => ['PassStructure', false],
            'generic' => ['PassStructure', false],
            'storeCard' => ['PassStructure', false],
            'posterGeneric' => ['PassStructure', false],
            'featuredActions' => ['FeaturedAction', true],
        ],
        'PassStructure' => [
            'headerFields' => ['Field', true],
            'primaryFields' => ['Field', true],
            'secondaryFields' => ['Field', true],
            'auxiliaryFields' => ['Field', true],
            'backFields' => ['Field', true],
            'additionalInfoFields' => ['Field', true],
            'footerFields' => ['Field', true],
        ],
        'Field' => [
            'semantics' => ['SemanticTags', false],
        ],
        'SemanticTags' => [
            'balance' => ['CurrencyAmount', false],
            'totalPrice' => ['CurrencyAmount', false],
            'eventStartDateInfo' => ['EventDateInfo', false],
            'departureLocation' => ['SemanticLocation', false],
            'destinationLocation' => ['SemanticLocation', false],
            'venueLocation' => ['SemanticLocation', false],
            'passengerName' => ['PersonNameComponents', false],
            'seats' => ['Seat', true],
            'wifiAccess' => ['WifiNetwork', true],
        ],
    ];

    /**
     * @param list<string> $errors
     */
    private static function validateApple(string $dictionary, mixed $data, string $path, array &$errors): void
    {
        static $keys = null;
        if (null === $keys) {
            $json = file_get_contents(__DIR__ . '/../Fixtures/apple-pass-keys.json');
            Assert::assertIsString($json);
            $keys = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
            $keys['PassStructure'] = array_merge($keys['PassStructure'], $keys['PassFields']);
        }

        // An empty \ArrayObject is how normalizers produce an empty dictionary ({} in JSON);
        // an empty array would be encoded as a list ([]).
        if ($data instanceof \ArrayObject && 0 === \count($data)) {
            return;
        }

        if (!\is_array($data) || array_is_list($data)) {
            $errors[] = \sprintf('%s: expected dictionary (%s), got %s', $path, $dictionary, [] === $data ? 'empty array (encodes as [])' : get_debug_type($data));

            return;
        }

        foreach ($data as $key => $value) {
            $keyPath = $path . '.' . $key;
            if (!\in_array($key, $keys[$dictionary], true)) {
                $errors[] = \sprintf('%s: unknown key in %s', $keyPath, $dictionary);

                continue;
            }
            if (null === $value) {
                $errors[] = \sprintf('%s: null value', $keyPath);

                continue;
            }
            if ('Pass' === $dictionary && 'userInfo' === $key && [] === $value) {
                $errors[] = \sprintf('%s: empty array encodes as [] instead of a dictionary', $keyPath);

                continue;
            }

            $child = self::APPLE_CHILDREN[$dictionary][$key] ?? null;
            if (null === $child) {
                continue;
            }
            [$childDictionary, $isList] = $child;
            if (!$isList) {
                self::validateApple($childDictionary, $value, $keyPath, $errors);

                continue;
            }
            if (!\is_array($value) || !array_is_list($value)) {
                $errors[] = \sprintf('%s: expected array', $keyPath);

                continue;
            }
            foreach ($value as $i => $item) {
                self::validateApple($childDictionary, $item, $keyPath . '[' . $i . ']', $errors);
            }
        }
    }

    /**
     * @param list<string> $errors
     */
    private static function validateGoogleSchema(string $schema, mixed $data, string $path, array &$errors): void
    {
        $schemas = self::googleSchemas();
        if (!\array_key_exists($schema, $schemas)) {
            $errors[] = \sprintf('%s: schema "%s" not in fixture', $path, $schema);

            return;
        }

        // An empty \ArrayObject is how normalizers produce an empty object ({} in JSON); an empty array would be
        // JSON-encoded as [], which Google rejects for an object.
        if ($data instanceof \ArrayObject && 0 === \count($data)) {
            $data = [];
        } elseif (!\is_array($data) || array_is_list($data)) {
            $errors[] = \sprintf('%s: expected object (%s), got %s', $path, $schema, [] === $data ? 'empty list ([] in JSON)' : get_debug_type($data));

            return;
        }

        $properties = $schemas[$schema];
        foreach ($data as $key => $value) {
            $keyPath = $path . '.' . $key;
            if (!\array_key_exists($key, $properties)) {
                $errors[] = \sprintf('%s: unknown key', $keyPath);

                continue;
            }
            self::validateGoogleProperty($properties[$key], $value, $keyPath, $errors);
        }

        foreach ($properties as $key => $property) {
            if (\array_key_exists('required', $property) && true === $property['required'] && !\array_key_exists($key, $data)) {
                $errors[] = \sprintf('%s.%s: required key missing', $path, $key);
            }
        }
    }

    /**
     * @param array<string, mixed> $property
     * @param list<string>         $errors
     */
    private static function validateGoogleProperty(array $property, mixed $value, string $path, array &$errors): void
    {
        if (\array_key_exists('$ref', $property)) {
            self::validateGoogleSchema($property['$ref'], $value, $path, $errors);

            return;
        }

        $type = $property['type'] ?? null;
        $format = $property['format'] ?? null;

        switch ($type) {
            case 'array':
                if (!\is_array($value) || !array_is_list($value)) {
                    $errors[] = \sprintf('%s: expected array, got %s', $path, get_debug_type($value));

                    return;
                }
                foreach ($value as $i => $item) {
                    self::validateGoogleProperty($property['items'], $item, $path . '[' . $i . ']', $errors);
                }

                return;
            case 'string':
                $ok = \is_string($value) || (\in_array($format, ['int64', 'uint64'], true) && \is_int($value));
                if (!$ok) {
                    $errors[] = \sprintf('%s: expected string, got %s', $path, get_debug_type($value));

                    return;
                }
                if (\array_key_exists('enum', $property) && !\in_array($value, $property['enum'], true)) {
                    $errors[] = \sprintf('%s: "%s" not in enum [%s]', $path, $value, implode(', ', $property['enum']));
                }

                return;
            case 'boolean':
                if (!\is_bool($value)) {
                    $errors[] = \sprintf('%s: expected boolean, got %s', $path, get_debug_type($value));
                }

                return;
            case 'integer':
                if (!\is_int($value)) {
                    $errors[] = \sprintf('%s: expected integer, got %s', $path, get_debug_type($value));
                }

                return;
            case 'number':
                if (!\is_int($value) && !\is_float($value)) {
                    $errors[] = \sprintf('%s: expected number, got %s', $path, get_debug_type($value));
                }

                return;
            default:
                $errors[] = \sprintf('%s: unsupported schema type %s', $path, var_export($type, true));
        }
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    private static function googleSchemas(): array
    {
        if (null === self::$googleSchemas) {
            $json = file_get_contents(__DIR__ . '/../Fixtures/google-wallet-discovery-subset.json');
            Assert::assertIsString($json);
            self::$googleSchemas = json_decode($json, true, 512, \JSON_THROW_ON_ERROR)['schemas'];
        }

        return self::$googleSchemas;
    }
}
