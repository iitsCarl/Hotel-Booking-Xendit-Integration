<?php
use DevCarl\Common\Services\BrandingService;
use DevCarl\Common\Utils\HtmlUtils;
use DevCarl\Common\Utils\UrlUtils;
?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/corejs-typeahead/1.3.4/typeahead.bundle.min.js" integrity="sha384-peWBzIR34qrcVdzkYr85fMlweNX6Csifb2a+6SMQqOG25NfQUyPJt4z2SPnZSKZ+" crossorigin="anonymous"></script>

<script>
    window.DevCarlAdmin = Object.freeze({
        baseUrl: <?php echo json_encode(DOCBASE . PMS_ADMIN_FOLDER, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        csrfToken: <?php echo json_encode($csrf_token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        module: <?php echo json_encode(MODULE, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        itemId: <?php echo (int) ($id ?? 0); ?>,
        uploadToken: <?php echo json_encode((string) ($_SESSION['upload_token'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        editLock: Object.freeze({
            enabled: <?php echo !empty($editLock['enabled']) && !empty($editLock['owned']) ? 'true' : 'false'; ?>,
            itemId: <?php echo (int) ($id ?? 0); ?>,
            token: <?php echo json_encode((string) ($editLock['token'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
        }),
        autosave: Object.freeze({
            enabled: <?php echo !empty($autosave['enabled']) ? 'true' : 'false'; ?>,
            itemKey: <?php echo json_encode((string) ($autosave['itemKey'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            schemaHash: <?php echo json_encode((string) ($autosave['schemaHash'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            draft: <?php
                $draft = is_array($autosave['draft'] ?? null) ? $autosave['draft'] : null;
                if ($draft !== null) {
                    $draft['payload'] = json_decode((string) ($draft['payload'] ?? ''), true);
                }
                echo json_encode($draft, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?: 'null';
            ?>
        }),
        messages: Object.freeze({
            action: <?php echo json_encode($adminContext->texts['ACTION_CONFIRM'] . ' ' . $adminContext->texts['LOOSE_DATAS'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            delete: <?php echo json_encode($adminContext->texts['DELETE_CONFIRM1'] . ' ' . $adminContext->texts['LOOSE_DATAS'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            chooseFileHtml: <?php echo json_encode('<i class="fa-light fa-fw fa-folder-open"></i> ' . HtmlUtils::escape($adminContext->texts['CHOOSE_FILE']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            autosaveAvailable: <?php echo json_encode($adminContext->texts['AUTOSAVE_AVAILABLE'] ?? 'An unsaved automatic backup by %s exists from %s.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            autosaveSchemaChanged: <?php echo json_encode($adminContext->texts['AUTOSAVE_SCHEMA_CHANGED'] ?? ' The form structure has changed; only compatible fields will be restored.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            autosaveContentChanged: <?php echo json_encode($adminContext->texts['AUTOSAVE_CONTENT_CHANGED'] ?? ' The saved content has changed since this backup.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            autosaveSaving: <?php echo json_encode($adminContext->texts['AUTOSAVE_SAVING'] ?? 'Saving automatically…', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            autosaveSaved: <?php echo json_encode($adminContext->texts['AUTOSAVE_SAVED'] ?? 'Automatic backup saved at %s.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            autosaveFailed: <?php echo json_encode($adminContext->texts['AUTOSAVE_FAILED'] ?? 'Automatic backup failed. A new attempt will be made.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibraryTitle: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_TITLE'] ?? 'Media library', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibrarySearch: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_SEARCH'] ?? 'Search media…', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibrarySearchButton: <?php echo json_encode($adminContext->texts['SEARCH'] ?? 'Search', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibraryUpload: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_UPLOAD'] ?? 'Upload an image', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,uploadLimits: <?php echo json_encode((string) ($uploadLimitsNotice ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibraryEmpty: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_EMPTY'] ?? 'No media found.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibraryLoading: <?php echo json_encode($adminContext->texts['LOADING'] ?? 'Loading…', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibraryUploading: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_UPLOADING'] ?? 'Uploading…', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibraryUploaded: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_UPLOADED'] ?? '%s file(s) imported successfully.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaLibraryError: <?php echo json_encode($adminContext->texts['MEDIA_LIBRARY_ERROR'] ?? 'Unable to load the media library.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaRoot: <?php echo json_encode($adminContext->texts['MEDIA_ROOT'] ?? 'Root', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaFolders: <?php echo json_encode($adminContext->texts['MEDIA_FOLDERS'] ?? 'Folders', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,files: <?php echo json_encode($adminContext->texts['FILES'] ?? 'Files', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaNewFolder: <?php echo json_encode($adminContext->texts['MEDIA_NEW_FOLDER'] ?? 'New folder name', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaCreateHere: <?php echo json_encode($adminContext->texts['MEDIA_CREATE_HERE'] ?? 'Create here', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaDeleteFolder: <?php echo json_encode($adminContext->texts['MEDIA_DELETE_FOLDER'] ?? 'Delete folder', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaDeleteFolderConfirm: <?php echo json_encode($adminContext->texts['MEDIA_DELETE_FOLDER_CONFIRM'] ?? 'Delete this empty folder?', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaMove: <?php echo json_encode($adminContext->texts['MEDIA_MOVE'] ?? 'Move media', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,all: <?php echo json_encode($adminContext->texts['ALL'] ?? 'All', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,images: <?php echo json_encode($adminContext->texts['IMAGES'] ?? 'Images', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,documents: <?php echo json_encode($adminContext->texts['DOCUMENTS'] ?? 'Documents', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,copied: <?php echo json_encode($adminContext->texts['COPIED'] ?? 'Copied!', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,label: <?php echo json_encode($adminContext->texts['LABEL'] ?? 'Label', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,saved: <?php echo json_encode($adminContext->texts['UPDATE_SUCCESS'] ?? 'Saved', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,download: <?php echo json_encode($adminContext->texts['DOWNLOAD'] ?? 'Download', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,copyLink: <?php echo json_encode($adminContext->texts['COPY_FILE_LINK'] ?? 'Copy link', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaReplace: <?php echo json_encode($adminContext->texts['MEDIA_REPLACE'] ?? 'Replace file', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaReplacing: <?php echo json_encode($adminContext->texts['MEDIA_REPLACING'] ?? 'Replacement in progress…', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaReplaced: <?php echo json_encode($adminContext->texts['MEDIA_REPLACED'] ?? 'The media file has been replaced successfully.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,mediaReplaceFailed: <?php echo json_encode($adminContext->texts['UPDATE_ERROR'] ?? 'The media file could not be replaced.', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            ,clear: <?php echo json_encode($adminContext->texts['MEDIA_CLEAR_SEARCH'] ?? 'Clear search', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
        })
    });
</script>
<script>
    window.addEventListener('DOMContentLoaded', function () {
        const element = document.querySelector('.js-last-activity');
        if (!element) return;

        const formatter = new Intl.RelativeTimeFormat(document.documentElement.lang || undefined, {numeric: 'auto'});
        const render = function () {
            const delta = Number(element.dataset.timestamp) - Math.floor(Date.now() / 1000);
            const absolute = Math.abs(delta);
            let divisor = 1;
            let unit = 'second';
            if (absolute >= 86400) {
                divisor = 86400;
                unit = 'day';
            } else if (absolute >= 3600) {
                divisor = 3600;
                unit = 'hour';
            } else if (absolute >= 60) {
                divisor = 60;
                unit = 'minute';
            }
            const relative = formatter.format(Math.round(delta / divisor), unit);
            element.textContent = String(element.dataset.template)
                .replace('%s', element.dataset.owner || '')
                .replace('%s', relative);
        };
        render();
        window.setInterval(render, 60000);
    });
</script>
<script>
    (function () {
        const lock = window.DevCarlAdmin.editLock;
        if (!lock.enabled || lock.itemId <= 0 || lock.token === '') {
            return;
        }

        const endpoint = window.DevCarlAdmin.baseUrl + '/xhr/edit_lock';
        const createBody = function (action) {
            const body = new URLSearchParams();
            body.set('lock_action', action);
            body.set('item_id', String(lock.itemId));
            body.set('lock_token', lock.token);
            body.set('module', window.DevCarlAdmin.module);
            body.set('csrf_token', window.DevCarlAdmin.csrfToken);
            return body;
        };
        const heartbeat = function () {
            fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: createBody('heartbeat').toString()
            }).then(function (response) {
                if (!response.ok) {
                    window.clearInterval(interval);
                    document.dispatchEvent(new CustomEvent('devcarl:edit-lock-lost'));
                }
            }).catch(function () {});
        };

        const interval = window.setInterval(heartbeat, 30000);
        window.addEventListener('pagehide', function () {
            window.clearInterval(interval);
            navigator.sendBeacon(endpoint, createBody('release'));
        }, {once: true});
    }());
</script>
<script>
    window.addEventListener('DOMContentLoaded', function () {
        const config = window.DevCarlAdmin.autosave;
        const form = document.getElementById('form');
        if (!config.enabled || !form || config.itemKey === '') {
            return;
        }

        const endpoint = window.DevCarlAdmin.baseUrl + '/xhr/autosave';
        const status = document.getElementById('autosave-status');
        const recovery = document.getElementById('autosave-recovery');
        const excludedNames = new Set(['csrf_token', 'id', 'action', 'lock_token']);
        let baselinePayload = '';
        let baselineHash = '';
        let saveTimer = null;
        let saving = false;
        let pending = false;
        let hasRemoteDraft = config.draft !== null;
        let restoring = false;

        document.addEventListener('devcarl:edit-lock-lost', function () {
            window.clearTimeout(saveTimer);
            setStatus(window.DevCarlAdmin.messages.autosaveFailed, true);
        });

        const format = function (template, values) {
            let index = 0;
            return String(template).replace(/%s/g, function () {
                return String(values[index++] ?? '');
            });
        };
        const setStatus = function (message, failed) {
            if (!status) return;
            status.textContent = message;
            status.classList.toggle('text-danger', Boolean(failed));
            status.classList.toggle('text-muted', !failed);
        };
        const syncEditors = function () {
            if (window.DevCarlEditors instanceof Map) {
                window.DevCarlEditors.forEach(function (editor, id) {
                    const textarea = document.getElementById(id);
                    if (textarea) textarea.value = editor.getData();
                });
            }
            if (window.jQuery) {
                window.jQuery('.pageflow').trigger('devcarl:sync.pageflow');
            }
        };
        const capture = function () {
            syncEditors();
            const entries = [];
            const data = new FormData(form);
            data.forEach(function (value, name) {
                const controls = Array.from(form.elements).filter(function (control) {
                    return control.name === name;
                });
                const sensitive = controls.some(function (control) {
                    return control.type === 'password' || control.type === 'file';
                });
                if (!excludedNames.has(name) && !sensitive && typeof value === 'string') {
                    entries.push({name: name, value: value.replace(/\r\n/g, '\n')});
                }
            });
            return JSON.stringify(entries);
        };
        const digest = async function (value) {
            const bytes = new TextEncoder().encode(value);
            const hash = await crypto.subtle.digest('SHA-256', bytes);
            return Array.from(new Uint8Array(hash)).map(function (byte) {
                return byte.toString(16).padStart(2, '0');
            }).join('');
        };
        const request = function (action, values) {
            const body = new URLSearchParams();
            body.set('autosave_action', action);
            body.set('module', window.DevCarlAdmin.module);
            body.set('item_id', String(window.DevCarlAdmin.editLock.itemId));
            body.set('item_key', config.itemKey);
            body.set('lock_token', window.DevCarlAdmin.editLock.token);
            body.set('csrf_token', window.DevCarlAdmin.csrfToken);
            Object.keys(values || {}).forEach(function (key) { body.set(key, values[key]); });
            return fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: body.toString()
            }).then(function (response) {
                if (!response.ok) throw new Error('Autosave request failed');
                return response.json();
            });
        };
        const discard = function () {
            return request('delete').then(function () {
                hasRemoteDraft = false;
                if (recovery) recovery.remove();
                setStatus('');
            });
        };
        const save = async function () {
            if (saving || restoring) {
                pending = true;
                return;
            }
            const payload = capture();
            if (payload === baselinePayload) {
                if (hasRemoteDraft) discard().catch(function () {});
                return;
            }
            saving = true;
            setStatus(window.DevCarlAdmin.messages.autosaveSaving);
            try {
                await request('save', {
                    payload: payload,
                    base_hash: baselineHash,
                    schema_hash: config.schemaHash
                });
                hasRemoteDraft = true;
                setStatus(format(window.DevCarlAdmin.messages.autosaveSaved, [
                    new Intl.DateTimeFormat(undefined, {hour: '2-digit', minute: '2-digit'}).format(new Date())
                ]));
            } catch (error) {
                setStatus(window.DevCarlAdmin.messages.autosaveFailed, true);
            } finally {
                saving = false;
                if (pending) {
                    pending = false;
                    schedule();
                }
            }
        };
        const schedule = function () {
            window.clearTimeout(saveTimer);
            saveTimer = window.setTimeout(save, 10000);
        };
        const restore = function (entries) {
            if (!Array.isArray(entries)) return;
            restoring = true;
            const values = new Map();
            entries.forEach(function (entry) {
                if (!entry || typeof entry.name !== 'string' || typeof entry.value !== 'string') return;
                if (!values.has(entry.name)) values.set(entry.name, []);
                values.get(entry.name).push(entry.value);
            });
            const groups = new Map();
            Array.from(form.elements).forEach(function (control) {
                if (control.name && !excludedNames.has(control.name) && control.type !== 'password' && control.type !== 'file') {
                    if (!groups.has(control.name)) groups.set(control.name, []);
                    groups.get(control.name).push(control);
                }
            });
            groups.forEach(function (controls, name) {
                const saved = values.get(name) || [];
                controls.forEach(function (control, index) {
                    if (control.type === 'checkbox' || control.type === 'radio') {
                        control.checked = saved.includes(control.value);
                    } else if (control.tagName === 'SELECT' && control.multiple) {
                        Array.from(control.options).forEach(function (option) {
                            option.selected = saved.includes(option.value);
                        });
                    } else if (saved[index] !== undefined) {
                        control.value = saved[index];
                    } else if (controls.length === 1 && saved[0] !== undefined) {
                        control.value = saved[0];
                    }
                });
            });
            if (window.DevCarlEditors instanceof Map) {
                window.DevCarlEditors.forEach(function (editor, id) {
                    const textarea = document.getElementById(id);
                    if (textarea) editor.setData(textarea.value);
                });
            }
            if (window.jQuery) window.jQuery('.pageflow').trigger('devcarl:restore.pageflow');
            restoring = false;
            if (recovery) recovery.remove();
            schedule();
        };

        window.setTimeout(async function () {
            baselinePayload = capture();
            baselineHash = await digest(baselinePayload);
            if (config.draft && recovery) {
                const owner = config.draft.owner || '';
                const date = new Intl.DateTimeFormat(undefined, {dateStyle: 'short', timeStyle: 'short'})
                    .format(new Date(Number(config.draft.updated_at) * 1000));
                let message = format(window.DevCarlAdmin.messages.autosaveAvailable, [owner, date]);
                if (config.draft.schema_hash !== config.schemaHash) {
                    message += window.DevCarlAdmin.messages.autosaveSchemaChanged;
                }
                if (config.draft.base_hash !== baselineHash) {
                    message += window.DevCarlAdmin.messages.autosaveContentChanged;
                }
                const messageNode = document.getElementById('autosave-recovery-message');
                if (messageNode) messageNode.textContent = message;
                document.getElementById('autosave-restore')?.addEventListener('click', function () {
                    restore(config.draft.payload);
                });
                document.getElementById('autosave-discard')?.addEventListener('click', function () {
                    discard().catch(function () { setStatus(window.DevCarlAdmin.messages.autosaveFailed, true); });
                });
            }
            form.addEventListener('input', schedule);
            form.addEventListener('change', schedule);
            window.setInterval(function () {
                if (capture() !== baselinePayload) save();
            }, 45000);
        }, 1500);
    });
</script>
<?php
if(EDITOR_TYPE == 'builder') {
    // PageFlow 2, the build of its own repository copied by tools/sync-pageflow.py: one script, nothing else to load.
    $pageflowScript = PMS_ADMIN_FOLDER . '/assets/js/plugins/pageflow/pageflow.min.js';
    $pageflowScriptHash = @hash_file('sha256', SYSBASE . $pageflowScript);
    $pageflowScriptVersion = is_string($pageflowScriptHash)
        ? substr($pageflowScriptHash, 0, 12)
        : (string) ((int) @filemtime(SYSBASE . $pageflowScript));
    // The page is edited with the stylesheets of the site, as in its preview.
    $pageflowCanvasStyles = [];
    foreach ([
        'assets/css/' . (PMS_RTL_DIR ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css'),
        'assets/css/fonts.css',
        'assets/icons/icons.css',
        'assets/css/helpers.min.css',
        'assets/css/style.min.css',
        'assets/css/custom.css'
    ] as $stylesheet) {
        $pageflowCanvasStyles[] = UrlUtils::withTemplateAssetVersion(DOCBASE . $stylesheet);
    }
    $pageflowOptions = [
        // English for the languages of the administration that PageFlow does not speak.
        'locale' => basename((string) PMS_ADMIN_LANG_FILE, '.ini'),
        'canvasStyles' => $pageflowCanvasStyles,
        // On the site, the text of a page or an article sits in .content: the bullets and spacing of the theme,
        // and columns stacked on a phone.
        'rootClass' => 'content',
        // Colors of the settings; the blocks that the theme reveals on scroll are shown at once.
        'canvasCss' => BrandingService::current()->getCssVariables() . '.appear{visibility:visible!important}',
        'rtl' => (bool) PMS_RTL_DIR,
        // Each editor writes the page into the textarea named by its rel attribute.
        'exportToInput' => true
    ]; ?>
    <script src="<?php echo HtmlUtils::url(DOCBASE . $pageflowScript . '?v=' . $pageflowScriptVersion); ?>"></script>
    <script>
        $(function () {
            if (typeof $.fn.pageflow !== 'function' && window.PageFlow) {
                window.PageFlow.installJQuery($, window.PageFlow);
            }
            if (typeof $.fn.pageflow !== 'function') {
                console.error('PageFlow was not loaded.');
                return;
            }
            $('.pageflow').pageflow($.extend(<?php echo json_encode($pageflowOptions, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES); ?>, {
                uploadUrl: window.DevCarlAdmin.baseUrl + '/xhr/pflow_media_uploader',
                mediaLibrary: window.DevCarlMediaLibrary,
                csrfToken: window.DevCarlAdmin.csrfToken,
                module: window.DevCarlAdmin.module
            }));
            // A form sent by jQuery skips the listeners of the browser: the text being typed is written first.
            $('#form').on('submit.pageflow', function () {
                $('.pageflow').trigger('devcarl:sync.pageflow');
            });
        });
    </script>
    <?php
} else { ?>
    <link rel="stylesheet" href="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/assets/js/plugins/ckeditor5/style.css">
    <link rel="stylesheet" href="https://cdn.ckeditor.com/ckeditor5/43.3.0/ckeditor5.css">
    <script type="importmap">
        {
            "imports": {
                "ckeditor5": "https://cdn.ckeditor.com/ckeditor5/43.3.0/ckeditor5.js",
                "ckeditor5/": "https://cdn.ckeditor.com/ckeditor5/43.3.0/"
            }
        }
    </script>
    <script type="module" src="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/assets/js/plugins/ckeditor5/config.js"></script>
    <?php
} ?>

<script>
    var typeahead_opts = new Array();
    function pms_init_typeahead(input){
        var target = input.attr('rel');
        if(typeahead_opts[target]) {
            if (typeof typeahead_opts[target].limit === 'undefined') {
                typeahead_opts[target].limit = 10;
            }
            input.typeahead({
                highlight: true,
                minLength: 0
            }, typeahead_opts[target]);
        }
    }
    function pms_init_datepicker(input){
        var target = input.attr('rel');
        if(input.attr('readonly') != 'readonly'){
            $(input).datepicker({
                dateFormat: 'yy-mm-dd',
                minDate: null
            });
        }
    }
        
    $(function(){
        'use strict';
        
        $('.typeahead').each(function(){
            var input = $(this);
            var target = input.attr('rel');
        });

        const languageErrors = [];
        $('.form-language-tab').each(function () {
            const tab = $(this);
            const target = tab.attr('href') || '';
            if (!/^#lang_\d+$/.test(target)) return;

            const pane = $(target);
            const count = pane.find('[data-field-error]').filter(function () {
                return $(this).closest('.d-none').length === 0;
            }).length;
            if (count === 0) return;

            tab.addClass('language-tab-error')
                .attr('aria-invalid', 'true')
                .append($('<span>', {
                    class: 'badge rounded-pill language-error-count ms-1',
                    text: String(count)
                }));
            languageErrors.push({
                tab: tab,
                count: count,
                title: tab.attr('data-language-title') || ''
            });
        });

        if (languageErrors.length > 0) {
            const details = languageErrors.map(function (entry) {
                return entry.title + ' (' + entry.count + ')';
            }).join(', ');
            const alert = $('#form > .alert-container > .alert-danger').first();
            if (alert.length) {
                const summary = $('<div>', {
                    class: 'language-error-summary mt-2 fw-semibold'
                }).append($('<i>', {
                    class: 'fa-light fa-fw fa-language me-1',
                    'aria-hidden': 'true'
                })).append(document.createTextNode(details));
                const closeButton = alert.children('.btn-close').first();
                if (closeButton.length) summary.insertBefore(closeButton);
                else alert.append(summary);
                alert.show();
            }

            const firstTab = languageErrors[0].tab[0];
            if (window.bootstrap && bootstrap.Tab) {
                bootstrap.Tab.getOrCreateInstance(firstTab).show();
            } else {
                languageErrors[0].tab.trigger('click');
            }
        }

        $('.medias-gallery').each(function () {
            const gallery = $(this);
            const selectAll = gallery.find('.selectall-files');
            const files = gallery.find('input[name="multiple_file[]"]');
            if (!selectAll.length) return;

            const syncSelection = function () {
                const selected = files.filter(':checked').length;
                selectAll.prop('checked', files.length > 0 && selected === files.length);
                selectAll.prop('indeterminate', selected > 0 && selected < files.length);
            };

            selectAll.on('change', function () {
                files.prop('checked', this.checked);
                syncSelection();
            });
            files.on('change', syncSelection);
            syncSelection();
        });
        
        $('select[name="multiple_actions_file"]').on('change', function(){
            const action = $(this).val();
            if ((action === 'delete_multi_file' && confirm(window.DevCarlAdmin.messages.delete))
            || (action !== 'delete_multi_file' && confirm(window.DevCarlAdmin.messages.action))) {
                const form = $('#form');
                form.find('input[data-dynamic-action]').remove();
                $('<input>', {
                    type: 'hidden',
                    name: 'action',
                    value: action,
                    'data-dynamic-action': '1'
                }).appendTo(form);
                form.attr('action', 'module=' + encodeURIComponent(window.DevCarlAdmin.module) + '&view=form').trigger('submit');
            }
        });
        $('.btn-slide').on('click', function(){
            var library = $('#wrap-library');
            if($(this).hasClass('left')){
                $(this).removeClass('left').addClass('right');
                library.animate({
                    right:'0px'
                }, 1000);
            }else{
                $(this).removeClass('right').addClass('left');
                library.animate({
                    right:-library.width()+'px'
                }, 1000);
            }
            return false;
        });
        $('.js-confirm').on('click', function (event) {
            if (!window.confirm($(this).data('confirm') || '')) {
                event.preventDefault();
            }
        });
        
        $('.datepicker:not([readonly="readonly"])').each(function(){
            pms_init_datepicker($(this));
        });
            
        $('.add_option').on('click', function(){
            var list_id = $(this).attr('rel');
            $('#'+list_id+'_tmp > option:selected').remove().appendTo('#'+list_id);
            $('#'+list_id+' > option').prop('selected', true);
            return false;
            
        });
        $('.remove_option').on('click', function(){
            var list_id = $(this).attr('rel');
            $('#'+list_id+' > option:selected').remove().appendTo('#'+list_id+'_tmp');
            $('#'+list_id+' > option').prop('selected', true);
            return false;
        });

        const syncRelatedTableRanks = function (table) {
            table.find('tbody > tr').each(function (position) {
                $(this).find('.form-table-rank input').val(position + 1);
            });
        };

        $('.form-table-sortable').each(function () {
            const table = $(this);
            const body = table.children('tbody');
            body.sortable({
                axis: 'y',
                cancel: 'input, textarea, select, option',
                forcePlaceholderSize: true,
                handle: '.form-table-drag-handle',
                items: '> tr',
                placeholder: 'form-table-sortable-placeholder',
                helper: function (event, row) {
                    row.children().each(function () {
                        $(this).width($(this).width());
                    });
                    return row;
                },
                update: function () {
                    syncRelatedTableRanks(table);
                }
            });
            syncRelatedTableRanks(table);
        });

        $('#form').on('submit', function () {
            $('.form-table-sortable').each(function () {
                syncRelatedTableRanks($(this));
            });
        });

        var indexes = Array();
        $('.new_entry').on('click', function(){
            var table = $($(this).attr('href'));
            var row = $('tr', table);
            var index = row.length-1;
            var last_row = row.last();
            
            $('.typeahead', last_row).typeahead('destroy');
            $('.datepicker', last_row).datepicker('destroy').attr('id', '');
            row = last_row.clone();
            
            $('.typeahead', last_row).each(function(){
                pms_init_typeahead($(this));
            });
            $('.datepicker', last_row).each(function(){
                pms_init_datepicker($(this));
            });
            
            $('input, textarea', row).val('');
            $('select > option', row).prop('selected', false);
            $('checkbox, radio', row).prop('checked', false);
            
            $('input, textarea, select, checkbox, radio', row).each(function(){
                var old_name = $(this).attr('name');
                if(old_name !== undefined) $(this).attr('name', old_name.replace(/([a-zA-Z_0-9\[\]]+)\[([0-9]+)\](\[\])?/, '$1['+index+']$3'));
                var old_id = $(this).attr('id');
                if(old_id !== undefined) $(this).attr('id', old_id.replace(/([a-zA-Z_0-9]+)_([0-9]+)/, '$1_'+index));
                  
                if($(this).hasClass('typeahead')) pms_init_typeahead($(this));
                if($(this).hasClass('datepicker')) pms_init_datepicker($(this));
            });
            row.appendTo(table.children('tbody'));
            if (table.hasClass('form-table-sortable')) {
                table.children('tbody').sortable('refresh');
                syncRelatedTableRanks(table);
            }
            return false;
        });
        if($('textarea[data-editor="1"]').length){
            setTimeout(function(){
                $('.btn-slide').trigger('click');
            }, 800);
        }
        $('.tab-content').on('keyup', '.numeric > input', function(){
            let val = $(this).val().replace(',', '.');
			val = val.replace(/[^\d.-]/g, '');
			$(this).val(val);
		});
        $('.tab-content').on('blur', '.numeric > input', function(){
			var val = parseFloat($(this).val());
			if(isNaN(val)) val = '';
			$(this).val(val);
		});
    });
</script>

<?php
if(NB_FILES > 0 && ($adminContext->editAllowed || $adminContext->addAllowed)){ ?>

    <script src="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/assets/js/plugins/uploadifive/jquery.uploadifive.js"></script>
    <link href="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/assets/js/plugins/uploadifive/uploadifive.css" rel="stylesheet">
    <script src="<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/assets/js/toolMan.js"></script>
    <script>
        var dragsort = ToolMan.dragsort();
        var junkdrawer = ToolMan.junkdrawer();
        
        $(function() {
            'use strict';
            
            $('.files-list.sortable').each(function(){
                
                var id_list = $(this).attr('id');
                var lang = Number(String(id_list).replace(/^files_list_/, ''));
                if (!Number.isInteger(lang) || lang < 0 || window.DevCarlAdmin.itemId <= 0) return;
                
                dragsort.makeListSortable(document.getElementById(id_list), saveOrder);
                
                function saveOrder(item) {
                    var group = item.toolManDragGroup;
                    var id = group.element.parentNode.getAttribute('id');
                    if(id == null) return;
                    group.register('dragend', function(){
                        
                        var list = ToolMan.junkdrawer().serializeList(document.getElementById(id_list));
                        
                        $.ajax({
                            type: "POST",
                            url: '<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/xhr/order_medias',
                            data: {
                                list: list,
                                module: window.DevCarlAdmin.module,
                                item_id: window.DevCarlAdmin.itemId,
                                lang: lang,
                                prefix: 'file',
                                csrf_token: window.DevCarlAdmin.csrfToken
                            }
                        });
                    })
                }
            });
            
            <?php
            if(empty($_SESSION['msg_error'])){ ?>
                $.ajax({
                    type: 'POST',
                    url: '<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/xhr/clear_tmp',
                    data: {
                        dir: window.DevCarlAdmin.module,
                        module: window.DevCarlAdmin.module,
                        token: window.DevCarlAdmin.uploadToken,
                        csrf_token: window.DevCarlAdmin.csrfToken
                    },
                    success: function(data){
                        
                    }
                });
                <?php
            } ?>

            const showModuleMediaFeedback = function (input, type, message) {
                const container = $(input).closest('fieldset').find('.alert-container').first();
                if (!container.length) return;
                let alert = container.find('.alert').first();
                if (!alert.length) {
                    alert = $('<div>', {class: 'alert', role: 'alert'}).appendTo(container);
                }
                alert.removeClass('alert-info alert-warning alert-success alert-danger')
                    .addClass('alert-' + type + ' alert-dismissible fade show')
                    .empty()
                    .text(message)
                    .append($('<button>', {
                        type: 'button',
                        class: 'btn-close',
                        'data-bs-dismiss': 'alert',
                        'aria-label': 'Close'
                    }))
                    .show();
            };

            $(document).on('click', '.module-media-replace', function () {
                const input = $(this).siblings('.module-media-replace-input').get(0);
                if (input) input.click();
            });

            $(document).on('change', '.module-media-replace-input', function () {
                const input = this;
                const file = input.files && input.files[0];
                if (!file) return;
                if (!window.confirm(window.DevCarlAdmin.messages.mediaReplace + ' ?')) {
                    input.value = '';
                    return;
                }

                const button = $(input).siblings('.module-media-replace').first();
                const formData = new FormData();
                formData.append('csrf_token', window.DevCarlAdmin.csrfToken);
                formData.append('module', window.DevCarlAdmin.module);
                formData.append('item_id', String(input.dataset.itemId || window.DevCarlAdmin.itemId));
                formData.append('file_id', String(input.dataset.fileId || ''));
                formData.append('lang', String(input.dataset.lang || '0'));
                formData.append('upload', file);

                button.prop('disabled', true);
                showModuleMediaFeedback(input, 'warning', window.DevCarlAdmin.messages.mediaReplacing + ' ' + file.name);
                $.ajax({
                    type: 'POST',
                    url: window.DevCarlAdmin.baseUrl + '/xhr/module_media_replace',
                    data: formData,
                    processData: false,
                    contentType: false,
                    headers: {'X-Requested-With': 'XMLHttpRequest'},
                    dataType: 'json'
                }).done(function (response) {
                    const mediaId = Number(input.dataset.fileId || 0);
                    const cacheKey = Date.now();
                    $('.files-list li[data-media-file-id="' + mediaId + '"]').find('img, a.image-link').each(function () {
                        const attribute = this.tagName === 'IMG' ? 'src' : 'href';
                        const current = this.getAttribute(attribute);
                        if (!current) return;
                        const refreshed = new URL(current, window.location.href);
                        refreshed.searchParams.set('_media', String(cacheKey));
                        this.setAttribute(attribute, refreshed.toString());
                    });
                    if (response && response.metadata && response.metadata.filesize) {
                        $('.files-list li[data-media-file-id="' + mediaId + '"] .infos-file .filesize')
                            .text(response.metadata.filesize);
                    }
                    showModuleMediaFeedback(
                        input,
                        'success',
                        response && response.message
                            ? response.message
                            : window.DevCarlAdmin.messages.mediaReplaced
                    );
                }).fail(function (xhr) {
                    const response = xhr.responseJSON;
                    const message = response && response.error && response.error.message
                        ? response.error.message
                        : window.DevCarlAdmin.messages.mediaReplaceFailed;
                    showModuleMediaFeedback(input, 'danger', message);
                }).always(function () {
                    input.value = '';
                    button.prop('disabled', false);
                });
            });
            
            $('.file_upload').each(function(){
                
                var id = $(this).attr('id');
                var rel = $(this).attr('rel').split(',');
                var lang = rel[0];
                var max_file = rel[1];
                
                if(max_file > 10) max_file = 10;
                
                var container = $('#file_uploaded_' + lang);
                if($('.prev-file', container).length) container.slideDown();
                
                $('#'+id).uploadifive({
                    'formData'         : {
                        'csrf_token' : window.DevCarlAdmin.csrfToken,
                        'token' : window.DevCarlAdmin.uploadToken,
                        'module' : window.DevCarlAdmin.module,
                        'dir' : window.DevCarlAdmin.module,
                        'item_id' : window.DevCarlAdmin.itemId,
                        'lang' : lang
                    },
                    'headers' : { 'X-Requested-With' : 'XMLHttpRequest' },
                    'buttonText'     : window.DevCarlAdmin.messages.chooseFileHtml,
                    'fileTypeDesc'     : 'Files',
                    'fileTypeExts'     : '<?php foreach (array_keys($adminContext->allowableExts) as $file_ext) echo "*." . $file_ext . ";*." . mb_strtoupper($file_ext, "UTF-8") . ";"; ?>',
                    'multi'            : (max_file > 1),
                    'queueSizeLimit': max_file,
                    'uploadLimit'     : max_file,
                    'queueID'        : 'file_upload_'+lang+'-queue',
                    'uploadScript'     : '<?php echo DOCBASE . PMS_ADMIN_FOLDER; ?>/xhr/uploadifive',
                    'onUploadComplete' : function(file, data, response) {

                        data = data.split('|');

                        if ($('.prev-file', container).length == 0) {
                            container.slideDown();
                        }

                        var filename = data[0].substring(data[0].lastIndexOf('/') + 1);
                        var ext = filename.substring(filename.lastIndexOf('.') + 1).toLowerCase();

                        if (data[2] == 0 && data[3] == 0) {

                            var icon = '';

                            switch (ext) {
                                <?php
                                foreach($adminContext->allowableExts as $file_ext => $icon) {
                                    echo "case '" . $file_ext . "' : icon = '" . $icon . "'; break;\n";
                                } ?>
                            }

                            container.append(
                                '<div class="prev-file card float-start me-3" style="width: 18rem;">' +
                                '<i class="fa-regular fa-' + icon + '"></i>' +
                                '<div class="card-body">' +
                                filename.substring(0, filename.lastIndexOf('.')).substring(0, 15) + '...' + ext + 
                                '<br>' + data[1] + 
                                '</div></div>'
                            );

                        } else {
                            container.append(
                                '<div class="prev-file card float-start me-3" style="width: 18rem;">' +
                                '<img src="' + data[0] + '" class="card-img-top">' +
                                '<div class="card-body">' +
                                filename.substring(0, filename.lastIndexOf('.')).substring(0, 15) + '...' + ext +
                                '<br>' + data[1] + ' | ' + data[2] + ' x ' + data[3] +
                                '</div></div>'
                            );
                        }

                        if ($('.prev-file', container).length == 1) {
                            container.slideDown();
                        }
                    }
                });
            });
        });
    </script>
    <?php
} ?>
</head>
