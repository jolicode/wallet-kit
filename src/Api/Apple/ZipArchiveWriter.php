<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Exception\Api\PackagingException;

/**
 * @internal
 */
final class ZipArchiveWriter
{
    /**
     * @param array<string, string> $files filename => content
     *
     * @return string the raw ZIP archive
     */
    public static function create(array $files): string
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'wallet_kit_pkpass_');

        if (false === $tmpFile) {
            throw new PackagingException('Unable to create temporary file for ZIP archive.');
        }

        try {
            $zip = new \ZipArchive();
            $result = $zip->open($tmpFile, \ZipArchive::OVERWRITE);

            if (true !== $result) {
                throw new PackagingException(\sprintf('Unable to create ZIP archive (error code: %d).', $result));
            }

            foreach ($files as $filename => $content) {
                if (false === $zip->addFromString((string) $filename, $content)) {
                    throw new PackagingException(\sprintf('Failed writing "%s" into the pass archive (disk full?).', $filename));
                }
            }

            $zip->close();

            $zipContent = file_get_contents($tmpFile);

            if (false === $zipContent) {
                throw new PackagingException('Unable to read the generated ZIP archive.');
            }

            return $zipContent;
        } finally {
            @unlink($tmpFile);
        }
    }
}
