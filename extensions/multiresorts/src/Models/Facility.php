<?php

namespace DevCarl\Extensions\Multiresorts\Models;

final class Facility
{
    /** @var int */
    public $id;
    /** @var string */
    public $name;
    /** @var string Icon name (Font Awesome name drawn with Phosphor), e.g. "wifi". */
    public $icon;

    public function __construct(int $id, string $name, string $icon)
    {
        $this->id = $id;
        $this->name = $name;
        $this->icon = $icon;
    }
}
