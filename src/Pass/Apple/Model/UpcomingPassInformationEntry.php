<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Pass\Apple\Model;

use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassDateInformation;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassImages;
use Jolicode\WalletKit\Pass\Apple\Model\UpcomingPassInformation\UpcomingPassUrls;

/**
 * An entry of the `upcomingPassInformation` array (iOS 26+).
 *
 * @phpstan-import-type UpcomingPassInformationEntryTypeValue from UpcomingPassInformationEntryTypeEnum
 * @phpstan-import-type SemanticTagsType from SemanticTags
 * @phpstan-import-type FieldType from Field
 * @phpstan-import-type UpcomingPassDateInformationType from UpcomingPassDateInformation
 * @phpstan-import-type UpcomingPassUrlsType from UpcomingPassUrls
 * @phpstan-import-type UpcomingPassImagesType from UpcomingPassImages
 *
 * @phpstan-type UpcomingPassInformationEntryType array{
 *     identifier: string,
 *     name: string,
 *     type: UpcomingPassInformationEntryTypeValue,
 *     isActive?: bool,
 *     dateInformation?: UpcomingPassDateInformationType,
 *     semantics?: SemanticTagsType,
 *     URLs?: UpcomingPassUrlsType,
 *     images?: UpcomingPassImagesType,
 *     backFields?: list<FieldType>,
 *     additionalInfoFields?: list<FieldType>,
 *     auxiliaryStoreIdentifiers?: list<int>,
 * }
 */
class UpcomingPassInformationEntry
{
    /**
     * @param Field[]        $backFields
     * @param Field[]        $additionalInfoFields
     * @param list<int>|null $auxiliaryStoreIdentifiers
     */
    public function __construct(
        public string $identifier,
        public string $name,
        public UpcomingPassInformationEntryTypeEnum $type = UpcomingPassInformationEntryTypeEnum::EVENT,
        public ?bool $isActive = null,
        public ?UpcomingPassDateInformation $dateInformation = null,
        public ?SemanticTags $semantics = null,
        public ?UpcomingPassUrls $urls = null,
        public ?UpcomingPassImages $images = null,
        public array $backFields = [],
        public array $additionalInfoFields = [],
        public ?array $auxiliaryStoreIdentifiers = null,
    ) {
    }
}
