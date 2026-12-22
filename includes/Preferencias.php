<?php
/**
 * Preferencias de cada usuario en el panel (user meta).
 *
 * Hoy solo una: qué pasa al soltar una foto sobre un producto en «Carga de
 * imágenes». «confirmar» la deja puesta sin guardar hasta que el usuario la
 * confirma; «directo» la guarda inmediatamente.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes;

defined( 'ABSPATH' ) || exit;

final class Preferencias {

	public const META = 'hupci_modo_carga';

	/** El primero es el modo por defecto. */
	public const MODOS = array( 'confirmar', 'directo' );

	public static function modo_carga( int $user_id ): string {
		$modo = (string) get_user_meta( $user_id, self::META, true );

		return in_array( $modo, self::MODOS, true ) ? $modo : self::MODOS[0];
	}

	public static function guardar_modo_carga( int $user_id, string $modo ): string|\WP_Error {
		if ( ! in_array( $modo, self::MODOS, true ) ) {
			return new \WP_Error( 'hupci_modo_invalido', __( 'Modo de carga desconocido.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 400 ) );
		}
		update_user_meta( $user_id, self::META, $modo );

		return $modo;
	}
}
