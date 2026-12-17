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
use Jolicode\WalletKit\Pass\Android\Model\Issuer\AuthenticationKey;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Issuer;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerContactInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\IssuerToUserInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permission;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\Permissions;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SignUpInfo;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SmartTap;
use Jolicode\WalletKit\Pass\Android\Model\Issuer\SmartTapMerchantData;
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
 * Instantiates every Google Wallet class/object model (and the issuer, Smart Tap and
 * permissions resources) with *all* constructor arguments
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
            Issuer::class, IssuerContactInfo::class, SmartTapMerchantData::class, AuthenticationKey::class,
            SmartTap::class, IssuerToUserInfo::class, SignUpInfo::class,
            Permissions::class, Permission::class,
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

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function denormalizableModels(): iterable
    {
        foreach ([
            GenericClass::class, GenericObject::class,
            LoyaltyClass::class, LoyaltyObject::class,
            OfferClass::class, OfferObject::class,
            GiftCardClass::class, GiftCardObject::class,
            EventTicketClass::class, EventTicketObject::class,
            FlightClass::class, FlightObject::class,
            TransitClass::class, TransitObject::class,
            Issuer::class, IssuerContactInfo::class, SmartTapMerchantData::class, AuthenticationKey::class,
            SmartTap::class, IssuerToUserInfo::class, SignUpInfo::class,
            Permissions::class, Permission::class,
        ] as $class) {
            yield (new \ReflectionClass($class))->getShortName() => [$class];
        }
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('denormalizableModels')]
    public function testFullyPopulatedModelRoundTrips(string $class): void
    {
        $serializer = WalletSerializerFactory::create();
        $model = (new ModelPopulator())->populate($class);

        $data = $serializer->normalize($model);
        $roundTripped = $serializer->denormalize($data, $class);

        self::assertEquals($model, $roundTripped);
        // Compared as JSON: empty objects are \ArrayObject instances, never identical across normalizations.
        self::assertSame(json_encode($data), json_encode($serializer->normalize($roundTripped)));
    }
}
