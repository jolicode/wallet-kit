<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Builder;

use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\WalletPass;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldReference;
use Jolicode\WalletKit\Pass\Android\Model\Shared\FieldSelector;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ListTemplateOverride;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TransitTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Transit\TripTypeEnum;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class GoogleBuilderOptionsTest extends TestCase
{
    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = BuilderTestSerializerFactory::create();
    }

    private function context(): WalletPlatformContext
    {
        return (new WalletPlatformContext())->withGoogle(
            classId: '3388000000012345.test_class',
            objectId: '3388000000012345.test_object',
            defaultReviewStatus: ReviewStatusEnum::APPROVED,
            defaultObjectState: StateEnum::ACTIVE,
            issuerName: 'Example Org',
        );
    }

    public function testMessagesAndModulesGoOnObjectByDefaultAndOnClassOnRequest(): void
    {
        $pair = WalletPass::loyalty($this->context(), 'Rewards')
            ->withProgramLogo('https://example.com/logo.png')
            ->addGoogleMessage(new Message(header: 'Welcome', body: 'Thanks for joining'))
            ->addGoogleMessage(new Message(header: 'Program', body: 'Applies to everyone'), onClass: true)
            ->addGoogleTextModule(new TextModuleData(header: 'Tier', body: 'Gold', id: 'tier'))
            ->addGoogleTextModule(new TextModuleData(header: 'Terms', body: 'See site', id: 'terms'), onClass: true)
            ->addGoogleImageModule(new ImageModuleData(new Image(new ImageUri('https://example.com/banner.png')), 'banner'))
            ->build()
            ->google();

        $class = $this->serializer->normalize($pair->issuerClass);
        $object = $this->serializer->normalize($pair->passObject);

        self::assertSame([['header' => 'Welcome', 'body' => 'Thanks for joining']], $object['messages']);
        self::assertSame([['header' => 'Program', 'body' => 'Applies to everyone']], $class['messages']);
        self::assertSame([['header' => 'Tier', 'body' => 'Gold', 'id' => 'tier']], $object['textModulesData']);
        self::assertSame([['header' => 'Terms', 'body' => 'See site', 'id' => 'terms']], $class['textModulesData']);
        self::assertSame('https://example.com/banner.png', $object['imageModulesData'][0]['mainImage']['sourceUri']['uri']);
        self::assertArrayNotHasKey('imageModulesData', $class);
    }

    public function testSmartTapAndClassTemplateInfoOnEveryVertical(): void
    {
        $template = new ClassTemplateInfo(listTemplateOverride: new ListTemplateOverride(
            secondRowOption: new FieldSelector([new FieldReference("object.textModulesData['tier']")]),
        ));

        $pair = WalletPass::transit($this->context(), TransitTypeEnum::BUS, TripTypeEnum::ONE_WAY)
            ->withLogo('https://example.com/logo.png')
            ->withGoogleSmartTap('member-42', ['3388000000099999'])
            ->withGoogleClassTemplateInfo($template)
            ->build()
            ->google();

        $class = $this->serializer->normalize($pair->issuerClass);
        $object = $this->serializer->normalize($pair->passObject);

        self::assertTrue($class['enableSmartTap']);
        self::assertSame(['3388000000099999'], $class['redemptionIssuers']);
        self::assertSame('member-42', $object['smartTapRedemptionValue']);
        self::assertSame(
            ['listTemplateOverride' => ['secondRowOption' => ['fields' => [['fieldPath' => "object.textModulesData['tier']"]]]]],
            $class['classTemplateInfo'],
        );
    }

    public function testSmartTapCanBeExplicitlyDisabled(): void
    {
        $pair = WalletPass::generic($this->context())
            ->withGoogleSmartTap('value', ['3388000000099999'], false)
            ->build()
            ->google();

        self::assertFalse($pair->issuerClass->enableSmartTap);
    }

    public function testMutateGoogleRunsLastOnThePair(): void
    {
        $seen = null;

        $pair = WalletPass::giftCard($this->context(), '4111111111111111')
            ->addGoogleMessage(new Message(header: 'Hello'))
            ->mutateGoogle(static function (GoogleWalletPair $pair) use (&$seen): void {
                $seen = \count($pair->passObject->messages ?? []);
                $pair->passObject->messages = null;
                $pair->issuerClass->countryCode = 'FR';
            })
            ->build()
            ->google();

        self::assertSame(1, $seen, 'builder options are applied before the mutator');
        self::assertNull($pair->passObject->messages);
        self::assertSame('FR', $pair->issuerClass->countryCode);
    }
}
