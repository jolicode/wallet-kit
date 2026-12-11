<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Support;

/**
 * Test-only key material, generated once per PHPUnit process.
 *
 * RSA-2048 generation costs tens to hundreds of milliseconds; doing it in every
 * setUp() made the RSA-heavy test classes dominate the suite's run time. Keys
 * are memoized by name: ask for another name when a test needs a key that
 * differs from the default one (partner vs Samsung key, a mismatching signer…).
 *
 * The keys are never written anywhere but the temp files the tests create.
 */
final class TestKeys
{
    /** @var array<string, \OpenSSLAsymmetricKey> */
    private static array $rsa = [];

    /** @var array<string, \OpenSSLAsymmetricKey> */
    private static array $ec = [];

    /** @var array<string, array{caCertPem: string, leafCertPem: string, leafKeyPem: string}> */
    private static array $appleChains = [];

    /** @var array<string, string> */
    private static array $p12 = [];

    private static ?\OpenSSLCertificate $appleCaCert = null;

    public static function rsa(string $name = 'default'): \OpenSSLAsymmetricKey
    {
        return self::$rsa[$name] ??= self::generate(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
    }

    public static function rsaPrivateKeyPem(string $name = 'default'): string
    {
        return self::exportPrivate(self::rsa($name));
    }

    public static function rsaPublicKeyPem(string $name = 'default'): string
    {
        return self::exportPublic(self::rsa($name));
    }

    public static function ecP256(string $name = 'default'): \OpenSSLAsymmetricKey
    {
        return self::$ec[$name] ??= self::generate(['private_key_type' => \OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    }

    public static function ecP256PrivateKeyPem(string $name = 'default'): string
    {
        return self::exportPrivate(self::ecP256($name));
    }

    /**
     * A WWDR-like CA and a "Pass Type ID: {$passTypeId}" leaf certificate it signed.
     * The CA and both keys are shared; only the leaf certificate differs per pass type.
     *
     * @return array{caCertPem: string, leafCertPem: string, leafKeyPem: string}
     */
    public static function appleSigningChain(string $passTypeId = 'pass.com.example'): array
    {
        if (\array_key_exists($passTypeId, self::$appleChains)) {
            return self::$appleChains[$passTypeId];
        }

        $caKey = self::rsa('apple-ca');
        if (null === self::$appleCaCert) {
            $caCsr = openssl_csr_new(['CN' => 'Test WWDR CA'], $caKey);
            $caCert = false !== $caCsr ? openssl_csr_sign($caCsr, null, $caKey, 365) : false;
            if (false === $caCert) {
                throw new \RuntimeException('Could not create the test CA certificate: ' . openssl_error_string());
            }
            self::$appleCaCert = $caCert;
        }

        $leafKey = self::rsa('apple-leaf');
        $leafCsr = openssl_csr_new(['CN' => 'Pass Type ID: ' . $passTypeId], $leafKey);
        $leafCert = false !== $leafCsr ? openssl_csr_sign($leafCsr, self::$appleCaCert, $caKey, 365) : false;
        if (false === $leafCert) {
            throw new \RuntimeException('Could not create the test leaf certificate: ' . openssl_error_string());
        }

        openssl_x509_export(self::$appleCaCert, $caCertPem);
        openssl_x509_export($leafCert, $leafCertPem);

        return self::$appleChains[$passTypeId] = [
            'caCertPem' => $caCertPem,
            'leafCertPem' => $leafCertPem,
            'leafKeyPem' => self::exportPrivate($leafKey),
        ];
    }

    /**
     * Write the Apple signing chain as the files AppleCredentials expects.
     *
     * @return array{p12: string, wwdr: string}
     */
    public static function writeAppleCredentialFiles(string $p12Path, string $wwdrPath, string $passTypeId = 'pass.com.example', string $password = 'test'): array
    {
        $chain = self::appleSigningChain($passTypeId);
        file_put_contents($wwdrPath, $chain['caCertPem']);

        // PKCS#12 export runs a deliberately slow key derivation: do it once per pass type.
        $cacheKey = $passTypeId . "\0" . $password;
        if (!\array_key_exists($cacheKey, self::$p12)) {
            if (!openssl_pkcs12_export($chain['leafCertPem'], $p12, $chain['leafKeyPem'], $password)) {
                throw new \RuntimeException('Could not export the test P12: ' . openssl_error_string());
            }
            self::$p12[$cacheKey] = $p12;
        }
        file_put_contents($p12Path, self::$p12[$cacheKey]);

        return ['p12' => $p12Path, 'wwdr' => $wwdrPath];
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function generate(array $options): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new($options);
        if (false === $key) {
            throw new \RuntimeException('Could not generate a test key: ' . openssl_error_string());
        }

        return $key;
    }

    private static function exportPrivate(\OpenSSLAsymmetricKey $key): string
    {
        if (!openssl_pkey_export($key, $pem)) {
            throw new \RuntimeException('Could not export a test key: ' . openssl_error_string());
        }

        return $pem;
    }

    private static function exportPublic(\OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);
        if (false === $details) {
            throw new \RuntimeException('Could not read a test key: ' . openssl_error_string());
        }

        return $details['key'];
    }
}
