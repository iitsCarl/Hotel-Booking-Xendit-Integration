<?php

namespace DevCarl\Services;

use DevCarl\Models\Widget;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\DbUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Core\Services\AssetsManager;
use PDO;

class WidgetService
{
    protected $pms_db;
    protected $siteContext;
    private $widgetCatalog;

    public function __construct($db, $siteContext)
    {
        $this->pms_db = $db;
        $this->siteContext = $siteContext;
        $this->widgetCatalog = new WidgetCatalog();
    }

    public function loadWidgets($pageId, $lang)
    {
        $trashExclusion = DbUtils::dbTrashExclusion($this->pms_db, 'widget', 'pm_widget');
        $stmt = $this->pms_db->prepare(
            'SELECT id, lang, title, subtitle, showtitle, pos, allpages, pages,
                    type, class, content, checked, `rank`
             FROM pm_widget
             WHERE (allpages = 1 OR FIND_IN_SET(:page_id, pages))
               AND lang = :lang
               AND checked = 1'
             . ($trashExclusion !== '' ? ' AND ' . $trashExclusion : '') . '
             ORDER BY `rank`, id'
        );
        if (!$stmt->execute([':page_id' => (int) $pageId, ':lang' => (int) $lang])) {
            return [];
        }

        $widgetsById = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['content'] = HtmlUtils::sanitizeRichText($row['content'] ?? '');
            $widget = new Widget($this->pms_db, $this->siteContext);
            $widget->populateProperties($row);
            $widget->images = [];
            $widget->files = [];
            $this->registerWidgetAssets($widget->type);
            $widgetsById[(int) $widget->id] = $widget;
        }

        if ($widgetsById) {
            $this->attachFiles($widgetsById, (int) $lang);
        }

        $widgets = [];
        foreach ($widgetsById as $widget) {
            $position = HtmlUtils::classNames($widget->pos);
            if ($position !== '') {
                $widgets[$position][] = $widget;
            }
        }

