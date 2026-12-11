<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api;

use Jolicode\WalletKit\Api\Google\GoogleSaveLinkGenerator;
use Jolicode\WalletKit\Api\Samsung\SamsungDataActionEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Exception\Api\MissingServiceException;
use Jolicode\WalletKit\Exception\Api\SamsungCdataTooLongException;
use Jolicode\WalletKit\Exception\InvalidIssuanceArgumentException;

final class IssuanceHelper
{
    /**
     * Base of Samsung's "Add to Samsung Wallet" links (Add Card Links, v3).
     *
     * @see https://developer.samsung.com/wallet/AddCardsToSamsungWallet/AddCardLinks.html
     */
    private const SAMSUNG_ATW_BASE = 'https://a.swallet.link/atw/v3';

    private const SAMSUNG_CARD_ID_MAX_LENGTH = 32;
    private const SAMSUNG_REF_ID_MAX_LENGTH = 128;
    private const SAMSUNG_ADATA_MAX_LENGTH = 16;

    /**
     * Maximum length of the "cdata" token of a Data Transmit Link.
     */
    public const SAMSUNG_CDATA_MAX_LENGTH = 2048;

    public function __construct(
        private readonly ?GoogleSaveLinkGenerator $googleSaveLinkGen = null,
    ) {
    }

    /**
     * Apple: returns the URL to download the .pkpass file (your own endpoint).
     */
    public function appleAddToWalletUrl(string $passDownloadUrl): string
    {
        if (!str_starts_with($passDownloadUrl, 'https://')) {
            throw new InvalidIssuanceArgumentException('Apple pass download URLs must be served over HTTPS.');
        }

        return $passDownloadUrl;
    }

    /**
     * Google: generates a save link with the JWT-encoded pass (class + object).
     *
     * For object-only, ID-only or multi-pass links, use GoogleSaveLinkGenerator directly.
     *
     * @return string https://pay.google.com/gp/v/save/{jwt}
     */
    public function googleAddToWalletUrl(GoogleWalletPair $pair): string
    {
        if (null === $this->googleSaveLinkGen) {
            throw new MissingServiceException('GoogleSaveLinkGenerator is required to generate Google Add to Wallet URLs.');
        }

        return $this->googleSaveLinkGen->generateSaveLink($pair);
    }

    /**
     * Samsung "Data Transmit Link": the card data travels inside the link, in the
     * "cdata" token.
     *
     * The token expires shortly after it is issued (about 30 seconds), so generate
     * it — and this URL — when the user clicks the button, not when rendering a page,
     * an email or a QR code. For links that must stay valid, use samsungDataFetchUrl().
     *
     * @param string $cardId     card template ID from the Samsung Wallet Partners portal (max 32 chars)
     * @param string $cdataToken JWS-wrapped JWE card payload, produced by SamsungCardTokenizer (max 2048 chars)
     *
     * @return string https://a.swallet.link/atw/v3/{cardId}#Clip?cdata={cdata}
     *
     * @throws SamsungCdataTooLongException when the token is longer than 2048 characters
     */
    public function samsungAddToWalletUrl(string $cardId, string $cdataToken): string
    {
        self::assertSamsungCardId($cardId);

        if ('' === $cdataToken) {
            throw new InvalidIssuanceArgumentException('The Samsung "cdata" token must not be empty.');
        }

        if (\strlen($cdataToken) > self::SAMSUNG_CDATA_MAX_LENGTH) {
            throw new SamsungCdataTooLongException(\strlen($cdataToken), self::SAMSUNG_CDATA_MAX_LENGTH);
        }

        return \sprintf('%s/%s#Clip?cdata=%s', self::SAMSUNG_ATW_BASE, rawurlencode($cardId), rawurlencode($cdataToken));
    }

    /**
     * Samsung "Data Fetch Link": the link only carries a reference; Samsung Wallet
     * then calls your "Get Card Data" endpoint ({partner server}/cards/{cardId}/{refId})
     * to fetch the card. The link does not expire, so it suits emails and QR codes.
     *
     * The refId must not be guessable (e.g. a random token): anyone holding the link
     * can add the card.
     *
     * @param string $cardId        card template ID from the Samsung Wallet Partners portal (max 32 chars)
     * @param string $refId         your reference for this card instance (max 128 chars, unguessable)
     * @param string $certificateId partner certificate ID (4 alphanumeric chars), see SamsungCredentials::$certificateId
     *
     * @return string https://a.swallet.link/atw/v3/{certificateId}/{cardId}#Clip?pdata={refId}
     */
    public function samsungDataFetchUrl(string $cardId, string $refId, string $certificateId): string
    {
        self::assertSamsungCardId($cardId);

        if ('' === $refId || \strlen($refId) > self::SAMSUNG_REF_ID_MAX_LENGTH) {
            throw new InvalidIssuanceArgumentException(\sprintf('The Samsung refId must be between 1 and %d characters.', self::SAMSUNG_REF_ID_MAX_LENGTH));
        }

        self::assertSamsungCertificateId($certificateId);

        return \sprintf(
            '%s/%s/%s#Clip?pdata=%s',
            self::SAMSUNG_ATW_BASE,
            rawurlencode($certificateId),
            rawurlencode($cardId),
            rawurlencode($refId),
        );
    }

    /**
     * Samsung "Data Action Link": Samsung Wallet runs the action (e.g. authenticates
     * the user), then calls your "Request Action" endpoint
     * ({partner server}/cards/{cardId}/{refId}/requestAction).
     *
     * @param string                       $cardId        card template ID from the Samsung Wallet Partners portal (max 32 chars)
     * @param string                       $certificateId partner certificate ID (4 alphanumeric chars), see SamsungCredentials::$certificateId
     * @param SamsungDataActionEnum|string $action        the "adata" value (max 16 chars); Samsung only documents "user_auth"
     *
     * @return string https://a.swallet.link/atw/v3/{certificateId}/{cardId}#Clip?adata={action}
     */
    public function samsungDataActionUrl(string $cardId, string $certificateId, SamsungDataActionEnum|string $action = SamsungDataActionEnum::USER_AUTH): string
    {
        self::assertSamsungCardId($cardId);
        self::assertSamsungCertificateId($certificateId);

        $action = $action instanceof SamsungDataActionEnum ? $action->value : $action;

        if ('' === $action || \strlen($action) > self::SAMSUNG_ADATA_MAX_LENGTH) {
            throw new InvalidIssuanceArgumentException(\sprintf('The Samsung "adata" action must be between 1 and %d characters.', self::SAMSUNG_ADATA_MAX_LENGTH));
        }

        return \sprintf(
            '%s/%s/%s#Clip?adata=%s',
            self::SAMSUNG_ATW_BASE,
            rawurlencode($certificateId),
            rawurlencode($cardId),
            rawurlencode($action),
        );
    }

    private static function assertSamsungCardId(string $cardId): void
    {
        if ('' === $cardId || \strlen($cardId) > self::SAMSUNG_CARD_ID_MAX_LENGTH) {
            throw new InvalidIssuanceArgumentException(\sprintf('The Samsung card ID must be between 1 and %d characters.', self::SAMSUNG_CARD_ID_MAX_LENGTH));
        }
    }

    private static function assertSamsungCertificateId(string $certificateId): void
    {
        if (1 !== preg_match('/^[A-Za-z0-9]{4}$/', $certificateId)) {
            throw new InvalidIssuanceArgumentException('The Samsung certificate ID must be exactly 4 alphanumeric characters.');
        }
    }
}
