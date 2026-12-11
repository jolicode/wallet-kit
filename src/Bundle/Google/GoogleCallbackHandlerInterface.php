<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Bundle\Google;

/**
 * Receives verified Google Wallet save/delete callbacks.
 *
 * If a method throws, the callback's nonce is released and the controller
 * answers with an error, so Google's retry is dispatched again.
 */
interface GoogleCallbackHandlerInterface
{
    /**
     * @param string $nonce         unique id of the callback, '' when Google omits it
     * @param int    $expTimeMillis time (Unix milliseconds) after which the callback is no longer valid
     */
    public function onPassSaved(string $classId, string $objectId, string $nonce, int $expTimeMillis): void;

    /**
     * @param string $nonce         unique id of the callback, '' when Google omits it
     * @param int    $expTimeMillis time (Unix milliseconds) after which the callback is no longer valid
     */
    public function onPassDeleted(string $classId, string $objectId, string $nonce, int $expTimeMillis): void;
}
