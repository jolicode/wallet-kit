<?php

declare(strict_types=1);

namespace Jolicode\WalletKit\Builder\EventTicket;

use Jolicode\WalletKit\Builder\AbstractWalletBuilder;
use Jolicode\WalletKit\Builder\BuiltWalletPass;
use Jolicode\WalletKit\Builder\GoogleVerticalEnum;
use Jolicode\WalletKit\Builder\GoogleWalletPair;
use Jolicode\WalletKit\Builder\Internal\LocalizedStringHelper;
use Jolicode\WalletKit\Builder\WalletPlatformContext;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventDateTime;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketClass;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventTicketObject;
use Jolicode\WalletKit\Pass\Android\Model\EventTicket\EventVenue;
use Jolicode\WalletKit\Pass\Apple\Model\DateStyleEnum;
use Jolicode\WalletKit\Pass\Apple\Model\Field;
use Jolicode\WalletKit\Pass\Apple\Model\PassStructure;
use Jolicode\WalletKit\Pass\Apple\Model\PassTypeEnum;
use Jolicode\WalletKit\Pass\Apple\Model\RelevantDate;
use Jolicode\WalletKit\Pass\Apple\Model\SemanticTags;
use Jolicode\WalletKit\Pass\Samsung\Model\EventTicket\EventTicketAttributes;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardSubTypeEnum;
use Jolicode\WalletKit\Pass\Samsung\Model\Shared\CardTypeEnum;

final class EventTicketWalletBuilder extends AbstractWalletBuilder
{
    private ?string $ticketHolderName = null;

    private ?string $ticketNumber = null;

    private ?string $venueName = null;

    private ?string $venueAddress = null;

    private ?\DateTimeImmutable $eventStart = null;

    private ?\DateTimeImmutable $eventEnd = null;

    private ?\DateTimeImmutable $doorsOpen = null;

    public function __construct(
        WalletPlatformContext $context,
        private readonly string $eventName,
    ) {
        parent::__construct($context);
    }

    public function withTicketHolderName(?string $name): self
    {
        $this->ticketHolderName = $name;

        return $this;
    }

    public function withTicketNumber(?string $number): self
    {
        $this->ticketNumber = $number;

        return $this;
    }

    public function withVenue(?string $name, ?string $address = null): self
    {
        $this->venueName = $name;
        $this->venueAddress = $address;

        return $this;
    }

    /**
     * Event schedule. Dates keep their offset in the Google and Apple payloads (Apple relevant dates and semantic tags)
     * and are converted to epoch milliseconds for Samsung.
     */
    public function withEventDateTime(?\DateTimeInterface $start, ?\DateTimeInterface $end = null, ?\DateTimeInterface $doorsOpen = null): self
    {
        $this->eventStart = null !== $start ? \DateTimeImmutable::createFromInterface($start) : null;
        $this->eventEnd = null !== $end ? \DateTimeImmutable::createFromInterface($end) : null;
        $this->doorsOpen = null !== $doorsOpen ? \DateTimeImmutable::createFromInterface($doorsOpen) : null;

        return $this;
    }

