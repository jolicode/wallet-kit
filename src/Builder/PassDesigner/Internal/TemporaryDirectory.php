<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\PassDesigner\Internal;

use Jolicode\WalletKit\Exception\WalletKitInvariantViolationException;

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
            throw new WalletKitInvariantViolationException(\sprintf('Unable to create the temporary directory "%s".', $path));
        }

        $this->path = $path;
    }

    /**
     * Writes a file (a bundle file name like "fr.lproj/logo@2x.png", flattened) and returns its path.
     */
    public function write(string $name, string $content): string
    {
        $path = $this->path . \DIRECTORY_SEPARATOR . str_replace(['/', '\\'], '_', $name);
        if (false === file_put_contents($path, $content)) {
            throw new WalletKitInvariantViolationException(\sprintf('Unable to write "%s" to the temporary directory.', $name));
        }

        return $path;
    }

    /**
     * A copy would delete the same directory when destroyed, under the original's feet.
     */
    public function __serialize(): array
    {
        throw new WalletKitInvariantViolationException('A temporary template directory cannot be serialized: serialize the PassDesignerTemplate, which embeds its images.');
    }

    public function __clone()
    {
        throw new WalletKitInvariantViolationException('A temporary template directory cannot be cloned.');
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
