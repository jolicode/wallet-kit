<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner\Internal;

/**
 * A private directory for the images of a zipped template, removed when the last
 * template copy holding it is released (images must outlive load() for packaging).
 *
 * @internal
 */
final class TemporaryDirectory
{
    public readonly string $path;

    public function __construct()
    {
        $path = rtrim(sys_get_temp_dir(), \DIRECTORY_SEPARATOR) . \DIRECTORY_SEPARATOR . 'wallet-kit-template-' . bin2hex(random_bytes(8));
        if (!@mkdir($path, 0o700) && !is_dir($path)) {
            throw new \RuntimeException(\sprintf('Unable to create the temporary directory "%s".', $path));
        }

        $this->path = $path;
    }

    public function __destruct()
    {
        self::remove($this->path);
    }

    private static function remove(string $directory): void
    {
        foreach (scandir($directory) ?: [] as $entry) {
            if ('.' === $entry || '..' === $entry) {
                continue;
            }

            $path = $directory . \DIRECTORY_SEPARATOR . $entry;
            is_dir($path) && !is_link($path) ? self::remove($path) : @unlink($path);
        }

        @rmdir($directory);
    }
}
