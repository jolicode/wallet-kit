<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Exception\Api\MissingExtensionException;
use Jolicode\WalletKit\Exception\Api\PackagingException;

/**
 * Bundles several signed passes into one ".pkpasses" file, so they are added to
 * Wallet in a single step (e.g. every ticket of an order). The bundle itself is a
 * plain ZIP of .pkpass files, not signed: each pass keeps its own signature.
 * Serve it as ApplePassPackager::MIME_TYPE_PKPASSES.
 */
final class ApplePassBundler
{
    public const MAX_PASSES = 10;

    /** 150 MB, Apple's limit for a whole .pkpasses bundle */
    public const MAX_BUNDLE_BYTES = 150 * 1024 * 1024;

    public function __construct()
    {
        if (!\extension_loaded('zip')) {
            throw new MissingExtensionException('The "zip" PHP extension is required for Apple .pkpasses bundles.');
        }
    }

    /**
     * @param array<array-key, string> $pkpasses raw .pkpass binaries (from ApplePassPackager::package()), as a list
     *                                           (named "pass-1.pkpass", "pass-2.pkpass"…) or keyed by file name
     *
     * @return string Raw .pkpasses binary (ZIP)
     *
     * @throws PackagingException when the bundle is empty, has more than 10 passes, exceeds 150 MB, or a name is invalid
     */
    public function bundle(array $pkpasses): string
    {
        $count = \count($pkpasses);

        if (0 === $count || $count > self::MAX_PASSES) {
            throw new PackagingException(\sprintf('A .pkpasses bundle holds between 1 and %d passes, %d given.', self::MAX_PASSES, $count));
        }

        $files = [];
        $seen = [];
        $totalBytes = 0;
        $isList = array_is_list($pkpasses);

        foreach ($pkpasses as $name => $content) {
            $filename = $isList ? \sprintf('pass-%d.pkpass', $name + 1) : (string) $name;

            if (!str_ends_with(strtolower($filename), '.pkpass') || str_contains($filename, '/') || str_contains($filename, '\\') || str_starts_with($filename, '.')) {
                throw new PackagingException(\sprintf('Invalid pass file name "%s" in a .pkpasses bundle: expected a plain "*.pkpass" file name.', $filename));
            }

            // Wallet (and most file systems) treat names case-insensitively.
            $normalized = strtolower($filename);
            if (\array_key_exists($normalized, $seen)) {
                throw new PackagingException(\sprintf('Duplicate pass file name "%s" in a .pkpasses bundle.', $filename));
            }
            $seen[$normalized] = true;

            if (!str_starts_with($content, "PK\x03\x04")) {
                throw new PackagingException(\sprintf('"%s" is not a .pkpass archive (ZIP expected).', $filename));
            }

            $totalBytes += \strlen($content);
            $files[$filename] = $content;
        }

        if ($totalBytes > self::MAX_BUNDLE_BYTES) {
            throw new PackagingException(\sprintf('A .pkpasses bundle is limited to 150 MB, the passes weigh %d bytes.', $totalBytes));
        }

        return ZipArchiveWriter::create($files);
    }
}
