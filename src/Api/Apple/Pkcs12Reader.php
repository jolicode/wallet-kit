<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

/**
 * Reads a PKCS#12 (.p12) bundle and explains why it could not be read.
 *
 * @internal
 */
final class Pkcs12Reader
{
    /**
     * @param \Closure(string): \Throwable $exceptionFactory builds the exception thrown on failure, from its message
     *
     * @return array{cert: string, pkey: string}
     */
    public static function read(string $path, string $password, \Closure $exceptionFactory): array
    {
        $content = @file_get_contents($path);

        if (false === $content) {
            throw $exceptionFactory(\sprintf('Unable to read P12 certificate at "%s".', $path));
        }

        // Drop stale errors left by earlier OpenSSL calls: they would pollute the diagnosis.
        self::drainOpensslErrors();

        $certs = [];
        if (!openssl_pkcs12_read($content, $certs, $password)) {
            throw $exceptionFactory(self::describeError($path, $content, self::drainOpensslErrors()));
        }

        if (!\array_key_exists('cert', $certs) || !\array_key_exists('pkey', $certs)) {
            throw $exceptionFactory(\sprintf('The P12 file at "%s" must contain both a certificate and its private key.', $path));
        }

        return ['cert' => $certs['cert'], 'pkey' => $certs['pkey']];
    }

    /**
     * @param list<string> $opensslErrors
     */
    public static function describeError(string $path, string $content, array $opensslErrors): string
    {
        $details = [] === $opensslErrors ? '' : \sprintf(' (OpenSSL: %s)', implode('; ', $opensslErrors));
        $haystack = strtolower(implode("\n", $opensslErrors));

        if (str_starts_with(ltrim($content), '-----BEGIN')) {
            return \sprintf('The certificate at "%s" is PEM-encoded, a PKCS#12 (.p12) file is expected. Export the pass type certificate and its private key from Keychain Access as .p12, or convert them with "openssl pkcs12 -export".', $path);
        }

        if (str_contains($haystack, 'mac verify failure') || str_contains($haystack, 'bad decrypt')) {
            return \sprintf('Unable to parse P12 certificate at "%s": wrong password%s.', $path, $details);
        }

        if (str_contains($haystack, 'unsupported') || str_contains($haystack, 'rc2') || str_contains($haystack, '0308010c')) {
            return \sprintf('Unable to parse P12 certificate at "%s": it uses a legacy algorithm (RC2-40/3DES) that OpenSSL 3 refuses by default%s. Re-export it with modern algorithms ("openssl pkcs12 -in old.p12 -legacy -nodes | openssl pkcs12 -export -out new.p12", AES-256) or enable the OpenSSL legacy provider.', $path, $details);
        }

        return \sprintf('Unable to parse P12 certificate at "%s": invalid or corrupt PKCS#12 file, or wrong password%s.', $path, $details);
    }

    /**
     * @return list<string>
     */
    private static function drainOpensslErrors(): array
    {
        $errors = [];

        // Bounded: openssl_error_string() returns false once the queue is empty.
        for ($i = 0; $i < 64 && false !== ($error = openssl_error_string()); ++$i) {
            $errors[] = $error;
        }

        return $errors;
    }
}
