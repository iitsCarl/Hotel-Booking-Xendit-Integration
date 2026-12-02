(() => {
    'use strict';

    const preview = document.querySelector('[data-seo-preview]');
    if (!preview || preview.dataset.initialized === '1') return;
    preview.dataset.initialized = '1';

    const moduleName = preview.dataset.module;
    const baseUrl = preview.dataset.baseUrl.replace(/\/$/, '');
    const titleLimit = Number(preview.dataset.titleLimit || 60);
    const descriptionLimit = Number(preview.dataset.descriptionLimit || 160);
    const titleOutput = preview.querySelector('.seo-serp-title');
    const descriptionOutput = preview.querySelector('.seo-serp-description');
    const urlOutput = preview.querySelector('.seo-serp-url');
    let requestTimer = 0;
    let requestSequence = 0;

    const field = (name, language) => document.getElementById(`${moduleName}_${name}_${language}_0`);
    const globalField = name => document.querySelector(`[id^="${moduleName}_${name}_"][id$="_0"]`);
    const cleanText = value => {
        const documentFragment = new DOMParser().parseFromString(value || '', 'text/html');
        return (documentFragment.body.textContent || '').replace(/\s+/g, ' ').trim();
    };
    const truncate = (value, limit) => value.length > limit ? value.slice(0, limit - 1).trimEnd() + '…' : value;
    const currentLanguage = () => {
        const activePane = document.querySelector('.tab-pane.active[id^="lang_"]');
        return activePane ? activePane.id.replace('lang_', '') : '0';
    };
    const counter = (input, length, limit, help, template, fallback) => {
        if (!input) return;
        const row = input.closest('.row');
        const notice = row?.querySelector('.text-info');
        if (!notice) return;
        const message = template.replace('%s', String(length)).replace('%s', String(limit));
        notice.classList.toggle('seo-length-warning', length > limit);
        notice.classList.toggle('seo-length-good', length > 0 && length <= limit);
        notice.replaceChildren();
        const icon = document.createElement('i');
        icon.className = 'fa-light fa-fw fa-info';
        notice.append(icon, document.createTextNode(` ${help} · ${message}${fallback ? ` · ${preview.dataset.fallback}` : ''}`));
    };
    const duplicateWarning = (input, items, template) => {
        if (!input) return;
        const row = input.closest('.row');
        let warning = row?.querySelector('.seo-duplicate-warning');
        if (!warning && row) {
            warning = document.createElement('div');
            warning.className = 'seo-duplicate-warning small text-warning mt-1';
            const noticeColumn = row.querySelector('.col-xxl-3') || input.parentElement;
            noticeColumn?.append(warning);
        }
        if (!warning) return;
        const count = Array.isArray(items) ? items.length : 0;
        warning.textContent = count ? template.replace('%s', String(count)) : '';
        warning.hidden = count === 0;
    };
    const values = language => ({
        title: field('title', language)?.value || '',
        name: field('name', language)?.value || '',
        title_tag: field('title_tag', language)?.value || '',
        alias: field('alias', language)?.value || '',
        descr: field('descr', language)?.value || '',
        short_text: field('short_text', language)?.value || '',
        text: field('text', language)?.value || '',
        url: field('url', language)?.value || '',
        id_page: globalField('id_page')?.value || '0'
    });
    const checkDuplicates = language => {
        const sequence = ++requestSequence;
        const body = new FormData();
        body.set('module', moduleName);
        body.set('csrf_token', window.DevCarlAdmin?.csrfToken || '');
        body.set('item_id', preview.dataset.itemId || '0');
        body.set('language_id', language);
        Object.entries(values(language)).forEach(([name, value]) => body.set(name, value));
        fetch((window.DevCarlAdmin?.baseUrl || '') + '/xhr/seo_check', {
            method: 'POST', credentials: 'same-origin', body,
            headers: {'X-Requested-With': 'XMLHttpRequest'}
        }).then(response => response.json().then(data => {
            if (!response.ok || data.error) throw new Error(data.error?.message || 'SEO check failed');
            return data;
        })).then(data => {
            if (sequence !== requestSequence || language !== currentLanguage()) return;
            const duplicates = data.duplicates || {};
            duplicateWarning(field('title_tag', language), duplicates.title, preview.dataset.duplicateTitle);
            duplicateWarning(field('descr', language), duplicates.description, preview.dataset.duplicateDescription);
            duplicateWarning(field('alias', language), duplicates.alias, preview.dataset.duplicateAlias);
            if (data.resolved?.title) titleOutput.textContent = truncate(cleanText(data.resolved.title), titleLimit) || '—';
            if (data.resolved?.path && !/^https?:\/\//i.test(data.resolved.path)) {
                urlOutput.textContent = baseUrl + '/' + data.resolved.path.replace(/^\/+/, '');
            } else if (data.resolved?.path) {
                urlOutput.textContent = data.resolved.path;
            }
        }).catch(() => {});
    };
    const scheduleCheck = () => {
        window.clearTimeout(requestTimer);
        const language = currentLanguage();
        requestTimer = window.setTimeout(() => checkDuplicates(language), 450);
    };
    const update = () => {
        const language = currentLanguage();
        const seoTitle = field('title_tag', language);
        const contentTitle = field('title', language) || field('name', language);
        const seoDescription = field('descr', language);
        const shortText = field('short_text', language);
        const mainText = field('text', language);
        const alias = cleanText(field('alias', language)?.value || '');
        const rawTitle = cleanText(seoTitle?.value || '');
        const fallbackTitle = cleanText(contentTitle?.value || '');
        const rawDescription = cleanText(seoDescription?.value || '');
        const fallbackDescription = cleanText(shortText?.value || mainText?.value || '');
        const shownTitle = rawTitle || fallbackTitle;
        const shownDescription = rawDescription || fallbackDescription;

        urlOutput.textContent = baseUrl + (alias ? '/' + alias.replace(/^\/+/, '') : '');
        titleOutput.textContent = truncate(shownTitle, titleLimit) || '—';
        descriptionOutput.textContent = truncate(shownDescription, descriptionLimit) || '—';
        counter(seoTitle, rawTitle.length, titleLimit, preview.dataset.titleHelp, preview.dataset.titleCounter, rawTitle === '');
        counter(seoDescription, rawDescription.length, descriptionLimit, preview.dataset.descriptionHelp, preview.dataset.descriptionCounter, rawDescription === '');
        scheduleCheck();
    };

    document.querySelectorAll(`#form input[id^="${moduleName}_"], #form textarea[id^="${moduleName}_"]`).forEach(input => {
        input.addEventListener('input', update);
        input.addEventListener('change', update);
    });
    globalField('id_page')?.addEventListener('change', update);
    document.querySelectorAll('[data-bs-toggle="tab"]').forEach(tab => tab.addEventListener('shown.bs.tab', update));
    document.addEventListener('autosave:restored', update);
    update();
})();
