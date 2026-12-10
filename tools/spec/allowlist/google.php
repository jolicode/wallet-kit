<?php

declare(strict_types=1);

/*
 * Google Wallet discovery properties that wallet-kit deliberately does not model.
 * schema => [property => reason]. Read by tools/spec/google-wallet-diff.php --properties.
 *
 * Properties the discovery document flags `deprecated: true` don't need an entry:
 * the diff reports them as info only.
 */

$objectProperties = [
    'classReference' => 'Output only: copy of the parent class returned on GET.',
    'hasLinkedDevice' => 'Output only: set by the platform when a user saves the object.',
    'hasUsers' => 'Output only: set by the platform.',
    'infoModuleData' => 'Deprecated in its description ("Use textModulesData instead") but not flagged deprecated.',
];

$allowlist = [];
foreach (['EventTicket', 'Flight', 'GiftCard', 'Loyalty', 'Offer', 'Transit'] as $vertical) {
    $allowlist[$vertical . 'Object'] = $objectProperties;
}

$allowlist['GenericObject'] = ['hasUsers' => $objectProperties['hasUsers']];
$allowlist['OfferObject']['locations'] = 'Not supported to trigger geo notifications; deprecated on every other schema.';

return $allowlist;
