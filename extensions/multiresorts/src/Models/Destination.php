<?php

namespace DevCarl\Extensions\Multiresorts\Models;

use DevCarl\Models\ContentItem;

/**
 * Destination displayed at /{lang}/{destinations-page}/{destination-alias}.
 */
final class Destination extends ContentItem
{
    public const TYPE = 'destination';

    /** @var float|null */
    public $lat;
    /** @var float|null */
    public $lng;
    /** @var Hotel[] */
    public $hotels = [];
    /** @var string Address of a YouTube or Vimeo video (see VideoEmbed). */
    public $video = '';
    /** @var array<int,string> Language id => alias. */
    public $translatedAliases = [];

    public function getTranslatedAliases(): array
    {
        return $this->translatedAliases;
    }
}
