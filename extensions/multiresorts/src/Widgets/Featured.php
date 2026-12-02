<?php

namespace DevCarl\Extensions\Multiresorts\Widgets;

/**
 * Items of a featured block of the home page: those marked "Home" in the
 * administration, in the order of their list, or else the first ones of the
 * list, so that a block placed on a page is never empty.
 */
final class Featured
{
    /** Items shown when none is marked. */
    public const FALLBACK = 6;
    /** Items shown at most. */
    public const MAX = 12;

    /**
     * @param object[] $items Published items with an id, in the order of their list.
     * @param int[] $marked Ids of the items marked for the home page.
     * @return object[]
     */
    public static function pick(array $items, array $marked, int $fallback = self::FALLBACK, int $max = self::MAX): array
    {
        $marked = array_flip(array_map('intval', $marked));
        $picked = array_values(array_filter($items, static function ($item) use ($marked): bool {
            return isset($marked[(int) $item->id]);
        }));

        return $picked !== [] ? array_slice($picked, 0, $max) : array_slice(array_values($items), 0, $fallback);
    }
}
