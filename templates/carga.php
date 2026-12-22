<?php
/**
 * Sección «Carga de imágenes»: cobertura, bandeja y cuadrícula de pendientes.
 *
 * Variables: $can_use_media, $categories, $brands, $statuses, $tray_sources y
 * $por_pagina (Admin\Page::render_section).
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="hup-stack" id="hupci-workspace">
	<?php if ( ! $can_use_media ) : ?>
		<div class="hup-notice hup-notice--warning">
			<span class="dashicons dashicons-warning" aria-hidden="true"></span>
			<p><?php esc_html_e( 'Tu cuenta necesita acceso a la biblioteca de medios para asignar imágenes desde esta pantalla.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
		</div>
	<?php endif; ?>

	<form class="hup-card" data-hupci-filters role="search" aria-label="<?php esc_attr_e( 'Filtrar productos', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>">
		<div class="hup-card__body hupci-filters">
			<label class="hup-field hup-field--stacked">
				<span class="hup-label"><?php esc_html_e( 'Nombre o SKU', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
				<input class="hup-input" type="search" name="search" maxlength="120">
			</label>
			<?php if ( $categories ) : ?>
				<label class="hup-field hup-field--stacked">
					<span class="hup-label"><?php esc_html_e( 'Categoría', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
					<select class="hup-select" name="category">
						<option value=""><?php esc_html_e( 'Todas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></option>
						<?php foreach ( $categories as $hupci_category ) : ?>
							<option value="<?php echo esc_attr( (string) $hupci_category->term_id ); ?>"><?php echo esc_html( $hupci_category->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<?php if ( $brands ) : ?>
				<label class="hup-field hup-field--stacked">
					<span class="hup-label"><?php esc_html_e( 'Marca', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
					<select class="hup-select" name="brand">
						<option value=""><?php esc_html_e( 'Todas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></option>
						<?php foreach ( $brands as $hupci_brand ) : ?>
							<option value="<?php echo esc_attr( (string) $hupci_brand->term_id ); ?>"><?php echo esc_html( $hupci_brand->name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<label class="hup-field hup-field--stacked">
				<span class="hup-label"><?php esc_html_e( 'Estado', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
				<select class="hup-select" name="status">
					<option value=""><?php esc_html_e( 'Todos', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></option>
					<?php foreach ( $statuses as $hupci_status ) : ?>
						<option value="<?php echo esc_attr( $hupci_status->name ); ?>"><?php echo esc_html( $hupci_status->label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="hup-field hup-field--stacked">
				<span class="hup-label"><?php esc_html_e( 'Por página', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
				<select class="hup-select" name="per_page" data-hupci-per-page>
					<?php foreach ( \HUP\CargaImagenes\Catalog::PAGE_SIZES as $hupci_size ) : ?>
						<option value="<?php echo esc_attr( (string) $hupci_size ); ?>" <?php selected( $por_pagina, $hupci_size ); ?>><?php echo esc_html( number_format_i18n( $hupci_size ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<button class="hup-btn hup-btn--secondary" type="submit"><?php esc_html_e( 'Buscar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
		</div>
	</form>

	<section class="hup-card" data-hupci-coverage aria-labelledby="hupci-coverage-title" aria-busy="true">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-coverage-title"><?php esc_html_e( 'Cobertura del catálogo filtrado', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
			<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-coverage-clear hidden><?php esc_html_e( 'Ver todos los pendientes', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
		</div>
		<div class="hup-card__body hupci-coverage">
			<div data-hupci-coverage-loading role="status" class="hup-inline">
				<span class="hup-spinner" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Calculando cobertura…', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
			</div>
			<div class="hup-notice hup-notice--error" data-hupci-coverage-error role="alert" hidden></div>
			<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-coverage-retry hidden><?php esc_html_e( 'Reintentar cálculo', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<div class="hupci-coverage-groups">
				<button class="hup-btn hup-btn--secondary" type="button" aria-pressed="false" data-hupci-coverage-own disabled>
					<?php esc_html_e( 'Con foto propia', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
					<span class="hup-badge" data-hupci-coverage-count>—</span>
				</button>
				<button class="hup-btn hup-btn--secondary" type="button" aria-pressed="false" data-hupci-coverage-default disabled>
					<?php esc_html_e( 'Con imagen por defecto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
					<span class="hup-badge" data-hupci-coverage-count>—</span>
				</button>
				<button class="hup-btn hup-btn--secondary" type="button" aria-pressed="false" data-hupci-coverage-native disabled>
					<?php esc_html_e( 'Con marcador de WooCommerce', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
					<span class="hup-badge" data-hupci-coverage-count>—</span>
				</button>
			</div>
			<ul class="hupci-coverage-rules" data-hupci-coverage-rules></ul>
		</div>
		<template data-hupci-coverage-rule>
			<li>
				<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" aria-pressed="false" data-hupci-coverage-rule-button>
					<span data-hupci-coverage-rule-label></span>
					<span class="hup-badge" data-hupci-coverage-count></span>
				</button>
			</li>
		</template>
	</section>

	<div class="hupci-layout">
		<aside class="hup-card hupci-tray" data-hupci-tray aria-labelledby="hupci-tray-heading" <?php if ( ! $can_use_media ) { echo 'hidden'; } ?>>
			<div class="hup-card__head">
				<h3 class="hup-card__title" id="hupci-tray-heading"><?php esc_html_e( 'Bandeja de fotos', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
			</div>
			<div class="hup-card__body">
				<div class="hupci-dropzone" data-hupci-tray-drop>
					<span class="dashicons dashicons-upload" aria-hidden="true"></span>
					<p><?php esc_html_e( 'Arrastra fotos aquí', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
					<input class="screen-reader-text" id="hupci-file" type="file" multiple accept="image/*" data-hupci-tray-input <?php disabled( ! $can_use_media ); ?>>
					<label class="hup-btn hup-btn--secondary hup-btn--sm" for="hupci-file"><?php esc_html_e( 'Subir fotos', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></label>
				</div>
				<button class="hup-btn hup-btn--secondary" type="button" data-hupci-tray-pick <?php disabled( ! $can_use_media ); ?>>
					<span class="dashicons dashicons-images-alt2" aria-hidden="true"></span>
					<?php esc_html_e( 'Elegir de la biblioteca', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
				</button>
				<?php foreach ( $tray_sources as $hupci_key => $hupci_source ) : ?>
					<button class="hup-btn hup-btn--secondary" type="button" data-hupci-tray-source="<?php echo esc_attr( $hupci_key ); ?>" <?php disabled( ! $can_use_media ); ?>>
						<span class="dashicons <?php echo esc_attr( $hupci_source['icon'] ); ?>" aria-hidden="true"></span>
						<?php echo esc_html( $hupci_source['label'] ); ?>
					</button>
				<?php endforeach; ?>
				<p class="hup-hint" data-hupci-tray-empty><?php esc_html_e( 'Las fotos listas aparecerán aquí.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
				<ul class="hupci-tray-list" data-hupci-tray-list></ul>
			</div>
			<div class="hup-card__foot">
				<button class="hup-btn hup-btn--secondary" type="button" data-hupci-match-sku disabled><?php esc_html_e( 'Buscar coincidencias por SKU', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>
			<template data-hupci-tray-template>
				<li class="hupci-tray-item">
					<button class="hupci-tray-select" type="button" data-hupci-tray-select aria-pressed="false" disabled>
						<img alt="" decoding="async" data-hupci-tray-thumb hidden>
						<span class="hupci-tray-info">
							<span class="hupci-tray-title" data-hupci-tray-title></span>
							<span class="hup-hint" data-hupci-tray-status></span>
						</span>
					</button>
					<div class="hupci-tray-actions">
						<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-tray-retry hidden><?php esc_html_e( 'Reintentar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
						<button class="hup-btn hup-btn--icon" type="button" aria-label="<?php esc_attr_e( 'Quitar foto de la bandeja', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>" data-hupci-tray-remove>
							<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
						</button>
					</div>
					<progress max="100" value="0" data-hupci-tray-progress aria-label="<?php esc_attr_e( 'Progreso de la subida', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>" hidden></progress>
				</li>
			</template>
		</aside>

		<div class="hup-stack hupci-catalog">
			<div class="hupci-catalog-actions">
				<section class="hup-card hupci-active" data-hupci-active hidden>
					<img alt="" decoding="async" data-hupci-active-image hidden>
					<div>
						<p class="hup-hint"><?php esc_html_e( 'Foto activa', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
						<strong data-hupci-active-title></strong>
					</div>
				</section>
				<div class="hup-inline hupci-modo" data-hupci-modo <?php if ( ! $can_use_media ) { echo 'hidden'; } ?>>
					<span class="hup-label" id="hupci-modo-label"><?php esc_html_e( 'Al soltar una foto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
					<div class="hup-seg" role="radiogroup" aria-labelledby="hupci-modo-label">
						<label><input type="radio" name="hupci_modo_carga" value="confirmar"><span><?php esc_html_e( 'Pedir confirmación', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span></label>
						<label><input type="radio" name="hupci_modo_carga" value="directo"><span><?php esc_html_e( 'Guardar inmediatamente', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span></label>
					</div>
				</div>
				<div class="hup-notice hup-notice--warning hupci-pending-bar" data-hupci-pending-bar hidden>
					<span class="dashicons dashicons-info" aria-hidden="true"></span>
					<p data-hupci-pending-count></p>
					<button class="hup-btn hup-btn--sm" type="button" data-hupci-confirm-all><?php esc_html_e( 'Confirmar todas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				</div>
			</div>

			<div class="hup-inline hupci-selection" <?php if ( ! $can_use_media ) { echo 'hidden'; } ?>>
				<label class="hup-check">
					<input type="checkbox" data-hupci-select-visible disabled>
					<?php esc_html_e( 'Seleccionar visibles', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
				</label>
				<span class="hup-hint" data-hupci-selection-count aria-live="polite"></span>
				<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-same-image disabled><?php esc_html_e( 'Asignar foto activa a seleccionados', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>

			<div class="hupci-grid" id="hupci-items"></div>

			<div class="hup-notice" id="hupci-loading" role="status" hidden>
				<span class="hup-spinner" aria-hidden="true"></span>
				<p><?php esc_html_e( 'Cargando productos…', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
			</div>

			<div class="hup-notice hup-notice--error" id="hupci-load-error" hidden>
				<span class="dashicons dashicons-warning" aria-hidden="true"></span>
				<p role="alert" data-hupci-load-error-text></p>
				<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-retry><?php esc_html_e( 'Reintentar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>

			<div class="hup-card" id="hupci-empty" hidden>
				<div class="hup-empty">
					<div class="hup-empty__icon"><span class="dashicons dashicons-format-image" aria-hidden="true"></span></div>
					<div class="hup-empty__title" data-hupci-empty-title><?php esc_html_e( 'No hay productos sin imagen para estos filtros', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
				</div>
			</div>

			<button class="hup-btn hup-btn--secondary hupci-load-more" id="hupci-load-more" type="button" hidden><?php esc_html_e( 'Cargar más', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>

			<section class="hup-card hupci-session" data-hupci-session aria-labelledby="hupci-session-title" hidden>
				<div class="hup-card__head">
					<h3 class="hup-card__title" id="hupci-session-title"><?php esc_html_e( 'Cargadas en esta sesión', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
					<span class="hup-badge" data-hupci-session-count>0</span>
				</div>
				<div class="hup-card__body">
					<ul class="hupci-session-list" data-hupci-session-list></ul>
				</div>
			</section>
			<template data-hupci-session-item>
				<li class="hupci-session-item">
					<img alt="" decoding="async" data-hupci-session-image hidden>
					<div class="hupci-session-info">
						<strong data-hupci-session-title></strong>
						<span class="hup-hint" data-hupci-session-status></span>
					</div>
					<div class="hupci-session-actions">
						<a class="hup-btn hup-btn--ghost hup-btn--sm" data-hupci-session-edit hidden><?php esc_html_e( 'Editar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></a>
						<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-session-undo><?php esc_html_e( 'Deshacer', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
					</div>
				</li>
			</template>
		</div>
	</div>

	<template id="hupci-item-template">
		<article class="hup-card hupci-item" data-hupci-target>
			<div class="hup-card__body hupci-item-body">
				<div class="hupci-image-slot" data-hupci-card-drop>
					<span class="dashicons dashicons-format-image" aria-hidden="true" data-hupci-empty-image></span>
					<img alt="" decoding="async" data-hupci-image hidden>
				</div>
				<div>
					<h3 class="hup-card__title" data-hupci-title></h3>
					<p class="hup-card__desc" data-hupci-sku hidden></p>
				</div>
				<label class="hup-check" <?php if ( ! $can_use_media ) { echo 'hidden'; } ?>>
					<input type="checkbox" data-hupci-select-target <?php disabled( ! $can_use_media ); ?>>
					<?php esc_html_e( 'Seleccionar producto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
				</label>
			</div>
			<div class="hup-card__foot hupci-item-foot">
				<button class="hup-btn" type="button" data-hupci-assign disabled <?php if ( ! $can_use_media ) { echo 'hidden'; } ?>><?php esc_html_e( 'Asignar aquí', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				<button class="hup-btn hup-btn--secondary" type="button" data-hupci-choose <?php disabled( ! $can_use_media ); ?>><?php esc_html_e( 'Elegir imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				<div class="hup-inline hupci-item-pending" data-hupci-pending-actions hidden>
					<button class="hup-btn" type="button" data-hupci-confirm><?php esc_html_e( 'Confirmar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
					<button class="hup-btn hup-btn--secondary" type="button" data-hupci-discard><?php esc_html_e( 'Quitar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				</div>
				<a class="hup-btn hup-btn--secondary" data-hupci-edit hidden><?php esc_html_e( 'Editar producto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></a>
				<p class="hup-error" role="alert" data-hupci-item-error hidden></p>
				<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-item-retry hidden><?php esc_html_e( 'Reintentar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>
		</article>
	</template>

	<div class="hup-modal" data-hupci-review hidden>
		<div class="hup-modal__box hup-modal__box--wide">
			<div class="hup-modal__body">
				<h3 class="hup-card__title" data-hupci-review-title><?php esc_html_e( 'Revisar asignaciones', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
			</div>
			<div class="hup-modal__scroll hupci-review-body">
				<ul class="hupci-review-list" data-hupci-review-list></ul>
				<p class="hup-hint" role="status" data-hupci-review-summary></p>
			</div>
			<div class="hup-modal__foot">
				<button class="hup-btn hup-btn--ghost" type="button" data-hup-close data-hupci-review-close><?php esc_html_e( 'Cerrar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				<button class="hup-btn" type="button" data-hupci-review-confirm disabled><?php esc_html_e( 'Asignar seleccionadas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>
		</div>
	</div>

	<template data-hupci-review-item>
		<li class="hupci-review-item">
			<label class="hup-check">
				<input type="checkbox" data-hupci-review-select>
				<span class="screen-reader-text"><?php esc_html_e( 'Incluir asignación', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
			</label>
			<img alt="" decoding="async" data-hupci-review-image hidden>
			<div>
				<strong data-hupci-review-name></strong>
				<p data-hupci-review-target></p>
				<p class="hup-hint" data-hupci-review-status></p>
			</div>
		</li>
	</template>

	<p class="screen-reader-text" data-hupci-live aria-live="polite" aria-atomic="true"></p>
	<noscript><p><?php esc_html_e( 'Activa JavaScript para usar la cuadrícula y la biblioteca de medios.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p></noscript>
</div>
