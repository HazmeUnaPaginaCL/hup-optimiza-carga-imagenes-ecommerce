(function () {
	'use strict';

	const config = window.hupciConfig;
	const panel = document.querySelector('[data-hupci-placeholders]');
	if (!panel || !config?.placeholderLabels) {
		return;
	}

	const labels = config.placeholderLabels;
	const find = (name, root = panel) => root.querySelector('[data-hupci-placeholder-' + name + ']');
	const fieldset = find('fields');
	const enabled = find('enabled');
	const save = find('save');
	const product = find('product');
	const productSearch = find('product-search');
	const preview = find('preview');
	const images = new Map();

	let globalId = 0;
	let loaded = false;
	let loading = false;
	let saving = false;
	let mediaFrame = null;
	let onImageSelected = null;
	let searchController = null;
	let searchTimer = null;
	let previewController = null;

	function format(label, value) {
		return label.replace('%s', () => String(value));
	}

	async function request(url, fallback, options = {}) {
		const headers = { 'X-WP-Nonce': config.nonce, Accept: 'application/json' };
		if (options.body) {
			headers['Content-Type'] = 'application/json';
		}
		let response;
		try {
			response = await window.fetch(url, { ...options, headers, credentials: 'same-origin' });
		} catch (error) {
			if (error.name === 'AbortError') {
				throw error;
			}
			throw new Error(fallback);
		}
		const data = await response.json().catch(() => null);
		if (!response.ok || !data) {
			throw new Error(data?.message || fallback);
		}
		return data;
	}

	function statusError(message, retry = false) {
		find('error-text').textContent = message;
		find('error').hidden = !message;
		find('retry').hidden = !retry;
	}

	function addOption(select, value, label) {
		const option = document.createElement('option');
		option.value = String(value);
		option.textContent = label;
		select.append(option);
	}

	function displayImage(id, thumb, label) {
		const image = images.get(id);
		label.textContent = id ? (image?.title || format(labels.image, id)) : labels.noImage;
		thumb.hidden = !image?.url;
		if (image?.url) {
			thumb.src = image.url;
		} else {
			thumb.removeAttribute('src');
		}
	}

	function paintGlobal() {
		displayImage(globalId, find('global-thumb'), find('global-label'));
		find('global-remove').hidden = !globalId;
	}

	async function hydratePreviews() {
		const ids = [globalId].filter((id) => id && !images.has(id));

		for (let offset = 0; offset < ids.length; offset += 100) {
			const batch = ids.slice(offset, offset + 100);
			const url = new window.URL(config.uploadUrl, window.location.href);
			url.searchParams.set('include', batch.join(','));
			url.searchParams.set('per_page', String(batch.length));
			url.searchParams.set('_fields', 'id,source_url,media_details');
			try {
				const items = await request(url, '');
				for (const item of items) {
					images.set(item.id, { url: item.media_details?.sizes?.thumbnail?.source_url || item.source_url || '' });
				}
			} catch {
				// El ID sigue visible si WordPress no devuelve la miniatura.
			}
		}

		paintGlobal();
	}

	function chooseImage(callback) {
		if (!config.canUseMedia || saving) {
			return;
		}
		if (!window.wp?.media) {
			statusError(config.labels.mediaError);
			return;
		}
		onImageSelected = callback;
		if (!mediaFrame) {
			mediaFrame = window.wp.media({
				title: labels.chooseImage,
				button: { text: labels.useImage },
				library: { type: 'image' },
				multiple: false,
			});
			mediaFrame.on('open', () => mediaFrame.state()?.get('selection')?.reset());
			mediaFrame.on('select', () => {
				const image = mediaFrame.state()?.get('selection')?.first();
				const choose = onImageSelected;
				onImageSelected = null;
				if (image?.id && choose) {
					const data = image.toJSON();
					const id = Number(image.id);
					images.set(id, { title: data.filename, url: data.sizes?.thumbnail?.url || data.url || '' });
					choose(id);
				}
			});
		}
		mediaFrame.open();
	}

	function invalidatePreview() {
		previewController?.abort();
		previewController = null;
		preview.disabled = !loaded || !product.value;
		find('preview-result').hidden = true;
		find('preview-status').textContent = '';
	}

	function changed() {
		save.disabled = false;
		find('saved').textContent = '';
		statusError('');
		invalidatePreview();
	}

	function draft() {
		return { enabled: enabled.checked, global_id: globalId };
	}

	function setSettings(settings) {
		enabled.checked = settings.enabled;
		globalId = settings.global_id;
		paintGlobal();
		void hydratePreviews();
	}

	async function loadSettings() {
		if (loaded || loading) {
			return;
		}
		loading = true;
		statusError('');
		find('loading').hidden = false;
		try {
			const settings = await request(config.placeholdersUrl, labels.loadError);
			setSettings(settings);
			loaded = true;
			fieldset.disabled = false;
			preview.disabled = !product.value;
		} catch (error) {
			statusError(error.message, true);
		} finally {
			loading = false;
			find('loading').hidden = true;
		}
	}

	async function saveSettings(event) {
		event.preventDefault();
		if (!loaded || saving || save.disabled) {
			return;
		}
		const settings = draft();

		saving = true;
		fieldset.disabled = true;
		save.disabled = true;
		save.textContent = labels.saving;
		statusError('');
		find('saved').textContent = '';
		try {
			await request(config.placeholdersUrl, labels.saveError, { method: 'POST', body: JSON.stringify(settings) });
			find('saved').textContent = labels.saved;
		} catch (error) {
			statusError(error.message);
			save.disabled = false;
		} finally {
			fieldset.disabled = false;
			saving = false;
			save.textContent = labels.save;
		}
	}

	async function searchProducts() {
		searchController?.abort();
		const controller = new window.AbortController();
		searchController = controller;
		const current = product.value;
		product.disabled = true;
		invalidatePreview();
		preview.disabled = true;
		const url = new window.URL(config.productsUrl, window.location.href);
		url.searchParams.set('search', productSearch.value.trim());
		try {
			const { items } = await request(url, labels.searchError, { signal: controller.signal });
			if (searchController !== controller) {
				return;
			}
			product.replaceChildren();
			addOption(product, '', items.length ? labels.findProduct : labels.noProducts);
			for (const item of items) {
				addOption(product, item.id, item.title + (item.sku ? ' · ' + format(config.labels.sku, item.sku) : ''));
			}
			product.value = items.some(({ id }) => String(id) === current) ? current : '';
			product.disabled = !items.length;
			preview.disabled = !loaded || !product.value;
		} catch (error) {
			if (error.name !== 'AbortError' && searchController === controller) {
				find('preview-status').textContent = error.message;
			}
		}
	}

	async function previewProduct() {
		if (preview.disabled || !product.value) {
			return;
		}
		invalidatePreview();
		const controller = new window.AbortController();
		previewController = controller;
		const settings = draft();
		find('preview-status').textContent = labels.previewLoading;
		preview.disabled = true;
		try {
			const result = await request(config.previewUrl, labels.previewError, {
				method: 'POST',
				body: JSON.stringify({ id: Number(product.value), settings }),
				signal: controller.signal,
			});
			if (previewController !== controller) {
				return;
			}
			find('preview-name').textContent = result.title;
			find('preview-label').textContent = result.label;
			const thumb = find('preview-thumb');
			thumb.hidden = !result.image_url;
			if (result.image_url) {
				thumb.src = result.image_url;
			} else {
				thumb.removeAttribute('src');
			}
			find('preview-result').hidden = false;
			find('preview-status').textContent = '';
		} catch (error) {
			if (error.name !== 'AbortError' && previewController === controller) {
				find('preview-status').textContent = error.message;
			}
		} finally {
			if (previewController === controller) {
				preview.disabled = !loaded || !product.value;
			}
		}
	}

	find('form').addEventListener('submit', saveSettings);
	find('retry').addEventListener('click', loadSettings);
	enabled.addEventListener('change', changed);
	find('global-choose').addEventListener('click', () => chooseImage((id) => {
		globalId = id;
		paintGlobal();
		changed();
	}));
	find('global-remove').addEventListener('click', () => {
		globalId = 0;
		paintGlobal();
		changed();
	});
	productSearch.addEventListener('input', () => {
		searchController?.abort();
		product.disabled = true;
		invalidatePreview();
		preview.disabled = true;
		window.clearTimeout(searchTimer);
		searchTimer = window.setTimeout(searchProducts, 250);
	});
	productSearch.addEventListener('keydown', (event) => {
		if (event.key === 'Enter') {
			event.preventDefault();
			window.clearTimeout(searchTimer);
			void searchProducts();
		}
	});
	product.addEventListener('change', invalidatePreview);
	preview.addEventListener('click', previewProduct);

	// La sección tiene su propia pestaña: carga la configuración al abrirla.
	void loadSettings();
	void searchProducts();
}());
