/**
 * Hero carousel settings: add, copy, reorder and remove slides, with a live
 * preview of what the home will show.
 */
(function () {
	const rows = document.getElementById('mhs-hc-rows');
	const template = document.getElementById('mhs-hc-tpl');
	const addButton = document.getElementById('mhs-hc-add');
	const addManyButton = document.getElementById('mhs-hc-add-many');
	const emptyNote = document.getElementById('mhs-hc-empty');
	const counter = document.getElementById('mhs-hc-count');
	const warn = document.getElementById('mhs-hc-warn');
	const preview = document.getElementById('mhs-hc-preview');
	const previewNote = document.getElementById('mhs-hc-preview-note');
	const copyAll = document.getElementById('mhs-hc-defaults-add');
	const modeInputs = [...document.querySelectorAll('input[name="mhs_hero_carousel[mode]"]')];

	if (!rows || !template || !addButton) {
		return;
	}

	const i18n = window.mhsHeroCarousel || {};
	const defaults = Array.isArray(i18n.defaults) ? i18n.defaults : [];
	const rentals = Array.isArray(i18n.rentals) ? i18n.rentals : [];
	const max = Number(rows.dataset.max || 8) || 8;

	/** Current radio choice. */
	function mode() {
		const checked = document.querySelector('input[name="mhs_hero_carousel[mode]"]:checked');
		return checked ? checked.value : 'off';
	}

	/** Values of one row, as they would be saved. */
	function rowData(row) {
		const image = row.querySelector('[data-thumb] img');
		const id = row.querySelector('[data-id]');
		const it = row.querySelector('input[name$="[label_it]"]');
		const en = row.querySelector('input[name$="[label_en]"]');

		return {
			id: id ? id.value : '',
			thumb: image && !image.hidden ? image.getAttribute('src') : '',
			label: (it && it.value.trim()) || (en && en.value.trim()) || '',
			themed: false,
		};
	}

	/** Bar under the title: how many slides are configured. */
	function updateCounter() {
		const total = rows.querySelectorAll('[data-row]').length;

		emptyNote.hidden = total > 0;
		counter.textContent = `${total} di ${max}`;
		addButton.disabled = total >= max;

		if (addManyButton) {
			addManyButton.disabled = total >= max;
		}

		if (copyAll) {
			copyAll.disabled = total >= max;
		}
	}

	/** Warnings that only exist in the browser, before anything is saved. */
	function updateWarnings(mine) {
		if (!warn) {
			return;
		}

		const missing = mine.filter((slide) => !slide.id).length;
		const messages = [];

		if ('off' === mode() && mine.length) {
			messages.push('Le foto qui sotto non sono in uso: scegli “Sostituisci tutto” o “Aggiungi in testa”.');
		}

		if (missing) {
			messages.push(
				1 === missing
					? '1 slide senza un’immagine della libreria verrà ignorata al salvataggio.'
					: `${missing} slide senza un’immagine della libreria verranno ignorate al salvataggio.`
			);
		}

		warn.hidden = !messages.length;
		warn.textContent = messages.join(' ');
	}

	/** Mini carousel matching the current mode and rows. */
	function renderPreview(mine) {
		if (!preview) {
			return;
		}

		const themed = defaults.map((slide) => ({
			id: slide.id ? String(slide.id) : '',
			thumb: slide.thumb,
			label: slide.label,
			themed: true,
		}));

		let slides = [];
		let note = '';

		if ('replace' === mode()) {
			slides = mine;
			note = mine.length
				? `Solo le tue foto: ${mine.length} slide.`
				: 'Nessuna foto tua: la home resta sul default del tema.';
		} else if ('prepend' === mode()) {
			slides = [...mine, ...themed];
			note = mine.length
				? `${mine.length} tue + ${themed.length} del tema.`
				: 'Nessuna foto tua: per ora solo le slide del tema.';
		} else {
			slides = themed;
			note = themed.length
				? `Default del tema: ${themed.length} slide.`
				: 'Il tema non ha slide da mostrare.';
		}

		preview.textContent = '';

		slides.slice(0, 10).forEach((slide, i) => {
			const item = document.createElement('li');
			item.className = 'mhs-hc-preview__item';

			const number = document.createElement('span');
			number.className = 'mhs-hc-preview__num';
			number.textContent = String(i + 1);

			item.append(number);

			if (slide.thumb) {
				const image = document.createElement('img');
				image.src = slide.thumb;
				image.alt = '';
				image.loading = 'lazy';
				item.append(image);
			} else {
				const placeholder = document.createElement('span');
				placeholder.className = 'mhs-hc-preview__empty';
				placeholder.textContent = i18n.noPhoto || '';
				item.append(placeholder);
			}

			const label = document.createElement('span');
			label.className = 'mhs-hc-preview__label';
			label.textContent = slide.label || (slide.themed ? (i18n.defaultsLabel || '') : '');
			item.append(label);

			if (slide.themed && 'off' !== mode()) {
				item.classList.add('is-themed');
			}

			preview.append(item);
		});

		if (previewNote) {
			previewNote.textContent = note;
		}
	}

	/** Renumber every row: names, ids, label targets and the visible counter. */
	function reindex() {
		[...rows.querySelectorAll('[data-row]')].forEach((row, i) => {
			row.querySelectorAll('input[name]').forEach((input) => {
				input.name = input.name.replace(/\[slides\]\[[^\]]*\]/, `[slides][${i}]`);
			});

			[
				['label_en', 'en'],
				['label_it', 'it'],
				['url', 'url'],
			].forEach(([field, short]) => {
				const input = row.querySelector(`input[name$="[${field}]"]`);
				const label = input && row.querySelector(`label[for^="mhs-hc-${short}-"]`);

				if (!input) {
					return;
				}

				input.id = `mhs-hc-${short}-${i}`;

				if (label) {
					label.htmlFor = input.id;
				}
			});

			const select = row.querySelector('[data-link]');

			if (select) {
				const label = row.querySelector('label[for^="mhs-hc-link-"]');
				select.id = `mhs-hc-link-${i}`;

				if (label) {
					label.htmlFor = select.id;
				}
			}

			const num = row.querySelector('[data-num]');

			if (num) {
				num.textContent = String(i + 1);
			}
		});

		updateCounter();

		const mine = [...rows.querySelectorAll('[data-row]')].map(rowData);
		updateWarnings(mine);
		renderPreview(mine);
	}

	/**
	 * Keep the tag target in step with the select: a rental, a page, a custom
	 * URL or no link at all. Only one of the hidden fields is filled.
	 *
	 * @param {HTMLElement} row Row element.
	 */
	function syncLink(row) {
		const select = row.querySelector('[data-link]');
		const rental = row.querySelector('[data-rental]');
		const page = row.querySelector('[data-page]');
		const custom = row.querySelector('[data-custom-url]');

		if (!select) {
			return;
		}

		const value = select.value;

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

	/**
	 * Build one row from the template, optionally seeded with values.
	 *
	 * @param {{id?:string,label?:string,url?:string,thumb?:string}} [values] Seeded values.
	 */
	function createRow(values = {}) {
		const holder = document.createElement('div');
		holder.innerHTML = template.innerHTML.trim();
		const row = holder.firstElementChild;

		if (!row) {
			return null;
		}

		const id = row.querySelector('[data-id]');
		const image = row.querySelector('[data-thumb] img');
		const empty = row.querySelector('.mhs-hc-thumb__empty');
		const pick = row.querySelector('[data-pick]');
		const labelEn = row.querySelector('input[name$="[label_en]"]');
		const labelIt = row.querySelector('input[name$="[label_it]"]');
		const link = row.querySelector('[data-link]');
		const custom = row.querySelector('[data-custom-url]');

		if (id && values.id) {
			id.value = String(values.id);
		}

		if (image && values.thumb) {
			image.src = values.thumb;
			image.hidden = false;
		}

		if (values.id || values.thumb) {
			empty.hidden = true;

			if (pick && i18n.replace) {
				pick.textContent = i18n.replace;
			}
		}

		if (labelEn && values.label) {
			labelEn.value = values.label;
		}

		if (labelIt && values.label) {
			labelIt.value = values.label;
		}

		if (link) {
			if (values.rental) {
				link.value = `rental:${values.rental}`;
			} else if (values.page) {
				link.value = `page:${values.page}`;
			} else if (values.url) {
				link.value = 'custom';
			} else {
				link.value = '';
			}
		}

		if (custom && values.url) {
			custom.value = values.url;
		}

		syncLink(row);

		return row;
	}

	/** Appends rows and reports how many could be added. */
	function appendRows(list) {
		let added = 0;

		list.forEach((values) => {
			if (rows.querySelectorAll('[data-row]').length >= max) {
				return;
			}

			const row = createRow(values);

			if (row) {
				rows.append(row);
				added += 1;
			}
		});

		reindex();

		if (added) {
			const replaceMode = document.querySelector('input[name="mhs_hero_carousel[mode]"][value="replace"]');

			if (replaceMode) {
				replaceMode.checked = true;
			}

			reindex();
		}

		return added;
	}

	/** Best thumbnail URL from an attachment payload. */
	function thumbOf(attachment) {
		const sizes = attachment.sizes || {};
		return (sizes.medium_large || sizes.medium || sizes.thumbnail || {}).url || attachment.url || '';
	}

	/** The modal element of a frame, if it is on screen. */
	function modalOf(frame) {
		const el = frame.$el && frame.$el[0];

		if (!el) {
			return null;
		}

		return el.classList.contains('media-modal') ? el : el.closest('.media-modal');
	}

	/** Attachment IDs already used by a slide. */
	function usedIds() {
		return new Set(
			[...rows.querySelectorAll('[data-row] [data-id]')]
				.map((input) => input.value)
				.filter(Boolean)
		);
	}

	/** Tag the tiles whose photo is already in the carousel. */
	function markUsed(modal) {
		if (!modal) {
			return;
		}

		const used = usedIds();

		modal.querySelectorAll('.attachments-browser .attachment').forEach((tile) => {
			const isUsed = used.has(tile.dataset.id);

			tile.classList.toggle('is-used', isUsed);

			let badge = tile.querySelector('.mhs-hc-used');

			if (isUsed && !badge) {
				badge = document.createElement('span');
				badge.className = 'mhs-hc-used';
				badge.textContent = i18n.usedLabel || '';
				tile.append(badge);
			} else if (!isUsed && badge) {
				badge.remove();
			}
		});
	}

	/** Keep the "in uso" tags in sync while the grid loads more photos. */
	function watchUsed(frame, modal) {
		const grid = modal && modal.querySelector('.attachments-browser .attachments');

		markUsed(modal);

		// The grid is rebuilt on every open, so an observer bound to a previous
		// grid would be watching detached nodes. Rebind when it changes, and
		// mark again once the first page of photos has rendered.
		if (grid) {
			const previous = modal.__mhsUsedObserver;

			if (!previous || previous.__grid !== grid) {
				if (previous) {
					previous.disconnect();
				}

				const observer = new MutationObserver(() => markUsed(modal));

				observer.observe(grid, { childList: true, subtree: true });
				observer.__grid = grid;
				modal.__mhsUsedObserver = observer;
			}
		}

		window.setTimeout(() => markUsed(modal), 400);
		window.setTimeout(() => markUsed(modal), 1200);
	}

	/** Show only the photos of one rental, or all of them with 0. */
	function applyRentalFilter(frame, id) {
		const state = frame.state();
		const library = state && state.get('library');

		frame.__filter = id;

		if (!library) {
			return;
		}

		if (id > 0) {
			library.props.set('mhs_rental', id);
		} else {
			library.props.unset('mhs_rental');
		}
	}

	/**
	 * Add a "Filtra per casa" select to the media toolbar, so the library shows
	 * only the photos of one rental when that is what is being chosen. Core
	 * already uses the first toolbar column for the date filter, so the select
	 * goes in the second one, with a visible caption.
	 */
	function addRentalFilter(frame, modal) {
		if (!modal || !rentals.length) {
			return;
		}

		const toolbar = modal.querySelector('.media-toolbar-secondary');

		if (!toolbar) {
			return;
		}

		if (toolbar.querySelector('[data-rental-filter]')) {
			const existing = toolbar.querySelector('[data-rental-filter]');
			const wanted = String(frame.__preset || 0);

			if (existing.value !== wanted) {
				existing.value = wanted;
				applyRentalFilter(frame, Number(wanted));
			}

			return;
		}

		const label = document.createElement('label');
		label.className = 'mhs-hc-rental-filter';

		const text = document.createElement('span');
		text.className = 'mhs-hc-rental-filter__caption';
		text.textContent = i18n.filterLabel || '';

		const select = document.createElement('select');
		select.setAttribute('data-rental-filter', '');
		select.setAttribute('aria-label', i18n.filterLabel || '');

		const all = document.createElement('option');
		all.value = '0';
		all.textContent = i18n.filterAll || 'All';
		select.append(all);

		rentals.forEach((rental) => {
			const option = document.createElement('option');
			option.value = String(rental.id);
			option.textContent = rental.label;
			select.append(option);
		});

		select.value = String(frame.__preset || 0);

		select.addEventListener('change', () => {
			applyRentalFilter(frame, Number(select.value || 0));
		});

		label.append(text, select);
		toolbar.insertBefore(label, toolbar.firstChild);

		if (Number(select.value || 0) > 0) {
			applyRentalFilter(frame, Number(select.value));
		} else {
			frame.__filter = 0;
		}
	}

	/**
	 * WordPress can open the frame on the "Upload files" tab even though the
	 * library state is selected, which hides the photos people came to pick.
	 * The router tabs have stable ids, so clicking the library tab works in any
	 * admin language; retry for a moment in case the router renders late.
	 */
	function landOnLibrary(frame) {
		let attempts = 0;

		const land = () => {
			const modal = modalOf(frame);
			const library = modal && modal.querySelector('#menu-item-browse');

			if (library && 'true' !== library.getAttribute('aria-selected')) {
				library.click();
			}

			attempts += 1;

			if (attempts < 12 && (!library || 'true' !== library.getAttribute('aria-selected'))) {
				window.setTimeout(land, 100);
			}
		};

		window.setTimeout(land, 80);
	}

	/** One media frame, always opening on the photo library. */
	function mediaFrame(multiple) {
		const frame = window.wp.media({
			title: multiple && i18n.titleMany ? i18n.titleMany : i18n.title,
			library: { type: 'image' },
			button: { text: multiple && i18n.buttonMany ? i18n.buttonMany : i18n.button },
			multiple: Boolean(multiple),
			state: 'library',
		});

		frame.on('open', () => {
			const modal = modalOf(frame);

			if (modal) {
				modal.classList.add('mhs-hc-media');
			}

			addRentalFilter(frame, modal);
			watchUsed(frame, modal);
			landOnLibrary(frame);
		});

		return frame;
	}

	let singleFrame = null;
	let manyFrame = null;

	/**
	 * The frame behind "Scegli/Cambia foto", created once and reused so the
	 * admin does not pile up hidden modals.
	 */
	function singlePicker() {
		if (singleFrame) {
			return singleFrame;
		}

		singleFrame = mediaFrame(false);

		// Start from the photo already in the row, so "Cambia foto" shows what
		// is being replaced instead of an unrelated first image.
		singleFrame.on('open', () => {
			const state = singleFrame.state();
			const row = singleFrame.__row;

			if (!state) {
				return;
			}

			state.get('selection').reset();

			const current = Number(row?.querySelector('[data-id]')?.value || 0);

			if (current > 0) {
				const attachment = window.wp.media.attachment(current);
				attachment.fetch();
				state.get('selection').add(attachment);
			}
		});

		singleFrame.on('select', () => {
			const row = singleFrame.__row;

			if (!row) {
				return;
			}

			const attachment = singleFrame.state().get('selection').first().toJSON();
			const image = row.querySelector('[data-thumb] img');
			const empty = row.querySelector('.mhs-hc-thumb__empty');
			const pick = row.querySelector('[data-pick]');
			const id = row.querySelector('[data-id]');
			const linkSelect = row.querySelector('[data-link]');
			const filterRental = rentals.find((choice) => Number(choice.id) === Number(singleFrame.__filter || 0));
			let rental = null;

			if (id) {
				id.value = attachment.id;
			}

			if (image) {
				image.src = thumbOf(attachment);
				image.alt = '';
				image.hidden = false;
			}

			if (empty) {
				empty.hidden = true;
			}

			if (pick && i18n.replace) {
				pick.textContent = i18n.replace;
			}

			// A photo picked under a rental filter belongs to that rental, but
			// the caption must match the link the row actually has: only point
			// it there (and rename) when the row has no link yet.
			if (linkSelect && '' === linkSelect.value && filterRental) {
				linkSelect.value = `rental:${filterRental.id}`;
				rental = filterRental;
				syncLink(row);
			} else if (linkSelect && linkSelect.value.startsWith('rental:')) {
				rental = rentals.find((choice) => Number(choice.id) === Number(linkSelect.value.slice(7))) || null;
			}

			// Fill captions from the rental name, else from the photo title,
			// but never overwrite what the person already typed.
			const title = rental ? rental.label : (attachment.title || attachment.filename || '');
			const labelEn = row.querySelector('input[name$="[label_en]"]');
			const labelIt = row.querySelector('input[name$="[label_it]"]');

			if ('' !== title) {
				if (labelEn && '' === labelEn.value.trim()) {
					labelEn.value = title;
				}

				if (labelIt && '' === labelIt.value.trim()) {
					labelIt.value = title;
				}
			}

			reindex();
		});

		return singleFrame;
	}

	/** Open the media frame for one row and write the choice back into it. */
	function pickPhoto(row) {
		if (!window.wp || !window.wp.media) {
			return;
		}

		const frame = singlePicker();
		const link = row.querySelector('[data-link]')?.value || '';

		frame.__row = row;
		frame.__preset = link.startsWith('rental:') ? Number(link.slice(7)) || 0 : 0;
		frame.open();
	}

	/** Add several photos in one go: one slide per chosen image. */
	function pickMany() {
		if (!window.wp || !window.wp.media) {
			return;
		}

		if (!manyFrame) {
			manyFrame = mediaFrame(true);

			manyFrame.on('open', () => {
				const state = manyFrame.state();

				if (state) {
					state.get('selection').reset();
				}
			});

			manyFrame.on('select', () => {
				const chosen = manyFrame.state().get('selection').map((attachment) => attachment.toJSON());
				const filter = Number(manyFrame.__filter || 0);
				const rental = rentals.find((choice) => Number(choice.id) === filter);
				const values = chosen.map((attachment) => ({
					id: String(attachment.id),
					thumb: thumbOf(attachment),
					label: rental ? rental.label : (attachment.title || attachment.filename || ''),
					rental: rental ? rental.id : '',
				}));

				if (appendRows(values) && rows.lastElementChild) {
					rows.lastElementChild.querySelector('[data-pick]')?.focus();
				}
			});
		}

		manyFrame.__preset = 0;
		manyFrame.open();
	}

	rows.addEventListener('click', (event) => {
		const row = event.target.closest('[data-row]');

		if (!row) {
			return;
		}

		if (event.target.closest('[data-pick]')) {
			pickPhoto(row);
			return;
		}

		const move = event.target.closest('[data-move]');

		if (move) {
			const direction = Number(move.dataset.move) < 0 ? -1 : 1;
			const sibling = direction < 0 ? row.previousElementSibling : row.nextElementSibling;

			if (!sibling) {
				return;
			}

			rows.insertBefore(row, direction < 0 ? sibling : sibling.nextElementSibling);
			reindex();
			row.querySelector(`[data-move="${direction}"]`)?.focus();
			return;
		}

		if (event.target.closest('[data-remove]')) {
			const neighbour = row.nextElementSibling || row.previousElementSibling;
			row.remove();
			reindex();

			if (neighbour) {
				neighbour.querySelector('[data-pick]')?.focus();
			} else {
				addButton.focus();
			}
		}
	});

	// Captions feed the preview while typing.
	rows.addEventListener('input', (event) => {
		if (event.target.matches('input[type="text"]')) {
			renderPreview([...rows.querySelectorAll('[data-row]')].map(rowData));
		}
	});

	rows.addEventListener('change', (event) => {
		if (!event.target.matches('[data-link]')) {
			return;
		}

		const row = event.target.closest('[data-row]');

		if (row) {
			syncLink(row);
		}
	});

	addButton.addEventListener('click', () => {
		if (!appendRows([{}])) {
			return;
		}

		rows.lastElementChild?.querySelector('[data-pick]')?.focus();
	});

	if (addManyButton) {
		addManyButton.addEventListener('click', pickMany);
	}

	// Copy one default slide into the list.
	document.querySelectorAll('[data-copy]').forEach((button) => {
		button.addEventListener('click', () => {
			const slide = defaults[Number(button.dataset.copy)];

			if (!slide) {
				return;
			}

			// The theme photo is not an attachment: copy it as an empty slot with
			// the caption already filled, so a photo can be chosen right away.
			const added = appendRows([
				{
					id: slide.id ? String(slide.id) : '',
					label: slide.label,
					rental: slide.rental || '',
					url: slide.url,
					thumb: slide.thumb,
				},
			]);

			if (added) {
				rows.lastElementChild.querySelector('[data-pick]')?.focus();
			}
		});
	});

	if (copyAll) {
		copyAll.addEventListener('click', () => {
			const added = appendRows(
				defaults.map((slide) => ({
					id: slide.id ? String(slide.id) : '',
					label: slide.label,
					rental: slide.rental || '',
					url: slide.url,
					thumb: slide.thumb,
				}))
			);

			if (added) {
				rows.lastElementChild?.querySelector('[data-pick]')?.focus();
			}
		});
	}

	modeInputs.forEach((input) => {
		input.addEventListener('change', reindex);
	});

	reindex();
})();