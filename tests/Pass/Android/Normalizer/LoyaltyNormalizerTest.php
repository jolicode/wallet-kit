<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Tests\Pass\Android\Normalizer;

use Jolicode\WalletKit\Builder\WalletSerializerFactory;
use Jolicode\WalletKit\Common\Color;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\DiscoverableProgram;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\DiscoverableProgramMerchantSigninInfo;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\DiscoverableProgramMerchantSignupInfo;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\DiscoverableProgramStateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyClass;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyObject;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPoints;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\LoyaltyPointsBalance;
use Jolicode\WalletKit\Pass\Android\Model\Loyalty\SharedDataTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\AppLinkData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\AppLinkInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\AppTarget;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Barcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeRenderEncodingEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\BarcodeTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\CallbackOptions;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ClassTemplateInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GoogleDateTime;
use Jolicode\WalletKit\Pass\Android\Model\Shared\GroupingInfo;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Image;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ImageUri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LinksModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\LocalizedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Message;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MessageTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\MultipleDevicesAndHoldersAllowedStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\NfcConstraintEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\PassConstraints;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ReviewStatusEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\RotatingBarcode;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ScreenshotEligibilityEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimation;
use Jolicode\WalletKit\Pass\Android\Model\Shared\SecurityAnimationTypeEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\StateEnum;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TextModuleData;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TimeInterval;
use Jolicode\WalletKit\Pass\Android\Model\Shared\TranslatedString;
use Jolicode\WalletKit\Pass\Android\Model\Shared\Uri;
use Jolicode\WalletKit\Pass\Android\Model\Shared\ViewUnlockRequirementEnum;
use Jolicode\WalletKit\Tests\Builder\PayloadAssertTrait;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Serializer;

final class LoyaltyNormalizerTest extends TestCase
{
    use PayloadAssertTrait;

    private Serializer $serializer;

    protected function setUp(): void
    {
        $this->serializer = WalletSerializerFactory::create();
    }

