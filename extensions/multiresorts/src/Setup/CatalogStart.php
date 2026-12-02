<?php

namespace DevCarl\Extensions\Multiresorts\Setup;

/**
 * The card of the dashboard that starts the catalogue of a site: while it has
 * no property, the first one to create, or the demo catalogue to install to
 * try the extension (only into an empty catalogue, and never on the public
 * demo); while its properties wait to be published, the publication that
 * brings the booking pages out (WaitingContent).
 */
final class CatalogStart
{
    public const EMPTY = 'empty';
    public const UNPUBLISHED = 'unpublished';

    /**
     * @param bool $canAdd Whether the user may create properties.
     * @param int $hotels Properties of the site, in any state (the demo catalogue goes into a catalogue without any).
     * @param int $published Properties published.
     * @param bool $waiting Whether pages or widgets of the extension wait for the first one.
     * @return string|null EMPTY, UNPUBLISHED, or null when the card has nothing to say.
     */
    public static function state(bool $canAdd, int $hotels, int $published, bool $waiting): ?string
    {
        if (!$canAdd) {
            return null;
        }
        if ($hotels === 0) {
            return self::EMPTY;
        }

        return $published === 0 && $waiting ? self::UNPUBLISHED : null;
    }

    /**
     * Whether the card offers the demo catalogue: to the administrators of a
     * site without property nor destination (DemoCatalog::installNow()), not
     * on the public demo.
     */
    public static function offersDemo(bool $administrator, int $hotels, int $destinations, bool $publicDemo): bool
    {
        return $administrator && $hotels === 0 && $destinations === 0 && !$publicDemo;
    }
}