        return $widgets;
    }

    public function renderWidgets(array $widgets, $position)
    {
        $position = HtmlUtils::classNames($position);
        if ($position === '' || empty($widgets[$position])) {
            return;
        }

        // A slot whose widgets have nothing to show leaves no empty box in the page.
        $output = '';
        foreach ($widgets[$position] as $widget) {
            $output .= $this->renderWidget($widget);
        }
        if ($output === '') {
            return;
        }
        echo '<div class="widget-' . HtmlUtils::escape($position) . '" data-widget-slot="' . HtmlUtils::escape($position) . '">' . $output . '</div>';
    }

    /**
     * Render one dynamically discovered template widget.
     *
     * Widget files remain autonomous extension points. Besides the historical
     * $widget and $this variables, they receive $siteContext and $db so a
     * data-driven widget can reuse an existing front service without a route
     * or a central type registry.
     *
     * A widget of a type that renders nothing is left out, title included:
     * the template of its type is missing (its extension was disabled), or it
     * has nothing to show.
     */
    public function renderWidget(Widget $widget)
    {
        $widget = clone $widget;
        $formBuilder = is_object($this->siteContext)
            && method_exists($this->siteContext, 'getFormBuilderService')
            ? $this->siteContext->getFormBuilderService()
            : null;
        if ($formBuilder instanceof FormBuilderService) {
            $widget->content = $formBuilder->renderShortcodes((string) $widget->content);
        }

        $type = is_string($widget->type) && preg_match('/^[a-z0-9_-]+$/i', $widget->type)
            ? $widget->type
            : '';
        $this->registerWidgetAssets($type);
        $output = '<div id="widget-' . (int) $widget->id . '" class="widget';
        if ($type !== '') {
            $output .= ' widget-type-' . HtmlUtils::escape($type);
        }
        if ($widget->class) {
            $classes = HtmlUtils::classNames($widget->class);
            if ($classes !== '') {
                $output .= ' ' . HtmlUtils::escape($classes);
            }
        }
        $output .= '"';
        if ($type !== '') {
            $output .= ' data-widget-type="' . HtmlUtils::escape($type) . '"';
        }
        $output .= '>';
        if ($widget->showtitle && (trim((string) $widget->title) !== '' || trim((string) $widget->subtitle) !== '')) {
            $output .= '<div class="wid-title">';
            if (trim((string) $widget->subtitle) !== '') {
                $output .= '<p class="heading-eyebrow h5">' . HtmlUtils::escape($widget->subtitle) . '</p>';
            }
            if (trim((string) $widget->title) !== '') {
                $output .= '<h3 id="widget-title-' . (int) $widget->id . '">' . HtmlUtils::escape($widget->title) . '</h3>';
            }
            $output .= '</div>';
        }
        $output .= '<div class="widget-content">';

        $body = '';
        $path = $type !== '' ? UrlUtils::getFromTemplate('widgets/' . $type . '.php', false) : '';
        if ($path !== '' && is_file($path)) {
            $this->includeWidgetTemplate($widget, $path, $type, $body);
        } else {
            $body = (string) $widget->content;
        }
        if ($type !== '' && self::isBlank($body)) {
            return '';
        }

        $output .= $body . '</div></div>';
        return $output;
    }

    /**
     * Whether the body of a widget shows nothing: only spaces and HTML comments.
     */
    public static function isBlank($html)
    {
        return trim((string) preg_replace('/<!--.*?-->/s', '', (string) $html)) === '';
    }

    /**
     * Preserve the historical template scope while the service owns rendering:
     * custom widgets may still use $this as the Widget instance.
     */
    private function includeWidgetTemplate(Widget $widget, $path, $type, &$output)
    {
        $siteContext = $this->siteContext;
        $db = $this->pms_db;
        $renderer = function ($path, $type, $widget, $siteContext, $db, &$output) {
            include $path;
        };
        $renderer = $renderer->bindTo($widget, Widget::class);
        if ($renderer === null) {
            return;
        }

        $bufferLevel = ob_get_level();
        $outputBeforeTemplate = $output;
        ob_start();
        try {
            $renderer($path, $type, $widget, $siteContext, $db, $output);
            $renderedOutput = ob_get_clean();
        } catch (\Throwable $exception) {
            while (ob_get_level() > $bufferLevel) {
                ob_end_clean();
            }
            error_log(sprintf(
                'Widget rendering failed (id=%d, type=%s): %s',
                (int) $widget->id,
                $type,
                $exception->getMessage()
            ));
            if (defined('PMS_DEBUG') && PMS_DEBUG) {
                throw $exception;
            }
            $output = $outputBeforeTemplate;
            $output .= '<!-- Widget unavailable -->';
            return;
        }
        $output .= (string) $renderedOutput;
    }

    /**
     * Register assets declared by the active theme without coupling page views
     * to individual widget implementations.
     */
    private function registerWidgetAssets($type)
    {
        if (!is_string($type) || !preg_match('/^[a-z0-9_-]+$/i', $type)) {
            return;
        }

        $assets = $this->widgetCatalog->getAssetsForType($type);
        foreach ($assets['css'] ?? [] as $asset) {
            $asset = $this->resolveAssetUrl($asset);
            if ($asset !== '') {
                AssetsManager::addCss($asset);
            }
        }
        foreach ($assets['js'] ?? [] as $asset) {
            $asset = $this->resolveAssetUrl($asset);
            if ($asset !== '') {
                AssetsManager::addJs($asset);
            }
        }
    }

    private function resolveAssetUrl($asset)
    {
        if (!is_string($asset)) {
            return '';
        }
        $asset = trim($asset);
        if ($asset === '' || preg_match('~^(?:javascript|data):~i', $asset)) {
            return '';
        }
        if (strpos($asset, '//') === 0 || preg_match('~^https?://~i', $asset)) {
            return $asset;
        }
        if (!preg_match('~^[a-z0-9_./?&=%+-]+$~i', $asset) || strpos('/' . $asset . '/', '/../') !== false) {
            return '';
        }

        $docbase = defined('DOCBASE') ? (string) DOCBASE : '/';
        return rtrim($docbase, '/') . '/' . ltrim($asset, '/');
    }

    private function attachFiles(array $widgets, $lang)
    {
        $params = [':lang' => $lang];
        $placeholders = [];
        foreach (array_keys($widgets) as $index => $widgetId) {
            $placeholder = ':widget_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = (int) $widgetId;
        }

        $stmt = $this->pms_db->prepare(
            'SELECT id, id_item, file, label, type, `rank`
             FROM pm_widget_file
             WHERE id_item IN (' . implode(', ', $placeholders) . ')
               AND checked = 1
               AND lang = :lang
               AND type IN (\'image\', \'other\')
               AND file != \'\'
             ORDER BY id_item, `rank`, id'
        );
        if (!$stmt->execute($params)) {
            return;
        }

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $file) {
            $widgetId = (int) $file['id_item'];
            if (isset($widgets[$widgetId])) {
                $file['id'] = (int) $file['id'];
                $file['file'] = basename((string) $file['file']);
                if ($file['id'] <= 0 || $file['file'] === '') {
                    continue;
                }
                if ($file['type'] === 'image') {
                    $widgets[$widgetId]->images[] = $file;
                } elseif ($file['type'] === 'other') {
                    $widgets[$widgetId]->files[] = $file;
                }
            }
        }
    }
}
