<?php

namespace DevCarl\Extensions\Multiresorts\Models;

use DevCarl\Extensions\Multiresorts\Pricing\Activity;
use DevCarl\Models\ContentItem;

/**
 * Activity displayed at /{lang}/{activities-page}/{activity-alias}. Its
 * prices and sessions are those of the booking ($activity); its photos are
 * the medias of the hotel_activity module.
 */
final class HotelActivity extends ContentItem
{
    public const TYPE = 'hotel_activity';

    /** @var Activity */
    public $activity;
    public $meetingPoint = '';
    /** @var float|null */
    public $lat;
    /** @var float|null */
    public $lng;
    /** @var array<int,array{id:int,title:string,path:string}> Hotels offering it, in their order; empty for every hotel. */
    public $hotels = [];
    /** @var array<int,string> Language id => alias. */
    public $translatedAliases = [];

    public function getTranslatedAliases(): array
    {
        return $this->translatedAliases;
    }
}
