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

	/** Copia el original completo de una subida «-scaled» (se guarda aparte del principal). */
	public function guardar_completo( int $id, string $archivo ): bool {
		if ( ! $this->ajustes->get( 'respaldo' ) || ! is_file( $archivo ) || ! Archivos::carpeta( self::dir(), true ) ) {
			return false;
		}

		return Archivos::copiar( $archivo, self::dir() . '/' . $id . '-completo_' . sanitize_file_name( wp_basename( $archivo ) ) );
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

	public function buscar_completo( int $id ): string {
		$found = Archivos::buscar( self::dir() . '/' . $id . '-completo_*' );

		return $found[0] ?? '';
	}

	/** @return string[] Respaldos reales (sin guardas ni provisionales). */
	public function archivos(): array {
		return array_values(
			array_filter(
				Archivos::buscar( self::dir() . '/*' ),
				static fn( string $f ): bool => (bool) preg_match( '/^\d+(?:-completo)?_/', wp_basename( $f ) )
			)
		);
	}

	/** @return int[] IDs con respaldo. */
	public function ids(): array {
		$ids = array();
		foreach ( $this->archivos() as $archivo ) {
			$ids[] = (int) wp_basename( $archivo );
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
	 * Devuelve un adjunto a su JPG o PNG original (y, si lo había, también el
	 * original completo de una subida «-scaled»).
	 *
	 * @return array{id:int,file:string}|\WP_Error
	 */
	public function revertir( int $id ): array|\WP_Error {
		// Sin adjunto (registro borrado o cambiado de tipo) no hay a quién devolver
		// el original: copiarlo dejaría un archivo suelto en uploads. El respaldo se queda.
		if ( 'attachment' !== get_post_type( $id ) ) {
			return new \WP_Error( 'hupci_webp_sin_adjunto', __( 'Esta imagen ya no está en la biblioteca de medios. Su copia del original se conserva.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 404 ) );
		}

		$respaldo = $this->buscar( $id );
		if ( '' === $respaldo ) {
			return new \WP_Error( 'hupci_webp_sin_respaldo', __( 'Esta imagen no tiene copia del original.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 404 ) );
		}

		Convertidor::cargar_herramientas();

		$actual = (string) get_attached_file( $id );
		$dir    = '' !== $actual ? dirname( $actual ) : wp_upload_dir()['path'];
		// Mientras era WebP otra subida pudo tomar el nombre del original.
		$destino = trailingslashit( $dir ) . wp_unique_filename( $dir, (string) preg_replace( '/^\d+_/', '', wp_basename( $respaldo ) ) );
		if ( ! Archivos::copiar( $respaldo, $destino ) ) {
			return new \WP_Error( 'hupci_webp_copia_fallida', __( 'No se pudo restaurar el archivo original.', 'hup-optimiza-carga-imagenes-ecommerce' ), array( 'status' => 500 ) );
		}

		$completo_respaldo = $this->buscar_completo( $id );
		$completo          = '';
		if ( '' !== $completo_respaldo ) {
			$completo = trailingslashit( $dir ) . wp_unique_filename( $dir, (string) preg_replace( '/^\d+-completo_/', '', wp_basename( $completo_respaldo ) ) );
			if ( ! Archivos::copiar( $completo_respaldo, $completo ) ) {
				$completo = '';
			}
		}

		$extra = '' !== $actual ? Convertidor::archivos_extra( $id, $actual ) : array(
			'sizes'    => array(),
			'original' => '',
		);

		update_attached_file( $id, $destino );
		$mime = wp_check_filetype( $destino )['type'];
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- wp_update_post no permite cambiar post_mime_type de un adjunto sin efectos laterales; se limpia la caché después.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_mime_type' => $mime,
				'guid'           => '' !== $actual ? str_replace( wp_basename( $actual ), wp_basename( $destino ), (string) get_the_guid( $id ) ) : (string) get_the_guid( $id ),
			),
			array( 'ID' => $id )
		);
		clean_post_cache( $id );

		$nueva = wp_generate_attachment_metadata( $id, $destino );
		if ( is_array( $nueva ) ) {
			if ( '' !== $completo ) {
				$nueva['original_image'] = wp_basename( $completo );
			}
			wp_update_attachment_metadata( $id, $nueva );
		}

		if ( '' !== $actual && $actual !== $destino ) {
			// Las referencias vuelven al original; después se borran los WebP.
			$this->referencias->reescribir( Convertidor::pares( $actual, $extra, $destino, is_array( $nueva ) ? $nueva : array(), $completo ) );

			foreach ( array_unique( $extra['sizes'] ) as $tamano ) {
				Archivos::borrar( $tamano );
			}
			if ( '' !== $completo ) {
				Archivos::borrar( $extra['original'] );
			}
			Archivos::borrar( $actual );
			Archivos::borrar( (string) preg_replace( '/\.webp$/i', '.avif', $actual ) );
		}

		Archivos::borrar( $respaldo );
		Archivos::borrar( $completo_respaldo );
		delete_post_meta( $id, Convertidor::META_OMITIDA );
		$this->ajustes->descontar_ahorro( $id );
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
