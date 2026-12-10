<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Samsung\Model\Shared;

/**
 * Samsung Wallet card sub-types (valid combinations per card type are listed in the Common card spec).
 *
 * @see https://developer.samsung.com/wallet/DesignYourCard/CardSpecifications/Common.html
 *
 * @phpstan-type CardSubType 'airlines'|'trains'|'buses'|'performances'|'sports'|'movies'|'entrances'|'employees'|'nationals'|'students'|'drivers'|'guests'|'evcharges'|'doors'|'hotels'|'cars'|'rentalcars'|'restaurants'|'accommodations'|'etickets'|'taxis'|'activities'|'businesstrips'|'trips'|'others'
 */
enum CardSubTypeEnum: string
{
    case AIRLINES = 'airlines';
    case TRAINS = 'trains';
    case BUSES = 'buses';
    case PERFORMANCES = 'performances';
    case SPORTS = 'sports';
    case MOVIES = 'movies';
    case ENTRANCES = 'entrances';
    case EMPLOYEES = 'employees';
    case NATIONALS = 'nationals';
    case STUDENTS = 'students';
    case DRIVERS = 'drivers';
    case GUESTS = 'guests';
    case EV_CHARGES = 'evcharges';
    case DOORS = 'doors';
    case HOTELS = 'hotels';
    case CARS = 'cars';
    case RENTAL_CARS = 'rentalcars';
    case RESTAURANTS = 'restaurants';
    case ACCOMMODATIONS = 'accommodations';
    case E_TICKETS = 'etickets';
    case TAXIS = 'taxis';
    case ACTIVITIES = 'activities';
    case BUSINESS_TRIPS = 'businesstrips';
    case TRIPS = 'trips';
    case OTHERS = 'others';
}
