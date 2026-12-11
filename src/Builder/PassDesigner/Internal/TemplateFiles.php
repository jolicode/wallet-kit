<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner\Internal;

use Jolicode\WalletKit\Api\Apple\ApplePassImageEnum;
use Jolicode\WalletKit\Api\Apple\ApplePassImages;
use Jolicode\WalletKit\Exception\Api\MissingExtensionException;
use Jolicode\WalletKit\Exception\InvalidPassDesignerTemplateException;

/**
 * Reads the files of a .pkpasstemplate: a directory as saved by Pass Designer, or a ZIP
 * of it (with or without the top-level folder). Only pass.json, tooling.json, the known
 * PNG images and "{locale}.lproj/pass.strings" are read; everything else is ignored.
 *
 * @internal
 */
final class TemplateFiles
{
    private const int MAX_JSON_BYTES = 1024 * 1024;
    private const int MAX_FILE_BYTES = 10 * 1024 * 1024;
    private const int MAX_TOTAL_BYTES = 50 * 1024 * 1024;
    private const int MAX_ZIP_ENTRIES = 500;

    /**
     * @param array<string, string>                $images        bundle file name => local path
     * @param array<string, array<string, string>> $localizations locale => pass.strings entries
     */
    private function __construct(
        public readonly string $passJson,
        public readonly ?string $toolingJson,
        public readonly array $images,
        public readonly array $localizations,
        public readonly ?TemporaryDirectory $temporaryDirectory = null,
    ) {
    }

    public static function read(string $path): self
    {
        if (is_dir($path)) {
            return self::readDirectory($path);
        }

        if (is_file($path)) {
            return self::readZip($path);
        }

        throw new InvalidPassDesignerTemplateException(\sprintf('No Pass Designer template at "%s".', $path));
    }

    private static function readDirectory(string $directory): self
    {
        $root = realpath($directory);
        if (false === $root) {
            throw new InvalidPassDesignerTemplateException(\sprintf('No Pass Designer template at "%s".', $directory));
        }

        $passJson = null;
        $toolingJson = null;
        $images = [];
        $localizations = [];
        $total = 0;

        foreach (self::directoryEntries($root) as $name => $path) {
            match (self::kind($name)) {
                'pass' => $passJson = self::readFile($path, $name, self::MAX_JSON_BYTES),
                'tooling' => $toolingJson = self::readFile($path, $name, self::MAX_JSON_BYTES),
                'image' => $images[$name] = self::checkedImage($path, $name, $total),
                'strings' => $localizations[self::locale($name)] = PassStringsParser::parse(self::readFile($path, $name, self::MAX_JSON_BYTES), $name),
                default => null,
            };
        }

        return self::create($passJson, $toolingJson, $images, $localizations, $directory);
    }

    /**
     * Root files and the files of "*.lproj" folders, without following links out of the template.
     *
     * @return array<string, string> bundle file name => real path
     */
    private static function directoryEntries(string $root): array
    {
        $entries = [];
        foreach (scandir($root) ?: [] as $entry) {
            $path = $root . \DIRECTORY_SEPARATOR . $entry;
            if (is_file($path)) {
                $entries[$entry] = $path;
            } elseif (str_ends_with($entry, '.lproj') && is_dir($path)) {
                foreach (scandir($path) ?: [] as $file) {
                    if (is_file($path . \DIRECTORY_SEPARATOR . $file)) {
                        $entries[$entry . '/' . $file] = $path . \DIRECTORY_SEPARATOR . $file;
                    }
                }
            }
        }

        return array_filter($entries, static function (string $path) use ($root): bool {
            $real = realpath($path);

            return false !== $real && str_starts_with($real, $root . \DIRECTORY_SEPARATOR);
        });
    }

