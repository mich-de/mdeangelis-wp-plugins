/**
 * mdeangelis-security-audit: interactive filtering, search, accordion controls,
 * AI prompt switcher/copy, scan loading indicator, and 1-click fix confirmations.
 * Uses pure DOM APIs only.
 */
(function () {
	'use strict';

	function initFiltersAndSearch() {
		var statusBtns = document.querySelectorAll('[data-mhs-filter]');
		var kpiBtns = document.querySelectorAll('[data-mhs-kpi-filter]');
		var catBtns = document.querySelectorAll('[data-mhs-cat]');
		var searchInput = document.getElementById('mhs-audit-search');
		var items = document.querySelectorAll('[data-mhs-status]');
		var sections = document.querySelectorAll('[data-mhs-section]');
		var noResults = document.getElementById('mhs-audit-no-results');

		if (!items.length) {
			return;
		}

		var state = {
			status: 'all',
			cat: 'all',
			query: '',
		};

		function applyFilters() {
			var visibleTotal = 0;

			items.forEach(function (item) {
				var st = item.getAttribute('data-mhs-status') || '';
				var cat = item.getAttribute('data-mhs-cat-item') || '';
				var hay = item.getAttribute('data-mhs-search-text') || '';

				var matchStatus = state.status === 'all' || st === state.status;
				var matchCat = state.cat === 'all' || cat === state.cat;
				var matchQuery = !state.query || hay.indexOf(state.query) !== -1;

				var show = matchStatus && matchCat && matchQuery;
				item.hidden = !show;
				if (show) {
					visibleTotal++;
				}
			});

			sections.forEach(function (sec) {
				var visibleInSec = sec.querySelectorAll('[data-mhs-status]:not([hidden])');
				sec.hidden = visibleInSec.length === 0;
			});

			if (noResults) {
				noResults.hidden = visibleTotal > 0;
			}
		}

		function setStatus(next) {
			state.status = next;
			statusBtns.forEach(function (b) {
				b.classList.toggle('is-active', (b.getAttribute('data-mhs-filter') || 'all') === next);
			});
			applyFilters();
		}

		statusBtns.forEach(function (btn) {
			btn.addEventListener('click', function () {
				setStatus(btn.getAttribute('data-mhs-filter') || 'all');
			});
		});

		kpiBtns.forEach(function (btn) {
			btn.addEventListener('click', function () {
				setStatus(btn.getAttribute('data-mhs-kpi-filter') || 'all');
			});
		});

		catBtns.forEach(function (btn) {
			btn.addEventListener('click', function () {
				state.cat = btn.getAttribute('data-mhs-cat') || 'all';
				catBtns.forEach(function (b) {
					b.classList.toggle('is-active', b === btn);
				});
				applyFilters();
			});
		});

		if (searchInput) {
			searchInput.addEventListener('input', function () {
				state.query = (searchInput.value || '').trim().toLowerCase();
				applyFilters();
			});
		}

		var toggleAllBtn = document.querySelector('[data-mhs-toggle-details]');
		if (toggleAllBtn) {
			var expanded = false;
			toggleAllBtn.addEventListener('click', function () {
				expanded = !expanded;
				items.forEach(function (item) {
					if (expanded) {
						item.setAttribute('open', '');
					} else {
						var st = item.getAttribute('data-mhs-status') || '';
						if (st === 'fail' || st === 'warn') {
							item.setAttribute('open', '');
						} else {
							item.removeAttribute('open');
						}
					}
				});
				toggleAllBtn.textContent = expanded ? 'Comprimi controlli PASS' : 'Espandi tutti i dettagli';
			});
		}
	}

	function initPromptBox() {
		var textarea = document.getElementById('mhs-audit-ai-prompt');
		if (!textarea) {
			return;
		}

		var modeButtons = document.querySelectorAll('[data-mhs-prompt-mode]');
		modeButtons.forEach(function (btn) {
			btn.addEventListener('click', function () {
				var mode = btn.getAttribute('data-mhs-prompt-mode') || 'all';
				modeButtons.forEach(function (b) {
					b.classList.toggle('is-active', b === btn);
				});
				var text = mode === 'urgent'
					? (textarea.getAttribute('data-prompt-urgent') || '')
					: (textarea.getAttribute('data-prompt-all') || '');
				textarea.value = text;
			});
		});

		var copyBtn = document.querySelector('[data-mhs-copy-prompt]');
		if (copyBtn) {
			copyBtn.addEventListener('click', function () {
				var originalLabel = copyBtn.textContent || 'Copia Prompt AI';
				var done = function () {
					copyBtn.textContent = 'Prompt copiato!';
					window.setTimeout(function () {
						copyBtn.textContent = originalLabel;
					}, 2200);
				};

				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(textarea.value).then(done, function () {
						textarea.select();
						document.execCommand('copy');
						done();
					});
				} else {
					textarea.select();
					document.execCommand('copy');
					done();
				}
			});
		}
	}

	function initScanLoadingAndConfirm() {
		var scanForm = document.querySelector('form[data-mhs-scan-form]');
		if (scanForm) {
			scanForm.addEventListener('submit', function () {
				var btn = scanForm.querySelector('button[type="submit"]');
				if (btn) {
					btn.classList.add('is-loading');
					btn.disabled = true;
					var label = btn.querySelector('span:last-child');
					if (label) {
						label.textContent = 'Scansione in corso...';
					}
				}
			});
		}

		var forms = document.querySelectorAll('form[data-mhs-confirm]');
		forms.forEach(function (form) {
			form.addEventListener('submit', function (event) {
				var message = form.getAttribute('data-mhs-confirm') || '';
				if (message && !window.confirm(message)) {
					event.preventDefault();
				}
			});
		});
	}

	function boot() {
		initFiltersAndSearch();
		initPromptBox();
		initScanLoadingAndConfirm();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();