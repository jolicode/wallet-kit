#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Samsung Wallet card keys: Samsung's published card specifications
 * (developer.samsung.com/wallet/DesignYourCard/CardSpecifications/*.html) vs
 * the phpstan array shapes in src/Pass/Samsung/Model.
 *
 * Usage:
 *   php samsung-wallet-keyset.php model     — print model keys (offline)
 *   php samsung-wallet-keyset.php upstream  — print live upstream keys
 *   php samsung-wallet-keyset.php check     — live upstream vs model + snapshot (exit 0/1/2, see lib/upstream-keyset.php)
 *   php samsung-wallet-keyset.php baseline  — write live upstream keys to samsung-wallet-keyset.json
 *
 * Samsung only publishes HTML. Each attribute table row starts with a cell
 * holding the key (`boardingTime.utcOffset`) followed by `<code>Type(len)</code>`,
 * and the description cell starts with (Required), (Optional) or (Conditional):
 * see lib/samsung-spec.php. A missing page or table fails loudly (exit 2)
 * instead of reporting "no drift".
 *
 * Keys Samsung documents that we deliberately don't model: allowlist/samsung.php.
 */

require_once __DIR__ . '/lib/upstream-keyset.php';
require_once __DIR__ . '/lib/samsung-spec.php';

const SAMSUNG_SPEC_BASE = 'https://developer.samsung.com/wallet/DesignYourCard/CardSpecifications/';

/*
 * entity => [model file, phpstan type, nested shape path, upstream page, key prefix kept from the page ('' = whole table)]
 * Common.html documents the envelope: `card.*`, `data[].*`, `localization[].*`.
 */
$entities = [
    'card' => ['Card.php', 'CardEnvelopeType', ['card'], 'Common', 'card.'],
    'cardData' => ['CardData.php', 'CardDataType', [], 'Common', 'data[].'],
    'localization' => ['Localization.php', 'LocalizationType', [], 'Common', 'localization[].'],
    'boardingPassAttributes' => ['BoardingPass/BoardingPassAttributes.php', 'BoardingPassAttributesType', [], 'BoardingPass', ''],
    'eventTicketAttributes' => ['EventTicket/EventTicketAttributes.php', 'EventTicketAttributesType', [], 'EventTicket', ''],
    'couponAttributes' => ['Coupon/CouponAttributes.php', 'CouponAttributesType', [], 'Coupon', ''],
    'giftCardAttributes' => ['GiftCard/GiftCardAttributes.php', 'GiftCardAttributesType', [], 'GiftCard', ''],
    'loyaltyAttributes' => ['Loyalty/LoyaltyAttributes.php', 'LoyaltyAttributesType', [], 'Loyalty', ''],
    'genericAttributes' => ['Generic/GenericAttributes.php', 'GenericAttributesType', [], 'GenericCard', ''],
    'digitalIdAttributes' => ['DigitalId/DigitalIdAttributes.php', 'DigitalIdAttributesType', [], 'DigitalIDs', ''],
    'payAsYouGoAttributes' => ['PayAsYouGo/PayAsYouGoAttributes.php', 'PayAsYouGoAttributesType', [], 'PayAsYouGo', ''],
    'digitalKeyAttributes' => ['DigitalKey/DigitalKeyAttributes.php', 'DigitalKeyAttributesType', [], 'DigitalKeys', ''],
    'reservationAttributes' => ['Reservation/ReservationAttributes.php', 'ReservationAttributesType', [], 'Reservation', ''],
    'transitCardAttributes' => ['TransitCard/TransitCardAttributes.php', 'TransitCardAttributesType', [], 'TransitCard', ''],
    'clipAttributes' => ['Clip/ClipAttributes.php', 'ClipAttributesType', [], 'Clip', ''],
];

runUpstreamKeysetCommand([
    'label' => 'Samsung wallet keyset',
    'script' => 'samsung-wallet-keyset.php',
    'baselineTask' => 'spec:baseline:samsung',
    'modelDir' => dirname(__DIR__, 2) . '/src/Pass/Samsung/Model',
    'modelEntities' => array_map(static fn (array $e): array => [$e[0], $e[1], $e[2]], $entities),
    'snapshotPath' => __DIR__ . '/samsung-wallet-keyset.json',
    'allowlistPath' => __DIR__ . '/allowlist/samsung.php',
    'fetchUpstream' => static function () use ($entities): array {
        $result = ['sources' => [], 'entities' => [], 'deprecated' => [], 'meta' => []];
        $cache = [];
        foreach ($entities as $entity => [, , , $page, $prefix]) {
            $url = SAMSUNG_SPEC_BASE . $page . '.html';
            $cache[$url] ??= fetchSamsungSpecKeys($url);
            $result['sources'][$entity] = [$url];
            foreach (['entities' => 'keys', 'deprecated' => 'deprecated'] as $target => $source) {
                $result[$target][$entity] = [];
                foreach ($cache[$url][$source] as $key) {
                    if ('' === $prefix) {
                        $result[$target][$entity][] = $key;
                    } elseif (str_starts_with($key, $prefix) && \strlen($key) > \strlen($prefix)) {
                        $result[$target][$entity][] = substr($key, \strlen($prefix));
                    }
                }
            }
            $result['meta'][$entity] = [];
            foreach ($cache[$url]['meta'] as $key => $meta) {
                if ('' === $prefix) {
                    $result['meta'][$entity][$key] = $meta;
                } elseif (str_starts_with($key, $prefix) && \strlen($key) > \strlen($prefix)) {
                    $result['meta'][$entity][substr($key, \strlen($prefix))] = $meta;
                }
            }
        }

        return $result;
    },
], $argv);

/**
 * @return array{keys: list<string>, deprecated: list<string>, meta: array<string, array{required: bool|null, type: string|null, rawType: string, maxLength: int|null, allowedValues: list<string>|null}>}
 */
function fetchSamsungSpecKeys(string $url): array
{
    return parseSamsungSpecHtml(httpGet($url, 'text/html'), $url);
}
