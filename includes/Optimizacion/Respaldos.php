<?php
/**
 * Respaldo de originales y reversión.
 *
 * Con el respaldo activado, el JPG o PNG de cada imagen convertida se copia a
 * uploads/hupci-originales/ con el ID del adjunto delante, para devolverlo
 * aunque el .webp ya lo haya reemplazado. Al desinstalar el plugin esta
 * carpeta NO se borra: son las únicas copias de los originales.
 *
 * @package HUP\CargaImagenes
 */

namespace HUP\CargaImagenes\Optimizacion;

defined( 'ABSPATH' ) || exit;

final class Respaldos {

	public const CARPETA = 'hupci-originales';

	private Ajustes $ajustes;
	private Referencias $referencias;

	public function __construct( Ajustes $ajustes, Referencias $referencias ) {
		$this->ajustes     = $ajustes;
		$this->referencias = $referencias;
	}

	public static function dir(): string {
		return trailingslashit( wp_upload_dir()['basedir'] ) . self::CARPETA;
	}

	public static function ruta( int $id, string $nombre ): string {
		return self::dir() . '/' . $id . '_' . sanitize_file_name( $nombre );
	}

	/**
	 * Nombre provisional de un respaldo hecho al subir, cuando el adjunto
	 * todavía no tiene ID. Se reclama en `add_attachment`.
	 */
	public static function ruta_pendiente( string $webp, string $nombre ): string {
		return self::dir() . '/.pending-' . md5( $webp ) . '-' . sanitize_file_name( $nombre );
	}

	/** ¿El servidor lee .htaccess (Apache o LiteSpeed)? En Nginx la carpeta queda legible. */
	public static function protegida(): bool {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';

		return str_contains( $software, 'apache' ) || str_contains( $software, 'litespeed' );
	}

	/** Copia el original antes de borrarlo. No hace nada si el respaldo está apagado. */
	public function guardar( int $id, string $archivo ): bool {
		if ( ! $this->ajustes->get( 'respaldo' ) || ! is_file( $archivo ) || ! Archivos::carpeta( self::dir(), true ) ) {
			return false;
		}

		return Archivos::copiar( $archivo, self::ruta( $id, wp_basename( $archivo ) ) );
	}

	public function guardar_pendiente( string $original, string $webp ): bool {
		if ( ! $this->ajustes->get( 'respaldo' ) || ! is_file( $original ) || ! Archivos::carpeta( self::dir(), true ) ) {
			return false;
		}

		return Archivos::copiar( $original, self::ruta_pendiente( $webp, wp_basename( $original ) ) );
	}

	/** Asigna al adjunto recién creado el respaldo que se guardó al subir. */
	public function reclamar( int $id, string $webp ): void {
		foreach ( Archivos::buscar( self::dir() . '/.pending-' . md5( $webp ) . '-*' ) as $pendiente ) {
			$nombre = (string) preg_replace( '/^\.pending-[0-9a-f]{32}-/', '', wp_basename( $pendiente ) );
			Archivos::mover( $pendiente, self::ruta( $id, $nombre ) );
			return;
		}
	}

	/** Respaldos provisionales que nunca se reclamaron (la subida falló). */
	public function limpiar_pendientes( int $antiguedad = DAY_IN_SECONDS ): int {
		$borrados = 0;
		foreach ( Archivos::buscar( self::dir() . '/.pending-*' ) as $archivo ) {
			if ( ( time() - (int) filemtime( $archivo ) ) > $antiguedad && Archivos::borrar( $archivo ) ) {
				++$borrados;
			}
		}

		return $borrados;
	}

	public function buscar( int $id ): string {
		$found = Archivos::buscar( self::dir() . '/' . $id . '_*' );

		return $found[0] ?? '';
	}

	/** @return string[] Respaldos reales (sin guardas ni provisionales). */
	public function archivos(): array {
		return array_values(
			array_filter(
				Archivos::buscar( self::dir() . '/*' ),
				static fn( string $f ): bool => (bool) preg_match( '/^\d+_/', wp_basename( $f ) )
			)
		);
	}

