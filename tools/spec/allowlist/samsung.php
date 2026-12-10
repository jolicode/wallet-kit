<?php

declare(strict_types=1);

/*
 * Samsung Wallet card keys documented upstream that wallet-kit deliberately does not model.
 * entity => [key => reason]. Read by tools/spec/samsung-wallet-keyset.php check.
 *
 * Keys Samsung flags as deprecated don't need an entry: `check` reports them as info only.
 * Index placeholders are matched against numbered model keys (`text{i}` ~ `text1`).
 *
 * The entries below were not modeled yet when the check switched to the live
 * Samsung specs. Remove a key from this list as soon as the model covers it
 * (`check` reports leftovers as stale allowlist entries).
 */

const PROVISION = 'Not modeled yet: server-initiated provisioning payload.';
const ID_PHOTO = 'Not modeled yet: the model sends a single `idPhoto` string, upstream splits it into format/status.';
const DOCUMENT = 'Not modeled yet: indexed identity document attachments.';
const REL_COUPON = 'Not modeled yet: related coupons attached to an event ticket.';
const BARCODE = 'Not modeled yet on this card type: barcode options (interval, TOTP, visibleFrom, anti-fraud animation).';
const DATE_DETAIL = 'Not modeled yet: date zone/literal/address/notification details.';
const UTC_OFFSET = 'Not modeled yet: per-date UTC offset on boarding passes.';
const IMAGE_VARIANTS = 'Not modeled yet: dark/light variants and status of `image1`.';

return [
    'boardingPassAttributes' => [
        'barcode.antiFraudAnimationYn' => BARCODE,
        'boardingTime.utcOffset' => UTC_OFFSET,
        'estimatedOrActualEndDate.utcOffset' => UTC_OFFSET,
        'estimatedOrActualStartDate.utcOffset' => UTC_OFFSET,
        'gateClosingTime.utcOffset' => UTC_OFFSET,
    ],
    'digitalIdAttributes' => [
        'document{i}.format' => DOCUMENT,
        'document{i}.status' => DOCUMENT,
        'idPhoto.format' => ID_PHOTO,
        'idPhoto.status' => ID_PHOTO,
        'provision.data' => PROVISION,
        'provision.interval' => PROVISION,
    ],
    'digitalKeyAttributes' => [
        'barcode.interval' => BARCODE,
        'provision.data' => PROVISION,
        'provision.interval' => PROVISION,
    ],
    'eventTicketAttributes' => [
        'barcode.visibleFrom' => BARCODE,
        'endDate.address' => DATE_DETAIL,
        'endDate.literalValue' => DATE_DETAIL,
        'endDate.zoneId' => DATE_DETAIL,
        'idPhoto.format' => ID_PHOTO,
        'idPhoto.status' => ID_PHOTO,
        'provision.data' => PROVISION,
        'provision.interval' => PROVISION,
        'relCoupon{i}.errorCorrectionLevel' => REL_COUPON,
        'relCoupon{i}.imageFileSrc' => REL_COUPON,
        'relCoupon{i}.noticeDescription' => REL_COUPON,
        'relCoupon{i}.notificationTime' => REL_COUPON,
        'relCoupon{i}.providerName' => REL_COUPON,
        'relCoupon{i}.ptFormat' => REL_COUPON,
        'relCoupon{i}.ptSubFormat' => REL_COUPON,
        'relCoupon{i}.serialType' => REL_COUPON,
        'relCoupon{i}.subtitle' => REL_COUPON,
        'relCoupon{i}.title' => REL_COUPON,
        'relCoupon{i}.value' => REL_COUPON,
        'startDate.address' => DATE_DETAIL,
        'startDate.literalValue' => DATE_DETAIL,
        'startDate.zoneId' => DATE_DETAIL,
    ],
    'genericAttributes' => [
        'endDate.address' => DATE_DETAIL,
        'endDate.literalValue' => DATE_DETAIL,
        'endDate.relativeNotiTime' => DATE_DETAIL,
        'endDate.zoneId' => DATE_DETAIL,
        'image1.darkUrl' => IMAGE_VARIANTS,
        'image1.lightUrl' => IMAGE_VARIANTS,
        'image1.status' => IMAGE_VARIANTS,
        'startDate.address' => DATE_DETAIL,
        'startDate.literalValue' => DATE_DETAIL,
        'startDate.relativeNotiTime' => DATE_DETAIL,
        'startDate.zoneId' => DATE_DETAIL,
    ],
    'loyaltyAttributes' => [
        'idPhoto.format' => ID_PHOTO,
        'idPhoto.status' => ID_PHOTO,
        'provision.data' => PROVISION,
        'provision.interval' => PROVISION,
    ],
    'payAsYouGoAttributes' => [
        'provision.data' => PROVISION,
        'provision.interval' => PROVISION,
    ],
    'reservationAttributes' => [
        'arrival.address' => DATE_DETAIL,
        'arrival.literalValue' => DATE_DETAIL,
        'arrival.time' => DATE_DETAIL,
        'arrival.zoneId' => DATE_DETAIL,
        'barcode.interval' => BARCODE,
        'endDate.address' => DATE_DETAIL,
        'endDate.literalValue' => DATE_DETAIL,
        'endDate.zoneId' => DATE_DETAIL,
        'startDate.address' => DATE_DETAIL,
        'startDate.literalValue' => DATE_DETAIL,
        'startDate.zoneId' => DATE_DETAIL,
    ],
    'transitCardAttributes' => [
        'barcode.generationType' => BARCODE,
        'barcode.interval' => BARCODE,
        'barcode.secretKey' => BARCODE,
        'barcode.secretKeyEncoding' => BARCODE,
        'barcode.totpAlgorithm' => BARCODE,
        'barcode.totpDigits' => BARCODE,
        'barcode.totpPeriodMillis' => BARCODE,
    ],
];
