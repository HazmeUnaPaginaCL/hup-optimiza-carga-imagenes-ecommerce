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

	/** Página del addon. Única fuente: la usa el botón de la tarjeta Free vs Pro. */
	public const URL = 'https://hazmeunapagina.cl/hup-carga-imagenes-ecommerce-pro';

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
}