	/** @return int[] IDs con respaldo. */
	public function ids(): array {
		$ids = array();
		foreach ( $this->archivos() as $archivo ) {
			$ids[] = (int) strtok( wp_basename( $archivo ), '_' );
		}

		return array_values( array_unique( $ids ) );
	}

	/** @return array{count:int,bytes:int,protegida:bool} */
	public function estadisticas(): array {
		$archivos = $this->archivos();

		return array(
			'count'     => count( $archivos ),
			'bytes'     => array_sum( array_map( array( Archivos::class, 'bytes' ), $archivos ) ),
			'protegida' => self::protegida(),
		);
	}

	/**
	 * Devuelve un adjunto a su JPG o PNG original.
	 *
	 * @return array{id:int,file:string}|\WP_Error
	 */
	public function revertir( int $id ): array|\WP_Error {
		$respaldo = $this->buscar( $id );
		if ( '' === $respaldo ) {
			return new \WP_Error( 'hupci_webp_sin_respaldo', __( 'Esta imagen no tiene copia del original.', 'hup-carga-imagenes-ecommerce' ), array( 'status' => 404 ) );
		}

		Convertidor::cargar_herramientas();

		$actual  = (string) get_attached_file( $id );
		$nombre  = (string) preg_replace( '/^\d+_/', '', wp_basename( $respaldo ) );
		$destino = trailingslashit( '' !== $actual ? dirname( $actual ) : wp_upload_dir()['path'] ) . $nombre;

		if ( ! Archivos::copiar( $respaldo, $destino ) ) {
			return new \WP_Error( 'hupci_webp_copia_fallida', __( 'No se pudo restaurar el archivo original.', 'hup-carga-imagenes-ecommerce' ), array( 'status' => 500 ) );
		}

		$meta = wp_get_attachment_metadata( $id );
		if ( '' !== $actual && $actual !== $destino ) {
			// Las referencias vuelven al original antes de borrar el WebP.
			$extension = pathinfo( $nombre, PATHINFO_EXTENSION );
			$pares     = array( _wp_relative_upload_path( $actual ) => _wp_relative_upload_path( $destino ) );
			$dir_viejo = trailingslashit( dirname( _wp_relative_upload_path( $actual ) ) );
			$dir_nuevo = trailingslashit( dirname( _wp_relative_upload_path( $destino ) ) );
			foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$pares[ $dir_viejo . $size['file'] ] = $dir_nuevo . preg_replace( '/\.webp$/i', '.' . $extension, $size['file'] );
				}
			}
			$this->referencias->reescribir( $pares );

			foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
				if ( ! empty( $size['file'] ) ) {
					Archivos::borrar( trailingslashit( dirname( $actual ) ) . $size['file'] );
				}
			}
			if ( ! empty( $meta['original_image'] ) ) {
				Archivos::borrar( trailingslashit( dirname( $actual ) ) . $meta['original_image'] );
			}
			Archivos::borrar( $actual );
		}

		update_attached_file( $id, $destino );
		$mime = wp_check_filetype( $destino )['type'];
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post no permite cambiar post_mime_type de un adjunto sin efectos laterales; se limpia la caché después.
		$wpdb->update( $wpdb->posts, array( 'post_mime_type' => $mime ), array( 'ID' => $id ) );
		clean_post_cache( $id );

		$nueva = wp_generate_attachment_metadata( $id, $destino );
		if ( is_array( $nueva ) ) {
			wp_update_attachment_metadata( $id, $nueva );
		}

		Archivos::borrar( $respaldo );
		delete_post_meta( $id, Convertidor::META_OMITIDA );
		Convertidor::olvidar_pendientes();

		/**
		 * Después de devolver una imagen a su original.
		 *
		 * @param int    $id      Adjunto.
		 * @param string $archivo Archivo restaurado.
		 */
		do_action( 'hupci_webp_revertida', $id, $destino );

		return array(
			'id'   => $id,
			'file' => wp_basename( $destino ),
		);
	}

	/** Borra todos los respaldos (irreversible). */
	public function vaciar(): int {
		$borrados = 0;
		foreach ( $this->archivos() as $archivo ) {
			$borrados += Archivos::borrar( $archivo ) ? 1 : 0;
		}
		$this->limpiar_pendientes( 0 );

		return $borrados;
	}
}
