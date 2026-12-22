<?php
/**
 * «Optimización» → Biblioteca: peso, tamaños de imagen, miniaturas, revisión
 * y limpieza. El contenido de las tablas lo pinta assets/js/biblioteca.js.
 *
 * Variables (Admin\Page::render_section): $puede_todo, $puede_tamanos.
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;

if ( ! $puede_todo ) : ?>
	<div class="hup-notice">
		<span class="dashicons dashicons-info" aria-hidden="true"></span>
		<p><?php esc_html_e( 'Tu cuenta no puede editar las imágenes de otros usuarios, así que no puede revisar ni limpiar la biblioteca completa.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
	</div>
	<?php
	return;
endif;
?>
<div class="hup-stack hupci-bib" data-hupci-bib>
	<section class="hup-card" aria-labelledby="hupci-bib-peso">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-bib-peso"><?php esc_html_e( 'Cuánto pesa tu biblioteca', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<div class="hup-inline" data-hupci-bib-midiendo>
				<span class="hup-spinner" aria-hidden="true"></span>
				<span class="hup-unit"><?php esc_html_e( 'Midiendo la biblioteca…', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
			</div>
			<div class="hup-status-row" data-hupci-bib-cifras hidden></div>
			<div class="hup-status-row" data-hupci-bib-formatos hidden></div>
			<p class="hup-hint" data-hupci-bib-fecha></p>
		</div>
		<div class="hup-card__foot">
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-bib-medir><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( 'Medir de nuevo', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
		</div>
	</section>

	<form class="hup-card" aria-labelledby="hupci-bib-tamanos" data-hupci-bib-form>
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-bib-tamanos"><?php esc_html_e( 'Tamaños de imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<p class="hup-hint">
				<?php esc_html_e( 'Cada foto que subes se copia una vez por tamaño. Apaga solo los que no usa tu tema: el resto le permite al celular bajar una versión liviana.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
				<?php
				printf(
					/* translators: 1: enlace a Ajustes → Medios, 2: enlace al personalizador de WooCommerce. */
					esc_html__( 'Las medidas se cambian en %1$s (WordPress) y en %2$s (WooCommerce).', 'hup-optimiza-carga-imagenes-ecommerce' ),
					'<a href="' . esc_url( admin_url( 'options-media.php' ) ) . '">' . esc_html__( 'Ajustes → Medios', 'hup-optimiza-carga-imagenes-ecommerce' ) . '</a>',
					'<a href="' . esc_url( admin_url( 'customize.php?autofocus[section]=woocommerce_product_images' ) ) . '">' . esc_html__( 'Personalizar → WooCommerce', 'hup-optimiza-carga-imagenes-ecommerce' ) . '</a>'
				);
				?>
			</p>
			<?php if ( ! $puede_tamanos ) : ?>
				<div class="hup-notice">
					<span class="dashicons dashicons-info" aria-hidden="true"></span>
					<p><?php esc_html_e( 'Solo un administrador del sitio puede cambiar los tamaños de imagen.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
				</div>
			<?php endif; ?>
			<div class="hup-table-wrap" tabindex="0" role="region" aria-labelledby="hupci-bib-tamanos">
				<table class="hup-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Generar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Tamaño', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Medidas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col" class="is-num"><?php esc_html_e( 'Archivos', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col" class="is-num"><?php esc_html_e( 'En disco', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
						</tr>
					</thead>
					<tbody data-hupci-bib-tamanos-filas></tbody>
				</table>
			</div>

			<?php if ( $puede_tamanos ) : ?>
				<div class="hup-field">
					<span class="hup-label"><?php esc_html_e( 'Tamaño propio', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
						<span class="hup-tip" tabindex="0" data-tip="<?php esc_attr_e( 'Para un tamaño que tu tema no trae. Un 0 deja libre esa medida: 800 × 0 achica a 800 px de ancho sin deformar.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></span>
					</span>
					<div class="hup-control">
						<div class="hup-inline" data-hupci-bib-nuevo>
							<input class="hup-input hup-input--sm hup-input--mono hupci-bib-nombre" type="text" name="nuevo_nombre" maxlength="40" placeholder="<?php esc_attr_e( 'nombre', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>" aria-label="<?php esc_attr_e( 'Nombre del tamaño', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>">
							<input class="hup-input hup-input--sm" type="number" name="nuevo_ancho" min="0" max="8000" placeholder="<?php esc_attr_e( 'ancho', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>" aria-label="<?php esc_attr_e( 'Ancho en píxeles', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>">
							<span class="hup-unit">×</span>
							<input class="hup-input hup-input--sm" type="number" name="nuevo_alto" min="0" max="8000" placeholder="<?php esc_attr_e( 'alto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>" aria-label="<?php esc_attr_e( 'Alto en píxeles', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>">
							<span class="hup-unit">px</span>
							<label class="hup-check"><input type="checkbox" name="nuevo_recorte"><?php esc_html_e( 'Recortar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></label>
							<button class="hup-btn hup-btn--add hup-btn--sm" type="button" data-hupci-bib-agregar><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Añadir tamaño', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
						</div>
						<span class="hup-error" data-hupci-bib-nuevo-error hidden></span>
					</div>
				</div>
				<div class="hup-field">
					<span class="hup-label" id="hupci-bib-maximo"><?php esc_html_e( 'Lado mayor al subir', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
						<span class="hup-tip" tabindex="0" data-tip="<?php esc_attr_e( 'WordPress achica las fotos de más de 2560 px y guarda el original aparte. Las capturas con texto se ven mejor si no se achican.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></span>
					</span>
					<div class="hup-control">
						<div class="hup-inline">
							<div class="hup-seg" role="radiogroup" aria-labelledby="hupci-bib-maximo">
								<label><input type="radio" name="modo_maximo" value="wp"><span><?php esc_html_e( 'Como WordPress', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span></label>
								<label><input type="radio" name="modo_maximo" value="propio"><span><?php esc_html_e( 'Hasta', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span></label>
								<label><input type="radio" name="modo_maximo" value="nunca"><span><?php esc_html_e( 'No achicar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span></label>
							</div>
							<span class="hup-inline" data-hupci-bib-maximo-px hidden>
								<input class="hup-input hup-input--sm" type="number" name="maximo" min="320" max="8000" step="10" value="2560" aria-label="<?php esc_attr_e( 'Lado mayor en píxeles', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>">
								<span class="hup-unit">px</span>
							</span>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( $puede_tamanos ) : ?>
			<div class="hup-card__foot">
				<button class="hup-btn" type="submit" data-hupci-bib-guardar disabled><?php esc_html_e( 'Guardar cambios', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				<span class="hup-hint"><?php esc_html_e( 'Vale para lo que subas desde ahora. Para las fotos que ya están, usa «Regenerar miniaturas».', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
			</div>
		<?php endif; ?>
	</form>

	<section class="hup-card" aria-labelledby="hupci-bib-regenerar" data-hupci-bib-regen>
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-bib-regenerar"><?php esc_html_e( 'Regenerar miniaturas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<p class="hup-hint"><?php esc_html_e( 'Crea otra vez las miniaturas de todas las imágenes con los tamaños de hoy. Úsalo después de cambiar de tema o de tamaños. No borra nada: las miniaturas viejas aparecen después como huérfanas.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
			<div class="hup-stack hupci-bib-avance" data-hupci-bib-regen-avance hidden>
				<div class="hup-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-labelledby="hupci-bib-regenerar"><span></span></div>
				<p class="hup-hint" data-hupci-bib-regen-estado role="status"></p>
			</div>
			<div class="hup-log" role="log" aria-label="<?php esc_attr_e( 'Imágenes que no se pudieron regenerar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>" tabindex="0" data-hupci-bib-regen-log hidden></div>
		</div>
		<div class="hup-card__foot">
			<button class="hup-btn" type="button" data-hupci-bib-regen-iniciar><?php esc_html_e( 'Regenerar miniaturas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-bib-regen-detener hidden><?php esc_html_e( 'Detener', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
		</div>
	</section>

	<section class="hup-card" aria-labelledby="hupci-bib-revisar" data-hupci-bib-salud>
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-bib-revisar"><?php esc_html_e( 'Revisar la biblioteca', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<p class="hup-hint"><?php esc_html_e( 'Busca imágenes sin archivo, con el formato mal registrado o sin miniaturas, y páginas que muestran fotos que ya no existen.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
			<div class="hup-inline" data-hupci-bib-salud-avance hidden>
				<span class="hup-spinner" aria-hidden="true"></span>
				<span class="hup-unit" data-hupci-bib-salud-estado role="status"></span>
			</div>
			<div class="hup-notice hup-notice--success" data-hupci-bib-salud-ok hidden>
				<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<p data-hupci-bib-salud-ok-texto></p>
			</div>
			<div class="hup-table-wrap hupci-bib-tabla" tabindex="0" role="region" aria-labelledby="hupci-bib-revisar" data-hupci-bib-salud-tabla hidden>
				<table class="hup-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Problema', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Detalle', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Acción', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span></th>
						</tr>
					</thead>
					<tbody data-hupci-bib-salud-filas></tbody>
				</table>
			</div>
		</div>
		<div class="hup-card__foot">
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-bib-salud-iniciar><?php esc_html_e( 'Revisar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-bib-salud-detener hidden><?php esc_html_e( 'Detener', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<button class="hup-btn" type="button" data-hupci-bib-salud-todo hidden><?php esc_html_e( 'Reparar todo lo que se puede', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
		</div>
	</section>

	<section class="hup-card hup-card--danger" aria-labelledby="hupci-bib-huerfanas" data-hupci-bib-huer>
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-bib-huerfanas"><?php esc_html_e( 'Miniaturas huérfanas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<p class="hup-hint"><?php esc_html_e( 'Archivos de miniaturas (foto-300x200.jpg) que ya no pertenecen a ninguna imagen. Quedan al cambiar de tema, de tamaños o al regenerar. Las que aparecen en alguna página no se borran.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
			<div class="hup-inline" data-hupci-bib-huer-avance hidden>
				<span class="hup-spinner" aria-hidden="true"></span>
				<span class="hup-unit" data-hupci-bib-huer-estado role="status"></span>
			</div>
			<div class="hup-notice hup-notice--success" data-hupci-bib-huer-ok hidden>
				<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<p data-hupci-bib-huer-ok-texto></p>
			</div>
			<div class="hup-table-wrap hupci-bib-tabla" tabindex="0" role="region" aria-labelledby="hupci-bib-huerfanas" data-hupci-bib-huer-tabla hidden>
				<table class="hup-table">
					<thead>
						<tr>
							<th scope="col"><label class="hup-check"><input type="checkbox" data-hupci-bib-huer-todas><span class="screen-reader-text"><?php esc_html_e( 'Seleccionar todas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span></label></th>
							<th scope="col"><?php esc_html_e( 'Archivo', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col" class="is-num"><?php esc_html_e( 'Peso', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
						</tr>
					</thead>
					<tbody data-hupci-bib-huer-filas></tbody>
				</table>
			</div>
		</div>
		<div class="hup-card__foot">
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-bib-huer-buscar><?php esc_html_e( 'Buscar miniaturas huérfanas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-bib-huer-detener hidden><?php esc_html_e( 'Detener', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<button class="hup-btn hup-btn--danger" type="button" data-hupci-bib-huer-borrar hidden></button>
		</div>
	</section>

	<section class="hup-card hup-card--danger" aria-labelledby="hupci-bib-liberar">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-bib-liberar"><?php esc_html_e( 'Liberar espacio', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<div class="hup-rows">
				<div class="hup-row">
					<div class="hup-row__text">
						<div class="hup-row__title"><?php esc_html_e( 'Archivos de tamaños desactivados', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
						<div class="hup-row__desc" data-hupci-bib-vaciar-desc></div>
					</div>
					<?php if ( $puede_tamanos ) : ?>
						<div class="hup-inline" data-hupci-bib-vaciar hidden>
							<select class="hup-select" aria-label="<?php esc_attr_e( 'Tamaño desactivado', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>" data-hupci-bib-vaciar-tamano></select>
							<button class="hup-btn hup-btn--danger-outline hup-btn--sm" type="button" data-hupci-bib-vaciar-boton><?php esc_html_e( 'Borrar archivos', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
						</div>
					<?php endif; ?>
				</div>
				<div class="hup-row">
					<div class="hup-row__text">
						<div class="hup-row__title"><?php esc_html_e( 'Copias de originales', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
						<div class="hup-row__desc" data-hupci-bib-copias-desc></div>
					</div>
					<button class="hup-btn hup-btn--danger-outline hup-btn--sm" type="button" data-hupci-bib-copias hidden><?php esc_html_e( 'Borrar copias', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				</div>
			</div>
		</div>
	</section>
</div>
