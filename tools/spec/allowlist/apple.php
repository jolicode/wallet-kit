<?php

declare(strict_types=1);

/*
 * Apple pass.json keys documented upstream that wallet-kit deliberately does not model.
 * entity => [key => reason]. Read by tools/spec/apple-pass-keyset.php check.
 *
 * Keys Apple flags as deprecated don't need an entry: `check` reports them as info only.
 *
 * `'@meta' => [key => reason]` skips the required/type/allowed-values comparison
 * for a key whose upstream metadata is known not to match the model on purpose.
 */

const FIELD_LIST = 'DocC types the key with its element page (an object); pass.json takes an array of field dictionaries.';

return [
    'passStructure' => [
        '@meta' => [
            'additionalInfoFields' => FIELD_LIST,
            'auxiliaryFields' => FIELD_LIST,
            'backFields' => FIELD_LIST,
            'headerFields' => FIELD_LIST,
            'primaryFields' => FIELD_LIST,
            'secondaryFields' => FIELD_LIST,
            'transitType' => 'Required on boardingPass only; PassStructure is shared by every pass style. The Transit and Flight builders always set it.',
        ],
    ],
    'upcomingPassInformationEntry' => [
        '@meta' => [
            'additionalInfoFields' => FIELD_LIST,
            'backFields' => FIELD_LIST,
        ],
    ],
];
