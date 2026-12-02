<?php

use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
use DevCarl\Common\Services\BrandingService;

debug_backtrace() || die('Direct access not permitted');
$branding = BrandingService::current();

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
$normalizeAdminMessage = [HtmlUtils::class, 'normalizeMessage'];
$adminMessages = [
    'error' => array_values(array_map($normalizeAdminMessage, (array) ($_SESSION['msg_error'] ?? []))),
    'success' => array_values(array_map($normalizeAdminMessage, (array) ($_SESSION['msg_success'] ?? []))),
    'notice' => array_values(array_map($normalizeAdminMessage, (array) ($_SESSION['msg_notice'] ?? [])))
];
?>
<!DOCTYPE html>
<html lang="<?php echo HtmlUtils::escape(PMS_LANG_TAG); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>
    DevCarl CMS
    <?php
    echo HtmlUtils::escape(TITLE_ELEMENT);
    if (defined('PMS_SITE_TITLE')) echo ' | ' . HtmlUtils::escape(PMS_SITE_TITLE); ?>
</title>

<?php
if(defined('PMS_TEMPLATE')){ ?>
    <link rel="icon" type="image/png" href="<?php echo HtmlUtils::url($branding->getAssetUrl('favicon')); ?>">
    <?php
} else {
    // The setup wizard: the site has no icon yet, and the browser would ask it for /favicon.ico.
    ?>
    <link rel="icon" href="data:,">
    <?php
} ?>
    
<?php // Pinned CDN files carry Subresource Integrity: a tampered file is refused. ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" integrity="sha384-1BmE4kWBq78iYhFldvKuhfTAU6auU8tT94WrHftjDbrCEXSU1oBoqyl2QvZ6jIW3" crossorigin="anonymous">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Sora:wght@100..800&family=Urbanist:wght@100..900&display=swap">
<link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'common/css/shortcodes.css')); ?>">
<link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'common/icons/icons.css')); ?>">
<?php $layoutCss = PMS_ADMIN_FOLDER . '/assets/css/layout.css'; ?>
<link rel="stylesheet" href="<?php echo HtmlUtils::url(DOCBASE . $layoutCss . '?v=' . (int) @filemtime(SYSBASE . $layoutCss)); ?>">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/magnific-popup.js/1.2.0/magnific-popup.min.css" integrity="sha384-JSGTK+ZGR9DhWzbh+WJSG1hBGxwNZPyHoHdQo5viwErpAbZd4YqizLOXVcFm1ECC" crossorigin="anonymous">

<?php
foreach($assets_css as $css) { ?>
    <link rel="stylesheet" href="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion($css)); ?>">
    <?php
} ?>

<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha384-1H217gwSVyLSIfaLxHbE7dRb3v4mYCKbpQvzx0cegeju1MVsGrX5xXxAvs/HgeFs" crossorigin="anonymous"></script>
<script src="https://code.jquery.com/ui/1.14.0/jquery-ui.min.js" integrity="sha256-Fb0zP4jE3JHqu+IBB9YktLcSjI1Zc6J2b6gTjB0LpoM=" crossorigin="anonymous"></script>
<script defer src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-ka7Sk0Gln4gmtz2MlQnikT1wXgYsOg+OMhuP+IlRH9sENBO0LRn5q+8nbTov4+1p" crossorigin="anonymous"></script>
<script defer src="https://cdnjs.cloudflare.com/ajax/libs/magnific-popup.js/1.2.0/jquery.magnific-popup.min.js" integrity="sha384-wVVS8+k4lj6Fb6yKFyaouEHfcfn8gNPYczmlw/HomGeeIMUb3Jt2JmTpXVmOxRI+" crossorigin="anonymous"></script>

<?php
foreach($assets_js as $js) { ?>
    <script defer src="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion($js)); ?>"></script>
    <?php
} ?>

<script defer src="<?php echo HtmlUtils::url(DOCBASE . PMS_ADMIN_FOLDER . '/assets/js/utils.js'); ?>"></script>
<script defer src="<?php echo HtmlUtils::url(UrlUtils::withTemplateAssetVersion(DOCBASE . 'common/js/utils.min.js')); ?>"></script>

<script>
    $(function(){

        const messages = <?php echo json_encode($adminMessages, $jsonFlags); ?>;
        const showMessages = function (selector, values) {
            if (!Array.isArray(values) || values.length === 0) {
                return;
            }
            const alert = $(selector);
            if (!alert.length) {
                return;
            }
            alert.empty()
                .text(values.join('\n'))
                .css('white-space', 'pre-line')
                .append($('<button>', {
                    type: 'button',
                    class: 'btn-close',
                    'data-bs-dismiss': 'alert',
                    'aria-label': 'Close'
                }))
                .show();
        };
        showMessages('.alert-container .alert-danger', messages.error);
        showMessages('.alert-container .alert-success', messages.success);
        showMessages('.alert-container .alert-warning, .alert-container .alert-info', messages.notice);
        
        
        $('select[data-filter]').each(function(){
            var target = $(this);
            var currval = $(this).val();
            var curropt = target.find('option').filter(function () {
                return $(this).val() === currval;
            });
            const moduleName = <?php echo json_encode(defined('MODULE') ? MODULE : '', $jsonFlags); ?>;
            const fieldName = target.attr('data-filter');
            var input = $('select').filter(function () {
                const name = $(this).attr('name') || '';
                return name === fieldName || (moduleName !== '' && name.indexOf(moduleName + '_' + fieldName) === 0);
            });
            input.on('change', function(){
                var val = $(this).val();
                target.find('option').filter(function () {
                    return $(this).val() !== '';
                }).hide().prop('selected', false);
                target.find('option').filter(function () {
                    return $(this).attr('rel') === val;
                }).show();
                if(curropt.attr('rel') == val) curropt.prop('selected', true);
            });
            input.trigger('change');
        });
    })
</script>
<?php DevCarl\Common\Core\Extensions\Hooks::dispatch('admin.head', $adminContext); ?>
<?php if(!isset($headModulePath)) echo '</head>';
