<?php
/**
 * Actualiza las referencias guardadas cuando un archivo cambia de nombre.
 *
 * Convertir foto.jpg en foto.webp cambia el adjunto, pero las URL ya escritas
 * en el contenido quedan igual: el editor de bloques y el clásico guardan un
 * <img src> literal, y sin esto la imagen queda rota en la tienda. Los datos
 * serializados se deserializan antes de reemplazar y se vuelven a serializar,
 * porque un reemplazo directo rompe el largo guardado (s:20 para 21 caracteres).
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Referencias {

	private Ajustes $ajustes;

	public function __construct( Ajustes $ajustes ) {
		$this->ajustes = $ajustes;
	}

	/**
	 * Reescribe todas las referencias de un juego de archivos a otro.
	 *
	 * @param array<string,string> $pares ruta relativa vieja => ruta relativa nueva.
	 * @return int Filas cambiadas.
	 */
	public function reescribir( array $pares ): int {
		if ( ! $this->ajustes->get( 'reescribir' ) ) {
			return 0;
		}

		$pares = array_filter(
			$pares,
			static fn( $nuevo, $viejo ): bool => is_string( $viejo ) && is_string( $nuevo ) && '' !== $viejo && '' !== $nuevo && $viejo !== $nuevo,
			ARRAY_FILTER_USE_BOTH
		);
		if ( ! $pares ) {
			return 0;
		}

		$nombres = array_values( array_unique( array_map( 'wp_basename', array_keys( $pares ) ) ) );

		return $this->aplicar( self::mapa( $pares, wp_upload_dir()['baseurl'] ), $nombres );
	}

	/** Ruta relativa de $nombre en la misma carpeta que $relativa («2026/12/a.jpg» + «b.webp»). */
	public static function junto( string $relativa, string $nombre ): string {
		$dir = dirname( $relativa );

		return '.' === $dir || '' === $dir ? $nombre : $dir . '/' . $nombre;
	}

	/**
	 * Todas las formas en que una ruta vieja puede aparecer en la base de datos:
	 * URL absoluta (http, https y sin esquema), con barras escapadas (JSON) y la
	 * ruta relativa sola.
	 *
	 * @return array<string,string>
	 */
	public static function mapa( array $pares, string $baseurl ): array {
		$base  = trailingslashit( $baseurl );
		$bases = array_unique(
			array(
				$base,
				set_url_scheme( $base, 'http' ),
				set_url_scheme( $base, 'https' ),
				(string) preg_replace( '#^https?:#', '', $base ),
			)
		);

		$map = array();
		foreach ( $pares as $viejo => $nuevo ) {
			foreach ( $bases as $prefijo ) {
				$map[ $prefijo . $viejo ] = $prefijo . $nuevo;
				$map[ str_replace( '/', '\\/', $prefijo . $viejo ) ] = str_replace( '/', '\\/', $prefijo . $nuevo );
			}
			$map[ $viejo ] = $nuevo;
			$map[ str_replace( '/', '\\/', $viejo ) ] = str_replace( '/', '\\/', $nuevo );
		}

		return $map;
	}

	/** Reemplaza dentro de textos, arreglos y objetos. */
	public static function reemplazar( mixed $valor, array $map ): mixed {
		if ( is_string( $valor ) ) {
			return strtr( $valor, $map );
		}
		if ( is_array( $valor ) ) {
			foreach ( $valor as $clave => $item ) {
				$valor[ $clave ] = self::reemplazar( $item, $map );
			}
			return $valor;
		}
		if ( is_object( $valor ) && ! $valor instanceof \__PHP_Incomplete_Class ) {
			foreach ( get_object_vars( $valor ) as $clave => $item ) {
				$valor->$clave = self::reemplazar( $item, $map );
			}
		}

		return $valor;
	}

	/**
	 * Aplica el mapa en el contenido, los meta y las opciones. Primero junta con
	 * LIKE las pocas filas que nombran alguno de los archivos (una consulta fija
	 * por nombre y tabla) y después reescribe cada fila una sola vez.
	 */
	private function aplicar( array $map, array $nombres ): int {
		/**
		 * Permite omitir la reescritura de referencias de una conversión.
		 *
		 * @param bool  $reescribir true para reescribir.
		 * @param array $map        Reemplazos (viejo => nuevo).
		 */
		if ( ! apply_filters( 'hupci_webp_reescribir_referencias', true, $map ) ) {
			return 0;
		}

		global $wpdb;
		$filas = array(
			'posts'    => array(),
			'postmeta' => array(),
			'termmeta' => array(),
			'usermeta' => array(),
			'options'  => array(),
		);
		$sin_transients = $wpdb->esc_like( '_transient_' ) . '%';
		$sin_site       = $wpdb->esc_like( '_site_transient_' ) . '%';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- búsqueda puntual de las filas que nombran un archivo recién convertido; no hay API de WordPress para buscar dentro de valores.
		foreach ( $nombres as $nombre ) {
			$like = '%' . $wpdb->esc_like( $nombre ) . '%';
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_content LIKE %s OR post_excerpt LIKE %s", $like, $like ) ) as $row ) {
				$filas['posts'][ $row->ID ] = $row;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS pk, post_id AS object_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s", $like ) ) as $row ) {
				$filas['postmeta'][ $row->pk ] = $row;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_id AS pk, term_id AS object_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_value LIKE %s", $like ) ) as $row ) {
				$filas['termmeta'][ $row->pk ] = $row;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT umeta_id AS pk, user_id AS object_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_value LIKE %s", $like ) ) as $row ) {
				$filas['usermeta'][ $row->pk ] = $row;
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_value LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s", $like, $sin_transients, $sin_site ) ) as $row ) {
				$filas['options'][ $row->option_name ] = $row;
			}
		}

		$cambios = 0;
		foreach ( $filas['posts'] as $row ) {
			$content = strtr( (string) $row->post_content, $map );
			$excerpt = strtr( (string) $row->post_excerpt, $map );
			if ( $content !== $row->post_content || $excerpt !== $row->post_excerpt ) {
				// Directo: wp_update_post crearía revisiones y dispararía los hooks de guardado.
				$wpdb->update( $wpdb->posts, array( 'post_content' => $content, 'post_excerpt' => $excerpt ), array( 'ID' => $row->ID ) );
				clean_post_cache( (int) $row->ID );
				++$cambios;
			}
		}

		$tablas = array(
			'postmeta' => array( 'meta_id', 'post_meta' ),
			'termmeta' => array( 'meta_id', 'term_meta' ),
			'usermeta' => array( 'umeta_id', 'user_meta' ),
		);
		foreach ( $tablas as $tabla => [ $pk, $grupo ] ) {
			foreach ( $filas[ $tabla ] as $row ) {
				// El registro propio del adjunto lo actualiza quien convierte.
				if ( in_array( $row->meta_key, array( '_wp_attached_file', '_wp_attachment_metadata' ), true ) ) {
					continue;
				}
				$valor    = maybe_unserialize( $row->meta_value );
				$cambiado = self::reemplazar( $valor, $map );
				if ( $cambiado !== $valor ) {
					$wpdb->update( $wpdb->$tabla, array( 'meta_value' => maybe_serialize( $cambiado ) ), array( $pk => $row->pk ) );
					wp_cache_delete( (int) $row->object_id, $grupo );
					++$cambios;
				}
			}
		}
		// phpcs:enable

		foreach ( $filas['options'] as $row ) {
			$valor    = maybe_unserialize( $row->option_value );
			$cambiado = self::reemplazar( $valor, $map );
			if ( $cambiado !== $valor ) {
				update_option( $row->option_name, $cambiado );
				++$cambios;
			}
		}

		return $cambios;
	}
}
