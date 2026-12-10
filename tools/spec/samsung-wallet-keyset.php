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
 * holding the key (`boardingTime.utcOffset`) followed by `<code>Type(len)</code>`.
 * A missing page or table fails loudly (exit 2) instead of reporting "no drift".
 *
 * Keys Samsung documents that we deliberately don't model: allowlist/samsung.php.
 */

require_once __DIR__ . '/lib/upstream-keyset.php';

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
        $result = ['sources' => [], 'entities' => [], 'deprecated' => []];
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
        }

        return $result;
    },
], $argv);

/**
 * Keys from every attribute table on a card specification page, and the ones
 * flagged `<span class="deprecated">`.
 *
 * @return array{keys: list<string>, deprecated: list<string>}
 */
function fetchSamsungSpecKeys(string $url): array
{
    $html = httpGet($url, 'text/html');

    $doc = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $doc->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) {
        throw new RuntimeException("Could not parse HTML from {$url}.");
    }

    $xpath = new DOMXPath($doc);
    $keys = [];
    $deprecated = [];
    $tables = 0;
    foreach ($xpath->query('//table') ?: [] as $table) {
        $headers = [];
        foreach ($xpath->query('.//th', $table) ?: [] as $th) {
            $headers[] = strtolower(trim($th->textContent));
        }
        // Attribute tables have a Description column; the card type/subtype table does not.
        if (!\in_array('description', $headers, true)) {
            continue;
        }
        ++$tables;

        foreach ($xpath->query('.//tr', $table) ?: [] as $tr) {
            // First cell of the row that carries a <code> type annotation (skips rowspan group cells).
            $cell = $xpath->query('./td[code]', $tr)?->item(0);
            if (null === $cell || null === $cell->firstChild) {
                continue;
            }
            $name = trim($cell->firstChild->textContent);
            if (preg_match('/^[A-Za-z][A-Za-z0-9_.{}\[\]]*$/', $name)) {
                $keys[] = $name;
                if ($xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " deprecated ")]', $cell)?->length) {
                    $deprecated[] = $name;
                }
            }
        }
    }

    if (0 === $tables || [] === $keys) {
        throw new RuntimeException("No attribute table found in {$url} (page layout changed?).");
    }

    return ['keys' => $keys, 'deprecated' => $deprecated];
}
