<?php

namespace DevCarl\Extensions\Multiresorts\Models;

use DevCarl\Models\ContentItem;

/**
 * Hotel displayed at /{lang}/{hotels-page}/{hotel-alias}, and the property of Panda Resort at /{lang}/{rooms-page}.
 */
final class Hotel extends ContentItem
{
    public const TYPE = 'hotel';

    /** @var int Star rating, 0 when not rated. */
    public $stars = 0;
    public $address = '';
    /** @var float|null */
    public $lat;
    /** @var float|null */
    public $lng;
    public $email = '';
    public $phone = '';
    public $web = '';
    public $checkIn = '';
    public $checkOut = '';
    /** @var string instant or request (BookingStatus::MODE_*). */
    public $bookingMode = 'instant';
    /** @var bool Whether guests can ask the hotel for a stay it cannot sell: its setting, else that of the site. */
    public $availabilityRequests = true;
    /** @var bool Whether guests may cancel their booking online: its setting, else that of the site. */
    public $onlineCancellation = true;
    /** @var bool Whether guests review their stays and the page shows the reviews: its setting, else that of the site. */
    public $reviews = true;
    /** @var array{count:int,average:float,distribution:array<int,int>}|null Published reviews (ReviewRules::summary()), null without. */
    public $rating;
    /** @var string Owners of the hotel (user ids, comma-separated), copied to its bookings. */
    public $owners = '';
    /** @var int|null */
    public $destinationId;
    /** @var Destination|null */
    public $destination;
    /** @var float Lowest "price from" of the rooms, 0 when unknown. */
    public $minPrice = 0.0;
    /** @var string Address of a YouTube or Vimeo video (see VideoEmbed). */
    public $video = '';
    /** @var array<int,string> Themes (tags of DevCarl CMS): id => name. */
    public $tags = [];
    /** @var Facility[] */
    public $facilities = [];
    /** @var Room[] */
    public $rooms = [];
    /** @var array<int,string> Language id => alias. */
    public $translatedAliases = [];
    /** @var string Alias of the room an address asked for: Panda Resort 8 had a page per room, under the Rooms page. */
    public $requestedRoom = '';

    public function getTranslatedAliases(): array
    {
        return $this->translatedAliases;
    }
}
