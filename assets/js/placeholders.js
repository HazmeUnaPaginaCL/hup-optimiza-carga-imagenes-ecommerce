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
	const ruleList = find('rules');
	const ruleTemplate = find('rule-template');
	const addTaxonomy = find('add-taxonomy');
	const addRule = find('add');
	const save = find('save');
	const product = find('product');
	const productSearch = find('product-search');
	const preview = find('preview');
	const groups = new Map(config.placeholderTaxonomies.map((group) => [group.taxonomy, group]));
	const taxonomySequence = Array.from(groups.keys());
	const images = new Map();

	let globalId = 0;
	let rows = [];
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

	function fillTaxonomy(select, value) {
		select.replaceChildren();
		for (const group of groups.values()) {
			addOption(select, group.taxonomy, group.label);
		}
		if (value && !groups.has(value)) {
			addOption(select, value, labels.missingTerm);
		}
		select.value = value;
	}

	function fillTerms(row) {
		const select = find('rule-term', row.element);
		const group = groups.get(row.rule.taxonomy);
		select.replaceChildren();
		addOption(select, 0, labels.chooseTerm);
		for (const term of group?.terms || []) {
			addOption(select, term.id, term.name);
		}
		if (row.rule.term_id && !(group?.terms || []).some((term) => term.id === row.rule.term_id)) {
			addOption(select, row.rule.term_id, labels.missingTerm);
		}
		select.value = String(row.rule.term_id);
		const isCategory = row.rule.taxonomy === 'product_cat';
		find('rule-children-wrap', row.element).hidden = !isCategory;
		find('rule-children', row.element).checked = isCategory && row.rule.children;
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

	function paintRule(row) {
		displayImage(row.rule.image_id, find('rule-thumb', row.element), find('rule-image-label', row.element));
	}

	async function hydratePreviews() {
		const ids = Array.from(new Set([globalId, ...rows.map(({ rule }) => rule.image_id)]))
			.filter((id) => id && !images.has(id));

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
		rows.forEach(paintRule);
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

	function updateOrder() {
		rows.forEach((row, index) => {
			find('rule-name', row.element).textContent = format(labels.rule, index + 1);
			find('rule-up', row.element).disabled = index === 0;
			find('rule-down', row.element).disabled = index === rows.length - 1;
		});
		addRule.disabled = rows.length >= 100 || !addTaxonomy.value;
	}

	function move(row, step) {
		const index = rows.indexOf(row);
		const destination = index + step;
		if (destination < 0 || destination >= rows.length) {
			return;
		}
		const neighbor = rows[destination].element;
		ruleList.insertBefore(row.element, step < 0 ? neighbor : neighbor.nextElementSibling);
		rows.splice(index, 1);
		rows.splice(destination, 0, row);
		updateOrder();
		changed();
		const control = find(step < 0 ? 'rule-up' : 'rule-down', row.element);
		(control.disabled ? find('rule-taxonomy', row.element) : control).focus();
	}

	function createRow(rule) {
		const element = ruleTemplate.content.firstElementChild.cloneNode(true);
		const row = { rule: { ...rule }, element };
		const taxonomy = find('rule-taxonomy', element);
		const term = find('rule-term', element);
		fillTaxonomy(taxonomy, rule.taxonomy);
		fillTerms(row);
		paintRule(row);

		taxonomy.addEventListener('change', () => {
			row.rule.taxonomy = taxonomy.value;
			row.rule.term_id = 0;
			row.rule.children = false;
			fillTerms(row);
			changed();
		});
		term.addEventListener('change', () => {
			row.rule.term_id = Number(term.value);
			changed();
		});
		find('rule-children', element).addEventListener('change', (event) => {
			row.rule.children = event.target.checked;
			changed();
		});
		find('rule-image', element).addEventListener('click', () => chooseImage((id) => {
			row.rule.image_id = id;
			paintRule(row);
			changed();
		}));
		find('rule-up', element).addEventListener('click', () => move(row, -1));
		find('rule-down', element).addEventListener('click', () => move(row, 1));
		find('rule-remove', element).addEventListener('click', () => {
			const index = rows.indexOf(row);
			rows.splice(index, 1);
			element.remove();
			updateOrder();
			changed();
			const neighbor = rows[index] || rows[index - 1];
			const focus = neighbor ? find('rule-remove', neighbor.element) : addRule;
			(focus.disabled ? enabled : focus).focus();
		});
		return row;
	}

	function addNewRule() {
		if (rows.length >= 100 || !addTaxonomy.value) {
			return;
		}

		const taxonomy = addTaxonomy.value;
		const row = createRow({ taxonomy, term_id: 0, image_id: 0, children: false });
		const ranks = rows.map(({ rule }) => taxonomySequence.indexOf(rule.taxonomy));
		const followsDefault = ranks.every((rank, index) => index === 0 || rank >= ranks[index - 1]);
		const position = followsDefault ? ranks.findIndex((rank) => rank > taxonomySequence.indexOf(taxonomy)) : -1;
		if (position < 0) {
			rows.push(row);
			ruleList.append(row.element);
		} else {
			ruleList.insertBefore(row.element, rows[position].element);
			rows.splice(position, 0, row);
		}
		updateOrder();
		changed();
		find('rule-term', row.element).focus();
	}

	function draft() {
		return { enabled: enabled.checked, global_id: globalId, rules: rows.map(({ rule }) => ({ ...rule })) };
	}

	function setSettings(settings) {
		enabled.checked = settings.enabled;
		globalId = settings.global_id;
		rows = settings.rules.map(createRow);
		ruleList.replaceChildren(...rows.map(({ element }) => element));
		paintGlobal();
		updateOrder();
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
		if (settings.rules.some(({ term_id, image_id }) => !term_id || !image_id)) {
			statusError(labels.incomplete);
			return;
		}
		const targets = new Set(settings.rules.map(({ taxonomy, term_id }) => taxonomy + ':' + term_id));
		if (targets.size !== settings.rules.length) {
			statusError(labels.duplicate);
			return;
		}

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
		settings.rules = settings.rules.filter(({ term_id, image_id }) => term_id && image_id);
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

	fillTaxonomy(addTaxonomy, taxonomySequence[0] || '');
	find('add-controls').hidden = !groups.size;
	find('form').addEventListener('submit', saveSettings);
	find('retry').addEventListener('click', loadSettings);
	enabled.addEventListener('change', changed);
	addRule.addEventListener('click', addNewRule);
	addTaxonomy.addEventListener('change', updateOrder);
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
