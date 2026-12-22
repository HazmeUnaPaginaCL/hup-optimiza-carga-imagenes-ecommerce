/**
 * «Optimización» → Biblioteca e Historial.
 *
 * Los procesos largos (regenerar, buscar huérfanas, revisar, vaciar un tamaño)
 * van por lotes: cada petición hace un tramo y devuelve dónde seguir, y la
 * siguiente sale cuando llega la anterior. «Detener» corta entre tramos.
 */
(function () {
	'use strict';

	const config = window.hupciConfig;
	const datos = config?.biblioteca;
	if (!datos) {
		return;
	}
	const L = datos.labels;

	// ── Utilidades ───────────────────────────────────────────────────────────

	const numero = (n, decimales = 0) => Number(n).toLocaleString('es-CL', { maximumFractionDigits: decimales });
	const toast = (mensaje, tipo) => window.HUP?.toast(mensaje, tipo);

	/** Reemplaza %s, %1$s… y %% como sprintf. */
	function format(texto, ...valores) {
		let siguiente = 0;
		return texto.replace(/%(?:(\d+)\$)?[sd]|%%/g, (marca, posicion) => {
			if (marca === '%%') {
				return '%';
			}
			return String(valores[posicion ? posicion - 1 : siguiente++]);
		});
	}

	function peso(bytes) {
		const kb = bytes / 1024;
		if (kb >= 1048576) {
			return numero(kb / 1048576, 1) + ' GB';
		}
		if (kb >= 1024) {
			return numero(kb / 1024, 1) + ' MB';
		}
		return numero(Math.ceil(kb)) + ' KB';
	}

	async function request(ruta, { method = 'GET', body = null, params = null } = {}) {
		let url = datos.url + ruta;
		if (params) {
			const query = new URLSearchParams(params).toString();
			url += (url.includes('?') ? '&' : '?') + query;
		}
		const headers = { 'X-WP-Nonce': config.nonce, Accept: 'application/json' };
		const options = { method, headers, credentials: 'same-origin' };
		if (body) {
			headers['Content-Type'] = 'application/json';
			options.body = JSON.stringify(body);
		}
		let response;
		try {
			response = await window.fetch(url, options);
		} catch {
			throw new Error(L.errorGeneral);
		}
		const data = await response.json().catch(() => null);
		if (!response.ok || !data) {
			throw new Error(data?.message || L.errorGeneral);
		}
		return data;
	}

	function el(tag, props = {}, ...hijos) {
		const nodo = document.createElement(tag);
		for (const [clave, valor] of Object.entries(props)) {
			if (clave === 'class') {
				nodo.className = valor;
			} else if (clave === 'text') {
				nodo.textContent = valor;
			} else if (clave in nodo && typeof valor !== 'string') {
				nodo[clave] = valor;
			} else {
				nodo.setAttribute(clave, valor);
			}
		}
		nodo.append(...hijos.filter((hijo) => hijo !== null && hijo !== undefined && hijo !== ''));
		return nodo;
	}

	function badge(texto, tipo = '') {
		return el('span', { class: 'hup-badge' + (tipo ? ' hup-badge--' + tipo : ''), text: texto });
	}

	/** Enlace a la imagen si se puede editar; si no, el texto solo. */
	function enlace(texto, url) {
		return url ? el('a', { href: url, target: '_blank', rel: 'noopener', text: texto }) : document.createTextNode(texto);
	}

	function ocupar(botones, ocupado) {
		botones.forEach((boton) => {
			if (boton) {
				boton.disabled = ocupado;
			}
		});
	}

	// ═════════════════════════════════════════════════════════════════════════
	//  Historial
	// ═════════════════════════════════════════════════════════════════════════

	const historial = document.querySelector('[data-hupci-hist]');
	if (historial) {
		const $ = (n) => historial.querySelector('[data-hupci-hist-' + n + ']');
		let antes = 0;

		const pintarFila = (fila) => {
			const estado = { ok: ['success', L.estadoOk], omitida: ['warning', L.estadoOmitida], error: ['danger', L.estadoError] }[fila.estado] || ['', fila.estado];
			const imagen = fila.adjunto ? enlace('#' + fila.adjunto, fila.enlace) : '—';
			return el('tr', {},
				el('td', { text: fila.fecha }),
				el('td', {}, imagen),
				el('td', {}, el('span', { class: 'hup-inline' }, document.createTextNode(L.acciones[fila.accion] || fila.accion), badge(estado[1], estado[0]))),
				el('td', { text: fila.mensaje }),
				el('td', { class: 'is-num', text: fila.kb > 0 ? peso(fila.kb * 1024) : '—' }));
		};

		const cargar = async () => {
			ocupar([$('mas')], true);
			try {
				const { filas, mas } = await request('historial', { params: antes ? { antes_de: antes } : null });
				$('filas').append(...filas.map(pintarFila));
				if (filas.length) {
					antes = filas[filas.length - 1].id;
				}
				const hay = $('filas').children.length > 0;
				$('estado').textContent = '';
				$('vacio').hidden = hay;
				$('tabla').hidden = !hay;
				$('pie').hidden = !hay;
				$('mas').hidden = !mas;
				if ($('zona')) {
					$('zona').hidden = !hay;
				}
				window.HUP?.refresh($('tabla'));
			} catch (error) {
				$('estado').textContent = error.message;
			} finally {
				ocupar([$('mas')], false);
			}
		};

		$('mas').addEventListener('click', cargar);
		$('vaciar')?.addEventListener('click', async () => {
			if (!window.confirm(L.confirmarVaciarHistorial)) {
				return;
			}
			ocupar([$('vaciar')], true);
			try {
				await request('historial', { method: 'DELETE' });
				$('filas').replaceChildren();
				antes = 0;
				await cargar();
				toast(L.historialVaciado);
			} catch (error) {
				toast(error.message, 'error');
			} finally {
				ocupar([$('vaciar')], false);
			}
		});
		void cargar();
	}

	// ═════════════════════════════════════════════════════════════════════════
	//  Biblioteca
	// ═════════════════════════════════════════════════════════════════════════

	const panel = document.querySelector('[data-hupci-bib]');
	if (!panel) {
		return;
	}
	const $ = (n) => panel.querySelector('[data-hupci-bib-' + n + ']');
	const puedeTamanos = datos.puedeTamanos;
	let inventario = null;

	// ── Peso de la biblioteca ────────────────────────────────────────────────

	function cifra(etiqueta, valor) {
		return el('div', {}, el('span', { text: etiqueta }), el('strong', { text: valor }));
	}

	function pintarMedida(m) {
		const pct = m.bytes ? Math.round(m.miniaturas.bytes / m.bytes * 100) : 0;
		$('cifras').replaceChildren(
			cifra(L.imagenes, numero(m.imagenes)),
			cifra(L.archivos, numero(m.archivos)),
			cifra(L.pesoTotal, peso(m.bytes)),
			cifra(L.enMiniaturas, format(L.pesoPct, peso(m.miniaturas.bytes), pct)),
			cifra(L.liberado, peso(inventario.ahorro_kb * 1024)));
		$('formatos').replaceChildren(...Object.entries(m.formatos)
			.filter(([, f]) => f.count > 0)
			.map(([clave, f]) => cifra(L.formatos[clave] || clave, format(L.formatoValor, peso(f.bytes), numero(f.count)))));
		$('cifras').hidden = false;
		$('formatos').hidden = !$('formatos').children.length;
		$('fecha').textContent = format(L.medido, new Date(m.fecha * 1000).toLocaleString('es-CL', { dateStyle: 'short', timeStyle: 'short' }));
	}

	async function cargarInventario(nuevo = false) {
		ocupar([$('medir')], true);
		$('midiendo').hidden = false;
		try {
			inventario = await request('inventario', { params: nuevo ? { nuevo: 1 } : null });
			pintarMedida(inventario.medida);
			cargarTamanos();
			pintarLiberar();
		} catch (error) {
			$('fecha').textContent = error.message;
		} finally {
			$('midiendo').hidden = true;
			ocupar([$('medir')], false);
		}
	}

	$('medir').addEventListener('click', () => cargarInventario(true));

	// ── Tamaños ──────────────────────────────────────────────────────────────

	const form = $('form');
	let borrador = null;

	function cargarTamanos() {
		borrador = {
			desactivados: [...inventario.ajustes.desactivados],
			propios: inventario.ajustes.propios.map((p) => ({ ...p })),
			maximo: inventario.ajustes.maximo,
		};
		pintarTamanos();
		pintarMaximo();
		if ($('guardar')) {
			$('guardar').disabled = true;
		}
	}

	function cambio() {
		if ($('guardar')) {
			$('guardar').disabled = false;
		}
	}

	function medidas(t) {
		if (!t.ancho && !t.alto) {
			return '—';
		}
		const texto = (t.ancho || L.libre) + ' × ' + (t.alto || L.libre);
		return t.recorte ? format(L.recortada, texto) : texto;
	}

	function pintarTamanos() {
		// Los propios nuevos (sin guardar) se muestran al final.
		const lista = inventario.tamanos.filter((t) => t.origen !== 'propio' || borrador.propios.some((p) => p.nombre === t.slug));
		for (const propio of borrador.propios) {
			if (!lista.some((t) => t.slug === propio.nombre)) {
				lista.push({ slug: propio.nombre, etiqueta: propio.nombre, ancho: propio.ancho, alto: propio.alto, recorte: propio.recorte, origen: 'propio', nuevo: true, archivos: 0, bytes: 0 });
			}
		}
		lista.sort((a, b) => b.bytes - a.bytes);

		$('tamanos-filas').replaceChildren(...lista.map((t) => {
			const activo = !borrador.desactivados.includes(t.slug);
			const casilla = el('input', { type: 'checkbox', checked: activo, disabled: !puedeTamanos || t.protegido || t.origen === 'ninguno', 'aria-label': format(L.generar, t.etiqueta) });
			casilla.addEventListener('change', () => {
				borrador.desactivados = casilla.checked
					? borrador.desactivados.filter((s) => s !== t.slug)
					: [...borrador.desactivados, t.slug];
				cambio();
			});
			const interruptor = el('label', { class: 'hup-toggle' }, casilla, el('span', { class: 'hup-toggle__track', 'aria-hidden': 'true' }));
			if (t.protegido) {
				interruptor.append(el('span', { class: 'hup-tip', tabindex: '0', 'data-tip': L.protegido }, el('span', { class: 'dashicons dashicons-info-outline', 'aria-hidden': 'true' })));
			}

			const nombre = el('div', {}, el('strong', { text: t.etiqueta }), ' ', el('span', { class: 'hup-tag', text: t.slug }));
			const origen = el('div', { class: 'hup-hint', text: t.nuevo ? L.sinGuardar : (L.origenes[t.origen] || '') });
			const celdaNombre = el('td', {}, nombre, origen);
			if (puedeTamanos && t.origen === 'propio') {
				const quitar = el('button', { type: 'button', class: 'hup-btn hup-btn--icon hup-btn--sm', 'aria-label': format(L.quitarTamano, t.slug), title: format(L.quitarTamano, t.slug) },
					el('span', { class: 'dashicons dashicons-no-alt', 'aria-hidden': 'true' }));
				quitar.addEventListener('click', () => {
					borrador.propios = borrador.propios.filter((p) => p.nombre !== t.slug);
					borrador.desactivados = borrador.desactivados.filter((s) => s !== t.slug);
					pintarTamanos();
					cambio();
				});
				nombre.append(' ', quitar);
			}

			const disco = el('td', { class: 'is-num' }, document.createTextNode(t.bytes ? peso(t.bytes) : '—'));
			if (t.sin_ahorro) {
				disco.append(' ', el('span', { class: 'hup-badge hup-badge--warning', title: L.sinAhorroTip, text: L.sinAhorro }));
			}

			return el('tr', {},
				el('td', {}, interruptor),
				celdaNombre,
				el('td', { text: medidas(t) }),
				el('td', { class: 'is-num', text: t.archivos ? numero(t.archivos) : '—' }),
				disco);
		}));
		window.HUP?.refresh($('tamanos-filas').closest('.hup-table-wrap'));
	}

	function pintarMaximo() {
		if (!form?.elements.modo_maximo) {
			return;
		}
		const modo = borrador.maximo === 0 ? 'wp' : (borrador.maximo < 0 ? 'nunca' : 'propio');
		form.elements.modo_maximo.value = modo;
		if (borrador.maximo > 0) {
			form.elements.maximo.value = borrador.maximo;
		}
		$('maximo-px').hidden = modo !== 'propio';
	}

	if (puedeTamanos && form) {
		for (const radio of form.elements.modo_maximo) {
			radio.addEventListener('change', () => {
				$('maximo-px').hidden = form.elements.modo_maximo.value !== 'propio';
				cambio();
			});
		}
		form.elements.maximo.addEventListener('input', cambio);

		$('agregar').addEventListener('click', () => {
			const campos = form.elements;
			const nombre = campos.nuevo_nombre.value.trim().toLowerCase().replace(/[^a-z0-9_-]/g, '');
			const ancho = Math.max(0, Math.min(8000, Number(campos.nuevo_ancho.value) || 0));
			const alto = Math.max(0, Math.min(8000, Number(campos.nuevo_alto.value) || 0));
			let error = '';
			if (!nombre) {
				error = L.faltaNombre;
			} else if (!ancho && !alto) {
				error = L.faltaMedida;
			} else if (inventario.tamanos.some((t) => t.slug === nombre) || borrador.propios.some((p) => p.nombre === nombre)) {
				error = format(L.nombreUsado, nombre);
			} else if (borrador.propios.length >= 20) {
				error = L.demasiados;
			}
			$('nuevo-error').textContent = error;
			$('nuevo-error').hidden = !error;
			if (error) {
				return;
			}
			borrador.propios.push({ nombre, ancho, alto, recorte: campos.nuevo_recorte.checked && ancho > 0 && alto > 0 });
			for (const campo of ['nuevo_nombre', 'nuevo_ancho', 'nuevo_alto']) {
				campos[campo].value = '';
			}
			campos.nuevo_recorte.checked = false;
			pintarTamanos();
			cambio();
		});

		form.addEventListener('submit', async (event) => {
			event.preventDefault();
			const modo = form.elements.modo_maximo.value;
			const px = Math.max(320, Math.min(8000, Number(form.elements.maximo.value) || 2560));
			const cuerpo = { ...borrador, maximo: modo === 'wp' ? 0 : (modo === 'nunca' ? -1 : px) };
			const nuevos = cuerpo.desactivados.filter((s) => !inventario.ajustes.desactivados.includes(s));
			if (nuevos.length && !window.confirm(format(L.confirmarDesactivar, nuevos.join(', ')))) {
				return;
			}
			ocupar([$('guardar')], true);
			try {
				await request('tamanos', { method: 'POST', body: cuerpo });
				toast(L.guardado);
				await cargarInventario(true);
			} catch (error) {
				toast(error.message, 'error');
				ocupar([$('guardar')], false);
			}
		});
	}

	// ── Proceso por lotes con «Detener» ──────────────────────────────────────

	/**
	 * Corre `paso()` hasta que devuelva false (terminó: devuelve true) o hasta
	 * que se marque `proceso.detener` (devuelve false).
	 */
	async function porLotes(proceso, paso) {
		proceso.detener = false;
		while (!proceso.detener) {
			if (!(await paso())) {
				return true;
			}
		}
		return false;
	}

	// ── Regenerar ────────────────────────────────────────────────────────────

	const regen = { detener: false };

	$('regen-iniciar').addEventListener('click', async () => {
		const barra = $('regen-avance').querySelector('.hup-progress');
		const log = $('regen-log');
		let cursor = 0;
		let total = 0;
		let hechas = 0;
		let errores = 0;
		log.replaceChildren();
		log.hidden = true;
		$('regen-avance').hidden = false;
		$('regen-iniciar').hidden = true;
		$('regen-detener').hidden = false;
		$('regen-estado').textContent = L.preparando;

		let terminado = false;
		try {
			terminado = await porLotes(regen, async () => {
				const lote = await request('regenerar', { method: 'POST', body: { despues_de: cursor } });
				total = lote.total ?? total;
				cursor = lote.cursor;
				hechas += lote.hechas;
				errores += lote.errores.length;
				for (const { id, mensaje } of lote.errores) {
					log.append(el('div', { class: 'hup-log__item hup-log__item--error', text: format(L.imagenError, id, mensaje) }));
					log.hidden = false;
				}
				const pct = total ? Math.min(100, Math.round(hechas / total * 100)) : 100;
				barra.setAttribute('aria-valuenow', String(pct));
				barra.firstElementChild.style.width = pct + '%';
				$('regen-estado').textContent = format(L.regenAvance, numero(hechas), numero(Math.max(total, hechas)));
				return !lote.fin;
			});
		} catch (error) {
			toast(error.message, 'error');
		}
		$('regen-estado').textContent = format(terminado ? L.regenListo : L.regenDetenido, numero(hechas), numero(errores));
		$('regen-iniciar').hidden = false;
		$('regen-detener').hidden = true;
		$('regen-detener').disabled = false;
		if (terminado) {
			void cargarInventario();
		}
	});
	$('regen-detener').addEventListener('click', () => {
		// Se detiene al terminar el tramo en curso.
		regen.detener = true;
		$('regen-detener').disabled = true;
	});

	// ── Revisar la biblioteca ────────────────────────────────────────────────

	const salud = { detener: false };
	let problemas = [];

	function filaProblema(p) {
		const boton = p.reparable
			? el('button', { type: 'button', class: 'hup-btn hup-btn--secondary hup-btn--sm', text: L.reparar, 'aria-label': format(L.repararEn, p.titulo) })
			: el('span', { class: 'hup-hint', text: L.aMano });
		const fila = el('tr', {},
			el('td', {}, badge(L.problemas[p.tipo] || p.tipo, p.reparable ? 'warning' : 'danger')),
			el('td', {}, enlace(p.titulo, p.enlace)),
			el('td', { text: p.detalle }),
			el('td', {}, boton));
		if (p.reparable) {
			boton.addEventListener('click', () => repararUno(p, fila, boton));
		}
		p.fila = fila;
		return fila;
	}

	async function repararUno(p, fila, boton) {
		ocupar([boton], true);
		try {
			const r = await request('reparar', { method: 'POST', body: { tipo: p.tipo, id: p.id, de: p.de || '', a: p.a || '' } });
			p.reparado = true;
			fila.lastElementChild.replaceChildren(badge(L.reparado, 'success'));
			fila.children[2].textContent = r.mensaje;
			return true;
		} catch (error) {
			fila.children[2].textContent = error.message;
			ocupar([boton], false);
			return false;
		} finally {
			pintarResumenSalud();
		}
	}

	function pintarResumenSalud() {
		const pendientes = problemas.filter((p) => p.reparable && !p.reparado);
		$('salud-todo').hidden = !pendientes.length;
	}

	$('salud-iniciar').addEventListener('click', async () => {
		problemas = [];
		const vistas = new Set();
		let etapa = 'adjuntos';
		let cursor = 0;
		let revisadas = 0;
		$('salud-filas').replaceChildren();
		$('salud-tabla').hidden = true;
		$('salud-ok').hidden = true;
		$('salud-todo').hidden = true;
		$('salud-avance').hidden = false;
		$('salud-iniciar').hidden = true;
		$('salud-detener').hidden = false;

		let terminado = false;
		try {
			terminado = await porLotes(salud, async () => {
				$('salud-estado').textContent = format(L.etapas[etapa], numero(revisadas));
				const paso = await request('integridad', { params: { etapa, despues_de: cursor } });
				revisadas = paso.etapa === etapa ? revisadas + paso.revisadas : 0;
				for (const p of paso.problemas) {
					// Una misma referencia rota aparece en muchas páginas: se repara una vez.
					const clave = p.tipo === 'referencia_rota' ? p.de : p.tipo + ':' + p.id;
					if (vistas.has(clave)) {
						continue;
					}
					vistas.add(clave);
					problemas.push(p);
					$('salud-filas').append(filaProblema(p));
					$('salud-tabla').hidden = false;
				}
				etapa = paso.etapa;
				cursor = paso.cursor;
				return !paso.fin;
			});
		} catch (error) {
			toast(error.message, 'error');
		}
		$('salud-avance').hidden = true;
		$('salud-iniciar').hidden = false;
		$('salud-detener').hidden = true;
		if (terminado && !problemas.length) {
			$('salud-ok-texto').textContent = L.todoEnOrden;
			$('salud-ok').hidden = false;
		} else if (!terminado) {
			toast(L.revisionDetenida);
		}
		window.HUP?.refresh($('salud-tabla'));
		pintarResumenSalud();
	});
	$('salud-detener').addEventListener('click', () => { salud.detener = true; });

	$('salud-todo').addEventListener('click', async () => {
		ocupar([$('salud-todo'), $('salud-iniciar')], true);
		let ok = 0;
		let mal = 0;
		for (const p of problemas.filter((x) => x.reparable && !x.reparado)) {
			const boton = p.fila.lastElementChild.querySelector('button');
			if (await repararUno(p, p.fila, boton)) {
				ok++;
			} else {
				mal++;
			}
		}
		ocupar([$('salud-todo'), $('salud-iniciar')], false);
		toast(format(L.reparadas, numero(ok), numero(mal)), mal ? 'error' : undefined);
		void cargarInventario(true);
	});

	// ── Miniaturas huérfanas ─────────────────────────────────────────────────

	const huer = { detener: false };
	let huerfanas = [];

	function pintarBorrar() {
		const elegidas = huerfanas.filter((h) => h.casilla.checked);
		const bytes = elegidas.reduce((suma, h) => suma + h.kb * 1024, 0);
		$('huer-borrar').textContent = format(L.borrarSeleccionadas, numero(elegidas.length), peso(bytes));
		$('huer-borrar').hidden = !huerfanas.some((h) => !h.en_uso);
		$('huer-borrar').disabled = !elegidas.length;
		const libres = huerfanas.filter((h) => !h.en_uso);
		$('huer-todas').checked = libres.length > 0 && elegidas.length === libres.length;
	}

	function filaHuerfana(h) {
		h.casilla = el('input', { type: 'checkbox', checked: !h.en_uso, disabled: h.en_uso, 'aria-label': format(L.seleccionar, h.ruta) });
		h.casilla.addEventListener('change', pintarBorrar);
		const archivo = el('td', {}, el('code', { text: h.ruta }));
		if (h.en_uso) {
			archivo.append(' ', el('span', { class: 'hup-badge', title: L.enUsoTip, text: L.enUso }));
		}
		h.fila = el('tr', {}, el('td', {}, el('label', { class: 'hup-check' }, h.casilla)), archivo, el('td', { class: 'is-num', text: peso(h.kb * 1024) }));
		return h.fila;
	}

	$('huer-todas').addEventListener('change', (event) => {
		huerfanas.filter((h) => !h.en_uso).forEach((h) => { h.casilla.checked = event.target.checked; });
		pintarBorrar();
	});

	$('huer-buscar').addEventListener('click', async () => {
		huerfanas = [];
		$('huer-filas').replaceChildren();
		$('huer-tabla').hidden = true;
		$('huer-ok').hidden = true;
		$('huer-borrar').hidden = true;
		$('huer-avance').hidden = false;
		$('huer-buscar').hidden = true;
		$('huer-detener').hidden = false;

		let terminado = false;
		try {
			const carpetas = await request('carpetas');
			let i = 0;
			terminado = await porLotes(huer, async () => {
				if (i >= carpetas.length) {
					return false;
				}
				const carpeta = carpetas[i++];
				$('huer-estado').textContent = format(L.buscandoEn, carpeta || L.raiz, numero(i), numero(carpetas.length));
				const lista = await request('huerfanas', { params: { carpeta } });
				for (const h of lista) {
					huerfanas.push(h);
					$('huer-filas').append(filaHuerfana(h));
				}
				$('huer-tabla').hidden = !huerfanas.length;
				pintarBorrar();
				return i < carpetas.length;
			});
		} catch (error) {
			toast(error.message, 'error');
		}
		$('huer-avance').hidden = true;
		$('huer-buscar').hidden = false;
		$('huer-detener').hidden = true;
		if (terminado && !huerfanas.length) {
			$('huer-ok-texto').textContent = L.sinHuerfanas;
			$('huer-ok').hidden = false;
		}
		window.HUP?.refresh($('huer-tabla'));
	});
	$('huer-detener').addEventListener('click', () => { huer.detener = true; });

	$('huer-borrar').addEventListener('click', async () => {
		const elegidas = huerfanas.filter((h) => h.casilla.checked);
		if (!elegidas.length || !window.confirm(format(L.confirmarHuerfanas, numero(elegidas.length)))) {
			return;
		}
		ocupar([$('huer-borrar'), $('huer-buscar')], true);
		let borradas = 0;
		let saltadas = 0;
		let bytes = 0;
		const hechas = new Set();
		try {
			for (let i = 0; i < elegidas.length; i += 500) {
				const grupo = elegidas.slice(i, i + 500);
				const r = await request('huerfanas/borrar', { method: 'POST', body: { rutas: grupo.map((h) => h.ruta) } });
				borradas += r.borradas;
				saltadas += r.saltadas;
				bytes += r.bytes;
				r.rutas.forEach((ruta) => hechas.add(ruta));
			}
			// Solo salen de la tabla las que de verdad se borraron.
			for (const h of elegidas.filter((x) => hechas.has(x.ruta))) {
				h.fila.remove();
			}
			huerfanas = huerfanas.filter((h) => !hechas.has(h.ruta));
			toast(format(saltadas ? L.huerfanasBorradasSaltadas : L.huerfanasBorradas, numero(borradas), peso(bytes), numero(saltadas)));
			void cargarInventario(true);
		} catch (error) {
			toast(error.message, 'error');
		} finally {
			ocupar([$('huer-borrar'), $('huer-buscar')], false);
			$('huer-tabla').hidden = !huerfanas.length;
			pintarBorrar();
		}
	});

	// ── Liberar espacio ──────────────────────────────────────────────────────

	function pintarLiberar() {
		const vaciables = inventario.tamanos.filter((t) => !t.activo && t.archivos > 0);
		$('vaciar-desc').textContent = vaciables.length ? L.vaciarDesc : L.vaciarNada;
		if ($('vaciar')) {
			$('vaciar').hidden = !vaciables.length;
			$('vaciar-tamano').replaceChildren(...vaciables.map((t) => el('option', { value: t.slug, text: format(L.opcionTamano, t.etiqueta, numero(t.archivos), peso(t.bytes)) })));
		}

		const copias = inventario.copias;
		$('copias-desc').textContent = copias.count
			? format(L.copiasDesc, numero(copias.count), peso(copias.bytes)) + (copias.protegida ? '' : ' ' + L.copiasExpuestas)
			: L.copiasNada;
		$('copias').hidden = !copias.count;
	}

	$('vaciar-boton')?.addEventListener('click', async () => {
		const slug = $('vaciar-tamano').value;
		if (!slug || !window.confirm(format(L.confirmarVaciar, slug))) {
			return;
		}
		ocupar([$('vaciar-boton'), $('vaciar-tamano')], true);
		let cursor = 0;
		let borradas = 0;
		let conservadas = 0;
		let bytes = 0;
		try {
			for (;;) {
				const r = await request('tamanos/vaciar', { method: 'POST', body: { tamano: slug, despues_de: cursor } });
				cursor = r.cursor;
				borradas += r.borradas;
				conservadas += r.conservadas;
				bytes += r.bytes;
				$('vaciar-desc').textContent = format(L.vaciando, numero(borradas));
				if (r.fin) {
					break;
				}
			}
			toast(format(conservadas ? L.vaciadoConservadas : L.vaciado, numero(borradas), peso(bytes), numero(conservadas)));
		} catch (error) {
			toast(error.message, 'error');
		} finally {
			ocupar([$('vaciar-boton'), $('vaciar-tamano')], false);
			void cargarInventario(true);
		}
	});

	$('copias').addEventListener('click', async () => {
		if (!window.confirm(L.confirmarCopias)) {
			return;
		}
		ocupar([$('copias')], true);
		try {
			const r = await request('copias/borrar', { method: 'POST' });
			inventario.copias = r.copias;
			pintarLiberar();
			toast(format(L.copiasBorradas, numero(r.borradas)));
		} catch (error) {
			toast(error.message, 'error');
		} finally {
			ocupar([$('copias')], false);
		}
	});

	void cargarInventario();
}());
