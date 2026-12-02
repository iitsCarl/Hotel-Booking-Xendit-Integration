<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die ("Direct access not permitted");

$popup = $popup ?? null;
$popupId = (int) ($popup['id'] ?? 0);
$popupBackground = (string) ($popup['background'] ?? '');
if (!preg_match('/^#[0-9a-f]{3}(?:[0-9a-f]{3})?(?:[0-9a-f]{2})?$/i', $popupBackground)) {
    $popupBackground = '';
}

if (!empty($popup) && $popupId > 0){ ?>
    
    <a class="popup-modal hide" href="#popup-<?php echo $popupId; ?>"></a>
    
    <div id="popup-<?php echo $popupId; ?>" class="white-popup-block mfp-hide"<?php if($popupBackground !== '') echo ' style="background-color:'.HtmlUtils::escape($popupBackground).';"'; ?>>
        <div class="fluid-container">
            <div class="row">
                <div class="col-md-12">
                    <?php echo HtmlUtils::sanitizeRichText($popup['content']); ?>
                </div>
            </div>
        </div>
    </div>
    <?php
}
