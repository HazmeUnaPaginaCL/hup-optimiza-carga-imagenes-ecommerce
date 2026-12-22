<?php
/**
 * «Optimización» → Historial: conversiones, reversiones, errores y limpiezas.
 *
 * Variables (Admin\Page::render_section): $puede_todo.
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="hup-stack hupci-bib" data-hupci-hist>
	<section class="hup-card" aria-labelledby="hupci-hist-titulo">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-hist-titulo"><?php esc_html_e( 'Últimos movimientos', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<p class="hup-hint" data-hupci-hist-estado role="status"><?php esc_html_e( 'Cargando el historial…', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
			<div class="hup-empty" data-hupci-hist-vacio hidden>
				<div class="hup-empty__icon"><span class="dashicons dashicons-list-view" aria-hidden="true"></span></div>
				<div class="hup-empty__title"><?php esc_html_e( 'Todavía no hay movimientos', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
				<p><?php esc_html_e( 'Aquí verás cada imagen que conviertas, vuelvas al original o repares, y cada limpieza.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
				<a class="hup-btn hup-btn--secondary" href="<?php echo esc_url( \HUP\CargaImagenes\Plugin::admin_url( 'optimizacion' ) ); ?>"><?php esc_html_e( 'Convertir imágenes', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></a>
			</div>
			<div class="hup-table-wrap" tabindex="0" role="region" aria-labelledby="hupci-hist-titulo" data-hupci-hist-tabla hidden>
				<table class="hup-table">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Fecha', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Acción', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Detalle', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
							<th scope="col" class="is-num"><?php esc_html_e( 'Liberado', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></th>
						</tr>
					</thead>
					<tbody data-hupci-hist-filas></tbody>
				</table>
			</div>
		</div>
		<div class="hup-card__foot" data-hupci-hist-pie hidden>
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-hist-mas hidden><?php esc_html_e( 'Ver más', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<a class="hup-btn hup-btn--secondary" href="<?php echo esc_url( \HUP\CargaImagenes\Optimizacion\Historial::url_csv() ); ?>"><span class="dashicons dashicons-download" aria-hidden="true"></span><?php esc_html_e( 'Descargar CSV', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></a>
		</div>
	</section>

	<?php if ( $puede_todo ) : ?>
		<section class="hup-card hup-card--danger" aria-labelledby="hupci-hist-vaciar" data-hupci-hist-zona hidden>
			<div class="hup-card__head">
				<h3 class="hup-card__title" id="hupci-hist-vaciar"><?php esc_html_e( 'Vaciar el historial', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
			</div>
			<div class="hup-card__body">
				<p class="hup-hint"><?php esc_html_e( 'Borra todos los movimientos guardados. Las imágenes no cambian. Si lo necesitas, descarga antes el CSV.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
			</div>
			<div class="hup-card__foot">
				<button class="hup-btn hup-btn--danger" type="button" data-hupci-hist-vaciar><?php esc_html_e( 'Vaciar historial', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>
		</section>
	<?php endif; ?>
</div>
