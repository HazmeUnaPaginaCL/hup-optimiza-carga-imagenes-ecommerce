<?php
/**
 * Lo que el panel sabe de un addon: si está activo y si dice tener licencia.
 *
 * El plugin no busca clases ni archivos de ningún addon ni valida licencias:
 * solo lee el filtro `hupci_pro_estado`, que el addon cambia al cargarse, y
 * muestra lo que este le diga.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Admin;

defined( 'ABSPATH' ) || exit;

final class Pro {

	/** Página del addon. Única fuente: la usan la tarjeta Free vs Pro y los avisos de cada sección. */
	public const URL = 'https://hazmeunapagina.cl/hup-optimiza-carga-imagenes-ecommerce-pro';

	/**
	 * Estado del addon, ya normalizado.
	 *
	 * `licencia` es true (activa), false (sin licencia) o null (el addon no tiene
	 * sistema de licencias, y entonces el header no muestra esa insignia).
	 *
	 * @return array{activo: bool, licencia: ?bool}
	 */
	public static function estado(): array {
		$estado = apply_filters( 'hupci_pro_estado', array( 'activo' => false, 'licencia' => null ) );
		$estado = is_array( $estado ) ? $estado : array();

		$activo   = true === ( $estado['activo'] ?? false );
		$licencia = $estado['licencia'] ?? null;

		return array(
			'activo'   => $activo,
			'licencia' => $activo && is_bool( $licencia ) ? $licencia : null,
		);
	}

	/**
	 * Avisos de lo que suma el Pro en una sección, como los módulos PRO del Kit:
	 * una fila con descripción y «Ver versión Pro», sin controles deshabilitados.
	 * Admin\Page solo los muestra mientras el Pro no está activo.
	 *
	 * @return array<int, array{title:string, desc:string}>
	 */
	public static function avisos( string $tab ): array {
		$avisos = array(
			'carga'       => array(
				array(
					'title' => __( 'Fotos desde internet', 'hup-optimiza-carga-imagenes-ecommerce' ),
					'desc'  => __( 'Busca la foto del producto en Google, pega la dirección de una imagen o arrástrala desde otra pestaña del navegador. Queda en tu biblioteca y lista en la bandeja.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				),
				array(
					'title' => __( 'Imágenes de variaciones', 'hup-optimiza-carga-imagenes-ecommerce' ),
					'desc'  => __( 'Asigna una foto a cada variación de los productos variables (por ejemplo, cada color), con el mismo Deshacer.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				),
			),
			'por-defecto'  => array(
				array(
					'title' => __( 'Reglas por categoría, marca o etiqueta', 'hup-optimiza-carga-imagenes-ecommerce' ),
					'desc'  => __( 'Muestra una imagen distinta según la categoría (con sus subcategorías), la marca o la etiqueta del producto, en el orden que elijas.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				),
			),
			'optimizacion' => array(
				array(
					'title' => __( 'Imágenes sin usar', 'hup-optimiza-carga-imagenes-ecommerce' ),
					'desc'  => __( 'Encuentra las fotos que ya no aparecen en productos, páginas, constructores ni ajustes, antes de decidir qué limpiar.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				),
				array(
					'title' => __( 'Papelera temporal', 'hup-optimiza-carga-imagenes-ecommerce' ),
					'desc'  => __( 'Mueve las imágenes sin usar a una cuarentena antes de borrarlas para siempre, con opción de restaurarlas si alguna hace falta.', 'hup-optimiza-carga-imagenes-ecommerce' ),
				),
			),
		);

		return $avisos[ $tab ] ?? array();
	}
}
