<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Services\WidgetCatalog;

debug_backtrace() || die('Direct access not permitted');

$widgetCatalog = new WidgetCatalog();
$widgetAdminTypes = [];
foreach ($widgetCatalog->getTypes() as $widgetType => $metadata) {
    $widgetAdminTypes[$widgetType] = [
        'capabilities' => $widgetCatalog->getCapabilitiesForType($widgetType),
        'allowedSlots' => $widgetCatalog->getAllowedSlotsForType($widgetType),
        'missingRequirements' => $widgetCatalog->getMissingRequirements($widgetType) !== []
    ];
}

$widgetAdminConfig = [
    'restrictSlots' => $widgetCatalog->hasSlotManifest(),
    'types' => $widgetAdminTypes,
    'messages' => [
        'allPages' => $adminContext->texts['WIDGET_ADMIN_ALL_PAGES'] ?? 'All pages',
        'noPage' => $adminContext->texts['WIDGET_ADMIN_NO_PAGE'] ?? 'No page selected: this widget will not be displayed.',
        'dynamicPreview' => $adminContext->texts['WIDGET_ADMIN_DYNAMIC_PREVIEW'] ?? 'The content is generated automatically on the website.',
        'externalPreview' => $adminContext->texts['WIDGET_ADMIN_EXTERNAL_PREVIEW'] ?? 'The content is supplied by an external integration.',
        'emptyPreview' => $adminContext->texts['WIDGET_ADMIN_EMPTY_PREVIEW'] ?? 'Complete the widget to display its preview.',
        'mediaPreview' => $adminContext->texts['WIDGET_ADMIN_MEDIA_PREVIEW'] ?? '%s associated media file(s).',
        'contentHidden' => $adminContext->texts['WIDGET_ADMIN_CONTENT_HIDDEN'] ?? 'The Content field is hidden because this widget generates its content automatically.',
        'mediaHidden' => $adminContext->texts['WIDGET_ADMIN_MEDIA_HIDDEN'] ?? 'The media gallery is hidden because this widget type does not use it. Existing files are preserved.',
        'pagesHidden' => $adminContext->texts['WIDGET_ADMIN_PAGES_HIDDEN'] ?? 'The page selector is hidden because the widget is displayed on every page.',
        'missingIntegration' => $adminContext->texts['WIDGET_ADMIN_MISSING_INTEGRATION'] ?? 'An optional file required by this integration is currently unavailable.',
        'invalidSlot' => $adminContext->texts['WIDGET_ADMIN_INVALID_SLOT'] ?? 'The current position is not intended for this widget type. Choose another position before changing this configuration.',
        'selectSlot' => $adminContext->texts['WIDGET_ADMIN_SELECT_SLOT'] ?? 'Select a position.'
    ]
];

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE;
$widgetFormScript = PMS_ADMIN_FOLDER . '/modules/widget/assets/js/form.js';
?>
<script>
    window.DevCarlWidgetAdmin = <?php echo json_encode($widgetAdminConfig, $jsonFlags) ?: '{}'; ?>;
</script>
<script defer src="<?php echo HtmlUtils::url(DOCBASE . $widgetFormScript . '?v=' . (int) @filemtime(SYSBASE . $widgetFormScript)); ?>"></script>
