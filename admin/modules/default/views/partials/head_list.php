<?php
$listTrashEnabled = !empty($trashEnabled);
$listPermanentDeleteEnabled = !empty($permanentDeleteEnabled);
$listDeleteMessage = $listTrashEnabled
    ? ($adminContext->texts['TRASH_MOVE_MULTI_CONFIRM'] ?? $adminContext->texts['DELETE_CONFIRM1'])
    : (
        $listPermanentDeleteEnabled
            ? ($adminContext->texts['LANG_DELETE_MULTI_CONFIRM'] ?? $adminContext->texts['DELETE_CONFIRM1'])
            : $adminContext->texts['DELETE_CONFIRM1']
    );
$moduleListingJs = PMS_ADMIN_FOLDER . '/assets/js/module-listing.js';
?>
<script defer src="<?php echo \DevCarl\Common\Utils\HtmlUtils::url(DOCBASE . $moduleListingJs . '?v=' . (int) @filemtime(SYSBASE . $moduleListingJs)); ?>"></script>
<script>
    window.DevCarlAdminList = Object.freeze({
        module: <?php echo json_encode(MODULE, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        deleteMessage: <?php echo json_encode($listDeleteMessage, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
    });

    $(function(){
        'use strict';

        const listConfig = window.DevCarlAdminList;

        $('select.select-url').on('change', function(){
            if ($(this).val() !== '') {
                document.location.href = $(this).val();
            }
        });

        const itemCheckboxes = $('.checkitem');
        const selectAllCheckboxes = $('.selectall');
        const bulkActions = $('select[name="multiple_actions"]');
        const bulkApply = $('.js-module-listing-apply');
        const bulkToolbar = $('.module-listing-bulk');
        const selectionCount = $('.module-listing-selection-count');

        function updateSelectionState() {
            const selectedCount = itemCheckboxes.filter(':checked').length;
            const allSelected = itemCheckboxes.length > 0
                && selectedCount === itemCheckboxes.length;
            const partiallySelected = selectedCount > 0 && !allSelected;

            selectAllCheckboxes
                .prop('checked', allSelected)
                .prop('indeterminate', partiallySelected);

            itemCheckboxes.each(function () {
                const row = $(this).closest('tr');
                const selected = this.checked;
                row.toggleClass('is-selected', selected);
                row.attr('aria-selected', selected ? 'true' : 'false');
            });

            selectionCount.text(selectedCount);
            bulkToolbar.toggleClass('has-selection', selectedCount > 0);
            bulkActions.prop('disabled', selectedCount === 0);
            if (selectedCount === 0) {
                bulkActions.val('');
            }
            bulkApply.prop(
                'disabled',
                selectedCount === 0 || bulkActions.val() === ''
            );
        }

        selectAllCheckboxes.on('change', function(){
            itemCheckboxes.prop('checked', this.checked);
            updateSelectionState();
        });

        itemCheckboxes.on('change', updateSelectionState);
        bulkActions.on('change', updateSelectionState);

        $('.js-confirm').on('click', function (event) {
            if (!window.confirm($(this).data('confirm') || '')) {
                event.preventDefault();
            }
        });

        bulkApply.on('click', function(){
            const action = bulkActions.val();
            if (action === '' || itemCheckboxes.filter(':checked').length === 0) {
                return;
            }
            if (action === 'delete_multi' && !window.confirm(listConfig.deleteMessage)) {
                return;
            }

            const form = $('#form');
            form.find('input[data-dynamic-action]').remove();
            $('<input>', {
                type: 'hidden',
                name: 'action',
                value: action,
                'data-dynamic-action': '1'
            }).appendTo(form);
            form
                .attr('action', 'module=' + encodeURIComponent(listConfig.module) + '&view=list')
                .trigger('submit');
        });

        function pms_init_datepicker(input){
            if(input.attr('readonly') !== 'readonly'){
                $(input).datepicker({
                    dateFormat: 'yy-mm-dd',
                    minDate: null
                });
            }
        }

        $('.datepicker:not([readonly="readonly"])').each(function(){
            pms_init_datepicker($(this));
        });

        updateSelectionState();
    });
</script>
<?php
if(RANKING){ ?>
    <script src="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/assets/js/jquery.tablednd.js"></script>
    <script>
        $(function(){
            'use strict';
            const listConfig = window.DevCarlAdminList;
            <?php
            if($_SESSION['user']['type'] == "administrator"){ ?>
                $('#listing_base').tableDnD({
                    onDrop: function(table, row){
                        
                        var list = $.tableDnD.serialize();
                        
                        $.ajax({
                            type: "POST",
                            data: list + '&module=' + encodeURIComponent(listConfig.module)
                                + '&offset=' + encodeURIComponent(<?php echo (int) $offset; ?>),
                            url: '<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/xhr/order_item',
                            headers: { 'X-CSRF-Token': <?php echo json_encode($csrf_token); ?> }
                        });
                    }
                });
                <?php
            } ?>
        });
    </script>
    <?php
} ?>
</head>