    public function testLoyaltyPass(): void
    {
        $image = new Image(new ImageUri('https://example.com/img.png'), new LocalizedString(new TranslatedString('en', 'Image description')));
        $linksModuleData = new LinksModuleData([new Uri('https://example.com', 'Example', null, 'uri-1')]);
        $textModulesData = [new TextModuleData('Header', 'Body', 'text-1')];
        $imageModulesData = [new ImageModuleData(new Image(new ImageUri('https://example.com/module.png')), 'img-1')];
        $messages = [new Message('Title', 'Body', 'msg-1', MessageTypeEnum::TEXT)];
        $appLinkData = new AppLinkData(
            androidAppLinkInfo: new AppLinkInfo(
                title: new LocalizedString(new TranslatedString('en', 'Open App')),
                appTarget: new AppTarget(new Uri('https://example.com/app'), 'com.example.app'),
            ),
        );

        $class = new LoyaltyClass(
            id: 'loyalty-class-001',
            issuerName: 'Coffee Rewards Inc.',
            reviewStatus: ReviewStatusEnum::APPROVED,
            programName: 'Coffee Rewards',
            localizedProgramName: new LocalizedString(new TranslatedString('en', 'Coffee Rewards')),
            programLogo: $image,
            wideProgramLogo: new Image(new ImageUri('https://example.com/wide-logo.png')),
            hexBackgroundColor: Color::fromHex('#4A2F1B'),
            localizedIssuerName: new LocalizedString(new TranslatedString('en', 'Coffee Rewards Inc.')),
            countryCode: 'US',
            heroImage: new Image(new ImageUri('https://example.com/hero.png'), new LocalizedString(new TranslatedString('en', 'Hero'))),
            enableSmartTap: true,
            redemptionIssuers: ['issuer-1'],
            multipleDevicesAndHoldersAllowedStatus: MultipleDevicesAndHoldersAllowedStatusEnum::ONE_USER_ALL_DEVICES,
            callbackOptions: new CallbackOptions('https://example.com/callback'),
            securityAnimation: new SecurityAnimation(SecurityAnimationTypeEnum::FOIL_SHIMMER),
            viewUnlockRequirement: ViewUnlockRequirementEnum::UNLOCK_NOT_REQUIRED,
            messages: $messages,
            imageModulesData: $imageModulesData,
            textModulesData: $textModulesData,
            linksModuleData: $linksModuleData,
            homepageUri: new Uri('https://example.com/home', 'Homepage'),
            appLinkData: $appLinkData,
        );

        $object = new LoyaltyObject(
            id: 'loyalty-object-001',
            classId: 'loyalty-class-001',
            state: StateEnum::ACTIVE,
            accountName: 'Jane Doe',
            accountId: 'ACCT-12345',
            loyaltyPoints: new LoyaltyPoints(
                label: 'Points',
                balance: new LoyaltyPointsBalance(int: 500),
                localizedLabel: new LocalizedString(new TranslatedString('en', 'Points')),
            ),
            secondaryLoyaltyPoints: new LoyaltyPoints(
                label: 'Tier Points',
                balance: new LoyaltyPointsBalance(int: 50),
            ),
            linkedOfferIds: ['offer-1', 'offer-2'],
            barcode: new Barcode(
                type: BarcodeTypeEnum::QR_CODE,
                value: 'LOYALTY123',
                alternateText: 'LOYALTY123',
                renderEncoding: BarcodeRenderEncodingEnum::UTF_8,
            ),
            messages: $messages,
            validTimeInterval: new TimeInterval(
                new GoogleDateTime('2025-01-01T00:00:00Z'),
                new GoogleDateTime('2025-12-31T23:59:59Z'),
            ),
            smartTapRedemptionValue: 'loyalty-redeem-123',
            disableExpirationNotification: false,
            imageModulesData: $imageModulesData,
            textModulesData: $textModulesData,
            linksModuleData: $linksModuleData,
            appLinkData: $appLinkData,
            rotatingBarcode: new RotatingBarcode(
                type: BarcodeTypeEnum::QR_CODE,
                renderEncoding: BarcodeRenderEncodingEnum::UTF_8,
                valuePattern: 'LOYALTY_{0}',
            ),
            heroImage: new Image(new ImageUri('https://example.com/hero.png')),
            groupingInfo: new GroupingInfo('loyalty-group', 2),
            passConstraints: new PassConstraints(ScreenshotEligibilityEnum::ELIGIBLE, [NfcConstraintEnum::BLOCK_PAYMENT]),
            linkedObjectIds: ['linked-1'],
        );

        $classData = $this->serializer->normalize($class);

        self::assertGoogleConformsTo('LoyaltyClass', $classData);

        self::assertSame('loyalty-class-001', $classData['id']);
        self::assertSame('Coffee Rewards Inc.', $classData['issuerName']);
        self::assertSame('APPROVED', $classData['reviewStatus']);
        self::assertSame('Coffee Rewards', $classData['programName']);
        self::assertSame('#4a2f1b', $classData['hexBackgroundColor']);
        self::assertSame('US', $classData['countryCode']);
        self::assertTrue($classData['enableSmartTap']);
        self::assertSame(['issuer-1'], $classData['redemptionIssuers']);
        self::assertSame('ONE_USER_ALL_DEVICES', $classData['multipleDevicesAndHoldersAllowedStatus']);
        self::assertSame('UNLOCK_NOT_REQUIRED', $classData['viewUnlockRequirement']);

        self::assertArrayHasKey('localizedProgramName', $classData);
        self::assertSame('Coffee Rewards', $classData['localizedProgramName']['defaultValue']['value']);

        self::assertArrayHasKey('localizedIssuerName', $classData);
        self::assertSame('Coffee Rewards Inc.', $classData['localizedIssuerName']['defaultValue']['value']);

        self::assertArrayHasKey('programLogo', $classData);
        self::assertSame('https://example.com/img.png', $classData['programLogo']['sourceUri']['uri']);

        self::assertArrayHasKey('wideProgramLogo', $classData);
        self::assertSame('https://example.com/wide-logo.png', $classData['wideProgramLogo']['sourceUri']['uri']);

        self::assertArrayHasKey('heroImage', $classData);
        self::assertSame('https://example.com/hero.png', $classData['heroImage']['sourceUri']['uri']);

        self::assertArrayHasKey('callbackOptions', $classData);
        self::assertSame('https://example.com/callback', $classData['callbackOptions']['url']);

        self::assertArrayHasKey('securityAnimation', $classData);
        self::assertSame('FOIL_SHIMMER', $classData['securityAnimation']['animationType']);

        self::assertCount(1, $classData['messages']);
        self::assertCount(1, $classData['imageModulesData']);
        self::assertCount(1, $classData['textModulesData']);
        self::assertArrayHasKey('linksModuleData', $classData);

        self::assertArrayHasKey('homepageUri', $classData);
        self::assertSame('https://example.com/home', $classData['homepageUri']['uri']);
        self::assertSame('Homepage', $classData['homepageUri']['description']);

        self::assertArrayHasKey('appLinkData', $classData);
        self::assertSame('com.example.app', $classData['appLinkData']['androidAppLinkInfo']['appTarget']['packageName']);

        $objectData = $this->serializer->normalize($object);

        self::assertGoogleConformsTo('LoyaltyObject', $objectData);

        self::assertSame('loyalty-object-001', $objectData['id']);
        self::assertSame('loyalty-class-001', $objectData['classId']);
        self::assertSame('ACTIVE', $objectData['state']);
        self::assertSame('Jane Doe', $objectData['accountName']);
        self::assertSame('ACCT-12345', $objectData['accountId']);
        self::assertArrayNotHasKey('hexBackgroundColor', $objectData);
        self::assertSame('loyalty-redeem-123', $objectData['smartTapRedemptionValue']);
        self::assertFalse($objectData['disableExpirationNotification']);
        self::assertSame(['offer-1', 'offer-2'], $objectData['linkedOfferIds']);
        self::assertSame(['linked-1'], $objectData['linkedObjectIds']);

        self::assertArrayHasKey('loyaltyPoints', $objectData);
        self::assertSame('Points', $objectData['loyaltyPoints']['label']);
        self::assertSame(500, $objectData['loyaltyPoints']['balance']['int']);
        self::assertArrayHasKey('localizedLabel', $objectData['loyaltyPoints']);
        self::assertSame('Points', $objectData['loyaltyPoints']['localizedLabel']['defaultValue']['value']);

        self::assertArrayHasKey('secondaryLoyaltyPoints', $objectData);
        self::assertSame('Tier Points', $objectData['secondaryLoyaltyPoints']['label']);
        self::assertSame(50, $objectData['secondaryLoyaltyPoints']['balance']['int']);

        self::assertArrayHasKey('barcode', $objectData);
        self::assertSame('QR_CODE', $objectData['barcode']['type']);
        self::assertSame('LOYALTY123', $objectData['barcode']['value']);
        self::assertSame('UTF_8', $objectData['barcode']['renderEncoding']);

        self::assertArrayHasKey('validTimeInterval', $objectData);
        self::assertSame('2025-01-01T00:00:00Z', $objectData['validTimeInterval']['start']['date']);
        self::assertSame('2025-12-31T23:59:59Z', $objectData['validTimeInterval']['end']['date']);

        self::assertCount(1, $objectData['messages']);
        self::assertCount(1, $objectData['imageModulesData']);
        self::assertCount(1, $objectData['textModulesData']);
        self::assertArrayHasKey('linksModuleData', $objectData);
        self::assertArrayHasKey('appLinkData', $objectData);

        self::assertArrayHasKey('rotatingBarcode', $objectData);
        self::assertSame('QR_CODE', $objectData['rotatingBarcode']['type']);
        self::assertSame('LOYALTY_{0}', $objectData['rotatingBarcode']['valuePattern']);

        self::assertArrayHasKey('heroImage', $objectData);
        self::assertSame('https://example.com/hero.png', $objectData['heroImage']['sourceUri']['uri']);

        self::assertArrayHasKey('groupingInfo', $objectData);
        self::assertSame('loyalty-group', $objectData['groupingInfo']['groupingId']);
        self::assertSame(2, $objectData['groupingInfo']['sortIndex']);

        self::assertArrayHasKey('passConstraints', $objectData);
        self::assertSame('ELIGIBLE', $objectData['passConstraints']['screenshotEligibility']);
        self::assertSame(['BLOCK_PAYMENT'], $objectData['passConstraints']['nfcConstraint']);
    }

