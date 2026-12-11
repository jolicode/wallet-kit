<?php

declare(strict_types=1);

use Jolicode\WalletKit\Bundle\Controller\Samsung\SamsungCallbackController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Samsung "Partner server" endpoints. Configure the Partner server URL as
 * https://<host>{route_prefix}/samsung in the Samsung Wallet Partner Portal.
 */
return static function (RoutingConfigurator $routes): void {
    $prefix = '%wallet_kit.route_prefix%';

    $routes->add('wallet_kit_samsung_card_state', $prefix . '/samsung/cards/{cardId}/{refId}')
        ->controller([SamsungCallbackController::class, 'handleCardState'])
        ->methods(['POST'])
    ;

    $routes->add('wallet_kit_samsung_card_data', $prefix . '/samsung/cards/{cardId}/{refId}')
        ->controller([SamsungCallbackController::class, 'getCardData'])
        ->methods(['GET'])
    ;

    $routes->add('wallet_kit_samsung_request_action', $prefix . '/samsung/cards/{cardId}/{refId}/requestAction')
        ->controller([SamsungCallbackController::class, 'requestAction'])
        ->methods(['POST'])
    ;
};
