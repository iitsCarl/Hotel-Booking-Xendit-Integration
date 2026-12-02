<?php

namespace DevCarl\Extensions\Multiresorts\Admin;

use PDO;

/**
 * The administration of Panda Resort, which sells one property: the forms and the lists of the modules, read from
 * their config.xml, lose what chooses or shows a property, and what belongs to several of them. Their items belong
 * to the property, whatever a form sends (PropertyForm, PropertyList).
 */
final class SingleProperty
{
    /** Fields that point to properties: one (a room, an offer…) or several (a tax, an activity). */
    public const FIELDS = ['id_hotel', 'hotels'];

    /**
     * What the form of the property loses: its destination and themes (filters of the lists of several
     * properties), and the settings that would replace those of the site, since the site is the property.
     */
    public const PROPERTY_FORM_FIELDS = ['id_destination', 'tags', 'availability_requests', 'online_cancellation', 'reviews', 'standard_cancellation'];

    /** What the list of the properties loses. */
    public const PROPERTY_LIST_COLUMNS = ['id_destination', 'users'];

    /** The property: the first one outside the trash, 0 while there is none. */
    public static function id(PDO $db): int
    {
        $trash = '';
        if (class_exists(\DevCarl\Common\Utils\DbUtils::class)) {
            $exclusion = \DevCarl\Common\Utils\DbUtils::dbTrashExclusion($db, 'hotel', 'pm_hotel');
            $trash = $exclusion !== '' ? ' WHERE ' . $exclusion : '';
        }
        $id = $db->query('SELECT MIN(id) FROM pm_hotel' . $trash);

        return $id === false ? 0 : (int) $id->fetchColumn();
    }

    /**
     * The fields of a form: those pointing to properties become hidden (PropertyForm gives them the property), and
     * the form of the property loses those of several properties.
     */
    public static function adaptForm(\DOMDocument $dom, string $module): void
    {
        $form = $dom->getElementsByTagName('form')->item(0);
        if (!$form instanceof \DOMElement) {
            return;
        }
        foreach (self::elements($form, 'field') as $field) {
            $name = $field->getAttribute('name');
            if (in_array($name, self::FIELDS, true)) {
                $field->setAttribute('type', 'hidden');
                $field->setAttribute('required', '0');
            } elseif ($module === 'hotel' && in_array($name, self::PROPERTY_FORM_FIELDS, true)) {
                $field->parentNode->removeChild($field);
            }
        }
    }

    /** The filters and columns of a list: none chooses or shows the property. */
    public static function adaptList(\DOMDocument $dom, string $module): void
    {
        $list = $dom->getElementsByTagName('list')->item(0);
        if (!$list instanceof \DOMElement) {
            return;
        }
        $removed = $module === 'hotel' ? array_merge(self::FIELDS, self::PROPERTY_LIST_COLUMNS) : self::FIELDS;
        foreach (['filter', 'col'] as $tag) {
            foreach (self::elements($list, $tag) as $element) {
                if (in_array($element->getAttribute('name'), $removed, true)) {
                    $element->parentNode->removeChild($element);
                }
            }
        }
    }

    /**
     * What a form posts for the fields pointing to properties, set to the property: an item of Panda Resort always
     * belongs to it. The inputs are named "{module}_{field}_{language}[{row}]".
     */
    public static function postedToProperty(array $post, string $module, int $property): array
    {
        if ($property <= 0) {
            return $post;
        }
        foreach ($post as $name => $value) {
            if (is_string($name) && preg_match('/^' . preg_quote($module, '/') . '_(' . implode('|', self::FIELDS) . ')_\d+$/', $name) === 1) {
                $post[$name] = is_array($value) ? array_fill_keys(array_keys($value), (string) $property) : (string) $property;
            }
        }

        return $post;
    }

    /** @return \DOMElement[] the elements of a tag under a node, as a list that survives their removal */
    private static function elements(\DOMElement $parent, string $tag): array
    {
        return iterator_to_array($parent->getElementsByTagName($tag), false);
    }
}
