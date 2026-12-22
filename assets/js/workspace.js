(function () {
	'use strict';

	const workspace = document.querySelector('#hupci-workspace');
	const config = window.hupciConfig;
	if (!workspace || !config) {
		return;
	}

	const { labels } = config;
	const find = (name, container = workspace) => container.querySelector('[data-hupci-' + name + ']');
	const heading = document.querySelector('#hupci-heading');
	const grid = workspace.querySelector('#hupci-items');
	const template = workspace.querySelector('#hupci-item-template');
	const loading = workspace.querySelector('#hupci-loading');
	const empty = workspace.querySelector('#hupci-empty');
	const loadError = workspace.querySelector('#hupci-load-error');
	const loadMore = workspace.querySelector('#hupci-load-more');
	const filtersForm = find('filters');
	const selectVisible = find('select-visible');
	const sameImage = find('same-image');
	const matchSku = find('match-sku');
	const reviewDialog = find('review');
	const pendingBar = find('pending-bar');
	const confirmAllButton = find('confirm-all');
	const modeBox = find('modo');
	const perPage = find('per-page');
	const sessionBox = find('session');
	const sessionTemplate = workspace.querySelector('[data-hupci-session-item]');
	const coveragePanel = find('coverage');
	const canUseMedia = [true, 1, '1'].includes(config.canUseMedia);

	const rows = new Map();
	const selectedIds = new Set();
	const settledIds = new Set();
	const lockedIds = new Set();
	// Fotos puestas en una tarjeta que esperan «Confirmar» (modo confirmar): productId => { item, image, entry }.
	const pending = new Map();
	const session = [];
	let filters = {};
	let viewRevision = 0;
	let nextCursor = 0;
	let pageRequest = null;
	let mediaFrame = null;
	let selectedTarget = null;
	let matching = false;
	let review = null;
	let mode = config.modoCarga === 'directo' ? 'directo' : 'confirmar';
	let confirmingAll = false;
	let tray = null;
	let coverageFilter = '';
	let coverageRequest = null;
	let coverageTimer = null;

	function format(text, value) {
		return text.replace('%s', () => String(value));
	}

	function counts(successes, failures, message = labels.bulkCompleted) {
		return message.replace('%1$s', String(successes)).replace('%2$s', String(failures));
	}

	async function request(url, options, fallback) {
		const headers = { 'X-WP-Nonce': config.nonce, Accept: 'application/json' };
		if (options.body) {
			headers['Content-Type'] = 'application/json';
		}
		const response = await window.fetch(url, { ...options, headers, credentials: 'same-origin' });
		const data = await response.json().catch(() => null);
		if (!response.ok || !data) {
			const error = new Error(data?.message || fallback);
			error.code = data?.code;
			throw error;
		}
		return data;
	}

	function post(url, body, fallback) {
		return request(url, { method: 'POST', body: JSON.stringify(body) }, fallback);
	}

	function catalogUrl(base, after) {
		const url = new window.URL(base, window.location.href);
		url.searchParams.set('after', String(after));
		for (const [key, value] of Object.entries(filters)) {
			if (value && value !== '0') {
				url.searchParams.set(key, value);
			}
		}
		return url;
	}

	function pendingUrl(after) {
		const url = catalogUrl(config.pendingUrl, after);
		if (coverageFilter) {
			url.searchParams.set('coverage', coverageFilter);
		}
		return url;
	}

	function selectableRows() {
		return Array.from(rows.values()).filter(({ item, readOnly }) => !readOnly && !lockedIds.has(item.id));
	}

	function updateControls() {
		const active = tray?.selected();
		const ready = tray?.ready().length || 0;
		const selectable = selectableRows();
		let checked = 0;
		for (const row of rows.values()) {
			const busy = lockedIds.has(row.item.id);
			if (row.select) {
				row.select.disabled = busy || row.readOnly || !canUseMedia;
				row.select.checked = selectedIds.has(row.item.id);
			}
			if (row.assign) {
				row.assign.disabled = !active || busy || row.readOnly;
			}
			row.choose.disabled = !canUseMedia || busy || row.readOnly;
			if (row.confirm) {
				row.confirm.disabled = busy;
				row.discard.disabled = busy;
			}
			if (row.retryButton) {
				row.retryButton.disabled = busy;
			}
			if (!busy && selectedIds.has(row.item.id)) {
				checked++;
			}
		}
		if (selectVisible) {
			selectVisible.closest('.hupci-selection').hidden = !canUseMedia || coverageFilter === 'own';
			selectVisible.checked = selectable.length > 0 && checked === selectable.length;
			selectVisible.indeterminate = checked > 0 && checked < selectable.length;
			selectVisible.disabled = !selectable.length;
		}
		const count = find('selection-count');
		if (count) {
			count.textContent = format(labels.selectionCount, selectedIds.size);
		}
		if (sameImage) {
			sameImage.disabled = !active || !checked || matching;
		}
		if (matchSku) {
			matchSku.disabled = !ready || matching;
		}
	}

	function updateGridStatus() {
		const busy = pageRequest !== null;
		grid.setAttribute('aria-busy', String(busy));
		loading.hidden = !busy;
		loadMore.hidden = !loadError.hidden || nextCursor === null || (busy && !rows.size);
		loadMore.disabled = busy;
		empty.hidden = busy || !loadError.hidden || nextCursor !== null || rows.size > 0 || grid.childElementCount > 0;
	}

	function setError(row, message, retryAction = null) {
		if (!row) {
			return;
		}
		const field = find('item-error', row.card);
		field.textContent = message;
		field.hidden = !message;
		row.retry = retryAction;
		if (row.retryButton) {
			row.retryButton.hidden = !retryAction;
		}
	}

	function setRowStatus(item, status) {
		const row = rows.get(item.id);
		if (row) {
			row.choose.textContent = status || labels.choose;
			row.choose.setAttribute('aria-label', status || format(labels.chooseFor, item.title));
		}
	}

	function removeCard(row, imageUrl) {
		rows.delete(row.item.id);
		selectedIds.delete(row.item.id);
		const finish = () => {
			if (!row.card.isConnected) {
				return;
			}
			const restoreFocus = row.card.contains(document.activeElement) || document.activeElement === document.body;
			const next = row.card.nextElementSibling?.querySelector('[data-hupci-choose]:not(:disabled)')
				|| row.card.previousElementSibling?.querySelector('[data-hupci-choose]:not(:disabled)');
			row.card.remove();
			updateGridStatus();
			if (restoreFocus) {
				(next || (!loadMore.hidden && !loadMore.disabled ? loadMore : heading)).focus();
			}
		};
		if (imageUrl) {
			const image = find('image', row.card);
			image.src = imageUrl;
			image.hidden = false;
			find('empty-image', row.card).hidden = true;
			row.choose.textContent = labels.assigned;
			row.choose.setAttribute('aria-label', labels.assigned);
			window.setTimeout(finish, 750);
		} else {
			finish();
		}
		updateControls();
	}

	async function assignProduct(item, image) {
		if (lockedIds.has(item.id)) {
			return { message: labels.saveError };
		}

		lockedIds.add(item.id);
		setError(rows.get(item.id), '');
		setRowStatus(item, labels.saving);
		updateControls();
		try {
			const result = await post(config.assignmentsUrl, { id: item.id, image_id: image.imageId }, labels.saveError);
			const row = coverageFilter === 'own' ? null : rows.get(item.id);
			const product = { ...item, id: Number(result.id) };
			dropPending(product.id);
			refreshCoverage();
			settledIds.add(product.id);
			if (row) {
				removeCard(row, result.image_url);
			}
			return {
				record: {
					product,
					image: { ...image, url: image.url || result.image_url },
					preview: result.image_url || image.url || '',
					token: result.undo_token,
					revision: row ? viewRevision : null,
				},
			};
		} catch (error) {
			const stale = error.code === 'hupci_image_exists' || error.code === 'hupci_target_unavailable';
			if (stale) {
				refreshCoverage();
				settledIds.add(item.id);
				const row = rows.get(item.id);
				if (row) {
					removeCard(row);
				}
			}
			return { message: error.code ? error.message : labels.saveError, stale };
		} finally {
			lockedIds.delete(item.id);
			setRowStatus(item, '');
			updateControls();
		}
	}

	// «Cargadas en esta sesión»: cada producto guardado, lo último primero, con su propio Deshacer.
	function remember(records) {
		if (!sessionBox) {
			return;
		}
		for (const record of records) {
			const view = sessionTemplate.content.firstElementChild.cloneNode(true);
			const loaded = { record, view, busy: false, undone: false };
			const image = find('session-image', view);
			if (record.preview) {
				image.src = record.preview;
				image.hidden = false;
			}
			find('session-title', view).textContent = record.product.title;
			const edit = find('session-edit', view);
			if (config.editUrl) {
				edit.href = config.editUrl.replace('__ID__', String(record.product.id));
				edit.setAttribute('aria-label', format(labels.sessionEditFor, record.product.title));
				edit.hidden = false;
			}
			const undo = find('session-undo', view);
			undo.hidden = !record.token;
			undo.setAttribute('aria-label', format(labels.sessionUndoFor, record.product.title));
			undo.addEventListener('click', () => void undoOne(loaded));
			session.unshift(loaded);
			find('session-list', sessionBox).prepend(view);
		}
		updateSession();
	}

	function updateSession() {
		sessionBox.hidden = !session.length;
		find('session-count', sessionBox).textContent = String(session.filter(({ undone }) => !undone).length);
	}

	async function undoOne(loaded) {
		if (loaded.busy || loaded.undone) {
			return;
		}
		const { record, view } = loaded;
		const undo = find('session-undo', view);
		const status = find('session-status', view);
		loaded.busy = true;
		undo.disabled = true;
		status.textContent = labels.undoing;
		try {
			const product = await post(config.undoUrl, { id: record.product.id, token: record.token }, labels.undoError);
			await restoreProduct(product, record);
			tray?.addImages([record.image]);
			loaded.undone = true;
			view.classList.add('is-undone');
			undo.hidden = true;
			status.textContent = labels.sessionUndone;
			if (coverageFilter === 'own') {
				resetGrid();
			}
			refreshCoverage();
			announce(labels.undoSuccess);
		} catch (error) {
			status.textContent = error.code ? error.message : labels.undoError;
			// Un conflicto (el producto cambió después) no se arregla reintentando.
			undo.hidden = error.code === 'hupci_undo_conflict';
			undo.disabled = false;
		} finally {
			loaded.busy = false;
			updateSession();
			updateControls();
			updateGridStatus();
		}
	}

	// Soltar, «Elegir» y «Asignar aquí» llegan aquí: en modo confirmar la foto solo se pone en la tarjeta.
	function assignOne(item, image, entry = null) {
		const row = rows.get(item.id);
		if (mode === 'confirmar' && !row?.readOnly) {
			stage(item, image, entry);
			return;
		}
		void saveOne(item, image, entry);
	}

	async function saveOne(item, image, entry = null, quiet = false) {
		if (lockedIds.has(item.id) || (entry && !tray.setAssigning(entry, true))) {
			return null;
		}

		let result;
		try {
			result = await assignProduct(item, image);
		} finally {
			if (entry) {
				tray.setAssigning(entry, false);
			}
		}
		if (result.record) {
			if (entry) {
				tray.consume(entry);
			}
			remember([result.record]);
			if (coverageFilter === 'own') {
				resetGrid();
			}
			if (!quiet) {
				window.HUP.toast(format(labels.saved, item.title));
			}
		} else if (result.stale) {
			if (!quiet) {
				window.HUP.toast(result.message, 'error');
			}
		} else {
			setError(rows.get(item.id), result.message, () => saveOne(item, image, entry?.state === 'ready' ? entry : null));
		}
		return result;
	}

	function announce(message) {
		const live = find('live');
		if (live) {
			live.textContent = message;
		}
	}

	function paintPending(row) {
		const waiting = pending.get(row.item.id);
		row.card.classList.toggle('is-pending', Boolean(waiting));
		if (!row.pendingActions) {
			return;
		}
		row.pendingActions.hidden = !waiting;
		if (row.assign) {
			row.assign.hidden = Boolean(waiting) || !canUseMedia;
		}
		row.choose.hidden = Boolean(waiting);
		const image = find('image', row.card);
		if (waiting) {
			image.hidden = !waiting.image.url;
			if (waiting.image.url) {
				image.src = waiting.image.url;
			}
			find('empty-image', row.card).hidden = Boolean(waiting.image.url);
		} else if (!lockedIds.has(row.item.id)) {
			// Mientras se guarda, la foto se queda a la vista; removeCard la reemplaza al terminar.
			image.hidden = true;
			image.removeAttribute('src');
			find('empty-image', row.card).hidden = false;
		}
	}

	function updatePendingBar() {
		if (!pendingBar) {
			return;
		}
		pendingBar.hidden = !pending.size;
		find('pending-count', pendingBar).textContent = pending.size === 1 ? labels.pendingOne : format(labels.pendingCount, pending.size);
		confirmAllButton.disabled = confirmingAll;
	}

	function refreshPending(productId) {
		const row = rows.get(productId);
		if (row) {
			paintPending(row);
		}
		updatePendingBar();
		updateControls();
	}

	function stage(item, image, entry = null, keepError = false) {
		if (lockedIds.has(item.id) || (entry && !tray.setAssigning(entry, true, labels.trayPending))) {
			return;
		}
		const previous = pending.get(item.id);
		if (previous?.entry && previous.entry !== entry) {
			tray.setAssigning(previous.entry, false);
		}
		pending.set(item.id, { item, image, entry });
		if (!keepError) {
			setError(rows.get(item.id), '');
		}
		refreshPending(item.id);
		announce(format(labels.pendingFor, item.title));
	}

	// Saca la foto de la tarjeta sin guardar; la de la bandeja vuelve a quedar libre.
	function dropPending(productId, repaint = true) {
		const waiting = pending.get(productId);
		if (!waiting) {
			return null;
		}
		pending.delete(productId);
		if (waiting.entry) {
			tray.setAssigning(waiting.entry, false);
		}
		if (repaint) {
			refreshPending(productId);
		}
		return waiting;
	}

	async function confirmOne(productId, quiet = false) {
		if (lockedIds.has(productId) || !pending.has(productId)) {
			return null;
		}
		// Sin repintar todavía: así la foto no parpadea antes de que saveOne bloquee el producto.
		const { item, image, entry } = dropPending(productId, false);
		const usable = entry?.state === 'ready' ? entry : null;
		const saving = saveOne(item, image, usable, quiet);
		refreshPending(productId);
		const result = await saving;
		if (result && !result.record && !result.stale) {
			// Sigue pendiente para volver a confirmarla, con el error a la vista. «Reintentar» vuelve a
			// confirmar: el saveOne del error no podría, porque la foto de la bandeja queda tomada otra vez.
			stage(item, image, usable?.state === 'ready' ? usable : null, true);
			setError(rows.get(productId), result.message, () => confirmOne(productId));
		}
		return result;
	}

	async function confirmAll() {
		if (confirmingAll || !pending.size) {
			return;
		}
		confirmingAll = true;
		updatePendingBar();
		const results = await runLimited(Array.from(pending.keys()), (productId) => confirmOne(productId, true));
		confirmingAll = false;
		updatePendingBar();
		const saved = results.filter((result) => result?.record).length;
		const summary = counts(saved, results.length - saved);
		announce(summary);
		window.HUP.toast(summary, saved === results.length ? undefined : 'error');
	}

	// La cantidad ya viaja con los filtros (name="per_page"); aquí solo se recuerda para la próxima visita.
	async function savePerPage() {
		try {
			await post(config.preferenciasUrl, { por_pagina: Number(perPage.value) }, labels.modeError);
		} catch (error) {
			window.HUP.toast(error.message || labels.modeError, 'error');
		}
	}

	async function saveMode(value) {
		const previous = mode;
		mode = value === 'directo' ? 'directo' : 'confirmar';
		try {
			await post(config.preferenciasUrl, { modo_carga: mode }, labels.modeError);
			window.HUP.toast(labels.modeSaved);
		} catch (error) {
			mode = previous;
			for (const radio of modeBox.querySelectorAll('input[name="hupci_modo_carga"]')) {
				radio.checked = radio.value === mode;
			}
			window.HUP.toast(error.message || labels.modeError, 'error');
		}
	}

	async function uploadToProduct(item, entry, retrying = false) {
		if (lockedIds.has(item.id)) {
			return;
		}

		lockedIds.add(item.id);
		setError(rows.get(item.id), '');
		setRowStatus(item, labels.trayUploading);
		updateControls();
		let ready;
		try {
			ready = await (retrying ? tray.retry(entry) : tray.whenReady(entry));
		} finally {
			lockedIds.delete(item.id);
			setRowStatus(item, '');
			updateControls();
		}
		if (ready) {
			await assignOne(item, photo(entry), entry);
		} else {
			setError(rows.get(item.id), entry.error || labels.trayError, entry.retryable ? () => uploadToProduct(item, entry, true) : null);
		}
	}

	function photo(entry) {
		return { imageId: entry.imageId, title: entry.title, url: entry.url };
	}

	function chooseImage(item) {
		if (!window.wp?.media) {
			window.HUP.toast(labels.mediaError, 'error');
			return;
		}
		if (!mediaFrame) {
			mediaFrame = window.wp.media({
				title: labels.choose,
				button: { text: labels.confirmImage },
				library: { type: 'image' },
				multiple: false,
			});
			mediaFrame.on('open', () => mediaFrame.state()?.get('selection')?.reset());
			mediaFrame.on('select', () => {
				const attachment = mediaFrame.state()?.get('selection')?.first();
				const itemToAssign = selectedTarget;
				selectedTarget = null;
				if (itemToAssign && attachment?.id) {
					const data = attachment.toJSON ? attachment.toJSON() : {};
					void assignOne(itemToAssign, {
						imageId: Number(attachment.id),
						title: data.filename || data.title || labels.choose,
						url: data.sizes?.thumbnail?.url || data.url || '',
					});
				}
			});
		}
		selectedTarget = item;
		mediaFrame.open();
	}

	function bindDrop(row) {
		const zone = find('card-drop', row.card);
		const accepts = (transfer) => transfer && tray && (tray.canDrag(transfer) || Array.from(transfer.types).includes('Files'));
		zone.addEventListener('dragover', (event) => {
			if (lockedIds.has(row.item.id) || !accepts(event.dataTransfer)) {
				return;
			}
			event.preventDefault();
			event.dataTransfer.dropEffect = 'copy';
			zone.classList.add('is-drop-target');
		});
		zone.addEventListener('dragleave', (event) => {
			if (!zone.contains(event.relatedTarget)) {
				zone.classList.remove('is-drop-target');
			}
		});
		zone.addEventListener('drop', (event) => {
			zone.classList.remove('is-drop-target');
			if (!accepts(event.dataTransfer)) {
				return;
			}
			event.preventDefault();
			if (lockedIds.has(row.item.id)) {
				return;
			}
			const files = Array.from(event.dataTransfer.files);
			if (files.length > 1) {
				setError(row, labels.dropOne);
				return;
			}
			if (files.length === 1) {
				const [entry] = tray.queueFiles(files);
				if (entry) {
					void uploadToProduct(row.item, entry);
				}
				return;
			}
			const entry = tray.dragged(event.dataTransfer);
			if (entry) {
				void assignOne(row.item, photo(entry), entry);
			}
		});
	}

	function renderItem(item, ordered = false) {
		const readOnly = coverageFilter === 'own';
		if (rows.has(item.id) || (!readOnly && settledIds.has(item.id))) {
			return false;
		}
		const card = template.content.firstElementChild.cloneNode(true);
		card.dataset.hupciProductId = String(item.id);
		find('title', card).textContent = item.title;
		const sku = find('sku', card);
		if (item.sku) {
			sku.textContent = format(labels.sku, item.sku);
			sku.hidden = false;
		}

		const row = {
			item,
			card,
			choose: find('choose', card),
			assign: find('assign', card),
			select: find('select-target', card),
			retryButton: find('item-retry', card),
			pendingActions: find('pending-actions', card),
			confirm: find('confirm', card),
			discard: find('discard', card),
			retry: null,
			readOnly,
		};
		if (row.confirm) {
			row.confirm.setAttribute('aria-label', format(labels.confirmFor, item.title));
			row.discard.setAttribute('aria-label', format(labels.discardFor, item.title));
			row.confirm.addEventListener('click', () => void confirmOne(item.id));
			row.discard.addEventListener('click', () => dropPending(item.id));
		}
		row.choose.setAttribute('aria-label', format(labels.chooseFor, item.title));
		row.choose.addEventListener('click', () => chooseImage(item));
		if (row.assign) {
			row.assign.setAttribute('aria-label', format(labels.assignHereFor, item.title));
			row.assign.addEventListener('click', () => {
				const entry = tray?.selected();
				if (entry) {
					void assignOne(item, photo(entry), entry);
				}
			});
		}
		if (row.select) {
			row.select.setAttribute('aria-label', format(labels.selectFor, item.title));
			row.select.addEventListener('change', () => {
				if (row.select.checked) {
					selectedIds.add(item.id);
				} else {
					selectedIds.delete(item.id);
				}
				updateControls();
			});
		}
		row.retryButton?.addEventListener('click', () => row.retry?.());
		if (readOnly) {
			showOwnedImage(row);
		} else if (canUseMedia) {
			bindDrop(row);
		}
		const cards = ordered ? Array.from(grid.children) : [];
		cards.find((existing) => Number(existing.dataset.hupciProductId) === item.id)?.remove();
		const sibling = cards.find((existing) => Number(existing.dataset.hupciProductId) > item.id);
		grid.insertBefore(card, sibling || null);
		rows.set(item.id, row);
		if (pending.has(item.id)) {
			paintPending(row);
		}
		/**
		 * Se dibujó la tarjeta de un producto. Los addons agregan aquí sus acciones.
		 *
		 * @param {HTMLElement} card Tarjeta (article).
		 * @param {Object}      item Datos del producto (filtro PHP hupci_producto_item).
		 * @param {Object}      context { foot: pie de la tarjeta, readOnly: true en «Con foto propia» }.
		 */
		window.wp?.hooks?.doAction('hupci.cuadricula.tarjeta', card, item, {
			foot: card.querySelector('.hupci-item-foot'),
			readOnly,
		});
		return true;
	}

	function showOwnedImage(row) {
		if (row.item.image_url) {
			const image = find('image', row.card);
			image.src = row.item.image_url;
			image.hidden = false;
			find('empty-image', row.card).hidden = true;
		}
		row.choose.hidden = true;
		if (row.assign) {
			row.assign.hidden = true;
		}
		if (row.select) {
			row.select.closest('label').hidden = true;
		}
		const edit = find('edit', row.card);
		if (edit && row.item.edit_url) {
			edit.href = row.item.edit_url;
			edit.hidden = false;
			edit.setAttribute('aria-label', format(labels.coverageEditFor, row.item.title));
		}
	}

	async function loadPage() {
		if (pageRequest || nextCursor === null) {
			return;
		}
		const controller = new window.AbortController();
		pageRequest = controller;
		loadError.hidden = true;
		updateGridStatus();

		try {
			let rendered;
			do {
				const page = await request(pendingUrl(nextCursor), { signal: controller.signal }, labels.loadError);
				if (controller.signal.aborted) {
					return;
				}
				if (page.next_cursor !== null && (!Number.isSafeInteger(page.next_cursor) || page.next_cursor <= nextCursor)) {
					throw new Error(labels.loadError);
				}
				rendered = 0;
				for (const item of page.items) {
					if (renderItem(item)) {
						rendered++;
					}
				}
				nextCursor = page.next_cursor;
				updateControls();
			} while (!rendered && nextCursor !== null);
		} catch (error) {
			if (!controller.signal.aborted) {
				find('load-error-text', loadError).textContent = error.code ? error.message : labels.loadError;
				loadError.hidden = false;
			}
		} finally {
			if (pageRequest === controller) {
				pageRequest = null;
				updateGridStatus();
			}
		}
	}

	function applyFilters() {
		const nextFilters = Object.fromEntries(new window.FormData(filtersForm));
		if (JSON.stringify(nextFilters) === JSON.stringify(filters)) {
			return;
		}
		filters = nextFilters;
		resetGrid();
		refreshCoverage();
	}

	function resetGrid() {
		const title = find('empty-title', empty);
		if (title) {
			title.textContent = coverageFilter === 'own' ? labels.coverageOwnEmpty : labels.coveragePendingEmpty;
		}
		viewRevision++;
		pageRequest?.abort();
		pageRequest = null;
		nextCursor = 0;
		selectedIds.clear();
		rows.clear();
		grid.replaceChildren();
		updateControls();
		void loadPage();
	}

	function syncCoverageSelection() {
		if (!coveragePanel) {
			return;
		}
		for (const button of coveragePanel.querySelectorAll('[data-hupci-coverage-mode]')) {
			button.setAttribute('aria-pressed', String(button.dataset.hupciCoverageMode === coverageFilter));
		}
		find('coverage-clear', coveragePanel).hidden = !coverageFilter;
	}

	function selectCoverage(value) {
		if (value === coverageFilter) {
			return;
		}
		coverageFilter = value;
		syncCoverageSelection();
		resetGrid();
	}

	function showCoverage(counts, rules) {
		for (const [group, count] of Object.entries(counts)) {
			const button = find('coverage-' + group, coveragePanel);
			find('coverage-count', button).textContent = count.toLocaleString();
			button.disabled = !count;
		}

		const list = find('coverage-rules', coveragePanel);
		const template = find('coverage-rule', coveragePanel);
		const focused = document.activeElement?.dataset.hupciCoverageMode;
		const fragment = document.createDocumentFragment();
		let refocus = null;
		for (const rule of Array.from(rules.values()).sort((a, b) => a.label.localeCompare(b.label))) {
			const row = template.content.cloneNode(true);
			const button = find('coverage-rule-button', row);
			const key = 'rule:' + rule.key;
			button.dataset.hupciCoverageMode = key;
			find('coverage-rule-label', row).textContent = rule.label;
			find('coverage-count', row).textContent = rule.count.toLocaleString();
			button.addEventListener('click', () => selectCoverage(key));
			fragment.append(row);
			if (focused === key) {
				refocus = button;
			}
		}
		list.replaceChildren(fragment);
		list.hidden = !rules.size;
		refocus?.focus({ preventScroll: true });
		syncCoverageSelection();
	}

	async function loadCoverage() {
		const controller = new window.AbortController();
		coverageRequest = controller;
		coveragePanel.setAttribute('aria-busy', 'true');
		const indicator = find('coverage-loading', coveragePanel);
		const errorNotice = find('coverage-error', coveragePanel);
		const retryButton = find('coverage-retry', coveragePanel);
		indicator.hidden = false;
		errorNotice.hidden = true;
		if (retryButton) {
			retryButton.hidden = true;
		}

		const counts = { own: 0, default: 0, native: 0 };
		const rules = new Map();
		try {
			let cursor = 0;
			do {
				const url = catalogUrl(config.coverageUrl, cursor);
				const page = await request(url, { signal: controller.signal }, labels.coverageError);
				if (controller.signal.aborted) {
					return;
				}
				if (page.next_cursor !== null && (!Number.isSafeInteger(page.next_cursor) || page.next_cursor <= cursor)) {
					throw new Error(labels.coverageError);
				}
				for (const group of Object.keys(counts)) {
					counts[group] += Number(page.counts[group]) || 0;
				}
				for (const rule of page.rules) {
					const prior = rules.get(rule.key);
					rules.set(rule.key, { ...rule, count: (prior?.count || 0) + rule.count });
				}
				cursor = page.next_cursor;
			} while (cursor !== null);
			showCoverage(counts, rules);
		} catch (error) {
			if (!controller.signal.aborted) {
				errorNotice.textContent = error.code ? error.message : labels.coverageError;
				errorNotice.hidden = false;
				if (retryButton) {
					retryButton.hidden = false;
				}
			}
		} finally {
			if (coverageRequest === controller) {
				coverageRequest = null;
				indicator.hidden = true;
				coveragePanel.setAttribute('aria-busy', 'false');
			}
		}
	}

	function refreshCoverage() {
		if (!coveragePanel || !config.coverageUrl) {
			return;
		}
		coverageRequest?.abort();
		window.clearTimeout(coverageTimer);
		coverageTimer = window.setTimeout(loadCoverage, 180);
	}

	async function restoreProduct(product, record) {
		settledIds.delete(product.id);
		if (coverageFilter === 'own') {
			const row = rows.get(product.id);
			if (row) {
				removeCard(row);
			}
			return;
		}
		const revision = viewRevision;
		if (!coverageFilter && (record.revision === revision || !Object.values(filters).some((value) => value && value !== '0'))) {
			renderItem(product, true);
			return;
		}
		// El producto pudo haberse asignado con otros filtros o desde una propuesta SKU.
		try {
			const page = await request(pendingUrl(product.id - 1), {}, labels.loadError);
			const item = page.items.find(({ id }) => id === product.id);
			if (item && revision === viewRevision) {
				renderItem(item, true);
			}
		} catch {
			// La reversión ya se guardó; la próxima consulta recuperará el producto.
		}
	}

	async function runLimited(items, operation) {
		const results = [];
		let queueIndex = 0;
		const worker = async () => {
			while (queueIndex < items.length) {
				const index = queueIndex++;
				results[index] = await operation(items[index]);
			}
		};
		await Promise.all(Array.from({ length: Math.min(2, items.length) }, worker));
		return results;
	}

	function updateReviewControls() {
		find('review-close', reviewDialog).disabled = review.busy;
		find('review-confirm', reviewDialog).disabled = review.busy || !review.items.some((item) => item.input.checked && !item.input.disabled);
	}

	function renderReviewItem(item) {
		const template = find('review-item');
		const fragment = template.content.cloneNode(true);
		item.input = find('review-select', fragment);
		item.statusField = find('review-status', fragment);
		const img = find('review-image', fragment);
		if (item.entry.url) {
			img.src = item.entry.url;
			img.hidden = false;
		}
		find('review-name', fragment).textContent = item.entry.title;
		find('review-target', fragment).textContent = item.product
			? item.product.title + (item.product.sku ? ' · ' + format(labels.sku, item.product.sku) : '')
			: (item.ambiguous ? labels.ambiguousSku : labels.noSkuMatches);
		item.statusField.textContent = item.duplicate ? labels.duplicateSku : '';
		item.input.setAttribute('aria-label', item.product ? item.product.title + ' · ' + item.entry.title : item.entry.title);
		item.input.checked = Boolean(item.product && !item.duplicate);
		item.input.disabled = !item.product;
		item.input.addEventListener('change', () => {
			if (item.input.checked && review.mode === 'sku') {
				for (const other of review.items) {
					if (other !== item && other.product?.id === item.product.id) {
						other.input.checked = false;
					}
				}
			}
			updateReviewControls();
		});
		return fragment;
	}

	function openReview(mode, items) {
		review = { mode, items, busy: false };
		find('review-title', reviewDialog).textContent = mode === 'same' ? labels.sameReviewTitle : labels.skuReviewTitle;
		const fragment = document.createDocumentFragment();
		for (const item of items) {
			fragment.append(renderReviewItem(item));
		}
		find('review-list', reviewDialog).replaceChildren(fragment);
		find('review-summary', reviewDialog).textContent = '';
		find('review-confirm', reviewDialog).textContent = labels.reviewConfirm;
		updateReviewControls();
		reviewDialog.hidden = false;
	}

	async function reviewSku() {
		const ready = tray.ready();
		if (!ready.length || matching) {
			return;
		}
		matching = true;
		updateControls();
		try {
			const matches = new Map();
			const imageIds = Array.from(new Set(ready.map(({ imageId }) => imageId)));
			for (let index = 0; index < imageIds.length; index += 50) {
				const response = await post(config.skuUrl, { image_ids: imageIds.slice(index, index + 50) }, labels.skuError);
				for (const match of response.items) {
					matches.set(match.image_id, match);
				}
			}

			const frequencies = new Map();
			for (const match of matches.values()) {
				if (match.product) {
					frequencies.set(match.product.id, (frequencies.get(match.product.id) || 0) + 1);
				}
			}
			openReview('sku', ready.map((entry) => {
				const match = matches.get(entry.imageId);
				const product = match?.product && !settledIds.has(match.product.id) ? match.product : null;
				return {
					entry,
					product,
					ambiguous: match?.status === 'ambiguous',
					duplicate: product ? frequencies.get(product.id) > 1 : false,
				};
			}));
		} catch (error) {
			window.HUP.toast(error.code ? error.message : labels.skuError, 'error');
		} finally {
			matching = false;
			updateControls();
		}
	}

	function reviewSameImage() {
		const entry = tray.selected();
		const items = selectableRows().filter(({ item }) => selectedIds.has(item.id));
		if (entry && items.length) {
			openReview('same', items.map(({ item }) => ({ entry, product: item })));
		}
	}

	async function applyReview() {
		if (review.busy) {
			return;
		}
		const selected = review.items.filter((item) => item.input.checked && !item.input.disabled);
		if (!selected.length) {
			return;
		}
		review.busy = true;
		const confirm = find('review-confirm', reviewDialog);
		confirm.textContent = labels.reviewBusy;
		const available = new Map();

		for (const item of selected) {
			if (!available.has(item.entry)) {
				available.set(item.entry, tray.setAssigning(item.entry, true));
			}
		}
		updateReviewControls();

		const results = await runLimited(selected, async (item) => {
			const result = available.get(item.entry) ? await assignProduct(item.product, photo(item.entry)) : { message: labels.saveError };
			item.statusField.textContent = result.record ? labels.assigned : result.message;
			item.input.disabled = Boolean(result.record || result.stale);
			if (result.record || result.stale) {
				item.input.checked = false;
			} else {
				setError(rows.get(item.product.id), result.message, () => assignOne(item.product, photo(item.entry), item.entry.state === 'ready' ? item.entry : null));
			}
			return result;
		});

		for (const [entry, locked] of available) {
			if (locked) {
				tray.setAssigning(entry, false);
				const outcomes = results.filter((result, index) => selected[index].entry === entry);
				if (outcomes.length && outcomes.every(({ record }) => record)) {
					tray.consume(entry);
				}
			}
		}

		const successes = results.filter(({ record }) => record);
		remember(successes.map(({ record }) => record));
		if (successes.length && coverageFilter === 'own') {
			resetGrid();
		}
		const summary = counts(successes.length, results.length - successes.length);
		const live = find('live');
		if (live) {
			live.textContent = summary;
		}
		find('review-summary', reviewDialog).textContent = summary;
		review.busy = false;
		confirm.textContent = labels.reviewConfirm;
		updateReviewControls();
	}

	filtersForm?.addEventListener('submit', (event) => {
		event.preventDefault();
		applyFilters();
	});
	filtersForm?.addEventListener('reset', () => window.setTimeout(applyFilters, 0));
	filtersForm?.addEventListener('change', (event) => {
		if (event.target.tagName === 'SELECT') {
			applyFilters();
		}
	});
	selectVisible?.addEventListener('change', () => {
		for (const { item } of selectableRows()) {
			if (selectVisible.checked) {
				selectedIds.add(item.id);
			} else {
				selectedIds.delete(item.id);
			}
		}
		updateControls();
	});

	if (canUseMedia) {
		tray = window.hupciTray(workspace, config, { onChange: updateControls });
		// Lo que un addon puede usar de la bandeja (ver docs/hooks.md).
		const trayApi = Object.freeze({
			root: workspace.querySelector('[data-hupci-tray]'),
			addImages: tray.addImages,
			queueFiles: tray.queueFiles,
			selected: tray.selected,
			ready: tray.ready,
		});
		const announceTray = () => window.wp?.hooks?.doAction('hupci.bandeja.lista', trayApi);
		// Espera a que carguen los scripts de los addons, que van después en el pie.
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', announceTray, { once: true });
		} else {
			announceTray();
		}
		matchSku?.addEventListener('click', reviewSku);
		sameImage?.addEventListener('click', reviewSameImage);
		find('review-confirm', reviewDialog)?.addEventListener('click', applyReview);
		// hup-admin.js cierra el modal con [data-hup-close], el fondo o Escape;
		// mientras se guardan las asignaciones no se deja cerrar.
		reviewDialog?.addEventListener('hup:modal-close', (event) => {
			if (review?.busy) {
				event.preventDefault();
			}
		});
		confirmAllButton?.addEventListener('click', () => void confirmAll());
		for (const radio of modeBox?.querySelectorAll('input[name="hupci_modo_carga"]') || []) {
			radio.checked = radio.value === mode;
			radio.addEventListener('change', () => {
				if (radio.checked) {
					void saveMode(radio.value);
				}
			});
		}
		window.addEventListener('beforeunload', (event) => {
			if (pending.size) {
				event.preventDefault();
				event.returnValue = labels.pendingLeave;
			}
		});
		// Un archivo soltado fuera de un destino válido no abre otra página.
		const stopFileNavigation = (event) => {
			if (event.dataTransfer && Array.from(event.dataTransfer.types).includes('Files')) {
				event.preventDefault();
			}
		};
		window.addEventListener('dragover', stopFileNavigation);
		window.addEventListener('drop', stopFileNavigation);
	}

	if (coveragePanel) {
		for (const group of ['own', 'default', 'native']) {
			const button = find('coverage-' + group, coveragePanel);
			button.dataset.hupciCoverageMode = group;
			button.addEventListener('click', () => selectCoverage(group));
		}
		find('coverage-clear', coveragePanel).addEventListener('click', () => selectCoverage(''));
		find('coverage-retry', coveragePanel)?.addEventListener('click', refreshCoverage);
		refreshCoverage();
	}
	perPage?.addEventListener('change', () => void savePerPage());
	// La primera página ya respeta lo que dejó el usuario en «Mostrar».
	filters = filtersForm ? Object.fromEntries(new window.FormData(filtersForm)) : {};
	loadMore.addEventListener('click', loadPage);
	find('retry', loadError).addEventListener('click', loadPage);
	updateControls();
	void loadPage();
}());
