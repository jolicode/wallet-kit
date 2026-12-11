<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Api\Samsung;

/**
 * Values of the "adata" parameter of Samsung's "Data Action Link"
 * (https://a.swallet.link/atw/v3/{certificateId}/{cardId}#Clip?adata=…).
 *
 * @see https://developer.samsung.com/wallet/AddCardsToSamsungWallet/AddCardLinks.html
 */
enum SamsungDataActionEnum: string
{
    /** Samsung Wallet authenticates the user, then calls the partner "Request Action" endpoint. */
    case USER_AUTH = 'user_auth';
}
