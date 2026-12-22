<?php
/**
 * Sección «Guía»: cómo completar las fotos del catálogo.
 *
 * @package HUP\CargaImagenes
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="hup-stack">
	<section class="hup-card">
		<div class="hup-card__head"><h3 class="hup-card__title"><?php esc_html_e( 'Completar las fotos que faltan', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3></div>
		<div class="hup-card__body">
			<ol class="hup-steps">
				<li>
					<div class="hup-steps__title"><?php esc_html_e( 'Junta las fotos en la bandeja', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
					<p class="hup-hint"><?php esc_html_e( 'Arrástralas desde tu computador, usa «Subir fotos» o elígelas de la biblioteca de medios. Se suben de a dos y quedan en la biblioteca.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
				</li>
				<li>
					<div class="hup-steps__title"><?php esc_html_e( 'Asigna cada foto a su producto', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
					<p class="hup-hint"><?php esc_html_e( 'Arrastra la foto desde la bandeja hasta la tarjeta del producto, o márcala como foto activa y pulsa «Asignar aquí». También puedes soltar un archivo directo sobre la tarjeta.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
				</li>
				<li>
					<div class="hup-steps__title"><?php esc_html_e( 'Deja que el SKU haga el trabajo', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
					<p class="hup-hint"><?php esc_html_e( 'Si el nombre del archivo lleva el SKU (por ejemplo POL-AZ-01.jpg), «Buscar coincidencias por SKU» propone la asignación. Solo sugiere cuando el SKU identifica un único producto pendiente.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
				</li>
				<li>
					<div class="hup-steps__title"><?php esc_html_e( 'Revisa y deshaz si hace falta', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
					<p class="hup-hint"><?php esc_html_e( '«Deshacer» devuelve el producto a pendientes durante 30 minutos, siempre que nadie haya cambiado la imagen después. La foto sigue en la biblioteca.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></p>
				</li>
			</ol>
		</div>
	</section>

	<section class="hup-card">
		<div class="hup-card__head"><h3 class="hup-card__title"><?php esc_html_e( 'Preguntas frecuentes', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></h3></div>
		<div class="hup-card__body">
			<details class="hup-accordion">
				<summary><?php esc_html_e( '¿Qué productos aparecen en la cuadrícula?', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></summary>
				<div><?php esc_html_e( 'Los que puedes editar y no tienen una imagen principal utilizable: sin imagen, o con un adjunto que se borró o ya no es una imagen. La galería del producto no cuenta.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
			</details>
			<details class="hup-accordion">
				<summary><?php esc_html_e( '¿Puedo usar la misma foto en varios productos?', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></summary>
				<div><?php esc_html_e( 'Sí. Marca los productos con «Seleccionar producto» o «Seleccionar visibles» y pulsa «Asignar foto activa a seleccionados». Antes de guardar verás la lista para revisarla.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
			</details>
			<details class="hup-accordion">
				<summary><?php esc_html_e( '¿Qué hace la imagen por defecto?', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></summary>
				<div><?php esc_html_e( 'Cambia lo que ve el cliente en la tienda en lugar del marcador gris de WooCommerce, en todos los productos sin foto propia. No se guarda en el producto: este sigue pendiente hasta que le asignes su propia foto.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
			</details>
			<details class="hup-accordion">
				<summary><?php esc_html_e( '¿Qué cuenta la cobertura?', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></summary>
				<div><?php esc_html_e( 'Cuántos productos que coinciden con los filtros tienen foto propia, cuántos muestran una imagen por defecto y cuántos el marcador de WooCommerce. Pulsa un grupo para ver solo esos productos.', 'hup-optimiza-carga-imagenes-ecommerce' ); ?></div>
			</details>
		</div>
	</section>
</div>
