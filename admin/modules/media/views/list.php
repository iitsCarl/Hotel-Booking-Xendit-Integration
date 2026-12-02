<?php
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>

<script>
window.DevCarlAdmin = Object.freeze({
    baseUrl: <?php echo json_encode(DOCBASE . PMS_ADMIN_FOLDER, $jsonFlags); ?>,
    csrfToken: <?php echo json_encode($csrf_token, $jsonFlags); ?>,
    module: 'media',
    permissions: Object.freeze({
        add: <?php echo $adminContext->addAllowed ? 'true' : 'false'; ?>,
        edit: <?php echo $adminContext->editAllowed ? 'true' : 'false'; ?>,
        delete: <?php echo $adminContext->deleteAllowed ? 'true' : 'false'; ?>,
        upload: <?php echo $adminContext->uploadAllowed ? 'true' : 'false'; ?>
    }),
    messages: Object.freeze({
        mediaLibraryTitle: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_TITLE'], $jsonFlags); ?>,
        mediaLibrarySearch: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_SEARCH'], $jsonFlags); ?>,
        mediaLibrarySearchButton: <?php echo json_encode($adminContext->texts['SEARCH'], $jsonFlags); ?>,
        mediaLibraryUpload: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_UPLOAD'], $jsonFlags); ?>,
        uploadLimits: <?php echo json_encode((string) ($uploadLimitsNotice ?? ''), $jsonFlags); ?>,
        mediaLibraryEmpty: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_EMPTY'], $jsonFlags); ?>,
        mediaLibraryLoading: <?php echo json_encode($adminContext->texts['LOADING'] ?? 'Loading…', $jsonFlags); ?>,
        mediaLibraryUploading: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_UPLOADING'], $jsonFlags); ?>,
        mediaLibraryUploaded: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_UPLOADED'] ?? '%s file(s) imported successfully.', $jsonFlags); ?>,
        mediaLibraryError: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_ERROR'], $jsonFlags); ?>,
        mediaRoot: <?php echo json_encode($adminContext->texts['MEDIA_ROOT'], $jsonFlags); ?>,
        mediaBack: <?php echo json_encode($adminContext->texts['BACK_TO_LIST'] ?? 'Back', $jsonFlags); ?>,
        mediaFolders: <?php echo json_encode($adminContext->texts['MEDIA_FOLDERS'] ?? 'Folders', $jsonFlags); ?>,
        files: <?php echo json_encode($adminContext->texts['FILES'] ?? 'Files', $jsonFlags); ?>,
        mediaNewFolder: <?php echo json_encode($adminContext->texts['MEDIA_NEW_FOLDER'], $jsonFlags); ?>,
        mediaCreateHere: <?php echo json_encode($adminContext->texts['MEDIA_CREATE_HERE'], $jsonFlags); ?>,
        mediaDeleteFolder: <?php echo json_encode($adminContext->texts['MEDIA_DELETE_FOLDER'], $jsonFlags); ?>,
        mediaDeleteFolderConfirm: <?php echo json_encode($adminContext->texts['MEDIA_DELETE_FOLDER_CONFIRM'], $jsonFlags); ?>,
        mediaMove: <?php echo json_encode($adminContext->texts['MEDIA_MOVE'], $jsonFlags); ?>,
        all: <?php echo json_encode($adminContext->texts['ALL'] ?? 'All', $jsonFlags); ?>,
        images: <?php echo json_encode($adminContext->texts['IMAGES'] ?? 'Images', $jsonFlags); ?>,
        documents: <?php echo json_encode($adminContext->texts['DOCUMENTS'] ?? 'Documents', $jsonFlags); ?>,
        copied: <?php echo json_encode($adminContext->texts['COPIED'] ?? 'Copied!', $jsonFlags); ?>,
        label: <?php echo json_encode($adminContext->texts['LABEL'] ?? 'Label', $jsonFlags); ?>,
        saved: <?php echo json_encode($adminContext->texts['UPDATE_SUCCESS'] ?? 'Saved', $jsonFlags); ?>,
        save: <?php echo json_encode($adminContext->texts['SAVE'] ?? 'Save', $jsonFlags); ?>,
        download: <?php echo json_encode($adminContext->texts['DOWNLOAD'] ?? 'Download', $jsonFlags); ?>,
        copyLink: <?php echo json_encode($adminContext->texts['COPY_FILE_LINK'] ?? 'Copy link', $jsonFlags); ?>
        ,clear: <?php echo json_encode($adminContext->texts['MEDIA_CLEAR_SEARCH'] ?? 'Clear search', $jsonFlags); ?>
        ,selectAll: <?php echo json_encode($adminContext->texts['SELECT_ALL'] ?? 'Select all', $jsonFlags); ?>
        ,select: <?php echo json_encode($adminContext->texts['SELECT_ALL'] ?? 'Select', $jsonFlags); ?>
        ,actions: <?php echo json_encode($adminContext->texts['ACTIONS'] ?? 'Actions', $jsonFlags); ?>
        ,delete: <?php echo json_encode($adminContext->texts['DELETE'] ?? 'Delete', $jsonFlags); ?>
        ,apply: <?php echo json_encode($adminContext->texts['MEDIA_APPLY'] ?? 'Apply', $jsonFlags); ?>
        ,deleteFileConfirm: <?php echo json_encode($adminContext->texts['DELETE_FILE_CONFIRM'] ?? 'Delete the selected media?', $jsonFlags); ?>
        ,mediaUsageAll: <?php echo json_encode($adminContext->texts['MEDIA_USAGE_ALL'] ?? 'All media', $jsonFlags); ?>
        ,mediaUsageUsed: <?php echo json_encode($adminContext->texts['MEDIA_USAGE_USED'] ?? 'Used', $jsonFlags); ?>
        ,mediaUsageUnused: <?php echo json_encode($adminContext->texts['MEDIA_USAGE_UNUSED'] ?? 'Unused', $jsonFlags); ?>
        ,mediaUnused: <?php echo json_encode($adminContext->texts['MEDIA_UNUSED'] ?? 'Unused', $jsonFlags); ?>
        ,mediaUsages: <?php echo json_encode($adminContext->texts['MEDIA_USAGES'] ?? 'usage(s)', $jsonFlags); ?>
        ,mediaUsagesTitle: <?php echo json_encode($adminContext->texts['MEDIA_USAGES_TITLE'] ?? 'Contents using', $jsonFlags); ?>
        ,mediaFocalPoint: <?php echo json_encode($adminContext->texts['MEDIA_FOCAL_POINT'] ?? 'Set focal point', $jsonFlags); ?>
        ,mediaFocalHelp: <?php echo json_encode($adminContext->texts['MEDIA_FOCAL_HELP'] ?? 'Click the most important area of the image.', $jsonFlags); ?>
        ,reset: <?php echo json_encode($adminContext->texts['RESET'] ?? 'Reset', $jsonFlags); ?>
        ,mediaReplace: <?php echo json_encode($adminContext->texts['MEDIA_REPLACE'] ?? 'Replace file', $jsonFlags); ?>
        ,mediaReplaceConfirm: <?php echo json_encode($adminContext->texts['MEDIA_REPLACE_CONFIRM'] ?? 'Replace this file while preserving its %s usage(s)?', $jsonFlags); ?>
        ,mediaReplacing: <?php echo json_encode($adminContext->texts['MEDIA_REPLACING'] ?? 'Replacement in progress…', $jsonFlags); ?>
        ,mediaReplaced: <?php echo json_encode($adminContext->texts['MEDIA_REPLACED'] ?? 'The media file has been replaced successfully.', $jsonFlags); ?>
    })
});
</script>

<div class="container-fluid">
    <div class="row">
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-5">
            <?php
            $contentHeaderTitle = TITLE_ELEMENT;
            $contentHeaderIcon = ICON;
            require dirname(__DIR__, 3) . '/views/partials/content_header.php';
            ?>
            <div class="alert-container">
                <div class="alert alert-success alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-warning alert-dismissible fade show" role="alert"></div>
                <div class="alert alert-danger alert-dismissible fade show" role="alert"></div>
            </div>
            <div data-media-library-manager data-folder-id="<?php echo (int) $folderId; ?>"></div>
        </main>
    </div>
</div>
