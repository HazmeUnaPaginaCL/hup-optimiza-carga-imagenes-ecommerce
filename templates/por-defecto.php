<?php
/**
 * Sección «Imágenes por defecto»: imagen global, reglas y vista previa.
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
			<h3 class="hup-card__title" id="hupci-settings-title"><?php esc_html_e( 'Imagen global y reglas', 'hup-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<div class="hup-notice" data-hupci-placeholder-loading role="status" hidden>
				<span class="hup-spinner" aria-hidden="true"></span>
				<p><?php esc_html_e( 'Cargando imágenes por defecto…', 'hup-carga-imagenes-ecommerce' ); ?></p>
			</div>
			<fieldset class="hupci-settings-fields" data-hupci-placeholder-fields disabled>
				<label class="hup-toggle">
					<input type="checkbox" data-hupci-placeholder-enabled>
					<span class="hup-toggle__track" aria-hidden="true"></span>
					<span><?php esc_html_e( 'Usar imágenes por defecto en la tienda', 'hup-carga-imagenes-ecommerce' ); ?></span>
				</label>

				<div class="hup-stack">
					<h4 class="hup-card__title"><?php esc_html_e( 'Imagen global', 'hup-carga-imagenes-ecommerce' ); ?></h4>
					<p class="hup-hint"><?php esc_html_e( 'Se aplica a los productos que necesitan un marcador y quedan fuera de las reglas.', 'hup-carga-imagenes-ecommerce' ); ?></p>
					<div class="hupci-settings-media">
						<img alt="" decoding="async" data-hupci-placeholder-global-thumb hidden>
						<span data-hupci-placeholder-global-label></span>
						<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-placeholder-global-choose <?php disabled( ! $can_use_media ); ?>><?php esc_html_e( 'Elegir imagen global', 'hup-carga-imagenes-ecommerce' ); ?></button>
						<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-placeholder-global-remove hidden><?php esc_html_e( 'Quitar imagen global', 'hup-carga-imagenes-ecommerce' ); ?></button>
					</div>
				</div>

				<div class="hup-stack">
					<h4 class="hup-card__title"><?php esc_html_e( 'Reglas', 'hup-carga-imagenes-ecommerce' ); ?></h4>
					<p class="hup-hint"><?php esc_html_e( 'Se aplica la primera regla válida que coincida con el producto. Mueve las reglas para cambiar su prioridad.', 'hup-carga-imagenes-ecommerce' ); ?></p>
					<ol class="hupci-placeholder-rules" data-hupci-placeholder-rules></ol>
					<div class="hup-inline" data-hupci-placeholder-add-controls hidden>
						<label class="hup-field hup-field--stacked">
							<span class="hup-label"><?php esc_html_e( 'Tipo de regla', 'hup-carga-imagenes-ecommerce' ); ?></span>
							<select class="hup-select" data-hupci-placeholder-add-taxonomy></select>
						</label>
						<button class="hup-btn hup-btn--add" type="button" data-hupci-placeholder-add><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Añadir regla', 'hup-carga-imagenes-ecommerce' ); ?></button>
					</div>
				</div>
			</fieldset>

			<div class="hup-notice hup-notice--error" data-hupci-placeholder-error hidden>
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<p role="alert" data-hupci-placeholder-error-text></p>
				<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-placeholder-retry hidden><?php esc_html_e( 'Reintentar', 'hup-carga-imagenes-ecommerce' ); ?></button>
			</div>
		</div>
		<div class="hup-card__foot">
			<button class="hup-btn" type="submit" data-hupci-placeholder-save disabled><?php esc_html_e( 'Guardar configuración', 'hup-carga-imagenes-ecommerce' ); ?></button>
			<p class="hup-hint" data-hupci-placeholder-saved role="status"></p>
		</div>
	</form>

	<section class="hup-card" aria-labelledby="hupci-preview-title">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-preview-title"><?php esc_html_e( 'Vista previa por producto', 'hup-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<div class="hupci-settings-fields-row">
				<label class="hup-field hup-field--stacked">
					<span class="hup-label"><?php esc_html_e( 'Nombre o SKU', 'hup-carga-imagenes-ecommerce' ); ?></span>
					<input class="hup-input" type="search" data-hupci-placeholder-product-search maxlength="160">
				</label>
				<label class="hup-field hup-field--stacked">
					<span class="hup-label"><?php esc_html_e( 'Producto', 'hup-carga-imagenes-ecommerce' ); ?></span>
					<select class="hup-select" data-hupci-placeholder-product disabled>
						<option value=""><?php esc_html_e( 'Elige un producto', 'hup-carga-imagenes-ecommerce' ); ?></option>
					</select>
				</label>
				<button class="hup-btn hup-btn--secondary" type="button" data-hupci-placeholder-preview disabled><?php esc_html_e( 'Ver imagen', 'hup-carga-imagenes-ecommerce' ); ?></button>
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

	<template data-hupci-placeholder-rule-template>
		<li class="hupci-placeholder-rule">
			<div class="hupci-placeholder-rule-head">
				<strong data-hupci-placeholder-rule-name></strong>
				<div class="hup-inline">
					<button class="hup-btn hup-btn--icon" type="button" aria-label="<?php esc_attr_e( 'Subir regla', 'hup-carga-imagenes-ecommerce' ); ?>" data-hupci-placeholder-rule-up><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span></button>
					<button class="hup-btn hup-btn--icon" type="button" aria-label="<?php esc_attr_e( 'Bajar regla', 'hup-carga-imagenes-ecommerce' ); ?>" data-hupci-placeholder-rule-down><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button>
					<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-placeholder-rule-remove><?php esc_html_e( 'Quitar regla', 'hup-carga-imagenes-ecommerce' ); ?></button>
				</div>
			</div>
			<div class="hupci-settings-fields-row">
				<label class="hup-field hup-field--stacked">
					<span class="hup-label"><?php esc_html_e( 'Tipo', 'hup-carga-imagenes-ecommerce' ); ?></span>
					<select class="hup-select" data-hupci-placeholder-rule-taxonomy></select>
				</label>
				<label class="hup-field hup-field--stacked">
					<span class="hup-label"><?php esc_html_e( 'Término', 'hup-carga-imagenes-ecommerce' ); ?></span>
					<select class="hup-select" data-hupci-placeholder-rule-term></select>
				</label>
			</div>
			<label class="hup-check" data-hupci-placeholder-rule-children-wrap hidden>
				<input type="checkbox" data-hupci-placeholder-rule-children>
				<?php esc_html_e( 'Incluir subcategorías', 'hup-carga-imagenes-ecommerce' ); ?>
			</label>
			<div class="hupci-settings-media">
				<img alt="" decoding="async" data-hupci-placeholder-rule-thumb hidden>
				<span data-hupci-placeholder-rule-image-label></span>
				<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-placeholder-rule-image <?php disabled( ! $can_use_media ); ?>><?php esc_html_e( 'Elegir imagen', 'hup-carga-imagenes-ecommerce' ); ?></button>
			</div>
		</li>
	</template>
</section>
