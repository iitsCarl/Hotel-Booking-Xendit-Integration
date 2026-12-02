<?php
debug_backtrace() || die ('Direct access not permitted');

// Add the corresponding menu item in pm_menu

if (!$isNav) { ?>
    
    <div class="row mb-3">
        <label class="col-xl-4 col-form-label"><?php echo \DevCarl\Common\Utils\HtmlUtils::escape($adminContext->texts['ADD_TO_MAIN_MENU']); ?></label>
        <div class="col-xl-8">
            <div class="form-check form-switch form-check-inline">
                <label class="form-check-label">
                    <input name="add_to_menu" type="checkbox" class="form-check-input" value="1"<?php if(isset($_POST['add_to_menu']) && $_POST['add_to_menu'] == 1) echo ' checked="checked"'; ?>>
                </label>
            </div>
        </div>
    </div>
    <?php
}

require __DIR__ . '/../../default/views/partials/seo_preview.php';
