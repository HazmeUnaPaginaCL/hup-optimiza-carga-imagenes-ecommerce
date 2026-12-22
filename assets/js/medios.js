/**
 * Biblioteca de medios: botón «Convertir a WebP» / «Volver al original» en el
 * detalle de la imagen y etiqueta de formato en la cuadrícula.
 *
 * Configuración en window.hupciMedios (wp_add_inline_script).
 */
(function () {
	'use strict';

	const config = window.hupciMedios;
	if (!config || !window.wp?.apiFetch) {
		return;
	}
	const textos = config.textos;

	function kb(valor) {
		const numero = Math.max(0, Number(valor) || 0);
		return numero >= 1024 ? (numero / 1024).toFixed(1) + ' MB' : numero + ' KB';
	}

	// ── Botón del detalle ───────────────────────────────────────────────────
	document.addEventListener('click', async (event) => {
		const boton = event.target.closest('[data-hupci-webp]');
		if (!boton || boton.disabled) {
			return;
		}
		event.preventDefault();

		const accion = boton.dataset.hupciWebp === 'revertir' ? 'revertir' : 'convertir';
		const id = Number(boton.dataset.hupciId);
		const estado = boton.parentElement.querySelector('.hupci-webp-estado');
		const decir = (texto) => {
			if (estado) {
				estado.textContent = texto;
			}
		};

		boton.disabled = true;
		decir(accion === 'revertir' ? textos.revirtiendo : textos.convirtiendo);

		try {
			const respuesta = await window.wp.apiFetch({
				path: '/hupci/v1/webp/' + accion,
				method: 'POST',
				data: { id },
			});
			if (accion === 'revertir') {
				decir(textos.revertida);
			} else if (respuesta.omitida) {
				decir(textos.omitida);
			} else {
				decir(textos.convertida.replace('%s', kb(respuesta.ahorro)));
			}
			// El modal vuelve a leer el adjunto (nombre, tipo, URL nuevos).
			const adjunto = window.wp.media?.attachment?.(id);
			if (adjunto && !respuesta.omitida) {
				adjunto.fetch();
			}
		} catch (error) {
			boton.disabled = false;
			decir(error?.message || textos.error);
		}
	});

	// ── Etiqueta de formato en la cuadrícula ────────────────────────────────
	if (!config.etiqueta) {
		return;
	}

	const nombres = { jpeg: 'JPG', png: 'PNG', webp: 'WEBP', avif: 'AVIF', gif: 'GIF' };

	function etiquetar(item) {
		const vista = item.querySelector('.attachment-preview');
		const destino = item.querySelector('.thumbnail');
		if (!vista || !destino || destino.querySelector('.hupci-formato')) {
			return;
		}
		const tipo = /\bsubtype-([a-z0-9+.-]+)/.exec(vista.className);
		if (!vista.classList.contains('type-image') || !tipo || !nombres[tipo[1]]) {
			return;
		}
		const etiqueta = document.createElement('span');
		etiqueta.className = 'hupci-formato hupci-formato--' + tipo[1];
		etiqueta.textContent = nombres[tipo[1]];
		destino.appendChild(etiqueta);
	}

	function recorrer(raiz) {
		// Al actualizar un adjunto, WordPress redibuja el interior de la misma
		// tarjeta: lo agregado es un hijo y la tarjeta es un ancestro.
		const tarjeta = raiz.closest?.('.attachment');
		if (tarjeta) {
			etiquetar(tarjeta);
		}
		raiz.querySelectorAll?.('.attachment').forEach(etiquetar);
	}

	recorrer(document.body);
	new window.MutationObserver((cambios) => {
		cambios.forEach((cambio) => {
			cambio.addedNodes.forEach((nodo) => {
				if (nodo.nodeType === 1) {
					recorrer(nodo);
				}
			});
			// O cambia solo la clase de la vista previa (subtype-jpeg → subtype-webp).
			if (cambio.type === 'attributes' && cambio.target.classList?.contains('attachment-preview')) {
				const item = cambio.target.closest('.attachment');
				item?.querySelector('.hupci-formato')?.remove();
				if (item) {
					etiquetar(item);
				}
			}
		});
	}).observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['class'] });
})();
