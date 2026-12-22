/**
 * Sección «Optimización»: avance de la cola, prueba con una imagen y configuración.
 *
 * La cola se consulta en serie (la siguiente consulta sale cuando llega la
 * anterior): en sitios con WP-Cron desactivado cada consulta hace el trabajo de
 * un paso y puede tardar varios segundos.
 */
(function () {
	'use strict';

	const config = window.hupciConfig;
	const datos = config?.webp;
	const panel = document.querySelector('[data-hupci-webp-panel]');
	if (!panel || !datos) {
		return;
	}

	const labels = datos.labels;
	const find = (name) => panel.querySelector('[data-hupci-webp-' + name + ']');
	const disponible = datos.soporta && !datos.conflicto;
	const numero = (n, decimales = 0) => Number(n).toLocaleString('es-CL', { maximumFractionDigits: decimales });
	const toast = (mensaje, tipo) => window.HUP?.toast(mensaje, tipo);

	/** Reemplaza %s, %1$s… y %% como sprintf. */
	function format(texto, ...valores) {
		let siguiente = 0;
		return texto.replace(/%(?:(\d+)\$)?s|%%/g, (marca, posicion) => {
			if (marca === '%%') {
				return '%';
			}
			return String(valores[posicion ? posicion - 1 : siguiente++]);
		});
	}

	function peso(kb) {
		if (kb >= 1048576) {
			return numero(kb / 1048576, 1) + ' GB';
		}
		return kb >= 1024 ? numero(kb / 1024, 1) + ' MB' : numero(kb) + ' KB';
	}

	async function request(ruta, body = null) {
		const headers = { 'X-WP-Nonce': config.nonce, Accept: 'application/json' };
		const options = { headers, credentials: 'same-origin' };
		if (body) {
			headers['Content-Type'] = 'application/json';
			options.method = 'POST';
			options.body = JSON.stringify(body);
		}
		let response;
		try {
			response = await window.fetch(datos.url + ruta, options);
		} catch {
			throw new Error(labels.errorGeneral);
		}
		const data = await response.json().catch(() => null);
		if (!response.ok || !data) {
			throw new Error(data?.message || labels.errorGeneral);
		}
		return data;
	}

	/** Consulta GET con parámetros: rest_url() puede traer ya un «?rest_route=». */
	function conId(ruta, id) {
		return ruta + (datos.url.includes('?') ? '&' : '?') + 'id=' + id;
	}

	// ── Resumen ──────────────────────────────────────────────────────────────

	function pintarResumen() {
		find('pendientes').textContent = numero(datos.pendientes);
		find('ahorro').textContent = peso(datos.ahorro_kb);
		find('copias').textContent = numero(datos.respaldos.count);
		find('copias-peso').textContent = peso(Math.round(datos.respaldos.bytes / 1024));
	}

	async function actualizarResumen() {
		if (datos.cola.estado === 'corriendo') {
			return; // Al terminar la cola se actualiza solo.
		}
		try {
			const estado = await request('estado');
			datos.pendientes = estado.pendientes;
			datos.ahorro_kb = estado.ahorro_kb;
			datos.respaldos = estado.respaldos;
			datos.cola = datos.cola.estado === 'corriendo' ? datos.cola : estado.cola;
			pintarResumen();
			pintarCola();
		} catch {
			// Las cifras anteriores siguen a la vista; no hay nada que corregir.
		}
	}

	// ── Biblioteca ───────────────────────────────────────────────────────────

	const acciones = [...panel.querySelectorAll('[data-hupci-webp-accion]')];
	const conCola = acciones.length > 0;
	let consulta = null;
	let version = 0;
	let ocupado = false;

	function mostrarError(mensaje) {
		if (conCola) {
			find('error-texto').textContent = mensaje;
			find('error').hidden = !mensaje;
		}
	}

	function pintarRegistro(registro) {
		const caja = find('registro');
		const clave = JSON.stringify(registro);
		caja.hidden = !registro.length;
		if (caja.dataset.clave === clave) {
			return;
		}
		caja.dataset.clave = clave;
		caja.replaceChildren(...registro.map(({ id, ok, mensaje }) => {
			const fila = document.createElement('div');
			fila.className = 'hup-log__item hup-log__item--' + (ok ? 'success' : 'error');
			fila.textContent = format(labels.registro, id, mensaje);
			return fila;
		}));
		caja.scrollTop = caja.scrollHeight;
	}

	function pintarCola() {
		if (!conCola) {
			return;
		}
		const cola = datos.cola;
		const activa = cola.estado === 'corriendo' || cola.estado === 'pausada';
		const pendientes = datos.pendientes;
		const conResultado = cola.hechas > 0;
		let titulo = pendientes === 1 ? labels.listaUna : format(labels.listas, numero(pendientes));
		let detalle = labels.listasDesc;

		if (cola.estado === 'corriendo') {
			titulo = labels.corriendo;
			detalle = '';
		} else if (cola.estado === 'pausada') {
			titulo = labels.pausada;
			detalle = cola.motivo === 'conflicto' ? labels.pausadaConflicto : '';
		} else if (cola.estado === 'terminada' && conResultado) {
			titulo = labels.terminada;
			detalle = '';
		} else if (!pendientes) {
			titulo = labels.nada;
			detalle = labels.nadaDesc;
		}
		if (find('titulo').textContent !== titulo) {
			find('titulo').textContent = titulo;
		}
		if (activa || (cola.estado === 'terminada' && conResultado)) {
			detalle = [detalle, format(labels.resumen, numero(cola.convertidas), numero(cola.omitidas), numero(cola.errores), peso(cola.ahorro_kb))].filter(Boolean).join(' ');
		}
		find('detalle').textContent = detalle;
		find('girando').hidden = cola.estado !== 'corriendo';

		// Pueden subirse imágenes mientras convierte: el avance no pasa de 100 %.
		const total = Math.max(cola.total, cola.hechas);
		const porcentaje = total ? Math.round(cola.hechas / total * 100) : 0;
		find('avance').hidden = !activa;
		find('barra').setAttribute('aria-valuenow', String(porcentaje));
		find('barra').firstElementChild.style.width = porcentaje + '%';
		find('cuenta').textContent = format(labels.avance, numero(cola.hechas), numero(total));
		pintarRegistro(cola.registro);

		const visibles = {
			iniciar: !activa && pendientes > 0,
			reanudar: cola.estado === 'pausada',
			pausar: cola.estado === 'corriendo',
			cancelar: activa,
		};
		for (const boton of acciones) {
			const accion = boton.dataset.hupciWebpAccion;
			boton.hidden = !visibles[accion];
			boton.disabled = ocupado || (!disponible && (accion === 'iniciar' || accion === 'reanudar'));
			if (accion === 'iniciar') {
				boton.textContent = pendientes === 1 ? labels.pendienteUna : format(labels.pendientes, numero(pendientes));
			}
		}
		find('acciones').hidden = !acciones.some((boton) => !boton.hidden);
	}

	function recibirCola(cola) {
		const antes = datos.cola.estado;
		datos.cola = cola;
		pintarCola();
		if (cola.estado === 'corriendo') {
			programar(2000);
		} else if (antes === 'corriendo') {
			void actualizarResumen();
		}
	}

	function programar(ms) {
		window.clearTimeout(consulta);
		consulta = window.setTimeout(consultar, ms);
	}

	async function consultar() {
		const pedida = version;
		try {
			const cola = await request('cola');
			// Una respuesta pedida antes de «Pausar» o «Cancelar» ya no vale.
			if (pedida === version) {
				mostrarError('');
				recibirCola(cola);
			}
		} catch {
			if (pedida === version) {
				mostrarError(labels.sinConexion);
				programar(10000);
			}
		}
	}

	async function accionar(accion) {
		if (ocupado) {
			return;
		}
		if (accion === 'iniciar' && !datos.respaldo && !window.confirm(labels.confirmarSinCopia)) {
			return;
		}
		if (accion === 'cancelar' && !window.confirm(labels.confirmarCancelar)) {
			return;
		}
		version++;
		window.clearTimeout(consulta);
		ocupado = true;
		mostrarError('');
		pintarCola();
		try {
			const cola = await request('cola', { accion });
			ocupado = false;
			recibirCola(cola);
			if (cola.estado !== 'corriendo') {
				void actualizarResumen();
				// La imagen que se estaba convirtiendo al pausar termina un poco después.
				window.setTimeout(actualizarResumen, 5000);
			}
		} catch (error) {
			ocupado = false;
			mostrarError(error.message);
			pintarCola();
			if (datos.cola.estado === 'corriendo') {
				programar(5000);
			}
		}
	}

	for (const boton of acciones) {
		boton.addEventListener('click', () => accionar(boton.dataset.hupciWebpAccion));
	}

	// ── Calidad: deslizador y número van juntos ──────────────────────────────

	const limitar = (valor) => Math.min(100, Math.max(10, Math.round(Number(valor)) || 80));

	for (const slider of panel.querySelectorAll('[data-hupci-webp-slider]')) {
		const [rango, campo] = slider.querySelectorAll('input');
		rango.addEventListener('input', () => {
			campo.value = rango.value;
			campo.dispatchEvent(new window.Event('change'));
		});
		campo.addEventListener('input', () => {
			rango.value = campo.value;
		});
		campo.addEventListener('change', () => {
			campo.value = limitar(campo.value);
			rango.value = campo.value;
		});
	}

	function ponerCalidad(campo, valor) {
		campo.value = valor;
		campo.dispatchEvent(new window.Event('change'));
	}

	// ── Probar con una imagen ────────────────────────────────────────────────

	const calidadPrueba = panel.querySelector('#hupci-webp-calidad-prueba');
	const excluir = find('excluir');
	const botonesPrueba = ['elegir', 'probar', 'usar-calidad', 'convertir', 'revertir'].map(find);
	let imagen = null;
	let marco = null;
	let calidadVista = 0;

	function estadoPrueba(mensaje) {
		find('prueba-estado').textContent = mensaje;
	}

	function ocultarComparacion() {
		calidadVista = 0;
		find('comparar').hidden = true;
		find('usar-calidad').hidden = true;
	}

	function pintarImagen() {
		const hay = !!imagen;
		const miniatura = find('miniatura');
		find('ficha').hidden = !hay;
		miniatura.hidden = !imagen?.miniatura;
		if (imagen?.miniatura) {
			miniatura.src = imagen.miniatura;
		} else {
			miniatura.removeAttribute('src');
		}
		if (hay) {
			const notas = [imagen.formato, peso(imagen.kb)];
			if (imagen.respaldo) {
				notas.push(labels.copia);
			}
			if (imagen.excluida) {
				notas.push(imagen.por_patron ? labels.porPatron : labels.excluida);
			}
			find('archivo').textContent = imagen.archivo;
			find('datos').textContent = notas.join(' · ');
		}
		find('probar').disabled = !datos.soporta || (hay && !imagen.convertible);
		find('convertir').hidden = !(hay && imagen.editable && imagen.convertible && !imagen.excluida && disponible);
		find('revertir').hidden = !(hay && imagen.editable && !imagen.convertible && imagen.respaldo);
		// Una regla de nombre se cambia en la configuración, no imagen por imagen.
		excluir.hidden = !(hay && imagen.editable && imagen.convertible && !imagen.por_patron);
		excluir.querySelector('input').checked = !!imagen?.excluida;
	}

	/** Bloquea la tarjeta mientras dura `tarea` y muestra el error si falla. */
	async function ocuparPrueba(mensaje, tarea) {
		botonesPrueba.forEach((boton) => { boton.disabled = true; });
		excluir.querySelector('input').disabled = true;
		estadoPrueba(mensaje);
		try {
			await tarea();
		} catch (error) {
			estadoPrueba('');
			toast(error.message, 'error');
		} finally {
			botonesPrueba.forEach((boton) => { boton.disabled = false; });
			excluir.querySelector('input').disabled = false;
			pintarImagen();
		}
	}

	async function cargarImagen(id) {
		imagen = await request(conId('imagen', id));
		let aviso = '';
		if (!imagen.convertible) {
			aviso = imagen.formato === 'WEBP' ? labels.yaWebp : labels.sinSoporte;
		} else if (!imagen.editable) {
			aviso = labels.noEditable;
		}
		estadoPrueba(aviso);
	}

	function elegir() {
		if (!window.wp?.media) {
			toast(config.labels.mediaError, 'error');
			return;
		}
		if (!marco) {
			marco = window.wp.media({
				title: labels.elegir,
				button: { text: labels.usar },
				library: { type: ['image/jpeg', 'image/png', 'image/webp'] },
				multiple: false,
			});
			marco.on('select', () => {
				const id = Number(marco.state()?.get('selection')?.first()?.id);
				if (id) {
					ocultarComparacion();
					void ocuparPrueba('', () => cargarImagen(id));
				}
			});
		}
		marco.open();
	}

	function pintarLado(lado, { url, kb }) {
		const figura = panel.querySelector('[data-hupci-webp-lado="' + lado + '"]');
		figura.querySelector('a').href = url;
		figura.querySelector('img').src = url;
		figura.querySelector('[data-hupci-webp-peso]').textContent = peso(kb);
	}

	function probar() {
		const calidad = limitar(calidadPrueba.value);
		void ocuparPrueba(labels.generando, async () => {
			const vista = await request('vista-previa', { id: imagen?.id || 0, calidad });
			if (!imagen) {
				await cargarImagen(vista.id);
			}
			pintarLado('original', vista.original);
			pintarLado('webp', vista.webp);
			const insignia = find('insignia');
			const menos = vista.ahorro_pct > 0;
			insignia.className = 'hup-badge hup-badge--' + (menos ? 'success' : 'warning');
			insignia.textContent = menos ? format(labels.ahorroPct, vista.ahorro_pct) : (vista.webp.kb > vista.original.kb ? labels.masPesada : labels.igual);
			calidadVista = vista.calidad;
			find('comparar').hidden = false;
			find('usar-calidad').hidden = false;
			estadoPrueba('');
		});
	}

	function convertir() {
		if (!datos.respaldo && !window.confirm(labels.confirmarSinCopia)) {
			return;
		}
		void ocuparPrueba(labels.convirtiendo, async () => {
			const resultado = await request('convertir', { id: imagen.id });
			ocultarComparacion();
			await cargarImagen(imagen.id);
			toast(resultado.omitida ? resultado.mensaje : format(labels.convertida, peso(Math.max(0, resultado.ahorro))));
			void actualizarResumen();
		});
	}

	function revertir() {
		void ocuparPrueba(labels.restaurando, async () => {
			await request('revertir', { id: imagen.id });
			ocultarComparacion();
			await cargarImagen(imagen.id);
			toast(labels.revertida);
			void actualizarResumen();
		});
	}

	find('elegir').addEventListener('click', elegir);
	find('probar').addEventListener('click', probar);
	find('convertir').addEventListener('click', convertir);
	find('revertir').addEventListener('click', revertir);
	find('usar-calidad').addEventListener('click', () => {
		const calidad = calidadVista;
		void ocuparPrueba('', async () => {
			await request('ajustes', { calidad });
			ponerCalidad(formulario.elements.calidad, calidad);
			toast(format(labels.calidadGuardada, calidad));
		});
	});
	excluir.querySelector('input').addEventListener('change', (event) => {
		const marcar = event.target.checked;
		void ocuparPrueba('', async () => {
			await request('excluir', { id: imagen.id, excluir: marcar });
			await cargarImagen(imagen.id);
			toast(marcar ? labels.marcada : labels.desmarcada);
			void actualizarResumen();
		});
	});

	// ── Configuración ────────────────────────────────────────────────────────

	const formulario = find('form');
	const guardar = find('guardar');

	formulario.addEventListener('submit', async (event) => {
		event.preventDefault();
		if (guardar.disabled) {
			return;
		}
		const campos = formulario.elements;
		const ajustes = {
			calidad: limitar(campos.calidad.value),
			calidad_jpeg: Number(campos.calidad_jpeg.value) || 0,
			exclusiones: campos.exclusiones.value.split('\n').map((linea) => linea.trim()).filter(Boolean),
		};
		for (const casilla of formulario.querySelectorAll('input[type="checkbox"]')) {
			ajustes[casilla.name] = casilla.checked;
		}
		guardar.disabled = true;
		guardar.textContent = labels.guardando;
		try {
			const guardado = await request('ajustes', ajustes);
			datos.respaldo = guardado.respaldo;
			campos.exclusiones.value = guardado.exclusiones.join('\n');
			toast(labels.guardado);
			if (imagen) {
				await ocuparPrueba('', () => cargarImagen(imagen.id));
			}
			void actualizarResumen();
		} catch (error) {
			toast(error.message, 'error');
		} finally {
			guardar.disabled = false;
			guardar.textContent = labels.guardar;
		}
	});

	pintarResumen();
	pintarCola();
	pintarImagen();
	if (conCola && datos.cola.estado === 'corriendo') {
		programar(500);
	}
}());
