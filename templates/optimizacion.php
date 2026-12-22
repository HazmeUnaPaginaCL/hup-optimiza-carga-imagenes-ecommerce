<?php
/**
 * Sección «Optimización»: conversión de la biblioteca a WebP, prueba con una
 * imagen y configuración.
 *
 * Variables (Admin\Page::render_section): $can_use_media, $puede_todo, $ajustes,
 * $conflicto, $soporta, $soporta_avif, $protegida.
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;

if ( ! $can_use_media ) : ?>
	<div class="hup-notice hup-notice--warning">
		<span class="dashicons dashicons-warning" aria-hidden="true"></span>
		<p><?php esc_html_e( 'Tu cuenta no puede subir archivos, así que tampoco puede optimizar imágenes.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
	</div>
	<?php
	return;
endif;

// Interruptores de la configuración: clave => título y ayuda.
$hupci_opciones = array(
	'auto'              => array(
		__( 'Convertir las imágenes nuevas al subirlas', 'hup-optimiza-carga-imagenes-ecommerce' ),
		__( 'Cada JPG o PNG que subas queda directamente en WebP.', 'hup-optimiza-carga-imagenes-ecommerce' ),
	),
	'respaldo'          => array(
		__( 'Guardar una copia del original', 'hup-optimiza-carga-imagenes-ecommerce' ),
		__( 'Permite volver al JPG o PNG. Las copias ocupan espacio en uploads/hupci-originales.', 'hup-optimiza-carga-imagenes-ecommerce' ),
	),
	'saltar_mas_pesado' => array(
		__( 'Conservar el original si el WebP pesa más', 'hup-optimiza-carga-imagenes-ecommerce' ),
		__( 'Pasa con algunos JPG que ya vienen muy comprimidos.', 'hup-optimiza-carga-imagenes-ecommerce' ),
	),
	'reescribir'        => array(
		__( 'Actualizar las direcciones en el contenido', 'hup-optimiza-carga-imagenes-ecommerce' ),
		__( 'Cambia la dirección antigua por la nueva en páginas, productos y opciones. Si lo apagas, algunas fotos podrían dejar de verse.', 'hup-optimiza-carga-imagenes-ecommerce' ),
	),
	'etiqueta_formato'  => array(
		__( 'Mostrar el formato en la biblioteca de medios', 'hup-optimiza-carga-imagenes-ecommerce' ),
		__( 'Una etiqueta JPG, PNG o WebP sobre cada miniatura de la cuadrícula.', 'hup-optimiza-carga-imagenes-ecommerce' ),
	),
);
if ( $soporta_avif ) {
	$hupci_opciones['avif'] = array(
		__( 'Crear también una versión AVIF', 'hup-optimiza-carga-imagenes-ecommerce' ),
		__( 'Deja un archivo .avif junto a cada WebP. Solo sirve si tu servidor o CDN sabe entregarlo.', 'hup-optimiza-carga-imagenes-ecommerce' ),
	);
}
?>
<div class="hup-stack hupci-webp" data-hupci-webp-panel>
	<?php if ( $conflicto ) : ?>
		<div class="hup-notice hup-notice--warning">
			<span class="dashicons dashicons-warning" aria-hidden="true"></span>
			<p><?php esc_html_e( 'El plugin WebP Image Converter está activo. Desactívalo para convertir desde aquí: los dos harían el mismo trabajo.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
		</div>
	<?php elseif ( ! $soporta ) : ?>
		<div class="hup-notice hup-notice--error">
			<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
			<p><?php esc_html_e( 'Tu servidor no puede crear imágenes WebP. Pide a tu hosting que active WebP en GD o Imagick.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
		</div>
	<?php endif; ?>

	<div class="hup-grid hup-grid--3">
		<div class="hup-stat">
			<div class="hup-stat__label"><?php esc_html_e( 'Por convertir', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
			<div class="hup-stat__value" data-hupci-webp-pendientes>–</div>
			<div class="hup-stat__sub"><?php esc_html_e( 'Imágenes JPG y PNG', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
		</div>
		<div class="hup-stat">
			<div class="hup-stat__label"><?php esc_html_e( 'Espacio liberado', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
			<div class="hup-stat__value" data-hupci-webp-ahorro>–</div>
			<div class="hup-stat__sub"><?php esc_html_e( 'Sin contar las copias', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
		</div>
		<div class="hup-stat">
			<div class="hup-stat__label"><?php esc_html_e( 'Copias de originales', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
			<div class="hup-stat__value" data-hupci-webp-copias>–</div>
			<div class="hup-stat__sub" data-hupci-webp-copias-peso>–</div>
		</div>
	</div>

	<section class="hup-card" aria-labelledby="hupci-webp-biblioteca">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-webp-biblioteca"><?php esc_html_e( 'Convertir la biblioteca', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<?php if ( $puede_todo ) : ?>
				<div>
					<div class="hup-inline">
						<span class="hup-spinner" aria-hidden="true" data-hupci-webp-girando hidden></span>
						<strong data-hupci-webp-titulo role="status"></strong>
					</div>
					<p class="hup-hint" data-hupci-webp-detalle></p>
				</div>
				<div class="hup-stack hupci-webp-avance" data-hupci-webp-avance hidden>
					<div class="hup-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-labelledby="hupci-webp-biblioteca" data-hupci-webp-barra><span></span></div>
					<p class="hup-hint" data-hupci-webp-cuenta></p>
				</div>
				<div class="hup-log" role="log" aria-label="<?php esc_attr_e( 'Últimas imágenes revisadas', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>" tabindex="0" data-hupci-webp-registro hidden></div>
				<div class="hup-notice hup-notice--error" data-hupci-webp-error hidden>
					<span class="dashicons dashicons-dismiss" aria-hidden="true"></span>
					<p role="alert" data-hupci-webp-error-texto></p>
				</div>
			<?php else : ?>
				<div class="hup-notice">
					<span class="dashicons dashicons-info" aria-hidden="true"></span>
					<p><?php esc_html_e( 'Tu cuenta no puede editar las imágenes de otros usuarios, así que solo puedes convertir las tuyas de a una.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
				</div>
			<?php endif; ?>
		</div>
		<?php if ( $puede_todo ) : ?>
			<div class="hup-card__foot" data-hupci-webp-acciones>
				<button class="hup-btn" type="button" data-hupci-webp-accion="iniciar" hidden></button>
				<button class="hup-btn" type="button" data-hupci-webp-accion="reanudar" hidden><?php esc_html_e( 'Continuar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				<button class="hup-btn hup-btn--secondary" type="button" data-hupci-webp-accion="pausar" hidden><?php esc_html_e( 'Pausar', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
				<button class="hup-btn hup-btn--ghost" type="button" data-hupci-webp-accion="cancelar" hidden><?php esc_html_e( 'Cancelar conversión', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			</div>
		<?php endif; ?>
	</section>

	<section class="hup-card" aria-labelledby="hupci-webp-prueba">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-webp-prueba"><?php esc_html_e( 'Probar con una imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<div class="hup-field">
				<span class="hup-label"><?php esc_html_e( 'Imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
				<div class="hup-control">
					<div class="hupci-settings-media">
						<img alt="" decoding="async" data-hupci-webp-miniatura hidden>
						<div data-hupci-webp-ficha hidden>
							<strong data-hupci-webp-archivo></strong>
							<p class="hup-hint" data-hupci-webp-datos></p>
						</div>
						<button class="hup-btn hup-btn--secondary hup-btn--sm" type="button" data-hupci-webp-elegir><?php esc_html_e( 'Elegir imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
					</div>
				</div>
			</div>
			<div class="hup-field">
				<label class="hup-label" for="hupci-webp-calidad-prueba"><?php esc_html_e( 'Calidad', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></label>
				<div class="hup-control">
					<div class="hup-slider" data-hupci-webp-slider>
						<input class="hup-range" type="range" min="10" max="100" value="<?php echo esc_attr( (string) $ajustes['calidad'] ); ?>" tabindex="-1" aria-hidden="true">
						<input class="hup-input hup-input--sm" type="number" id="hupci-webp-calidad-prueba" min="10" max="100" value="<?php echo esc_attr( (string) $ajustes['calidad'] ); ?>">
						<span class="hup-unit">/ 100</span>
					</div>
				</div>
			</div>
			<p class="hup-hint" data-hupci-webp-prueba-estado role="status"></p>
			<div class="hup-grid hup-grid--2" data-hupci-webp-comparar hidden>
				<?php
				foreach ( array(
					'original' => __( 'Original', 'hup-optimiza-carga-imagenes-ecommerce' ),
					'webp'     => __( 'WebP', 'hup-optimiza-carga-imagenes-ecommerce' ),
				) as $hupci_lado => $hupci_nombre ) :
					?>
					<figure class="hupci-webp-lado" data-hupci-webp-lado="<?php echo esc_attr( $hupci_lado ); ?>">
						<a target="_blank" rel="noopener">
							<img alt="<?php echo esc_attr( $hupci_nombre ); ?>" decoding="async">
							<span class="screen-reader-text"><?php esc_html_e( 'Ver en tamaño completo (pestaña nueva)', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
						</a>
						<figcaption class="hup-inline"><strong><?php echo esc_html( $hupci_nombre ); ?></strong> <span class="hup-unit" data-hupci-webp-peso></span>
							<?php if ( 'webp' === $hupci_lado ) : ?>
								<span class="hup-badge" data-hupci-webp-insignia></span>
							<?php endif; ?>
						</figcaption>
					</figure>
				<?php endforeach; ?>
			</div>
		</div>
		<div class="hup-card__foot">
			<button class="hup-btn" type="button" data-hupci-webp-probar <?php disabled( ! $soporta ); ?>><?php esc_html_e( 'Ver resultado', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-webp-usar-calidad hidden><?php esc_html_e( 'Usar esta calidad', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-webp-convertir hidden><?php esc_html_e( 'Convertir esta imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<button class="hup-btn hup-btn--secondary" type="button" data-hupci-webp-revertir hidden><?php esc_html_e( 'Volver al original', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
			<label class="hup-toggle" data-hupci-webp-excluir hidden>
				<input type="checkbox">
				<span class="hup-toggle__track" aria-hidden="true"></span>
				<span><?php esc_html_e( 'No convertir esta imagen', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></span>
			</label>
		</div>
	</section>

	<form class="hup-card" data-hupci-webp-form aria-labelledby="hupci-webp-configuracion">
		<div class="hup-card__head">
			<h3 class="hup-card__title" id="hupci-webp-configuracion"><?php esc_html_e( 'Configuración', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
		</div>
		<div class="hup-card__body">
			<div class="hup-field">
				<label class="hup-label" for="hupci-webp-calidad"><?php esc_html_e( 'Calidad', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
					<span class="hup-tip" tabindex="0" data-tip="<?php esc_attr_e( 'Más alta: mejor imagen y más peso. 80 va bien para fotos de productos.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></span>
				</label>
				<div class="hup-control">
					<div class="hup-slider" data-hupci-webp-slider>
						<input class="hup-range" type="range" min="10" max="100" value="<?php echo esc_attr( (string) $ajustes['calidad'] ); ?>" tabindex="-1" aria-hidden="true">
						<input class="hup-input hup-input--sm" type="number" id="hupci-webp-calidad" name="calidad" min="10" max="100" required value="<?php echo esc_attr( (string) $ajustes['calidad'] ); ?>">
						<span class="hup-unit">/ 100</span>
					</div>
				</div>
			</div>

			<div class="hup-rows">
				<?php foreach ( $hupci_opciones as $hupci_clave => $hupci_opcion ) : ?>
					<div class="hup-row">
						<div class="hup-row__text">
							<div class="hup-row__title" id="hupci-webp-<?php echo esc_attr( $hupci_clave ); ?>"><?php echo esc_html( $hupci_opcion[0] ); ?></div>
							<div class="hup-row__desc" id="hupci-webp-<?php echo esc_attr( $hupci_clave ); ?>-ayuda">
								<?php echo esc_html( $hupci_opcion[1] ); ?>
								<?php if ( 'respaldo' === $hupci_clave && ! $protegida ) : ?>
									<?php esc_html_e( 'En este servidor, quien conozca la dirección exacta de una copia podría abrirla.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
								<?php endif; ?>
							</div>
						</div>
						<label class="hup-toggle">
							<input type="checkbox" name="<?php echo esc_attr( $hupci_clave ); ?>" aria-labelledby="hupci-webp-<?php echo esc_attr( $hupci_clave ); ?>" aria-describedby="hupci-webp-<?php echo esc_attr( $hupci_clave ); ?>-ayuda" <?php checked( $ajustes[ $hupci_clave ] ); ?>>
							<span class="hup-toggle__track" aria-hidden="true"></span>
						</label>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="hup-field">
				<label class="hup-label" for="hupci-webp-exclusiones"><?php esc_html_e( 'No convertir', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
					<span class="hup-tip" tabindex="0" data-tip="<?php esc_attr_e( 'Un nombre de archivo por línea. El asterisco reemplaza cualquier texto: *-logo.png', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></span>
				</label>
				<div class="hup-control"><textarea class="hup-input hup-input--mono" id="hupci-webp-exclusiones" name="exclusiones" rows="3" placeholder="*-logo.png" spellcheck="false"><?php echo esc_textarea( implode( "\n", $ajustes['exclusiones'] ) ); ?></textarea></div>
			</div>
			<div class="hup-field">
				<label class="hup-label" for="hupci-webp-calidad-jpeg"><?php esc_html_e( 'Calidad de los JPG', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
					<span class="hup-tip" tabindex="0" data-tip="<?php esc_attr_e( 'Para las miniaturas de las fotos que siguen en JPG. Vacío: la que usa WordPress.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>"><span class="dashicons dashicons-info-outline" aria-hidden="true"></span></span>
				</label>
				<div class="hup-control"><div class="hup-inline"><input class="hup-input hup-input--sm" type="number" id="hupci-webp-calidad-jpeg" name="calidad_jpeg" min="10" max="100" value="<?php echo esc_attr( $ajustes['calidad_jpeg'] ? (string) $ajustes['calidad_jpeg'] : '' ); ?>"><span class="hup-unit">/ 100</span></div></div>
			</div>
		</div>
		<div class="hup-card__foot">
			<button class="hup-btn" type="submit" data-hupci-webp-guardar><?php esc_html_e( 'Guardar cambios', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></button>
		</div>
	</form>
</div>
