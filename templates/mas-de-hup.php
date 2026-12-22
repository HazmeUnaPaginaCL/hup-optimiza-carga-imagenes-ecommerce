<?php
/**
 * Sección «Más de HUP»: tarjeta Free vs Pro y otros plugins gratuitos de HUP.
 *
 * Las dos piezas las imprime hup-ui; aquí solo van las filas de la tarjeta.
 * Variables: $pro_active (Admin\Page::render_section).
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;

$hupci_fvp = include HUPCI_PATH . 'hup-ui/free-vs-pro.php';
$hupci_fvp(
	array(
		'filas' => array(
			array( __( 'Cuadrícula de productos sin imagen, con filtros', 'hup-carga-imagenes-ecommerce' ), true, true ),
			array( __( 'Subir fotos o elegirlas de la biblioteca', 'hup-carga-imagenes-ecommerce' ), true, true ),
			array( __( 'Asignar por SKU, una foto a varios productos y deshacer', 'hup-carga-imagenes-ecommerce' ), true, true ),
			array( __( 'Imagen por defecto para los productos sin foto', 'hup-carga-imagenes-ecommerce' ), true, true ),
			array( __( 'Imágenes por defecto por categoría, marca o etiqueta', 'hup-carga-imagenes-ecommerce' ), false, true ),
			array( __( 'Imágenes para las variaciones de los productos variables', 'hup-carga-imagenes-ecommerce' ), false, true ),
			array( __( 'Buscar la foto de un producto en Google', 'hup-carga-imagenes-ecommerce' ), false, true ),
			array( __( 'Pegar la dirección de una imagen de internet', 'hup-carga-imagenes-ecommerce' ), false, true ),
			array( __( 'Soltar imágenes arrastradas desde otra pestaña del navegador', 'hup-carga-imagenes-ecommerce' ), false, true ),
		),
		'pro'   => $pro_active,
		'url'   => \HUP\CargaImagenes\Admin\Pro::URL,
	)
);

echo '<div class="hup-group-label">' . esc_html__( 'Otros plugins HUP', 'hup-carga-imagenes-ecommerce' ) . '</div>';
$hupci_otros = include HUPCI_PATH . 'hup-ui/otros-plugins.php';
$hupci_otros( HUPCI_SLUG );
