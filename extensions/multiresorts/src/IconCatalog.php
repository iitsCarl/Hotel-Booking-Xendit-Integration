<?php

namespace DevCarl\Extensions\Multiresorts;

/**
 * Icons offered for the facilities of hotels and rooms, by group (text
 * MR_ICON_GROUP_{group} of the administration). The extension ships them
 * (public/css/icons.css), so they show whatever the icons of the theme.
 * Generated with public/fonts/multiresorts-icons.woff2.
 */
final class IconCatalog
{
    public const FACILITIES = [
        'SERVICES' => [
            'check', 'bell-concierge', 'wifi', 'square-parking', 'car', 'charging-station',
            'plane-departure', 'taxi', 'elevator', 'wheelchair', 'baby', 'baby-carriage', 'children', 'paw',
            'dog', 'ban', 'ban-smoking', 'smoking', 'suitcase-rolling', 'key', 'vault', 'shirt',
            'clothes-hanger', 'washing-machine', 'broom', 'clock', 'globe', 'language', 'credit-card',
            'money-bill-wave', 'print', 'briefcase', 'handshake', 'shield-halved', 'kit-medical'
        ],
        'FOOD' => [
            'utensils', 'mug-hot', 'mug-saucer', 'croissant', 'champagne-glasses', 'martini-glass',
            'wine-glass', 'beer-mug', 'bowl-food', 'burger', 'pizza-slice', 'fish', 'ice-cream',
            'cake-candles', 'kitchen-set', 'fire-burner', 'microwave', 'refrigerator', 'coffee-pot'
        ],
        'ROOM' => [
            'bed', 'couch', 'bath', 'shower', 'toilet', 'sink', 'soap', 'hair-dryer', 'tv', 'satellite-dish',
            'radio', 'speaker', 'compact-disc', 'phone', 'snowflake', 'fan', 'temperature-half', 'fireplace',
            'door-open', 'door-closed', 'window-frame', 'lamp', 'plug', 'laptop', 'volume-xmark',
            'ruler-combined', 'house', 'building', 'hotel', 'tree-city', 'mountain-city', 'binoculars'
        ],
        'LEISURE' => [
            'water-ladder', 'person-swimming', 'hot-tub-person', 'spa', 'dumbbell', 'person-running',
            'bicycle', 'person-hiking', 'golf-ball-tee', 'volleyball', 'table-tennis-paddle-ball', 'futbol',
            'basketball', 'person-skiing', 'sailboat', 'ship', 'umbrella-beach', 'sun', 'tree-palm', 'tree',
            'mountain', 'water', 'music', 'guitar', 'gamepad', 'dice', 'chess', 'book', 'film',
            'masks-theater', 'camera', 'horse', 'fish-fins', 'mask-snorkel', 'campfire', 'tent'
        ]
    ];

    /**
     * @return string[]
     */
    public static function facilityIcons(): array
    {
        return array_merge(...array_values(self::FACILITIES));
    }

    public static function isFacilityIcon(string $icon): bool
    {
        return in_array($icon, self::facilityIcons(), true);
    }
}
