<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Exception\Api\InvalidPersonalizationTokenException;
use Jolicode\WalletKit\Exception\Api\MissingExtensionException;
use Jolicode\WalletKit\Exception\Api\PackagingException;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\Personalization;
use Symfony\Component\Serializer\SerializerInterface;

final class ApplePassPackager
{
    private const RESERVED_FILENAMES = ['pass.json', 'manifest.json', 'signature', 'personalization.json'];

    /**
     * Opaque token alphabet (base64, base64url, hex, dotted tokens). It excludes "{", "}",
     * '"', ":" and whitespace, so no JSON document — hence no manifest.json — can match.
     */
    private const PERSONALIZATION_TOKEN_PATTERN = '/^[A-Za-z0-9+\/=_.\-]{1,1024}$/D';

    private readonly string $wwdrCertificatePath;

    /** @var list<string> Temporary files created for signing/WLDR conversion */
    private array $tempFiles = [];

    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly AppleCredentials $credentials,
    ) {
        if (!\extension_loaded('openssl')) {
            throw new MissingExtensionException('The "openssl" PHP extension is required for Apple .pkpass signing.');
        }

        if (!\extension_loaded('zip')) {
            throw new MissingExtensionException('The "zip" PHP extension is required for Apple .pkpass packaging.');
        }

        $rawWwdrPath = $credentials->wwdrCertificatePath ?? __DIR__ . '/Resources/AppleWWDRCAG4.cer';
        $this->wwdrCertificatePath = $this->ensurePemWwdrCertificate($rawWwdrPath);
    }

    public function __destruct()
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
    }

    private function ensurePemWwdrCertificate(string $path): string
    {
        $content = @file_get_contents($path);

        if (false === $content) {
            throw new PackagingException(\sprintf('Unable to read WWDR certificate at "%s".', $path));
        }

        if (str_starts_with($content, '-----BEGIN CERTIFICATE-----')) {
            return $path;
        }

        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split(base64_encode($content), 64, "\n") . "-----END CERTIFICATE-----\n";

        $tmpPath = tempnam(sys_get_temp_dir(), 'wallet_kit_wwdr_pem_');

        if (false === $tmpPath) {
            throw new PackagingException('Unable to create temporary file for WWDR certificate conversion.');
        }

        if (false === file_put_contents($tmpPath, $pem)) {
            @unlink($tmpPath);

            throw new PackagingException('Unable to write converted WWDR certificate.');
        }

        $this->tempFiles[] = $tmpPath;

        return $tmpPath;
    }

    /**
     * @param Pass                                 $pass            The Apple pass model
     * @param array<string, string>                $images          Filename => local file path.
     *                                                              Remote URLs are intentionally NOT supported (SSRF safety).
     * @param array<string, array<string, string>> $localizations   Locale => [key => value] for .lproj/pass.strings.
     *                                                              Localized images go in $images as "{locale}.lproj/{image}.png".
     * @param Personalization|null                 $personalization Writes personalization.json (reward enrollment). Requires
     *                                                              an NFC payload on the pass and a "personalizationLogo.png" image.
     *
     * @return string Raw .pkpass binary (ZIP)
     */
    public function package(Pass $pass, array $images, array $localizations = [], ?Personalization $personalization = null): string
    {
        if (!\array_key_exists('icon.png', $images)) {
            throw new PackagingException('Apple requires at least "icon.png" in the pass bundle.');
        }

        if (null !== $personalization) {
            $this->assertPersonalizable($pass, $personalization, $images);
        }

        // 1. Serialize pass to JSON
        $passJson = $this->serializer->serialize($pass, 'json');

        // 2. Collect all files: pass.json + resolved images
        /** @var array<string, string> $files filename => binary content */
        $files = ['pass.json' => $passJson];

        foreach ($images as $filename => $path) {
            $this->assertImageFilename($filename);
            $files[$filename] = $this->readLocalImage($filename, $path);
        }

        // 3. Generate .lproj/pass.strings for each locale
        foreach ($localizations as $locale => $strings) {
            $stringsContent = $this->buildPassStrings($strings);

            $localizationFilename = \sprintf('%s.lproj/pass.strings', $locale);
            $this->assertImageFilename($localizationFilename);
            $files[$localizationFilename] = $stringsContent;
        }

        if (null !== $personalization) {
            $files['personalization.json'] = $this->serializer->serialize($personalization, 'json');
        }

        // 4. Compute SHA1 hash of each file -> manifest.json
        $manifest = [];
        foreach ($files as $filename => $content) {
            $manifest[$filename] = sha1($content);
        }
        $manifestJson = json_encode($manifest, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR);
        $files['manifest.json'] = $manifestJson;

        // 5. Sign manifest.json
        $signature = $this->signDetached($manifestJson);
        $files['signature'] = $signature;

        // 6. Create ZIP archive
        return $this->createZip($files);
    }

    /**
     * @param array<string, string> $images
     */
    private function assertPersonalizable(Pass $pass, Personalization $personalization, array $images): void
    {
        if (null === $pass->nfc) {
            throw new PackagingException('A personalizable pass requires an "nfc" payload.');
        }

        if (!\array_key_exists('personalizationLogo.png', $images)) {
            throw new PackagingException('A personalizable pass requires a "personalizationLogo.png" image.');
        }

        if ([] === $personalization->requiredPersonalizationFields) {
            throw new PackagingException('A personalizable pass requires at least one required personalization field.');
        }
    }

    private function assertImageFilename(string $filename): void
    {
        // Reserved names protect the pass.json / manifest.json / signature contract,
        // and path traversal keeps the archive safe for any consumer that extracts it.
        if (\in_array($filename, self::RESERVED_FILENAMES, true) || str_contains($filename, '..') || str_starts_with($filename, '/')) {
            throw new PackagingException(\sprintf('Reserved or unsafe file name in pass bundle: "%s".', $filename));
        }
    }

    private function readLocalImage(string $filename, string $path): string
    {
        $content = @file_get_contents($path);

        if (false === $content) {
            throw new PackagingException(\sprintf('Unable to read image "%s" from local path "%s".', $filename, $path));
        }

        return $content;
    }

    private function buildPassStrings(array $strings): string
    {
        $lines = [];
        foreach ($strings as $key => $value) {
            $lines[] = \sprintf('"%s" = "%s";', self::escapeStringValue($key), self::escapeStringValue($value));
        }

        return implode("\n", $lines) . "\n";
    }

    private static function escapeStringValue(string $value): string
    {
        return strtr($value, [
            '\\' => '\\\\',
            '"' => '\\"',
            "\n" => '\\n',
            "\r" => '\\r',
            "\t" => '\\t',
        ]);
    }

    /**
     * Whether signPersonalizationToken() accepts $personalizationToken (see PERSONALIZATION_TOKEN_PATTERN).
     */
    public static function isValidPersonalizationToken(string $personalizationToken): bool
    {
        return 1 === preg_match(self::PERSONALIZATION_TOKEN_PATTERN, $personalizationToken);
    }

    /**
     * Signs the personalization token Apple sends to the "personalize" web service
     * endpoint; the DER signature is the response body Apple expects.
     *
     * Only opaque tokens are signed, never JSON or manifest content: the same pass type
     * certificate signs manifest.json, so signing arbitrary bytes would turn this method
     * into a signing oracle able to forge a .pkpass.
     *
     * @throws InvalidPersonalizationTokenException when the token is not an opaque token
     */
    public function signPersonalizationToken(string $personalizationToken): string
    {
        if (!self::isValidPersonalizationToken($personalizationToken)) {
            throw new InvalidPersonalizationTokenException();
        }

        return $this->signDetached($personalizationToken);
    }

    /**
     * Detached PKCS#7 (DER) signature with the pass type certificate and the WWDR intermediate.
     */
    private function signDetached(string $data): string
    {
        // Load P12 certificate
        $p12Content = @file_get_contents($this->credentials->certificatePath);

        if (false === $p12Content) {
            throw new PackagingException(\sprintf('Unable to read P12 certificate at "%s".', $this->credentials->certificatePath));
        }

        $certs = [];
        if (!openssl_pkcs12_read($p12Content, $certs, $this->credentials->certificatePassword)) {
            throw new PackagingException(\sprintf('Unable to parse P12 certificate at "%s". Check the password.', $this->credentials->certificatePath));
        }

        $certResource = openssl_x509_read($certs['cert']);

        if (false === $certResource) {
            throw new PackagingException('Unable to read the certificate from the P12 file.');
        }

        $privateKey = openssl_pkey_get_private($certs['pkey']);

        if (false === $privateKey) {
            throw new PackagingException('Unable to read the private key from the P12 file.');
        }

        // Write the data to sign to a temp file for openssl_pkcs7_sign
        $manifestTmp = tempnam(sys_get_temp_dir(), 'wallet_kit_manifest_');
        $signatureTmp = tempnam(sys_get_temp_dir(), 'wallet_kit_signature_');

        if (false === $manifestTmp || false === $signatureTmp) {
            throw new PackagingException('Unable to create temporary files for signing.');
        }

        try {
            file_put_contents($manifestTmp, $data);

            $signed = openssl_pkcs7_sign(
                $manifestTmp,
                $signatureTmp,
                $certResource,
                $privateKey,
                [],
                \PKCS7_BINARY | \PKCS7_DETACHED,
                $this->wwdrCertificatePath,
            );

            if (!$signed) {
                throw new PackagingException(\sprintf('Failed to sign pass data: %s', openssl_error_string() ?: 'unknown error'));
            }

            $signatureContent = file_get_contents($signatureTmp);

            if (false === $signatureContent) {
                throw new PackagingException('Unable to read the generated signature.');
            }

            return $this->extractDerFromSmime($signatureContent);
        } finally {
            @unlink($manifestTmp);
            @unlink($signatureTmp);
        }
    }

    /**
     * Extracts the binary DER signature from the S/MIME output produced by openssl_pkcs7_sign().
     *
     * Supports both PEM-style blocks (-----BEGIN PKCS7-----) and the multipart/signed
     * structure with an application/x-pkcs7-signature attachment, normalizing CRLF/LF.
     */
    private function extractDerFromSmime(string $smime): string
    {
        $normalized = str_replace("\r\n", "\n", $smime);

        // Case 1: explicit PEM-style block (rare with PKCS7_BINARY but handled defensively).
        if (1 === preg_match('/-----BEGIN PKCS7-----(.*?)-----END PKCS7-----/s', $normalized, $m)) {
            $der = base64_decode(preg_replace('/\s+/', '', $m[1]) ?? '', true);
            if (false === $der || '' === $der) {
                throw new PackagingException('Unable to decode PEM PKCS7 block.');
            }

            return $der;
        }

        // Case 2: multipart/signed S/MIME with application/x-pkcs7-signature attachment.
        if (1 === preg_match(
            '/Content-Type:\s*application\/(?:x-)?pkcs7-signature[^\n]*\n(?:[^\n]+\n)*\n(.*?)(?:\n------|$)/s',
            $normalized,
            $m,
        )) {
            $der = base64_decode(preg_replace('/\s+/', '', $m[1]) ?? '', true);
            if (false === $der || '' === $der) {
                throw new PackagingException('Unable to decode PKCS7 attachment.');
            }

            return $der;
        }

        // Fallback: last block after blank line, strip trailing boundary.
        $separator = "\n\n";
        $lastPartStart = strrpos($normalized, $separator);
        if (false === $lastPartStart) {
            throw new PackagingException('Unable to extract DER signature from S/MIME output.');
        }

        $base64Block = substr($normalized, $lastPartStart + \strlen($separator));
        $base64Block = preg_replace('/\n------[^\n]+--\s*$/', '', $base64Block);

        if (null === $base64Block) {
            throw new PackagingException('Unable to clean DER signature.');
        }

        $der = base64_decode(trim($base64Block), true);

        if (false === $der || '' === $der) {
            throw new PackagingException('Unable to decode DER signature.');
        }

        return $der;
    }

    /**
     * @param array<string, string> $files filename => content
     */
    private function createZip(array $files): string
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
                if (false === $zip->addFromString($filename, $content)) {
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
