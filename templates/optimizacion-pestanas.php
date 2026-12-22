<?php
/**
 * Pestañas internas de «Optimización»: Convertir · Biblioteca · Historial.
 *
 * Variables (Admin\Page::render_section): $sub.
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;

$hupci_pestanas = array(
	''           => __( 'Convertir', 'hup-optimiza-carga-imagenes-ecommerce' ),
	'biblioteca' => __( 'Biblioteca', 'hup-optimiza-carga-imagenes-ecommerce' ),
	'historial'  => __( 'Historial', 'hup-optimiza-carga-imagenes-ecommerce' ),
);
?>
<nav class="hup-tabs" aria-label="<?php esc_attr_e( 'Partes de la optimización', 'hup-optimiza-carga-imagenes-ecommerce' ); ?>">
	<?php foreach ( $hupci_pestanas as $hupci_clave => $hupci_nombre ) : ?>
		<a href="<?php echo esc_url( '' === $hupci_clave ? \HUP\CargaImagenes\Plugin::admin_url( 'optimizacion' ) : add_query_arg( 'sub', $hupci_clave, \HUP\CargaImagenes\Plugin::admin_url( 'optimizacion' ) ) ); ?>"<?php echo $hupci_clave === $sub ? ' class="is-active" aria-current="page"' : ''; ?>><?php echo esc_html( $hupci_nombre ); ?></a>
	<?php endforeach; ?>
</nav>
