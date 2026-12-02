(function () {
    'use strict';

    const config = window.DevCarlWidgetAdmin || {};
    const messages = config.messages || {};

    const onReady = function (callback) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', callback, {once: true});
        } else {
            callback();
        }
    };

    onReady(function () {
        const form = document.getElementById('form');
        if (!form) return;

        const typeSelect = form.querySelector('select[name^="widget_type_"]');
        const slotSelect = form.querySelector('select[name^="widget_pos_"]');
        const pageSelect = form.querySelector('select[name^="widget_pages_"]:not([name*="_tmp"])');
        const pageSourceSelect = form.querySelector('select[name^="widget_pages_"][name*="_tmp"]');
        const allPagesControls = Array.from(form.querySelectorAll('input[name^="widget_allpages_"]'));
        const showTitleControls = Array.from(form.querySelectorAll('input[name^="widget_showtitle_"]'));
        const statusControls = Array.from(form.querySelectorAll('input[name="checked"]'));
        const contentControls = Array.from(form.querySelectorAll('[name^="widget_content_"]'));
        const subtitleControls = Array.from(form.querySelectorAll('[name^="widget_subtitle_"]'));
        const mediaSections = Array.from(form.querySelectorAll('.medias-gallery'));
        const summaryType = document.getElementById('widget-admin-summary-type');
        const summarySlot = document.getElementById('widget-admin-summary-slot');
        const summaryPages = document.getElementById('widget-admin-summary-pages');
        const summaryStatus = document.getElementById('widget-admin-summary-status');
        const guidance = document.getElementById('widget-admin-guidance');
        const warning = document.getElementById('widget-admin-warning');
        const previewType = document.getElementById('widget-admin-preview-type');
        const previewMedia = document.getElementById('widget-admin-preview-media');
        const previewSubtitle = document.getElementById('widget-admin-preview-subtitle');
        const previewHeading = document.getElementById('widget-admin-preview-heading');
        const previewContent = document.getElementById('widget-admin-preview-content');

        if (!typeSelect || !slotSelect) return;

        const uniqueRows = function (controls) {
            return Array.from(new Set(controls.map(function (control) {
                return control.closest('.row.mb-3');
            }).filter(Boolean)));
        };
        const contentRows = uniqueRows(contentControls);
        const subtitleRows = uniqueRows(subtitleControls);
        const pagesRow = pageSelect ? pageSelect.closest('.row.mb-3') : null;
        let initialType = typeSelect.value;

        const checkedValue = function (controls) {
            const checked = controls.find(function (control) { return control.checked; });
            return checked ? checked.value : '';
        };

        const selectedLabel = function (select) {
            if (!select || select.selectedIndex < 0) return '\u2014';
            const option = select.options[select.selectedIndex];
            return option && option.value !== '' ? option.textContent.trim() : '\u2014';
        };

        const metadataForType = function () {
            const types = config.types && typeof config.types === 'object' ? config.types : {};
            return Object.prototype.hasOwnProperty.call(types, typeSelect.value) ? types[typeSelect.value] : null;
        };

        const setVisible = function (elements, visible) {
            elements.forEach(function (element) {
                element.hidden = !visible;
            });
        };

        const setText = function (element, text) {
            if (element && element.textContent !== text) {
                element.textContent = text;
            }
        };

        const setMessage = function (element, values) {
            if (!element) return;
            const text = values.filter(Boolean).join(' ');
            setText(element, text);
            const hidden = text === '';
            if (element.classList.contains('d-none') !== hidden) {
                element.classList.toggle('d-none', hidden);
            }
        };

        const filterSlots = function (typeChanged) {
            const metadata = metadataForType();
            const allowedSlots = metadata && Array.isArray(metadata.allowedSlots)
                ? metadata.allowedSlots
                : [];
            const restrict = Boolean(config.restrictSlots && metadata && allowedSlots.length > 0);
            const currentSlot = slotSelect.value;

            Array.from(slotSelect.options).forEach(function (option) {
                const allowed = !restrict || option.value === '' || allowedSlots.includes(option.value);
                const preserveCurrent = !typeChanged && option.value !== '' && option.value === currentSlot;
                option.disabled = !allowed && !preserveCurrent;
                option.hidden = !allowed && !preserveCurrent;
            });

            if (typeChanged && restrict && currentSlot !== '' && !allowedSlots.includes(currentSlot)) {
                slotSelect.value = allowedSlots.length === 1 ? allowedSlots[0] : '';
            } else if (typeChanged && restrict && currentSlot === '' && allowedSlots.length === 1) {
                slotSelect.value = allowedSlots[0];
            }

            const selectedSlot = slotSelect.value;
            return restrict && selectedSlot !== '' && !allowedSlots.includes(selectedSlot);
        };

        const activeLanguagePane = function () {
            return form.querySelector('.tab-pane.active[id^="lang_"]')
                || form.querySelector('.tab-pane[id^="lang_"]')
                || form;
        };

        const activeControl = function (prefix) {
            const pane = activeLanguagePane();
            return pane.querySelector('[name^="' + prefix + '"]')
                || form.querySelector('[name^="' + prefix + '"]');
        };

        const plainText = function (html) {
            const documentFragment = new DOMParser().parseFromString(String(html || ''), 'text/html');
            return (documentFragment.body.textContent || '').replace(/\s+/g, ' ').trim();
        };

        const renderSummary = function (invalidSlot) {
            const allPages = checkedValue(allPagesControls) === '1';
            const selectedPages = pageSelect
                ? Array.from(pageSelect.selectedOptions).map(function (option) {
                    return option.textContent.trim();
                }).filter(Boolean)
                : [];

            setText(summaryType, selectedLabel(typeSelect));
            setText(summarySlot, selectedLabel(slotSelect));
            if (summaryPages) {
                setText(summaryPages, allPages
                    ? (messages.allPages || 'All pages')
                    : (selectedPages.length > 0 ? selectedPages.join(', ') : (messages.noPage || 'No page selected.')));
            }
            if (summaryStatus) {
                const status = statusControls.find(function (control) { return control.checked; });
                const label = status ? status.closest('label') : null;
                setText(summaryStatus, label ? label.textContent.trim() : '\u2014');
            }

            const metadata = metadataForType();
            const warnings = [];
            if (!allPages && selectedPages.length === 0) warnings.push(messages.noPage);
            if (slotSelect.value === '') warnings.push(messages.selectSlot);
            if (invalidSlot) warnings.push(messages.invalidSlot);
            if (metadata && metadata.missingRequirements) warnings.push(messages.missingIntegration);
            setMessage(warning, warnings);
        };

        const renderPreview = function (usesMedia) {
            const metadata = metadataForType();
            const capabilities = metadata && Array.isArray(metadata.capabilities)
                ? metadata.capabilities
                : [];
            const showTitle = checkedValue(showTitleControls) === '1';
            const title = activeControl('widget_title_');
            const subtitle = activeControl('widget_subtitle_');
            const content = activeControl('widget_content_');
            const titleValue = title ? title.value.trim() : '';
            const subtitleValue = subtitle ? subtitle.value.trim() : '';
            const contentValue = content ? plainText(content.value).slice(0, 240) : '';

            setText(previewType, selectedLabel(typeSelect));
            if (previewHeading) {
                setText(previewHeading, titleValue);
                previewHeading.classList.toggle('d-none', !showTitle || titleValue === '');
            }
            if (previewSubtitle) {
                setText(previewSubtitle, subtitleValue);
                previewSubtitle.classList.toggle('d-none', !showTitle || subtitleValue === '');
            }

            let previewText = contentValue;
            if (capabilities.includes('external_content')) {
                previewText = messages.externalPreview || 'External content.';
            } else if (capabilities.includes('dynamic_content')) {
                previewText = messages.dynamicPreview || 'Dynamically generated content.';
            } else if (previewText === '') {
                previewText = messages.emptyPreview || 'Complete the widget to display its preview.';
            }
            setText(previewContent, previewText);

            if (previewMedia) {
                previewMedia.replaceChildren();
                const pane = activeLanguagePane();
                const mediaItems = usesMedia
                    ? Array.from(pane.querySelectorAll('.medias-gallery .files-list > li, .medias-gallery .uploaded .prev-file'))
                    : [];
                const sourceImage = mediaItems.length > 0 ? mediaItems[0].querySelector('img') : null;
                if (sourceImage && sourceImage.src) {
                    const image = document.createElement('img');
                    image.src = sourceImage.currentSrc || sourceImage.src;
                    image.alt = '';
                    image.className = 'img-fluid rounded mb-2';
                    previewMedia.appendChild(image);
                }
                if (mediaItems.length > 0) {
                    const count = document.createElement('small');
                    count.className = 'text-muted d-block';
                    count.textContent = String(messages.mediaPreview || '%s associated media file(s).')
                        .replace('%s', String(mediaItems.length));
                    previewMedia.appendChild(count);
                }
                previewMedia.classList.toggle('d-none', mediaItems.length === 0);
            }
        };

        const update = function (typeChanged) {
            const metadata = metadataForType();
            const capabilities = metadata && Array.isArray(metadata.capabilities)
                ? metadata.capabilities
                : [];
            const capabilitiesKnown = capabilities.length > 0;
            const usesContent = !capabilitiesKnown || capabilities.includes('content');
            const usesMedia = !capabilitiesKnown || ['images', 'main_image', 'main_file'].some(function (capability) {
                return capabilities.includes(capability);
            });
            const allPages = checkedValue(allPagesControls) === '1';
            const showTitle = checkedValue(showTitleControls) === '1';
            const invalidSlot = filterSlots(Boolean(typeChanged));

            setVisible(contentRows, usesContent);
            setVisible(mediaSections, usesMedia);
            setVisible(subtitleRows, showTitle);
            if (pagesRow) pagesRow.hidden = allPages;

            const guidanceMessages = [];
            if (capabilitiesKnown && !usesContent) guidanceMessages.push(messages.contentHidden);
            if (capabilitiesKnown && !usesMedia) guidanceMessages.push(messages.mediaHidden);
            if (allPages) guidanceMessages.push(messages.pagesHidden);
            setMessage(guidance, guidanceMessages);

            renderSummary(invalidSlot);
            renderPreview(usesMedia);
        };

        typeSelect.addEventListener('change', function () {
            const changed = typeSelect.value !== initialType;
            update(changed);
            initialType = typeSelect.value;
        });
        form.addEventListener('input', function () { update(false); });
        form.addEventListener('change', function (event) {
            if (event.target !== typeSelect) update(false);
        });
        form.querySelectorAll('.add_option, .remove_option').forEach(function (button) {
            button.addEventListener('click', function () {
                window.setTimeout(function () { update(false); }, 0);
            });
        });
        document.addEventListener('shown.bs.tab', function () { update(false); });
        document.addEventListener('autosave:restored', function () { update(false); });

        if (window.jQuery) {
            window.jQuery('.pageflow', form).on('devcarl:sync.pageflow.widgetAdmin', function () {
                window.setTimeout(function () { update(false); }, 0);
            });
        }

        [pageSelect, pageSourceSelect].filter(Boolean).forEach(function (select) {
            new MutationObserver(function () { update(false); }).observe(select, {childList: true});
        });
        mediaSections.forEach(function (section) {
            new MutationObserver(function () { update(false); }).observe(section, {
                childList: true,
                subtree: true
            });
        });

        update(false);
    });
})();
