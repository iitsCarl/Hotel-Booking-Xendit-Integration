(function () {
    'use strict';

    const config = window.DevCarlAdmin || {};
    const messages = config.messages || {};

    function isExternalFileTransfer(dataTransfer) {
        if (!dataTransfer) return false;
        const types = Array.from(dataTransfer.types || []);
        return types.includes('Files')
            && !types.some(type => ['text/html', 'text/uri-list', 'text/plain'].includes(type));
    }

    function request(action, values, file) {
        const body = new FormData();
        body.set('library_action', action);
        body.set('module', config.module || 'media');
        body.set('csrf_token', config.csrfToken || '');
        Object.entries(values || {}).forEach(function (entry) { body.set(entry[0], entry[1]); });
        if (file) body.set('upload', file);
        return fetch(config.baseUrl + '/xhr/media_library', {
            method: 'POST', credentials: 'same-origin', body: body,
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        }).then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok || data.error) throw new Error(data.error?.message || messages.mediaLibraryError || 'Media library request failed');
                return data;
            });
        });
    }

    class MediaLibraryBrowser {
        constructor(root, options) {
            this.root = root;
            this.root._devcarlMediaBrowser = this;
            this.options = Object.assign({type: 'image', folderId: 0, manage: false, selectable: true, onSelect: null}, options || {});
            this.permissions = Object.assign({add: true, edit: true, delete: true, upload: true}, config.permissions || {});
            this.folderId = Number(this.options.folderId) || 0;
            this.parentFolderId = 0;
            this.requestId = 0;
            this.pendingFeedback = null;
            this.build();
            this.load();
        }

        build() {
            this.root.innerHTML = '<section class="media-library-workspace">' +
                '<div class="media-browser-toolbar module-listing-toolbar">' +
                '<div class="media-library-search-form module-listing-filters" role="search">' +
                '<input type="search" class="form-control form-control-sm module-listing-search-input media-library-search">' +
                (this.options.type === 'all' ? '<select class="form-select form-select-sm media-library-type"><option value="all">' + (messages.all || 'All') + '</option><option value="image">' + (messages.images || 'Images') + '</option><option value="other">' + (messages.documents || 'Documents') + '</option></select>' : '') +
                (this.options.manage ? '<select class="form-select form-select-sm media-library-usage"><option value="all"></option><option value="used"></option><option value="unused"></option></select>' : '') +
                '<button type="button" class="btn btn-outline-secondary btn-sm media-library-clear d-none" aria-label="Clear"><i class="fa-light fa-xmark"></i></button>' +
                '<button type="button" class="btn btn-secondary btn-sm module-listing-search-button media-library-search-button"></button></div>' +
                (this.permissions.upload ? '<label class="btn btn-primary btn-sm mb-0 media-library-upload-label"><input type="file" class="d-none media-library-upload" multiple></label>' : '') +
                '</div>' +
                (this.permissions.upload && messages.uploadLimits ? '<div class="alert alert-info media-upload-limits" role="note"><i class="fa-light fa-fw fa-file-arrow-up" aria-hidden="true"></i> <span></span></div>' : '') +
                '<div class="media-library-context">' +
                '<div class="media-library-location"><button type="button" class="btn btn-outline-secondary btn-sm media-library-back d-none"><i class="fa-light fa-arrow-left" aria-hidden="true"></i><span></span></button><nav aria-label="breadcrumb"><ol class="breadcrumb media-library-breadcrumb"></ol></nav></div>' +
                (this.options.manage ? '<div class="media-library-management">' + (this.permissions.add ? '<div class="input-group input-group-sm media-folder-create"><input type="text" class="form-control form-control-sm media-folder-name" maxlength="120"><button type="button" class="btn btn-outline-primary btn-sm media-folder-create-button"><i class="fa-light fa-folder-plus"></i></button></div>' : '<span></span>') + (this.permissions.delete ? '<button type="button" class="btn btn-sm btn-outline-danger media-folder-delete d-none"><i class="fa-light fa-trash"></i></button>' : '') + '</div>' : '') +
                '</div>' +
                (this.options.manage ? '<div class="media-library-bulk"><label class="form-check mb-0"><input type="checkbox" class="form-check-input media-select-all"> <span class="form-check-label"></span></label><span class="badge bg-secondary media-selected-count">0</span><select class="form-select form-select-sm media-bulk-action"><option value=""></option><option value="move"></option>' + (this.permissions.delete ? '<option value="delete"></option>' : '') + '</select><select class="form-select form-select-sm media-bulk-folder d-none"></select><button type="button" class="btn btn-sm btn-secondary media-bulk-apply" disabled><i class="fa-light fa-check"></i></button></div>' : '') +
                '<div class="media-library-feedback" aria-live="polite"><div class="alert alert-success alert-dismissible d-none" role="alert"><span class="media-feedback-content"></span><button type="button" class="btn-close" aria-label="Close"></button></div><div class="alert alert-warning alert-dismissible d-none" role="status"><span class="media-feedback-content"></span><button type="button" class="btn-close" aria-label="Close"></button></div><div class="alert alert-danger alert-dismissible d-none" role="alert"><span class="media-feedback-content"></span><button type="button" class="btn-close" aria-label="Close"></button></div></div>' +
                '<div class="media-library-status text-muted mb-2" aria-live="polite"></div>' +
                '<div class="media-library-sections"><section class="media-library-folders-section d-none"><div class="media-library-section-header"><h3 class="media-library-section-title"></h3><span class="media-library-section-count media-library-folders-count">0</span></div><div class="media-library-grid media-library-folder-grid"></div></section>' +
                '<section class="media-library-files-section d-none"><div class="media-library-section-header"><h3 class="media-library-section-title"></h3><span class="media-library-section-count media-library-files-count">0</span></div><div class="media-library-grid media-library-file-grid"></div></section></div></section>';
            this.search = this.root.querySelector('.media-library-search');
            this.search.placeholder = messages.mediaLibrarySearch || 'Search media…';
            this.root.querySelector('.media-library-search-button').textContent = messages.mediaLibrarySearchButton || 'Search';
            const uploadLimits = this.root.querySelector('.media-upload-limits span');
            if (uploadLimits) uploadLimits.textContent = messages.uploadLimits;
            this.root.querySelector('.media-library-folders-section .media-library-section-title').textContent = messages.mediaFolders || 'Folders';
            this.root.querySelector('.media-library-files-section .media-library-section-title').textContent = messages.files || 'Files';
            const back = this.root.querySelector('.media-library-back');
            back.lastElementChild.textContent = messages.mediaBack || 'Back';
            back.addEventListener('click', () => this.load(this.parentFolderId));
            this.root.querySelectorAll('.media-library-feedback .btn-close').forEach(button => {
                button.addEventListener('click', () => button.closest('.alert').classList.add('d-none'));
            });
            const upload = this.root.querySelector('.media-library-upload');
            if (upload) {
                upload.accept = this.options.type === 'image' ? 'image/*' : '';
                this.root.querySelector('.media-library-upload-label').append(document.createTextNode(' ' + (messages.mediaLibraryUpload || 'Upload a file')));
                upload.addEventListener('change', event => this.uploadFiles(Array.from(event.target.files || []), event.target));
                this.root.addEventListener('dragstart', event => {
                    if (event.target.closest('.media-library-item, .media-folder-item')) event.preventDefault();
                });
                this.root.addEventListener('dragover', event => {
                    if (!isExternalFileTransfer(event.dataTransfer)) return;
                    event.preventDefault(); this.root.classList.add('media-library-dragging');
                });
                this.root.addEventListener('dragleave', event => { if (!this.root.contains(event.relatedTarget)) this.root.classList.remove('media-library-dragging'); });
                this.root.addEventListener('drop', event => {
                    event.preventDefault();
                    this.root.classList.remove('media-library-dragging');
                    if (!isExternalFileTransfer(event.dataTransfer)) return;
                    this.uploadFiles(Array.from(event.dataTransfer.files || []));
                });
            }
            this.root.querySelector('.media-library-search-button').addEventListener('click', () => this.load());
            this.search.addEventListener('keydown', event => {
                if (event.key !== 'Enter') return;
                event.preventDefault(); this.load();
            });
            const clear = this.root.querySelector('.media-library-clear');
            clear.title = messages.clear || 'Clear';
            clear.addEventListener('click', () => { this.search.value = ''; clear.classList.add('d-none'); this.load(); this.search.focus(); });
            this.search.addEventListener('input', () => clear.classList.toggle('d-none', this.search.value === ''));
            this.root.querySelector('.media-library-type')?.addEventListener('change', () => this.load());
            const usage = this.root.querySelector('.media-library-usage');
            if (usage) {
                usage.options[0].textContent = messages.mediaUsageAll || 'All media';
                usage.options[1].textContent = messages.mediaUsageUsed || 'Used';
                usage.options[2].textContent = messages.mediaUsageUnused || 'Unused';
                usage.addEventListener('change', () => this.load());
            }
            if (this.options.manage && this.permissions.add) {
                const name = this.root.querySelector('.media-folder-name');
                name.placeholder = messages.mediaNewFolder || 'New folder name';
                const create = this.root.querySelector('.media-folder-create-button');
                create.append(document.createTextNode(' ' + (messages.mediaCreateHere || 'Create here')));
                create.addEventListener('click', () => this.createFolder());
            }
            if (this.options.manage && this.permissions.delete) {
                const remove = this.root.querySelector('.media-folder-delete');
                remove.append(document.createTextNode(' ' + (messages.mediaDeleteFolder || 'Delete folder')));
                remove.addEventListener('click', () => this.deleteFolder());
            }
            if (this.options.manage) {
                this.root.querySelector('.media-select-all').nextElementSibling.textContent = messages.selectAll || 'Select all';
                const action = this.root.querySelector('.media-bulk-action');
                action.options[0].textContent = messages.actions || 'Actions';
                action.querySelector('[value="move"]').textContent = messages.mediaMove || 'Move media';
                if (action.querySelector('[value="delete"]')) action.querySelector('[value="delete"]').textContent = messages.delete || 'Delete';
                action.addEventListener('change', () => this.updateBulkControls());
                this.root.querySelector('.media-select-all').addEventListener('change', event => {
                    this.root.querySelectorAll('.media-card-select').forEach(checkbox => { checkbox.checked = event.target.checked; });
                    this.updateBulkControls();
                });
                this.root.querySelector('.media-bulk-apply').title = messages.apply || 'Apply';
                this.root.querySelector('.media-bulk-apply').addEventListener('click', () => this.applyBulkAction());
            }
        }

        currentType() {
            return this.root.querySelector('.media-library-type')?.value || this.options.type;
        }

        load(folderId, feedback) {
            if (folderId !== undefined) this.folderId = Number(folderId) || 0;
            if (feedback) this.pendingFeedback = feedback;
            const requestId = ++this.requestId;
            this.root.setAttribute('aria-busy', 'true');
            this.root.querySelector('.media-library-search-button').disabled = true;
            if (!this.pendingFeedback) this.setStatus(messages.mediaLibraryLoading || 'Loading…');
            request('list', {query: this.search.value, type: this.currentType(), folder_id: this.folderId, usage: this.root.querySelector('.media-library-usage')?.value || 'all'})
                .then(data => { if (this.root._devcarlMediaBrowser === this && requestId === this.requestId) this.render(data); })
                .catch(error => { if (this.root._devcarlMediaBrowser === this && requestId === this.requestId) { this.setLoading(false); this.setStatus(error.message, 'danger'); } });
        }

        render(data) {
            this.setLoading(false);
            this.folderId = Number(data.folder_id) || 0;
            this.parentFolderId = Number(data.parent_folder_id) || 0;
            this.allFolders = data.all_folders || [];
            this.renderBreadcrumbs(data.breadcrumbs || []);
            const folderSection = this.root.querySelector('.media-library-folders-section');
            const fileSection = this.root.querySelector('.media-library-files-section');
            const folderGrid = folderSection.querySelector('.media-library-folder-grid');
            const fileGrid = fileSection.querySelector('.media-library-file-grid');
            folderGrid.replaceChildren(); fileGrid.replaceChildren();
            (data.folders || []).forEach(folder => folderGrid.appendChild(this.folderCard(folder)));
            (data.items || []).forEach(item => fileGrid.appendChild(this.mediaCard(item, data.all_folders || [])));
            folderSection.classList.toggle('d-none', folderGrid.children.length === 0);
            fileSection.classList.toggle('d-none', fileGrid.children.length === 0);
            this.root.querySelector('.media-library-folders-count').textContent = folderGrid.children.length;
            this.root.querySelector('.media-library-files-count').textContent = fileGrid.children.length;
            const back = this.root.querySelector('.media-library-back');
            back.classList.toggle('d-none', this.folderId === 0);
            back.disabled = this.folderId === 0;
            if (this.options.manage) {
                this.root.querySelector('.media-select-all').checked = false;
                this.populateBulkFolders(this.allFolders);
                this.updateBulkControls();
            }
            this.root.querySelector('.media-folder-delete')?.classList.toggle('d-none', this.folderId === 0);
            this.setStatus(folderGrid.children.length || fileGrid.children.length ? '' : (messages.mediaLibraryEmpty || 'No media found.'));
            if (this.pendingFeedback) {
                const feedback = this.pendingFeedback;
                this.pendingFeedback = null;
                this.setStatus(feedback.message, feedback.type);
            }
            if (this.options.manage && window.jQuery?.fn?.magnificPopup) {
                window.jQuery(fileGrid).find('a.image-link').magnificPopup({type: 'image', mainClass: 'mfp-with-zoom', gallery: {enabled: true}, zoom: {enabled: true}});
            }
        }

        renderBreadcrumbs(breadcrumbs) {
            const list = this.root.querySelector('.media-library-breadcrumb');
            list.replaceChildren(this.breadcrumb(messages.mediaRoot || 'Root', 0, this.folderId === 0));
            breadcrumbs.forEach((folder, index) => list.appendChild(this.breadcrumb(folder.name, folder.id, index === breadcrumbs.length - 1)));
        }

        breadcrumb(label, id, active) {
            const item = document.createElement('li');
            item.className = 'breadcrumb-item' + (active ? ' active' : '');
            if (active) item.textContent = label;
            else {
                const button = document.createElement('button');
                button.type = 'button'; button.className = 'btn btn-link p-0'; button.textContent = label;
                button.addEventListener('click', () => this.load(id));
                item.appendChild(button);
            }
            return item;
        }

        folderCard(folder) {
            const button = document.createElement('button');
            button.type = 'button'; button.className = 'card media-folder-item text-start';
            button.innerHTML = '<span class="media-folder-preview d-flex align-items-center justify-content-center"><i class="fa-solid fa-folder"></i></span><span class="card-body p-2 text-center text-truncate d-block"></span>';
            button.lastElementChild.textContent = folder.name;
            button.addEventListener('click', () => this.load(folder.id));
            return button;
        }

        mediaCard(item, allFolders) {
            const card = document.createElement(this.options.selectable ? 'button' : 'article');
            if (this.options.selectable) card.type = 'button';
            card.className = 'card media-library-item media-manager-item text-start';
            if (this.options.manage) {
                const selection = document.createElement('input');
                selection.type = 'checkbox'; selection.className = 'form-check-input media-card-select'; selection.value = item.id;
                selection.title = messages.select || 'Select';
                selection.addEventListener('change', () => this.updateBulkControls());
                card.appendChild(selection);
            }
            let preview;
            if (item.type === 'image') {
                preview = document.createElement(this.options.manage ? 'a' : 'img');
                if (this.options.manage) { preview.href = item.optimized_preview_url || item.preview_url || item.optimized_url || item.url; preview.className = 'image-link'; preview.title = item.label || item.filename; preview.innerHTML = '<img class="card-img-top">'; preview.firstChild.src = item.optimized_thumbnail_versioned || item.thumbnail_versioned || item.optimized_thumbnail || item.thumbnail; preview.firstChild.alt = item.label || item.filename; }
                else { preview.src = item.optimized_thumbnail_versioned || item.thumbnail_versioned || item.optimized_thumbnail || item.thumbnail; preview.alt = item.label || item.filename; preview.className = 'card-img-top'; }
            } else {
                preview = document.createElement(this.options.manage ? 'a' : 'span');
                if (this.options.manage) { preview.href = item.url; preview.target = '_blank'; preview.rel = 'noopener'; }
                preview.className = 'media-library-document d-flex flex-column align-items-center justify-content-center text-decoration-none';
                preview.innerHTML = '<i class="fa-light fa-file fa-3x"></i><span class="mt-2 text-uppercase"></span>';
                preview.lastElementChild.textContent = item.extension || '';
            }
            const body = document.createElement('span');
            body.className = 'card-body p-3 d-block';
            if (this.options.manage && this.permissions.edit) {
                const label = document.createElement('input');
                label.type = 'text'; label.className = 'form-control form-control-sm media-card-label';
                label.placeholder = messages.label || 'Label'; label.value = item.label || '';
                label.addEventListener('change', () => request('media_label', {file_id: item.file_id, label: label.value}).then(() => this.setStatus(messages.saved || 'Saved', 'success')).catch(error => this.setStatus(error.message, 'danger')));
                body.appendChild(label);
            } else {
                const label = document.createElement('span');
                label.className = 'media-card-label-text text-truncate d-block'; label.textContent = item.label || item.filename;
                body.appendChild(label);
            }
            const filename = document.createElement('span');
            filename.className = 'media-card-filename small text-truncate d-block mt-2'; filename.title = item.filename; filename.textContent = item.filename;
            const metadata = document.createElement('span');
            metadata.className = 'media-card-metadata small text-muted d-block';
            metadata.textContent = (item.type === 'image' && item.width && item.height ? item.width + ' × ' + item.height + ' | ' : '') + (item.filesize || '');
            body.append(filename, metadata);
            if (this.options.manage) {
                const usage = document.createElement('button');
                usage.type = 'button';
                usage.className = 'btn btn-sm mt-2 media-usage-button ' + (item.usage_count ? 'btn-outline-primary' : 'btn-outline-secondary');
                usage.innerHTML = '<i class="fa-light ' + (item.usage_count ? 'fa-link' : 'fa-link-slash') + '"></i> <span></span>';
                usage.lastElementChild.textContent = item.usage_count
                    ? item.usage_count + ' ' + (messages.mediaUsages || 'usage(s)')
                    : (messages.mediaUnused || 'Unused');
                usage.disabled = !item.usage_count;
                if (item.usage_count) usage.addEventListener('click', () => this.showUsages(item));
                body.appendChild(usage);
            }
            card.append(preview, body);
            if (this.options.selectable) card.addEventListener('click', () => { if (typeof this.options.onSelect === 'function') this.options.onSelect(item); });
            if (this.options.manage) card.appendChild(this.mediaActions(item, allFolders));
            return card;
        }

        mediaActions(item, folders) {
            const actions = document.createElement('div'); actions.className = 'media-card-actions px-3 pb-3';
            actions.innerHTML = '<a class="media-action-icon" download><i class="fa-light fa-fw fa-download"></i></a><button type="button" class="btn-reset media-action-icon media-copy-link"><i class="fa-light fa-fw fa-link text-primary"></i></button>' + (item.type === 'image' && this.permissions.edit ? '<button type="button" class="btn-reset media-action-icon media-focal-point"><i class="fa-light fa-fw fa-crosshairs text-primary"></i></button>' : '') + (this.permissions.edit && this.permissions.upload ? '<button type="button" class="btn-reset media-action-icon media-replace"><i class="fa-light fa-fw fa-file-pen text-primary"></i></button><input type="file" class="d-none media-replace-input">' : '') + '<span class="dropdown"><button type="button" class="btn-reset media-action-icon media-folder-menu" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-light fa-fw fa-folder-tree text-primary"></i></button><ul class="dropdown-menu dropdown-menu-end"></ul></span>' + (this.permissions.delete ? '<button type="button" class="btn-reset media-action-icon media-delete"><i class="fa-light fa-fw fa-trash-alt text-danger"></i></button>' : '');
            actions.querySelector('a').href = item.original_url || item.url;
            actions.querySelector('a').title = messages.download || 'Download';
            actions.querySelector('.media-copy-link').title = messages.copyLink || 'Copy link';
            const focalPoint = actions.querySelector('.media-focal-point');
            if (focalPoint) {
                focalPoint.title = messages.mediaFocalPoint || 'Set focal point';
                focalPoint.disabled = item.focal_point_available === false;
                focalPoint.addEventListener('click', () => this.showFocalPoint(item));
            }
            const replace = actions.querySelector('.media-replace');
            if (replace) {
                const input = actions.querySelector('.media-replace-input');
                replace.title = messages.mediaReplace || 'Replace file';
                input.accept = '.' + item.extension;
                replace.addEventListener('click', () => input.click());
                input.addEventListener('change', () => this.replaceMedia(item, input, replace));
            }
            actions.querySelector('.media-folder-menu').title = messages.mediaMove || 'Move media';
            if (this.permissions.delete) {
                const remove = actions.querySelector('.media-delete');
                remove.title = messages.delete || 'Delete';
                remove.addEventListener('click', () => this.deleteSelected([item.id]));
            }
            actions.querySelector('.media-copy-link').addEventListener('click', () => navigator.clipboard.writeText(new URL(item.url, window.location.origin).href).then(() => this.setStatus(messages.copied || 'Copied!', 'success')).catch(error => this.setStatus(error.message, 'danger')));
            const menu = actions.querySelector('.dropdown-menu');
            [{id: 0, name: messages.mediaRoot || 'Root', depth: 0}].concat(folders).forEach(folder => {
                const listItem = document.createElement('li');
                const move = document.createElement('button');
                move.type = 'button'; move.className = 'dropdown-item';
                move.disabled = Number(item.folder_id || 0) === Number(folder.id);
                move.textContent = '— '.repeat(folder.depth || 0) + folder.name;
                move.addEventListener('click', () => request('media_move', {media_id: item.id, folder_id: folder.id}).then(() => this.load()).catch(error => this.setStatus(error.message, 'danger')));
                listItem.appendChild(move); menu.appendChild(listItem);
            });
            return actions;
        }

        replaceMedia(item, input, button) {
            const file = input.files?.[0];
            if (!file) return;
            const confirmTemplate = messages.mediaReplaceConfirm || 'Replace this file while preserving its %s usage(s)?';
            if (!window.confirm(confirmTemplate.replace('%s', Number(item.usage_count || 0)))) {
                input.value = ''; return;
            }
            button.disabled = true;
            this.setStatus((messages.mediaReplacing || 'Replacement in progress…') + ' ' + file.name, 'warning');
            request('media_replace', {media_id: item.id}, file)
                .then(() => this.load(undefined, {type: 'success', message: messages.mediaReplaced || 'The media file has been replaced successfully.'}))
                .catch(error => this.setStatus(error.message, 'danger'))
                .finally(() => { input.value = ''; button.disabled = false; });
        }

        showFocalPoint(item) {
            let focalModal = document.getElementById('media-focal-point-modal');
            if (!focalModal) {
                focalModal = document.createElement('div');
                focalModal.id = 'media-focal-point-modal'; focalModal.className = 'modal fade'; focalModal.tabIndex = -1;
                focalModal.innerHTML = '<div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p class="text-muted media-focal-help"></p><div class="media-focal-stage"><img alt=""><span class="media-focal-marker" aria-hidden="true"><i class="fa-solid fa-crosshairs"></i></span></div><output class="media-focal-coordinates small text-muted d-block text-center mt-2"></output></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary media-focal-reset"></button><button type="button" class="btn btn-primary media-focal-save"></button></div></div></div>';
                document.body.appendChild(focalModal);
            }
            focalModal.querySelector('.modal-title').textContent = messages.mediaFocalPoint || 'Set focal point';
            focalModal.querySelector('.media-focal-help').textContent = messages.mediaFocalHelp || 'Click the most important area of the image.';
            focalModal.querySelector('.media-focal-reset').textContent = messages.reset || 'Reset';
            focalModal.querySelector('.media-focal-save').textContent = messages.save || 'Save';
            const image = focalModal.querySelector('img');
            const stage = focalModal.querySelector('.media-focal-stage');
            const marker = focalModal.querySelector('.media-focal-marker');
            const coordinates = focalModal.querySelector('.media-focal-coordinates');
            let x = Number(item.focal_x ?? 50); let y = Number(item.focal_y ?? 50);
            const positionMarker = () => {
                marker.style.left = x + '%'; marker.style.top = y + '%';
                coordinates.textContent = 'X ' + x.toFixed(1) + '% · Y ' + y.toFixed(1) + '%';
            };
            image.src = item.optimized_preview_url || item.preview_url || item.optimized_url || item.url; image.alt = item.label || item.filename; positionMarker();
            stage.onclick = event => {
                const rect = image.getBoundingClientRect();
                if (!rect.width || !rect.height) return;
                x = Math.max(0, Math.min(100, (event.clientX - rect.left) * 100 / rect.width));
                y = Math.max(0, Math.min(100, (event.clientY - rect.top) * 100 / rect.height));
                positionMarker();
            };
            focalModal.querySelector('.media-focal-reset').onclick = () => { x = 50; y = 50; positionMarker(); };
            focalModal.querySelector('.media-focal-save').onclick = () => {
                request('media_focal_point', {file_id: item.file_id, x: x.toFixed(2), y: y.toFixed(2)})
                    .then(() => { item.focal_x = x; item.focal_y = y; bootstrap.Modal.getInstance(focalModal)?.hide(); this.setStatus(messages.saved || 'Saved', 'success'); })
                    .catch(error => this.setStatus(error.message, 'danger'));
            };
            bootstrap.Modal.getOrCreateInstance(focalModal).show();
        }

        showUsages(item) {
            let usageModal = document.getElementById('media-usage-modal');
            if (!usageModal) {
                usageModal = document.createElement('div');
                usageModal.id = 'media-usage-modal'; usageModal.className = 'modal fade'; usageModal.tabIndex = -1;
                usageModal.innerHTML = '<div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="list-group media-usage-list"></div></div></div></div>';
                document.body.appendChild(usageModal);
            }
            usageModal.querySelector('.modal-title').textContent = (messages.mediaUsagesTitle || 'Contents using') + ' “' + (item.label || item.filename) + '”';
            const list = usageModal.querySelector('.media-usage-list');
            list.replaceChildren();
            (item.usages || []).forEach(usage => {
                const link = document.createElement('a');
                link.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-3';
                link.href = config.baseUrl + '/module=' + encodeURIComponent(usage.module) + '&view=form&id=' + Number(usage.item_id);
                const label = document.createElement('span');
                label.textContent = usage.label || usage.module + ' #' + usage.item_id;
                const detail = document.createElement('small');
                detail.className = 'text-muted'; detail.textContent = usage.module + ' · ' + usage.field;
                link.append(label, detail); list.appendChild(link);
            });
            bootstrap.Modal.getOrCreateInstance(usageModal).show();
        }

        selectedIds() {
            return Array.from(this.root.querySelectorAll('.media-card-select:checked')).map(checkbox => Number(checkbox.value)).filter(Boolean);
        }

        populateBulkFolders(folders) {
            const select = this.root.querySelector('.media-bulk-folder');
            select.replaceChildren(new Option(messages.mediaRoot || 'Root', '0'));
            folders.forEach(folder => select.appendChild(new Option('— '.repeat(folder.depth || 0) + folder.name, String(folder.id))));
        }

        updateBulkControls() {
            const ids = this.selectedIds();
            const action = this.root.querySelector('.media-bulk-action').value;
            this.root.querySelector('.media-selected-count').textContent = ids.length;
            this.root.querySelector('.media-bulk-folder').classList.toggle('d-none', action !== 'move');
            this.root.querySelector('.media-bulk-apply').disabled = ids.length === 0 || !action;
            const all = this.root.querySelectorAll('.media-card-select');
            const selectAll = this.root.querySelector('.media-select-all');
            selectAll.checked = all.length > 0 && ids.length === all.length;
            selectAll.indeterminate = ids.length > 0 && ids.length < all.length;
        }

        applyBulkAction() {
            const ids = this.selectedIds();
            const action = this.root.querySelector('.media-bulk-action').value;
            if (action === 'delete') return this.deleteSelected(ids);
            if (action === 'move') {
                const folderId = this.root.querySelector('.media-bulk-folder').value;
                request('media_bulk_move', {media_ids: JSON.stringify(ids), folder_id: folderId}).then(() => this.load()).catch(error => this.setStatus(error.message, 'danger'));
            }
        }

        deleteSelected(ids) {
            if (!ids.length || !window.confirm(messages.deleteFileConfirm || 'Delete the selected media?')) return;
            request('media_delete', {media_ids: JSON.stringify(ids)}).then(() => this.load()).catch(error => this.setStatus(error.message, 'danger'));
        }

        uploadFiles(files, input) {
            if (!files.length || this.uploading) return;
            this.uploading = true;
            const uploadControl = this.root.querySelector('.media-library-upload');
            const uploadLabel = this.root.querySelector('.media-library-upload-label');
            if (uploadControl) uploadControl.disabled = true;
            uploadLabel?.classList.add('disabled');
            let chain = Promise.resolve();
            files.forEach((file, index) => { chain = chain.then(() => {
                this.setStatus((messages.mediaLibraryUploading || 'Uploading…') + ' (' + (index + 1) + '/' + files.length + ') ' + file.name, 'warning');
                return request('upload', {type: this.currentType(), folder_id: this.folderId}, file);
            }); });
            chain.then(() => {
                if (input) input.value = '';
                const template = messages.mediaLibraryUploaded || '%s file(s) imported successfully.';
                this.load(undefined, {type: 'success', message: template.replace('%s', files.length)});
            }).catch(error => { if (input) input.value = ''; this.setStatus(error.message, 'danger'); }).finally(() => {
                this.uploading = false;
                if (uploadControl) uploadControl.disabled = false;
                uploadLabel?.classList.remove('disabled');
            });
        }

        createFolder() {
            const input = this.root.querySelector('.media-folder-name');
            if (!input.value.trim()) return input.focus();
            request('folder_create', {name: input.value.trim(), parent_id: this.folderId}).then(() => { input.value = ''; this.load(); }).catch(error => this.setStatus(error.message, 'danger'));
        }

        deleteFolder() {
            if (!window.confirm(messages.mediaDeleteFolderConfirm || 'Delete this empty folder?')) return;
            request('folder_delete', {folder_id: this.folderId}).then(() => this.load(this.parentFolderId)).catch(error => this.setStatus(error.message, 'danger'));
        }

        setLoading(loading) {
            this.root.setAttribute('aria-busy', loading ? 'true' : 'false');
            this.root.querySelector('.media-library-search-button').disabled = loading;
        }

        setStatus(value, type) {
            const status = this.root.querySelector('.media-library-status');
            const success = this.root.querySelector('.alert-success');
            const warning = this.root.querySelector('.alert-warning');
            const danger = this.root.querySelector('.alert-danger');
            [success, warning, danger].forEach(alert => {
                alert.classList.add('d-none');
                alert.querySelector('.media-feedback-content').replaceChildren();
            });
            if (type === 'success' || type === 'warning' || type === 'danger') {
                status.textContent = '';
                const alert = type === 'success' ? success : (type === 'warning' ? warning : danger);
                const content = alert.querySelector('.media-feedback-content');
                const icon = document.createElement('i');
                icon.className = type === 'success' ? 'fa-light fa-circle-check' : (type === 'warning' ? 'fa-light fa-spinner fa-spin' : 'fa-light fa-triangle-exclamation');
                const text = document.createElement('span');
                text.textContent = String(value);
                content.append(icon, text); alert.classList.remove('d-none');
                return;
            }
            status.textContent = value;
        }
    }

    let modal;
    let bootstrapModal;
    let resolver;
    function open(options) {
        if (!modal) {
            modal = document.createElement('div'); modal.className = 'modal fade'; modal.tabIndex = -1;
            modal.innerHTML = '<div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5"></h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="media-library-browser"></div></div></div></div>';
            modal.querySelector('.modal-title').textContent = messages.mediaLibraryTitle || 'Media library';
            document.body.appendChild(modal); bootstrapModal = new bootstrap.Modal(modal);
            modal.addEventListener('hidden.bs.modal', () => { if (resolver) resolver(null); resolver = null; });
        }
        if (resolver) resolver(null);
        // Discard listeners registered by the previous modal session before
        // mounting a fresh browser. Reusing the root duplicates drop uploads.
        const browserRoot = document.createElement('div');
        browserRoot.className = 'media-library-browser';
        modal.querySelector('.modal-body').replaceChildren(browserRoot);
        new MediaLibraryBrowser(browserRoot, {type: options?.type === 'all' ? 'all' : 'image', selectable: true, onSelect: item => { const resolve = resolver; resolver = null; bootstrapModal.hide(); if (resolve) resolve(item); }});
        bootstrapModal.show();
        setTimeout(() => browserRoot.querySelector('.media-library-search')?.focus(), 150);
        return new Promise(resolve => { resolver = resolve; });
    }

    window.DevCarlMediaLibrary = Object.freeze({open: open, mount: (root, options) => new MediaLibraryBrowser(root, options)});
    document.querySelectorAll('[data-media-library-manager]').forEach(root => window.DevCarlMediaLibrary.mount(root, {type: 'all', manage: true, selectable: false, folderId: root.dataset.folderId || 0}));
}());
