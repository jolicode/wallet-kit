<?php

declare(strict_types=1);

/*
 * Samsung Wallet card keys documented upstream that wallet-kit deliberately does not model.
 * entity => [key => reason]. Read by tools/spec/samsung-wallet-keyset.php check.
 *
 * Keys Samsung flags as deprecated don't need an entry: `check` reports them as info only.
 * Index placeholders are matched against numbered model keys (`text{i}` ~ `text1`).
 *
 * Remove a key from this list as soon as the model covers it (`check` reports
 * leftovers as stale allowlist entries).
 */

const UTC_OFFSET = 'Not modeled yet: per-date UTC offset on boarding passes.';

return [
    'boardingPassAttributes' => [
        'boardingTime.utcOffset' => UTC_OFFSET,
        'estimatedOrActualEndDate.utcOffset' => UTC_OFFSET,
        'estimatedOrActualStartDate.utcOffset' => UTC_OFFSET,
        'gateClosingTime.utcOffset' => UTC_OFFSET,
    ],
];
