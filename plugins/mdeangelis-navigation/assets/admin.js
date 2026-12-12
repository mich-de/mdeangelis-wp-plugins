/**
 * Menu e footer: add, reorder and remove rows, keep the preview and the
 * warnings in step with what would be saved.
 */
(function () {
	const i18n = window.mhsNavigation || {};
	const defaults = i18n.defaults || { header: [], footer: [] };

	const warn = document.getElementById('mhs-nav-warn');
	const previewNote = document.getElementById('mhs-nav-preview-note');
	const previewHeader = document.getElementById('mhs-nav-preview-header');
	const previewExplore = document.getElementById('mhs-nav-preview-explore');
	const previewLegal = document.getElementById('mhs-nav-preview-legal');
	const previewContact = document.getElementById('mhs-nav-preview-contact');

	const areas = [
		{
			key: 'header',
			label: 'Barra superiore',
			max: Number(i18n.maxHeader || 12) || 12,
			rows: document.getElementById('mhs-nav-header-rows'),
			template: document.getElementById('mhs-nav-header-template'),
			add: document.getElementById('mhs-nav-header-add'),
			copy: document.getElementById('mhs-nav-header-copy'),
			count: document.getElementById('mhs-nav-header-count'),
			empty: document.getElementById('mhs-nav-header-empty'),
		},
		{
			key: 'footer',
			label: 'Footer',
			max: Number(i18n.maxFooter || 24) || 24,
			rows: document.getElementById('mhs-nav-footer-rows'),
			template: document.getElementById('mhs-nav-footer-template'),
			add: document.getElementById('mhs-nav-footer-add'),
			copy: document.getElementById('mhs-nav-footer-copy'),
			count: document.getElementById('mhs-nav-footer-count'),
			empty: document.getElementById('mhs-nav-footer-empty'),
		},
	].filter((area) => area.rows && area.template && area.add);

	if (!areas.length) {
		return;
	}

	/** Current mode of an area. */
	function modeOf(key) {
		const checked = document.querySelector(`input[name="mhs_navigation[${key}_mode]"]:checked`);
		return checked ? checked.value : 'off';
	}

	/** Visible label of a row, for the preview. */
	function previewLabel(row) {
		return row.label_it || row.label_en || '';
	}

	/** Whether a row has a label and a target; contact rows may be text only. */
	function complete(row) {
		return '' !== previewLabel(row)
			&& (Boolean(row.home || row.key || row.rental || row.page || row.url) || 'contact' === row.column);
	}

	/** Values of one row, as they would be saved. */
	function rowData(row) {
		return {
			label_it: row.querySelector('input[name$="[label_it]"]')?.value.trim() || '',
			label_en: row.querySelector('input[name$="[label_en]"]')?.value.trim() || '',
			home: row.querySelector('[data-home]')?.value === '1',
			key: row.querySelector('[data-key]')?.value || '',
			rental: Number(row.querySelector('[data-rental]')?.value || 0),
			page: Number(row.querySelector('[data-page]')?.value || 0),
			url: row.querySelector('[data-custom-url]')?.value.trim() || '',
			column: row.querySelector('select[name$="[column]"]')?.value || 'explore',
		};
	}

	/** All rows of an area. */
	function ownRows(area, onlyComplete) {
		return [...area.rows.querySelectorAll('[data-row]')]
			.map(rowData)
			.filter((row) => (onlyComplete ? complete(row) : true));
	}

	/** Theme defaults mapped to the preview shape. */
	function themed(key) {
		return (defaults[key] || []).map((row) => ({
			label: row.label_it || row.label_en || '',
			column: row.column || 'explore',
			themed: true,
		}));
	}

	/** Replace or prepend, like the PHP filter. */
	function compose(key) {
		const mode = modeOf(key);
		const base = themed(key);

		if ('off' === mode) {
			return { items: base, mode, own: [] };
		}

		const own = ownRows(areas.find((area) => area.key === key), true).map((row) => ({
			label: previewLabel(row),
			column: row.column,
			themed: false,
		}));

		if (!own.length) {
			return { items: base, mode, own: [] };
		}

		return { items: 'replace' === mode ? own : [...own, ...base], mode, own };
	}

	/** Small list of links used by the preview columns. */
	function fillList(list, items) {
		list.textContent = '';

		items.forEach((item) => {
			const li = document.createElement('li');
			li.textContent = item.label;
			li.className = item.themed ? 'is-themed' : '';
			list.append(li);
		});
	}

	/** Rebuild the aside preview. */
	function renderPreview() {
		if (!previewHeader || !previewExplore || !previewLegal || !previewContact) {
			return;
		}

		const header = compose('header');
		previewHeader.textContent = '';

		header.items.forEach((item) => {
			const li = document.createElement('li');
			li.className = item.themed ? 'is-themed' : '';
			li.textContent = item.label;
			previewHeader.append(li);
		});

		const footer = compose('footer');
		const footerArea = areas.find((area) => area.key === 'footer');
		const own = footerArea ? ownRows(footerArea, true) : [];
		const themedRows = themed('footer');
		const columns = [
			{ key: 'explore', list: previewExplore },
			{ key: 'legal', list: previewLegal },
			{ key: 'contact', list: previewContact },
		];

		columns.forEach(({ key, list }) => {
			const ownHere = own.filter((row) => (row.column || 'explore') === key);
			const themedHere = themedRows.filter((row) => (row.column || 'explore') === key);

			// A footer column with no own row keeps the theme links, even in
			// replace mode; say so instead of showing an empty column.
			if ('off' === footer.mode || !footer.own.length || !ownHere.length) {
				fillList(list, themedHere);
				return;
			}

			fillList(list, footer.items.filter((item) => (item.column || 'explore') === key));
		});

		const notes = [];

		if ('off' === header.mode) {
			notes.push(`Barra superiore: default del tema (${header.items.length} voci).`);
		} else if (header.own.length) {
			notes.push('Barra superiore: ' + ('replace' === header.mode ? 'solo le tue voci.' : `${header.own.length} tue + ${header.items.length - header.own.length} del tema.`));
		} else {
			notes.push('Barra superiore: nessuna voce tua, resta il default del tema.');
		}

		if ('off' === footer.mode) {
			notes.push('Footer: link del tema.');
		} else if (footer.own.length) {
			notes.push(`Footer: ${footer.own.length} tuoi + quelli del tema nelle colonne vuote.`);
		} else {
			notes.push('Footer: nessun link tuo, restano quelli del tema.');
		}

		if (previewNote) {
			previewNote.textContent = notes.join(' ');
		}
	}

	/** Warnings that only exist in the browser, before anything is saved. */
	function renderWarnings() {
		if (!warn) {
			return;
		}

		const messages = [];
		let missing = 0;
		let inactive = 0;

		areas.forEach((area) => {
			const rows = [...area.rows.querySelectorAll('[data-row]')].map(rowData);

			if ('off' === modeOf(area.key) && rows.length) {
				inactive += rows.length;
			}

			rows.forEach((row) => {
				if (!complete(row)) {
					missing += 1;
				}
			});
		});

		if (inactive) {
			messages.push('Le voci qui sotto non sono in uso: scegli “Sostituisci tutto” o “Aggiungi in testa”.');
		}

		if (missing) {
			messages.push(
				1 === missing
					? '1 voce senza etichetta o destinazione verrà ignorata al salvataggio.'
					: `${missing} voci senza etichetta o destinazione verranno ignorate al salvataggio.`
			);
		}

		warn.hidden = !messages.length;
		warn.textContent = messages.join(' ');
	}

	/** Target select in step with the hidden fields. */
	function syncTarget(row) {
		const select = row.querySelector('[data-target]');
		const home = row.querySelector('[data-home]');
		const key = row.querySelector('[data-key]');
		const rental = row.querySelector('[data-rental]');
		const page = row.querySelector('[data-page]');
		const custom = row.querySelector('[data-custom-url]');

		if (!select) {
			return;
		}

		const value = select.value;

		if (home) {
			home.value = 'home' === value ? '1' : '';
		}

		if (key) {
			key.value = value.startsWith('key:') ? value.slice(4) : '';
		}

		if (rental) {
			rental.value = value.startsWith('rental:') ? value.slice(7) : '';
		}

		if (page) {
			page.value = value.startsWith('page:') ? value.slice(5) : '';
		}

		if (custom) {
			if ('custom' === value) {
				custom.hidden = false;

				if (custom.dataset.kept) {
					custom.value = custom.dataset.kept;
					delete custom.dataset.kept;
				}
			} else {
				custom.hidden = true;

				if (custom.value) {
					custom.dataset.kept = custom.value;
				}

				custom.value = '';
			}
		}
	}

	/** Renumber an area: names, ids, label targets and the visible counter. */
	function reindex(area) {
		[...area.rows.querySelectorAll('[data-row]')].forEach((row, i) => {
			row.querySelectorAll('[name]').forEach((input) => {
				input.name = input.name.replace(new RegExp(`\\[${area.key}\\]\\[[^\\]]*\\]`), `[${area.key}][${i}]`);
			});

			row.querySelectorAll('[id]').forEach((el) => {
				el.id = el.id.replace(new RegExp(`-${area.key}-[^ ]+$`), `-${area.key}-${i}`);
			});

			[
				['label_en', 'en'],
				['label_it', 'it'],
				['url', 'url'],
				['column', 'column'],
				['target', 'target'],
			].forEach(([field, short]) => {
				const input = row.querySelector(`input[name$="[${field}]"], select[name$="[${field}]"], [data-${field}]`);
				const label = row.querySelector(`label[for^="mhs-nav-${short}-"]`);

				if (!input) {
					return;
				}

				input.id = `mhs-nav-${short}-${area.key}-${i}`;

				if (label) {
					label.htmlFor = input.id;
				}
			});

			const num = row.querySelector('[data-num]');

			if (num) {
				num.textContent = String(i + 1);
			}
		});

		const total = area.rows.querySelectorAll('[data-row]').length;

		if (area.empty) {
			area.empty.hidden = total > 0;
		}

		if (area.count) {
			area.count.textContent = `${total} di ${area.max}`;
		}

		area.add.disabled = total >= area.max;

		if (area.copy) {
			area.copy.disabled = total >= area.max;
		}

		renderWarnings();
		renderPreview();
	}

	/** Build one row from the area template, optionally seeded with values. */
	function createRow(area, values = {}) {
		const holder = document.createElement('div');
		holder.innerHTML = area.template.innerHTML.trim();
		const row = holder.firstElementChild;

		if (!row) {
			return null;
		}

		row.querySelectorAll('[name]').forEach((input) => {
			input.name = input.name.replace(`[${area.key}][__i__]`, `[${area.key}][0]`);
		});

		row.querySelectorAll('input, select, button').forEach((control) => {
			control.disabled = false;
		});

		row.querySelectorAll('[id]').forEach((el) => {
			el.id = el.id.replace(`-${area.key}-__i__`, `-${area.key}-0`);
		});

		const labelEn = row.querySelector('input[name$="[label_en]"]');
		const labelIt = row.querySelector('input[name$="[label_it]"]');
		const select = row.querySelector('[data-target]');
		const custom = row.querySelector('[data-custom-url]');
		const column = row.querySelector('select[name$="[column]"]');

		if (labelEn && values.label_en) {
			labelEn.value = values.label_en;
		}

		if (labelIt && values.label_it) {
			labelIt.value = values.label_it;
		}

		if (column && values.column) {
			column.value = values.column;
		}

		if (select) {
			if (values.home) {
				select.value = 'home';
			} else if (values.key) {
				select.value = `key:${values.key}`;
			} else if (values.rental) {
				select.value = `rental:${values.rental}`;
			} else if (values.page) {
				select.value = `page:${values.page}`;
			} else if (values.url) {
				select.value = 'custom';
			} else {
				select.value = '';
			}
		}

		if (custom && values.url) {
			custom.value = values.url;
		}

		syncTarget(row);

		return row;
	}

	/** Append rows, respecting the cap. */
	function appendRows(area, list) {
		let added = 0;

		list.forEach((values) => {
			if (area.rows.querySelectorAll('[data-row]').length >= area.max) {
				return;
			}

			const row = createRow(area, values);

			if (row) {
				area.rows.append(row);
				added += 1;
			}
		});

		if (added) {
			const replace = document.querySelector(`input[name="mhs_navigation[${area.key}_mode]"][value="replace"]`);

			if (replace) {
				replace.checked = true;
			}

			reindex(area);
		}

		return added;
	}

	// The templates live inside the form: keep them out of the POST and out of
	// the tab order. Cloned rows are enabled again by createRow().
	areas.forEach((area) => {
		area.template.querySelectorAll('input, select, button').forEach((control) => {
			control.disabled = true;
		});
	});

	areas.forEach((area) => {
		area.add.addEventListener('click', () => {
			if (!appendRows(area, [{}])) {
				return;
			}

			area.rows.lastElementChild?.querySelector('[data-target]')?.focus();
		});

		if (area.copy) {
			area.copy.addEventListener('click', () => {
				const list = defaults[area.key] || [];

				if (area.rows.querySelectorAll('[data-row]').length
					&& !window.confirm('Sostituire le voci attuali con quelle del tema?')) {
					return;
				}

				area.rows.textContent = '';
				appendRows(area, list);
			});
		}

		area.rows.addEventListener('click', (event) => {
			const row = event.target.closest('[data-row]');

			if (!row) {
				return;
			}

			if (event.target.closest('[data-remove]')) {
				row.remove();

				if (document.activeElement === document.body) {
					area.add.focus();
				}

				reindex(area);
				return;
			}

			const move = event.target.closest('[data-move]');

			if (move) {
				const direction = Number(move.dataset.move) < 0 ? -1 : 1;
				const sibling = direction < 0 ? row.previousElementSibling : row.nextElementSibling;

				if (!sibling) {
					return;
				}

				if (direction < 0) {
					area.rows.insertBefore(row, sibling);
				} else {
					area.rows.insertBefore(sibling, row);
				}

				reindex(area);
			}
		});

		area.rows.addEventListener('change', (event) => {
			const row = event.target.closest('[data-row]');

			if (!row) {
				return;
			}

			if (event.target.matches('[data-target]')) {
				syncTarget(row);
			}

			reindex(area);
		});

		area.rows.addEventListener('input', () => {
			renderWarnings();
			renderPreview();
		});

		reindex(area);
	});

	document.querySelectorAll('input[name$="_mode]"]').forEach((input) => {
		input.addEventListener('change', () => {
			renderWarnings();
			renderPreview();
		});
	});
})();