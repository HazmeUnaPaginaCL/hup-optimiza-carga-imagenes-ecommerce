<?php
/**
 * Sección «Imagen por defecto»: imagen global y vista previa por producto.
 *
 * Variables: $can_use_media (Admin\Page::render_section).
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="hupci-settings hup-stack" id="hupci-settings" data-hupci-placeholders aria-labelledby="hupci-settings-title">
	<form class="hup-card" data-hupci-placeholder-form>
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-settings-title"><?php esc_html_e( 'Imagen global', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<div class="hup-notice" data-hupci-placeholder-loading role="status" hidden>
				<span class="hup-spinner" aria-hidden="true"></span>
				<p><?php esc_html_e( 'Cargando la imagen por defecto…', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
			</div>
			<fieldset class="hupci-settings-fields" data-hupci-placeholder-fields disabled>
				<label class="hup-toggle">
					<input type="checkbox" data-hupci-placeholder-enabled>
					<span class="hup-toggle__track" aria-hidden="true"></span>
					<span><?php esc_html_e( 'Usar imágenes por defecto en la tienda', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
				</label>

				<div class="hup-stack">
					<p class="hup-hint"><?php esc_html_e( 'Se muestra en la tienda en todos los productos sin foto propia, en lugar del marcador gris de WooCommerce. El producto sigue pendiente hasta que le asignes su foto.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
					<div class="hupci-settings-media">
						<img alt="" decoding="async" data-hupci-placeholder-global-thumb hidden>
						<span data-hupci-placeholder-global-label></span>
						<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-placeholder-global-choose <?php disabled( ! $can_use_media ); ?>><?php esc_html_e( 'Elegir imagen global', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
						<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-placeholder-global-remove hidden><?php esc_html_e( 'Quitar imagen global', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
					</div>
				</div>
			</fieldset>

			<div class="hup-notice hup-notice--error" data-hupci-placeholder-error hidden>
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<p role="alert" data-hupci-placeholder-error-text></p>
				<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-placeholder-retry hidden><?php esc_html_e( 'Reintentar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>
		</div>
		<div class="hup-card__foot">
			<button class="hup-btn" type="submit" data-hupci-placeholder-save disabled><?php esc_html_e( 'Guardar configuración', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<p class="hup-hint" data-hupci-placeholder-saved role="status"></p>
		</div>
	</form>

	<section class="hup-card" aria-labelledby="hupci-preview-title">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-preview-title"><?php esc_html_e( 'Vista previa por producto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<div class="hupci-settings-fields-row">
				<label class="hup-field hup-field--stacked">
					<span class="hup-label"><?php esc_html_e( 'Nombre o SKU', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
					<input class="hup-input" type="search" data-hupci-placeholder-product-search maxlength="160">
				</label>
				<label class="hup-field hup-field--stacked">
					<span class="hup-label"><?php esc_html_e( 'Producto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
					<select class="hup-select" data-hupci-placeholder-product disabled>
						<option value=""><?php esc_html_e( 'Elige un producto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></option>
					</select>
				</label>
				<button class="hup-btn hup-btn--secondary" type="button" data-hupci-placeholder-preview disabled><?php esc_html_e( 'Ver imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>
			<div class="hupci-settings-preview" data-hupci-placeholder-preview-result hidden>
				<img alt="" decoding="async" data-hupci-placeholder-preview-thumb hidden>
				<div>
					<strong data-hupci-placeholder-preview-name></strong>
					<p class="hup-hint" data-hupci-placeholder-preview-label></p>
				</div>
			</div>
			<p class="hup-hint" data-hupci-placeholder-preview-status role="status"></p>
		</div>
	</section>
</section>
