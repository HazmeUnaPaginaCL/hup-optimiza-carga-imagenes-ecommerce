<?php
/**
 * Preferencias de cada usuario en el panel (user meta).
 *
 * En «Carga de imágenes»: qué pasa al soltar una foto sobre un producto
 * («confirmar» la deja puesta sin guardar hasta que el usuario la confirma;
 * «directo» la guarda inmediatamente) y cuántos productos trae cada página.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes;

defined( 'ABSPATH' ) || exit;

final class Preferencias {

	public const META = 'hupci_modo_carga';

	public const META_POR_PAGINA = 'hupci_por_pagina';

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

	/** Productos por página de la cuadrícula (Catalog::PAGE_SIZES; por defecto 12). */
	public static function por_pagina( int $user_id ): int {
		return Catalog::tamano_pagina( (int) get_user_meta( $user_id, self::META_POR_PAGINA, true ) );
	}

	public static function guardar_por_pagina( int $user_id, int $cantidad ): int|\WP_Error {
		if ( ! in_array( $cantidad, Catalog::PAGE_SIZES, true ) ) {
			return new \WP_Error( 'hupci_por_pagina_invalido', __( 'Cantidad de productos por página no permitida.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 400 ) );
		}
		update_user_meta( $user_id, self::META_POR_PAGINA, $cantidad );

		return $cantidad;
	}
}
