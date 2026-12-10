<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Android;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketClass;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketObject;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightClass;
use Jolicode\WalletKit\Pass\Android\Model\Flight\FlightObject;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericClass;
use Jolicode\WalletKit\Pass\Android\Model\Generic\GenericObject;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardClass;
use Jolicode\WalletKit\Pass\Android\Model\GiftCard\GiftCardObject;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyObject;
use Jolicode\WalletKit\Pass\Android\Model\Offer\OfferClass;
use Jolicode\WalletKit\Pass\Android\Model\Offer\OfferObject;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitClass;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitObject;
use Jolicode\WalletKit\Tests\Builder\ModelPopulator;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Instantiates every Google Wallet class/object model with *all* constructor arguments
 * populated (recursively) and checks the normalized payload against the pinned
 * discovery document. Any key, type or enum the models can emit but Google does not
 * accept fails here.
 */
final class GoogleModelConformanceTest extends TestCase
{
    use PayloadAssertTrait;

    /**
     * @return iterable<string, array{class-string, string}>
     */
    public static function models(): iterable
    {
        foreach ([
            GenericClass::class, GenericObject::class,
            LoyaltyClass::class, LoyaltyObject::class,
            OfferClass::class, OfferObject::class,
            GiftCardClass::class, GiftCardObject::class,
            EventTicketClass::class, EventTicketObject::class,
            FlightClass::class, FlightObject::class,
            TransitClass::class, TransitObject::class,
        ] as $class) {
            $short = (new \ReflectionClass($class))->getShortName();
            yield $short => [$class, $short];
        }
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('models')]
    public function testFullyPopulatedModelConformsToDiscovery(string $class, string $schema): void
    {
        $model = (new ModelPopulator())->populate($class);
        $data = WalletSerializerFactory::create()->normalize($model);

        self::assertIsArray($data);
        self::assertGoogleConformsTo($schema, $data);
    }
}
