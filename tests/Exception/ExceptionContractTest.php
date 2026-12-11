<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Exception;

use PHPUnit\Framework\TestCase;

/**
 * Library errors implement WalletKitException, so `catch (WalletKitException)` catches them. Throwing a bare SPL
 * exception or \ValueError needs an entry here, with the reason.
 */
final class ExceptionContractTest extends TestCase
{
    private const string SOURCE = __DIR__ . '/../../src';

    /**
     * Relative path => [bare exception class => reason].
     */
    private const array ALLOWED = [
        // Programming errors (a service wired without the dependency it needs), not invalid input.
        'Api/Google/GoogleWalletClient.php' => [
            'LogicException' => 'Missing denormalizer or normalizer misconfiguration: a programming error.',
            'ValueError' => 'Documented \ValueError of patchClassFields() / patchObjectFields().',
        ],
        'Pass/Android/Normalizer/GoogleDenormalizerTrait.php' => [
            'LogicException' => 'A model property type the denormalizer cannot handle: a library bug.',
        ],
        'Api/Samsung/SamsungWalletClient.php' => [
            'InvalidArgumentException' => 'Samsung client argument checks, documented as \InvalidArgumentException.',
            'LogicException' => 'Normalizer misconfiguration: a programming error.',
        ],
        'Api/Samsung/SamsungAccount.php' => [
            'InvalidArgumentException' => 'Documented \InvalidArgumentException of the value object.',
        ],
        'Api/Auth/SamsungRequestAuthenticator.php' => [
            'ValueError' => 'Invalid API path passed by the library itself: a programming error.',
        ],
        'Pass/Samsung/Normalizer/CardTemplateNormalizer.php' => [
            'InvalidArgumentException' => 'Malformed Samsung template API response.',
        ],
        'Bundle/Command/ListFailedPendingOperationsCommand.php' => [
            'InvalidArgumentException' => 'Console option validation, shown by Symfony Console as a usage error.',
        ],
        'Bundle/Command/PendingOperationCommandInput.php' => [
            'InvalidArgumentException' => 'Console option validation, shown by Symfony Console as a usage error.',
        ],
        'Bundle/Repository/DoctrinePassRegistrationRepository.php' => [
            'InvalidArgumentException' => 'A batch size of 0 or less: a caller bug.',
        ],
        'Bundle/Push/ThrottledPushDispatcher.php' => [
            'InvalidArgumentException' => 'A chunk size of 0 or less: a DI configuration error.',
        ],
        'Bundle/Samsung/SamsungNotificationVerifier.php' => [
            'LogicException' => 'The configured publicKeyPath cannot be read: a configuration error.',
        ],
    ];

    public function testLibraryThrowsImplementWalletKitException(): void
    {
        $found = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SOURCE, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            \assert($file instanceof \SplFileInfo);
            if ('php' !== $file->getExtension()) {
                continue;
            }

            $relative = substr($file->getPathname(), \strlen(self::SOURCE) + 1);
            preg_match_all('/throw new \\\\(ValueError|InvalidArgumentException|RuntimeException|LogicException|DomainException|UnexpectedValueException|Exception)\(/', (string) file_get_contents($file->getPathname()), $matches);
            foreach (array_unique($matches[1]) as $class) {
                $found[$relative][$class] = true;
            }
        }

        $unexpected = [];
        foreach ($found as $path => $classes) {
            foreach (array_keys($classes) as $class) {
                if (!\array_key_exists($path, self::ALLOWED) || !\array_key_exists($class, self::ALLOWED[$path])) {
                    $unexpected[] = $path . ': \\' . $class;
                }
            }
        }
        self::assertSame([], $unexpected, 'Throw an exception implementing WalletKitException (e.g. InvalidPayloadException), or allow it here with a reason.');

        $stale = [];
        foreach (self::ALLOWED as $path => $classes) {
            foreach (array_keys($classes) as $class) {
                if (!\array_key_exists($path, $found) || !\array_key_exists($class, $found[$path])) {
                    $stale[] = $path . ': \\' . $class;
                }
            }
        }
        self::assertSame([], $stale, 'Remove allowlist entries that no longer match a throw.');
    }
}
