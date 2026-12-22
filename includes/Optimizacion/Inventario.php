<?php
/**
 * Cuánto pesa la biblioteca: por formato, originales contra miniaturas y por
 * tamaño de imagen.
 *
 * Se mide con los metadatos de cada adjunto (WordPress guarda el peso de cada
 * archivo desde 6.0) y solo se va al disco cuando falta ese dato. No recorre
 * la carpeta de subidas, así que es rápido aun con miles de imágenes. El
 * resultado queda 15 minutos en caché.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Inventario {

	private const CACHE = 'hupci_inventario';
	private const LOTE  = 500;

	/** Una miniatura que pesa el 95 % o más que su original no ahorra nada. */
	private const SIN_AHORRO = 0.95;

	public function __construct() {
		foreach ( array( 'hupci_webp_convertida', 'hupci_webp_revertida', 'add_attachment', 'delete_attachment' ) as $evento ) {
			add_action( $evento, array( self::class, 'olvidar' ) );
		}
	}

	public static function olvidar(): void {
		delete_transient( self::CACHE );
	}

	public static function formato( string $archivo ): string {
		$ext = strtolower( pathinfo( $archivo, PATHINFO_EXTENSION ) );
		$ext = 'jpeg' === $ext || 'jpe' === $ext ? 'jpg' : $ext;

		return in_array( $ext, array( 'jpg', 'png', 'webp', 'gif', 'avif' ), true ) ? $ext : 'otros';
	}

	/**
	 * @return array{imagenes:int,archivos:int,bytes:int,originales:array{count:int,bytes:int},miniaturas:array{count:int,bytes:int},formatos:array<string,array{count:int,bytes:int}>,tamanos:array<string,array{count:int,bytes:int,sin_ahorro:int}>,fecha:int}
	 */
	public function medir( bool $nuevo = false ): array {
		$cache = $nuevo ? false : get_transient( self::CACHE );
		if ( is_array( $cache ) ) {
			return $cache;
		}

		global $wpdb;
		$base  = trailingslashit( wp_upload_dir()['basedir'] );
		$vacio = array(
			'count' => 0,
			'bytes' => 0,
		);
		$datos = array(
			'imagenes'   => 0,
			'archivos'   => 0,
			'bytes'      => 0,
			'originales' => $vacio,
			'miniaturas' => $vacio,
			'formatos'   => array_fill_keys( array( 'jpg', 'png', 'webp', 'gif', 'avif', 'otros' ), $vacio ),
			'tamanos'    => array(),
			'fecha'      => time(),
		);
		$sumar = static function ( string $tipo, string $archivo, int $bytes ) use ( &$datos ): void {
			++$datos['archivos'];
			$datos['bytes'] += $bytes;
			++$datos[ $tipo ]['count'];
			$datos[ $tipo ]['bytes'] += $bytes;
			$formato = self::formato( $archivo );
			++$datos['formatos'][ $formato ]['count'];
			$datos['formatos'][ $formato ]['bytes'] += $bytes;
		};

		$despues = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- lectura por lotes de los metadatos de todas las imágenes; el resultado se guarda en un transient.
			$filas = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, m.meta_value FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_metadata'
					WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s AND p.ID > %d
					ORDER BY p.ID ASC LIMIT %d",
					'image/%',
					$despues,
					self::LOTE
				)
			);

			foreach ( $filas as $fila ) {
				$despues = (int) $fila->ID;
				$meta    = maybe_unserialize( $fila->meta_value );
				if ( ! is_array( $meta ) || empty( $meta['file'] ) || ! is_string( $meta['file'] ) ) {
					continue;
				}
				++$datos['imagenes'];

				$principal = $base . $meta['file'];
				$dir       = trailingslashit( dirname( $principal ) );
				$bytes     = isset( $meta['filesize'] ) ? (int) $meta['filesize'] : Archivos::bytes( $principal );
				$sumar( 'originales', $principal, $bytes );
				if ( ! empty( $meta['original_image'] ) && is_string( $meta['original_image'] ) ) {
					$sumar( 'originales', $meta['original_image'], Archivos::bytes( $dir . $meta['original_image'] ) );
				}

				$contados = array( wp_basename( $principal ) => true );
				foreach ( (array) ( $meta['sizes'] ?? array() ) as $slug => $size ) {
					if ( ! is_array( $size ) || empty( $size['file'] ) || ! is_string( $size['file'] ) ) {
						continue;
					}
					$peso = isset( $size['filesize'] ) ? (int) $size['filesize'] : Archivos::bytes( $dir . $size['file'] );
					$slug = (string) $slug;
					$datos['tamanos'][ $slug ] ??= array(
						'count'      => 0,
						'bytes'      => 0,
						'sin_ahorro' => 0,
					);
					++$datos['tamanos'][ $slug ]['count'];
					$datos['tamanos'][ $slug ]['bytes'] += $peso;
					if ( $bytes > 0 && $peso >= $bytes * self::SIN_AHORRO ) {
						++$datos['tamanos'][ $slug ]['sin_ahorro'];
					}
					// Dos tamaños con las mismas medidas comparten archivo: se cuenta una vez.
					if ( ! isset( $contados[ $size['file'] ] ) ) {
						$contados[ $size['file'] ] = true;
						$sumar( 'miniaturas', $size['file'], $peso );
					}
				}
			}
		} while ( count( $filas ) === self::LOTE );

		set_transient( self::CACHE, $datos, 15 * MINUTE_IN_SECONDS );

		return $datos;
	}
}
