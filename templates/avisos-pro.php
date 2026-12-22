<?php
/**
 * Avisos de lo que suma el Pro al final de una sección (patrón de los módulos
 * PRO del Kit): filas informativas con «Ver versión Pro», sin controles
 * deshabilitados ni funciones a medias. Solo se pintan si el Pro no está activo.
 *
 * Variables: $avisos (Admin\Pro::avisos), $tab (Admin\Page::render_section).
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;

$hupci_aviso_id = 'hupci-pro-' . sanitize_key( $tab );
?>
<section class="hup-card" aria-labelledby="<?php echo esc_attr( $hupci_aviso_id ); ?>">
	<div class="hup-card__head">
		<h3 class="hup-card__title" id="<?php echo esc_attr( $hupci_aviso_id ); ?>"><?php esc_html_e( 'Con la versión Pro', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3>
	</div>
	<div class="hup-card__body">
		<div class="hup-rows">
			<?php foreach ( $avisos as $hupci_aviso ) : ?>
				<div class="hup-row">
					<div class="hup-row__text">
						<div class="hup-row__title"><?php echo esc_html( $hupci_aviso['title'] ); ?> <span class="hup-badge hup-badge--pro">PRO</span></div>
						<div class="hup-row__desc"><?php echo esc_html( $hupci_aviso['desc'] ); ?></div>
					</div>
					<a class="hup-btn hup-btn--secondary hup-btn--sm" href="<?php echo esc_url( \HUP\CargaImagenes\Admin\Pro::URL ); ?>" target="_blank" rel="noopener">
						<?php esc_html_e( 'Ver versión Pro', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>
						<span class="screen-reader-text">: <?php echo esc_html( $hupci_aviso['title'] ); ?></span>
					</a>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</section>