    private static function readZip(string $file): self
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new MissingExtensionException('Reading a zipped Pass Designer template requires ext-zip; unzip it and pass the .pkpasstemplate directory instead.');
        }

        $zip = new \ZipArchive();
        if (true !== $zip->open($file, \ZipArchive::RDONLY)) {
            throw new InvalidPassDesignerTemplateException(\sprintf('"%s" is neither a .pkpasstemplate directory nor a ZIP archive.', $file));
        }

        try {
            if ($zip->numFiles > self::MAX_ZIP_ENTRIES) {
                throw new InvalidPassDesignerTemplateException(\sprintf('The template archive holds %d entries, more than the %d allowed.', $zip->numFiles, self::MAX_ZIP_ENTRIES));
            }

            $entries = [];
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $stat = $zip->statIndex($i);
                if (false === $stat || str_ends_with($stat['name'], '/') || str_starts_with($stat['name'], '__MACOSX/')) {
                    continue;
                }
                if (\in_array('..', explode('/', $stat['name']), true) || str_contains($stat['name'], '\\') || str_starts_with($stat['name'], '/')) {
                    throw new InvalidPassDesignerTemplateException(\sprintf('Unsafe file name "%s" in the template archive.', $stat['name']));
                }
                $entries[$stat['name']] = $i;
            }

            $prefix = self::zipPrefix(array_keys($entries));
            $temporaryDirectory = null;
            $passJson = null;
            $toolingJson = null;
            $images = [];
            $localizations = [];
            $total = 0;

            foreach ($entries as $entryName => $index) {
                if ('' !== $prefix && !str_starts_with($entryName, $prefix)) {
                    continue;
                }
                $name = substr($entryName, \strlen($prefix));
                $kind = self::kind($name);
                if (null === $kind) {
                    continue;
                }

                $content = self::readZipEntry($zip, $index, $name, 'image' === $kind ? self::MAX_FILE_BYTES : self::MAX_JSON_BYTES);
                $total += \strlen($content);
                self::assertTotalSize($total);

                switch ($kind) {
                    case 'pass':
                        $passJson = $content;
                        break;
                    case 'tooling':
                        $toolingJson = $content;
                        break;
                    case 'strings':
                        $localizations[self::locale($name)] = PassStringsParser::parse($content, $name);
                        break;
                    case 'image':
                        $temporaryDirectory ??= new TemporaryDirectory();
                        $images[$name] = $temporaryDirectory->write($name, $content);
                        break;
                }
            }

            return self::create($passJson, $toolingJson, $images, $localizations, $file, $temporaryDirectory);
        } finally {
            $zip->close();
        }
    }

    /**
     * The folder a zipped template sits in ("Membership.pkpasstemplate/"), or "" when pass.json is at the root.
     *
     * @param list<string> $names
     */
    private static function zipPrefix(array $names): string
    {
        if (\in_array('pass.json', $names, true)) {
            return '';
        }

        $candidates = array_values(array_filter($names, static fn (string $name): bool => 1 === preg_match('#^[^/]+/pass\.json$#D', $name)));

        return 1 === \count($candidates) ? substr($candidates[0], 0, -\strlen('pass.json')) : '';
    }

    private static function readZipEntry(\ZipArchive $zip, int $index, string $name, int $maxBytes): string
    {
        $stat = $zip->statIndex($index);
        if (false === $stat || $stat['size'] > $maxBytes) {
            throw new InvalidPassDesignerTemplateException(\sprintf('"%s" in the template archive is larger than %d KB.', $name, $maxBytes / 1024));
        }

        $stream = $zip->getStream($zip->getNameIndex($index) ?: '');
        if (false === $stream) {
            throw new InvalidPassDesignerTemplateException(\sprintf('Unable to read "%s" from the template archive.', $name));
        }

        try {
            // The declared size can lie: read one byte past the limit to detect it.
            $content = stream_get_contents($stream, $maxBytes + 1);
        } finally {
            fclose($stream);
        }

        if (false === $content || \strlen($content) > $maxBytes) {
            throw new InvalidPassDesignerTemplateException(\sprintf('"%s" in the template archive is larger than %d KB.', $name, $maxBytes / 1024));
        }

        return $content;
    }

    /**
     * @param array<string, string>                $images
     * @param array<string, array<string, string>> $localizations
     */
    private static function create(?string $passJson, ?string $toolingJson, array $images, array $localizations, string $source, ?TemporaryDirectory $temporaryDirectory = null): self
    {
        if (null === $passJson) {
            throw new InvalidPassDesignerTemplateException(\sprintf('"%s" has no pass.json: is it a Pass Designer template (.pkpasstemplate)?', $source));
        }

        ksort($images);
        ksort($localizations);

        return new self($passJson, $toolingJson, $images, $localizations, $temporaryDirectory);
    }

    /**
     * @return 'pass'|'tooling'|'image'|'strings'|null
     */
    private static function kind(string $name): ?string
    {
        static $imagePattern = null;
        $imagePattern ??= \sprintf('#^(?:[^/]+\.lproj/)?(?:%s)(?:@[23]x)?\.png$#D', implode('|', array_map(static fn (ApplePassImageEnum $image): string => $image->value, ApplePassImageEnum::cases())));

        return match (true) {
            'pass.json' === $name => 'pass',
            'tooling.json' === $name => 'tooling',
            1 === preg_match($imagePattern, $name) && (!str_contains($name, '/') || ApplePassImages::isValidLocale(self::locale($name))) => 'image',
            1 === preg_match('#^[^/]+\.lproj/pass\.strings$#D', $name) && ApplePassImages::isValidLocale(self::locale($name)) => 'strings',
            default => null,
        };
    }

    private static function locale(string $name): string
    {
        return substr($name, 0, (int) strpos($name, '.lproj/'));
    }

    /**
     * Checks a directory image against the same size limits as a zipped one, and returns its path.
     */
    private static function checkedImage(string $path, string $name, int &$total): string
    {
        $size = @filesize($path);
        if (false === $size || $size > self::MAX_FILE_BYTES) {
            throw new InvalidPassDesignerTemplateException(\sprintf('"%s" is missing or larger than %d KB.', $name, self::MAX_FILE_BYTES / 1024));
        }

        $total += $size;
        self::assertTotalSize($total);

        return $path;
    }

    private static function assertTotalSize(int $total): void
    {
        if ($total > self::MAX_TOTAL_BYTES) {
            throw new InvalidPassDesignerTemplateException(\sprintf('The template is larger than %d MB.', self::MAX_TOTAL_BYTES / 1024 / 1024));
        }
    }

    private static function readFile(string $path, string $name, int $maxBytes): string
    {
        $size = @filesize($path);
        if (false === $size || $size > $maxBytes) {
            throw new InvalidPassDesignerTemplateException(\sprintf('"%s" is missing or larger than %d KB.', $name, $maxBytes / 1024));
        }

        $content = @file_get_contents($path);
        if (false === $content) {
            throw new InvalidPassDesignerTemplateException(\sprintf('Unable to read "%s".', $name));
        }

        return $content;
    }
}
