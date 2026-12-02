<?php

namespace DevCarl\Common\Services;

use DevCarl\Common\Utils\HtmlUtils;

/**
 * What the visitors read while an extension waits for its update: its new
 * files are there, its database not yet, and it is not loaded until an
 * administrator applies the update. Its pages are away for a few minutes,
 * not gone: they answer 503 with this message instead of the 404 page.
 */
final class SiteUpdateNotice
{
    /** Seconds after which a browser, a search engine or a platform may ask again. */
    public const RETRY_AFTER = 300;

    /** Title and text by language, English for the others. */
    private const MESSAGES = [
        'en' => ['We are updating our website', 'Please come back in a few minutes.'],
        'fr' => ['Nous mettons notre site à jour', 'Revenez dans quelques minutes.'],
        'es' => ['Estamos actualizando nuestro sitio web', 'Vuelva dentro de unos minutos.'],
        'de' => ['Wir aktualisieren unsere Website', 'Bitte kommen Sie in ein paar Minuten wieder.'],
        'it' => ['Stiamo aggiornando il nostro sito', 'Torni tra qualche minuto.'],
        'nl' => ['We werken onze website bij', 'Kom over een paar minuten terug.'],
        'pt' => ['Estamos a atualizar o nosso site', 'Volte dentro de alguns minutos.'],
        'ru' => ['Мы обновляем наш сайт', 'Пожалуйста, зайдите через несколько минут.'],
        'tr' => ['Web sitemizi güncelliyoruz', 'Lütfen birkaç dakika sonra tekrar gelin.'],
        'ar' => ['نقوم بتحديث موقعنا', 'يُرجى العودة بعد بضع دقائق.']
    ];

    /**
     * @param string $language Tag or locale of the page ("fr", "fr_FR", "ar-SA").
     * @return string The message, as rich text for the maintenance page of the theme.
     */
    public static function html(string $language): string
    {
        $tag = strtolower(substr(trim($language), 0, 2));
        [$title, $text] = self::MESSAGES[$tag] ?? self::MESSAGES['en'];

        return '<h1>' . HtmlUtils::escape($title) . '</h1><p>' . HtmlUtils::escape($text) . '</p>';
    }
}
