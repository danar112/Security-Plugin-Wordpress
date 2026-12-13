/**
 * Security Plugin WordPress - admin behaviour.
 */
(function () {
	'use strict';

	var cfg = window.ALS || {};

	if (!cfg.ajaxUrl) {
		return;
	}

	var toastBox = document.getElementById('als-toasts');
	var modal = document.getElementById('als-modal');
	var modalText = modal ? modal.querySelector('[data-als-modal-text]') : null;
	var modalConfirm = modal ? modal.querySelector('[data-als-modal-confirm]') : null;
	var pendingConfirm = null;
	var searchTimer = null;
	var slugInput = document.querySelector('[data-als-slug-input]');
	var slugPreview = document.querySelector('[data-als-slug-preview]');

	function updateSlugPreview() {
		if (!slugInput || !slugPreview) {
			return;
		}

		var base = slugPreview.getAttribute('data-als-slug-base') || '';
		var value = slugInput.value
			.trim()
			.toLowerCase()
			.replace(/\s+/g, '-')
			.replace(/[^a-z0-9-]/g, '')
			.replace(/-{2,}/g, '-')
			.replace(/^-+|-+$/g, '');
		var url = base + value;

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

		var item = document.createElement('div');
		item.className = 'als-toast als-toast--' + (type === 'error' ? 'error' : 'success');

		var icon = document.createElement('span');
		icon.className = 'dashicons ' + (type === 'error' ? 'dashicons-warning' : 'dashicons-yes-alt');
		icon.setAttribute('aria-hidden', 'true');

		var text = document.createElement('span');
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
		body.append('action', cfg.action);
		body.append('nonce', cfg.nonce);

		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		})
			.then(function (response) {
				return response.json().catch(function () {
					throw new Error(cfg.i18n.error);
				});
			})
			.then(function (json) {
				if (!json || !json.success) {
					var message = json && json.data && json.data.message ? json.data.message : cfg.i18n.error;
					throw new Error(message);
				}

				return json.data;
			});
	}

	function applyStats(stats) {
		if (!stats) {
			return;
		}

		Object.keys(stats).forEach(function (key) {
			var nodes = document.querySelectorAll('[data-stat="' + key + '"]');
			Array.prototype.forEach.call(nodes, function (node) {
				node.textContent = stats[key];
			});
		});
	}

	function applyResult(data) {
		if (data.panels) {
			Object.keys(data.panels).forEach(function (name) {
				var target = panelEl(name);
				if (target) {
					target.innerHTML = data.panels[name];
				}
			});
		}

		if (data.dashboard) {
			var dashboard = panelEl('dashboard');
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

		var url = new URL(window.location.href);

		['q', 'f_status', 'f_sev', 'paged'].forEach(function (key) {
			url.searchParams.delete(key);
		});

		url.searchParams.set('page', cfg.slug);
		url.searchParams.set('als_tab', panel);

		if (params.q) {
			url.searchParams.set('q', params.q);
		}

		if (params.f_status) {
			url.searchParams.set('f_status', params.f_status);
		}

		if (params.f_sev) {
			url.searchParams.set('f_sev', params.f_sev);
		}

		if (params.paged && Number(params.paged) > 1) {
			url.searchParams.set('paged', String(params.paged));
		}

		window.history.replaceState(null, '', url.toString());
	}

	function activateTab(name, update) {
		var tabs = document.querySelectorAll('.als-tab');
		var panels = document.querySelectorAll('[data-als-panel]');

		Array.prototype.forEach.call(tabs, function (tab) {
			var on = tab.getAttribute('data-als-tab') === name;
			tab.classList.toggle('is-active', on);

			if (on) {
				tab.setAttribute('aria-current', 'page');
			} else {
				tab.removeAttribute('aria-current');
			}
		});

		Array.prototype.forEach.call(panels, function (panel) {
			var on = panel.getAttribute('data-als-panel') === name;
			panel.hidden = !on;
			panel.classList.toggle('is-active', on);
		});

		if (update !== false) {
			updateUrl(name, {});
		}
	}

	function panelParams(panel) {
		var section = panelEl(panel);
		var params = {};

		if (!section) {
			return params;
		}

		var search = section.querySelector('[data-als-search] input[name="q"]');

		if (search && search.value.trim() !== '') {
			params.q = search.value.trim();
		}

		var active = section.querySelector('.als-segmented__item.is-active');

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
		var section = panelEl(panel);

		if (!section) {
			return Promise.resolve();
		}

		var params = panelParams(panel);

		Object.keys(extra || {}).forEach(function (key) {
			if (extra[key] === '' || extra[key] === null || typeof extra[key] === 'undefined') {
				delete params[key];
			} else {
				params[key] = extra[key];
			}
		});

		var body = new FormData();
		body.append('als_action', 'panel');
		body.append('panel', panel);

		Object.keys(params).forEach(function (key) {
			body.append(key, params[key]);
		});

		var focusedInput = section.querySelector('[data-als-search] input[name="q"]');
		var keepFocus = !!focusedInput && document.activeElement === focusedInput;
		var caret = keepFocus ? focusedInput.selectionStart : null;

		section.classList.add('is-loading');

		return request(body)
			.then(function (data) {
				section.innerHTML = data.html;
				applyStats(data.stats);
				updateUrl(panel, params);

				if (keepFocus) {
					var next = section.querySelector('[data-als-search] input[name="q"]');
					if (next) {
						next.focus();
						if (caret !== null && typeof next.setSelectionRange === 'function') {
							var end = next.value.length;
							next.setSelectionRange(Math.min(caret, end), Math.min(caret, end));
						}
					}
				}
			})
			.catch(function (error) {
				toast(error.message, 'error');
			})
			.finally(function () {
				section.classList.remove('is-loading');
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
		var button = form.querySelector('button[type="submit"]');
		var body = new FormData(form);

		// Keep the current search and filter when an action refreshes a list.
		var panel = form.closest('[data-als-panel]');
		var name = panel ? panel.getAttribute('data-als-panel') : '';

		if (['blocks', 'blacklist', 'whitelist', 'logs'].indexOf(name) !== -1) {
			var search = panel.querySelector('[data-als-search] input[name="q"]');

			if (search && search.value.trim() !== '') {
				body.append('q', search.value.trim());
			}

			var active = panel.querySelector('.als-segmented__item.is-active');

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

		request(body)
			.then(function (data) {
				applyResult(data);
				toast(data.message, data.type);
			})
			.catch(function (error) {
				toast(error.message, 'error');
			})
			.finally(function () {
				if (button) {
					button.classList.remove('is-loading');
					button.disabled = false;
				}
			});
	}

	function handleActionForm(form) {
		var confirmText = form.getAttribute('data-als-confirm');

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
		var tab = event.target.closest('[data-als-tab]');

		if (tab) {
			event.preventDefault();
			activateTab(tab.getAttribute('data-als-tab'));
			return;
		}

		var segment = event.target.closest('.als-segmented__item');

		if (segment && segment.getAttribute('data-als-filter')) {
			event.preventDefault();

			var extra = { paged: 1 };

			if (typeof segment.dataset.status !== 'undefined') {
				extra.f_status = segment.dataset.status;
			}

			if (typeof segment.dataset.severity !== 'undefined') {
				extra.f_sev = segment.dataset.severity;
			}

			loadPanel(segment.getAttribute('data-als-filter'), extra);
			return;
		}

		var page = event.target.closest('[data-als-page]');

		if (page) {
			event.preventDefault();
			loadPanel(page.getAttribute('data-als-page'), { paged: page.getAttribute('data-page') });
			return;
		}

		if (event.target.closest('[data-als-modal-close]')) {
			event.preventDefault();
			closeModal();
			return;
		}

		if (event.target === modalConfirm) {
			event.preventDefault();
			var action = pendingConfirm;
			closeModal();

			if (action) {
				action();
			}
		}
	});

	document.addEventListener('submit', function (event) {
		var search = event.target.closest('[data-als-search]');

		if (search) {
			event.preventDefault();

			var input = search.querySelector('input[name="q"]');
			var panel = search.getAttribute('data-als-search');

			loadPanel(panel, { q: input ? input.value.trim() : '', paged: 1 });
			return;
		}

		var form = event.target.closest('[data-als-form]');

		if (form) {
			event.preventDefault();
			handleActionForm(form);
		}
	});

	document.addEventListener('input', function (event) {
		var input = event.target.closest('.als-search input[type="search"]');

		if (!input) {
			return;
		}

		var form = input.closest('[data-als-search]');

		if (!form) {
			return;
		}

		var panel = form.getAttribute('data-als-search');
		var value = input.value.trim();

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
