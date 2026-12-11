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
 *
 * `'@meta' => [key => reason]` skips the required/type/allowed-values comparison
 * for a key whose upstream metadata is known not to match the model.
 */

const REQUIRED_WITH_PARENT = 'Required only when its optional parent (`endDate`, a related coupon) is sent; flat shape keys cannot express that, so the model keeps it optional.';
const JSON_STRING_LIST = 'Samsung documents a list; the model sends it JSON-encoded in a string, as in Samsung\'s examples.';

return [
    'clipAttributes' => [
        '@meta' => [
            'endDate.zoneId' => REQUIRED_WITH_PARENT,
        ],
    ],
    'eventTicketAttributes' => [
        '@meta' => [
            'providerViewLink' => JSON_STRING_LIST,
            'relCoupon{i}.serialType' => REQUIRED_WITH_PARENT,
        ],
    ],
    'genericAttributes' => [
        '@meta' => [
            'providerViewLink' => JSON_STRING_LIST,
        ],
    ],
    'reservationAttributes' => [
        '@meta' => [
            'membership' => JSON_STRING_LIST,
        ],
    ],
];