    public function testLoyaltyRewardsTiersAndAccountLabels(): void
    {
        $class = new LoyaltyClass(
            id: 'loyalty-class-tiers',
            issuerName: 'Coffee Rewards Inc.',
            reviewStatus: ReviewStatusEnum::APPROVED,
            accountIdLabel: 'Member ID',
            accountNameLabel: 'Member Name',
            localizedAccountIdLabel: new LocalizedString(new TranslatedString('fr', 'N° membre')),
            localizedAccountNameLabel: new LocalizedString(new TranslatedString('fr', 'Nom')),
            rewardsTier: 'Gold',
            rewardsTierLabel: 'Tier',
            localizedRewardsTier: new LocalizedString(new TranslatedString('fr', 'Or')),
            localizedRewardsTierLabel: new LocalizedString(new TranslatedString('fr', 'Niveau')),
            secondaryRewardsTier: 'Platinum',
            secondaryRewardsTierLabel: 'Partner tier',
            localizedSecondaryRewardsTier: new LocalizedString(new TranslatedString('fr', 'Platine')),
            localizedSecondaryRewardsTierLabel: new LocalizedString(new TranslatedString('fr', 'Niveau partenaire')),
            discoverableProgram: new DiscoverableProgram(
                merchantSignupInfo: new DiscoverableProgramMerchantSignupInfo(new Uri('https://example.com/signup'), [SharedDataTypeEnum::FIRST_NAME, SharedDataTypeEnum::EMAIL]),
                merchantSigninInfo: new DiscoverableProgramMerchantSigninInfo(new Uri('https://example.com/signin')),
                state: DiscoverableProgramStateEnum::LIVE,
            ),
            classTemplateInfo: new ClassTemplateInfo(),
        );

        $data = $this->serializer->normalize($class);

        self::assertSame('Member ID', $data['accountIdLabel']);
        self::assertSame('Member Name', $data['accountNameLabel']);
        self::assertSame('N° membre', $data['localizedAccountIdLabel']['defaultValue']['value']);
        self::assertSame('Nom', $data['localizedAccountNameLabel']['defaultValue']['value']);
        self::assertSame('Gold', $data['rewardsTier']);
        self::assertSame('Tier', $data['rewardsTierLabel']);
        self::assertSame(['defaultValue' => ['language' => 'fr', 'value' => 'Or']], $data['localizedRewardsTier']);
        self::assertSame('Niveau', $data['localizedRewardsTierLabel']['defaultValue']['value']);
        self::assertSame('Platinum', $data['secondaryRewardsTier']);
        self::assertSame('Partner tier', $data['secondaryRewardsTierLabel']);
        self::assertSame('Platine', $data['localizedSecondaryRewardsTier']['defaultValue']['value']);
        self::assertSame('Niveau partenaire', $data['localizedSecondaryRewardsTierLabel']['defaultValue']['value']);
        self::assertSame([
            'merchantSignupInfo' => [
                'signupWebsite' => ['uri' => 'https://example.com/signup'],
                'signupSharedDatas' => ['FIRST_NAME', 'EMAIL'],
            ],
            'merchantSigninInfo' => ['signinWebsite' => ['uri' => 'https://example.com/signin']],
            'state' => 'LIVE',
        ], $data['discoverableProgram']);
        self::assertEquals(new \ArrayObject(), $data['classTemplateInfo'], 'an empty object, {} in JSON');
    }
}
