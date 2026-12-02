<?php

namespace DevCarl\Models;

/**
 * Content resolved by an extension under a page, at /{lang}/{page-alias}/{item-alias}.
 *
 * The resolver declared by the route of the page's article model builds the
 * item and returns it only when it is published in the current language.
 * Subclasses set TYPE, which names their media folder (public/medias/{TYPE}/).
 */
abstract class ContentItem extends Content
{
    public const TYPE = '';

    public $alias = '';
    public $name = '';
    public $title = '';
    public $subtitle = '';
    public $title_tag = '';
    public $descr = '';
    public $text = '';
    public $robots = '';
    public $add_date = 0;
    public $edit_date = 0;
    /** @var string Local URL, set by the router from the page path when left empty. */
    public $path = '';

    public function getContentType(): string
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,63}$/', static::TYPE)) {
            throw new \LogicException(static::class . ' must define a valid TYPE constant.');
        }

        return static::TYPE;
    }

    /**
     * Aliases of the published translations, used for the hreflang links.
     *
     * @return array<int,string> Language id => alias.
     */
    public function getTranslatedAliases(): array
    {
        return [];
    }
}
