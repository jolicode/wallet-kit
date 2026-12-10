#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Apple Wallet pass.json keys: Apple's published spec (DocC JSON behind
 * developer.apple.com/documentation/walletpasses) vs the phpstan array shapes
 * in src/Pass/Apple/Model.
 *
 * Usage:
 *   php apple-pass-keyset.php model     — print model keys (offline)
 *   php apple-pass-keyset.php upstream  — print live upstream keys
 *   php apple-pass-keyset.php check     — live upstream vs model + snapshot (exit 0/1/2, see lib/upstream-keyset.php)
 *   php apple-pass-keyset.php baseline  — write live upstream keys to apple-pass-keyset.json
 *
 * Keys Apple documents that we deliberately don't model: allowlist/apple.php.
 */

require_once __DIR__ . '/lib/upstream-keyset.php';

const APPLE_DOCC_BASE = 'https://developer.apple.com/tutorials/data/documentation/walletpasses/';

/*
 * entity => [model file, phpstan type, upstream DocC slugs (keys are unioned)]
 * Slugs are lowercased DocC paths under documentation/walletpasses/.
 */
$entities = [
    'pass' => ['Pass.php', 'PassType', ['pass']],
    // PassFields is the shared parent of Pass.BoardingPass/Coupon/EventTicket/Generic/StoreCard; BoardingPass adds transitType.
    'passStructure' => ['PassStructure.php', 'PassStructureType', ['passfields', 'pass/boardingpass-data.dictionary']],
    // PassFieldContent; AuxiliaryFields adds row.
    'field' => ['Field.php', 'FieldType', ['passfieldcontent', 'passfields/auxiliaryfields-data.dictionary']],
    'semanticTags' => ['SemanticTags.php', 'SemanticTagsType', ['semantictags']],
    'barcode' => ['Barcode.php', 'BarcodeType', ['pass/barcodes-data.dictionary']],
    'nfc' => ['Nfc.php', 'NfcType', ['pass/nfc-data.dictionary']],
    'location' => ['Location.php', 'LocationType', ['pass/locations-data.dictionary']],
    'beacon' => ['Beacon.php', 'BeaconType', ['pass/beacons-data.dictionary']],
    'relevantDate' => ['RelevantDate.php', 'RelevantDateType', ['pass/relevantdates-data.dictionary']],
    'seat' => ['SemanticTagType/Seat.php', 'SeatType', ['semantictagtype/seat-data.dictionary']],
    'eventDateInfo' => ['SemanticTagType/EventDateInfo.php', 'EventDateInfoType', ['semantictagtype/eventdateinfo-data.dictionary']],
    'wifiNetwork' => ['SemanticTagType/WifiNetwork.php', 'WifiNetworkType', ['semantictagtype/wifinetwork-data.dictionary']],
    'currencyAmount' => ['SemanticTagType/CurrencyAmount.php', 'CurrencyAmountType', ['semantictagtype/currencyamount-data.dictionary']],
    'personNameComponents' => ['SemanticTagType/PersonNameComponents.php', 'PersonNameComponentsType', ['semantictagtype/personnamecomponents-data.dictionary']],
    'semanticLocation' => ['SemanticTagType/SemanticLocation.php', 'SemanticLocationType', ['semantictagtype/location-data.dictionary']],
    'upcomingPassInformationEntry' => ['UpcomingPassInformationEntry.php', 'UpcomingPassInformationEntryType', ['upcomingpassinformationentry']],
    'upcomingPassDateInformation' => ['UpcomingPassInformation/UpcomingPassDateInformation.php', 'UpcomingPassDateInformationType', ['upcomingpassinformationentry/dateinformation-data.dictionary']],
    'upcomingPassUrls' => ['UpcomingPassInformation/UpcomingPassUrls.php', 'UpcomingPassUrlsType', ['upcomingpassinformationentry/urls-data.dictionary']],
    'upcomingPassImages' => ['UpcomingPassInformation/UpcomingPassImages.php', 'UpcomingPassImagesType', ['upcomingpassinformationentry/images-data.dictionary']],
    'upcomingPassImage' => ['UpcomingPassInformation/UpcomingPassImage.php', 'UpcomingPassImageType', ['upcomingpassinformationentrytype/image-data.dictionary']],
    'upcomingPassImageUrlEntry' => ['UpcomingPassInformation/UpcomingPassImageUrlEntry.php', 'UpcomingPassImageUrlEntryType', ['upcomingpassinformationentrytype/imageurlentry-data.dictionary']],
];

runUpstreamKeysetCommand([
    'label' => 'Apple pass keyset',
    'script' => 'apple-pass-keyset.php',
    'baselineTask' => 'spec:baseline:apple',
    'modelDir' => dirname(__DIR__, 2) . '/src/Pass/Apple/Model',
    'modelEntities' => array_map(static fn (array $e): array => [$e[0], $e[1]], $entities),
    'snapshotPath' => __DIR__ . '/apple-pass-keyset.json',
    'allowlistPath' => __DIR__ . '/allowlist/apple.php',
    'fetchUpstream' => static function () use ($entities): array {
        $result = ['sources' => [], 'entities' => [], 'deprecated' => []];
        $cache = [];
        foreach ($entities as $entity => [, , $slugs]) {
            $result['sources'][$entity] = [];
            $result['entities'][$entity] = [];
            $result['deprecated'][$entity] = [];
            foreach ($slugs as $slug) {
                $url = APPLE_DOCC_BASE . $slug . '.json';
                $cache[$url] ??= fetchAppleDoccProperties($url);
                $result['sources'][$entity][] = $url;
                $result['entities'][$entity] = [...$result['entities'][$entity], ...$cache[$url]['names']];
                $result['deprecated'][$entity] = [...$result['deprecated'][$entity], ...$cache[$url]['deprecated']];
            }
        }

        return $result;
    },
], $argv);

/**
 * @return array{names: list<string>, deprecated: list<string>}
 */
function fetchAppleDoccProperties(string $url): array
{
    try {
        $doc = json_decode(httpGet($url, 'application/json'), true, 512, \JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        throw new RuntimeException("Invalid JSON from {$url}: {$e->getMessage()}");
    }

    $names = null;
    $deprecated = [];
    foreach ($doc['primaryContentSections'] ?? [] as $section) {
        if ('properties' !== ($section['kind'] ?? null)) {
            continue;
        }
        $names ??= [];
        foreach ($section['items'] ?? [] as $item) {
            if (\is_string($item['name'] ?? null)) {
                $names[] = $item['name'];
                if (true === ($item['deprecated'] ?? false)) {
                    $deprecated[] = $item['name'];
                }
            }
        }
    }

    if (null === $names || [] === $names) {
        throw new RuntimeException("No properties section in {$url} (DocC layout changed?).");
    }

    return ['names' => $names, 'deprecated' => $deprecated];
}
