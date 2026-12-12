<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Apple;

use Jolicode\WalletKit\Api\Credentials\AppleCredentials;
use Jolicode\WalletKit\Exception\Api\InvalidPersonalizationTokenException;
use Jolicode\WalletKit\Exception\Api\MissingExtensionException;
use Jolicode\WalletKit\Exception\Api\PackagingException;
use Jolicode\WalletKit\Pass\Apple\Model\Pass;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Personalization;
use Symfony\Component\Serializer\SerializerInterface;

final class ApplePassPackager
{
    public const MIME_TYPE_PKPASS = 'application/vnd.apple.pkpass';
    public const MIME_TYPE_PKPASSES = 'application/vnd.apple.pkpasses';

    private const RESERVED_FILENAMES = ['pass.json', 'manifest.json', 'signature', 'personalization.json'];

    /**
     * Opaque token alphabet (base64, base64url, hex, dotted tokens). It excludes "{", "}",
     * '"', ":" and whitespace, so no JSON document — hence no manifest.json — can match.
     */
    private const PERSONALIZATION_TOKEN_PATTERN = '/^[A-Za-z0-9+\/=_.\-]{1,1024}$/D';

    private readonly string $wwdrCertificatePath;

    /** @var list<string> Temporary files created for signing/WLDR conversion */
    private array $tempFiles = [];