    public function build(): BuiltWalletPass
    {
        $secondaryFields = [];
        if (null !== $this->ticketHolderName && '' !== $this->ticketHolderName) {
            $secondaryFields[] = new Field(key: 'holder', value: $this->ticketHolderName, label: 'Holder');
        }
        if (null !== $this->ticketNumber && '' !== $this->ticketNumber) {
            $secondaryFields[] = new Field(key: 'ticket', value: $this->ticketNumber, label: 'Ticket');
        }

        $auxiliaryFields = [];
        if (null !== $this->venueName && '' !== $this->venueName) {
            $auxiliaryFields[] = new Field(key: 'venue', value: $this->venueName, label: 'Venue');
        }
        if (null !== $this->eventStart) {
            $auxiliaryFields[] = new Field(key: 'date', value: $this->eventStart->format(\DateTimeInterface::ATOM), label: 'Date', dateStyle: DateStyleEnum::MEDIUM, timeStyle: DateStyleEnum::SHORT);
        }

        $backFields = [];
        if (null !== $this->doorsOpen) {
            $backFields[] = new Field(key: 'doors', value: $this->doorsOpen->format(\DateTimeInterface::ATOM), label: 'Doors open', dateStyle: DateStyleEnum::MEDIUM, timeStyle: DateStyleEnum::SHORT);
        }
        if (null !== $this->venueAddress && '' !== $this->venueAddress) {
            $backFields[] = new Field(key: 'venue-address', value: $this->venueAddress, label: 'Address');
        }

        $structure = new PassStructure(
            primaryFields: [
                new Field(key: 'event', value: $this->eventName, label: 'Event'),
            ],
            secondaryFields: $secondaryFields,
            auxiliaryFields: $auxiliaryFields,
            backFields: $backFields,
        );

        $applePass = $this->context->hasApple()
            ? $this->createApplePass(PassTypeEnum::EVENT_TICKET, $structure, $this->appleSemantics(), $this->appleRelevantDates())
            : null;

        $googlePair = null;
        if ($this->context->hasGoogle()) {
            $g = $this->context->google;

            $eventClass = new EventTicketClass(
                id: $g->classId,
                issuerName: $this->context->googleIssuerName(),
                eventName: LocalizedStringHelper::en($this->eventName),
                reviewStatus: $this->resolvedGoogleReviewStatus(),
                venue: $this->googleVenue(),
                dateTime: $this->googleDateTime(),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
            );

            $eventObject = new EventTicketObject(
                id: $g->objectId,
                classId: $g->classId,
                state: $this->resolvedGoogleObjectState(),
                ticketHolderName: $this->ticketHolderName,
                ticketNumber: $this->ticketNumber,
                barcode: $this->primaryGoogleBarcode(),
                hexBackgroundColor: $this->resolvedBackgroundColor(),
                validTimeInterval: $this->common->validTimeInterval,
                linksModuleData: $this->common->linksModuleData,
                appLinkData: $this->common->appLinkData,
                groupingInfo: $this->resolvedGoogleGrouping(),
            );

            $googlePair = $this->finishGooglePair(new GoogleWalletPair(GoogleVerticalEnum::EVENT_TICKET, $eventClass, $eventObject));
        }

        $samsungCard = null;
        if ($this->context->hasSamsung()) {
            $s = $this->samsungContext();
            $attributes = new EventTicketAttributes(
                title: $this->eventName,
                providerName: $this->resolvedSamsungProviderName(),
                issueDate: (int) (microtime(true) * 1000),
                reservationNumber: $this->ticketNumber ?? '',
                // 0 means "unknown": rejected by validateSamsungAttributes() unless mutateSamsung() sets it.
                startDate: self::epochMillis($this->eventStart) ?? $this->validityStartMillis() ?? 0,
                noticeDesc: $this->resolvedSamsungNotice() ?? '',
                appLinkLogo: $s->appLinkLogo ?? '',
                appLinkName: $s->appLinkName ?? '',
                appLinkData: $s->appLinkData ?? '',
                mainImg: $this->resolvedSamsungMainImage(),
                logoImage: $this->resolvedSamsungLogo(),
                endDate: self::epochMillis($this->eventEnd) ?? $this->validityEndMillis(),
                holderName: $this->ticketHolderName,
                barcode: $this->primarySamsungBarcode(),
                bgColor: $this->resolvedBackgroundColor(),
                fontColor: $this->resolvedSamsungFontColor(),
            );
            $samsungCard = $this->createSamsungCard(CardTypeEnum::TICKET, CardSubTypeEnum::PERFORMANCES, $attributes);
        }

        return new BuiltWalletPass($applePass, $googlePair, $samsungCard);
    }

    private function appleSemantics(): SemanticTags
    {
        return new SemanticTags(
            eventName: $this->eventName,
            eventStartDate: $this->eventStart?->format(\DateTimeInterface::ATOM),
            eventEndDate: $this->eventEnd?->format(\DateTimeInterface::ATOM),
            venueName: self::nonEmpty($this->venueName),
            attendeeName: self::nonEmpty($this->ticketHolderName),
            venueDoorsOpenDate: $this->doorsOpen?->format(\DateTimeInterface::ATOM),
        );
    }

    /**
     * From doors open (or the start) to the end of the event, or the start alone.
     *
     * @return list<RelevantDate>
     */
    private function appleRelevantDates(): array
    {
        $start = $this->doorsOpen ?? $this->eventStart;
        if (null === $start) {
            return [];
        }
        if (null !== $this->eventEnd && $this->eventEnd > $start) {
            return [RelevantDate::between($start->format(\DateTimeInterface::ATOM), $this->eventEnd->format(\DateTimeInterface::ATOM))];
        }

        return [RelevantDate::at($start->format(\DateTimeInterface::ATOM))];
    }

    private function googleVenue(): ?EventVenue
    {
        if (null === $this->venueName && null === $this->venueAddress) {
            return null;
        }

        return new EventVenue(
            name: null !== $this->venueName ? LocalizedStringHelper::en($this->venueName) : null,
            address: null !== $this->venueAddress ? LocalizedStringHelper::en($this->venueAddress) : null,
        );
    }

    private function googleDateTime(): ?EventDateTime
    {
        if (null === $this->eventStart && null === $this->eventEnd && null === $this->doorsOpen) {
            return null;
        }

        return new EventDateTime(
            start: $this->eventStart?->format(\DateTimeInterface::ATOM),
            end: $this->eventEnd?->format(\DateTimeInterface::ATOM),
            doorsOpen: $this->doorsOpen?->format(\DateTimeInterface::ATOM),
        );
    }

    protected function validateSamsungAttributes(object $attributes): void
    {
        self::requireSamsungFields($attributes, ['providerName', 'title', 'mainImg', 'logoImage', 'issueDate', 'reservationNumber', 'startDate', 'noticeDesc', 'appLinkLogo', 'appLinkName', 'appLinkData']);
    }
}
