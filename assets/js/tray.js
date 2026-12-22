(function () {
	'use strict';

	const dragType = 'application/x-hupci-image';
	const maximumUploads = 2;

	window.hupciTray = function (root, config, { onChange }) {
		const { labels } = config;
		const find = (scope, name) => scope.querySelector('[data-hupci-' + name + ']');
		const tray = find(root, 'tray');
		const pickButton = find(tray, 'tray-pick');
		const fileInput = find(tray, 'tray-input');
		const dropZone = find(tray, 'tray-drop');
		const list = find(tray, 'tray-list');
		const empty = find(tray, 'tray-empty');
		const template = find(tray, 'tray-template');
		const activePreview = find(root, 'active');
		const activeImage = find(activePreview, 'active-image');
		const activeTitle = find(activePreview, 'active-title');
		const live = find(root, 'live');
		const canUseMedia = config.canUseMedia === true || String(config.canUseMedia) === '1';
		const entries = new Map();
		let nextKey = 0;
		let active = null;
		let dragging = null;
		let running = 0;
		let mediaFrame = null;

		const present = (entry) => !!entry && entries.get(entry.key) === entry;
		const ready = () => Array.from(entries.values()).filter(entry => entry.state === 'ready');
		const selected = () => active?.state === 'ready' ? active : null;
		const format = (pattern, value) => pattern.replace('%s', () => value);

		function previewUrl(value) {
			try {
				const url = new window.URL(value || '', window.location.href);
				return value && ['http:', 'https:'].includes(url.protocol) ? url.href : '';
			} catch {
				return '';
			}
		}

		function showImage(image, url) {
			if ((image.getAttribute('src') || '') === url) {
				return;
			}
			image.hidden = !url;
			if (url) {
				image.src = url;
			} else {
				image.removeAttribute('src');
			}
		}

		function render(entry) {
			const { select, image, status, progress, retryButton, remove } = entry.view;
			const isReady = entry.state === 'ready';
			const isUploading = entry.state === 'uploading';
			select.disabled = !isReady;
			select.draggable = isReady;
			select.setAttribute('aria-pressed', String(active === entry));
			select.setAttribute('aria-label', format(labels.selectFor, entry.title));
			retryButton.hidden = entry.state !== 'error' || !entry.retryable;
			retryButton.setAttribute('aria-label', format(labels.retryFor, entry.title));
			remove.disabled = isUploading || entry.state === 'assigning';
			remove.setAttribute('aria-label', format(labels.removeFor, entry.title));
			showImage(image, entry.url);

			const statusLabels = {
				queued: labels.trayQueued,
				uploading: labels.trayUploading,
				ready: entry.url ? labels.trayReady : labels.trayPreviewUnavailable,
				assigning: entry.note || labels.trayAssigning,
				error: entry.error,
			};
			status.textContent = statusLabels[entry.state];
			progress.hidden = !isUploading;
			if (isUploading) {
				progress.removeAttribute('value');
				progress.setAttribute('aria-label', labels.trayUploading);
			}
		}

		function renderActive() {
			activePreview.hidden = !active;
			activeTitle.textContent = active?.title || '';
			showImage(activeImage, active?.url || '');
		}

		function selectEntry(entry) {
			const previous = active;
			active = entry;
			if (present(previous) && previous !== active) {
				render(previous);
			}
			if (active) {
				render(active);
			}
			renderActive();
			if (active && active !== previous) {
				live.textContent = format(labels.traySelected, active.title);
			}
		}

		function notify() {
			empty.hidden = entries.size > 0;
			if (!active) {
				selectEntry(ready()[0] || null);
			}
			onChange();
		}

		function discardObjectUrl(entry) {
			if (entry.objectUrl) {
				window.URL.revokeObjectURL(entry.objectUrl);
				entry.objectUrl = '';
			}
		}

		function consume(entry) {
			if (!present(entry) || entry.state === 'uploading') {
				return false;
			}
			const restoreFocus = entry.view.row.contains(document.activeElement);
			entries.delete(entry.key);
			entry.view.row.remove();
			entry.view = null;
			discardObjectUrl(entry);
			if (dragging === entry) {
				dragging = null;
			}
			if (entry.finishUpload) {
				entry.finishUpload(false);
				entry.finishUpload = null;
			}
			if (active === entry) {
				const remaining = ready();
				selectEntry(remaining.find(photo => photo.key > entry.key) || remaining[0] || null);
			}
			if (restoreFocus) {
				(active?.view.select || pickButton).focus();
			}
			notify();
			return true;
		}

		function newEntry(title, data) {
			const row = template.content.firstElementChild.cloneNode(true);
			const view = {
				row,
				select: find(row, 'tray-select'),
				image: find(row, 'tray-thumb'),
				status: find(row, 'tray-status'),
				progress: find(row, 'tray-progress'),
				retryButton: find(row, 'tray-retry'),
				remove: find(row, 'tray-remove'),
			};
			const entry = { key: ++nextKey, title, ...data, view };
			find(row, 'tray-title').textContent = entry.title;
			row.tabIndex = -1;
			view.image.draggable = false;
			view.image.addEventListener('error', () => { view.image.hidden = true; });
			view.select.addEventListener('click', () => {
				if ('ready' === entry.state) {
					selectEntry(entry);
					notify();
				}
			});
			view.select.addEventListener('dragstart', (event) => {
				if (entry.state !== 'ready' || !event.dataTransfer) {
					event.preventDefault();
					return;
				}
				dragging = entry;
				event.dataTransfer.setData(dragType, String(entry.key));
				event.dataTransfer.effectAllowed = 'copy';
				selectEntry(entry);
				notify();
			});
			view.select.addEventListener('dragend', () => {
				dragging = null;
			});
			view.retryButton.addEventListener('click', () => { void retry(entry); });
			view.remove.addEventListener('click', () => {
				if (entry.state !== 'uploading' && entry.state !== 'assigning') {
					consume(entry);
				}
			});
			entries.set(entry.key, entry);
			list.append(row);
			render(entry);
			return entry;
		}

		function addImages(images) {
			const added = [];
			if (!canUseMedia) {
				return added;
			}
			for (const image of images) {
				const imageId = Number(image.imageId);
				if (!Number.isSafeInteger(imageId) || imageId < 1) {
					continue;
				}
				const existing = Array.from(entries.values()).find(entry => entry.imageId === imageId);
				added.push(existing || newEntry(image.title || String(imageId), {
					imageId,
					url: previewUrl(image.url),
					state: 'ready',
				}));
			}
			notify();
			return added;
		}

		function validate(file) {
			const type = file.type || '';
			const defaultMime = !type || type === 'application/octet-stream';
			const imageExtension = /\.(avif|bmp|gif|hei[cf]|ico|jpe?g|png|svg|tiff?|webp)$/i.test(file.name);
			if (!file.size || (!type.startsWith('image/') && !(defaultMime && imageExtension))) {
				return labels.trayInvalidType;
			}
			const maximum = Number(config.maxUploadSize);
			return maximum > 0 && file.size > maximum ? labels.trayTooLarge : '';
		}

		function enqueue(entry) {
			entry.state = 'queued';
			entry.error = '';
			entry.upload = new Promise(resolve => { entry.finishUpload = resolve; });
			render(entry);
		}

		function queueFiles(files) {
			if (!canUseMedia) {
				return [];
			}
			const queued = [];
			for (const file of Array.from(files || [])) {
				const error = validate(file);
				const objectUrl = error ? '' : window.URL.createObjectURL(file);
				const entry = newEntry(file.name, {
					file,
					imageId: 0,
					url: objectUrl,
					objectUrl,
					state: error ? 'error' : 'queued',
					error,
					retryable: !error,
				});
				if (!error) {
					enqueue(entry);
				}
				queued.push(entry);
			}
			notify();
			startUploads();
			return queued;
		}

		function whenReady(entry) {
			if (!present(entry)) {
				return Promise.resolve(false);
			}
			if (entry.state === 'queued' || entry.state === 'uploading') {
				return entry.upload;
			}
			return Promise.resolve(entry.state === 'ready' || entry.state === 'assigning');
		}

		function retry(entry) {
			if (present(entry) && entry.state === 'error' && entry.retryable) {
				const moveFocus = entry.view.retryButton === document.activeElement;
				enqueue(entry);
				if (moveFocus) {
					entry.view.row.focus({ preventScroll: true });
				}
				notify();
				startUploads();
			}
			return whenReady(entry);
		}

		function uploadAttachment(entry) {
			return new Promise((resolve, reject) => {
				const xhr = new window.XMLHttpRequest();
				xhr.open('POST', config.uploadUrl);
				xhr.responseType = 'json';
				xhr.setRequestHeader('X-WP-Nonce', config.nonce);
				xhr.setRequestHeader('Accept', 'application/json');
				xhr.upload.addEventListener('progress', (event) => {
					if (event.lengthComputable && event.total > 0) {
						const percent = Math.min(100, Math.round(event.loaded * 100 / event.total));
						entry.view.progress.value = percent;
						entry.view.progress.setAttribute('aria-label', format(labels.trayProgress, percent + ' %'));
					}
				});
				xhr.addEventListener('load', () => {
					const response = xhr.response;
					const imageId = Number(response?.id);
					if (xhr.status >= 200 && xhr.status < 300 && response?.media_type === 'image' && Number.isSafeInteger(imageId) && imageId > 0) {
						resolve({
							imageId,
							url: previewUrl(response.media_details?.sizes?.thumbnail?.source_url || response.source_url),
						});
						return;
					}
					reject(new Error(response?.message || labels.trayError));
				});
				for (const event of ['error', 'abort', 'timeout']) {
					xhr.addEventListener(event, () => reject(new Error(labels.trayError)));
				}
				const data = new window.FormData();
				data.append('file', entry.file, entry.file.name);
				xhr.send(data);
			});
		}

		async function upload(entry) {
			try {
				const result = await uploadAttachment(entry);
				entry.imageId = result.imageId;
				if (result.url) {
					discardObjectUrl(entry);
					entry.url = result.url;
				}
				entry.file = null;
				entry.state = 'ready';
			} catch (error) {
				entry.error = error.message || labels.trayError;
				entry.state = 'error';
			} finally {
				--running;
				entry.finishUpload(entry.state === 'ready');
				entry.finishUpload = null;
				render(entry);
				notify();
				startUploads();
			}
		}

		function startUploads() {
			for (const entry of entries.values()) {
				if (running >= maximumUploads) {
					return;
				}
				if (entry.state !== 'queued') {
					continue;
				}
				entry.state = 'uploading';
				++running;
				render(entry);
				void upload(entry);
			}
		}

		function canDrag(dataTransfer) {
			return present(dragging) && dragging.state === 'ready'
				&& Array.from(dataTransfer?.types || []).includes(dragType);
		}

		function dragged(dataTransfer) {
			return canDrag(dataTransfer) && dataTransfer.getData(dragType) === String(dragging.key) ? dragging : null;
		}

		// note: texto que muestra la bandeja mientras la foto está tomada (por defecto «Guardando asignación…»).
		function setAssigning(entry, assigning, note = '') {
			if (!present(entry) || entry.state !== (assigning ? 'ready' : 'assigning')) {
				return false;
			}
			entry.state = assigning ? 'assigning' : 'ready';
			entry.note = assigning ? note : '';
			render(entry);
			notify();
			return true;
		}

		function openPicker() {
			if (!window.wp?.media) {
				window.HUP.toast(labels.mediaError, 'error');
				return;
			}
			if (!mediaFrame) {
				mediaFrame = window.wp.media({
					title: labels.trayChoose,
					button: { text: labels.trayConfirm },
					library: { type: 'image', orderby: 'date', order: 'DESC' },
					multiple: true,
				});
				mediaFrame.on('open', () => mediaFrame.state()?.get('selection')?.reset());
				mediaFrame.on('select', () => {
					const images = mediaFrame.state()?.get('selection')?.toJSON() || [];
					addImages(images.filter(image => image.type === 'image').map(image => ({
						imageId: image.id,
						title: image.filename || image.title,
						url: image.sizes?.thumbnail?.url || image.url,
					})));
				});
			}
			mediaFrame.open();
		}

		if (canUseMedia) {
			pickButton.addEventListener('click', openPicker);
			fileInput.addEventListener('change', () => {
				queueFiles(fileInput.files);
				fileInput.value = '';
			});
			dropZone.addEventListener('dragover', (event) => {
				if (Array.from(event.dataTransfer?.types || []).includes('Files')) {
					event.preventDefault();
					event.dataTransfer.dropEffect = 'copy';
					dropZone.classList.add('is-drop-target');
				}
			});
			dropZone.addEventListener('dragleave', (event) => {
				if (!dropZone.contains(event.relatedTarget)) {
					dropZone.classList.remove('is-drop-target');
				}
			});
			dropZone.addEventListener('drop', (event) => {
				dropZone.classList.remove('is-drop-target');
				if (event.dataTransfer?.files.length) {
					event.preventDefault();
					queueFiles(event.dataTransfer.files);
				}
			});
		}
		activeImage.draggable = false;
		activeImage.addEventListener('error', () => { activeImage.hidden = true; });

		return { selected, ready, queueFiles, retry, whenReady, dragged, canDrag, setAssigning, consume, addImages };
	};
}());