    /**
     * @param bool $strictImageValidation reject image files Wallet would ignore or refuse: names other than
     *                                    "[{locale}.lproj/]{image}[@2x|@3x].png" (see ApplePassImageEnum),
     *                                    non-PNG content and images larger than Apple's maximum size
     */
    public function __construct(
        private readonly SerializerInterface $serializer,
        private readonly AppleCredentials $credentials,
        private readonly bool $strictImageValidation = false,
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
     * @param Pass                                  $pass            The Apple pass model
     * @param array<string, string>|ApplePassImages $images          Filename => local file path, or an ApplePassImages
     *                                                               builder. Remote URLs are intentionally NOT supported
     *                                                               (SSRF safety).
     * @param array<string, array<string, string>>  $localizations   Locale => [key => value] for .lproj/pass.strings.
     *                                                               Localized images go in $images as
     *                                                               "{locale}.lproj/{image}.png" (see ApplePassImages).
     * @param Personalization|null                  $personalization Writes personalization.json (reward enrollment). Requires
     *                                                               an NFC payload on the pass and a "personalizationLogo.png" image.
     *
     * @return string Raw .pkpass binary (ZIP)
     */
    public function package(Pass $pass, array|ApplePassImages $images, array $localizations = [], ?Personalization $personalization = null): string
    {
        if ($images instanceof ApplePassImages) {
            $images = $images->toArray();
        }

        // Pass Designer templates only ship @2x/@3x images, which Wallet accepts on its own.
        if ([] === array_intersect(['icon.png', 'icon@2x.png', 'icon@3x.png'], array_keys($images))) {
            throw new PackagingException('Apple requires an icon in the pass bundle: "icon.png", "icon@2x.png" or "icon@3x.png".');
        }

        if (null !== $personalization) {
            $this->assertPersonalizable($pass, $personalization, $images);
        }

        // 1. Serialize pass to JSON
        $passJson = $this->serializer->serialize($pass, 'json');

        // 2. Collect all files: pass.json + resolved images
        /** @var array<string, string> $files filename => binary content */
        $files = ['pass.json' => $passJson];

        $posterPass = self::isPosterPass($pass);
        foreach ($images as $filename => $path) {
            $this->assertImageFilename($filename);
            $files[$filename] = $this->readLocalImage($filename, $path, $posterPass);
        }

        // 3. Generate .lproj/pass.strings for each locale
        foreach ($localizations as $locale => $strings) {
            $locale = (string) $locale;
            $this->assertLocale($locale);

            $localizationFilename = \sprintf('%s.lproj/pass.strings', $locale);
            $this->assertImageFilename($localizationFilename);
            $files[$localizationFilename] = $this->buildPassStrings($strings);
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
        return ZipArchiveWriter::create($files);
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

    private function assertLocale(string $locale): void
    {
        if ('' === $locale || str_contains($locale, '/') || str_contains($locale, '\\')) {
            throw new PackagingException(\sprintf('Invalid localization locale "%s".', $locale));
        }

        if ($this->strictImageValidation && !ApplePassImages::isValidLocale($locale)) {
            throw new PackagingException(\sprintf('Invalid .lproj locale "%s" (expected e.g. "fr", "en-GB" or "zh-Hans").', $locale));
        }
    }

    /**
     * @return array{0: ApplePassImageEnum, 1: int} the image and its scale
     */
    private static function parseImageFilename(string $filename): array
    {
        $names = implode('|', array_map(static fn (ApplePassImageEnum $case): string => $case->value, ApplePassImageEnum::cases()));
        $pattern = \sprintf('/^(?:([^\/]+)\.lproj\/)?(%s)(?:@([23])x)?\.png$/D', $names);

        if (1 !== preg_match($pattern, $filename, $matches) || ('' !== $matches[1] && !ApplePassImages::isValidLocale($matches[1]))) {
            throw new PackagingException(\sprintf('Unexpected image file name "%s" in pass bundle: expected "[{locale}.lproj/]{image}[@2x|@3x].png" with image one of: %s.', $filename, str_replace('|', ', ', $names)));
        }

        return [ApplePassImageEnum::from($matches[2]), '' === ($matches[3] ?? '') ? 1 : (int) $matches[3]];
    }

    /**
     * A poster pass (posterGeneric, iOS 27+, or an event ticket preferring posterEventTicket, iOS 18+), whose background is larger.
     */
    private static function isPosterPass(Pass $pass): bool
    {
        return PassTypeEnum::POSTER_GENERIC === $pass->passType
            || (PassTypeEnum::EVENT_TICKET === $pass->passType && \in_array('posterEventTicket', $pass->preferredStyleSchemes ?? [], true));
    }

    private function readLocalImage(string $filename, string $path, bool $posterPass): string
    {
        $content = @file_get_contents($path);

        if (false === $content) {
            throw new PackagingException(\sprintf('Unable to read image "%s" from local path "%s".', $filename, $path));
        }

        if ($this->strictImageValidation) {
            self::assertImageContent($filename, $content, $posterPass);
        }

        return $content;
    }

    private static function assertImageContent(string $filename, string $content, bool $posterPass): void
    {
        [$image, $scale] = self::parseImageFilename($filename);

        $size = @getimagesizefromstring($content);

        if (false === $size || \IMAGETYPE_PNG !== $size[2]) {
            throw new PackagingException(\sprintf('Image "%s" is not a PNG file.', $filename));
        }

        $maxWidth = $image->maxWidth($posterPass) * $scale;
        $maxHeight = $image->maxHeight($posterPass) * $scale;

        if ($size[0] > $maxWidth || $size[1] > $maxHeight) {
            throw new PackagingException(\sprintf('Image "%s" is %dx%d pixels, larger than the %dx%d maximum for "%s" at @%dx.', $filename, $size[0], $size[1], $maxWidth, $maxHeight, $image->value, $scale));
        }
    }

    /**
     * Apple asks for UTF-16 when the strings contain non-ASCII characters: such files
     * are written as UTF-16LE with a byte order mark. ASCII-only files are left as is
     * (ASCII reads the same as UTF-8).
     *
     * @param array<string, string> $strings
     */
    private function buildPassStrings(array $strings): string
    {
        $lines = [];
        foreach ($strings as $key => $value) {
            $lines[] = \sprintf('"%s" = "%s";', self::escapeStringValue((string) $key), self::escapeStringValue($value));
        }

        $content = implode("\n", $lines) . "\n";

        if (1 !== preg_match('//u', $content)) {
            throw new PackagingException('Localized strings must be valid UTF-8.');
        }

        if (1 !== preg_match('/[^\x00-\x7F]/', $content)) {
            return $content;
        }

        $utf16 = \function_exists('mb_convert_encoding')
            ? mb_convert_encoding($content, 'UTF-16LE', 'UTF-8')
            : iconv('UTF-8', 'UTF-16LE', $content);

        if (false === $utf16) {
            throw new PackagingException('Unable to encode the localized strings as UTF-16.');
        }

        return "\xFF\xFE" . $utf16;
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
        $certs = Pkcs12Reader::read(
            $this->credentials->certificatePath,
            $this->credentials->certificatePassword,
            static fn (string $message): PackagingException => new PackagingException($message),
        );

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
}
