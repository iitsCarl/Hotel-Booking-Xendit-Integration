<?php

use DevCarl\Common\Utils\HtmlUtils;

debug_backtrace() || die('Direct access not permitted');

?>
    <button
        id="page-preview-button"
        type="submit"
        name="preview_lang"
        value="<?php echo (int) PMS_DEFAULT_LANG; ?>"
        formaction="module=page&amp;view=preview"
        formtarget="_blank"
        data-no-overlay
        class="btn btn-outline-primary"
        title="<?php echo HtmlUtils::escape($adminContext->texts['PREVIEW']); ?>"
    >
        <i class="fa-light fa-fw fa-eye"></i>
        <span class="d-none d-sm-inline-block"><?php echo HtmlUtils::escape($adminContext->texts['PREVIEW']); ?></span>
    </button>
    <script>
        document.getElementById('page-preview-button').addEventListener('click', function () {
            const activePane = document.querySelector('.tab-pane.active[id^="lang_"]');
            if (activePane) {
                this.value = activePane.id.substring(5);
            }
        });
    </script>
