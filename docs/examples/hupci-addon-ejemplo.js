/**
 * Addon de ejemplo: un botón por tarjeta y una fuente extra en la bandeja.
 * Ver docs/hooks.md.
 */
(function () {
	'use strict';

	const hooks = window.wp?.hooks;
	if (!hooks) {
		return;
	}

	// Botón en el pie de cada tarjeta, con los datos del filtro hupci_producto_item.
	hooks.addAction('hupci.cuadricula.tarjeta', 'hupciej', (card, item, { foot, readOnly }) => {
		if (readOnly || !foot || !item.busqueda) {
			return;
		}
		const button = document.createElement('button');
		button.type = 'button';
		button.className = 'hup-btn hup-btn--secondary hup-btn--sm';
		button.dataset.hupciejBuscar = String(item.id);
		button.title = item.busqueda;
		button.textContent = 'Buscar (ejemplo)';
		foot.append(button);
	});

	// La fuente «adjunto» pide un ID de la biblioteca y lo suma a la bandeja.
	hooks.addAction('hupci.bandeja.lista', 'hupciej', (tray) => {
		window.hupciejTray = tray;
		tray.root.querySelector('[data-hupci-tray-source="adjunto"]')?.addEventListener('click', () => {
			const id = Number(window.prompt('ID del adjunto'));
			if (id > 0) {
				tray.addImages([{ imageId: id, title: 'Adjunto ' + id, url: '' }]);
			}
		});
	});
}());
