<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Auth;

use Jolicode\WalletKit\Api\Apple\Pkcs12Reader;
use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Exception\Api\AuthenticationException;
use Jolicode\WalletKit\Exception\Api\MissingExtensionException;

/**
 * Certificate-based APNs authentication (mutual TLS): pass update pushes are sent
 * with the pass type certificate that signed the pass, so each pass type identifier
 * (APNs topic) uses its own TLS client identity.
 *
 * The HTTP client needs the identity as files: the certificate and the private key
 * are written to temporary files readable by the current user only, the key
 * encrypted with a random passphrase, and deleted when this object is destroyed.
 */
final class AppleApnsCertificateAuthenticator implements ApnsAuthenticatorInterface
{
    /** @var array<string, array{local_cert: string, local_pk: string, passphrase: string}> credentials key => TLS options */
    private array $identities = [];

    /** @var list<string> */
    private array $tempFiles = [];

    /**
     * @param AppleCredentials                $credentials         identity of any pass type not in $passTypeCredentials
     * @param array<string, AppleCredentials> $passTypeCredentials pass type identifier => credentials of its certificate
     */
    public function __construct(
        private readonly AppleCredentials $credentials,
        private readonly array $passTypeCredentials = [],
    ) {
        if (!\extension_loaded('openssl')) {
            throw new MissingExtensionException('The "openssl" PHP extension is required for Apple APNs certificate authentication.');
        }
    }

    public function __destruct()
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
    }

    public function getRequestOptions(string $passTypeId): array
    {
        $credentials = \array_key_exists($passTypeId, $this->passTypeCredentials)
            ? $this->passTypeCredentials[$passTypeId]
            : $this->credentials;

        $key = $credentials->getApnsCertificatePath() . "\0" . $credentials->getApnsCertificatePassword();

        if (!\array_key_exists($key, $this->identities)) {
            $this->identities[$key] = $this->loadIdentity($credentials);
        }

        return $this->identities[$key];
    }

    public function onExpiredProviderToken(): bool
    {
        // No provider token in certificate mode: nothing to refresh.
        return false;
    }

    /**
     * @return array{local_cert: string, local_pk: string, passphrase: string}
     */
    private function loadIdentity(AppleCredentials $credentials): array
    {
        $p12 = Pkcs12Reader::read(
            $credentials->getApnsCertificatePath(),
            $credentials->getApnsCertificatePassword(),
            static fn (string $message): AuthenticationException => new AuthenticationException($message),
        );

        $privateKey = openssl_pkey_get_private($p12['pkey']);

        if (false === $privateKey) {
            throw new AuthenticationException('Unable to read the private key from the APNs P12 file.');
        }

        $passphrase = bin2hex(random_bytes(32));
        $encryptedKey = '';

        if (!openssl_pkey_export($privateKey, $encryptedKey, $passphrase)) {
            throw new AuthenticationException(\sprintf('Unable to export the APNs private key: %s', openssl_error_string() ?: 'unknown error'));
        }

        return [
            'local_cert' => $this->writeTempFile('wallet_kit_apns_cert_', $p12['cert']),
            'local_pk' => $this->writeTempFile('wallet_kit_apns_key_', $encryptedKey),
            'passphrase' => $passphrase,
        ];
    }

    private function writeTempFile(string $prefix, string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);

        if (false === $path) {
            throw new AuthenticationException('Unable to create a temporary file for the APNs client certificate.');
        }

        $this->tempFiles[] = $path;

        // tempnam() already creates the file 0600; chmod guards against unusual umask/filesystems.
        @chmod($path, 0600);

        if (false === file_put_contents($path, $content)) {
            throw new AuthenticationException('Unable to write the APNs client certificate to a temporary file.');
        }

        return $path;
    }
}
