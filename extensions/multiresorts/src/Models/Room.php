<?php

namespace DevCarl\Extensions\Multiresorts\Models;

use DevCarl\Models\Content;

/**
 * Room type of a hotel. Its images are the medias of the room module.
 */
final class Room extends Content
{
    public $title = '';
    public $subtitle = '';
    public $alias = '';
    public $descr = '';
    /** @var string Rich text, sanitized before display. */
    public $text = '';
    public $maxAdults = 0;
    public $maxChildren = 0;
    public $maxPeople = 0;
    public $minPeople = 1;
    /** @var int Number of identical rooms. */
    public $stock = 0;
    /** @var float Price per night displayed before a search. */
    public $price = 0.0;
    /** @var int|null Size in square metres. */
    public $size;
    /** @var Facility[] */
    public $facilities = [];
    /** Hotel of the room, in the lists across hotels (CatalogRepository::listRooms()). */
    public $hotelId = 0;
    public $hotelTitle = '';
    /** @var string Hotel page, at the room, in the lists across hotels. */
    public $path = '';

    public function getContentType(): string
    {
        return 'room';
    }
}
