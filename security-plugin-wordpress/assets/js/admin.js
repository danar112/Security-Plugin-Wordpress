"use strict";
/**
 * Security Plugin WordPress - admin behaviour.
 */
(function () {
    'use strict';
    const cfg = window.ALS || {};
    if (!cfg.ajaxUrl) {
        return;
    }
    const ajaxUrl = cfg.ajaxUrl;
    const ajaxAction = cfg.action || 'als_ajax';
    const ajaxNonce = cfg.nonce || '';
    const i18n = {
        error: (cfg.i18n && cfg.i18n.error) || 'Terjadi kesalahan. Silakan coba lagi.',
    };
    const toastBox = document.getElementById('als-toasts');
    const modal = document.getElementById('als-modal');
    const modalText = modal ? modal.querySelector('[data-als-modal-text]') : null;
    const modalConfirm = modal ? modal.querySelector('[data-als-modal-confirm]') : null;
    let pendingConfirm = null;
    let searchTimer;
    const panelRequests = {};
    const slugInput = document.querySelector('[data-als-slug-input]');
    const slugPreview = document.querySelector('[data-als-slug-preview]');
    function updateSlugPreview() {
        if (!slugInput || !slugPreview) {
            return;
        }
        const base = slugPreview.getAttribute('data-als-slug-base') || '';
        const value = slugInput.value
            .trim()
            .toLowerCase()
            .replace(/\s+/g, '-')
            .replace(/[^a-z0-9-]/g, '')
            .replace(/-{2,}/g, '-')
            .replace(/^-+|-+$/g, '');
        const url = base + value;
        slugPreview.textContent = url;
        slugPreview.setAttribute('href', url);
    }
    if (slugInput) {
        slugInput.addEventListener('input', updateSlugPreview);
    }
    function panelEl(name) {
        return document.querySelector('[data-als-panel="' + name + '"]');
    }
    function toast(message, type) {
        if (!toastBox || !message) {
            return;
        }
        const item = document.createElement('div');
        item.className = 'als-toast als-toast--' + (type === 'error' ? 'error' : 'success');
        const icon = document.createElement('span');
        icon.className = 'dashicons ' + (type === 'error' ? 'dashicons-warning' : 'dashicons-yes-alt');
        icon.setAttribute('aria-hidden', 'true');
        const text = document.createElement('span');
        text.textContent = message;
        item.appendChild(icon);
        item.appendChild(text);
        toastBox.appendChild(item);
        window.setTimeout(function () {
            item.classList.add('is-leaving');
            window.setTimeout(function () {
                if (item.parentNode) {
                    item.parentNode.removeChild(item);
                }
            }, 220);
        }, 4200);
    }
    function request(body) {
        body.append('action', ajaxAction);
        body.append('nonce', ajaxNonce);
        return fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            body: body
        })
            .then(function (response) {
            return response.json().catch(function () {
                throw new Error(i18n.error);
            });
        })
            .then(function (json) {
            if (!json || !json.success) {
                const message = json && json.data && typeof json.data.message === 'string'
                    ? json.data.message
                    : i18n.error;
                throw new Error(message);
            }
            return json.data || {};
        });
    }
    function applyStats(stats) {
        if (!stats) {
            return;
        }
        Object.keys(stats).forEach(function (key) {
            const nodes = document.querySelectorAll('[data-stat="' + key + '"]');
            nodes.forEach(function (node) {
                node.textContent = stats[key];
            });
        });
    }
    function applyResult(data) {
        if (data.panels) {
            Object.keys(data.panels).forEach(function (name) {
                const target = panelEl(name);
                if (target) {
                    target.innerHTML = data.panels[name];
                }
            });
        }
        if (data.dashboard) {
            const dashboard = panelEl('dashboard');
            if (dashboard) {
                dashboard.innerHTML = data.dashboard;
            }
        }
        applyStats(data.stats);
    }
    function updateUrl(panel, params) {
        if (!window.history || !window.history.replaceState) {
            return;
        }
        const url = new URL(window.location.href);
        ['q', 'f_status', 'f_sev', 'paged'].forEach(function (key) {
            url.searchParams.delete(key);
        });
        url.searchParams.set('page', cfg.slug || 'als-dashboard');
        url.searchParams.set('als_tab', panel);
        if (typeof params.q === 'string' && params.q) {
            url.searchParams.set('q', params.q);
        }
        if (typeof params.f_status === 'string' && params.f_status) {
            url.searchParams.set('f_status', params.f_status);
        }
        if (typeof params.f_sev === 'string' && params.f_sev) {
            url.searchParams.set('f_sev', params.f_sev);
        }
        if (params.paged && Number(params.paged) > 1) {
            url.searchParams.set('paged', String(params.paged));
        }
        window.history.replaceState(null, '', url.toString());
    }
    function activateTab(name, update) {
        const tabs = document.querySelectorAll('.als-tab');
        const panels = document.querySelectorAll('[data-als-panel]');
        tabs.forEach(function (tab) {
            const on = tab.getAttribute('data-als-tab') === name;
            tab.classList.toggle('is-active', on);
            if (on) {
                tab.setAttribute('aria-current', 'page');
            }
            else {
                tab.removeAttribute('aria-current');
            }
        });
        panels.forEach(function (panel) {
            const on = panel.getAttribute('data-als-panel') === name;
            panel.hidden = !on;
            panel.classList.toggle('is-active', on);
        });
        if (update !== false) {
            updateUrl(name, {});
        }
    }
    function panelParams(panel) {
        const section = panelEl(panel);
        const params = {};
        if (!section) {
            return params;
        }
        const search = section.querySelector('[data-als-search] input[name="q"]');
        if (search && search.value.trim() !== '') {
            params.q = search.value.trim();
        }
        const active = section.querySelector('.als-segmented__item.is-active');
        if (active) {
            if (typeof active.dataset.status !== 'undefined') {
                params.f_status = active.dataset.status;
            }
            if (typeof active.dataset.severity !== 'undefined') {
                params.f_sev = active.dataset.severity;
            }
        }
        return params;
    }
    function loadPanel(panel, extra) {
        const section = panelEl(panel);
        if (!section) {
            return Promise.resolve();
        }
        window.clearTimeout(searchTimer);
        const params = panelParams(panel);
        Object.keys(extra || {}).forEach(function (key) {
            const value = extra ? extra[key] : undefined;
            if (value === '' || value === null || typeof value === 'undefined') {
                delete params[key];
            }
            else {
                params[key] = value;
            }
        });
        const body = new FormData();
        body.append('als_action', 'panel');
        body.append('panel', panel);
        Object.keys(params).forEach(function (key) {
            const value = params[key];
            if (typeof value !== 'undefined') {
                body.append(key, String(value));
            }
        });
        const focusedInput = section.querySelector('[data-als-search] input[name="q"]');
        const keepFocus = !!focusedInput && document.activeElement === focusedInput;
        const caret = keepFocus ? focusedInput.selectionStart : null;
        const requestId = (panelRequests[panel] || 0) + 1;
        panelRequests[panel] = requestId;
        section.classList.add('is-loading');
        return request(body)
            .then(function (data) {
            if (panelRequests[panel] !== requestId) {
                return;
            }
            if (typeof data.html === 'string') {
                section.innerHTML = data.html;
            }
            applyStats(data.stats);
            updateUrl(panel, params);
            if (keepFocus) {
                const next = section.querySelector('[data-als-search] input[name="q"]');
                if (next) {
                    next.focus();
                    if (caret !== null && typeof next.setSelectionRange === 'function') {
                        const end = next.value.length;
                        next.setSelectionRange(Math.min(caret, end), Math.min(caret, end));
                    }
                }
            }
        })
            .catch(function (error) {
            if (panelRequests[panel] === requestId) {
                toast(error instanceof Error ? error.message : i18n.error, 'error');
            }
        })
            .finally(function () {
            if (panelRequests[panel] === requestId) {
                section.classList.remove('is-loading');
            }
        });
    }
    function openModal(text, onConfirm) {
        if (!modal || !modalText) {
            onConfirm();
            return;
        }
        pendingConfirm = onConfirm;
        modalText.textContent = text;
        modal.hidden = false;
        if (modalConfirm) {
            modalConfirm.focus();
        }
    }
    function closeModal() {
        if (!modal) {
            return;
        }
        modal.hidden = true;
        pendingConfirm = null;
    }
    function submitAction(form) {
        const button = form.querySelector('button[type="submit"]');
        const body = new FormData(form);
        // Keep the current search and filter when an action refreshes a list.
        const panel = form.closest('[data-als-panel]');
        const name = panel ? panel.getAttribute('data-als-panel') : '';
        if (panel && name && ['blocks', 'blacklist', 'whitelist', 'logs'].indexOf(name) !== -1) {
            const search = panel.querySelector('[data-als-search] input[name="q"]');
            if (search && search.value.trim() !== '') {
                body.append('q', search.value.trim());
            }
            const active = panel.querySelector('.als-segmented__item.is-active');
            if (active) {
                if (typeof active.dataset.status !== 'undefined') {
                    body.append('f_status', active.dataset.status);
                }
                if (typeof active.dataset.severity !== 'undefined') {
                    body.append('f_sev', active.dataset.severity);
                }
            }
        }
        if (button) {
            button.classList.add('is-loading');
            button.disabled = true;
        }
        // Check if this is an export request
        const isExport = form && form.querySelector('input[name="als_action"]') !== null && form.querySelector('input[name="als_action"]').value === 'export_logs';
        const exportFormat = isExport && form.querySelector('input[name="export_format"]') !== null ? form.querySelector('input[name="export_format"]').value : 'csv';
        request(body)
            .then(function (data) {
            applyResult(data);
            // Handle export download
            if (isExport && data.type === 'success' && data.export_data && data.export_filename) {
                const mimeType = exportFormat === 'json' ? 'application/json' : 'text/csv';
                const blob = new Blob([data.export_data], { type: mimeType });
                const url = URL.createObjectURL(blob);
                const link = document.createElement('a');
                link.href = url;
                link.download = data.export_filename;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
                URL.revokeObjectURL(url);
                // Don't show toast for export
            }
            else {
                toast(data.message || '', data.type);
            }
        })
            .catch(function (error) {
            toast(error instanceof Error ? error.message : i18n.error, 'error');
        })
            .finally(function () {
            if (button) {
                button.classList.remove('is-loading');
                button.disabled = false;
            }
        });
    }
    function handleActionForm(form) {
        const confirmText = form.getAttribute('data-als-confirm');
        if (confirmText) {
            openModal(confirmText, function () {
                submitAction(form);
            });
            return;
        }
        submitAction(form);
    }
    /* ---------------------------------------------------------- Events */
    document.addEventListener('click', function (event) {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        const tab = target.closest('[data-als-tab]');
        if (tab) {
            event.preventDefault();
            activateTab(tab.getAttribute('data-als-tab') || '');
            return;
        }
        const segment = target.closest('.als-segmented__item');
        if (segment && segment.getAttribute('data-als-filter')) {
            event.preventDefault();
            const extra = { paged: 1 };
            if (typeof segment.dataset.status !== 'undefined') {
                extra.f_status = segment.dataset.status;
            }
            if (typeof segment.dataset.severity !== 'undefined') {
                extra.f_sev = segment.dataset.severity;
            }
            loadPanel(segment.getAttribute('data-als-filter') || '', extra);
            return;
        }
        const page = target.closest('[data-als-page]');
        if (page) {
            event.preventDefault();
            loadPanel(page.getAttribute('data-als-page') || '', {
                paged: page.getAttribute('data-page') || '1'
            });
            return;
        }
        if (target.closest('[data-als-modal-close]')) {
            event.preventDefault();
            closeModal();
            return;
        }
        if (target === modalConfirm) {
            event.preventDefault();
            const action = pendingConfirm;
            closeModal();
            if (action) {
                action();
            }
        }
    });
    document.addEventListener('submit', function (event) {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        const search = target.closest('[data-als-search]');
        if (search) {
            event.preventDefault();
            const input = search.querySelector('input[name="q"]');
            const panel = search.getAttribute('data-als-search') || '';
            loadPanel(panel, { q: input ? input.value.trim() : '', paged: 1 });
            return;
        }
        const form = target.closest('[data-als-form]');
        if (form) {
            event.preventDefault();
            handleActionForm(form);
        }
    });
    document.addEventListener('input', function (event) {
        const target = event.target;
        if (!(target instanceof HTMLInputElement)) {
            return;
        }
        const input = target.closest('.als-search input[type="search"]');
        if (!input) {
            return;
        }
        const form = input.closest('[data-als-search]');
        if (!form) {
            return;
        }
        const panel = form.getAttribute('data-als-search') || '';
        const value = input.value.trim();
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(function () {
            loadPanel(panel, { q: value, paged: 1 });
        }, 450);
    });
    document.addEventListener('keydown', function (event) {
        if ('Escape' === event.key && modal && !modal.hidden) {
            closeModal();
        }
    });
})();
